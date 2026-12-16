<?php

namespace RedeLivre\Support;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class DateTimes
{
    /**
     * Create a new immutable datetime instance anchored in UTC representing the current moment.
     */
    public static function nowUtc(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public static function normalizeToUtc(null|string $value, ?string $assumedTimezone = null): DateTimeImmutable
    {
        $parsed = self::tryParseToUtc($value, $assumedTimezone);
        return $parsed ?? self::nowUtc();
    }

    /**
     * Attempt to parse a datetime string into UTC. Returns null when parsing fails.
     */
    public static function tryParseToUtc(null|string $value, ?string $assumedTimezone = null): ?DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable) {
            // fall back to assumed timezone once parsing without context fails
        }

        if ($assumedTimezone !== null && $assumedTimezone !== '') {
            $timezoneId = self::resolveTimezone($assumedTimezone);
            try {
                return (new DateTimeImmutable($value, new DateTimeZone($timezoneId)))->setTimezone(new DateTimeZone('UTC'));
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Format a datetime suitable for storage (UTC, SQL compatible).
     */
    public static function storageString(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Format a datetime suitable for ISO8601 APIs.
     */
    public static function isoString(DateTimeImmutable $dateTime): string
    {
        return $dateTime->format(DATE_ATOM);
    }

    /**
     * Resolve a timezone identifier, falling back to UTC when invalid or empty.
     */
    public static function resolveTimezone(?string $timezone, ?string $fallback = null): string
    {
        $fallback = $fallback ?? 'UTC';
        return Timezones::resolve($timezone, $fallback);
    }
}
