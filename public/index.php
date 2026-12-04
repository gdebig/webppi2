<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$bootstrap = require dirname(__DIR__) . '/src/bootstrap.php';
$app = $bootstrap(dirname(__DIR__));
$app->run();
