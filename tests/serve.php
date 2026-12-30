<?php
// CLI router for the built-in web server — emulates .htaccess rules (no terminal needed in prod).
// Used only by the CI HTTP smoke test (never deployed; .htaccess blocks /tests on real hosts).
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Never serve sensitive areas
if (preg_match('#^/(app|config|storage|database|docs|tests|build|vendor|\.github|\.git|resources/views)(/|$)#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

$file = __DIR__ . '/..' . $path;
$real = realpath($file);
$root = realpath(__DIR__ . '/..');
if ($real !== false && str_starts_with($real, $root) && is_file($real)) {
    // Let the built-in server serve the static file itself.
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
return true;
