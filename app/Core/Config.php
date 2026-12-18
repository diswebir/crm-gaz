<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Configuration loader.
 * Priority: environment variables (SetEnv in .htaccess / real env) > config/config.php (written by the installer).
 */
final class Config
{
    private static ?array $config = null;

    public static function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function installed(): bool
    {
        return is_file(self::basePath() . '/config/config.php');
    }

    public static function all(): array
    {
        if (self::$config === null) {
            self::$config = self::load();
        }
        return self::$config;
    }

    public static function get(string $dotKey, mixed $default = null): mixed
    {
        $value = self::all();
        foreach (explode('.', $dotKey) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public static function isDev(): bool
    {
        $env = getenv('APP_ENV') ?: (self::get('app.env', 'production'));
        return $env === 'development' || $env === 'test';
    }

    public static function resetSetup(): bool
    {
        $v = getenv('CRM_SETUP_RESET');
        return $v !== false && $v !== '' && $v !== '0';
    }

    private static function envOr(string $envKey, mixed $fileValue): mixed
    {
        $v = getenv($envKey);
        return ($v === false || $v === '') ? $fileValue : $v;
    }

    private static function load(): array
    {
        $file = [];
        $path = self::basePath() . '/config/config.php';
        if (is_file($path)) {
            $file = (array)require $path;
        }
        $dbFile = (array)($file['db'] ?? []);
        $appFile = (array)($file['app'] ?? []);

        return [
            'app' => [
                'env'    => self::envOr('APP_ENV', $appFile['env'] ?? 'production'),
                'debug'  => filter_var(self::envOr('APP_DEBUG', $appFile['debug'] ?? false), FILTER_VALIDATE_BOOLEAN),
                'secret' => self::envOr('APP_SECRET', $appFile['secret'] ?? ''),
                'name'   => self::envOr('APP_NAME', $appFile['name'] ?? 'CRM گز'),
            ],
            'db' => [
                'host'    => self::envOr('DB_HOST', $dbFile['host'] ?? 'localhost'),
                'port'    => (int)self::envOr('DB_PORT', $dbFile['port'] ?? 3306),
                'name'    => self::envOr('DB_NAME', $dbFile['name'] ?? ''),
                'user'    => self::envOr('DB_USER', $dbFile['user'] ?? ''),
                'pass'    => self::envOr('DB_PASS', $dbFile['pass'] ?? ''),
                'charset' => 'utf8mb4',
            ],
        ];
    }
}
