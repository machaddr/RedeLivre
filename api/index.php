<?php

declare(strict_types=1);

header_remove('X-Powered-By');
define('BASE_PATH', dirname(__DIR__));

/** @var \RedeLivre\Core\Application $app */
$app = require BASE_PATH . '/src/Bootstrap.php';

$router = $app->router();
require BASE_PATH . '/routes/api.php';

$app->run();
