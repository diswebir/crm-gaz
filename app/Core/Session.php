<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Secure session wrapper supporting native PHP sessions and in-memory testing.
 */
final class Session
{
    private const FLASH_KEY = '_crm_flash';
    private const FLASH_NEXT_KEY = '_crm_flash_next';
    private const OLD_KEY = '_crm_old';
    private const ERRORS_KEY = '_crm_errors';

    private bool $started = false;
    private bool $released = false;

    /** @var array<string, mixed> */
    private array $memory = [];

    private function __construct(private readonly bool $useMemory)
    {
    }

    public static function native(): self
    {
        return new self(false);
    }

    /** @param array<string, mixed> $initial */
    public static function inMemory(array $initial = []): self
    {
        $session = new self(true);
        $session->memory = $initial;
        $session->started = true;
        return $session;
    }

    public function start(bool $isHttps = false, string $cookiePath = '/'): void
    {
        if ($this->started && !$this->released) {
            return;
        }

        if ($this->useMemory) {
            $this->started = true;
            $this->released = false;
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                ini_set('session.use_strict_mode', '1');
                ini_set('session.use_only_cookies', '1');
                ini_set('session.cookie_httponly', '1');
                session_name('CRMGAZ_SESS');
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path' => $cookiePath === '' ? '/' : $cookiePath,
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            @session_start();
        }

        $this->started = true;
        $this->released = false;
        $this->ageFlash();
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function isReleased(): bool
    {
        return $this->released;
    }

    /**
     * Release the PHP session file lock before heavy/read-only endpoints (PDF, exports, search)
     * so concurrent requests from the same user or up to 100 cPanel users do not stall.
     */
    public function release(): void
    {
        if ($this->useMemory) {
            $this->released = true;
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
            $this->released = true;
        }
    }

    public function regenerate(): void
    {
        $this->ensureWritable();
        if (!$this->useMemory && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public function destroy(): void
    {
        if ($this->useMemory) {
            $this->memory = [];
            $this->started = false;
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (!headers_sent()) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    [
                        'expires' => time() - 42000,
                        'path' => $params['path'] ?: '/',
                        'secure' => (bool) $params['secure'],
                        'httponly' => (bool) $params['httponly'],
                        'samesite' => $params['samesite'] ?: 'Lax',
                    ]
                );
            }
            session_destroy();
        }
        $this->started = false;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $store = $this->readStore();
        return array_key_exists($key, $store) ? $store[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->readStore());
    }

    public function set(string $key, mixed $value): void
    {
        $this->ensureWritable();
        $store = &$this->writeStore();
        $store[$key] = $value;
    }

    public function forget(string $key): void
    {
        $this->ensureWritable();
        $store = &$this->writeStore();
        unset($store[$key]);
    }

    public function flash(string $key, mixed $value): void
    {
        $this->ensureWritable();
        $store = &$this->writeStore();
        if (!isset($store[self::FLASH_NEXT_KEY]) || !is_array($store[self::FLASH_NEXT_KEY])) {
            $store[self::FLASH_NEXT_KEY] = [];
        }
        $store[self::FLASH_NEXT_KEY][$key] = $value;
    }

    public function getFlash(string $key, mixed $default = null): mixed
    {
        $store = $this->readStore();
        if (isset($store[self::FLASH_KEY][$key])) {
            return $store[self::FLASH_KEY][$key];
        }
        if (isset($store[self::FLASH_NEXT_KEY][$key])) {
            return $store[self::FLASH_NEXT_KEY][$key];
        }
        return $default;
    }

    /** @return array<string, mixed> */
    public function allFlash(): array
    {
        $store = $this->readStore();
        $current = is_array($store[self::FLASH_KEY] ?? null) ? $store[self::FLASH_KEY] : [];
        $next = is_array($store[self::FLASH_NEXT_KEY] ?? null) ? $store[self::FLASH_NEXT_KEY] : [];
        return array_merge($current, $next);
    }

    /** @param array<string, mixed> $input */
    public function flashInput(array $input): void
    {
        $filtered = $input;
        foreach (['password', 'password_confirmation', 'current_password', 'new_password', '_token'] as $secret) {
            unset($filtered[$secret]);
        }
        $this->flash(self::OLD_KEY, $filtered);
    }

    public function old(string $key, mixed $default = ''): mixed
    {
        $old = $this->getFlash(self::OLD_KEY, []);
        return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
    }

    /** @param array<string, string[]> $errors */
    public function flashErrors(array $errors): void
    {
        $this->flash(self::ERRORS_KEY, $errors);
    }

    /** @return array<string, string[]> */
    public function errors(): array
    {
        $errors = $this->getFlash(self::ERRORS_KEY, []);
        return is_array($errors) ? $errors : [];
    }

    public function ageFlash(): void
    {
        $store = &$this->writeStore();
        $store[self::FLASH_KEY] = is_array($store[self::FLASH_NEXT_KEY] ?? null)
            ? $store[self::FLASH_NEXT_KEY]
            : [];
        $store[self::FLASH_NEXT_KEY] = [];
    }

    private function ensureWritable(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }

    /** @return array<string, mixed> */
    private function readStore(): array
    {
        if ($this->useMemory) {
            return $this->memory;
        }
        return isset($_SESSION) && is_array($_SESSION) ? $_SESSION : [];
    }

    /** @return array<string, mixed> */
    private function &writeStore(): array
    {
        if ($this->useMemory) {
            return $this->memory;
        }
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        return $_SESSION;
    }
}
