<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Jalali;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\ProductService;
use Tests\DatabaseTestCase;

final class DashboardSearchAndGateTest extends DatabaseTestCase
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

    public function testJalaliMonthBoundsUtc(): void
    {
        // 2025-03-20 12:00:00 UTC = 1403/12/30 (leap year) -> Esfand 1403 has 30 days
        $bLeap = Jalali::monthBoundsUtc('2025-03-20 12:00:00');
        $this->assertSame('2025-03-20 20:30:00', $bLeap['end']); // 1404/01/01 00:00 Asia/Tehran (+03:30)

        // 2026-12-17 12:00:00 UTC = 1405/09/26 -> Azar 1405 (30 days)
        $bAzar = Jalali::monthBoundsUtc('2026-12-17 12:00:00');
        $this->assertTrue($bAzar['start'] < '2026-12-17 12:00:00');
        $this->assertTrue($bAzar['end'] > '2026-12-17 12:00:00');
    }

    public function testDashboardsAndQuickSearchRbac(): void
    {
        $root = $this->createTempDir('dash_test_');
        mkdir($root . '/storage/config', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $admin = $this->createActor('adm_d', 'super_admin', 'مدیرکل');
        $repA = $this->createActor('repa_d', 'sales_rep', 'فروشنده الف');
        $repB = $this->createActor('repb_d', 'sales_rep', 'فروشنده ب');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appA = $this->bootAs((int) $repA['id'], $root);
        $appB = $this->bootAs((int) $repB['id'], $root);

        $p = $appAdm->make(ProductService::class)->create($admin, ['sku' => 'LOW-1', 'name' => 'گز ویژه کم‌موجودی', 'price_retail' => 250000, 'stock_qty' => 4, 'low_stock_threshold' => 10]);
        $custSvc = $appAdm->make(CustomerService::class);
        $cA = $custSvc->create($repA, ['customer_type' => 'individual', 'full_name' => 'مشتری اختصاصی الف', 'channel' => 'in_person', 'phone' => '09123330001']);
        $cB = $custSvc->create($repB, ['customer_type' => 'organization', 'full_name' => 'مشتری محرمانه ب', 'company_name' => 'هلدینگ سری', 'channel' => 'b2b', 'phone' => '09123330002']);

        $invSvc = $appAdm->make(InvoiceService::class);
        $invA = $invSvc->create($repA, ['customer_id' => $cA['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $p['id'], 'quantity' => 1]], 'paid_amount' => 250000]);
        $invB = $invSvc->create($repB, ['customer_id' => $cB['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $p['id'], 'quantity' => 2]]]);
        // Draft proforma & cancelled invoice must NOT inflate finalized sales revenue
        $invSvc->create($repA, ['customer_id' => $cA['id'], 'doc_type' => 'proforma', 'items' => [['product_id' => $p['id'], 'quantity' => 1]]]);

        // Admin dashboard sees both & low stock alert
        $dAdm = $appAdm->handle(new Request('GET', '/dashboard'));
        $this->assertSame(200, $dAdm->status());
        $this->assertStringContains('داشبورد مدیریت', $dAdm->body());
        $this->assertStringContains('گز ویژه کم‌موجودی', $dAdm->body());
        $this->assertStringContains($invA['invoice_number'], $dAdm->body());
        $this->assertStringContains($invB['invoice_number'], $dAdm->body());

        // Rep A dashboard sees ONLY own data, NEVER Rep B's customer or invoice
        $dA = $appA->handle(new Request('GET', '/dashboard'));
        $this->assertSame(200, $dA->status());
        $this->assertStringContains('میز کار فروش', $dA->body());
        $this->assertStringContains($invA['invoice_number'], $dA->body());
        $this->assertStringNotContains($invB['invoice_number'], $dA->body());
        $this->assertStringNotContains('هلدینگ سری', $dA->body());

        // Root redirect for authenticated user -> /dashboard
        $rRoot = $appA->handle(new Request('GET', '/'));
        $this->assertSame(302, $rRoot->status());
        $this->assertSame('/dashboard', $rRoot->headers()['Location'] ?? '');

        // Quick search HTML & API: Rep A finds own customer & product, NOT Rep B's customer or invoice
        $sHtml = $appA->handle(new Request('GET', '/search', query: ['q' => 'مشتری']));
        $this->assertSame(200, $sHtml->status());
        $this->assertStringContains('مشتری اختصاصی الف', $sHtml->body());
        $this->assertStringNotContains('مشتری محرمانه ب', $sHtml->body());

        $sApi = $appA->handle(new Request('GET', '/api/v1/search', query: ['q' => 'هلدینگ'], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(200, $sApi->status());
        $payload = json_decode($sApi->body(), true)['data'];
        $this->assertSame([], $payload['customers']);
        $this->assertSame([], $payload['invoices']);

        // Rep A searching for Rep B's invoice number gets empty
        $sInv = $appA->handle(new Request('GET', '/api/v1/search', query: ['q' => $invB['invoice_number']], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame([], json_decode($sInv->body(), true)['data']['invoices']);

        // Rep B can find own company & shared product
        $sB = $appB->handle(new Request('GET', '/api/v1/search', query: ['q' => 'گز ویژه'], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertCount(1, json_decode($sB->body(), true)['data']['products']);
    }

    public function testMvpEndToEndAndHistoricalAttribution(): void
    {
        $root = $this->createTempDir('e2e_test_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/cache/mpdf', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $admin = $this->createActor('adm_e2e', 'super_admin', 'مدیرکل');
        $repA = $this->createActor('repa_e2e', 'sales_rep', 'کارشناس قدیم');
        $repB = $this->createActor('repb_e2e', 'sales_rep', 'کارشناس جدید');
        $appAdm = $this->bootAs((int) $admin['id'], $root);

        $prodSvc = $appAdm->make(ProductService::class);
        $custSvc = $appAdm->make(CustomerService::class);
        $invSvc = $appAdm->make(InvoiceService::class);
        $staffSvc = $appAdm->make(\App\Services\StaffService::class);
        $dashRepo = $appAdm->make(\App\Repositories\DashboardRepository::class);

        $p = $prodSvc->create($admin, ['sku' => 'E2E-1', 'name' => 'گز آردی ممتاز', 'price_retail' => 100000, 'stock_qty' => 20]);
        $org = $custSvc->create($repA, ['customer_type' => 'organization', 'full_name' => 'سعید کریمی', 'company_name' => 'شرکت آریا', 'channel' => 'b2b', 'phone' => '09128889999']);

        // Proforma -> stock stays 20 -> Finalize 5 units with 10% B2B tax -> stock 15, grand_total 550,000
        $prf = $invSvc->create($repA, ['customer_id' => $org['id'], 'doc_type' => 'proforma', 'channel' => 'b2b', 'items' => [['product_id' => $p['id'], 'quantity' => 5]], 'tax_percent' => '10']);
        $this->assertSame(20, (int) $prodSvc->findOrFail((int) $p['id'])['stock_qty']);
        $fin = $invSvc->finalizeProforma($repA, (int) $prf['id']);
        $this->assertSame(15, (int) $prodSvc->findOrFail((int) $p['id'])['stock_qty']);
        $this->assertSame(550000, (int) $fin['grand_total']);

        // Reassign & soft-delete Rep A -> Rep B owns customer, ZERO orphans, historical top-rep STILL credits Rep A!
        $staffSvc->deleteWithReassignment($admin, (int) $repA['id'], ['mode' => 'all', 'target_user_id' => (int) $repB['id']]);
        $orphans = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND assigned_to = ?', [(int) $repA['id']]);
        $this->assertSame(0, $orphans);
        $summary = $dashRepo->adminSummary();
        $this->assertSame('کارشناس قدیم', $summary['top_reps'][0]['salesperson_name_snapshot'] ?? '');
        $this->assertSame(550000, (int) ($summary['top_reps'][0]['total'] ?? 0));

        // Cancel invoice -> stock returns to 20
        $invSvc->cancel($admin, (int) $fin['id'], 'آزمون پایان به پایان');
        $this->assertSame(20, (int) $prodSvc->findOrFail((int) $p['id'])['stock_qty']);
    }

    public function testRepoHygiene(): void
    {
        $repo = dirname(__DIR__, 2);
        // Zero CDN references in views/assets
        $scanDirs = [$repo . '/app/Views', $repo . '/resources'];
        foreach ($scanDirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $c = (string) file_get_contents($file->getPathname());
                $this->assertTrue(preg_match('#https?://(cdn\.|fonts\.googleapis|unpkg\.|cdnjs\.)#i', $c) !== 1, 'External CDN URL found in ' . $file->getPathname());
            }
        }
        // Sensitive dir deny-all guards exist
        foreach (['app', 'database', 'storage', 'cli', 'cron', 'vendor', 'docs', 'tests', 'resources'] as $d) {
            $this->assertTrue(is_file($repo . "/{$d}/.htaccess"), "Missing {$d}/.htaccess");
            $this->assertTrue(is_file($repo . "/{$d}/index.php"), "Missing {$d}/index.php");
        }
        // README & bundled vendor autoload present
        $this->assertTrue(is_file($repo . '/README.md'));
        $this->assertTrue(is_file($repo . '/vendor/autoload.php'));
    }
}
