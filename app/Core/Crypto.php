<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Authenticated symmetric encryption (AES-256-GCM) for secrets stored at rest.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;

    private readonly string $binaryKey;

    public function __construct(string $appKey)
    {
        $appKey = trim($appKey);
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY is required for encryption.');
        }

        if (preg_match('/^[a-f0-9]{64}$/i', $appKey) === 1) {
            $decoded = hex2bin($appKey);
            if ($decoded === false) {
                throw new RuntimeException('Invalid hex APP_KEY.');
            }
            $this->binaryKey = $decoded;
        } elseif (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded === false || strlen($decoded) < 32) {
                throw new RuntimeException('Invalid base64 APP_KEY.');
            }
            $this->binaryKey = substr($decoded, 0, 32);
        } elseif (strlen($appKey) >= 32) {
            $this->binaryKey = hash('sha256', $appKey, true);
        } else {
            throw new RuntimeException('APP_KEY must be at least 32 characters or 64 hex chars.');
        }
    }

    public static function generateKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function encrypt(string $plaintext): string
    {
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->binaryKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new RuntimeException('Encryption failed.');
        }

        return 'v1:' . base64_encode($iv . $tag . $ciphertext);
    }

    public function decrypt(string $payload): string
    {
        if (!str_starts_with($payload, 'v1:')) {
            throw new RuntimeException('Unsupported encrypted payload format.');
        }

        $raw = base64_decode(substr($payload, 3), true);
        if ($raw === false || strlen($raw) < self::IV_LENGTH + self::TAG_LENGTH) {
            throw new RuntimeException('Corrupted encrypted payload.');
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $tag = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->binaryKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed: invalid key or tampered payload.');
        }

        return $plaintext;
    }
}
