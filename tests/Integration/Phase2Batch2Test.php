<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\CustomerRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\OrganizationRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerExportService;
use App\Services\CustomerService;
use App\Services\FinanceService;
use App\Services\FollowupService;
use App\Services\InvoiceService;
use App\Services\LoyaltyService;
use App\Services\ProductService;
use Tests\DatabaseTestCase;

final class Phase2Batch2Test extends DatabaseTestCase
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
        $root = $this->createTempDir('p2b2_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/cache/mpdf', 0755, true);
        mkdir($root . '/storage/uploads/private/checks', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    public function testLoyaltyTierAutoCalculationAndLeaderboard(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_loy', 'super_admin', 'مدیر');
        $rep = $this->createActor('rep_loy', 'sales_rep', 'فروشنده برتر');
        $app = $this->bootAs((int) $admin['id'], $root);

        $cust = $app->make(CustomerService::class)->create($rep, ['customer_type' => 'individual', 'full_name' => 'خریدار وفادار', 'channel' => 'in_person', 'phone' => '09131112222']);
        $prod = $app->make(ProductService::class)->create($admin, ['sku' => 'LOY-1', 'name' => 'گز ویژه', 'price_retail' => 10000000, 'stock_qty' => 20]);

        // Issue finalized invoice of 20M -> should auto-assign highest matching tier (gold/silver/diamond depending on min_orders)
        $inv = $app->make(InvoiceService::class)->create($rep, ['customer_id' => $cust['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 2]]]);
        $cAfter = $app->make(CustomerRepository::class)->findById((int) $cust['id'], null);
        $this->assertNotNull($cAfter['loyalty_tier_id']);

        // Leaderboard ranks rep above admin
        $lb = $app->make(LoyaltyService::class)->leaderboard('all');
        $this->assertSame((int) $rep['id'], (int) $lb[0]['user_id']);
        $this->assertSame(20000000, (int) $lb[0]['total_sales']);

        // Cancel invoice -> recalculated (back to bronze or null)
        $app->make(InvoiceService::class)->cancel($admin, (int) $inv['id'], 'تست ابطال');
        $cAfterCancel = $app->make(CustomerRepository::class)->findById((int) $cust['id'], null);
        $this->assertTrue($cAfterCancel['loyalty_tier_id'] === null || $cAfterCancel['loyalty_tier_id'] !== $cAfter['loyalty_tier_id'] || $cAfterCancel['loyalty_tier_name'] === 'برنزی');
    }

    public function testFollowupsB2BAndRbacIsolation(): void
    {
        $root = $this->makeRoot();
        $repA = $this->createActor('repa_fu', 'sales_rep', 'الف');
        $repB = $this->createActor('repb_fu', 'sales_rep', 'ب');
        $appA = $this->bootAs((int) $repA['id'], $root);

        $org = $appA->make(CustomerService::class)->create($repA, ['customer_type' => 'organization', 'full_name' => 'مدیر خرید', 'company_name' => 'شرکت نمونه', 'channel' => 'b2b', 'phone' => '09133334444']);
        $orgRepo = $appA->make(OrganizationRepository::class);
        $orgRepo->upsertProfile((int) $org['id'], ['economic_code' => '411111111111', 'credit_limit' => 50000000, 'custom_discount_percent' => 10]);
        $orgRepo->addContact((int) $org['id'], ['full_name' => 'مهندس حسینی', 'job_title' => 'تدارکات', 'phone' => '09130009999', 'is_primary' => true]);
        $this->assertSame('411111111111', $orgRepo->findProfile((int) $org['id'])['economic_code']);
        $this->assertCount(1, $orgRepo->listContacts((int) $org['id']));

        $fuSvc = $appA->make(FollowupService::class);
        $fu = $fuSvc->create($repA, (int) $org['id'], ['title' => 'تماس سفارش یلدا', 'followup_type' => 'call', 'due_date' => '1405/10/10']);
        $this->assertCount(1, $fuSvc->list($repA));
        $this->assertCount(0, $fuSvc->list($repB));
        $this->assertThrows(NotFoundException::class, static fn() => $fuSvc->complete($repB, (int) $fu['id'], 'غیرمجاز'));

        $fuSvc->complete($repA, (int) $fu['id'], 'تأیید شد');
        $this->assertCount(1, $fuSvc->list($repA, ['status' => 'done']));
    }

    public function testInstallmentsSayadiChecksAndPrivateImageRbac(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_fin', 'super_admin', 'مدیر');
        $repA = $this->createActor('repa_fin', 'sales_rep', 'الف');
        $repB = $this->createActor('repb_fin', 'sales_rep', 'ب');
        $appA = $this->bootAs((int) $repA['id'], $root);
        $appB = $this->bootAs((int) $repB['id'], $root);

        $cust = $appA->make(CustomerService::class)->create($repA, ['customer_type' => 'individual', 'full_name' => 'خریدار قسطی', 'channel' => 'in_person', 'phone' => '09135556666']);
        $prod = $appA->make(ProductService::class)->create($admin, ['sku' => 'FIN-1', 'name' => 'گز', 'price_retail' => 1000000, 'stock_qty' => 10]);
        $inv = $appA->make(InvoiceService::class)->create($repA, ['customer_id' => $cust['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 1]]]);

        $finSvc = $appA->make(FinanceService::class);
        $finRepo = $appA->make(FinanceRepository::class);
        $finSvc->createInstallmentPlan($repA, (int) $inv['id'], ['down_payment' => 200000, 'installment_count' => 2, 'first_due_date' => '1405/10/15']);
        $insts = $finRepo->listInstallmentsForInvoice((int) $inv['id']);
        $this->assertCount(2, $insts);
        $this->assertSame(400000, (int) $insts[0]['amount']);
        $this->assertSame(400000, (int) $insts[1]['amount']);

        // Rep B cannot pay Rep A's installment
        $this->assertThrows(NotFoundException::class, static fn() => $finSvc->markInstallmentPaid($repB, (int) $insts[0]['id']));
        $finSvc->markInstallmentPaid($repA, (int) $insts[0]['id']);

        // Paid amount = 200k down + 400k inst = 600k (partial)
        $invMid = $appA->make(InvoiceService::class)->findForView($repA, (int) $inv['id'])['invoice'];
        $this->assertSame(600000, (int) $invMid['paid_amount']);
        $this->assertSame('partial', $invMid['payment_status']);

        // Invalid Sayadi ID (15 digits) rejected
        $this->assertThrows(ValidationException::class, static fn() => $finSvc->createCheck($repA, (int) $inv['id'], [
            'check_number' => '101', 'sayadi_id' => '123456789012345', 'bank_name' => 'ملی', 'amount' => 400000, 'due_date' => '1405/11/15',
        ]));

        // Valid 16-digit Sayadi check with minimal 1x1 PNG upload
        $pngTmp = $root . '/tiny.png';
        file_put_contents($pngTmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $chkId = $finSvc->createCheck($repA, (int) $inv['id'], [
            'check_number' => '101', 'sayadi_id' => '9876543210123456', 'bank_name' => 'ملت', 'amount' => 400000, 'due_date' => '1405/11/15',
        ], ['tmp_name' => $pngTmp, 'error' => UPLOAD_ERR_OK, 'name' => 'chk.png']);

        // Rep A views image (200), Rep B gets 404
        $this->assertSame(200, $appA->handle(new Request('GET', '/checks/' . $chkId . '/image'))->status());
        $this->assertSame(404, $appB->handle(new Request('GET', '/checks/' . $chkId . '/image'))->status());

        // Clear check -> paid_amount 1,000,000 (paid)
        $finSvc->updateCheckStatus($repA, $chkId, 'cleared');
        $invDone = $appA->make(InvoiceService::class)->findForView($repA, (int) $inv['id'])['invoice'];
        $this->assertSame(1000000, (int) $invDone['paid_amount']);
        $this->assertSame('paid', $invDone['payment_status']);
    }

    public function testCustomerExportXlsxCsvPdfFormulaGuardAndRbac(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_exp', 'super_admin', 'مدیر');
        $rep = $this->createActor('rep_exp', 'sales_rep', 'فروشنده');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appRep = $this->bootAs((int) $rep['id'], $root);

        $custSvc = $appAdm->make(CustomerService::class);
        $cFormula = $custSvc->create($admin, ['customer_type' => 'individual', 'full_name' => '=CMD|calc', 'channel' => 'in_person', 'phone' => '09137778888']);
        $custSvc->create($rep, ['customer_type' => 'individual', 'full_name' => 'مشتری مجاز', 'channel' => 'online', 'phone' => '09137779999']);
        $prod = $appAdm->make(ProductService::class)->create($admin, ['sku' => 'EXP-P1', 'name' => 'گز صادراتی پسته', 'price_retail' => 300000, 'stock_qty' => 20]);
        $appAdm->make(InvoiceService::class)->create($admin, ['customer_id' => $cFormula['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 3]]]);

        // Rep without customers.export is rejected with AuthorizationException
        $expSvc = $appAdm->make(CustomerExportService::class);
        $this->assertThrows(\App\Core\Exceptions\AuthorizationException::class, static fn() => $expSvc->export($rep, 'csv', [], [], ['full_name']));

        // Admin CSV has BOM, neutralizes formula injection, and includes purchased_products summary
        $csv = $expSvc->export($admin, 'csv', [], [], ['full_name', 'phone', 'purchased_products']);
        $this->assertTrue(str_starts_with($csv['bytes'], "\xEF\xBB\xBF"));
        $this->assertStringContains("'=CMD|calc", $csv['bytes']);
        $this->assertStringContains('گز صادراتی پسته (×3)', $csv['bytes']);
        $this->assertSame(2, $csv['count']);

        // XLSX & PDF valid signatures
        $xlsx = $expSvc->export($admin, 'xlsx', [], [], ['full_name', 'phone']);
        $this->assertTrue(str_starts_with($xlsx['bytes'], 'PK'));

        $pdf = $expSvc->export($admin, 'pdf', [], [], ['full_name', 'phone', 'city']);
        $this->assertTrue(str_starts_with($pdf['bytes'], '%PDF-'));
    }
}
