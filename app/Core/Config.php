<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Loads runtime configuration from storage/config/app.php and optional .env files.
 */
final class Config
{
    /** @var array<string, mixed> */
    private array $items = [];

    /** @var array<string, string> */
    private array $env = [];

    public function __construct(
        private readonly string $rootPath,
        ?array $overrideItems = null
    ) {
        $this->env = $this->loadEnvFile($rootPath . '/.env');

        $defaults = [
            'app' => [
                'debug' => $this->envBool('APP_DEBUG', false),
                'url' => (string) $this->env('APP_URL', ''),
                'base_path' => $this->normalizeBasePath((string) $this->env('APP_BASE_PATH', '')),
                'key' => (string) $this->env('APP_KEY', ''),
                'cron_token' => '',
                'timezone' => 'UTC',
                'display_timezone' => 'Asia/Tehran',
                'allow_iframe_preview' => $this->envBool('ALLOW_IFRAME_PREVIEW', false),
            ],
            'db' => [
                'driver' => (string) $this->env('DB_DRIVER', 'mysql'),
                'host' => (string) $this->env('DB_HOST', '127.0.0.1'),
                'port' => (int) $this->env('DB_PORT', '3306'),
                'database' => (string) $this->env('DB_DATABASE', ''),
                'username' => (string) $this->env('DB_USERNAME', ''),
                'password' => (string) $this->env('DB_PASSWORD', ''),
                'charset' => 'utf8mb4',
            ],
        ];

        $fileConfig = [];
        $configFile = $this->configFilePath();
        if (is_file($configFile)) {
            $loaded = require $configFile;
            if (is_array($loaded)) {
                $fileConfig = $loaded;
            }
        }

        $this->items = array_replace_recursive($defaults, $fileConfig);

        if ($overrideItems !== null) {
            $this->items = array_replace_recursive($this->items, $overrideItems);
        }

        if (isset($this->items['app']['base_path'])) {
            $this->items['app']['base_path'] = $this->normalizeBasePath((string) $this->items['app']['base_path']);
        }
    }

    public function rootPath(): string
    {
        return $this->rootPath;
    }

    public function storagePath(string $sub = ''): string
    {
        return $this->rootPath . '/storage' . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
    }

    public function configFilePath(): string
    {
        return $this->storagePath('config/app.php');
    }

    public function lockFilePath(): string
    {
        return $this->storagePath('config/installed.lock');
    }

    public function isInstalled(): bool
    {
        return is_file($this->lockFilePath()) && is_file($this->configFilePath());
    }

    public function hasEnvFile(): bool
    {
        return is_file($this->rootPath . '/.env');
    }

    public function env(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $this->env)) {
            return $this->env[$key];
        }
        $val = getenv($key);
        if ($val !== false) {
            return (string) $val;
        }
        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }
        return $default;
    }

    public function envBool(string $key, bool $default = false): bool
    {
        $val = $this->env($key);
        if ($val === null || $val === '') {
            return $default;
        }
        return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $current = $this->items;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    public function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $current = &$this->items;

        foreach ($segments as $segment) {
            if (!isset($current[$segment]) || !is_array($current[$segment])) {
                $current[$segment] = [];
            }
            $current = &$current[$segment];
        }

        $current = $value;
    }

    /**
     * Resolve effective BASE_PATH from configured value or SCRIPT_NAME (for subfolder installs).
     */
    public function basePath(?array $server = null): string
    {
        $configured = (string) $this->get('app.base_path', '');
        if ($configured !== '') {
            return $configured;
        }

        $server ??= $_SERVER;
        $scriptName = (string) ($server['SCRIPT_NAME'] ?? '');
        if ($scriptName === '') {
            return '';
        }

        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.' || $dir === '\\') {
            return '';
        }

        return '/' . trim($dir, '/');
    }

    private function normalizeBasePath(string $path): string
    {
        $trimmed = trim(str_replace('\\', '/', $path), " \t\n\r\0\x0B/");
        return $trimmed === '' ? '' : '/' . $trimmed;
    }

    /** @return array<string, string> */
    private function loadEnvFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }

        $vars = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            if (
                strlen($value) >= 2
                && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            if ($key !== '') {
                $vars[$key] = $value;
            }
        }

        return $vars;
    }
}
