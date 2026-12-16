<?php

declare(strict_types=1);

namespace RedeLivre\Support\Insights;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** All counts are aggregates of existing records. No chat or personal data is exported. */
final class InstanceMetrics
{
    // Only these identifiers can enter the aggregate query.
    private const SERIES = [
        'users' => ['users', 'created_at', 'is_active = 1', 'members', 'members_hint'],
        'spaces' => ['spaces', 'created_at', '1=1', 'spaces', 'spaces_hint'],
        'posts' => ['posts', 'published_at', '1=1', 'posts', 'posts_hint'],
        'comments' => ['comments', 'created_at', '1=1', 'replies', 'replies_hint'],
        'issues' => ['newsletter_issues', 'published_at', "status = 'published'", 'issues', 'issues_hint'],
        'peers' => ['federation_nodes', 'created_at', '1=1', 'peers', 'peers_hint'],
    ];

    public static function days(mixed $value): int
    {
        return match ($value) {
            '7', 7 => 7,
            '90', 90 => 90,
            default => 30,
        };
    }

    public static function key(mixed $value): string
    {
        return is_string($value) && isset(self::SERIES[$value]) ? $value : 'posts';
    }

    public static function report(PDO $db, mixed $period, mixed $selected = null, ?DateTimeImmutable $now = null): array
    {
        $days = self::days($period);
        $key = self::key($selected);
        $utc = new DateTimeZone('UTC');
        $today = ($now ?? new DateTimeImmutable('now', $utc))->setTimezone($utc)->setTime(0, 0);
        $first = $today->modify('+1 day')->modify('-' . (2 * $days) . ' days');
        $dates = [];
        for ($i = 0; $i < 2 * $days; $i++) {
            $dates[] = $first->modify("+$i days")->format('Y-m-d');
        }

        // Each table produces at most two windows of rows plus one older bucket.
        $queries = [];
        foreach (self::SERIES as $name => [$table, $stamp, $where]) {
            $queries[] = "SELECT '$name' AS series, CASE WHEN $stamp >= ? THEN DATE($stamp) END AS day_key,
                COUNT(*) AS quantity FROM $table WHERE $where GROUP BY day_key";
        }
        $stmt = $db->prepare(implode(' UNION ALL ', $queries));
        $stmt->execute(array_fill(0, count($queries), $dates[0]));
        $totals = array_fill_keys(array_keys(self::SERIES), 0);
        $counts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $totals[$row['series']] += (int)$row['quantity'];
            $counts[$row['series']][$row['day_key'] ?? ''] = (int)$row['quantity'];
        }

        $metrics = [];
        foreach (self::SERIES as $name => [, , , $label, $hint]) {
            $daily = array_map(static fn(string $date): int => $counts[$name][$date] ?? 0, $dates);
            [$previous, $current] = array_chunk($daily, $days);
            $metrics[$name] = [
                'key' => $name, 'label' => __('admin.metrics.' . $label),
                'value' => $totals[$name], 'hint' => __('admin.metrics.' . $hint),
                'days' => $days, 'current' => array_sum($current), 'previous' => array_sum($previous),
                'daily' => $current, 'prior_daily' => $previous,
            ];
        }
        return ['metrics' => array_values($metrics), 'selected' => $metrics[$key],
            'dates' => array_slice($dates, $days), 'prior_dates' => array_slice($dates, 0, $days)];
    }

    /** The downloadable image and the page use exactly the same geometry and values. */
    public static function chart(array $report): string
    {
        $m = $report['selected'];
        $days = $m['days'];
        $width = 960;
        $step = 872 / $days;
        $peak = max(1, max($m['daily']), max($m['prior_daily']));
        $interval = (int)ceil($peak / 4);
        $max = 4 * $interval;
        $escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $title = $escape($m['label'] . ' · ' . $report['dates'][0] . ' – ' . $report['dates'][$days - 1] . ' UTC');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="960" height="282" viewBox="0 0 960 282"'
            . ' role="img" aria-label="' . $title . '" font-family="sans-serif" font-size="15" fill="#355660">'
            . '<title>' . $title . '</title><rect width="100%" height="100%" fill="white"/>'
            . '<text x="54" y="24" font-weight="bold">' . $title . '</text>';
        for ($i = 0; $i <= 4; $i++) {
            $y = 234 - $i * 46;
            $svg .= '<path d="M54 ' . $y . 'H926" stroke="#cfdddf"/>'
                . '<text text-anchor="end" x="48" y="' . ($y + 5) . '">' . ($i * $interval) . '</text>';
        }
        $bar = min(32, $step * .38);
        for ($i = 0; $i < $days; $i++) {
            $x = 54 + ($i + .5) * $step;
            foreach ([['prior_daily', 'prior_dates', '#abc6cc', -$bar], ['daily', 'dates', '#13556a', 0]] as [$series, $labels, $fill, $dx]) {
                $count = $m[$series][$i];
                $height = $count ? max(1, $count * 184 / $max) : 0;
                $label = $report[$labels][$i] . ' · ' . $count;
                $svg .= sprintf('<rect x="%.2F" y="%.2F" width="%.2F" height="%.2F" fill="%s"><title>%s</title></rect>',
                    $x + $dx, 234 - $height, $bar, $height, $fill, $label);
            }
            if ($days === 7 || $i % (int)ceil($days / 9) === 0 || $i === $days - 1) {
                if ($days > 7 && $i < $days - 1 && $days - 1 - $i < 3) continue;
                $svg .= '<text text-anchor="middle" x="' . (int)$x . '" y="259">'
                    . substr($report['dates'][$i], 5) . '</text>';
            }
        }
        return $svg . '</svg>';
    }

    public static function csv(array $report): string
    {
        // ASCII keys and numeric data only. Labels belong to the localized UI.
        $rows = ['date_utc,' . implode(',', array_column($report['metrics'], 'key'))];
        foreach (['prior_dates' => 'prior_daily', 'dates' => 'daily'] as $dates => $series) {
            foreach ($report[$dates] as $i => $date) {
                $values = array_map(static fn(array $m): int => $m[$series][$i], $report['metrics']);
                $rows[] = $date . ',' . implode(',', $values);
            }
        }
        return implode("\r\n", $rows) . "\r\n";
    }
}
