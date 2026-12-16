<?php
// This preview only runs on the loopback interface with its own data and secrets.
$dir = getenv('LOCALAPPDATA') . '/RedeLivrePreview';
$keys = json_decode(file_get_contents($dir . '/keys.json'), true, flags: JSON_THROW_ON_ERROR);
$config = require base_path('config/app.example.php');
$config['app']['environment'] = 'preview';
$config['app']['base_url'] = 'http://localhost:8000';
$config['database']['port'] = 3308;
$config['database']['name'] = 'redelivre_preview';
$config['database']['user'] = 'preview';
$config['database']['password'] = $keys['database'];
$config['security']['session_name'] = 'rede_preview';
$config['security']['session_path'] = $dir . '/sessions';
$config['api']['token_secret'] = $keys['api'];
$config['api']['rate_limit_storage'] = $dir . '/rate';
$config['live']['enabled'] = true;
$config['live']['secret'] = hash_hmac('sha256', 'preview-live', $keys['api']);
$config['live']['marker'] = $dir . '/live.version';
$config['live']['url'] = 'ws://localhost:8001/ws';
$config['federation']['node_id'] = 'localhost';
$config['federation']['public_url'] = $config['app']['base_url'];
$config['federation']['shared_secret'] = $keys['federation'];
$config['federation']['allowed_origins'] = [];
return $config;
