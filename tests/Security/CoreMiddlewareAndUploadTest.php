<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Core\Csrf;
use App\Core\Exceptions\ValidationException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Upload;
use Tests\TestCase;

final class CoreMiddlewareAndUploadTest extends TestCase
{
    public function testHealthEndpointAndSecurityHeaders(): void
    {
        $session = Session::inMemory();
        $app = crm_bootstrap(CRM_ROOT, ['app' => ['allow_iframe_preview' => false]], $session);
        $res = $app->handle(new Request('GET', '/health'));

        $this->assertSame(200, $res->status());
        $this->assertSame('nosniff', $res->header('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $res->header('X-Frame-Options'));
        $this->assertNotNull($res->header('Referrer-Policy'));
        $body = json_decode($res->body(), true);
        $this->assertTrue($body['ok']);
        $this->assertSame('ok', $body['data']['status']);
    }

    private function installedRoot(): string
    {
        $root = $this->createTempDir('mw_inst_');
        mkdir($root . '/storage/config', 0755, true);
        file_put_contents($root . '/storage/config/app.php', "<?php return ['db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');
        return $root;
    }

    public function testCsrfMiddlewareBlocksMissingAndAcceptsValidToken(): void
    {
        $session = Session::inMemory();
        $app = crm_bootstrap($this->installedRoot(), null, $session);
        $app->router()->post('/ping', static fn() => Response::apiSuccess(['pong' => true]));

        // Missing token -> 419
        $bad = $app->handle(new Request('POST', '/ping', server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(419, $bad->status());

        /** @var Csrf $csrf */
        $csrf = $app->make(Csrf::class);
        $token = $csrf->token();

        // Valid form token
        $okForm = $app->handle(new Request('POST', '/ping', post: ['_token' => $token]));
        $this->assertSame(200, $okForm->status());

        // Valid header token
        $okHeader = $app->handle(new Request('POST', '/ping', server: ['HTTP_X_CSRF_TOKEN' => $token]));
        $this->assertSame(200, $okHeader->status());
    }

    public function testRateLimitMiddlewareReturns429WithRetryAfter(): void
    {
        $session = Session::inMemory();
        $app = crm_bootstrap($this->installedRoot(), null, $session);
        $limiter = new \App\Core\RateLimiter($this->createTempDir('rlmw_'));
        $mw = new \App\Middleware\RateLimitMiddleware($limiter, 'test', 2, 60);
        $app->router()->get('/limited', static fn() => Response::apiSuccess(['ok' => true]), [$mw]);

        $this->assertSame(200, $app->handle(new Request('GET', '/limited', server: ['REMOTE_ADDR' => '10.0.0.1']))->status());
        $this->assertSame(200, $app->handle(new Request('GET', '/limited', server: ['REMOTE_ADDR' => '10.0.0.1']))->status());
        $blocked = $app->handle(new Request('GET', '/limited', server: ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(429, $blocked->status());
        $this->assertNotNull($blocked->header('Retry-After'));
    }

    public function testUploadRejectsPhpFakePngDoubleExtensionAndOversize(): void
    {
        $tmpDir = $this->createTempDir('up_tmp_');
        $destDir = $this->createTempDir('up_dst_');
        $upload = new Upload(static fn(string $p): bool => is_file($p));
        $allowed = ['png' => ['image/png'], 'jpg' => ['image/jpeg']];

        // 1. Disallowed extension (.php)
        $phpFile = $tmpDir . '/shell.php';
        file_put_contents($phpFile, '<?php echo "pwn";');
        $this->assertThrows(ValidationException::class, static function () use ($upload, $phpFile, $destDir, $allowed): void {
            $upload->store(['name' => 'shell.php', 'tmp_name' => $phpFile, 'size' => filesize($phpFile), 'error' => UPLOAD_ERR_OK], $destDir, $allowed, 1024 * 1024);
        });

        // 2. PHP disguised as .png (MIME mismatch)
        $this->assertThrows(ValidationException::class, static function () use ($upload, $phpFile, $destDir, $allowed): void {
            $upload->store(['name' => 'logo.png', 'tmp_name' => $phpFile, 'size' => filesize($phpFile), 'error' => UPLOAD_ERR_OK], $destDir, $allowed, 1024 * 1024);
        });

        // 3. Valid 1x1 PNG with double extension shell.php.png -> rejected
        $pngFile = $tmpDir . '/valid.png';
        $img = imagecreatetruecolor(1, 1);
        imagepng($img, $pngFile);
        imagedestroy($img);

        $this->assertThrows(ValidationException::class, static function () use ($upload, $pngFile, $destDir, $allowed): void {
            $upload->store(['name' => 'shell.php.png', 'tmp_name' => $pngFile, 'size' => filesize($pngFile), 'error' => UPLOAD_ERR_OK], $destDir, $allowed, 1024 * 1024);
        });

        // 4. Oversized
        $this->assertThrows(ValidationException::class, static function () use ($upload, $pngFile, $destDir, $allowed): void {
            $upload->store(['name' => 'logo.png', 'tmp_name' => $pngFile, 'size' => filesize($pngFile), 'error' => UPLOAD_ERR_OK], $destDir, $allowed, 10);
        });

        // 5. Genuine PNG -> accepted with randomized hex filename
        $stored = $upload->store(['name' => 'brand-logo.png', 'tmp_name' => $pngFile, 'size' => filesize($pngFile), 'error' => UPLOAD_ERR_OK], $destDir, $allowed, 1024 * 1024);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $stored);
        $this->assertTrue(is_file($destDir . '/' . $stored));
    }
}
