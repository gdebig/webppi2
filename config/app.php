<?php

declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'FAIR2 — Web PPI FT UI',
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'url' => $_ENV['APP_URL'] ?? 'http://webppi.test',
    'key' => $_ENV['APP_KEY'] ?? '',
    'version' => $_ENV['APP_VERSION'] ?? '2.0.0',
    'timezone' => 'Asia/Jakarta',
];
