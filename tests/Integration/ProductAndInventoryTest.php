<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\AuditLogRepository;
use App\Repositories\InventoryMovementRepository;
use App\Repositories\ProductRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\ProductService;
use Database\Seeds\DefaultSeeder;
use Tests\DatabaseTestCase;
use Tests\SqliteSchemaTranslator;

final class ProductAndInventoryTest extends DatabaseTestCase
{
    private function makeServices(?Database $db = null): array
    {
        $conn = $db ?? $this->db;
        $prodRepo = new ProductRepository($conn);
        $movRepo = new InventoryMovementRepository($conn);
        $audit = new AuditLogger(new AuditLogRepository($conn));
        return [
            new ProductService($conn, $prodRepo, $movRepo, $audit),
            new InventoryService($conn, $movRepo, $audit),
            $prodRepo,
            $movRepo,
        ];
    }

    /** @return array<string, mixed> */
    private function makeActor(string $username, string $roleSlug): array
    {
        $users = new UserRepository($this->db);
        $roles = new RoleRepository($this->db);
        $roleId = $this->roleId($roleSlug);
        $id = $users->create([
            'role_id' => $roleId,
            'full_name' => 'نام ' . $username,
            'username' => $username,
            'password_hash' => password_hash('Pass1234!', PASSWORD_DEFAULT),
        ]);
        $u = $users->findById($id);
        $u['permissions'] = $roles->permissionsForRole($roleId);
        return $u;
    }

    public function testPriceForChannelAndValidationAndSkuReuseAfterSoftDelete(): void
    {
        $sample = ['price_retail' => 500000, 'price_online' => 480000, 'price_wholesale' => 400000];
        $this->assertSame(500000, ProductService::priceForChannel($sample, 'in_person'));
        $this->assertSame(480000, ProductService::priceForChannel($sample, 'online'));
        $this->assertSame(400000, ProductService::priceForChannel($sample, 'b2b'));

        $fallback = ['price_retail' => 500000, 'price_online' => 0, 'price_wholesale' => 0];
        $this->assertSame(500000, ProductService::priceForChannel($fallback, 'online'));
        $this->assertSame(500000, ProductService::priceForChannel($fallback, 'b2b'));

        [$prodSvc, , $prodRepo, $movRepo] = $this->makeServices();
        $admin = $this->makeActor('admin_p', 'super_admin');

        $created = $prodSvc->create($admin, [
            'sku' => 'gaz-28-450',
            'name' => 'گز لقمه ای ۲۸ درصد پسته',
            'price_retail' => '۴۵۰,۰۰۰',
            'price_online' => '440000',
            'price_wholesale' => '380000',
            'stock_qty' => '۲۵',
            'low_stock_threshold' => '5',
            'gaz_type' => 'لقمه‌ای',
            'nut_type' => 'پسته',
            'nut_percentage' => '28',
            'weight_grams' => '450',
        ]);
        $this->assertSame('GAZ-28-450', $created['sku']);
        $this->assertSame(450000, (int) $created['price_retail']);
        $this->assertSame(25, (int) $created['stock_qty']);
        $this->assertSame(1, $movRepo->paginateByProduct((int) $created['id'])['total']);

        // Duplicate SKU rejected
        $this->assertThrows(ValidationException::class, fn() => $prodSvc->create($admin, [
            'sku' => 'GAZ-28-450',
            'name' => 'تکراری',
            'price_retail' => 100000,
        ]));

        // Negative price, negative stock, nut_percentage > 100 rejected
        $this->assertThrows(ValidationException::class, fn() => $prodSvc->create($admin, [
            'sku' => 'BAD-1',
            'name' => 'بد',
            'price_retail' => -10,
        ]));
        $this->assertThrows(ValidationException::class, fn() => $prodSvc->create($admin, [
            'sku' => 'BAD-2',
            'name' => 'بد',
            'price_retail' => 100,
            'stock_qty' => -5,
        ]));
        $this->assertThrows(ValidationException::class, fn() => $prodSvc->create($admin, [
            'sku' => 'BAD-3',
            'name' => 'بد',
            'price_retail' => 100,
            'nut_percentage' => 150,
        ]));

        // Soft delete hides from picker and permits SKU reuse
        $prodSvc->softDelete($admin, (int) $created['id']);
        $this->assertCount(0, $prodRepo->searchActiveForPicker('GAZ-28-450'));
        $reused = $prodSvc->create($admin, [
            'sku' => 'GAZ-28-450',
            'name' => 'نسخه جدید',
            'price_retail' => 460000,
            'stock_qty' => 10,
        ]);
        $this->assertNotSame((int) $created['id'], (int) $reused['id']);
    }

