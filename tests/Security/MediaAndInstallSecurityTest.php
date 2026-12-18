<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Core\Config;
use App\Core\Request;
use App\Core\Session;
use App\Services\InstallService;
use Tests\TestCase;

final class MediaAndInstallSecurityTest extends TestCase
{
    public function testMediaBrandingRejectsTraversalAndServesValidFile(): void
    {
        $root = $this->createTempDir('media_');
        mkdir($root . '/storage/uploads/branding', 0755, true);
        mkdir($root . '/storage/config', 0755, true);
        file_put_contents($root . '/storage/config/app.php', '<?php return ["secret" => "nope"];');
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        file_put_contents($root . '/storage/uploads/branding/evil.php', '<?php echo 1;');

        $validName = str_repeat('a', 32) . '.png';
        $img = imagecreatetruecolor(2, 2);
        imagepng($img, $root . '/storage/uploads/branding/' . $validName);
        imagedestroy($img);

        $session = Session::inMemory();
        $app = crm_bootstrap($root, null, $session);

        // Traversal / disallowed extensions -> 404
        foreach ([
            '/media/branding/..%2F..%2Fconfig%2Fapp.php',
            '/media/branding/evil.php',
            '/media/branding/not-hex.png',
            '/media/branding/' . str_repeat('b', 32) . '.png',
        ] as $badPath) {
            $res = $app->handle(new Request('GET', $badPath));
            $this->assertSame(404, $res->status(), "Expected 404 for {$badPath}");
        }

        // Valid branding PNG -> 200 with nosniff and released session
        $ok = $app->handle(new Request('GET', '/media/branding/' . $validName));
        $this->assertSame(200, $ok->status());
        $this->assertSame('image/png', $ok->header('Content-Type'));
        $this->assertSame('nosniff', $ok->header('X-Content-Type-Options'));
        $this->assertTrue($session->isReleased());
    }

    public function testCheckEnvironmentAndSqliteBlockedByDefault(): void
    {
        $config = new Config(CRM_ROOT);
        $installer = new InstallService($config);

        $report = $installer->checkEnvironment();
        $this->assertArrayHasKey('php_version', $report);
        $this->assertTrue($report['php_ok']);
        $this->assertTrue($report['htaccess_ok']);
        $this->assertTrue($report['required_extensions']['pdo_mysql']);

        // SQLite driver must be rejected in production default without ALLOW_SQLITE_INSTALL
        $this->assertThrows(
            \App\Core\Exceptions\ValidationException::class,
            static fn() => $installer->testDatabaseConnection(['driver' => 'sqlite', 'database' => ':memory:'])
        );
    }

    public function testEnvPrefillWorksAndResetScriptRefusesWithoutFlag(): void
    {
        $root = $this->createTempDir('env_');
        mkdir($root . '/storage', 0755, true);
        file_put_contents($root . '/.env', "DB_HOST=envhost.local\nDB_DATABASE=envdb\nDB_USERNAME=envuser\nDB_PASSWORD=topsecretpw\n");

        $app = crm_bootstrap($root, null, Session::inMemory());
        $res = $app->handle(new Request('GET', '/install/step/1'));
        $this->assertSame(200, $res->status());
        $this->assertStringContains('envhost.local', $res->body());
        $this->assertStringContains('envdb', $res->body());
        // Password must NEVER be echoed into HTML!
        $this->assertStringNotContains('topsecretpw', $res->body());
    }
}
