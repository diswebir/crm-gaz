<?php

declare(strict_types=1);

/**
 * Shared-cPanel Cron Job worker (no SSH required, ADR-004).
 * Example: *\/5 * * * * /usr/local/bin/php /home/USER/public_html/cron/worker.php >/dev/null 2>&1
 */

if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cgi-fcgi' && PHP_SAPI !== 'wasm') {
    http_response_code(403);
    exit('Forbidden');
}

$root = dirname(__DIR__);
if (!is_file($root . '/storage/config/installed.lock') || !is_file($root . '/storage/config/app.php')) {
    exit(0);
}

$lockDir = $root . '/storage/cache';
if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0755, true);
}
$lockFp = fopen($lockDir . '/worker.lock', 'c+b');
if ($lockFp === false || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    exit(0);
}

try {
    require_once $root . '/app/bootstrap.php';
    $app = crm_bootstrap($root);
    /** @var \App\Services\QueueWorkerService $worker */
    $worker = $app->make(\App\Services\QueueWorkerService::class);
    $stats = $worker->processBatch(50);
    echo sprintf(
        "[%s] processed=%d succeeded=%d failed=%d\n",
        gmdate('Y-m-d H:i:s'),
        $stats['processed'],
        $stats['succeeded'],
        $stats['failed']
    );
} finally {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}
