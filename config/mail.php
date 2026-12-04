<?php

declare(strict_types=1);

return [
    'driver' => $_ENV['MAIL_DRIVER'] ?? 'log',
    'host' => $_ENV['MAIL_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['MAIL_PORT'] ?? 1025),
    'username' => $_ENV['MAIL_USERNAME'] ?? '',
    'password' => $_ENV['MAIL_PASSWORD'] ?? '',
    'encryption' => $_ENV['MAIL_ENCRYPTION'] ?? 'tls',
    'from_address' => $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@fair.eng.ui.ac.id',
    'from_name' => $_ENV['MAIL_FROM_NAME'] ?? 'FAIR2 PPI FT UI',
];
