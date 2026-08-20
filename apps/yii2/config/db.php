<?php

return [
    'class' => \yii\db\Connection::class,
    'dsn' => 'mysql:host=' . (getenv('DB_HOST') ?: 'db') . ';dbname=' . (getenv('DB_NAME') ?: 'bench'),
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') ?: 'bench',
    'charset' => 'utf8mb4',
    // php-fpm would otherwise open a new MySQL connection per request; see
    // the note in apps/slim/public/index.php.
    'attributes' => [PDO::ATTR_PERSISTENT => true],
    // Yii2's documented production setting: keep the table schema in the cache
    // instead of asking MySQL for it on every request.
    'enableSchemaCache' => true,
    'schemaCacheDuration' => 86400,
    'schemaCache' => 'cache',
];
