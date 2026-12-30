<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\AnnouncementRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\OrganizationRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerProfileService;
use App\Services\CustomerService;
use App\Services\FinanceService;
use App\Services\FollowupService;
use App\Services\InvoiceService;
use App\Services\ProductService;
use Tests\DatabaseTestCase;

/**
 * P3-T01: HTTP-level RBAC/IDOR penetration audit.
 * A sales_rep must NEVER view/edit/search/export another rep's customers,
 * invoices, finance records or private files. Manager is the positive control.
 */
final class Phase3RbacIdorTest extends DatabaseTestCase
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
        $root = $this->createTempDir('p3_idor_');
        foreach (['storage/config', 'storage/cache/ratelimit', 'storage/cache/mpdf', 'storage/cache/imports', 'storage/uploads/private/checks', 'storage/backups'] as $dir) {
            mkdir($root . '/' . $dir, 0755, true);
        }
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    private function jsonReq(string $method, string $uri, ?string $token = null, array $post = [], array $query = []): Request
    {
        if ($token !== null && $method === 'POST') {
            $post['_token'] = $token;
        }
        return new Request($method, $uri, query: $query, post: $post, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    private function assertBlocked404(Response $res, array $secrets = [], string $label = ''): void
    {
        $this->assertSame(404, $res->status(), $label . ' expected 404, got ' . $res->status() . ' body=' . $res->body());
        foreach ($secrets as $secret) {
            $this->assertStringNotContains((string) $secret, $res->body(), $label . ' leaked secret');
        }
    }

    /**
     * Builds the two-rep attack scenario. Rep A owns everything secret;
     * Rep B is the attacker; manager is the positive control.
     */
    private function scenario(): array
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_p3', 'super_admin', 'مدیر کل');
        $manager = $this->createActor('mgr_p3', 'sales_manager', 'مدیر فروش');
        $repA = $this->createActor('repa_p3', 'sales_rep', 'فروشنده الف');
        $repB = $this->createActor('repb_p3', 'sales_rep', 'فروشنده ب');
        [$appAdmin] = $this->bootAs((int) $admin['id'], $root);
        [$appMgr, $tokMgr] = $this->bootAs((int) $manager['id'], $root);
        [$appA, $tokA] = $this->bootAs((int) $repA['id'], $root);
        [$appB, $tokB] = $this->bootAs((int) $repB['id'], $root);

        $prod = $appAdmin->make(ProductService::class)->create($admin, ['sku' => 'P3-INV-1', 'name' => 'گز نفوذ', 'price_retail' => 1000000, 'stock_qty' => 50]);
        $custSvc = $appAdmin->make(CustomerService::class);
        $custA = $custSvc->create($repA, ['customer_type' => 'individual', 'full_name' => 'مشتری محرمانه الف', 'channel' => 'in_person', 'phone' => '09131110001', 'city' => 'اصفهان']);
        $custB = $custSvc->create($repB, ['customer_type' => 'individual', 'full_name' => 'مشتری ب', 'channel' => 'online', 'phone' => '09131110003', 'city' => 'تهران']);
        $orgA = $custSvc->create($repA, ['customer_type' => 'organization', 'full_name' => 'مدیر خرید الف', 'company_name' => 'شرکت محرمانه الف', 'channel' => 'b2b', 'phone' => '09131110002']);

        $invSvc = $appAdmin->make(InvoiceService::class);
        $invA = $invSvc->create($repA, ['customer_id' => $custA['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 2]]]);
        $invB = $invSvc->create($repB, ['customer_id' => $custB['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 1]]]);
        $proformaA = $invSvc->create($repA, ['customer_id' => $custA['id'], 'doc_type' => 'proforma', 'items' => [['product_id' => $prod['id'], 'quantity' => 1]]]);

        $note = $appAdmin->make(CustomerProfileService::class)->addNote($repA, (int) $custA['id'], 'یادداشت محرمانه الف');
        $followup = $appAdmin->make(FollowupService::class)->create($repA, (int) $custA['id'], ['title' => 'پیگیری محرمانه الف', 'followup_type' => 'call', 'due_date' => '1405/10/10']);

        $finSvc = $appAdmin->make(FinanceService::class);
        $finSvc->createInstallmentPlan($repA, (int) $invA['id'], ['down_payment' => 0, 'installment_count' => 2, 'first_due_date' => '1405/10/15']);
        $insts = $appAdmin->make(FinanceRepository::class)->listInstallmentsForInvoice((int) $invA['id']);

        $pngTmp = $root . '/chk.png';
        file_put_contents($pngTmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $checkId = $finSvc->createCheck($repA, (int) $invA['id'], [
            'check_number' => '777', 'sayadi_id' => '9876543210123456', 'bank_name' => 'ملت', 'amount' => 500000, 'due_date' => '1405/11/15',
        ], ['tmp_name' => $pngTmp, 'error' => UPLOAD_ERR_OK, 'name' => 'chk.png']);

        $annRepo = $appAdmin->make(AnnouncementRepository::class);
        $annForA = $annRepo->create(['title' => 'اعلان شخصی الف', 'body' => 'متن محرمانه', 'priority' => 'normal', 'target_type' => 'user', 'target_user_id' => $repA['id'], 'author_name_snapshot' => 'مدیر کل']);
        $annRepo->create(['title' => 'اعلان مدیران', 'body' => 'متن مدیران', 'priority' => 'normal', 'target_type' => 'role', 'target_role_id' => $manager['role_id'], 'author_name_snapshot' => 'مدیر کل']);

        return [
            'root' => $root, 'admin' => $admin, 'manager' => $manager, 'repA' => $repA, 'repB' => $repB,
            'appAdmin' => $appAdmin, 'appMgr' => $appMgr, 'appA' => $appA, 'appB' => $appB,
            'tokMgr' => $tokMgr, 'tokA' => $tokA, 'tokB' => $tokB,
            'prod' => $prod, 'custA' => $custA, 'custB' => $custB, 'orgA' => $orgA,
            'invA' => $invA, 'invB' => $invB, 'proformaA' => $proformaA,
            'noteId' => (int) $note['id'], 'followupId' => (int) $followup['id'],
            'installmentId' => (int) $insts[0]['id'], 'checkId' => (int) $checkId, 'annForA' => (int) $annForA,
            'secretName' => 'مشتری محرمانه الف', 'secretPhone' => '09131110001', 'secretSayadi' => '9876543210123456',
        ];
    }

    public function testCustomerEndpointsCrossRepBlocked(): void
    {
        $s = $this->scenario();
        $aId = (int) $s['custA']['id'];
        $orgId = (int) $s['orgA']['id'];
        $secrets = [$s['secretName'], $s['secretPhone']];
        $appB = $s['appB'];
        $tokB = $s['tokB'];

        // Positive controls first: owner and manager CAN view.
        $this->assertSame(200, $s['appA']->handle(new Request('GET', '/customers/' . $aId))->status());
        $mgrView = $s['appMgr']->handle(new Request('GET', '/customers/' . $aId));
        $this->assertSame(200, $mgrView->status());
        $this->assertStringContains($s['secretName'], $mgrView->body());

        // Foreign rep: show/edit/update/notes/tags/followups/org-profile/contacts all 404-scoped.
        $this->assertBlocked404($appB->handle(new Request('GET', '/customers/' . $aId)), $secrets, 'customer show');
        $this->assertBlocked404($appB->handle(new Request('GET', '/customers/' . $aId . '/edit')), $secrets, 'customer edit');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $aId, $tokB, [
            'customer_type' => 'individual', 'full_name' => 'هک شده', 'channel' => 'in_person', 'phone' => '09130000000',
        ])), $secrets, 'customer update');
        $this->assertSame($s['secretName'], (string) $this->db->fetchColumn('SELECT full_name FROM customers WHERE id = ?', [$aId]));

        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $aId . '/notes', $tokB, ['body' => 'نفوذ'])), $secrets, 'add note');
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM customer_notes WHERE customer_id = ? AND deleted_at IS NULL', [$aId]));

        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $aId . '/notes/' . $s['noteId'] . '/delete', $tokB)), [], 'delete note');
        $this->assertNull($this->db->fetchColumn('SELECT deleted_at FROM customer_notes WHERE id = ?', [$s['noteId']]));

        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $aId . '/tags', $tokB, ['tag_ids' => ['1']])), $secrets, 'sync tags');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $aId . '/followups', $tokB, [
            'title' => 'نفوذ', 'followup_type' => 'call', 'due_date' => '1405/10/10',
        ])), $secrets, 'add followup');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $orgId . '/org-profile', $tokB, [
            'economic_code' => '999', 'credit_limit' => '1',
        ])), ['شرکت محرمانه الف'], 'org profile');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/customers/' . $orgId . '/contacts', $tokB, [
            'full_name' => 'نفوذگر', 'phone' => '09120000000',
        ])), ['شرکت محرمانه الف'], 'org contact');
        $this->assertNull($s['appAdmin']->make(OrganizationRepository::class)->findProfile($orgId));

        // Delete requires customers.delete (rep lacks it) -> 403, row intact.
        $del = $appB->handle($this->jsonReq('POST', '/customers/' . $aId . '/delete', $tokB));
        $this->assertSame(403, $del->status());
        $this->assertNotNull($this->db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$aId]));

        // Customer followup complete/delete cross-rep -> 404, followup untouched.
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/followups/' . $s['followupId'] . '/complete', $tokB, ['outcome' => 'نفوذ'])), [], 'followup complete');
        $this->assertSame('pending', (string) $this->db->fetchColumn('SELECT status FROM customer_followups WHERE id = ?', [$s['followupId']]));
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/followups/' . $s['followupId'] . '/delete', $tokB)), [], 'followup delete');

        // Lists never surface foreign rows. (The typed q itself is reflected in the
        // search input, so leak assertions use the phone, which only a row would expose.)
        $list = $appB->handle(new Request('GET', '/customers', query: ['q' => $s['secretName']]));
        $this->assertSame(200, $list->status());
        $this->assertStringNotContains($s['secretPhone'], $list->body());
        $this->assertStringNotContains('/customers/' . $aId . '"', $list->body());
        $fuList = $appB->handle(new Request('GET', '/followups'));
        $this->assertStringNotContains('پیگیری محرمانه الف', $fuList->body());
    }

    public function testInvoiceAndFinanceEndpointsCrossRepBlocked(): void
    {
        $s = $this->scenario();
        $invId = (int) $s['invA']['id'];
        $proId = (int) $s['proformaA']['id'];
        $invNo = (string) $s['invA']['invoice_number'];
        $secrets = [$s['secretName'], $invNo];
        $appB = $s['appB'];
        $tokB = $s['tokB'];

        // Positive controls: owner + manager can view; foreign rep cannot in any rendering.
        $this->assertSame(200, $s['appA']->handle(new Request('GET', '/invoices/' . $invId))->status());
        $this->assertSame(200, $s['appMgr']->handle(new Request('GET', '/invoices/' . $invId))->status());
        $this->assertBlocked404($appB->handle(new Request('GET', '/invoices/' . $invId)), $secrets, 'invoice show');
        $this->assertBlocked404($appB->handle(new Request('GET', '/invoices/' . $invId . '/edit')), $secrets, 'invoice edit');
        $this->assertBlocked404($appB->handle(new Request('GET', '/invoices/' . $invId . '/print', query: ['format' => 'a4'])), $secrets, 'invoice print a4');
        $this->assertBlocked404($appB->handle(new Request('GET', '/invoices/' . $invId . '/print', query: ['format' => 'thermal'])), $secrets, 'invoice print thermal');
        $pdf = $appB->handle(new Request('GET', '/invoices/' . $invId . '/pdf'));
        $this->assertBlocked404($pdf, $secrets, 'invoice pdf');
        $this->assertFalse(str_starts_with($pdf->body(), '%PDF-'));

        // Mutations on foreign documents are 404-scoped (P3 hardening) and change nothing.
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/invoices/' . $proId, $tokB, [
            'customer_id' => (string) $s['custB']['id'], 'items' => [['product_id' => (string) $s['prod']['id'], 'quantity' => '1']],
        ])), [], 'proforma update');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/invoices/' . $proId . '/finalize', $tokB)), [], 'proforma finalize');
        $this->assertSame('draft', (string) $this->db->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$proId]));
        $this->assertSame('proforma', (string) $this->db->fetchColumn('SELECT doc_type FROM invoices WHERE id = ?', [$proId]));

        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/invoices/' . $invId . '/fulfillment', $tokB, ['paid_amount' => '1'])), $secrets, 'fulfillment');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/invoices/' . $invId . '/installments', $tokB, [
            'down_payment' => '0', 'installment_count' => '2', 'first_due_date' => '1405/10/15',
        ])), $secrets, 'create installment plan');
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/invoices/' . $invId . '/checks', $tokB, [
            'check_number' => '1', 'sayadi_id' => '1111111111111111', 'bank_name' => 'ملی', 'amount' => '1000', 'due_date' => '1405/11/15',
        ])), $secrets, 'create check');

        // Service-level: issuing an invoice for a foreign customer is a privacy-safe 404.
        $invSvc = $s['appAdmin']->make(InvoiceService::class);
        $this->assertThrows(NotFoundException::class, static fn() => $invSvc->create($s['repB'], [
            'customer_id' => $s['custA']['id'], 'doc_type' => 'invoice',
            'items' => [['product_id' => $s['prod']['id'], 'quantity' => 1]],
        ]));

        // Cancel needs invoices.cancel_all (rep lacks) -> 403; invoice stays finalized.
        $cancel = $appB->handle($this->jsonReq('POST', '/invoices/' . $invId . '/cancel', $tokB, ['cancel_reason' => 'نفوذ']));
        $this->assertSame(403, $cancel->status());
        $this->assertSame('finalized', (string) $this->db->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$invId]));

        // Finance follow-ups on foreign installment/check are 404 and change nothing.
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/installments/' . $s['installmentId'] . '/pay', $tokB)), [], 'pay installment');
        $this->assertSame('pending', (string) $this->db->fetchColumn('SELECT status FROM installments WHERE id = ?', [$s['installmentId']]));

        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/checks/' . $s['checkId'] . '/status', $tokB, ['status' => 'cleared'])), [$s['secretSayadi']], 'check status');
        $this->assertSame('pending', (string) $this->db->fetchColumn('SELECT status FROM checks WHERE id = ?', [$s['checkId']]));
        $this->assertBlocked404($appB->handle($this->jsonReq('POST', '/checks/' . $s['checkId'] . '/delete', $tokB)), [$s['secretSayadi']], 'check delete');
        $this->assertNull($this->db->fetchColumn('SELECT deleted_at FROM checks WHERE id = ?', [$s['checkId']]));

        $img = $appB->handle(new Request('GET', '/checks/' . $s['checkId'] . '/image'));
        $this->assertBlocked404($img, [$s['secretSayadi']], 'check image');

        // Receivables list is scope-filtered: no foreign Sayadi / customer name leaks.
        $recv = $appB->handle(new Request('GET', '/finance/receivables', query: ['filter' => 'all']));
        $this->assertSame(200, $recv->status());
        $this->assertStringNotContains($s['secretSayadi'], $recv->body());
        $this->assertStringNotContains($s['secretName'], $recv->body());

        // Invoice list is scope-filtered too. (The typed q is reflected in the filter
        // input, so assert on the customer snapshot and the row link instead.)
        $invList = $appB->handle(new Request('GET', '/invoices', query: ['q' => $invNo]));
        $this->assertSame(200, $invList->status());
        $this->assertStringContains($invNo, $invList->body());
        $this->assertStringNotContains($s['secretName'], $invList->body());
        $this->assertStringNotContains('/invoices/' . $invId . '"', $invList->body());
    }

    public function testSearchReportsExportAdminRoutesAndAnnouncementsIsolation(): void
    {
        $s = $this->scenario();
        $appB = $s['appB'];
        $tokB = $s['tokB'];
        $secrets = [$s['secretName'], $s['secretPhone'], (string) $s['invA']['invoice_number']];

        // Global search (JSON + HTML) never returns foreign customers/invoices/checks.
        // The echoed 'query' field legitimately contains the typed term, so assert on
        // decoded buckets plus secrets that only a leaked row would expose.
        $api = $appB->handle($this->jsonReq('GET', '/api/v1/search', null, [], ['q' => $s['secretName']]));
        $this->assertSame(200, $api->status());
        $apiData = json_decode($api->body(), true)['data'] ?? [];
        $this->assertSame([], $apiData['customers'] ?? null);
        $this->assertSame([], $apiData['invoices'] ?? null);
        $this->assertStringNotContains($s['secretPhone'], $api->body());
        $this->assertStringNotContains((string) $s['invA']['invoice_number'], $api->body());
        $api2 = $appB->handle($this->jsonReq('GET', '/api/v1/search', null, [], ['q' => $s['secretSayadi']]));
        $api2Data = json_decode($api2->body(), true)['data'] ?? [];
        $this->assertSame([], $api2Data['checks'] ?? null);
        $html = $appB->handle(new Request('GET', '/search', query: ['q' => $s['secretName']]));
        $this->assertStringNotContains($s['secretPhone'], $html->body());
        $this->assertStringNotContains((string) $s['invA']['invoice_number'], $html->body());

        $custSearch = $appB->handle($this->jsonReq('GET', '/api/v1/customers/search', null, [], ['q' => $s['secretName']]));
        $data = json_decode($custSearch->body(), true)['data'] ?? [];
        $this->assertSame([], $data['items'] ?? null);

        // Privacy-safe duplicate probe: foreign match says exists=true ONLY (no name/id/assignee).
        $dup = $appB->handle($this->jsonReq('GET', '/api/v1/customers/check-duplicate', null, [], ['phone' => $s['secretPhone']]));
        $this->assertSame(200, $dup->status());
        $dupData = json_decode($dup->body(), true)['data'] ?? [];
        $this->assertTrue(($dupData['exists'] ?? false) === true);
        $this->assertArrayNotHasKey('full_name', $dupData);
        $this->assertArrayNotHasKey('customer_id', $dupData);
        $this->assertStringNotContains($s['secretName'], $dup->body());

        // Export requires customers.export (rep lacks it) -> 403.
        $exp = $appB->handle($this->jsonReq('POST', '/customers/export', $tokB, ['format' => 'csv']));
        $this->assertSame(403, $exp->status());

        // Reports: forged salesperson_id filter is ignored for own-scope actors.
        // Rep B own revenue = 1 x 1,000,000; Rep A = 2,000,000. Forged filter must NOT widen to A.
        $summary = $appB->handle($this->jsonReq('GET', '/api/v1/reports/summary', null, [], ['salesperson_id' => (string) $s['repA']['id']]));
        $this->assertSame(200, $summary->status());
        $sum = json_decode($summary->body(), true)['data'] ?? [];
        $this->assertSame(1000000, (int) ($sum['kpi']['total_revenue'] ?? -1));

        $csv = $appB->handle(new Request('GET', '/reports/export-sales', query: ['format' => 'csv']));
        $this->assertSame(200, $csv->status());
        $this->assertStringContains((string) $s['invB']['invoice_number'], $csv->body());
        $this->assertStringNotContains((string) $s['invA']['invoice_number'], $csv->body());

        // Manager CAN widen reports to Rep A (positive control via repository scope null + filter).
        $mgrSummary = $s['appMgr']->handle($this->jsonReq('GET', '/api/v1/reports/summary', null, [], ['salesperson_id' => (string) $s['repA']['id']]));
        $mgrSum = json_decode($mgrSummary->body(), true)['data'] ?? [];
        $this->assertSame(2000000, (int) ($mgrSum['kpi']['total_revenue'] ?? -1));

        // Admin-only surfaces are 403 for a foreign rep.
        foreach (['/settings', '/staff', '/system/audit-logs', '/system/backups', '/integrations/bots', '/system/jobs', '/products/import'] as $path) {
            $res = $appB->handle(new Request('GET', $path));
            $this->assertSame(403, $res->status(), $path . ' should be 403 for rep, got ' . $res->status());
        }

        // Targeted announcements: foreign rep sees neither the user-targeted nor manager-role items.
        $unread = $appB->handle($this->jsonReq('GET', '/api/v1/announcements/unread-count'));
        $unreadData = json_decode($unread->body(), true)['data'] ?? [];
        $this->assertSame(0, (int) ($unreadData['count'] ?? -1));
        $annPage = $appB->handle(new Request('GET', '/announcements'));
        $this->assertSame(200, $annPage->status());
        $this->assertStringNotContains('اعلان شخصی الف', $annPage->body());
        $this->assertStringNotContains('اعلان مدیران', $annPage->body());
        $this->assertStringNotContains('متن محرمانه', $annPage->body());

        // Loyalty page is aggregate-only gamification: no individual customer record may appear.
        $loyalty = $appB->handle(new Request('GET', '/loyalty'));
        $this->assertSame(200, $loyalty->status());
        $this->assertStringNotContains($s['secretName'], $loyalty->body());
        $this->assertStringNotContains($s['secretPhone'], $loyalty->body());
    }
}
