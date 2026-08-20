<?php

declare(strict_types=1);

return [
    'db' => [
        'driver'   => 'Pdo_Mysql',
        'hostname' => getenv('DB_HOST') ?: 'db',
        'database' => getenv('DB_NAME') ?: 'bench',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') ?: 'bench',
        'charset'  => 'utf8mb4',
        // php-fpm would otherwise open a new MySQL connection per request; see
        // the note in apps/slim/public/index.php.
        'driver_options' => [PDO::ATTR_PERSISTENT => true],
    ],
];
