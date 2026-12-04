<?php

declare(strict_types=1);

return [
    'hibp_check_enabled' => filter_var($_ENV['HIBP_CHECK_ENABLED'] ?? true, FILTER_VALIDATE_BOOLEAN),
    'captcha' => [
        'provider' => 'local',
    ],
    'sso' => [
        'enabled' => filter_var($_ENV['SSO_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'base_url' => $_ENV['SSO_BASE_URL'] ?? 'https://sso.ui.ac.id/cas2',
        'service_url' => $_ENV['SSO_SERVICE_URL'] ?? 'http://webppi.test/sso/callback',
    ],
    'faip' => [
        'api_url' => $_ENV['FAIP_API_URL'] ?? 'https://updmember.pii.or.id/api',
        'api_key' => $_ENV['FAIP_API_KEY'] ?? '',
        'api_secret' => $_ENV['FAIP_API_SECRET'] ?? '',
    ],
];
