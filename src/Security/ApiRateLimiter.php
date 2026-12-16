<?php

namespace RedeLivre\Security;

use RedeLivre\Support\DateTimes;
use RuntimeException;

final class ApiRateLimiter
{
    private string $storagePath;

    public function __construct(string $storagePath)
    {
        $this->storagePath = rtrim($storagePath, '/');
        if (!is_dir($this->storagePath) && !mkdir($this->storagePath, 0750, true) && !is_dir($this->storagePath)) {
            throw new RuntimeException('Unable to initialise API rate limiter storage.');
        }
    }

    /**
     * @return array{allowed:bool,remaining:int,reset_at:int}
     */
    public function hit(string $key, int $maxHits, int $decaySeconds = 60): array
    {
        $hash = hash('sha256', $key);
        $file = $this->storagePath . '/' . $hash . '.json';
        $now = DateTimes::nowUtc()->getTimestamp();
        $windowStart = $now - ($now % $decaySeconds);
        $resetAt = $windowStart + $decaySeconds;

        $handle = fopen($file, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Unable to open rate limiter storage.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Unable to lock rate limiter storage.');
            }

            $size = filesize($file);
            $payload = ['count' => 0, 'window' => $windowStart];
            if ($size > 0) {
                $raw = stream_get_contents($handle);
                if ($raw !== false && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded) && isset($decoded['count'], $decoded['window'])) {
                        if ((int)$decoded['window'] === $windowStart) {
                            $payload = [
                                'count' => (int)$decoded['count'],
                                'window' => $windowStart,
                            ];
                        }
                    }
                }
            }

            if ($payload['count'] >= $maxHits) {
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'reset_at' => $resetAt,
                ];
            }

            $payload['count']++;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($payload, JSON_UNESCAPED_SLASHES));

            return [
                'allowed' => true,
                'remaining' => max(0, $maxHits - $payload['count']),
                'reset_at' => $resetAt,
            ];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
