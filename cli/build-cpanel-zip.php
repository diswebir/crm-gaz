<?php

declare(strict_types=1);

/**
 * Build a clean, zero-SSH cPanel deployment ZIP (excluding dev/test/secrets/runtime data).
 * Usage: php cli/build-cpanel-zip.php [output_path]
 */

if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'wasm') {
    http_response_code(403);
    exit('Forbidden');
}

if (!class_exists('ZipArchive')) {
    echo "ERROR: PHP ZipArchive extension is required.\n";
    exit(1);
}

$root = dirname(__DIR__);
$outPath = $argv[1] ?? ($root . '/dist/crm-gaz-cpanel.zip');
$outDir = dirname($outPath);
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

$excludedTop = [
    '.git',
    '.github',
    '.arena',
    '.cache',
    'node_modules',
    'tests',
    'docs',
    'resources',
    'dist',
    'build',
    'coverage',
];
$excludedFiles = [
    'crm.md',
    'package.json',
    'package-lock.json',
    'tailwind.config.js',
    '.gitignore',
    'storage/config/app.php',
    'storage/config/installed.lock',
];

$zip = new ZipArchive();
if ($zip->open($outPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    echo "ERROR: Cannot open {$outPath}\n";
    exit(1);
}

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

$count = 0;
foreach ($it as $item) {
    $full = $item->getPathname();
    $rel = ltrim(str_replace('\\', '/', substr($full, strlen($root))), '/');
    $top = explode('/', $rel)[0];
    if (in_array($top, $excludedTop, true)) {
        continue;
    }
    if (in_array($rel, $excludedFiles, true)) {
        continue;
    }
    if (str_starts_with($rel, 'storage/') && $item->isFile()) {
        $base = basename($rel);
        if (!in_array($base, ['.gitkeep', '.htaccess', 'index.php'], true)) {
            continue;
        }
    }
    if ($item->isDir()) {
        $zip->addEmptyDir($rel);
    } else {
        $zip->addFile($full, $rel);
        $count++;
    }
}

$zip->close();
echo sprintf("BUILT %s (%d files, %d bytes)\n", $outPath, $count, filesize($outPath));
