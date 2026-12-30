<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\AnnouncementRepository;
use App\Repositories\BotLogRepository;
use App\Repositories\CustomerRepository;
use App\Repositories\CustomerTagRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\JobRepository;
use App\Repositories\OrganizationRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\BotNotificationService;
use App\Services\CustomerExportService;
use App\Services\CustomerService;
use App\Services\FinanceService;
use App\Services\FollowupService;
use App\Services\InvoiceService;
use App\Services\ProductBatchService;
use App\Services\ProductImportService;
use App\Services\ProductService;
use App\Services\QueueWorkerService;
use App\Services\SettingService;
use Tests\DatabaseTestCase;

/**
 * P3-T06: one continuous cross-module lifecycle —
 * import -> batch -> B2B customer/tags/follow-up -> taxed invoice ->
 * installments + Sayadi check -> loyalty -> exports -> announcement ->
 * bot queue -> audit trail -> backup/restore, plus HTTP route smoke.
 */
final class Phase3E2eRegressionTest extends DatabaseTestCase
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

    /** @return array{0:\App\Core\App,1:string} */
    private function bootAs(int $userId, string $root): array
    {
        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return [$app, $app->make(Csrf::class)->token()];
    }

    private function makeRoot(): string
    {
        $root = $this->createTempDir('p3_e2e_');
        foreach (['storage/config', 'storage/cache/ratelimit', 'storage/cache/mpdf', 'storage/cache/imports', 'storage/uploads/private/checks', 'storage/backups'] as $dir) {
            mkdir($root . '/' . $dir, 0755, true);
        }
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    public function testFullCrossModuleLifecycle(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_e2e', 'super_admin', 'مدیر کل');
        $manager = $this->createActor('mgr_e2e', 'sales_manager', 'مدیر فروش');
        $rep = $this->createActor('rep_e2e', 'sales_rep', 'فروشنده');
        [$appAdmin] = $this->bootAs((int) $admin['id'], $root);
        [$appMgr] = $this->bootAs((int) $manager['id'], $root);
        [$appRep, $tokRep] = $this->bootAs((int) $rep['id'], $root);

        // 1) Bulk-import the catalog product, then add an expiry batch synced to stock.
        $imp = $appAdmin->make(ProductImportService::class);
        $csv = implode(',', array_keys(ProductImportService::COLUMNS)) . "\n"
            . implode(',', ['E2E-1', 'گز وارداتی پسته‌ای', '800000', '750000', '700000', '20', '5', 'جعبه', 'لقمه‌ای', 'پسته', '40', '450', 'کادویی', 'شرح کالا']) . "\n";
        $prev = $imp->stagePreview($csv, 'catalog.csv', 'upsert');
        $this->assertSame(1, $prev['valid_count']);
        $imported = $imp->commit($admin, $prev['token']);
        $this->assertSame(1, $imported['created']);
        $productId = (int) $this->db->fetchColumn("SELECT id FROM products WHERE sku = 'E2E-1'");

        $appAdmin->make(ProductBatchService::class)->create($admin, $productId, [
            'batch_code' => 'E2E-B1', 'expiry_date' => gmdate('Y-m-d', strtotime('+30 days')), 'quantity' => 5, 'sync_stock' => '1',
        ]);
        $this->assertSame(25, (int) $appAdmin->make(ProductService::class)->findOrFail($productId)['stock_qty']);

        // 2) B2B organization customer owned by the rep + profile, contact, tag, follow-up.
        $custSvc = $appAdmin->make(CustomerService::class);
        $org = $custSvc->create($rep, [
            'customer_type' => 'organization', 'full_name' => 'مدیر خرید نمونه', 'company_name' => 'شرکت نمونه گز',
            'channel' => 'b2b', 'phone' => '09135001111',
        ]);
        $orgId = (int) $org['id'];
        $orgRepo = $appAdmin->make(OrganizationRepository::class);
        $orgRepo->upsertProfile($orgId, ['economic_code' => '411122233344', 'credit_limit' => 100000000, 'custom_discount_percent' => 5]);
        $orgRepo->addContact($orgId, ['full_name' => 'مهندس تدارکات', 'job_title' => 'تدارکات', 'phone' => '09135002222', 'is_primary' => true]);
        $tags = $appAdmin->make(CustomerTagRepository::class);
        $nowruz = $tags->listAll()[0];
        $tags->syncForCustomer($orgId, [(int) $nowruz['id']]);
        $this->assertCount(1, $tags->forCustomer($orgId));
        $followup = $appAdmin->make(FollowupService::class)->create($rep, $orgId, [
            'title' => 'پیگیری سفارش نوروزی', 'followup_type' => 'call', 'due_date' => '1405/10/20',
        ]);
        $this->assertTrue(!empty($followup), 'follow-up was not created');

        // 3) Taxed B2B invoice at wholesale price: 2 x 700,000 = 1,400,000 + 10% tax.
        $invSvc = $appAdmin->make(InvoiceService::class);
        $inv = $invSvc->create($rep, [
            'customer_id' => $orgId, 'doc_type' => 'invoice', 'tax_percent' => '10',
            'items' => [['product_id' => $productId, 'quantity' => 2]],
        ]);
        $this->assertSame(1400000, (int) $inv['subtotal']);
        $this->assertSame(140000, (int) $inv['tax_amount']);
        $this->assertSame(1540000, (int) $inv['grand_total']);
        $this->assertSame(23, (int) $appAdmin->make(ProductService::class)->findOrFail($productId)['stock_qty']);

        // 4) Installments (down payment + 2 x 500,000) and a cleared Sayadi check settle it.
        $finSvc = $appAdmin->make(FinanceService::class);
        $finSvc->createInstallmentPlan($rep, (int) $inv['id'], [
            'down_payment' => 540000, 'installment_count' => 2, 'first_due_date' => '1405/10/15',
        ]);
        $insts = $appAdmin->make(FinanceRepository::class)->listInstallmentsForInvoice((int) $inv['id']);
        $finSvc->markInstallmentPaid($rep, (int) $insts[0]['id']);
        $mid = $invSvc->findForView($rep, (int) $inv['id'])['invoice'];
        $this->assertSame(1040000, (int) $mid['paid_amount']);
        $this->assertSame('partial', $mid['payment_status']);

        $pngTmp = $root . '/check.png';
        file_put_contents($pngTmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $checkId = $finSvc->createCheck($rep, (int) $inv['id'], [
            'check_number' => '202', 'sayadi_id' => '1234567890123456', 'bank_name' => 'ملی', 'amount' => 500000, 'due_date' => '1405/11/15',
        ], ['tmp_name' => $pngTmp, 'error' => UPLOAD_ERR_OK, 'name' => 'check.png']);
        $finSvc->updateCheckStatus($rep, $checkId, 'cleared');
        $done = $invSvc->findForView($rep, (int) $inv['id'])['invoice'];
        $this->assertSame(1540000, (int) $done['paid_amount']);
        $this->assertSame('paid', $done['payment_status']);

        // 5) Loyalty auto-assignment after the finalized purchase (bronze: min 1 order).
        $custAfter = $appAdmin->make(CustomerRepository::class)->findById($orgId, null);
        $this->assertNotNull($custAfter['loyalty_tier_id']);
        $this->assertSame('برنزی', $custAfter['loyalty_tier_name'] ?? $this->db->fetchColumn('SELECT name_fa FROM loyalty_tiers WHERE id = ?', [$custAfter['loyalty_tier_id']]));

        // 6) Exports: customer CSV carries purchased products; XLSX/PDF signatures valid;
        //    the sales report CSV contains this invoice.
        $expSvc = $appAdmin->make(CustomerExportService::class);
        $csvOut = $expSvc->export($admin, 'csv', [], [], ['full_name', 'company_name', 'purchased_products']);
        $this->assertTrue($csvOut['count'] >= 1);
        $this->assertStringContains('گز وارداتی پسته‌ای (×2)', $csvOut['bytes']);
        $xlsxOut = $expSvc->export($admin, 'xlsx', [], [], ['full_name']);
        $this->assertTrue(str_starts_with($xlsxOut['bytes'], 'PK'));
        $pdfOut = $expSvc->export($admin, 'pdf', [], [], ['full_name']);
        $this->assertTrue(str_starts_with($pdfOut['bytes'], '%PDF-'));

        $salesCsv = $appRep->handle(new Request('GET', '/reports/export-sales', query: ['format' => 'csv']));
        $this->assertSame(200, $salesCsv->status());
        $this->assertStringContains((string) $inv['invoice_number'], $salesCsv->body());

        // 7) Targeted announcement: unread 1 -> read via HTTP -> unread 0.
        $annId = $appAdmin->make(AnnouncementRepository::class)->create([
            'title' => 'اعلان E2E', 'body' => 'متن اعلان', 'priority' => 'normal', 'target_type' => 'user',
            'target_user_id' => $rep['id'], 'author_name_snapshot' => 'مدیر کل',
        ]);
        $unread1 = json_decode($appRep->handle(new Request('GET', '/api/v1/announcements/unread-count', server: ['HTTP_ACCEPT' => 'application/json']))->body(), true)['data']['count'] ?? -1;
        $this->assertSame(1, (int) $unread1);
        $readRes = $appRep->handle(new Request('POST', '/announcements/' . $annId . '/read', post: ['_token' => $tokRep], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(302, $readRes->status());
        $unread0 = json_decode($appRep->handle(new Request('GET', '/api/v1/announcements/unread-count', server: ['HTTP_ACCEPT' => 'application/json']))->body(), true)['data']['count'] ?? -1;
        $this->assertSame(0, (int) $unread0);

        // 8) Bot queue: enabling Bale makes the next customer creation enqueue a job,
        //    delivered by the worker through a fake transport without token leakage.
        $settings = $appAdmin->make(SettingService::class);
        $crypto = $appAdmin->make(Crypto::class);
        $jobs = $appAdmin->make(JobRepository::class);
        $logs = $appAdmin->make(BotLogRepository::class);
        $audit = $appAdmin->make(AuditLogger::class);
        $secret = '555555:E2E_SECRET_TOKEN';
        $sent = 0;
        $bots = new BotNotificationService($settings, $crypto, $jobs, $logs, $audit, function (string $url, array $payload) use (&$sent): array {
            $sent++;
            return ['ok' => true, 'status' => 200, 'body' => '{"ok":true}', 'error' => null];
        });
        $bots->saveConfig($admin, ['bale_enabled' => '1', 'bale_token' => $secret, 'bale_chat_id' => '606060', 'bale_base_url' => 'https://tapi.bale.ai']);
        $pendingBefore = $jobs->counts()['pending'] ?? 0;
        $appAdmin->make(CustomerService::class)->create($rep, [
            'customer_type' => 'individual', 'full_name' => 'مشتری رویداد بات', 'channel' => 'online', 'phone' => '09135003333',
        ]);
        $this->assertSame($pendingBefore + 1, $jobs->counts()['pending'] ?? 0);
        $stats = (new QueueWorkerService($jobs, $bots))->processBatch(10);
        $this->assertSame(1, $stats['succeeded']);
        $this->assertSame(1, $sent);
        foreach ($logs->listRecent(5) as $log) {
            $this->assertStringNotContains($secret, (string) ($log['error_message'] ?? ''));
            $this->assertSame('sent', $log['status']);
        }

        // 9) Audit trail covers the whole lifecycle.
        $actions = $this->db->fetchAll('SELECT DISTINCT action FROM audit_logs');
        $actionNames = array_column($actions, 'action');
        foreach (['customer.created', 'invoice.created', 'installment.plan_created', 'installment.paid', 'check.created', 'check.status_changed', 'product.bulk_imported'] as $expected) {
            $this->assertContains($expected, $actionNames, 'audit action missing: ' . $expected);
        }

        // HTTP smoke over the main surfaces (manager + rep + admin areas).
        foreach (['/dashboard', '/customers', '/invoices', '/products', '/reports', '/finance/receivables', '/followups', '/loyalty', '/announcements'] as $path) {
            $this->assertSame(200, $appMgr->handle(new Request('GET', $path))->status(), $path);
        }
        foreach (['/system/audit-logs', '/system/backups', '/integrations/bots', '/system/jobs', '/settings', '/staff'] as $path) {
            $this->assertSame(200, $appAdmin->handle(new Request('GET', $path))->status(), $path);
        }
        $this->assertSame(200, $appRep->handle(new Request('GET', '/search', query: ['q' => 'گز']))->status());
        $this->assertSame(200, $appRep->handle(new Request('GET', '/api/v1/search', query: ['q' => 'گز'], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // 10) Pure-PHP backup taken now; tampering afterwards is rolled back by restore.
        $bkSvc = $appAdmin->make(BackupService::class);
        $bk = $bkSvc->createBackup($admin);
        $this->db->execute('UPDATE customers SET full_name = ? WHERE id = ?', ['خراب‌کاری', $orgId]);
        $this->assertSame('خراب‌کاری', (string) $this->db->fetchColumn('SELECT full_name FROM customers WHERE id = ?', [$orgId]));
        $bkSvc->restoreBackup($admin, $bk['filename']);
        $this->assertSame('مدیر خرید نمونه', (string) $this->db->fetchColumn('SELECT full_name FROM customers WHERE id = ?', [$orgId]));
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM invoices WHERE id = ?', [$inv['id']]));
        $this->assertSame('cleared', (string) $this->db->fetchColumn('SELECT status FROM checks WHERE id = ?', [$checkId]));
        $this->assertSame(23, (int) $appAdmin->make(ProductService::class)->findOrFail($productId)['stock_qty']);
    }
}
