<?php

declare(strict_types=1);

use RedeLivre\Core\Application;
use RedeLivre\Core\Autoloader;
require_once __DIR__ . '/Support/helpers.php';
require_once __DIR__ . '/Core/Autoloader.php';

$composerAutoload = base_path('vendor/autoload.php');
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

Autoloader::register();

$configFile = base_path('config/app.php');
if (PHP_SAPI === 'cli-server' && getenv('REDE_LIVRE_PREVIEW') === '1') {
    $configFile = base_path('scripts/preview/config.php');
}
if (!is_file($configFile)) {
    if (PHP_SAPI === 'cli') {
        throw new RuntimeException('Missing config/app.php. See doc/setup.md.');
    }
    http_response_code(503);
    exit('Instance setup incomplete.');
}

$config = require $configFile;
if (!is_array($config)) {
    throw new RuntimeException('Configuration must return an array.');
}

if (defined('REDE_PUBLIC_ROOT')) {
    // Keep the installed configuration byte-for-byte, including custom labels.
    $config['app']['supported_locales'] = ($config['app']['supported_locales'] ?? [])
        + require BASE_PATH . '/config/languages.php';
    $headers = $config['api']['allowed_headers'] ?? ['Authorization', 'Content-Type', 'Accept'];
    $config['api']['allowed_headers'] = array_values(array_unique([...$headers, 'X-Client-Version', 'X-Admin-Session']));
}

return new Application($config);
