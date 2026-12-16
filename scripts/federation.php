<?php

declare(strict_types=1);

use RedeLivre\Core\Autoloader;
use RedeLivre\Database\Connection;
use RedeLivre\Federation\Publisher;
use RedeLivre\Federation\HttpsDelivery;

if (PHP_SAPI !== 'cli') exit(1);
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';
Autoloader::register();

$domain = strtolower($argv[1] ?? '');
$mode = $argv[2] ?? '';
if (!HttpsDelivery::validDomain($domain) || !in_array($mode, ['--from-now', '--include-existing', '--run'], true)) {
    fwrite(STDERR, "Usage: php scripts/federation.php peer.example.org --from-now|--include-existing|--run\n");
    exit(1);
}
try {
    $settings = require BASE_PATH . '/config/app.php';
    $local = strtolower((string)parse_url($settings['federation']['public_url'], PHP_URL_HOST));
    if (!HttpsDelivery::validDomain($local) || $local !== $settings['federation']['node_id']) {
        throw new RuntimeException('Use your public DNS hostname as federation.node_id.');
    }
    if (!extension_loaded('curl')) throw new RuntimeException('Enable PHP cURL for the delivery job.');
    $publisher = new Publisher(Connection::make($settings['database']), $local,
        $settings['federation']['signature_algorithm'] ?? 'sha3-512');
    $count = $publisher->publish($domain, $mode, new HttpsDelivery());
    echo $mode === '--run' ? "Acknowledged $count events.\n" : "Delivery initialised. Schedule --run to start.\n";
} catch (Throwable $e) {
    $reason = get_class($e) === RuntimeException::class ? $e->getMessage() : 'Check configuration and database availability.';
    fwrite(STDERR, "Federation job stopped. $reason\n");
    exit(1);
}
