<?php

declare(strict_types=1);

namespace RedeLivre\Support;

/** Decorative icons always accompany text or an accessible label. */
final class Ui
{
    private const REACTION_ICONS = [
        'like' => 'thumbs-up',
        'applause' => 'hands-clapping',
        'heart' => 'heart',
        'laugh' => 'smiley',
        'support' => 'handshake',
        'enlight' => 'lightbulb',
    ];

    public static function icon(string $name): string
    {
        return '<svg class="icon" aria-hidden="true" focusable="false" width="18" height="18">'
            . '<use href="/assets/icons/ui.svg#' . e($name) . '"/></svg>';
    }

    public static function report(string $kind, string $key): string
    {
        $params = http_build_query(['kind' => $kind, 'key' => $key]);
        return '<a class="report-link" href="/reports/new?' . e($params) . '">'
            . '<svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.4">'
            . '<path d="M3 15V2c4-3 6 3 11 0v7c-5 3-7-3-11 0"/></svg>'
            . e(__('reports.report')) . '<span class="report-kind"> · ' . e(__('reports.' . $kind)) . '</span></a>';
    }

    public static function reaction(string $key): string
    {
        return self::icon(self::REACTION_ICONS[$key] ?? 'chat-circle');
    }

    public static function silk(string $name): string
    {
        return '<img class="silk" width="16" height="16" alt="" src="/assets/img/silk/' . e($name) . '.png">';
    }

    public static function relativeTime(string $value): string
    {
        $when = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        $elapsed = max(0, time() - $when->getTimestamp());
        $display = match (true) {
            $elapsed < 60 => __t('time.now', 'Just now'),
            $elapsed < 3600 => __t('time.minutes', ':n min ago', ['n' => intdiv($elapsed, 60)]),
            $elapsed < 86400 => __t('time.hours', ':n hr ago', ['n' => intdiv($elapsed, 3600)]),
            $elapsed < 172800 => __t('time.yesterday', 'Yesterday'),
            $elapsed < 604800 => __t('time.days', ':n days ago', ['n' => intdiv($elapsed, 86400)]),
            default => $when->format('Y-m-d'),
        };
        return '<time datetime="' . e($when->format(DATE_ATOM)) . '" title="'
            . e($when->format('Y-m-d H:i T')) . '">' . e($display) . '</time>';
    }
}
