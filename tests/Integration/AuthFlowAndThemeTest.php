<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use Tests\DatabaseTestCase;

final class AuthFlowAndThemeTest extends DatabaseTestCase
{
    private function bootInstalledApp(Session $session): App
    {
        $root = $this->createTempDir('auth_app_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/cache/ratelimit', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return $app;
    }

    private function createUser(string $username, string $roleSlug, string $password = 'Pass1234!', bool $active = true): int
    {
        $repo = new UserRepository($this->db);
        return $repo->create([
            'role_id' => $this->roleId($roleSlug),
            'full_name' => 'کاربر ' . $username,
            'username' => $username,
            'email' => $username . '@gaz.ir',
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_active' => $active ? 1 : 0,
        ]);
    }

    public function testLoginLogoutAuditAndGenericError(): void
    {
        $this->createUser('rep1', 'sales_rep', 'Secret123!');
        $session = Session::inMemory();
        $app = $this->bootInstalledApp($session);
        $token = $app->make(Csrf::class)->token();

        // Login page renders cleanly
        $page = $app->handle(new Request('GET', '/login'));
        $this->assertSame(200, $page->status());
        $this->assertStringContains('ورود به حساب کاربری', $page->body());

        // Wrong password and unknown user return identical generic message
        $bad1 = $app->handle(new Request('POST', '/login', post: ['_token' => $token, 'identity' => 'rep1', 'password' => 'wrong'], server: ['HTTP_ACCEPT' => 'application/json']));
        $bad2 = $app->handle(new Request('POST', '/login', post: ['_token' => $token, 'identity' => 'nobody', 'password' => 'wrong'], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(401, $bad1->status());
        $this->assertSame(401, $bad2->status());
        $this->assertSame(
            json_decode($bad1->body(), true)['error']['message'],
            json_decode($bad2->body(), true)['error']['message']
        );

        // Valid login succeeds, logs audit, sets last_login_at
        $ok = $app->handle(new Request('POST', '/login', post: ['_token' => $token, 'identity' => 'REP1', 'password' => 'Secret123!'], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(200, $ok->status());
        $this->assertSame(1, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login'"));
        $this->assertNotNull($this->db->fetchColumn("SELECT last_login_at FROM users WHERE username = 'rep1'"));

        // Logout without CSRF is rejected
        $badOut = $app->handle(new Request('POST', '/logout'));
        $this->assertSame(419, $badOut->status());

        // Logout with new rotated CSRF clears session & logs auth.logout
        $newToken = $app->make(Csrf::class)->token();
        $out = $app->handle(new Request('POST', '/logout', post: ['_token' => $newToken]));
        $this->assertSame(302, $out->status());
        $this->assertFalse($app->make(AuthService::class)->check());
        $this->assertSame(1, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.logout'"));
    }

    public function testInactiveAndDeletedUsersAreBlockedAndEvictedMidSession(): void
    {
        $inactiveId = $this->createUser('disabled', 'sales_rep', 'Secret123!', false);
        $activeId = $this->createUser('active', 'sales_rep', 'Secret123!', true);
        $session = Session::inMemory();
        $app = $this->bootInstalledApp($session);
        $auth = $app->make(AuthService::class);

        $this->assertNull($auth->attempt('disabled', 'Secret123!'));
        $this->assertNotNull($auth->attempt('active', 'Secret123!'));
        $this->assertTrue($auth->check());

        // Deactivate user mid-session -> evicted on next check
        (new UserRepository($this->db))->setActive($activeId, false);
        $auth->flushCache();
        $this->assertNull($auth->user());

        $res = $app->handle(new Request('GET', '/profile'));
        $this->assertSame(302, $res->status());
        $this->assertSame('/login', $res->header('Location'));

        // Soft-deleted user cannot log in
        $users = new UserRepository($this->db);
        $users->setActive($inactiveId, true);
        $users->softDelete($inactiveId);
        $this->assertNull($auth->attempt('disabled', 'Secret123!'));
    }

    public function testLoginRateLimitAndThemePreferencePersistence(): void
    {
        $uid = $this->createUser('rep2', 'sales_rep', 'Secret123!');
        $session = Session::inMemory();
        $app = $this->bootInstalledApp($session);
        $token = $app->make(Csrf::class)->token();

        // 10 failed attempts
        for ($i = 0; $i < 10; $i++) {
            $r = $app->handle(new Request('POST', '/login', post: ['_token' => $token, 'identity' => 'rep2', 'password' => 'bad'], server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.1.1.5']));
            $this->assertSame(401, $r->status());
        }
        // 11th triggers 429
        $r11 = $app->handle(new Request('POST', '/login', post: ['_token' => $token, 'identity' => 'rep2', 'password' => 'Secret123!'], server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.1.1.5']));
        $this->assertSame(429, $r11->status());

        // Login from different IP & persist theme
        $ok = $app->handle(new Request('POST', '/login', post: ['_token' => $token, 'identity' => 'rep2', 'password' => 'Secret123!'], server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.1.1.6']));
        $this->assertSame(200, $ok->status());
        $tok2 = $app->make(Csrf::class)->token();

        $badTheme = $app->handle(new Request('POST', '/api/v1/preferences/theme', post: ['theme_mode' => 'rainbow'], server: ['HTTP_X_CSRF_TOKEN' => $tok2]));
        $this->assertSame(422, $badTheme->status());

        $okTheme = $app->handle(new Request('POST', '/api/v1/preferences/theme', post: ['theme_mode' => 'dark', 'theme_palette' => 'turquoise'], server: ['HTTP_X_CSRF_TOKEN' => $tok2]));
        $this->assertSame(200, $okTheme->status());

        $row = $this->db->fetchOne('SELECT theme_mode, theme_palette FROM users WHERE id = ?', [$uid]);
        $this->assertSame('dark', $row['theme_mode']);
        $this->assertSame('turquoise', $row['theme_palette']);
    }
}
