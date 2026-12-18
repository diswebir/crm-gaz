<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Crypto;
use RuntimeException;
use Tests\TestCase;

final class CryptoTest extends TestCase
{
    public function testEncryptDecryptRoundTripAndUniqueIv(): void
    {
        $key = Crypto::generateKey();
        $this->assertSame(64, strlen($key));

        $crypto = new Crypto($key);
        $plain = '123456:ABC-DEF-توکن-محرمانه';
        $c1 = $crypto->encrypt($plain);
        $c2 = $crypto->encrypt($plain);

        $this->assertNotSame($c1, $c2);
        $this->assertNotSame($plain, $c1);
        $this->assertSame($plain, $crypto->decrypt($c1));
        $this->assertSame($plain, $crypto->decrypt($c2));
    }

    public function testTamperedPayloadOrWrongKeyFails(): void
    {
        $k1 = new Crypto(Crypto::generateKey());
        $k2 = new Crypto(Crypto::generateKey());

        $cipher = $k1->encrypt('top-secret');
        $this->assertThrows(RuntimeException::class, static fn() => $k2->decrypt($cipher));

        $raw = base64_decode(substr($cipher, 3), true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 0xFF);
        $tampered = 'v1:' . base64_encode($raw);
        $this->assertThrows(RuntimeException::class, static fn() => $k1->decrypt($tampered));

        $this->assertThrows(RuntimeException::class, static fn() => $k1->decrypt('plain-text'));
        $this->assertThrows(RuntimeException::class, static fn() => new Crypto('too-short'));
    }
}
