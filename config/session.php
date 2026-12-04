<?php

declare(strict_types=1);

return [
    'cookie_name' => $_ENV['SESSION_COOKIE_NAME'] ?? '__Host-webppi',
    'secure' => filter_var($_ENV['SESSION_SECURE'] ?? true, FILTER_VALIDATE_BOOLEAN),
    'idle_seconds' => ((int) ($_ENV['SESSION_IDLE_MINUTES'] ?? 30)) * 60,
];
