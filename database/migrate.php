#!/usr/bin/env php
<?php
// CLI migration runner for CI and development. cPanel hosts should use the web wizard instead.
declare(strict_types=1);

require dirname(__DIR__) . '/app/Core/autoload.php';

use App\Support\Migrator;

try {
    $done = Migrator::applyAll();
    echo $done === [] ? "Nothing to migrate (already up to date).\n" : ('Applied: ' . implode(', ', $done) . "\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
