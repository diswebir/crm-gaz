<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Exceptions\AuthorizationException;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Policies\AuthorizationService;
use App\Policies\StaffPolicy;
use App\Repositories\AuditLogRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\StaffService;
use Tests\DatabaseTestCase;

final class StaffManagementTest extends DatabaseTestCase
{
    private function makeService(): StaffService
    {
        $authz = new AuthorizationService();
        return new StaffService(
            $this->db,
            new UserRepository($this->db),
            new RoleRepository($this->db),
            $authz,
            new StaffPolicy($authz),
            new AuditLogger(new AuditLogRepository($this->db))
        );
    }

    /** @return array<string, mixed> */
    private function makeActor(string $username, string $roleSlug, bool $active = true): array
    {
        $users = new UserRepository($this->db);
        $roles = new RoleRepository($this->db);
        $roleId = $this->roleId($roleSlug);
        $id = $users->create([
            'role_id' => $roleId,
            'full_name' => 'نام ' . $username,
            'username' => $username,
            'email' => $username . '@gaz.ir',
            'password_hash' => password_hash('Pass1234!', PASSWORD_DEFAULT),
            'is_active' => $active ? 1 : 0,
        ]);
        $user = $users->findById($id);
        $user['permissions'] = $roles->permissionsForRole($roleId);
        return $user;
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

    private function seedInvoice(string $number, int $customerId, int $salespersonId, string $snapshotName): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO invoices (invoice_number, doc_type, status, customer_id, customer_name_snapshot, customer_type_snapshot, customer_phone_snapshot, salesperson_id, salesperson_name_snapshot, created_by, channel, currency_code, subtotal, grand_total, issued_at, finalized_at, created_at, updated_at)
             VALUES (?, 'invoice', 'finalized', ?, 'مشتری نمونه', 'individual', '09111111111', ?, ?, ?, 'in_person', 'IRT', 100000, 100000, ?, ?, ?, ?)",
            [$number, $customerId, $salespersonId, $snapshotName, $salespersonId, $now, $now, $now, $now]
        );
        return $this->db->lastInsertId();
    }

    private function bootAppAs(array $user): array
    {
        $root = $this->createTempDir('staff_http_');
        mkdir($root . '/storage/config', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $session = Session::inMemory(['_auth_user_id' => (int) $user['id']]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        $token = $app->make(Csrf::class)->token();
        return [$app, $token];
    }

    public function testResolveReassignmentPlanValidation(): void
    {
        $valid = static fn(int $id): bool => in_array($id, [2, 3], true);

        // Sum mismatch
        $this->assertThrows(ValidationException::class, static function () use ($valid): void {
            StaffService::resolveReassignmentPlan(1, [10, 11, 12], [
                'mode' => 'split',
                'allocations' => [['user_id' => 2, 'count' => 1], ['user_id' => 3, 'count' => 1]],
            ], $valid);
        });

        // Target == deleted staff
        $this->assertThrows(ValidationException::class, static function () use ($valid): void {
            StaffService::resolveReassignmentPlan(1, [10], ['mode' => 'all', 'target_user_id' => 1], $valid);
        });

        // Inactive/unknown target
        $this->assertThrows(ValidationException::class, static function () use ($valid): void {
            StaffService::resolveReassignmentPlan(1, [10, 11], [
                'mode' => 'split',
                'allocations' => [['user_id' => 2, 'count' => 1], ['user_id' => 99, 'count' => 1]],
            ], $valid);
        });

        // Deterministic ASC allocation
        $grouped = StaffService::resolveReassignmentPlan(1, [30, 10, 20, 40, 50], [
            'mode' => 'split',
            'allocations' => [['user_id' => 2, 'count' => 2], ['user_id' => 3, 'count' => 3]],
        ], $valid);
        $this->assertSame([10, 20], $grouped[2]);
        $this->assertSame([30, 40, 50], $grouped[3]);
    }

    public function testHierarchyAndSelfProtectionAndHttpRbac(): void
    {
        $svc = $this->makeService();
        $admin = $this->makeActor('admin1', 'super_admin');
        $manager = $this->makeActor('mgr1', 'sales_manager');
        $rep = $this->makeActor('rep1', 'sales_rep');

        // Manager cannot create super_admin or edit super_admin or delete rep
        $this->assertThrows(AuthorizationException::class, fn() => $svc->create($manager, [
            'full_name' => 'هکر',
            'username' => 'fakeadmin',
            'role_id' => $this->roleId('super_admin'),
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ]));
        $this->assertThrows(AuthorizationException::class, fn() => $svc->update($manager, (int) $admin['id'], [
            'full_name' => 'تغییر',
            'username' => 'admin1',
            'role_id' => $this->roleId('super_admin'),
        ]));
        $this->assertThrows(AuthorizationException::class, fn() => $svc->deleteWithReassignment($manager, (int) $rep['id']));

        // Manager CAN create a sales_rep
        $newRep = $svc->create($manager, [
            'full_name' => 'کارشناس جدید',
            'username' => 'rep_new',
            'phone' => '۰۹۱۲۳۴۵۶۷۸۹',
            'role_id' => $this->roleId('sales_rep'),
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ]);
        $this->assertSame('09123456789', $newRep['phone']);

        // Admin cannot deactivate or delete self (or last active super_admin)
        $this->assertThrows(ConflictException::class, fn() => $svc->toggleActive($admin, (int) $admin['id'], false));
        $this->assertThrows(ConflictException::class, fn() => $svc->deleteWithReassignment($admin, (int) $admin['id']));

        // Sales rep gets 403 on /staff and POST /customers/transfer
        [$repApp, $repTok] = $this->bootAppAs($rep);
        $this->assertSame(403, $repApp->handle(new Request('GET', '/staff', server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(403, $repApp->handle(new Request('POST', '/customers/transfer', post: ['_token' => $repTok, 'customer_ids' => [1], 'target_user_id' => 1], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Manager gets 403 on delete route
        [$mgrApp] = $this->bootAppAs($manager);
        $this->assertSame(200, $mgrApp->handle(new Request('GET', '/staff'))->status());
        $this->assertSame(403, $mgrApp->handle(new Request('GET', '/staff/' . $rep['id'] . '/delete', server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Admin renders staff index, create form, and delete page with 200
        [$admApp] = $this->bootAppAs($admin);
        $this->assertSame(200, $admApp->handle(new Request('GET', '/staff/create'))->status());
        $this->assertSame(200, $admApp->handle(new Request('GET', '/staff/' . $rep['id'] . '/delete'))->status());
    }

    public function testTransferPreservesHistoricalInvoiceSalesperson(): void
    {
        $svc = $this->makeService();
        $manager = $this->makeActor('mgr', 'sales_manager');
        $repA = $this->makeActor('repa', 'sales_rep');
        $repB = $this->makeActor('repb', 'sales_rep');

        $c1 = $this->seedCustomer('مشتری ۱', '09111111111', (int) $repA['id']);
        $c2 = $this->seedCustomer('مشتری ۲', '09111111112', (int) $repA['id']);
        $inv1 = $this->seedInvoice('INV-1405-00001', $c1, (int) $repA['id'], (string) $repA['full_name']);

        $res = $svc->transferCustomers($manager, [$c1, $c2], (int) $repB['id'], 'توزیع مجدد');
        $this->assertSame(2, $res['count']);
        $this->assertSame((int) $repB['id'], (int) $this->db->fetchColumn('SELECT assigned_to FROM customers WHERE id = ?', [$c1]));
        $this->assertSame((int) $repB['id'], (int) $this->db->fetchColumn('SELECT assigned_to FROM customers WHERE id = ?', [$c2]));

        // Invoice salesperson_id and snapshot are untouched!
        $inv = $this->db->fetchOne('SELECT salesperson_id, salesperson_name_snapshot FROM invoices WHERE id = ?', [$inv1]);
        $this->assertSame((int) $repA['id'], (int) $inv['salesperson_id']);
        $this->assertSame($repA['full_name'], $inv['salesperson_name_snapshot']);

        $this->assertSame(1, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM audit_logs WHERE action = 'customers.transferred'"));
    }

    public function testSafeDeleteBlockedWithoutPlanAndSucceedsWithAllAndSplitAndZero(): void
    {
        $svc = $this->makeService();
        $admin = $this->makeActor('admin', 'super_admin');
        $repA = $this->makeActor('repa', 'sales_rep');
        $repB = $this->makeActor('repb', 'sales_rep');
        $repC = $this->makeActor('repc', 'sales_rep');
        $repIdle = $this->makeActor('repidle', 'sales_rep');
        $repInactive = $this->makeActor('repinactive', 'sales_rep', false);

        $cids = [];
        for ($i = 1; $i <= 5; $i++) {
            $cids[] = $this->seedCustomer("مشتری {$i}", "0912000000{$i}", (int) $repA['id']);
        }
        $invId = $this->seedInvoice('INV-1405-00010', $cids[0], (int) $repA['id'], (string) $repA['full_name']);

        // Blocked without reassignment plan
        $this->assertThrows(ConflictException::class, fn() => $svc->deleteWithReassignment($admin, (int) $repA['id']));
        $this->assertSame(5, $svc->ownedCustomerCount((int) $repA['id']));
        $this->assertNull($this->db->fetchColumn('SELECT deleted_at FROM users WHERE id = ?', [(int) $repA['id']]));

        // Deactivating without reassignment also blocked
        $this->assertThrows(ConflictException::class, fn() => $svc->toggleActive($admin, (int) $repA['id'], false));

        // Split with an inactive target rolls back completely (zero partial transfer)
        $this->assertThrows(ValidationException::class, fn() => $svc->deleteWithReassignment($admin, (int) $repA['id'], [
            'mode' => 'split',
            'allocations' => [
                ['user_id' => (int) $repB['id'], 'count' => 3],
                ['user_id' => (int) $repInactive['id'], 'count' => 2],
            ],
        ]));
        $this->assertSame(5, $svc->ownedCustomerCount((int) $repA['id']));
        $this->assertSame(0, $svc->ownedCustomerCount((int) $repB['id']));

        // Split 2 -> Rep B, 3 -> Rep C succeeds atomically
        $splitRes = $svc->deleteWithReassignment($admin, (int) $repA['id'], [
            'mode' => 'split',
            'allocations' => [
                ['user_id' => (int) $repB['id'], 'count' => 2],
                ['user_id' => (int) $repC['id'], 'count' => 3],
            ],
        ]);
        $this->assertSame(5, $splitRes['transferred_count']);
        $this->assertSame(0, $svc->ownedCustomerCount((int) $repA['id']));
        $this->assertSame(2, $svc->ownedCustomerCount((int) $repB['id']));
        $this->assertSame(3, $svc->ownedCustomerCount((int) $repC['id']));
        $this->assertNotNull($this->db->fetchColumn('SELECT deleted_at FROM users WHERE id = ?', [(int) $repA['id']]));

        // Historical invoice still belongs to Rep A
        $this->assertSame((int) $repA['id'], (int) $this->db->fetchColumn('SELECT salesperson_id FROM invoices WHERE id = ?', [$invId]));

        // Mode = 'all' deletes Rep B and moves 2 customers to Rep C
        $allRes = $svc->deleteWithReassignment($admin, (int) $repB['id'], [
            'mode' => 'all',
            'target_user_id' => (int) $repC['id'],
        ]);
        $this->assertSame(2, $allRes['transferred_count']);
        $this->assertSame(5, $svc->ownedCustomerCount((int) $repC['id']));

        // Deleting rep with 0 customers succeeds cleanly
        $zeroRes = $svc->deleteWithReassignment($admin, (int) $repIdle['id']);
        $this->assertSame(0, $zeroRes['transferred_count']);
        $this->assertNotNull($this->db->fetchColumn('SELECT deleted_at FROM users WHERE id = ?', [(int) $repIdle['id']]));

        $this->assertSame(3, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM audit_logs WHERE action = 'staff.deleted'"));
    }
}
