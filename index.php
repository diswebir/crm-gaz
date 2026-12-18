<?php
// Front controller — CRM گز (cPanel/Apache friendly, no terminal required).
declare(strict_types=1);

require __DIR__ . '/app/Core/autoload.php';

use App\Core\App;

$app = new App(__DIR__);
$app->run();
