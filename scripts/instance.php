<?php

declare(strict_types=1);

use RedeLivre\Core\Autoloader;
use RedeLivre\Database\Connection;
use RedeLivre\Documents\MediaTypes;
use RedeLivre\Documents\PostDocument;
use RedeLivre\Models\UserRepository;
use RedeLivre\Security\PasswordHasher;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';
Autoloader::register();

function failSetup(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function requiredSetting(string $key): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        failSetup("Set $key first. See doc/setup.md.");
    }
    return $value;
}

function installInstance(string $path): void
{
    if (file_exists($path) || is_link($path)) {
        failSetup('Existing configuration found. Use check for an upgrade.');
    }
    $url = rtrim(requiredSetting('REDE_URL'), '/');
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
        || array_intersect(['path', 'user', 'pass', 'query', 'fragment'], array_keys($parts))
        || strlen($parts['host']) > 100) {
        failSetup('Use an HTTPS origin such as https://community.example.org');
    }
    $name = requiredSetting('REDE_DB_NAME');
    $host = getenv('REDE_DB_HOST') ?: '127.0.0.1';
    $port = filter_var(getenv('REDE_DB_PORT') ?: '3306', FILTER_VALIDATE_INT);
    if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $name) || !preg_match('/^[a-zA-Z0-9_.:-]+$/D', $host)
        || !$port || $port < 1 || $port > 65535) {
        failSetup('Check database host, port and name.');
    }
    $username = strtolower(requiredSetting('REDE_ADMIN'));
    $email = requiredSetting('REDE_ADMIN_EMAIL');
    $password = requiredSetting('REDE_ADMIN_PASSWORD');
    if (!preg_match('/^[a-z0-9_]{3,30}$/D', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 190 || strlen($password) < 12 || strlen($password) > 72) {
        failSetup('Check the administrator username, email and password requirements in doc/setup.md.');
    }

    $settings = [
        'app' => ['base_url' => $url, 'name' => getenv('REDE_NAME') ?: 'Rede Livre'],
        'database' => [
            'name' => $name, 'host' => $host, 'port' => $port,
            'user' => requiredSetting('REDE_DB_USER'), 'password' => requiredSetting('REDE_DB_PASSWORD'),
        ],
        'security' => ['session_name' => 'rede_' . bin2hex(random_bytes(6))],
        'api' => ['token_secret' => bin2hex(random_bytes(32)), 'allowed_origins' => [$url]],
        'live' => ['secret' => bin2hex(random_bytes(32))],
        'federation' => [
            'node_id' => $parts['host'], 'public_url' => $url,
            'shared_secret' => bin2hex(random_bytes(32)), 'allowed_origins' => [],
        ],
    ];
    // The federation manifest publishes this address. Keep the administrator's login private.
    $settings['mail'] = ['sender' => 'postmaster@' . $parts['host']];
    $db = Connection::make($settings['database']);
    if ($db->query('SHOW TABLES')->fetchColumn() !== false) {
        failSetup('Installation stopped. The database must be empty.');
    }
    $defaults = require base_path('config/app.example.php');
    $hash = (new PasswordHasher(PASSWORD_DEFAULT, $defaults['security']))->hash($password);
    umask(0027);
    foreach (['storage/cache', 'storage/logs', 'storage/sessions', 'storage/documents', 'public/uploads'] as $directory) {
        if (!is_dir(base_path($directory)) && !mkdir(base_path($directory), 0750, true)) {
            failSetup("Cannot create $directory");
        }
    }
    umask(0077);
    $file = fopen($path, 'x');
    if (!$file) {
        failSetup('Cannot create config/app.php. No database changes were made.');
    }
    // Merge each section separately so empty lists fully replace the sample values.
    $php = "<?php\n\$defaults = require __DIR__ . '/app.example.php';\n"
        . 'foreach (' . var_export($settings, true) . ' as $section => $values) {' . "\n"
        . '    $defaults[$section] = array_replace($defaults[$section], $values);' . "\n}\nreturn \$defaults;\n";
    if (fwrite($file, $php) !== strlen($php)) {
        failSetup('Could not write configuration. Check available disk space.');
    }
    fclose($file);
    $db->exec(file_get_contents(base_path('database/schema.sql')));
    (new UserRepository($db))->create($username, $email, $username, $hash, $parts['host'], isAdmin: true);
    echo "Created instance and administrator. Keep config/app.php private.\n";
}

