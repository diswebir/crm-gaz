<?php

declare(strict_types=1);

/**
 * CLI-only helper to unlock the Installation Wizard.
 * Requires ALLOW_INSTALL_RESET=true in the environment.
 */

$isCli = in_array(PHP_SAPI, ['cli', 'phpdbg'], true)
    || (PHP_SAPI === 'wasm' && empty($_SERVER['REQUEST_METHOD']) && empty($_SERVER['HTTP_HOST']));

if (!$isCli) {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

$root = dirname(__DIR__);
require_once $root . '/app/Core/Autoloader.php';
App\Core\Autoloader::register($root . '/app');

$config = new App\Core\Config($root);
if (!$config->envBool('ALLOW_INSTALL_RESET', false)) {
    $msg = "Refused: set ALLOW_INSTALL_RESET=true to unlock the installation wizard.\n";
    if (defined('STDERR')) {
        fwrite(STDERR, $msg);
    } else {
        echo $msg;
    }
    exit(1);
}

$lockFile = $config->lockFilePath();
$configFile = $config->configFilePath();

if (is_file($lockFile)) {
    unlink($lockFile);
    echo "Removed lock file: {$lockFile}\n";
} else {
    echo "Lock file was already absent.\n";
}

if (in_array('--remove-config', $argv ?? [], true) && is_file($configFile)) {
    unlink($configFile);
    echo "Removed config file: {$configFile}\n";
} else {
    echo "Note: storage/config/app.php was preserved. Pass --remove-config to delete it too.\n";
}

echo "Important: also remove or empty the database (or delete setting_key='app_installed') before re-running /install.\n";
exit(0);
