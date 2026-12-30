<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Session;
use App\Repositories\LoyaltyTierRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\LoyaltyService;
use App\Services\ProductService;
use Tests\DatabaseTestCase;

/**
 * P3-T05: deterministic performance regression tests based on query counts
 * (never wall-clock timings), plus a migration index presence audit.
 */
final class Phase3PerformanceTest extends DatabaseTestCase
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
        $root = $this->createTempDir('p3_perf_');
        foreach (['storage/config', 'storage/cache/ratelimit', 'storage/cache/mpdf', 'storage/cache/imports', 'storage/uploads/private/checks'] as $dir) {
            mkdir($root . '/' . $dir, 0755, true);
        }
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    public function testRecalculateAllIsBatchedAndCorrect(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_p3p', 'super_admin', 'مدیر کل');
        $rep = $this->createActor('rep_p3p', 'sales_rep', 'فروشنده');
        $app = $this->bootAs((int) $admin['id'], $root);

        $prodSvc = $app->make(ProductService::class);
        $custSvc = $app->make(CustomerService::class);
        $invSvc = $app->make(InvoiceService::class);

        $p6m = $prodSvc->create($admin, ['sku' => 'PERF-6M', 'name' => 'گز شش میلیونی', 'price_retail' => 6000000, 'stock_qty' => 10000]);
        $p4m = $prodSvc->create($admin, ['sku' => 'PERF-4M', 'name' => 'گز چهار میلیونی', 'price_retail' => 4000000, 'stock_qty' => 10000]);

        $buy = static function (int $customerId, int $productId, int $invoiceCount) use ($rep, $invSvc): void {
            for ($i = 0; $i < $invoiceCount; $i++) {
                $invSvc->create($rep, [
                    'customer_id' => $customerId, 'doc_type' => 'invoice',
                    'items' => [['product_id' => $productId, 'quantity' => 1]],
                ]);
            }
        };

        // 40 customers across the seeded tier thresholds:
        // bronze (0/1, 6M/1), silver (5M/3, 18M/3), gold (20M/6, 24M/6), none (0 orders).
        for ($i = 0; $i < 10; $i++) {
            $c = $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'بدون خرید ' . $i, 'channel' => 'in_person', 'phone' => '0913400' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
        }
        for ($i = 0; $i < 10; $i++) {
            $c = $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'برنزی ' . $i, 'channel' => 'in_person', 'phone' => '0913410' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
            $buy((int) $c['id'], (int) $p6m['id'], 1);
        }
        for ($i = 0; $i < 10; $i++) {
            $c = $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'نقره‌ای ' . $i, 'channel' => 'in_person', 'phone' => '0913420' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
            $buy((int) $c['id'], (int) $p6m['id'], 3);
        }
        for ($i = 0; $i < 10; $i++) {
            $c = $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'طلایی ' . $i, 'channel' => 'in_person', 'phone' => '0913430' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
            $buy((int) $c['id'], (int) $p4m['id'], 6);
        }

        $tiers = $app->make(LoyaltyTierRepository::class)->listAll();
        $bySlug = [];
        foreach ($tiers as $t) {
            $bySlug[$t['slug']] = (int) $t['id'];
        }
        $this->assertArrayHasKey('bronze', $bySlug);
        $this->assertArrayHasKey('diamond', $bySlug);

        // Corrupt every assignment, then batch-recalculate.
        $this->db->execute('UPDATE customers SET loyalty_tier_id = ?', [$bySlug['diamond']]);
        $loyalty = $app->make(LoyaltyService::class);

        $this->db->resetQueryCount();
        $count = $loyalty->recalculateAll($admin);
        $queries = $this->db->queryCount();

        $this->assertSame(40, $count);
        // One tier load + one grouped aggregate + one UPDATE per tier group + audit.
        // The pre-P3 implementation needed ~3 queries per customer (>120 here).
        $this->assertTrue($queries <= 15, 'recalculateAll used ' . $queries . ' queries for 40 customers (expected <= 15)');

        $tierCounts = $this->db->fetchAll('SELECT loyalty_tier_id, COUNT(*) AS cnt FROM customers WHERE deleted_at IS NULL GROUP BY loyalty_tier_id');
        $counts = [];
        foreach ($tierCounts as $r) {
            $counts[$r['loyalty_tier_id'] === null ? 'null' : (int) $r['loyalty_tier_id']] = (int) $r['cnt'];
        }
        $this->assertSame(10, $counts['null'] ?? 0);
        $this->assertSame(10, $counts[$bySlug['bronze']] ?? 0);
        $this->assertSame(10, $counts[$bySlug['silver']] ?? 0);
        $this->assertSame(10, $counts[$bySlug['gold']] ?? 0);

        // Idempotent: a second run changes nothing and stays cheap (no group updates).
        $this->db->resetQueryCount();
        $loyalty->recalculateAll($admin);
        $this->assertTrue($this->db->queryCount() <= 8, 'idempotent recalculateAll used ' . $this->db->queryCount() . ' queries');
    }

    public function testHotPathIndexesExistInMigrations(): void
    {
        $sql = '';
        foreach (glob(CRM_ROOT . '/database/migrations/*.sql') as $file) {
            $sql .= (string) file_get_contents($file) . "\n";
        }

        // Indexes backing the documented hot queries: rep scoping, invoice/customer
        // lookups, duplicate checks, follow-up and finance due queues, job polling,
        // announcement targeting, batch expiry and audit filtering.
        foreach ([
            'idx_jobs_poll',
            'idx_cust_assigned',
            'idx_cust_phone_norm',
            'idx_cust_national_id',
            'idx_cust_loyalty',
            'idx_inv_customer',
            'idx_inv_salesperson',
            'idx_inv_status',
            'idx_inv_issued',
            'idx_cfup_assigned_status',
            'idx_cfup_customer',
            'idx_inst_due',
            'idx_chk_status_due',
            'idx_chk_sayadi',
            'idx_ann_target',
            'idx_pbatch_expiry',
            'idx_audit_actor',
            'idx_users_username',
        ] as $index) {
            $this->assertStringContains($index, $sql, 'missing index ' . $index);
        }
    }

    public function testDashboardAndCustomerListQueryCountsStayBounded(): void
    {
        $root = $this->makeRoot();
        $manager = $this->createActor('mgr_p3p', 'sales_manager', 'مدیر فروش');
        $rep = $this->createActor('rep_p3q', 'sales_rep', 'فروشنده');
        $appMgr = $this->bootAs((int) $manager['id'], $root);
        $appRep = $this->bootAs((int) $rep['id'], $root);

        $prod = $appMgr->make(ProductService::class)->create($manager, ['sku' => 'PERF-DASH', 'name' => 'گز داشبورد', 'price_retail' => 100000, 'stock_qty' => 500]);
        $custSvc = $appMgr->make(CustomerService::class);
        $invSvc = $appMgr->make(InvoiceService::class);
        for ($i = 0; $i < 15; $i++) {
            $c = $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'مشتری perf ' . $i, 'channel' => 'in_person', 'phone' => '0913440' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
            $invSvc->create($rep, ['customer_id' => $c['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 1]]]);
        }

        // Paginated customer list: count + page + lookups must stay O(page), not O(rows).
        $this->db->resetQueryCount();
        $page = $custSvc->list($manager, [], 1, 10);
        $listQueries = $this->db->queryCount();
        $this->assertSame(15, $page['total']);
        $this->assertCount(10, $page['items']);
        $this->assertTrue($listQueries <= 12, 'customer list used ' . $listQueries . ' queries for a 10-row page');

        // Manager dashboard renders in a bounded number of aggregate queries.
        $this->db->resetQueryCount();
        $dash = $appMgr->handle(new \App\Core\Request('GET', '/dashboard'));
        $this->assertSame(200, $dash->status());
        $dashQueries = $this->db->queryCount();
        $this->assertTrue($dashQueries <= 40, 'dashboard used ' . $dashQueries . ' queries (expected <= 40)');
    }
}
