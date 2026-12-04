<?php

declare(strict_types=1);

use Core\Application;
use Dotenv\Dotenv;

return static function (?string $basePath = null): Application {
    $root = $basePath ?? dirname(__DIR__);

    if (is_file($root . DIRECTORY_SEPARATOR . '.env')) {
        Dotenv::createImmutable($root)->safeLoad();
    }

    date_default_timezone_set('Asia/Jakarta');

    $debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if (!$debug) {
        ini_set('display_errors', '0');
    }

    $app = new Application($root, $debug);
    $registerServices = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'services.php';
    $registerServices($app);

    return $app;
};
