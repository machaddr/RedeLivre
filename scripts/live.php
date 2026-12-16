<?php

declare(strict_types=1);

use RedeLivre\Core\Autoloader;
use RedeLivre\Live\UpdateHub;
use Workerman\Worker;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';
Autoloader::register();
$config = require (getenv('REDE_LIVRE_PREVIEW') === '1'
    ? __DIR__ . '/preview/config.php'
    : BASE_PATH . '/config/app.php');
$settings = $config['live'] ?? [];
if (empty($settings['enabled']) || strlen($settings['secret'] ?? '') < 32) {
    throw new RuntimeException('Enable live updates and configure a private secret first.');
}
Worker::$logFile = dirname($settings['marker']) . '/live.log';
Worker::$pidFile = dirname($settings['marker']) . '/live.pid';
$worker = new Worker('websocket://127.0.0.1:' . (int)$settings['port']);
$worker->name = 'RedeLivre';
(new UpdateHub($settings, $config['database']))->attach($worker);
Worker::runAll();
