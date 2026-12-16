<?php

declare(strict_types=1);

namespace RedeLivre\Live;

/** Tickets authorize change hints only. All data still comes from authenticated HTTP. */
final class LiveUpdates
{
    private static bool $readChanged = false;

    public static function ticket(int $userId, array $settings): ?string
    {
        if (empty($settings['enabled']) || strlen($settings['secret'] ?? '') < 32 || $userId < 1) {
            return null;
        }
        $claim = $userId . '.' . (time() + 300);
        return $claim . '.' . hash_hmac('sha256', $claim, $settings['secret']);
    }

    public static function verify(string $ticket, array $settings): ?int
    {
        if (!preg_match('/^([1-9]\d*)\.(\d+)\.([a-f0-9]{64})$/D', $ticket, $parts)
            || empty($settings['enabled']) || strlen($settings['secret'] ?? '') < 32
            || (int)$parts[2] <= time()) {
            return null;
        }
        $signature = hash_hmac('sha256', $parts[1] . '.' . $parts[2], $settings['secret']);
        return hash_equals($signature, $parts[3]) ? (int)$parts[1] : null;
    }

    public static function readChanged(): void
    {
        self::$readChanged = true;
    }

    /** Coalesce writes from a request, including read receipts on GET. */
    public static function signal(array $settings, string $method): void
    {
        if (empty($settings['enabled']) || (!self::$readChanged && in_array($method, ['GET', 'OPTIONS', 'HEAD'], true))) {
            return;
        }
        // No contents, credentials or user identifiers are written to the marker.
        if (@file_put_contents($settings['marker'], bin2hex(random_bytes(8)), LOCK_EX) === false) {
            error_log('Unable to signal real-time updates. Verify the live marker path.');
        }
    }
}
