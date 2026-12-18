<?php

declare(strict_types=1);

/**
 * Lightweight bundled PSR-4 autoloader for zero-SSH cPanel deployments.
 * Generated for the exact vendored pure-PHP libraries (no Composer required on host).
 */

$vendorDir = __DIR__;

$psr4Map = [
    'Mpdf\\PsrHttpMessageShim\\' => $vendorDir . '/mpdf/psr-http-message-shim/src/',
    'Mpdf\\PsrLogAwareTrait\\' => $vendorDir . '/mpdf/psr-log-aware-trait/src/',
    'Mpdf\\' => $vendorDir . '/mpdf/mpdf/src/',
    'DeepCopy\\' => $vendorDir . '/myclabs/deep-copy/src/DeepCopy/',
    'Psr\\Http\\Message\\' => $vendorDir . '/psr/http-message/src/',
    'Psr\\Log\\' => $vendorDir . '/psr/log/src/',
    'setasign\\Fpdi\\' => $vendorDir . '/setasign/fpdi/src/',
];

$classMap = [
    'Shuchkin\\SimpleXLSX' => $vendorDir . '/shuchkin/simplexlsx/SimpleXLSX.php',
    'Shuchkin\\SimpleXLSXGen' => $vendorDir . '/shuchkin/simplexlsxgen/SimpleXLSXGen.php',
];

spl_autoload_register(static function (string $class) use ($psr4Map, $classMap): void {
    if (isset($classMap[$class]) && is_file($classMap[$class])) {
        require $classMap[$class];
        return;
    }
    foreach ($psr4Map as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($class, $len)) . '.php';
        $file = $baseDir . $relative;
        if (is_file($file)) {
            require $file;
        }
        return;
    }
});

$files = [
    $vendorDir . '/mpdf/mpdf/src/functions.php',
    $vendorDir . '/myclabs/deep-copy/src/DeepCopy/deep_copy.php',
];

foreach ($files as $file) {
    if (is_file($file)) {
        require_once $file;
    }
}
