<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\ProductService;
use App\Services\SettingService;
use Tests\DatabaseTestCase;

final class InvoiceLifecycleAndSecurityTest extends DatabaseTestCase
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
        $root = $this->createTempDir('inv_test_');
        mkdir($root . '/storage/config', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return [$app, $app->make(Csrf::class)->token()];
    }

    public function testCalculateTotalsAndTaxRules(): void
    {
        // B2B: subtotal=1,000,000, discount=200,000, tax=10% -> 80,000, shipping=50,000 -> 930,000
        $res = InvoiceService::calculateTotals([
            ['quantity' => 2, 'unit_price' => 300000, 'discount_amount' => 0],
            ['quantity' => 4, 'unit_price' => 100000, 'discount_amount' => 0],
        ], 200000, '10', 50000, 'organization', 400000);

        $this->assertSame(1000000, $res['subtotal']);
        $this->assertSame(800000, $res['taxable_base']);
        $this->assertSame(80000, $res['tax_amount']);
        $this->assertSame(930000, $res['grand_total']);
        $this->assertSame('partial', $res['payment_status']);

        // Rejects discount > subtotal
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals(
            [['quantity' => 1, 'unit_price' => 1000]],
            2000,
            0,
            0,
            'individual'
        ));

        // Rejects tax_percent > 0 for individual
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals(
            [['quantity' => 1, 'unit_price' => 100000]],
            0,
            9,
            0,
            'individual'
        ));

        // Rejects tax_percent > 100 or < 0 or > 2 decimals
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals([['quantity' => 1, 'unit_price' => 100]], 0, 101, 0, 'organization'));
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals([['quantity' => 1, 'unit_price' => 100]], 0, -1, 0, 'organization'));
        $this->assertThrows(ValidationException::class, static fn() => InvoiceService::calculateTotals([['quantity' => 1, 'unit_price' => 100]], 0, '9.125', 0, 'organization'));
    }

    public function testFullLifecycleSnapshotsSequenceAndDoubleCancelProtection(): void
    {
        $admin = $this->createActor('adm_inv', 'super_admin', 'مدیرکل');
        $repA = $this->createActor('repa_inv', 'sales_rep', 'فروشنده الف');
        [$appAdm] = $this->bootAs((int) $admin['id']);

        /** @var ProductService $prodSvc */
        $prodSvc = $appAdm->make(ProductService::class);
        /** @var CustomerService $custSvc */
        $custSvc = $appAdm->make(CustomerService::class);
        /** @var InvoiceService $invSvc */
        $invSvc = $appAdm->make(InvoiceService::class);
        /** @var SettingService $settings */
        $settings = $appAdm->make(SettingService::class);

        $p = $prodSvc->create($admin, ['sku' => 'GZ-1', 'name' => 'گز اصلی', 'price_retail' => 200000, 'price_wholesale' => 150000, 'stock_qty' => 20]);
        $pid = (int) $p['id'];
        $org = $custSvc->create($repA, ['customer_type' => 'organization', 'full_name' => 'مدیر خرید', 'company_name' => 'شرکت الف', 'channel' => 'b2b', 'phone' => '09121112222']);

        // 1. Proforma does NOT deduct stock
        $prf = $invSvc->create($repA, [
            'customer_id' => $org['id'],
            'doc_type' => 'proforma',
            'channel' => 'b2b',
            'items' => [['product_id' => $pid, 'quantity' => 5]],
            'tax_percent' => '10',
        ]);
        $this->assertStringContains('PRF-', $prf['invoice_number']);
        $this->assertStringContains('-00001', $prf['invoice_number']);
        $this->assertSame('draft', $prf['status']);
        $this->assertSame(20, (int) $prodSvc->findOrFail($pid)['stock_qty']);
        $this->assertSame(825000, (int) $prf['grand_total']); // 5*150k=750k + 10%=75k

        // 2. Edit draft proforma (change qty to 4)
        $prfEdited = $invSvc->updateProforma($repA, (int) $prf['id'], [
            'channel' => 'b2b',
            'items' => [['product_id' => $pid, 'quantity' => 4, 'unit_price' => 150000]],
            'tax_percent' => '10',
        ]);
        $this->assertSame(660000, (int) $prfEdited['grand_total']);
        $this->assertSame(20, (int) $prodSvc->findOrFail($pid)['stock_qty']);

        // 3. Finalize proforma -> INV-YYYY-00001, stock becomes 16, cannot edit anymore
        $fin = $invSvc->finalizeProforma($repA, (int) $prf['id']);
        $this->assertStringContains('INV-', $fin['invoice_number']);
        $this->assertStringContains('-00001', $fin['invoice_number']);
        $this->assertSame('finalized', $fin['status']);
        $this->assertSame(16, (int) $prodSvc->findOrFail($pid)['stock_qty']);
        $this->assertThrows(ConflictException::class, fn() => $invSvc->updateProforma($repA, (int) $fin['id'], ['items' => [['product_id' => $pid, 'quantity' => 1]]]));

        // 4. Direct invoice with insufficient stock rolls back everything (incl. sequence!)
        $this->assertThrows(ConflictException::class, fn() => $invSvc->create($repA, [
            'customer_id' => $org['id'],
            'doc_type' => 'invoice',
            'channel' => 'b2b',
            'items' => [['product_id' => $pid, 'quantity' => 99]],
        ]));
        $this->assertSame(16, (int) $prodSvc->findOrFail($pid)['stock_qty']);
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM invoices'));

        // Next valid invoice gets 00002 cleanly
        $inv2 = $invSvc->create($repA, [
            'customer_id' => $org['id'],
            'doc_type' => 'invoice',
            'channel' => 'b2b',
            'items' => [['product_id' => $pid, 'quantity' => 2]],
        ]);
        $this->assertStringContains('-00002', $inv2['invoice_number']);
        $this->assertSame(14, (int) $prodSvc->findOrFail($pid)['stock_qty']);

        // 5. Snapshots preserved after product rename & currency change
        $prodSvc->update($admin, $pid, ['sku' => 'GZ-NEW', 'name' => 'گز تغییرنام‌یافته', 'price_retail' => 999999]);
        $settings->set('currency_code', 'IRR');
        $loaded = $invSvc->findForView($admin, (int) $fin['id']);
        $this->assertSame('IRT', $loaded['invoice']['currency_code']);
        $this->assertSame('گز اصلی', $loaded['items'][0]['product_name_snapshot']);
        $this->assertSame(150000, (int) $loaded['items'][0]['unit_price']);

        // 6. Cancel finalized invoice restores stock; second cancel fails & doesn't double-restore
        $invSvc->cancel($admin, (int) $fin['id'], 'انصراف خریدار');
        $this->assertSame(18, (int) $prodSvc->findOrFail($pid)['stock_qty']);
        $this->assertThrows(ConflictException::class, fn() => $invSvc->cancel($admin, (int) $fin['id'], 'تکرار'));
        $this->assertSame(18, (int) $prodSvc->findOrFail($pid)['stock_qty']);

        // 7. Cancel draft proforma does NOT alter stock
        $prf2 = $invSvc->create($repA, [
            'customer_id' => $org['id'],
            'doc_type' => 'proforma',
            'channel' => 'b2b',
            'items' => [['product_id' => $pid, 'quantity' => 5]],
        ]);
        $invSvc->cancel($admin, (int) $prf2['id'], 'لغو پیش‌فاکتور');
        $this->assertSame(18, (int) $prodSvc->findOrFail($pid)['stock_qty']);

        // 8. Payment & delivery update on inv2 (grand_total = 300,000)
        $ful = $invSvc->updatePaymentAndDelivery($repA, (int) $inv2['id'], [
            'paid_amount' => '300000',
            'delivery_status' => 'shipped',
            'tracking_code' => 'TRK-9988',
        ]);
        $this->assertSame('paid', $ful['payment_status']);
        $this->assertSame('shipped', $ful['delivery_status']);
        $this->assertSame('TRK-9988', $ful['tracking_code']);
    }

    public function testInvoiceRbacAndTamperingBlocked(): void
    {
        $admin = $this->createActor('adm_ir', 'super_admin', 'مدیرکل');
        $repA = $this->createActor('repa_ir', 'sales_rep', 'فروشنده ۱');
        $repB = $this->createActor('repb_ir', 'sales_rep', 'فروشنده ۲');
        [$appAdm] = $this->bootAs((int) $admin['id']);
        [$appA, $tokA] = $this->bootAs((int) $repA['id']);
        [$appB, $tokB] = $this->bootAs((int) $repB['id']);

        $p = $appAdm->make(ProductService::class)->create($admin, ['sku' => 'SEC-1', 'name' => 'گز امن', 'price_retail' => 100000, 'stock_qty' => 50]);
        $custSvc = $appAdm->make(CustomerService::class);
        $custA = $custSvc->create($repA, ['customer_type' => 'individual', 'full_name' => 'حقیقی الف', 'channel' => 'in_person', 'phone' => '09121000001']);
        $custB = $custSvc->create($repB, ['customer_type' => 'individual', 'full_name' => 'حقیقی ب', 'channel' => 'in_person', 'phone' => '09121000002']);

        // Rep A cannot create invoice for Rep B's customer (404, privacy-safe per P3-T01 audit)
        $rCross = $appA->handle(new Request('POST', '/invoices', post: [
            '_token' => $tokA,
            'customer_id' => $custB['id'],
            'doc_type' => 'invoice',
            'items' => [['product_id' => $p['id'], 'quantity' => 1]],
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(404, $rCross->status());

        // Forging tax_percent=9 on individual customer -> 422
        $rTax = $appA->handle(new Request('POST', '/invoices', post: [
            '_token' => $tokA,
            'customer_id' => $custA['id'],
            'doc_type' => 'invoice',
            'tax_percent' => '9',
            'items' => [['product_id' => $p['id'], 'quantity' => 1]],
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $rTax->status());

        // Forging salesperson_id & grand_total ignored (recomputed server-side!)
        $rOk = $appA->handle(new Request('POST', '/invoices', post: [
            '_token' => $tokA,
            'customer_id' => $custA['id'],
            'salesperson_id' => $repB['id'],
            'grand_total' => '1',
            'doc_type' => 'invoice',
            'items' => [['product_id' => $p['id'], 'quantity' => 3]],
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(201, $rOk->status());
        $created = json_decode($rOk->body(), true)['data'];
        $this->assertSame((int) $repA['id'], (int) $created['salesperson_id']);
        $this->assertSame(300000, (int) $created['grand_total']);

        // Rep B cannot view Rep A's invoice (404) or see it in list
        $this->assertSame(404, $appB->handle(new Request('GET', '/invoices/' . $created['id'], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $listB = $appB->handle(new Request('GET', '/invoices'));
        $this->assertStringNotContains($created['invoice_number'], $listB->body());

        // Rep A cannot cancel own finalized invoice (403)
        $this->assertSame(403, $appA->handle(new Request('POST', '/invoices/' . $created['id'] . '/cancel', post: ['_token' => $tokA, 'cancel_reason' => 'تست'], server: ['HTTP_ACCEPT' => 'application/json']))->status());
    }
}
