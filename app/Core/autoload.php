<?php
// PSR-4 style autoloader for the App\ namespace (zero Composer).
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    $root = dirname(__DIR__, 2) . '/';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $relative = substr($class, strlen($prefix));
        $file = $root . 'app/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require dirname(__DIR__, 2) . '/app/Support/helpers.php';
