<?php
// Example configuration — the installer (wizard) writes config/config.php from this template.
// You can also skip the wizard entirely by creating config/config.php manually.
return [
    'app' => [
        'env'    => 'production',   // production | development | test
        'debug'  => false,
        'secret' => 'CHANGE_ME_RANDOM_64_CHARS',
        'name'   => 'CRM گز',
    ],
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'crm_gaz',
        'user'    => 'crm_user',
        'pass'    => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],
];
