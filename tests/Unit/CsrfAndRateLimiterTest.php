<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Csrf;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Session;
use Tests\TestCase;

final class CsrfAndRateLimiterTest extends TestCase
{
    public function testCsrfTokenGenerationValidationAndRotation(): void
    {
        $session = Session::inMemory();
        $csrf = new Csrf($session);

        $token = $csrf->token();
        $this->assertSame(64, strlen($token));
        $this->assertSame($token, $csrf->token());
        $this->assertTrue($csrf->validate($token));
        $this->assertFalse($csrf->validate('wrong'));
        $this->assertFalse($csrf->validate(null));
        $this->assertStringContains($token, $csrf->field());

        $rotated = $csrf->rotate();
        $this->assertNotSame($token, $rotated);
        $this->assertFalse($csrf->validate($token));
        $this->assertTrue($csrf->validate($rotated));
    }

    public function testRateLimiterHitBlockAndClear(): void
    {
        $dir = $this->createTempDir('rl_');
        $limiter = new RateLimiter($dir);

        $this->assertFalse($limiter->tooManyAttempts('login:1.2.3.4', 3));
        $this->assertSame(1, $limiter->hit('login:1.2.3.4', 60));
        $this->assertSame(2, $limiter->hit('login:1.2.3.4', 60));
        $this->assertFalse($limiter->tooManyAttempts('login:1.2.3.4', 3));
        $this->assertSame(3, $limiter->hit('login:1.2.3.4', 60));
        $this->assertTrue($limiter->tooManyAttempts('login:1.2.3.4', 3));
        $this->assertGreaterThan(0, $limiter->availableIn('login:1.2.3.4'));

        $limiter->clear('login:1.2.3.4');
        $this->assertFalse($limiter->tooManyAttempts('login:1.2.3.4', 3));
    }

    public function testLoggerRedactsSecrets(): void
    {
        $redacted = Logger::redact([
            'username' => 'admin',
            'password' => 'secret',
            'nested' => ['bot_token' => 'abc', 'api_key' => 'xyz', 'safe' => 123],
        ]);

        $this->assertSame('admin', $redacted['username']);
        $this->assertSame('[REDACTED]', $redacted['password']);
        $this->assertSame('[REDACTED]', $redacted['nested']['bot_token']);
        $this->assertSame('[REDACTED]', $redacted['nested']['api_key']);
        $this->assertSame(123, $redacted['nested']['safe']);
    }
}
