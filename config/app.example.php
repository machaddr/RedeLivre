<?php
return [
    // Enable after configuring the WebSocket reverse proxy and scripts/live.php.
    'live' => [
        'enabled' => false,
        'secret' => '',
        'marker' => base_path('storage/cache/live.version'),
        'port' => 8001,
        'url' => '/ws',
    ],
    'app' => [
        'name' => 'Rede Livre',
        'base_url' => 'https://rede.exemplo',
        'environment' => 'production',
        'debug' => false,
        'default_timezone' => 'UTC',
        'default_locale' => 'en',
        'supported_locales' => require __DIR__ . '/languages.php',
    ],
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'redelivre',
        'user' => 'redelivre_user',
        'password' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],
    'security' => [
        'session_name' => 'rede_session',
        'session_path' => base_path('storage/sessions'),
        'csrf_token_name' => '_rede_csrf',
        'password_algo' => PASSWORD_DEFAULT,
        'password_cost' => 12,
        'max_login_attempts' => 5,
        'login_attempt_window_seconds' => 900,
    ],
    'federation' => [
        'node_id' => 'rede-node-1',
        'public_url' => 'https://rede.exemplo',
        'shared_secret' => 'CHANGE_ME_TO_A_LONG_RANDOM_VALUE',
        'allowed_origins' => [
            'rede.partner',
        ],
        'signature_algorithm' => 'sha3-512',
    ],
    'mail' => [
        'sender' => 'rede@exemplo',
        'smtp_host' => null,
        'smtp_port' => null,
        'smtp_username' => null,
        'smtp_password' => null,
    ],
    'spaces' => [
        'default_administrators' => [
            // 'founder_username',
        ],
        'allow_custom_administrators' => true,
    ],
    'api' => [
        'token_secret' => 'CHANGE_ME_TO_A_LONG_RANDOM_TOKEN_SECRET_VALUE',
        'token_ttl_hours' => 720,
        'max_tokens_per_user' => 5,
        'requests_per_minute' => 120,
        'rate_limit_storage' => base_path('storage/cache/api_rate'),
        'allowed_origins' => ['*'],
        'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Client-Version', 'X-Admin-Session'],
        'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    ],
];
