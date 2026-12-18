<?php

declare(strict_types=1);

define('CRM_ROOT', dirname(__DIR__));
define('CRM_TESTING', true);

require_once CRM_ROOT . '/app/bootstrap.php';
App\Core\Autoloader::addNamespace('Tests', __DIR__);
