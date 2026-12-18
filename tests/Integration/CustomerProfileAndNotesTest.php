<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerProfileService;
use App\Services\StaffService;
use Tests\DatabaseTestCase;

final class CustomerProfileAndNotesTest extends DatabaseTestCase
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

    private function bootAs(int $userId): array
    {
        $root = $this->createTempDir('c360_');
        mkdir($root . '/storage/config', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return [$app, $app->make(Csrf::class)->token()];
    }

    private function seedCustomer(string $name, string $phone, int $assignedTo): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO customers (customer_type, full_name, channel, phone, phone_normalized, assigned_to, created_by, created_at, updated_at)
             VALUES ('individual', ?, 'in_person', ?, ?, ?, ?, ?, ?)",
            [$name, $phone, $phone, $assignedTo, $assignedTo, $now, $now]
        );
        return $this->db->lastInsertId();
    }

    private function seedInvoice(string $num, int $cid, int $spId, string $spName, string $docType, string $status, string $payStatus, int $grandTotal, int $paidAmount, ?string $deletedAt = null): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO invoices (invoice_number, doc_type, status, payment_status, paid_amount, customer_id, customer_name_snapshot, customer_type_snapshot, customer_phone_snapshot, salesperson_id, salesperson_name_snapshot, created_by, channel, currency_code, subtotal, grand_total, issued_at, created_at, updated_at, deleted_at)
             VALUES (?, ?, ?, ?, ?, ?, 'مشتری', 'individual', '09120000000', ?, ?, ?, 'in_person', 'IRT', ?, ?, ?, ?, ?, ?)",
            [$num, $docType, $status, $payStatus, $paidAmount, $cid, $spId, $spName, $spId, $grandTotal, $grandTotal, $now, $now, $now, $deletedAt]
        );
    }

    public function testKpiStatsExcludeNonFinalizedAndHandleZeroOrders(): void
    {
        $repA = $this->createActor('repa_360', 'sales_rep', 'فروشنده اول');
        $cid = $this->seedCustomer('مشتری ۳۶۰', '09121110001', (int) $repA['id']);

        [$app] = $this->bootAs((int) $repA['id']);
        /** @var CustomerProfileService $svc */
        $svc = $app->make(CustomerProfileService::class);

        // Zero orders -> no division by zero
        $empty = $svc->getProfile($repA, $cid);
        $this->assertSame(0, $empty['stats']['total_spend']);
        $this->assertSame(0, $empty['stats']['order_count']);
        $this->assertSame(0, $empty['stats']['avg_order_value']);
        $this->assertSame(0, $empty['stats']['unpaid_balance']);
        $this->assertNull($empty['stats']['last_purchase_at']);

        // Add mixed documents
        $this->seedInvoice('INV-1', $cid, (int) $repA['id'], 'فروشنده اول', 'invoice', 'finalized', 'paid', 300000, 300000);
        $this->seedInvoice('INV-2', $cid, (int) $repA['id'], 'فروشنده اول', 'invoice', 'finalized', 'partial', 500000, 200000);
        $this->seedInvoice('INV-3', $cid, (int) $repA['id'], 'فروشنده اول', 'invoice', 'finalized', 'unpaid', 100000, 0);
        // Excluded: proforma, cancelled, soft-deleted
        $this->seedInvoice('PRF-1', $cid, (int) $repA['id'], 'فروشنده اول', 'proforma', 'draft', 'unpaid', 999999, 0);
        $this->seedInvoice('INV-C', $cid, (int) $repA['id'], 'فروشنده اول', 'invoice', 'cancelled', 'unpaid', 888888, 0);
        $this->seedInvoice('INV-D', $cid, (int) $repA['id'], 'فروشنده اول', 'invoice', 'finalized', 'unpaid', 777777, 0, gmdate('Y-m-d H:i:s'));

        $profile = $svc->getProfile($repA, $cid);
        $this->assertSame(900000, $profile['stats']['total_spend']);
        $this->assertSame(3, $profile['stats']['order_count']);
        $this->assertSame(300000, $profile['stats']['avg_order_value']);
        $this->assertSame(400000, $profile['stats']['unpaid_balance']); // (500k-200k) + 100k
        $this->assertNotNull($profile['stats']['last_purchase_at']);
    }

    public function testProfileNotesRbacXssAndPostTransferVisibility(): void
    {
        $admin = $this->createActor('adm_360', 'super_admin', 'مدیرکل سیستم');
        $repA = $this->createActor('repa_p', 'sales_rep', 'علی رضایی');
        $repB = $this->createActor('repb_p', 'sales_rep', 'مریم کاظمی');

        $c1 = $this->seedCustomer('مشتری ۱', '09120001001', (int) $repA['id']);
        $c2 = $this->seedCustomer('مشتری ۲', '09120001002', (int) $repB['id']);
        $this->seedInvoice('INV-1405-007', $c1, (int) $repA['id'], 'علی رضایی', 'invoice', 'finalized', 'paid', 450000, 450000);

        [$appA, $tokA] = $this->bootAs((int) $repA['id']);
        [$appB, $tokB] = $this->bootAs((int) $repB['id']);
        [$appAdm, $tokAdm] = $this->bootAs((int) $admin['id']);

        // Rep A cannot view or post note to Rep B's customer
        $this->assertSame(404, $appA->handle(new Request('GET', "/customers/{$c2}", server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(404, $appA->handle(new Request('POST', "/customers/{$c2}/notes", post: ['_token' => $tokA, 'body' => 'جاسوسی'], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Rep A posts XSS note on own customer -> escaped on render
        $noteRes = $appA->handle(new Request('POST', "/customers/{$c1}/notes", post: [
            '_token' => $tokA,
            'body' => '<script>alert("xss")</script> گز پسته می‌پسندد',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(201, $noteRes->status());
        $noteId = (int) json_decode($noteRes->body(), true)['data']['id'];

        $pageA = $appA->handle(new Request('GET', "/customers/{$c1}"));
        $this->assertSame(200, $pageA->status());
        $this->assertStringNotContains('<script>alert("xss")</script>', $pageA->body());
        $this->assertStringContains('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $pageA->body());

        // Transfer c1 from Rep A to Rep B
        /** @var StaffService $staff */
        $staff = $appAdm->make(StaffService::class);
        $staff->transferCustomers($admin, [$c1], (int) $repB['id']);

        // Rep A now gets 404 on c1
        $this->assertSame(404, $appA->handle(new Request('GET', "/customers/{$c1}", server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Rep B sees c1 profile + prior invoice showing Rep A's snapshot name
        $pageB = $appB->handle(new Request('GET', "/customers/{$c1}"));
        $this->assertSame(200, $pageB->status());
        $this->assertStringContains('INV-1405-007', $pageB->body());
        $this->assertStringContains('علی رضایی', $pageB->body());

        // Rep B CANNOT delete Rep A's note (403)
        $this->assertSame(403, $appB->handle(new Request('POST', "/customers/{$c1}/notes/{$noteId}/delete", post: ['_token' => $tokB], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Super Admin CAN delete Rep A's note
        $this->assertSame(200, $appAdm->handle(new Request('POST', "/customers/{$c1}/notes/{$noteId}/delete", post: ['_token' => $tokAdm], server: ['HTTP_ACCEPT' => 'application/json']))->status());
    }
}
