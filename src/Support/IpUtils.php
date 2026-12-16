<?php

namespace RedeLivre\Support;

final class IpUtils
{
    public static function toBinary(?string $ip): ?string
    {
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }
        $packed = inet_pton($ip);
        if ($packed === false) {
            return null;
        }
        // Pad IPv4 to 16 bytes (IPv6 length) for consistent storage
        if (strlen($packed) === 4) {
            return str_repeat("\0", 12) . $packed;
        }
        return $packed;
    }
}
