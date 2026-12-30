<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Jalali;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\BotLogRepository;
use App\Repositories\JobRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\BotNotificationService;
use App\Services\CustomerService;
use App\Services\FinanceService;
use App\Services\InvoiceService;
use App\Services\ProductImportService;
use App\Services\ProductService;
use App\Services\QueueWorkerService;
use App\Services\SettingService;
use App\Services\StaffService;
use Tests\DatabaseTestCase;

/**
 * P3-T03: tax boundaries, double finalize/cancel, over-stock, staff-split
 * boundaries, bounced-check reconciliation, malformed imports, Jalali leap
 * years, subfolder BASE_PATH, and bot-offline backoff/redaction.
 */
final class Phase3EdgeCasesTest extends DatabaseTestCase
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
        $root = $this->createTempDir('p3_edge_');
        foreach (['storage/config', 'storage/cache/ratelimit', 'storage/cache/mpdf', 'storage/cache/imports', 'storage/uploads/private/checks', 'storage/backups'] as $dir) {
            mkdir($root . '/' . $dir, 0755, true);
        }
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    /** @return array{0:array,1:array,2:\App\Core\App,string} [admin, rep, app, root] */
    private function actors(string $prefix): array
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_' . $prefix, 'super_admin', 'مدیر کل');
        $rep = $this->createActor('rep_' . $prefix, 'sales_rep', 'فروشنده');
        $app = $this->bootAs((int) $admin['id'], $root);
        return [$admin, $rep, $app, $root];
    }

    public function testTaxBoundariesForIndividualsAndOrganizations(): void
    {
        // Pure calculation edges (deterministic, server-side).
        $half = InvoiceService::calculateTotals([['quantity' => 1, 'unit_price' => 150]], 0, '5', 0, 'organization');
        $this->assertSame(8, $half['tax_amount']); // round(7.5) half-up
        $this->assertSame(158, $half['grand_total']);

        $pct = InvoiceService::calculateTotals([['quantity' => 1, 'unit_price' => 1000000]], 0, '9.5', 0, 'organization');
        $this->assertSame(95000, $pct['tax_amount']);

        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals(
            [['quantity' => 1, 'unit_price' => 1000]], 0, '9.555', 0, 'organization'
        ));
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals(
            [['quantity' => 1, 'unit_price' => 1000]], 0, '100.01', 0, 'organization'
        ));
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals(
            [['quantity' => 1, 'unit_price' => 1000]], 1001, '0', 0, 'organization'
        ));
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals(
            [['quantity' => 1, 'unit_price' => 1000]], 0, '0', 0, 'organization', 1001
        ));

        [$admin, $rep, $app] = $this->actors('tax');
        $prod = $app->make(ProductService::class)->create($admin, ['sku' => 'EDGE-TAX', 'name' => 'گز مالیاتی', 'price_retail' => 1000000, 'stock_qty' => 10]);
        $custSvc = $app->make(CustomerService::class);
        $individual = $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'حقیقی مالیاتی', 'channel' => 'in_person', 'phone' => '09130001110']);
        $org = $custSvc->create($rep, ['customer_type' => 'organization', 'full_name' => 'رابط سازمان', 'company_name' => 'شرکت مالیاتی', 'channel' => 'b2b', 'phone' => '09130001111']);
        $invSvc = $app->make(InvoiceService::class);

        // Individuals: any positive tax is rejected outright.
        $this->assertThrows(ValidationException::class, static fn() => $invSvc->create($rep, [
            'customer_id' => $individual['id'], 'doc_type' => 'invoice', 'tax_percent' => '10',
            'items' => [['product_id' => $prod['id'], 'quantity' => 1]],
        ]));

        // Organizations at 100% tax on (subtotal - discount): 2,000,000 - 500,000 = 1,500,000 base.
        $orgInv = $invSvc->create($rep, [
            'customer_id' => $org['id'], 'doc_type' => 'invoice', 'tax_percent' => '100', 'discount_amount' => 500000,
            'items' => [['product_id' => $prod['id'], 'quantity' => 2]],
        ]);
        $this->assertSame(2000000, (int) $orgInv['subtotal']);
        $this->assertSame(1500000, (int) $orgInv['tax_amount']);
        $this->assertSame(3000000, (int) $orgInv['grand_total']);

        // Discount consuming the whole subtotal zeroes the taxable base (never negative tax).
        $freeInv = $invSvc->create($rep, [
            'customer_id' => $org['id'], 'doc_type' => 'invoice', 'tax_percent' => '25', 'discount_amount' => 1000000,
            'items' => [['product_id' => $prod['id'], 'quantity' => 1]],
        ]);
        $this->assertSame(0, (int) $freeInv['tax_amount']);
        $this->assertSame(0, (int) $freeInv['grand_total']);
    }

    public function testDoubleFinalizeCancelAndOverStockAreSafe(): void
    {
        [$admin, $rep, $app] = $this->actors('stk');
        $prodSvc = $app->make(ProductService::class);
        $prod = $prodSvc->create($admin, ['sku' => 'EDGE-STK', 'name' => 'گز انبار', 'price_retail' => 100000, 'stock_qty' => 10]);
        $cust = $app->make(CustomerService::class)->create($rep, ['customer_type' => 'individual', 'full_name' => 'خریدار انبار', 'channel' => 'in_person', 'phone' => '09130002220']);
        $invSvc = $app->make(InvoiceService::class);
        $stock = static fn(): int => (int) $prodSvc->findOrFail((int) $prod['id'])['stock_qty'];

        // Over-stock finalized invoice: conflict, no document, no stock change.
        $invoicesBefore = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM invoices');
        $this->assertThrows(ConflictException::class, static fn() => $invSvc->create($rep, [
            'customer_id' => $cust['id'], 'doc_type' => 'invoice',
            'items' => [['product_id' => $prod['id'], 'quantity' => 11]],
        ]));
        $this->assertSame(10, $stock());
        $this->assertSame($invoicesBefore, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM invoices'));

        // Proforma holds no stock; finalize deducts exactly once.
        $pro = $invSvc->create($rep, [
            'customer_id' => $cust['id'], 'doc_type' => 'proforma',
            'items' => [['product_id' => $prod['id'], 'quantity' => 3]],
        ]);
        $this->assertSame(10, $stock());
        $finalized = $invSvc->finalizeProforma($rep, (int) $pro['id']);
        $this->assertSame('finalized', $finalized['status']);
        $this->assertSame(7, $stock());

        // Second finalize: conflict, stock untouched.
        $this->assertThrows(ConflictException::class, static fn() => $invSvc->finalizeProforma($rep, (int) $pro['id']));
        $this->assertSame(7, $stock());

        // Cancel restores exactly once; second cancel conflicts.
        $invSvc->cancel($admin, (int) $pro['id'], 'ابطال تست لبه');
        $this->assertSame(10, $stock());
        $this->assertThrows(ConflictException::class, static fn() => $invSvc->cancel($admin, (int) $pro['id'], 'ابطال دوباره'));
        $this->assertSame(10, $stock());
    }

    public function testStaffSplitBoundaryValidation(): void
    {
        $ids = [11, 12, 13];
        $always = static fn(int $id): bool => true;
        $never = static fn(int $id): bool => false;

        // Over-allocation and under-allocation both break the exact-sum rule.
        $this->assertThrows(ValidationException::class, static fn() => StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'split', 'allocations' => [['user_id' => 7, 'count' => 4]],
        ], $always));
        $this->assertThrows(ValidationException::class, static fn() => StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'split', 'allocations' => [['user_id' => 7, 'count' => 2]],
        ], $always));

        // Self-target is invalid in both modes.
        $this->assertThrows(ValidationException::class, static fn() => StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'all', 'target_user_id' => 5,
        ], $always));
        $this->assertThrows(ValidationException::class, static fn() => StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'split', 'allocations' => [['user_id' => 5, 'count' => 3]],
        ], $always));

        // Inactive/deleted target (validator false) is invalid.
        $this->assertThrows(ValidationException::class, static fn() => StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'all', 'target_user_id' => 9,
        ], $never));

        // Map mode must cover every owned customer.
        $this->assertThrows(ValidationException::class, static fn() => StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'split', 'map' => [11 => 7, 12 => 7],
        ], $always));

        // Happy path: deterministic ascending distribution.
        $grouped = StaffService::resolveReassignmentPlan(5, $ids, [
            'mode' => 'split', 'allocations' => [['user_id' => 7, 'count' => 2], ['user_id' => 8, 'count' => 1]],
        ], $always);
        $this->assertSame([11, 12], $grouped[7]);
        $this->assertSame([13], $grouped[8]);
    }

    public function testBouncedCheckReconcilesPaidAmount(): void
    {
        [$admin, $rep, $app] = $this->actors('chk');
        $prod = $app->make(ProductService::class)->create($admin, ['sku' => 'EDGE-CHK', 'name' => 'گز چکی', 'price_retail' => 1000000, 'stock_qty' => 5]);
        $cust = $app->make(CustomerService::class)->create($rep, ['customer_type' => 'individual', 'full_name' => 'خریدار چکی', 'channel' => 'in_person', 'phone' => '09130003330']);
        $invSvc = $app->make(InvoiceService::class);
        $inv = $invSvc->create($rep, ['customer_id' => $cust['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 1]]]);
        $finSvc = $app->make(FinanceService::class);
        $paid = static fn(): int => (int) $invSvc->findForView($rep, (int) $inv['id'])['invoice']['paid_amount'];

        $checkId = $finSvc->createCheck($rep, (int) $inv['id'], [
            'check_number' => '55', 'sayadi_id' => '5555555555555555', 'bank_name' => 'ملی', 'amount' => 400000, 'due_date' => '1405/11/15',
        ]);
        $this->assertSame(0, $paid()); // pending checks do not count as paid

        $finSvc->updateCheckStatus($rep, $checkId, 'cleared');
        $this->assertSame(400000, $paid());

        // Bounced: reconciliation removes it from paid_amount again.
        $finSvc->updateCheckStatus($rep, $checkId, 'bounced');
        $this->assertSame(0, $paid());
        $row = $invSvc->findForView($rep, (int) $inv['id'])['invoice'];
        $this->assertSame('unpaid', $row['payment_status']);

        // Back to cleared restores the paid amount.
        $finSvc->updateCheckStatus($rep, $checkId, 'cleared');
        $this->assertSame(400000, $paid());

        // Unknown status is a validation error, not a silent no-op.
        $this->assertThrows(ValidationException::class, static fn() => $finSvc->updateCheckStatus($rep, $checkId, 'unknown-status'));
        $this->assertSame(400000, $paid());

        // Deleting the check removes its contribution.
        $finSvc->deleteCheck($rep, $checkId);
        $this->assertSame(0, $paid());
    }

    public function testMalformedExcelAndCsvImportsRejectedCleanly(): void
    {
        [$admin, $rep, $app] = $this->actors('imp');
        $imp = $app->make(ProductImportService::class);
        $productsBefore = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL');

        $this->assertThrows(ValidationException::class, static fn() => $imp->stagePreview('', 'empty.csv'));
        $this->assertThrows(ValidationException::class, static fn() => $imp->stagePreview('whatever', 'old.xls'));
        $this->assertThrows(ValidationException::class, static fn() => $imp->stagePreview(random_bytes(2048), 'garbage.xlsx'));
        $this->assertThrows(ValidationException::class, static fn() => $imp->stagePreview("sku,name\n", 'header-only.csv'));

        // Over the 2000-row cap.
        $lines = [implode(',', array_keys(ProductImportService::COLUMNS))];
        for ($i = 1; $i <= 2001; $i++) {
            $lines[] = 'IMPX-' . $i . ',گز,1000,,,,,,,,,,,';
        }
        $tooMany = implode("\n", $lines);
        $this->assertThrows(ValidationException::class, static fn() => $imp->stagePreview($tooMany, 'huge.csv'));

        // One invalid row: preview reports the error and commit refuses all-invalid files.
        $badCsv = implode(',', array_keys(ProductImportService::COLUMNS)) . "\n"
            . implode(',', ['!', 'کد نامعتبر', '-100', '0', '0', '0', '0', '', '', '', '', '', '', '']) . "\n";
        $prev = $imp->stagePreview($badCsv, 'bad.csv', 'upsert');
        $this->assertSame(1, $prev['total_rows']);
        $this->assertSame(0, $prev['valid_count']);
        $this->assertSame(1, $prev['error_count']);
        $this->assertThrows(ValidationException::class, static fn() => $imp->commit($admin, $prev['token']));
        $this->assertSame($productsBefore, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL'));
    }

    public function testJalaliLeapBoundariesAndSubfolderBasePath(): void
    {
        $this->assertTrue(Jalali::isLeapYear(1399));
        $this->assertTrue(Jalali::isLeapYear(1403));
        $this->assertFalse(Jalali::isLeapYear(1404));
        $this->assertTrue(Jalali::isLeapYear(1408));

        $this->assertTrue(Jalali::isValidDate(1403, 12, 30));
        $this->assertTrue(Jalali::isValidDate(1408, 12, 30));
        $this->assertFalse(Jalali::isValidDate(1404, 12, 30));
        $this->assertTrue(Jalali::isValidDate(1404, 12, 29));
        $this->assertFalse(Jalali::isValidDate(1405, 13, 1));
        $this->assertFalse(Jalali::isValidDate(1405, 1, 0));

        $this->assertSame('2025-03-21', Jalali::fromJalali('1404/01/01'));
        $this->assertSame('2025-03-20', Jalali::fromJalali('1403/12/30'));

        // 2025-03-19 20:30 UTC == 1403/12/30 00:00 Tehran; next midnight is Nowruz 1404.
        $bounds = Jalali::dayBoundsUtc('2025-03-20 12:00:00');
        $this->assertSame('2025-03-19 20:30:00', $bounds['start']);
        $this->assertSame('2025-03-20 20:30:00', $bounds['end']);
        $esfand = Jalali::monthBoundsUtc('2025-03-20 12:00:00');
        $this->assertSame(1403, $esfand['year']);
        $this->assertSame(12, $esfand['month']);
        $this->assertSame('2025-03-20 20:30:00', $esfand['end']);

        // Subfolder install: BASE_PATH is stripped from routing paths and kept in full paths.
        $req = new Request('GET', '/crm/customers/42', basePath: '/crm');
        $this->assertSame('/customers/42', $req->path());
        $this->assertSame('/crm/customers/42', $req->fullPath());
        $this->assertSame('/crm', $req->basePath());

        $post = new Request('POST', '/crm/customers', server: [
            'HTTP_HOST' => 'example.test',
            'HTTP_REFERER' => 'https://example.test/crm/customers?page=2',
        ], basePath: '/crm');
        $this->assertSame('/customers?page=2', $post->referer('/fallback'));

        $foreign = new Request('POST', '/crm/customers', server: [
            'HTTP_HOST' => 'example.test',
            'HTTP_REFERER' => 'https://evil.example/crm/customers',
        ], basePath: '/crm');
        $this->assertSame('/fallback', $foreign->referer('/fallback'));
    }

    public function testBotOfflineBackoffThrowingTransportAndRetry(): void
    {
        [$admin, $rep, $app] = $this->actors('bot');
        $settings = $app->make(SettingService::class);
        $crypto = $app->make(Crypto::class);
        $jobs = $app->make(JobRepository::class);
        $logs = $app->make(BotLogRepository::class);
        $audit = $app->make(AuditLogger::class);

        $secret = '313131:OFFLINE_SECRET_TOKEN';
        $mode = 'fail500';
        $bots = new BotNotificationService($settings, $crypto, $jobs, $logs, $audit, function (string $url, array $payload) use (&$mode): array {
            if ($mode === 'throw') {
                throw new \RuntimeException('cURL timeout POST ' . $url);
            }
            if ($mode === 'fail500') {
                return ['ok' => false, 'status' => 503, 'body' => 'down ' . $url, 'error' => 'service unavailable ' . $url];
            }
            return ['ok' => true, 'status' => 200, 'body' => '{"ok":true}', 'error' => null];
        });
        $bots->saveConfig($admin, [
            'bale_enabled' => '1', 'bale_token' => $secret, 'bale_chat_id' => '777', 'bale_base_url' => 'https://tapi.bale.ai',
        ]);

        $worker = new QueueWorkerService($jobs, $bots);

        // 503 failure: job returns to pending with ~60s backoff, error scrubbed.
        $jobId = $bots->enqueueMessage('bale', 'پیام آفلاین', 'test.offline');
        $stats = $worker->processBatch(5);
        $this->assertSame(1, $stats['failed']);
        $row = $this->db->fetchOne('SELECT * FROM jobs WHERE id = ?', [$jobId]);
        $this->assertSame('pending', $row['status']);
        $this->assertSame(1, (int) $row['attempts']);
        $delay = strtotime((string) $row['available_at']) - time();
        $this->assertTrue($delay >= 30 && $delay <= 120, 'backoff delay was ' . $delay);
        $this->assertStringNotContains($secret, (string) $row['last_error']);
        $this->assertStringContains('[REDACTED]', (string) $row['last_error']);

        // Not due yet: immediate re-run processes nothing.
        $this->assertSame(0, $worker->processBatch(5)['processed']);

        // Throwing transport: also scrubbed (P3 hardening in deliverNow), still backed off.
        $mode = 'throw';
        $this->db->execute("UPDATE jobs SET available_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - 10), $jobId]);
        $this->assertSame(1, $worker->processBatch(5)['failed']);
        $row2 = $this->db->fetchOne('SELECT * FROM jobs WHERE id = ?', [$jobId]);
        $this->assertSame('pending', $row2['status']);
        $this->assertSame(2, (int) $row2['attempts']); // second backoff is ~120s
        $delay2 = strtotime((string) $row2['available_at']) - time();
        $this->assertTrue($delay2 >= 90 && $delay2 <= 180, 'second backoff was ' . $delay2);
        $this->assertStringNotContains($secret, (string) $row2['last_error']);
        foreach ($logs->listRecent(10) as $log) {
            $this->assertStringNotContains($secret, (string) ($log['error_message'] ?? ''));
        }

        // Recovery: transport healthy again -> delivered exactly once.
        $mode = 'ok';
        $this->db->execute("UPDATE jobs SET available_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - 10), $jobId]);
        $stats3 = $worker->processBatch(5);
        $this->assertSame(1, $stats3['succeeded']);
        $this->assertSame('completed', (string) $this->db->fetchColumn('SELECT status FROM jobs WHERE id = ?', [$jobId]));

        // Exhaustion: max_attempts=1 failure lands in failed; admin retry re-queues it.
        $mode = 'fail500';
        $oneShot = $jobs->enqueue('bot.send_message', ['provider' => 'bale', 'chat_id' => '777', 'text' => 'یکبار', 'event_type' => 'test.once'], 'default', 1);
        $worker->processBatch(5);
        $this->assertSame('failed', (string) $this->db->fetchColumn('SELECT status FROM jobs WHERE id = ?', [$oneShot]));
        $this->assertTrue($jobs->retry($oneShot));
        $retryRow = $this->db->fetchOne('SELECT * FROM jobs WHERE id = ?', [$oneShot]);
        $this->assertSame('pending', $retryRow['status']);
        $this->assertSame(0, (int) $retryRow['attempts']);
        $mode = 'ok';
        $this->db->execute("UPDATE jobs SET available_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - 10), $oneShot]);
        $this->assertSame(1, $worker->processBatch(5)['succeeded']);
    }
}
