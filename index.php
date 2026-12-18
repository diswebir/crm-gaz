<?php

declare(strict_types=1);

/**
 * Front controller for cPanel-compatible root & subfolder deployments.
 */

define('CRM_START_TIME', microtime(true));
define('CRM_ROOT', __DIR__);

require CRM_ROOT . '/app/bootstrap.php';

$app = crm_bootstrap();
$app->run();
