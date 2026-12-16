<?php

namespace RedeLivre\Support;

use DateTimeImmutable;
use DateTimeZone;

final class Timezones
{
    /**
     * @return array<int, array{value:string,label:string,offset:int}>
     */
    public static function all(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $now = DateTimes::nowUtc()->getTimestamp();
        $timezones = [];

        foreach (DateTimeZone::listIdentifiers() as $identifier) {
            $tz = new DateTimeZone($identifier);
            $offset = self::standardOffset($tz, $now);

            $timezones[] = [
                'value' => $identifier,
                'label' => self::formatLabel($tz, $offset),
                'offset' => $offset,
            ];
        }

        usort($timezones, static function ($a, $b): int {
            if ($a['offset'] === $b['offset']) {
                return strcmp($a['value'], $b['value']);
            }
            return $a['offset'] <=> $b['offset'];
        });

        return $cache = $timezones;
    }

    public static function isValid(string $identifier): bool
    {
        if ($identifier === '') {
            return false;
        }

        // Only the settings picker needs to compute and sort UTC offsets.
        static $valid = null;
        $valid ??= array_fill_keys(DateTimeZone::listIdentifiers(), true);
        return isset($valid[$identifier]);
    }

    public static function resolve(?string $timezone, ?string $fallback = null): string
    {
        $candidate = $timezone ?? '';
        if (self::isValid($candidate)) {
            return $candidate;
        }

        $fallback = $fallback ?? 'UTC';
        if (self::isValid($fallback)) {
            return $fallback;
        }

        return 'UTC';
    }

    public static function format(?string $datetime, ?string $targetTimezone, string $format = 'Y-m-d H:i'): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }

        try {
            $dt = DateTimes::tryParseToUtc($datetime) ?? new DateTimeImmutable($datetime, new DateTimeZone('UTC'));
            $tz = new DateTimeZone(self::resolve($targetTimezone));
            return $dt->setTimezone($tz)->format($format);
        } catch (\Throwable) {
            return $datetime;
        }
    }

    public static function formatIso(?string $datetime, ?string $targetTimezone): string
    {
        return self::format($datetime, $targetTimezone, DATE_ATOM);
    }

    public static function describe(?string $timezone): string
    {
        $identifier = self::resolve($timezone);
        $tz = new DateTimeZone($identifier);
        $reference = DateTimes::nowUtc()->getTimestamp();
        $offset = self::standardOffset($tz, $reference);
        return self::formatLabel($tz, $offset);
    }

    private static function standardOffset(DateTimeZone $timezone, int $referenceTimestamp): int
    {
        $offset = $timezone->getOffset(new DateTimeImmutable('@' . $referenceTimestamp));
        $transitions = $timezone->getTransitions($referenceTimestamp - 31536000, $referenceTimestamp + 31536000);
        if (!empty($transitions)) {
            foreach (array_reverse($transitions) as $transition) {
                if (!empty($transition['isdst'])) {
                    continue;
                }
                $offset = (int)$transition['offset'];
                break;
            }
        }
        return $offset;
    }

    private static function formatLabel(DateTimeZone $timezone, int $offset): string
    {
        $sign = $offset >= 0 ? '+' : '-';
        $hours = (int)floor(abs($offset) / 3600);
        $minutes = (int)floor((abs($offset) % 3600) / 60);
        $formattedOffset = sprintf('%s%02d:%02d', $sign, $hours, $minutes);
        return 'UTC' . ($offset === 0 ? '' : $formattedOffset) . ' — ' . $timezone->getName();
    }
}
