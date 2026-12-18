<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\SettingRepository;
use App\Services\InstallService;
use App\Services\SettingService;
use Tests\SqliteSchemaTranslator;
use Tests\TestCase;

final class InstallWizardFlowTest extends TestCase
{
    public function testUninstalledAppRedirectsToInstallAndRendersStep1(): void
    {
        $root = $this->createTempDir('inst_redir_');
        mkdir($root . '/storage', 0755, true);

        $app = crm_bootstrap($root, null, Session::inMemory());

        $r1 = $app->handle(new Request('GET', '/dashboard'));
        $this->assertSame(302, $r1->status());
        $this->assertSame('/install', $r1->header('Location'));

        $r2 = $app->handle(new Request('GET', '/login'));
        $this->assertSame(302, $r2->status());
        $this->assertSame('/install', $r2->header('Location'));

        $rApi = $app->handle(new Request('GET', '/api/v1/customers'));
        $this->assertSame(503, $rApi->status());

        // /health stays accessible
        $health = $app->handle(new Request('GET', '/health'));
        $this->assertSame(200, $health->status());

        // /install/step/1 renders cleanly
        $step1 = $app->handle(new Request('GET', '/install/step/1'));
        $this->assertSame(200, $step1->status());
        $this->assertStringContains('مرحله ۱', $step1->body());
        $this->assertStringContains('dir="rtl"', $step1->body());
    }

    public function testFullInstallCreatesConfigAdminSettingsAndLocksWizard(): void
    {
        $root = $this->createTempDir('inst_full_');
        $dbFile = $root . '/crm.sqlite';
        mkdir($root . '/storage', 0755, true);

        $config = new Config($root, ['db' => ['allow_sqlite' => true]]);
        $installer = new InstallService($config);

        $payload = [
            'db' => ['driver' => 'sqlite', 'database' => $dbFile],
            'admin' => [
                'full_name' => 'علی محمدی',
                'username' => 'SuperBoss',
                'email' => 'boss@gaz.ir',
                'phone' => '۰۹۱۳۱۲۳۴۵۶۷',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ],
            'branding' => [
                'brand_name' => 'گز اصیل اصفهان',
                'brand_tagline' => 'ممتاز و تازه',
                'contact_phone' => '03132220000',
            ],
            'finance' => [
                'currency_code' => 'IRT',
                'thermal_width_mm' => 58,
            ],
            'theme' => [
                'theme_palette' => 'saffron',
                'theme_mode' => 'dark',
            ],
            'base_path' => '/crm',
        ];

        $res = $installer->install($payload, static fn(string $sql): string => SqliteSchemaTranslator::translate($sql));
        $this->assertSame(1, $res['admin_id']);
        $this->assertTrue(is_file($config->configFilePath()));
        $this->assertTrue(is_file($config->lockFilePath()));

        // Verify generated config is valid PHP return array with 64-char hex app_key
        $loaded = require $config->configFilePath();
        $this->assertSame(64, strlen($loaded['app']['key']));
        $this->assertSame('/crm', $loaded['app']['base_path']);
        $originalKey = $loaded['app']['key'];

        // Verify admin user & settings persisted
        $db = Database::fromConfig(['driver' => 'sqlite', 'database' => $dbFile]);
        $user = $db->fetchOne('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = 1');
        $this->assertSame('superboss', $user['username']);
        $this->assertSame('09131234567', $user['phone']);
        $this->assertSame('super_admin', $user['role_slug']);
        $this->assertTrue(password_verify('StrongPass123!', $user['password_hash']));

        $settings = new SettingService(new SettingRepository($db), new Crypto($originalKey));
        $this->assertTrue($settings->isAppInstalledInDb());
        $this->assertSame('گز اصیل اصفهان', $settings->getString('brand_name'));
        $this->assertSame('IRT', $settings->currencyCode());
        $this->assertSame(58, $settings->thermalWidth());
        $this->assertSame('saffron', $settings->defaultPalette());
        $this->assertSame('dark', $settings->defaultMode());

        // Re-running install fails and never overwrites APP_KEY or admin
        $this->assertThrows(ConflictException::class, static function () use ($installer, $payload): void {
            $installer->install($payload);
        });
        $loadedAfter = require $config->configFilePath();
        $this->assertSame($originalKey, $loadedAfter['app']['key']);
        $this->assertSame(1, (int) $db->fetchColumn('SELECT COUNT(*) FROM users'));

        // Even with installed.lock removed, DB flag still keeps wizard locked
        unlink($config->lockFilePath());
        $this->assertTrue($installer->isLocked());
        $this->assertThrows(ConflictException::class, static function () use ($installer, $payload): void {
            $installer->install($payload);
        });

        // HTTP guard returns 404 on /install and POST /install/complete even with valid CSRF
        $session = Session::inMemory();
        $app = crm_bootstrap($root, null, $session);
        /** @var Csrf $csrf */
        $csrf = $app->make(Csrf::class);
        $this->assertSame(404, $app->handle(new Request('GET', '/install'))->status());
        $this->assertSame(404, $app->handle(new Request('POST', '/install/complete', post: ['_token' => $csrf->token()]))->status());
    }

    public function testInstallRejectsWeakPasswordInvalidPaletteAndCurrency(): void
    {
        $root = $this->createTempDir('inst_val_');
        $config = new Config($root, ['db' => ['allow_sqlite' => true]]);
        $installer = new InstallService($config);

        $base = [
            'db' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin' => [
                'full_name' => 'مدیر',
                'username' => 'admin',
                'password' => '1234',
                'password_confirmation' => '1234',
            ],
            'branding' => ['brand_name' => 'گز تست'],
            'finance' => ['currency_code' => 'IRT', 'thermal_width_mm' => 80],
            'theme' => ['theme_palette' => 'pistachio', 'theme_mode' => 'light'],
        ];
        $this->assertThrows(ValidationException::class, static fn() => $installer->install($base));

        $base['admin']['password'] = 'StrongPass123';
        $base['admin']['password_confirmation'] = 'StrongPass123';
        $base['theme']['theme_palette'] = 'invalid-palette';
        $this->assertThrows(ValidationException::class, static fn() => $installer->install($base));

        $base['theme']['theme_palette'] = 'pistachio';
        $base['finance']['currency_code'] = 'USD';
        $this->assertThrows(ValidationException::class, static fn() => $installer->install($base));
    }

    public function testSettingServiceEncryptsAndDecryptsAtRest(): void
    {
        $db = Database::fromConfig(['driver' => 'sqlite', 'database' => ':memory:']);
        $db->exec('CREATE TABLE settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, is_encrypted INTEGER, updated_at TEXT)');
        $repo = new SettingRepository($db);
        $crypto = new Crypto(Crypto::generateKey());
        $svc = new SettingService($repo, $crypto);

        $svc->set('bot_token', '999:secret-token-value', true);
        $raw = $repo->get('bot_token');
        $this->assertSame(1, $raw['is_encrypted']);
        $this->assertNotSame('999:secret-token-value', $raw['setting_value']);
        $this->assertStringNotContains('secret-token-value', (string) $raw['setting_value']);

        $svc->flushCache();
        $this->assertSame('999:secret-token-value', $svc->getString('bot_token'));
    }
}
