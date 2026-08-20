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
    ],
];
