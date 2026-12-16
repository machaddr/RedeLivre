<?php

declare(strict_types=1);

namespace RedeLivre\Support;

use PDO;
use RedeLivre\Core\Application;
use RedeLivre\Database\SchemaCheck;
use RedeLivre\Documents\MediaTypes;
use RedeLivre\Documents\PostDocument;
use Throwable;

/**
 * Web administrator diagnostics. Return only these explicit measurements, never
 * paths, hostnames, raw configuration, user content, logs or exception strings.
 */
final class InstanceHealth
{
    private const MIB = 1048576;
    private const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd', 'intl', 'dom'];

    public function __construct(private Application $app)
    {
    }

    public function report(): array
    {
        $started = hrtime(true);
        $groups = [];
        $counts = ['ready' => 0, 'review' => 0, 'issue' => 0, 'info' => 0];
        foreach (['database', 'storage', 'runtime', 'protection', 'services'] as $group) {
            try {
                $groups[$group] = $this->$group();
            } catch (Throwable) {
                // A restricted shared host may hide a particular measurement.
                $groups[$group] = ['unavailable' => self::item('review')];
            }
            foreach ($groups[$group] as $entry) $counts[$entry['status']]++;
        }
        return [
            'checked_at' => gmdate(DATE_ATOM),
            'duration_ms' => round((hrtime(true) - $started) / 1000000, 2),
            'counts' => $counts,
            'groups' => $groups,
        ];
    }

    private static function item(string $status, ?string $value = null): array
    {
        return compact('status', 'value');
    }

