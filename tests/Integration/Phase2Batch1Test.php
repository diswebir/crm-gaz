<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\CustomerTagRepository;
use App\Repositories\ProductBatchRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\ProductBatchService;
use App\Services\ProductImportService;
use App\Services\ProductService;
use App\Services\SettingService;
use Shuchkin\SimpleXLSXGen;
use Tests\DatabaseTestCase;

final class Phase2Batch1Test extends DatabaseTestCase
{
    private function createActor(string $username, string $roleSlug, string $fullName): array
    {
        $users = new UserRepository($this->db);
        $roles = new RoleRepository($this->db);
        $roleId = $this->roleId($roleSlug);
        $id = $users->create([
            'role_id' => $roleId,
            'full_name' => $fullName,
            'username' => $username,
            'password_hash' => password_hash('Pass1234!', PASSWORD_DEFAULT),
        ]);
        $u = $users->findById($id);
        $u['permissions'] = $roles->permissionsForRole($roleId);
        return $u;
    }

    private function bootAs(int $userId, string $root): \App\Core\App
    {
        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return $app;
    }

    private function makeRoot(): string
    {
        $root = $this->createTempDir('p2b1_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/cache/imports', 0755, true);
        mkdir($root . '/storage/cache/mpdf', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    public function testBulkProductImportXlsxAndCsvAndRbac(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_imp', 'super_admin', 'مدیرکل');
        $rep = $this->createActor('rep_imp', 'sales_rep', 'فروشنده');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appRep = $this->bootAs((int) $rep['id'], $root);

        // Rep blocked (403)
        $this->assertSame(403, $appRep->handle(new Request('GET', '/products/import'))->status());
        $this->assertSame(403, $appRep->handle(new Request('GET', '/products/import/template'))->status());

        // Templates download OK
        $tplX = $appAdm->handle(new Request('GET', '/products/import/template', query: ['format' => 'xlsx']));
        $this->assertSame(200, $tplX->status());
        $this->assertTrue(str_starts_with($tplX->body(), 'PK'));

        $tplC = $appAdm->handle(new Request('GET', '/products/import/template', query: ['format' => 'csv']));
        $this->assertSame(200, $tplC->status());
        $this->assertTrue(str_starts_with($tplC->body(), "\xEF\xBB\xBF"));

        /** @var ProductImportService $imp */
        $imp = $appAdm->make(ProductImportService::class);

        // Corrupt XLSX rejected
        $this->assertThrows(ValidationException::class, static fn() => $imp->stagePreview('not-a-zip', 'bad.xlsx'));

        // Valid + invalid row XLSX
        require_once CRM_ROOT . '/vendor/autoload.php';
        $xlsxBytes = (string) SimpleXLSXGen::fromArray([
            array_values(ProductImportService::COLUMNS),
            ['IMP-01', 'گز وارداتی ۱', 500000, 480000, 420000, 30, 5, 'جعبه', 'لقمه‌ای', 'پسته', 40, 450, 'کادویی', ''],
            ['!', 'کد نامعتبر', -100, 0, 0, 0, 0, 'جعبه', 'لقمه‌ای', '', '', '', '', ''],
            ['IMP-01', 'تکراری در فایل', 300000, 0, 0, 0, 0, '', '', '', '', '', '', ''],
        ]);
        $prev = $imp->stagePreview($xlsxBytes, 'batch.xlsx', 'upsert');
        $this->assertSame(3, $prev['total_rows']);
        $this->assertSame(1, $prev['valid_count']);
        $this->assertSame(2, $prev['error_count']);

        $res = $imp->commit($admin, $prev['token']);
        $this->assertSame(1, $res['created']);
        $this->assertSame(0, $res['updated']);

        // Path traversal token rejected
        $this->assertThrows(ValidationException::class, static fn() => $imp->commit($admin, '../evil'));

        // Upsert updates existing price while create_only flags it
        $csv = "sku,name,price_retail\nIMP-01,گز به‌روزشده,550000\nIMP-02,گز جدید ۲,600000\n";
        $prevOnly = $imp->stagePreview($csv, 'u.csv', 'create_only');
        $this->assertSame(1, $prevOnly['valid_count']);
        $this->assertSame(1, $prevOnly['error_count']);

        $prevUp = $imp->stagePreview($csv, 'u.csv', 'upsert');
        $this->assertSame(2, $prevUp['valid_count']);
        $res2 = $imp->commit($admin, $prevUp['token']);
        $this->assertSame(1, $res2['created']);
        $this->assertSame(1, $res2['updated']);

        $updated = $appAdm->make(ProductService::class)->list(['q' => 'IMP-01']);
        $this->assertSame(550000, (int) $updated['items'][0]['price_retail']);
    }

    public function testProductBatchesExpiryAndStockSync(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_bat', 'super_admin', 'مدیرکل');
        $app = $this->bootAs((int) $admin['id'], $root);

        $prodSvc = $app->make(ProductService::class);
        $batchSvc = $app->make(ProductBatchService::class);
        $batchRepo = $app->make(ProductBatchRepository::class);

        $p = $prodSvc->create($admin, ['sku' => 'BAT-1', 'name' => 'گز بچی', 'price_retail' => 200000, 'stock_qty' => 10]);
        $pid = (int) $p['id'];

        // Expiry before production rejected
        $this->assertThrows(ValidationException::class, static fn() => $batchSvc->create($admin, $pid, [
            'batch_code' => 'B-BAD',
            'produced_date' => '2026-12-20',
            'expiry_date' => '2026-12-10',
            'quantity' => 5,
        ]));

        // Near-expiry batch with sync_stock=1 increments stock from 10 to 25
        $soon = gmdate('Y-m-d', strtotime('+10 days'));
        $far = gmdate('Y-m-d', strtotime('+180 days'));
        $b1 = $batchSvc->create($admin, $pid, ['batch_code' => 'B-SOON', 'expiry_date' => $soon, 'quantity' => 15, 'sync_stock' => '1']);
        $batchSvc->create($admin, $pid, ['batch_code' => 'B-FAR', 'expiry_date' => $far, 'quantity' => 10, 'sync_stock' => '0']);
        $this->assertSame(25, (int) $prodSvc->findOrFail($pid)['stock_qty']);

        $exp30 = $batchRepo->listExpiring(30);
        $this->assertCount(1, $exp30);
        $this->assertSame('B-SOON', $exp30[0]['batch_code']);

        // Adjust remaining down by 5 with sync_delta=true -> stock 20
        $batchSvc->updateRemaining($admin, $pid, (int) $b1['id'], 10, true);
        $this->assertSame(20, (int) $prodSvc->findOrFail($pid)['stock_qty']);

        $page = $app->handle(new Request('GET', '/products/expiring', query: ['days' => '30']));
        $this->assertSame(200, $page->status());
        $this->assertStringContains('B-SOON', $page->body());
    }

    public function testGlobalSearchRbacAdvancedCustomerFilterAndBrandingAlignment(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_sr', 'super_admin', 'مدیر ارشد سیستم');
        $repA = $this->createActor('repa_sr', 'sales_rep', 'فروشنده الف');
        $repB = $this->createActor('repb_sr', 'sales_rep', 'فروشنده محرمانه ب');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appA = $this->bootAs((int) $repA['id'], $root);

        // Set canonical branding keys and ensure invoice print reflects them
        $appAdm->make(SettingService::class)->setMany([
            'brand_name' => 'گز برند رسمی',
            'contact_phone' => '031-99887766',
            'invoice_footer' => 'پاورقی تست رسمی',
        ]);

        $custSvc = $appAdm->make(CustomerService::class);
        $tags = $appAdm->make(CustomerTagRepository::class);
        $allTags = $tags->listAll();
        $nowruzId = (int) $allTags[0]['id'];

        $c1 = $custSvc->create($repA, ['customer_type' => 'individual', 'full_name' => 'مشتری اصفهانی', 'channel' => 'in_person', 'phone' => '09130001111', 'city' => 'اصفهان']);
        $c2 = $custSvc->create($repA, ['customer_type' => 'individual', 'full_name' => 'مشتری تهرانی', 'channel' => 'online', 'phone' => '09120002222', 'city' => 'تهران']);
        $cB = $custSvc->create($repB, ['customer_type' => 'individual', 'full_name' => 'مشتری ب', 'channel' => 'in_person', 'phone' => '09120003333', 'city' => 'اصفهان']);
        $tags->syncForCustomer((int) $c1['id'], [$nowruzId]);

        $p = $appAdm->make(ProductService::class)->create($admin, ['sku' => 'S-1', 'name' => 'گز', 'price_retail' => 100000, 'stock_qty' => 20]);
        $invA = $appAdm->make(InvoiceService::class)->create($repA, ['customer_id' => $c1['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $p['id'], 'quantity' => 1]]]);
        $invB = $appAdm->make(InvoiceService::class)->create($repB, ['customer_id' => $cB['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $p['id'], 'quantity' => 1]]]);

        // Branding alignment in A4 print
        $pr = $appA->handle(new Request('GET', '/invoices/' . $invA['id'] . '/print', query: ['format' => 'a4']));
        $this->assertStringContains('گز برند رسمی', $pr->body());
        $this->assertStringContains('پاورقی تست رسمی', $pr->body());

        // Insert check for Rep B; Rep A global search must NOT see Rep B's check or staff list
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO checks (invoice_id, customer_id, check_number, sayadi_id, bank_name, drawer_name, amount, due_date, status, created_at, updated_at) VALUES (?, ?, '9001', '1234567890123456', 'ملی', 'مشتری ب', 100000, '2027-01-01', 'pending', ?, ?)",
            [$invB['id'], $cB['id'], $now, $now]
        );
        $srA = json_decode($appA->handle(new Request('GET', '/api/v1/search', query: ['q' => '1234567890123456'], server: ['HTTP_ACCEPT' => 'application/json']))->body(), true)['data'];
        $this->assertSame([], $srA['checks']);
        $srAStaff = json_decode($appA->handle(new Request('GET', '/api/v1/search', query: ['q' => 'فروشنده محرمانه'], server: ['HTTP_ACCEPT' => 'application/json']))->body(), true)['data'];
        $this->assertSame([], $srAStaff['staff']);

        // Admin finds both check and staff
        $srAdm = json_decode($appAdm->handle(new Request('GET', '/api/v1/search', query: ['q' => '1234567890123456'], server: ['HTTP_ACCEPT' => 'application/json']))->body(), true)['data'];
        $this->assertCount(1, $srAdm['checks']);
        $srAdmStaff = json_decode($appAdm->handle(new Request('GET', '/api/v1/search', query: ['q' => 'فروشنده محرمانه'], server: ['HTTP_ACCEPT' => 'application/json']))->body(), true)['data'];
        $this->assertCount(1, $srAdmStaff['staff']);

        // Advanced filter: city=اصفهان + tag_id=nowruz for Rep A -> returns only c1
        $flt = $custSvc->list($repA, ['city' => 'اصفهان', 'tag_id' => (string) $nowruzId]);
        $this->assertSame(1, $flt['total']);
        $this->assertSame((int) $c1['id'], (int) $flt['items'][0]['id']);

        // Advanced filter: inactive_days=30 for Rep A -> c2 has no invoice, c1 just bought today
        $inact = $custSvc->list($repA, ['inactive_days' => '30']);
        $this->assertSame(1, $inact['total']);
        $this->assertSame((int) $c2['id'], (int) $inact['items'][0]['id']);
    }
}
