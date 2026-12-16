<?php

namespace RedeLivre\Models;

use DateTimeImmutable;
use PDO;
use RedeLivre\Support\IpUtils;

final class ApiTokenRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(
        int $userId,
        string $name,
        string $prefix,
        string $tokenHash,
        array $abilities,
        ?DateTimeImmutable $expiresAt,
        ?string $createdIp,
        ?string $createdAgent
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO api_tokens (user_id, name, prefix, token_hash, abilities, created_from_ip, created_from_agent, expires_at)
             VALUES (:user_id, :name, :prefix, :token_hash, :abilities, :created_from_ip, :created_from_agent, :expires_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':name' => $name,
            ':prefix' => $prefix,
            ':token_hash' => $tokenHash,
            ':abilities' => json_encode(array_values($abilities), JSON_THROW_ON_ERROR),
            ':created_from_ip' => $createdIp ? IpUtils::toBinary($createdIp) : null,
            ':created_from_agent' => $createdAgent ? substr($createdAgent, 0, 255) : null,
            ':expires_at' => $expiresAt ? $expiresAt->format('Y-m-d H:i:s') : null,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function findActiveByPrefix(string $prefix): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM api_tokens WHERE prefix = :prefix AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1'
        );
        $stmt->execute([':prefix' => $prefix]);
        $token = $stmt->fetch();

        return $token ?: null;
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM api_tokens WHERE id = :id AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $token = $stmt->fetch();

        return $token ?: null;
    }

    public function revoke(int $id, ?string $reason = null): void
    {
        $stmt = $this->pdo->prepare('UPDATE api_tokens SET revoked_at = NOW(), revoke_reason = :reason WHERE id = :id');
        $stmt->execute([
            ':id' => $id,
            ':reason' => $reason,
        ]);
    }

    public function revokeAllForUser(int $userId, ?int $exceptId = null): void
    {
        $sql = 'UPDATE api_tokens SET revoked_at = NOW(), revoke_reason = :reason WHERE user_id = :user_id AND revoked_at IS NULL';
        $params = [
            ':user_id' => $userId,
            ':reason' => 'Rotated by system',
        ];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :except';
            $params[':except'] = $exceptId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function revokeOldestActiveForUser(int $userId, string $reason): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM api_tokens WHERE user_id = :user_id AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC, id ASC LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);
        $id = $stmt->fetchColumn();
        if ($id) {
            $this->revoke((int)$id, $reason);
        }
    }

    public function countActiveForUser(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM api_tokens WHERE user_id = :user_id AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())'
        );
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function pruneExpired(): void
    {
        $stmt = $this->pdo->prepare('UPDATE api_tokens SET revoked_at = NOW(), revoke_reason = "expired" WHERE revoked_at IS NULL AND expires_at IS NOT NULL AND expires_at <= NOW()');
        $stmt->execute();
    }

    public function touchUsage(int $id, ?string $ip, ?string $userAgent): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE api_tokens SET last_used_at = NOW(), last_used_ip = :ip, last_used_agent = :agent WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $id,
            ':ip' => $ip ? IpUtils::toBinary($ip) : null,
            ':agent' => $userAgent ? substr($userAgent, 0, 255) : null,
        ]);
    }
}