    private static function enabled(string $key): bool
    {
        $value = strtolower((string)ini_get($key));
        return $value === 'stderr' || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private static function size(float $bytes): string
    {
        if ($bytes >= 1024 * self::MIB) return round($bytes / (1024 * self::MIB), 1) . ' GB';
        if ($bytes >= self::MIB) return round($bytes / self::MIB, 1) . ' MB';
        return round($bytes / 1024) . ' KB';
    }

    private function database(): array
    {
        $db = $this->app->db();
        $start = hrtime(true);
        $db->query('SELECT 1')->fetchColumn();
        $latency = round((hrtime(true) - $start) / 1000000, 2);
        $rows = ['latency' => self::item('ready', $latency . ' ms')];
        $version = (string)$db->getAttribute(PDO::ATTR_SERVER_VERSION);
        $engine = stripos($version, 'mariadb') !== false ? 'MariaDB' : 'MySQL';
        preg_match('/\d+\.\d+(?:\.\d+)?/', preg_replace('/^5\.5\.5-/', '', $version), $matches);
        $rows['engine'] = self::item('info', trim($engine . ' ' . ($matches[0] ?? '')));
        $offset = abs((int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn() - time());
        $rows['clock'] = self::item($offset > 60 ? 'review' : 'ready', $offset . ' s');
        try {
            $schema = SchemaCheck::inspect($db);
            $rows['schema'] = self::item($schema['missing'] ? 'issue' : 'ready',
                $schema['missing'] ? null : (string)$schema['tables']);
        } catch (Throwable) {
            $rows['schema'] = self::item('review');
        }
        try {
            $found = $db->query("SHOW INDEX FROM chat_messages WHERE Key_name = 'idx_chat_messages_cursor'")->fetch();
            $rows['chat_index'] = self::item($found ? 'ready' : 'info');
        } catch (Throwable) {
            $rows['chat_index'] = self::item('review');
        }
        return $rows;
    }

    private function storage(): array
    {
        $rows = [];
        foreach ([
            'cache' => base_path('storage/cache'),
            'documents' => base_path('storage/documents'),
            'uploads' => base_path('public/uploads'),
            'logs' => base_path('storage/logs'),
            'sessions' => $this->app->config('security.session_path', base_path('storage/sessions')),
        ] as $key => $path) {
            $rows[$key] = self::item(is_dir($path) && is_writable($path) ? 'ready' : 'issue');
        }
        $rows['free'] = self::item('info');
        if (function_exists('disk_free_space') && function_exists('disk_total_space')) {
            $free = @disk_free_space(base_path('storage'));
            $total = @disk_total_space(base_path('storage'));
            if ($free !== false && $total > 0) {
                $status = $free < MediaTypes::PLAYABLE_BYTES ? 'issue' : ($free < 512 * self::MIB ? 'review' : 'info');
                $rows['free'] = self::item($status, self::size($free) . ' / ' . self::size($total));
            }
        }
        $direct = PostDocument::requestLimit();
        $rows['direct'] = self::item(self::enabled('file_uploads') && $direct >= 65536 ? 'ready' : 'issue',
            self::enabled('file_uploads') ? self::size($direct) : null);
        $rows['limits'] = self::item('info', implode(' / ', array_map(self::size(...),
            [MediaTypes::IMAGE_BYTES, MediaTypes::DOCUMENT_BYTES, MediaTypes::PLAYABLE_BYTES])));
        return $rows;
    }

    private function runtime(): array
    {
        $missing = array_filter(self::EXTENSIONS, static fn(string $extension) => !extension_loaded($extension));
        $limit = ini_parse_quantity((string)ini_get('memory_limit'));
        $peak = memory_get_peak_usage(true);
        return [
            'php' => self::item(PHP_VERSION_ID >= 80200 ? 'ready' : 'issue', PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION),
            'extensions' => self::item($missing ? 'issue' : 'ready', $missing ? implode(', ', $missing) : implode(', ', self::EXTENSIONS)),
            'memory' => self::item($limit > 0 && $peak >= $limit * .85 ? 'review' : 'info',
                self::size($peak) . ' / ' . ($limit > 0 ? self::size($limit) : '∞')),
            'opcache' => self::item(extension_loaded('Zend OPcache') && self::enabled('opcache.enable') ? 'ready' : 'info'),
        ];
    }

    private function protection(): array
    {
        $config = $this->app;
        $url = (string)$config->config('app.base_url', '');
        $local = $config->config('app.environment') === 'preview' &&
            in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true);
        $https = parse_url($url, PHP_URL_SCHEME) === 'https';
        $token = (string)$config->config('api.token_secret', '');
        $cookie = session_get_cookie_params();
        return [
            'origin' => self::item($https ? 'ready' : ($local ? 'info' : 'issue'), $https ? 'HTTPS' : 'HTTP'),
            'debug' => self::item(!$config->config('app.debug', false) && !self::enabled('display_errors') ? 'ready' : ($local ? 'info' : 'issue')),
            'cookies' => self::item($cookie['httponly'] && $cookie['secure'] ? 'ready' : ($local ? 'info' : 'review')),
            'signing' => self::item(strlen($token) >= 32 && !str_contains($token, 'CHANGE_ME') ? 'ready' : 'issue'),
            'throttle' => self::item((int)$config->config('security.max_login_attempts', 5) > 0
                && (int)$config->config('api.requests_per_minute', 120) > 0 ? 'ready' : 'review'),
        ];
    }

    private function services(): array
    {
        $live = (bool)$this->app->config('live.enabled', false);
        $configured = strlen((string)$this->app->config('live.secret', '')) >= 32
            && $this->app->config('live.url') && $this->app->config('live.port') && $this->app->config('live.marker');
        $rows = ['updates' => self::item($live ? ($configured ? 'ready' : 'issue') : 'info', $live ? 'WebSocket' : 'HTTP')];
        try {
            $counts = $this->app->db()->query("SELECT
                (SELECT COUNT(*) FROM federation_nodes WHERE status = 'active') AS active,
                (SELECT COUNT(*) FROM federation_nodes WHERE status = 'pending') AS pending,
                (SELECT COUNT(*) FROM federation_events e JOIN federation_nodes n ON e.node_id=n.id
                  WHERE n.status='active' AND e.event_type='delivery.cursor' AND e.status='failed') AS failed")->fetch(PDO::FETCH_ASSOC);
            $rows['peers'] = self::item('info', (string)$counts['active']);
            $rows['pending'] = self::item($counts['pending'] ? 'review' : 'ready', (string)$counts['pending']);
            $rows['delivery'] = self::item($counts['failed'] ? 'issue' : ($counts['active'] ? 'ready' : 'info'), (string)$counts['failed']);
        } catch (Throwable) {
            $rows['unavailable'] = self::item('review');
        }
        return $rows;
    }
}
