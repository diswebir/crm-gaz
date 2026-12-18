<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight PSR-4 autoloader so the application runs on cPanel without Composer.
 */
final class Autoloader
{
    /** @var array<string, string> */
    private static array $prefixes = [];

    private static bool $registered = false;

    public static function addNamespace(string $prefix, string $baseDir): void
    {
        $prefix = trim($prefix, '\\') . '\\';
        $baseDir = rtrim($baseDir, DIRECTORY_SEPARATOR . '/') . DIRECTORY_SEPARATOR;
        self::$prefixes[$prefix] = $baseDir;
    }

    public static function register(string $appDir): void
    {
        self::addNamespace('App', $appDir);

        if (!self::$registered) {
            spl_autoload_register([self::class, 'loadClass']);
            self::$registered = true;
        }
    }

    public static function loadClass(string $class): bool
    {
        $class = ltrim($class, '\\');

        foreach (self::$prefixes as $prefix => $baseDir) {
            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) {
                continue;
            }

            $relative = substr($class, $len);
            $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

            if (is_file($file)) {
                require_once $file;
                return true;
            }
        }

        return false;
    }
}
