<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\AnalyticsRepository;
use App\Repositories\AnnouncementRepository;
use App\Repositories\BotLogRepository;
use App\Repositories\JobRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\BotNotificationService;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\ProductService;
use App\Services\QueueWorkerService;
use App\Services\SettingService;
use Tests\DatabaseTestCase;

final class Phase2Batch3Test extends DatabaseTestCase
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
        $root = $this->createTempDir('p2b3_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/backups', 0755, true);
        mkdir($root . '/storage/cache', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    public function testAnalyticsScopingAndSalesExport(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_an', 'super_admin', 'مدیر');
        $repA = $this->createActor('repa_an', 'sales_rep', 'الف');
        $repB = $this->createActor('repb_an', 'sales_rep', 'ب');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appA = $this->bootAs((int) $repA['id'], $root);

        $p = $appAdm->make(ProductService::class)->create($admin, ['sku' => 'AN-1', 'name' => 'گز تحلیلی', 'price_retail' => 500000, 'stock_qty' => 20]);
        $cA = $appAdm->make(CustomerService::class)->create($repA, ['customer_type' => 'individual', 'full_name' => 'م A', 'channel' => 'in_person', 'phone' => '09131110001']);
        $cB = $appAdm->make(CustomerService::class)->create($repB, ['customer_type' => 'individual', 'full_name' => 'م B', 'channel' => 'b2b', 'phone' => '09131110002']);

        $appAdm->make(InvoiceService::class)->create($repA, ['customer_id' => $cA['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $p['id'], 'quantity' => 1]]]);
        $appAdm->make(InvoiceService::class)->create($repB, ['customer_id' => $cB['id'], 'doc_type' => 'invoice', 'items' => [['product_id' => $p['id'], 'quantity' => 3]]]);

        $repo = $appAdm->make(AnalyticsRepository::class);
        $all = $repo->summary([], null);
        $onlyA = $repo->summary([], (int) $repA['id']);
        $this->assertSame(2000000, $all['kpi']['total_revenue']);
        $this->assertSame(500000, $onlyA['kpi']['total_revenue']);
        $this->assertSame([], $onlyA['by_staff']);
        $this->assertCount(6, $all['monthly']);

        $page = $appA->handle(new Request('GET', '/reports'));
        $this->assertSame(200, $page->status());
        $this->assertStringContains('chart.min.js', $page->body());

        $xlsx = $appA->handle(new Request('GET', '/reports/export-sales', query: ['format' => 'xlsx']));
        $this->assertSame(200, $xlsx->status());
        $this->assertTrue(str_starts_with($xlsx->body(), 'PK'));
    }

    public function testBotsEncryptionSsrfQueueWorkerAndRedaction(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_bot', 'super_admin', 'مدیر');
        $rep = $this->createActor('rep_bot', 'sales_rep', 'فروشنده');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appRep = $this->bootAs((int) $rep['id'], $root);

        $this->assertSame(403, $appRep->handle(new Request('GET', '/integrations/bots'))->status());
        $this->assertSame(403, $appRep->handle(new Request('GET', '/system/jobs'))->status());

        $settings = $appAdm->make(SettingService::class);
        $crypto = $appAdm->make(Crypto::class);
        $jobs = $appAdm->make(JobRepository::class);
        $logs = $appAdm->make(BotLogRepository::class);
        $audit = $appAdm->make(AuditLogger::class);

        $sentUrls = [];
        $bots = new BotNotificationService($settings, $crypto, $jobs, $logs, $audit, function (string $url, array $payload) use (&$sentUrls): array {
            $sentUrls[] = $url;
            if (str_contains($payload['text'], 'FAIL')) {
                return ['ok' => false, 'status' => 500, 'body' => 'err ' . $url, 'error' => 'failed at ' . $url];
            }
            return ['ok' => true, 'status' => 200, 'body' => '{"ok":true}', 'error' => null];
        });

        // SSRF blocked
        $this->assertThrows(ValidationException::class, static fn() => $bots->saveConfig($admin, [
            'bale_base_url' => 'http://127.0.0.1:8080',
        ]));
        $this->assertThrows(ValidationException::class, static fn() => $bots->saveConfig($admin, [
            'telegram_base_url' => 'https://169.254.169.254',
        ]));

        $secretToken = '999999:SUPER_SECRET_TOKEN_XYZ';
        $bots->saveConfig($admin, [
            'bale_enabled' => '1',
            'bale_token' => $secretToken,
            'bale_chat_id' => '555111',
            'bale_base_url' => 'https://tapi.bale.ai',
        ]);
        // Stored token is encrypted, never plaintext
        $rawEnc = $settings->getString('bot_bale_token_enc', '');
        $this->assertTrue(str_starts_with($rawEnc, 'v1:'));
        $this->assertFalse(str_contains($rawEnc, $secretToken));

        $bots->enqueueForEnabled('invoice.created', 'سلام بله');
        $bots->enqueueMessage('bale', 'FAIL msg', 'test');

        $worker = new QueueWorkerService($jobs, $bots);
        $stats = $worker->processBatch(10);
        $this->assertSame(2, $stats['processed']);
        $this->assertSame(1, $stats['succeeded']);
        $this->assertSame(1, $stats['failed']);
        $this->assertTrue(str_starts_with($sentUrls[0], 'https://tapi.bale.ai/bot' . $secretToken));

        // Token MUST be scrubbed from bot_logs error_message
        $recentLogs = $logs->listRecent(10);
        $this->assertCount(2, $recentLogs);
        $this->assertFalse(str_contains((string) $recentLogs[0]['error_message'], $secretToken));
        $this->assertStringContains('[REDACTED]', (string) $recentLogs[0]['error_message']);

        // Creating a customer automatically enqueues a notification job when bot is enabled (FR-17)
        $beforePending = $jobs->counts()['pending'];
        $appAdm->make(CustomerService::class)->create($admin, ['customer_type' => 'individual', 'full_name' => 'مشتری اعلانی', 'channel' => 'online', 'phone' => '09138881111']);
        $this->assertSame($beforePending + 1, $jobs->counts()['pending']);
    }

    public function testAnnouncementsTargetingAndAuditViewerRbac(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_an2', 'super_admin', 'مدیر');
        $rep = $this->createActor('rep_an2', 'sales_rep', 'فروشنده');
        $mgr = $this->createActor('mgr_an2', 'sales_manager', 'سرپرست');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appRep = $this->bootAs((int) $rep['id'], $root);

        $this->assertSame(403, $appRep->handle(new Request('GET', '/system/audit-logs'))->status());
        $this->assertSame(200, $appAdm->handle(new Request('GET', '/system/audit-logs'))->status());

        $repo = $appAdm->make(AnnouncementRepository::class);
        $aAll = $repo->create(['title' => 'عمومی', 'body' => 'متن', 'priority' => 'normal', 'target_type' => 'all', 'author_name_snapshot' => 'مدیر']);
        $repo->create(['title' => 'فقط مدیران', 'body' => 'محرمانه', 'priority' => 'urgent', 'target_type' => 'role', 'target_role_id' => $mgr['role_id'], 'author_name_snapshot' => 'مدیر']);
        $repo->create(['title' => 'شخصی فروشنده', 'body' => 'سلام', 'priority' => 'important', 'target_type' => 'user', 'target_user_id' => $rep['id'], 'author_name_snapshot' => 'مدیر']);

        $this->assertSame(2, $repo->countUnread((int) $rep['id'], (int) $rep['role_id']));
        $repo->markRead($aAll, (int) $rep['id']);
        $this->assertSame(1, $repo->countUnread((int) $rep['id'], (int) $rep['role_id']));

        $cntRes = json_decode($appRep->handle(new Request('GET', '/api/v1/announcements/unread-count', server: ['HTTP_ACCEPT' => 'application/json']))->body(), true);
        $this->assertSame(1, (int) $cntRes['data']['count']);
    }

    public function testPurePhpBackupRestoreAndSecurity(): void
    {
        $root = $this->makeRoot();
        $admin = $this->createActor('adm_bk', 'super_admin', 'مدیر');
        $rep = $this->createActor('rep_bk', 'sales_rep', 'فروشنده');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appRep = $this->bootAs((int) $rep['id'], $root);

        $this->assertSame(403, $appRep->handle(new Request('GET', '/system/backups'))->status());

        $custSvc = $appAdm->make(CustomerService::class);
        $c = $custSvc->create($admin, ['customer_type' => 'individual', 'full_name' => 'مشتری بکاپ', 'channel' => 'in_person', 'phone' => '09139990001', 'notes_summary' => "خط اول\nخط دوم"]);

        $bkSvc = $appAdm->make(BackupService::class);
        $bk = $bkSvc->createBackup($admin);
        $this->assertTrue($bk['size'] > 100);

        // Path traversal rejected
        $this->assertThrows(NotFoundException::class, static fn() => $bkSvc->resolveDownloadPath('../config/app.php'));

        // Delete customer row directly, then restore -> customer returns with multiline note intact
        $this->db->execute('DELETE FROM customers WHERE id = ?', [$c['id']]);
        $this->assertSame(0, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM customers WHERE id = ?', [$c['id']]));

        $executed = $bkSvc->restoreBackup($admin, $bk['filename']);
        $this->assertTrue($executed > 5);
        $restoredNote = (string) $this->db->fetchColumn('SELECT notes_summary FROM customers WHERE id = ?', [$c['id']]);
        $this->assertSame("خط اول\nخط دوم", $restoredNote);

        // Tampered backup with DROP TABLE rejected
        $badName = 'backup-20261217-120000-abcdef.sql';
        file_put_contents($root . '/storage/backups/' . $badName, "-- CRM-GAZ BACKUP V1\nDROP TABLE users;\n");
        $this->assertThrows(ValidationException::class, static fn() => $bkSvc->restoreBackup($admin, $badName));
    }
}
