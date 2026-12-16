<?php

declare(strict_types=1);

header_remove('X-Powered-By');
define('BASE_PATH', dirname(__DIR__));

/** @var \RedeLivre\Core\Application $app */
$app = require BASE_PATH . '/src/Bootstrap.php';

$router = $app->router();

// Route API requests to API routes, otherwise load web routes
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
// Extract path only (remove query string and sanitize)
$path = strtok($requestUri, '?');
$path = parse_url($path, PHP_URL_PATH) ?: '/';

// Check if path starts with /api/v1 (not just contains it)
if (str_starts_with($path, '/api/v1')) {
    require BASE_PATH . '/routes/api.php';
} else {
    require BASE_PATH . '/routes/web.php';
}

$app->run();