    public function testDeductMergeAtomicityRestoreAndAdjustStock(): void
    {
        [$prodSvc, $invSvc, , $movRepo] = $this->makeServices();
        $admin = $this->makeActor('admin_i', 'super_admin');

        $p1 = $prodSvc->create($admin, ['sku' => 'P1', 'name' => 'گز یک', 'price_retail' => 100000, 'stock_qty' => 10]);
        $p2 = $prodSvc->create($admin, ['sku' => 'P2', 'name' => 'گز دو', 'price_retail' => 100000, 'stock_qty' => 3]);
        $id1 = (int) $p1['id'];
        $id2 = (int) $p2['id'];

        // Second item lacks stock -> entire transaction rolls back (p1 remains 10)
        $this->assertThrows(ConflictException::class, fn() => $invSvc->deductItems([
            ['product_id' => $id1, 'quantity' => 6],
            ['product_id' => $id2, 'quantity' => 5],
        ], 'invoice_deduct', 'invoice', 1, (int) $admin['id']));
        $this->assertSame(10, (int) $prodSvc->findOrFail($id1)['stock_qty']);
        $this->assertSame(3, (int) $prodSvc->findOrFail($id2)['stock_qty']);

        // Duplicate product_id lines merge before checking stock (7 + 5 = 12 > 10 -> fails)
        $this->assertThrows(ConflictException::class, fn() => $invSvc->deductItems([
            ['product_id' => $id1, 'quantity' => 7],
            ['product_id' => $id1, 'quantity' => 5],
        ], 'invoice_deduct', 'invoice', 2, (int) $admin['id']));
        $this->assertSame(10, (int) $prodSvc->findOrFail($id1)['stock_qty']);

        // Valid deduction across unsorted IDs with duplicate line (3 + 4 = 7 from p1, 2 from p2)
        $invSvc->deductItems([
            ['product_id' => $id2, 'quantity' => 2],
            ['product_id' => $id1, 'quantity' => 3],
            ['product_id' => $id1, 'quantity' => 4],
        ], 'invoice_deduct', 'invoice', 3, (int) $admin['id']);
        $this->assertSame(3, (int) $prodSvc->findOrFail($id1)['stock_qty']);
        $this->assertSame(1, (int) $prodSvc->findOrFail($id2)['stock_qty']);

        // Damage exceeding stock rejected
        $this->assertThrows(ConflictException::class, fn() => $invSvc->adjustStock($admin, $id2, -2, 'damage', 'شکسته'));
        $this->assertSame(1, (int) $prodSvc->findOrFail($id2)['stock_qty']);

        // Restock & soft-deleted product restore
        $invSvc->adjustStock($admin, $id2, 4, 'restock', 'شارژ');
        $this->assertSame(5, (int) $prodSvc->findOrFail($id2)['stock_qty']);

        $prodSvc->softDelete($admin, $id1);
        $invSvc->restoreItems([['product_id' => $id1, 'quantity' => 7]], 'invoice_cancel', 'invoice', 3, (int) $admin['id']);
        $this->assertSame(10, (int) $this->db->fetchColumn('SELECT stock_qty FROM products WHERE id = ?', [$id1]));
        $this->assertSame(3, $movRepo->paginateByProduct($id1)['total']);
    }

    public function testTwoIndependentConnectionsCannotOversell(): void
    {
        $dir = $this->createTempDir('inv_race_');
        $dbFile = $dir . '/stock.sqlite';

        $db1 = Database::fromConfig(['driver' => 'sqlite', 'database' => $dbFile]);
        (new Migrator($db1, CRM_ROOT . '/database/migrations', static fn(string $s): string => SqliteSchemaTranslator::translate($s)))->migrate();
        (new DefaultSeeder($db1))->seed();
        $db2 = Database::fromConfig(['driver' => 'sqlite', 'database' => $dbFile]);

        [$prodSvc1, $invSvc1] = $this->makeServices($db1);
        [, $invSvc2] = $this->makeServices($db2);

        $admin = ['id' => null, 'full_name' => 'سیستم'];
        $p = $prodSvc1->create($admin, ['sku' => 'RACE-1', 'name' => 'گز ویژه', 'price_retail' => 100000, 'stock_qty' => 5]);
        $pid = (int) $p['id'];

        $success = 0;
        $conflicts = 0;

        foreach ([$invSvc1, $invSvc2] as $idx => $svc) {
            try {
                $svc->deductItems([['product_id' => $pid, 'quantity' => 4]], 'invoice_deduct', 'invoice', 100 + $idx, null);
                $success++;
            } catch (ConflictException) {
                $conflicts++;
            }
        }

        $this->assertSame(1, $success);
        $this->assertSame(1, $conflicts);
        $this->assertSame(1, (int) $db1->fetchColumn('SELECT stock_qty FROM products WHERE id = ?', [$pid]));
    }

    public function testProductRbacAndPickerReleasesSession(): void
    {
        [$prodSvc] = $this->makeServices();
        $admin = $this->makeActor('adm_pr', 'super_admin');
        $rep = $this->makeActor('rep_pr', 'sales_rep');
        $p = $prodSvc->create($admin, ['sku' => 'R1', 'name' => 'گز پسته', 'price_retail' => 300000, 'price_wholesale' => 250000, 'stock_qty' => 12]);

        $root = $this->createTempDir('pr_http_');
        mkdir($root . '/storage/config', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $session = Session::inMemory(['_auth_user_id' => (int) $rep['id']]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        $tok = $app->make(Csrf::class)->token();

        $this->assertSame(200, $app->handle(new Request('GET', '/products'))->status());
        $this->assertSame(200, $app->handle(new Request('GET', '/products/' . $p['id']))->status());
        $search = $app->handle(new Request('GET', '/api/v1/products/search', query: ['q' => 'پسته', 'channel' => 'b2b']));
        $this->assertSame(200, $search->status());
        $this->assertTrue($session->isReleased());
        $decoded = json_decode($search->body(), true);
        $this->assertSame(250000, $decoded['data']['items'][0]['unit_price']);

        // Rep cannot create, update, adjust, or delete
        $this->assertSame(403, $app->handle(new Request('POST', '/products', post: ['_token' => $tok], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(403, $app->handle(new Request('POST', '/products/' . $p['id'], post: ['_token' => $tok], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(403, $app->handle(new Request('POST', '/products/' . $p['id'] . '/adjust-stock', post: ['_token' => $tok], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(403, $app->handle(new Request('POST', '/products/' . $p['id'] . '/delete', post: ['_token' => $tok], server: ['HTTP_ACCEPT' => 'application/json']))->status());
    }
}
