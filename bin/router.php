<?php

declare(strict_types=1);

/**
 * Router khusus untuk PHP built-in development server (`php -S localhost:8000 -t public bin/router.php`).
 * Diperlukan agar route bertitik seperti /mahasiswa/fair/1.1 dan /mahasiswa/fair/1.2 tetap diteruskan ke public/index.php.
 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit('Hanya untuk PHP built-in development server.');
}

$publicDir = realpath(__DIR__ . '/../public');
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = is_string($uriPath) ? $uriPath : '/';

if ($publicDir !== false && $uriPath !== '/') {
    $candidate = realpath($publicDir . str_replace('/', DIRECTORY_SEPARATOR, $uriPath));
    if (
        $candidate !== false
        && is_file($candidate)
        && str_starts_with($candidate, rtrim($publicDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
    ) {
        return false; // Layani file statis di public/ (mis. /assets/css/fair2.css)
    }
}

require __DIR__ . '/../public/index.php';
