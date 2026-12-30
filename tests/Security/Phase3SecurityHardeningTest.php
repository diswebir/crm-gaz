<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Core\Upload;
use App\Repositories\AnnouncementRepository;
use App\Repositories\FinanceRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\BotNotificationService;
use App\Services\CustomerService;
use App\Services\FinanceService;
use App\Services\FollowupService;
use App\Services\InvoiceService;
use App\Services\ProductService;
use Tests\DatabaseTestCase;

/**
 * P3-T02: CSRF, stored XSS, SQLi probes, upload safety, install lock,
 * security headers, bot-token encryption, backup traversal, open redirect
 * and announcement read-receipt hardening.
 */
final class Phase3SecurityHardeningTest extends DatabaseTestCase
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

    private function bootGuest(string $root): \App\Core\App
    {
        $app = crm_bootstrap($root, null, Session::inMemory([]));
        $app->instance(Database::class, $this->db);
        return $app;
    }

    private function makeRoot(bool $locked = true): string
    {
        $root = $this->createTempDir('p3_sec_');
        foreach (['storage/config', 'storage/cache/ratelimit', 'storage/cache/mpdf', 'storage/cache/imports', 'storage/uploads/private/checks', 'storage/uploads/branding', 'storage/backups'] as $dir) {
            mkdir($root . '/' . $dir, 0755, true);
        }
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        if ($locked) {
            file_put_contents($root . '/storage/config/installed.lock', 'locked');
        }
        return $root;
    }

    private function jsonReq(string $method, string $uri, array $post = [], array $query = [], array $server = []): Request
    {
        return new Request($method, $uri, query: $query, post: $post, server: ['HTTP_ACCEPT' => 'application/json'] + $server);
    }

    private function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    }

    /** Minimal two-rep scenario used by several probes. */
    private function scenario(): array
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_s3', 'super_admin', 'مدیر کل');
        $manager = $this->createActor('mgr_s3', 'sales_manager', 'مدیر فروش');
        $repA = $this->createActor('repa_s3', 'sales_rep', 'فروشنده الف');
        $repB = $this->createActor('repb_s3', 'sales_rep', 'فروشنده ب');
        [$appAdmin, $tokAdmin] = $this->bootAs((int) $admin['id'], $root);
        [$appMgr] = $this->bootAs((int) $manager['id'], $root);
        [$appA, $tokA] = $this->bootAs((int) $repA['id'], $root);
        [$appB, $tokB] = $this->bootAs((int) $repB['id'], $root);

        $prod = $appAdmin->make(ProductService::class)->create($admin, ['sku' => 'P3-SEC-1', 'name' => 'گز امنیتی', 'price_retail' => 1000000, 'stock_qty' => 30]);
        $custSvc = $appAdmin->make(CustomerService::class);
        $custA = $custSvc->create($repA, ['customer_type' => 'individual', 'full_name' => 'مشتری محرمانه الف', 'channel' => 'in_person', 'phone' => '09132220001']);
        $custB = $custSvc->create($repB, ['customer_type' => 'individual', 'full_name' => 'مشتری ب', 'channel' => 'online', 'phone' => '09132220003']);
        $invSvc = $appAdmin->make(InvoiceService::class);
        $invA = $invSvc->create($repA, ['customer_id' => $custA['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 2]]]);
        $invB = $invSvc->create($repB, ['customer_id' => $custB['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $prod['id'], 'quantity' => 1]]]);

        $finSvc = $appAdmin->make(FinanceService::class);
        $finSvc->createInstallmentPlan($repA, (int) $invA['id'], ['down_payment' => 0, 'installment_count' => 2, 'first_due_date' => '1405/10/15']);
        $insts = $appAdmin->make(FinanceRepository::class)->listInstallmentsForInvoice((int) $invA['id']);
        $followup = $appAdmin->make(FollowupService::class)->create($repA, (int) $custA['id'], ['title' => 'پیگیری الف', 'followup_type' => 'call', 'due_date' => '1405/10/10']);

        return [
            'root' => $root, 'admin' => $admin, 'manager' => $manager, 'repA' => $repA, 'repB' => $repB,
            'appAdmin' => $appAdmin, 'appMgr' => $appMgr, 'appA' => $appA, 'appB' => $appB,
            'tokAdmin' => $tokAdmin, 'tokA' => $tokA, 'tokB' => $tokB,
            'prod' => $prod, 'custA' => $custA, 'custB' => $custB, 'invA' => $invA, 'invB' => $invB,
            'installmentId' => (int) $insts[0]['id'], 'followupId' => (int) $followup['id'],
            'secretName' => 'مشتری محرمانه الف', 'secretPhone' => '09132220001',
        ];
    }

    public function testCsrfTokensRequiredOnSensitivePosts(): void
    {
        $s = $this->scenario();

        // No token at all -> 419 (customer create, check create, backup create).
        $noTok = $s['appA']->handle($this->jsonReq('POST', '/customers', [
            'customer_type' => 'individual', 'full_name' => 'بدون توکن', 'channel' => 'online', 'phone' => '09132229999',
        ]));
        $this->assertSame(419, $noTok->status());

        // Forged token -> 419.
        $badTok = $s['appA']->handle($this->jsonReq('POST', '/customers', [
            '_token' => 'forged-token-value-1234567890',
            'customer_type' => 'individual', 'full_name' => 'توکن جعلی', 'channel' => 'online', 'phone' => '09132229998',
        ]));
        $this->assertSame(419, $badTok->status());

        $noTokCheck = $s['appA']->handle($this->jsonReq('POST', '/invoices/' . $s['invA']['id'] . '/checks', [
            'check_number' => '1', 'sayadi_id' => '1111111111111111', 'bank_name' => 'ملی', 'amount' => '1000', 'due_date' => '1405/11/15',
        ]));
        $this->assertSame(419, $noTokCheck->status());

        $noTokBackup = $s['appAdmin']->handle($this->jsonReq('POST', '/system/backups'));
        $this->assertSame(419, $noTokBackup->status());

        // Valid token in body -> works.
        $ok = $s['appA']->handle($this->jsonReq('POST', '/customers', [
            '_token' => $s['tokA'],
            'customer_type' => 'individual', 'full_name' => 'با توکن معتبر', 'channel' => 'online', 'phone' => '09132229997',
        ]));
        $this->assertSame(201, $ok->status());

        // Valid token via X-CSRF-Token header -> works (AJAX path).
        $custId = (int) ($this->db->fetchColumn('SELECT id FROM customers WHERE phone_normalized = ?', ['09132229997']) ?: 0);
        $this->assertTrue($custId > 0);
        $hdr = $s['appA']->handle($this->jsonReq('POST', '/customers/' . $custId . '/notes', ['body' => 'یادداشت هدر'], [], ['HTTP_X_CSRF_TOKEN' => $s['tokA']]));
        $this->assertSame(201, $hdr->status());
    }

    public function testStoredXssEscapedInNotesAnnouncementsAndTags(): void
    {
        $s = $this->scenario();
        $custId = (int) $s['custA']['id'];

        // Stored XSS payload in a customer note (own record, viewed by manager).
        $noteRes = $s['appA']->handle($this->jsonReq('POST', '/customers/' . $custId . '/notes', [
            '_token' => $s['tokA'], 'body' => "<script>alert('xss-note')</script>",
        ]));
        $this->assertSame(201, $noteRes->status());
        $profile = $s['appMgr']->handle(new Request('GET', '/customers/' . $custId));
        $this->assertSame(200, $profile->status());
        $this->assertStringContains('&lt;script&gt;', $profile->body());
        $this->assertStringNotContains("<script>alert('xss-note')</script>", $profile->body());
        $this->assertStringNotContains('<script>alert(', $profile->body());

        // Announcement title/body are free text rendered to every staffer.
        $s['appAdmin']->make(AnnouncementRepository::class)->create([
            'title' => '<svg onload=alert(1)>تیتر مخرب', 'body' => '<b>متن</b>', 'priority' => 'normal',
            'target_type' => 'all', 'author_name_snapshot' => 'مدیر کل',
        ]);
        $ann = $s['appA']->handle(new Request('GET', '/announcements'));
        $this->assertSame(200, $ann->status());
        $this->assertStringContains('&lt;svg onload=alert(1)&gt;', $ann->body());
        $this->assertStringNotContains('<svg onload=alert(1)>', $ann->body());

        // Tag name (admin-managed free text) rendered on follow-ups page.
        $tagRes = $s['appAdmin']->handle($this->jsonReq('POST', '/tags', [
            '_token' => $s['tokAdmin'], 'name_fa' => "<script>alert('tag')</script>برچسب", 'slug' => 'xss-tag', 'color_hex' => '#059669',
        ]));
        $this->assertSame(302, $tagRes->status());
        $fu = $s['appAdmin']->handle(new Request('GET', '/followups'));
        $this->assertSame(200, $fu->status());
        $this->assertStringContains('&lt;script&gt;', $fu->body());
        $this->assertStringNotContains("<script>alert('tag')</script>", $fu->body());
    }

    public function testSqlInjectionProbesStayScopedAndSafe(): void
    {
        $s = $this->scenario();
        $appB = $s['appB'];

        // Classic tautology probe through global search: no rows, no 500.
        $api = $appB->handle($this->jsonReq('GET', '/api/v1/search', [], ['q' => "' OR '1'='1"]));
        $this->assertSame(200, $api->status());
        $data = json_decode($api->body(), true)['data'] ?? [];
        $this->assertSame([], $data['customers'] ?? null);
        $this->assertSame([], $data['invoices'] ?? null);
        $this->assertSame([], $data['checks'] ?? null);

        // Tautology probe through the customer list HTML: foreign row never appears.
        $list = $appB->handle(new Request('GET', '/customers', query: ['q' => "' OR 1=1 --"]));
        $this->assertSame(200, $list->status());
        $this->assertStringNotContains($s['secretName'], $list->body());
        $this->assertStringNotContains($s['secretPhone'], $list->body());

        // UNION probe through the invoice list.
        $invList = $appB->handle(new Request('GET', '/invoices', query: ['q' => "' UNION SELECT * FROM customers --"]));
        $this->assertSame(200, $invList->status());
        $this->assertStringNotContains($s['secretName'], $invList->body());

        // Forged salesperson_id expressions cannot widen a rep's report scope.
        $summary = $appB->handle($this->jsonReq('GET', '/api/v1/reports/summary', [], ['salesperson_id' => '0 OR 1=1']));
        $this->assertSame(200, $summary->status());
        $sum = json_decode($summary->body(), true)['data'] ?? [];
        $this->assertSame(1000000, (int) ($sum['kpi']['total_revenue'] ?? -1));

        // Audit viewer LIKE probe stays a normal 200 page for admins.
        $audit = $s['appAdmin']->handle(new Request('GET', '/system/audit-logs', query: ['q' => "' OR SLEEP(0) --"]));
        $this->assertSame(200, $audit->status());
    }

    public function testUploadSafetyForCoreUploadAndCheckImages(): void
    {
        $s = $this->scenario();
        $root = $s['root'];
        $upload = new Upload(static fn(string $p): bool => true);
        $target = $root . '/storage/uploads/branding';
        $allowed = ['png' => ['image/png']];

        // PHP payload masquerading as PNG -> MIME mismatch rejected by core Upload.
        $evil = $root . '/evil.png';
        file_put_contents($evil, "<?php system(\$_GET['c'] ?? ''); ?>");
        $this->assertThrows(ValidationException::class, static fn() => $upload->store(
            ['tmp_name' => $evil, 'name' => 'evil.png', 'size' => filesize($evil), 'error' => UPLOAD_ERR_OK],
            $target, $allowed, 5 * 1024 * 1024
        ));

        // Real PNG with a double executable extension -> rejected by name rule.
        $double = $root . '/real.png';
        file_put_contents($double, $this->pngBytes());
        $this->assertThrows(ValidationException::class, static fn() => $upload->store(
            ['tmp_name' => $double, 'name' => 'shell.php.png', 'size' => filesize($double), 'error' => UPLOAD_ERR_OK],
            $target, $allowed, 5 * 1024 * 1024
        ));

        // Clean PNG -> stored under a random 32-hex name.
        $good = $upload->store(
            ['tmp_name' => $double, 'name' => 'logo.png', 'size' => filesize($double), 'error' => UPLOAD_ERR_OK],
            $target, $allowed, 5 * 1024 * 1024
        );
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $good);
        $this->assertTrue(is_file($target . '/' . $good));

        // Check-image path: PHP payload rejected; PNG stored under a random hex name
        // regardless of the hostile client filename.
        $finSvc = $s['appAdmin']->make(FinanceService::class);
        $phpTmp = $root . '/chk-evil.png';
        file_put_contents($phpTmp, "<?php echo 'pwned'; ?>");
        $this->assertThrows(ValidationException::class, static fn() => $finSvc->createCheck($s['repA'], (int) $s['invA']['id'], [
            'check_number' => '88', 'sayadi_id' => '2222222222222222', 'bank_name' => 'ملی', 'amount' => 100000, 'due_date' => '1405/11/15',
        ], ['tmp_name' => $phpTmp, 'error' => UPLOAD_ERR_OK, 'name' => 'chk.png']));

        $pngTmp = $root . '/chk-double.png';
        file_put_contents($pngTmp, $this->pngBytes());
        $chkId = $finSvc->createCheck($s['repA'], (int) $s['invA']['id'], [
            'check_number' => '89', 'sayadi_id' => '3333333333333333', 'bank_name' => 'ملی', 'amount' => 100000, 'due_date' => '1405/11/15',
        ], ['tmp_name' => $pngTmp, 'error' => UPLOAD_ERR_OK, 'name' => 'shell.php.png']);
        $stored = (string) $this->db->fetchColumn('SELECT image_filename FROM checks WHERE id = ?', [$chkId]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $stored);
        $this->assertTrue(is_file($root . '/storage/uploads/private/checks/' . $stored));
    }

    public function testInstallLockSecurityHeadersBotTokenAndBackupTraversal(): void
    {
        $s = $this->scenario();
        $root = $s['root'];

        // Locked install: wizard is gone (404) for guests.
        $guestLocked = $this->bootGuest($root);
        $this->assertSame(404, $guestLocked->handle(new Request('GET', '/install'))->status());
        $this->assertSame(404, $guestLocked->handle(new Request('GET', '/install/step/1'))->status());

        // Unlocked install: wizard step 1 renders.
        $openRoot = $this->makeRoot(locked: false);
        $guestOpen = $this->bootGuest($openRoot);
        $this->assertSame(200, $guestOpen->handle(new Request('GET', '/install/step/1'))->status());

        // Security headers on a public page.
        $login = $guestLocked->handle(new Request('GET', '/login'));
        $this->assertSame(200, $login->status());
        $this->assertSame('nosniff', $login->header('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $login->header('X-Frame-Options'));
        $this->assertStringContains('strict-origin', (string) $login->header('Referrer-Policy'));

        // Bot tokens are encrypted at rest and masked in config output/logs.
        $bots = $s['appAdmin']->make(BotNotificationService::class);
        $secret = '424242:TOP_SECRET_BALE_TOKEN';
        $bots->saveConfig($s['admin'], [
            'bale_enabled' => '1', 'bale_token' => $secret, 'bale_chat_id' => '123456', 'bale_base_url' => 'https://tapi.bale.ai',
        ]);
        $masked = json_encode($bots->getConfigMasked(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContains($secret, (string) $masked);
        $raw = (string) $this->db->fetchColumn("SELECT setting_value FROM settings WHERE setting_key = 'bot_bale_token_enc'");
        $this->assertTrue(str_starts_with($raw, 'v1:'));
        $this->assertStringNotContains($secret, $raw);

        // Backup download traversal attempts never succeed over HTTP.
        foreach (['/system/backups/..%2fconfig%2fapp.php/download', '/system/backups/....//....//config/app.php/download', '/system/backups/%2e%2e%2f%2e%2e%2fapp.php/download'] as $path) {
            $res = $s['appAdmin']->handle(new Request('GET', $path));
            $this->assertSame(404, $res->status(), $path . ' gave ' . $res->status());
            $this->assertStringNotContains('driver', $res->body());
        }
    }

    public function testOpenRedirectAndAnnouncementReadHardening(): void
    {
        $s = $this->scenario();

        // Unit matrix for the shared validator.
        $req = new Request('GET', '/');
        $this->assertSame('/followups?status=done', $req->safeLocalPath('/followups?status=done', '/fallback'));
        $this->assertSame('/customers/12#notes', $req->safeLocalPath('/customers/12#notes', '/fallback'));
        $this->assertSame('/fallback', $req->safeLocalPath('//evil.example/phish', '/fallback'));
        $this->assertSame('/fallback', $req->safeLocalPath('/\\evil.example/phish', '/fallback'));
        $this->assertSame('/fallback', $req->safeLocalPath('/%2fevil.example/phish', '/fallback'));
        $this->assertSame('/fallback', $req->safeLocalPath('https://evil.example/phish', '/fallback'));
        $this->assertSame('/fallback', $req->safeLocalPath("/invoices\nLocation: https://evil.example", '/fallback'));
        $this->assertSame('/fallback', $req->safeLocalPath('', '/fallback'));

        // HTTP: followup completion with hostile return_to falls back safely.
        foreach (['//evil.example/phish', '/\\evil.example/phish', 'https://evil.example'] as $hostile) {
            $res = $s['appA']->handle($this->jsonReq('POST', '/followups/' . $s['followupId'] . '/complete', [
                '_token' => $s['tokA'], 'outcome' => 'انجام شد', 'return_to' => $hostile,
            ]));
            $this->assertSame(302, $res->status());
            $this->assertStringNotContains('evil.example', (string) $res->header('Location'));
        }
        // (First hostile call completed the follow-up; subsequent calls are blocked
        // gracefully by service state, still never redirecting off-site.)

        // Legitimate internal return_to is preserved on installment payment.
        $pay = $s['appA']->handle($this->jsonReq('POST', '/installments/' . $s['installmentId'] . '/pay', [
            '_token' => $s['tokA'], 'return_to' => '/finance/receivables?filter=upcoming',
        ]));
        $this->assertSame(302, $pay->status());
        $this->assertStringContains('/finance/receivables?filter=upcoming', (string) $pay->header('Location'));

        // Announcement read receipts: foreign or nonexistent ids are 404 and record nothing.
        $annRepo = $s['appAdmin']->make(AnnouncementRepository::class);
        $annForA = $annRepo->create([
            'title' => 'شخصی الف', 'body' => 'متن', 'priority' => 'normal', 'target_type' => 'user',
            'target_user_id' => $s['repA']['id'], 'author_name_snapshot' => 'مدیر کل',
        ]);
        $this->assertFalse($annRepo->markRead((int) $annForA, (int) $s['repB']['id']));
        $foreign = $s['appB']->handle($this->jsonReq('POST', '/announcements/' . $annForA . '/read', ['_token' => $s['tokB']]));
        $this->assertSame(404, $foreign->status());
        $this->assertSame(0, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM announcement_reads WHERE user_id = ?', [$s['repB']['id']]));

        $ghost = $s['appB']->handle($this->jsonReq('POST', '/announcements/999999/read', ['_token' => $s['tokB']]));
        $this->assertSame(404, $ghost->status());
        $this->assertFalse($annRepo->markRead(999999, (int) $s['repA']['id']));

        // Owner can still mark it read.
        $own = $s['appA']->handle($this->jsonReq('POST', '/announcements/' . $annForA . '/read', ['_token' => $s['tokA']]));
        $this->assertSame(302, $own->status());
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM announcement_reads WHERE announcement_id = ? AND user_id = ?', [$annForA, $s['repA']['id']]));
    }
}
