<?php

declare(strict_types=1);

$isTest = ($_ENV['APP_ENV'] ?? '') === 'testing';

return [
    'default' => [
        'host' => $isTest ? ($_ENV['TEST_DB_HOST'] ?? $_ENV['DB_HOST'] ?? '127.0.0.1') : ($_ENV['DB_HOST'] ?? '127.0.0.1'),
        'port' => $isTest ? ($_ENV['TEST_DB_PORT'] ?? $_ENV['DB_PORT'] ?? '3306') : ($_ENV['DB_PORT'] ?? '3306'),
        'database' => $isTest ? ($_ENV['TEST_DB_DATABASE'] ?? 'fair2_test') : ($_ENV['DB_DATABASE'] ?? 'fair2'),
        'username' => $isTest ? ($_ENV['TEST_DB_USERNAME'] ?? $_ENV['DB_USERNAME'] ?? 'root') : ($_ENV['DB_USERNAME'] ?? 'root'),
        'password' => $isTest ? ($_ENV['TEST_DB_PASSWORD'] ?? $_ENV['DB_PASSWORD'] ?? '') : ($_ENV['DB_PASSWORD'] ?? ''),
    ],
    'legacy' => [
        'host' => $_ENV['LEGACY_DB_HOST'] ?? '127.0.0.1',
        'port' => $_ENV['LEGACY_DB_PORT'] ?? '3306',
        'database' => $_ENV['LEGACY_DB_DATABASE'] ?? '2022ppirpl',
        'username' => $_ENV['LEGACY_DB_USERNAME'] ?? 'root',
        'password' => $_ENV['LEGACY_DB_PASSWORD'] ?? '',
        'uploads_path' => $_ENV['LEGACY_UPLOADS_PATH'] ?? '',
    ],
];
