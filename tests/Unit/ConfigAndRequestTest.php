<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\Request;
use Tests\TestCase;

final class ConfigAndRequestTest extends TestCase
{
    public function testConfigLoadsEnvAndDetectsSubfolderBasePath(): void
    {
        $dir = $this->createTempDir('cfg_');
        mkdir($dir . '/storage/config', 0755, true);
        file_put_contents($dir . '/.env', "DB_HOST=db.local\nDB_PORT=3307\nAPP_DEBUG=true\n");

        $config = new Config($dir);
        $this->assertFalse($config->isInstalled());
        $this->assertSame('db.local', $config->get('db.host'));
        $this->assertSame(3307, $config->get('db.port'));
        $this->assertTrue($config->get('app.debug'));
        $this->assertSame('/crm', $config->basePath(['SCRIPT_NAME' => '/crm/index.php']));
        $this->assertSame('', $config->basePath(['SCRIPT_NAME' => '/index.php']));

        // Installed only when both config and lock exist
        file_put_contents($dir . '/storage/config/app.php', "<?php return ['app' => ['base_path' => '/gaz/']];");
        $this->assertFalse($config->isInstalled());
        file_put_contents($dir . '/storage/config/installed.lock', '2026-12-17T00:00:00Z');
        $config2 = new Config($dir);
        $this->assertTrue($config2->isInstalled());
        $this->assertSame('/gaz', $config2->basePath(['SCRIPT_NAME' => '/ignored/index.php']));
    }

    public function testRequestBasePathAndJsonAndOpenRedirectGuard(): void
    {
        $req = new Request(
            'POST',
            '/crm/api/v1/test/',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_HOST' => 'crm.example.com',
                'HTTP_REFERER' => 'https://evil.example.com/phish',
            ],
            [],
            '{"hello":"world"}',
            '/crm'
        );

        $this->assertSame('/api/v1/test', $req->path());
        $this->assertTrue($req->wantsJson());
        $this->assertSame('world', $req->input('hello'));
        $this->assertSame('/dashboard', $req->referer('/dashboard'));
    }
}
