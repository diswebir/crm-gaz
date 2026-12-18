<?php
// CI-only configuration template — copied to config/config.php by the CI job.
// Values match the throwaway MySQL service in .github/workflows/ci.yml (not production secrets).
return [
    'app' => [
        'env'    => 'test',
        'debug'  => false,
        'secret' => 'ci_test_secret_ci_test_secret_ci_test_secret',
        'name'   => 'CRM گز',
    ],
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'crmgaz_test',
        'user'    => 'root',
        'pass'    => 'ci_secret',
        'charset' => 'utf8mb4',
    ],
];
