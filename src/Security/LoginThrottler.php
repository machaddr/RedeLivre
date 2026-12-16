<?php

namespace RedeLivre\Security;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use RedeLivre\Support\IpUtils;

final class LoginThrottler
{
    public function __construct(
        private PDO $pdo,
        private int $maxAttempts,
        private int $windowSeconds
    ) {
        if ($this->maxAttempts < 1 || $this->windowSeconds < 1) {
            throw new RuntimeException('Invalid throttler configuration');
        }
    }

    public function record(string $username, ?string $ip, bool $successful): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO login_attempts (username, ip_address, was_successful) VALUES (:username, :ip_address, :was_successful)');
        $stmt->execute([
            ':username' => strtolower($username),
            ':ip_address' => IpUtils::toBinary($ip),
            ':was_successful' => $successful ? 1 : 0,
        ]);
    }

    public function tooManyAttempts(string $username, ?string $ip): bool
    {
        $threshold = (new DateTimeImmutable(sprintf('-%d seconds', $this->windowSeconds)))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS failures FROM login_attempts WHERE username = :username AND created_at >= :threshold AND was_successful = 0');
        $stmt->execute([
            ':username' => strtolower($username),
            ':threshold' => $threshold,
        ]);
        $failures = (int)($stmt->fetchColumn() ?: 0);
        return $failures >= $this->maxAttempts;
    }

    public function clearAttempts(string $username): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM login_attempts WHERE username = :username');
        $stmt->execute([
            ':username' => strtolower($username),
        ]);
    }
}
