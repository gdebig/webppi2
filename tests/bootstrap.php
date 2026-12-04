<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Core\Database\Connection;
use Core\Database\Migrator;
use Database\Seeders\DatabaseSeeder;

$_ENV['APP_ENV'] = 'testing';
$_ENV['APP_DEBUG'] = 'false';
$_ENV['MAIL_DRIVER'] = 'fake';
$_ENV['HIBP_CHECK_ENABLED'] = 'false';

$root = dirname(__DIR__);
$dbCfg = require $root . '/config/database.php';

$conn = Connection::fromConfig($dbCfg['default']);
(new Migrator($conn, $root . '/database/migrations'))->migrate();
(new DatabaseSeeder())->run($conn);