/** Read-only preflight for an existing installation. */
function checkInstance(string $path): void
{
    if (!is_file($path)) {
        failSetup('No instance configuration. See doc/setup.md.');
    }
    $settings = require $path;
    $db = Connection::make($settings['database']);
    $schema = \RedeLivre\Database\SchemaCheck::inspect($db);
    $errors = array_map(static fn(string $column) => "Missing $column", $schema['missing']);
    foreach ([base_path('storage/cache'), base_path('storage/logs'),
        $settings['security']['session_path'] ?? base_path('storage/sessions'),
        base_path('public/uploads'), base_path('storage/documents')] as $dir) {
        if (!is_dir($dir) || !is_writable($dir)) {
            $errors[] = "Create and check permissions on $dir";
        }
    }
    foreach (['api' => 'token_secret', 'federation' => 'shared_secret'] as $section => $key) {
        $secret = $settings[$section][$key] ?? '';
        if (strlen($secret) < 32 || str_contains($secret, 'CHANGE_ME')) {
            $errors[] = "Review $section.$key before release";
        }
    }
    if (!empty($settings['app']['debug'])) {
        $errors[] = 'Disable app.debug in production';
    }
    if (parse_url($settings['app']['base_url'] ?? '', PHP_URL_SCHEME) !== 'https') {
        $errors[] = 'Set app.base_url to the HTTPS origin';
    }
    if (!empty($settings['live']['enabled']) && (strlen($settings['live']['secret'] ?? '') < 32
        || empty($settings['live']['marker']) || empty($settings['live']['url']) || empty($settings['live']['port']))) {
        $errors[] = 'WebSocket configuration incomplete. See doc/live.md.';
    }
    if ($errors) {
        failSetup(implode(PHP_EOL, $errors));
    }
    echo $schema['tables'] . " tables checked. Expected columns present.\n";
    if (!$db->query("SHOW INDEX FROM chat_messages WHERE Key_name = 'idx_chat_messages_cursor'")->fetch()) {
        echo "Optional chat index absent. See doc/maintenance.md.\n";
    }
    echo empty($settings['live']['enabled']) ? "HTTP refresh mode.\n" : "WebSocket mode configured. Verify /ws separately.\n";
}

/** Works before installation. It never loads instance secrets or opens a database. */
function checkHosting(array $extensions): void
{
    $errors = [];
    echo "CLI PHP " . PHP_VERSION . ". Compare the web PHP settings in the hosting panel.\n";
    if (PHP_VERSION_ID < 80200) {
        $errors[] = 'Select PHP 8.2 or newer.';
    }
    if (!is_readable(base_path('vendor/autoload.php'))) {
        $errors[] = 'Install Composer dependencies or use RedeLivre-web.zip.';
    }
    $missing = array_filter($extensions, static fn(string $name): bool => !extension_loaded($name));
    if ($missing) {
        $errors[] = 'Enable PHP extensions ' . implode(', ', $missing) . '.';
    }
    if (!filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
        $errors[] = 'Enable file_uploads to accept attachments.';
    } elseif (PHP_VERSION_ID >= 80200) {
        $bytes = PostDocument::requestLimit();
        echo 'Upload limit ' . ini_get('upload_max_filesize') . ', POST limit ' . ini_get('post_max_size') . ".\n";
        if ($bytes < 65536) {
            $errors[] = 'Allow at least 64 KiB per upload part and additional multipart overhead.';
        } elseif ($bytes < MediaTypes::PLAYABLE_BYTES) {
            echo "Larger attachments use multipart transfers in the web editor.\n";
        }
    }
    echo "Use HTTPS and point the domain to public/. Verify rewrites and MySQL 8 or MariaDB 10.11 / 11.4 with your host.\n";
    echo "HTTP updates are available without a background process. See doc/hosting.md.\n";
    if ($errors) {
        failSetup(implode(PHP_EOL, $errors));
    }
    echo "CLI requirements checked.\n";
}

$extensions = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd', 'intl', 'dom'];
if (($argv[1] ?? null) === 'hosting') {
    checkHosting($extensions);
    exit(0);
}
if (!in_array($argv[1] ?? null, ['install', 'check'], true)) {
    failSetup('Usage: php scripts/instance.php hosting|install|check');
}
if (PHP_VERSION_ID < 80200 || !is_file(base_path('vendor/autoload.php'))) {
    failSetup('PHP 8.2+ and installed Composer dependencies are required.');
}
foreach ($extensions as $extension) {
    if (!extension_loaded($extension)) {
        failSetup("Enable the PHP $extension extension first.");
    }
}
require base_path('vendor/autoload.php');
try {
    $path = base_path('config/app.php');
    if ($argv[1] === 'install') {
        installInstance($path);
    }
    checkInstance($path);
} catch (Throwable $error) {
    // PDO diagnostics can contain the account name and details of a private server.
    $cause = $error instanceof PDOException ? $error : $error->getPrevious();
    $state = $cause instanceof PDOException ? ' SQLSTATE ' . $cause->getCode() . '.' : '';
    failSetup('Instance command failed.' . $state . ' Check database access, schema and permissions. See doc/setup.md.');
}
