<?php

namespace RedeLivre\Models;

use DateTimeImmutable;
use PDO;

final class InstanceBanRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function allActive(): array
    {
        $stmt = $this->pdo->query('SELECT
                ib.*,
                u.username AS target_username,
                u.display_name AS target_display_name,
                s.slug AS space_slug,
                s.name AS space_name,
                actor.username AS admin_username,
                actor.display_name AS admin_display_name
            FROM instance_bans ib
            LEFT JOIN users u ON u.id = ib.user_id
            LEFT JOIN spaces s ON s.id = ib.space_id
            LEFT JOIN users actor ON actor.id = ib.created_by
            WHERE ib.expires_at IS NULL OR ib.expires_at > NOW()
            ORDER BY ib.created_at DESC');

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function banUser(int $userId, int $createdBy, ?string $reason = null, ?DateTimeImmutable $expiresAt = null): bool
    {
        if ($userId === $createdBy) return false;
        // Synchronise with InstanceRoles so moderation cannot bypass removal of admin access.
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT id, is_admin FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $lock->execute([$createdBy, $userId]);
            $roles = $lock->fetchAll(PDO::FETCH_KEY_PAIR);
            if (empty($roles[$createdBy]) || !isset($roles[$userId]) || $roles[$userId]) {
                if ($ownTransaction) $this->pdo->rollBack();
                return false;
            }
            $this->saveUserBan($userId, $createdBy, $reason, $expiresAt);
            if ($ownTransaction) $this->pdo->commit();
            return true;
        } catch (\Throwable $error) {
            if ($ownTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function saveUserBan(int $userId, int $createdBy, ?string $reason, ?DateTimeImmutable $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO instance_bans (target_type, user_id, ip_address, reason, created_by, expires_at)
            VALUES ("user", :user_id, NULL, :reason, :created_by, :expires_at)
            ON DUPLICATE KEY UPDATE
                reason = VALUES(reason),
                expires_at = VALUES(expires_at),
                created_at = NOW(),
                created_by = VALUES(created_by)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':reason' => $reason,
            ':created_by' => $createdBy,
            ':expires_at' => $expiresAt ? $expiresAt->format('Y-m-d H:i:s') : null,
        ]);
    }

    public function banIp(string $ipAddress, int $createdBy, ?string $reason = null, ?DateTimeImmutable $expiresAt = null): void
    {
        $normalized = $this->normalizeIp($ipAddress);
        if ($normalized === null) {
            throw new \InvalidArgumentException('Invalid IP address provided.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO instance_bans (target_type, user_id, ip_address, reason, created_by, expires_at)
            VALUES ("ip", NULL, :ip_address, :reason, :created_by, :expires_at)
            ON DUPLICATE KEY UPDATE
                reason = VALUES(reason),
                expires_at = VALUES(expires_at),
                created_at = NOW(),
                created_by = VALUES(created_by)'
        );
        $stmt->execute([
            ':ip_address' => $normalized,
            ':reason' => $reason,
            ':created_by' => $createdBy,
            ':expires_at' => $expiresAt ? $expiresAt->format('Y-m-d H:i:s') : null,
        ]);
    }

    public function banSpace(int $spaceId, int $createdBy, ?string $reason = null, ?DateTimeImmutable $expiresAt = null): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO instance_bans (target_type, user_id, ip_address, space_id, reason, created_by, expires_at)
            VALUES ("space", NULL, NULL, :space_id, :reason, :created_by, :expires_at)
            ON DUPLICATE KEY UPDATE
                reason = VALUES(reason),
                expires_at = VALUES(expires_at),
                created_at = NOW(),
                created_by = VALUES(created_by)'
        );
        $stmt->execute([
            ':space_id' => $spaceId,
            ':reason' => $reason,
            ':created_by' => $createdBy,
            ':expires_at' => $expiresAt ? $expiresAt->format('Y-m-d H:i:s') : null,
        ]);
    }

    public function remove(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM instance_bans WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM instance_bans WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function isUserBanned(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM instance_bans WHERE target_type = "user" AND user_id = :user_id AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        return (bool)$stmt->fetchColumn();
    }

    public function isIpBanned(?string $ipAddress): bool
    {
        $normalized = $this->normalizeIp($ipAddress);
        if ($normalized === null) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT 1 FROM instance_bans WHERE target_type = "ip" AND ip_address = :ip_address AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
        $stmt->execute([':ip_address' => $normalized]);
        return (bool)$stmt->fetchColumn();
    }

    public function isSpaceBanned(int $spaceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM instance_bans WHERE target_type = "space" AND space_id = :space_id AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1');
        $stmt->execute([':space_id' => $spaceId]);
        return (bool)$stmt->fetchColumn();
    }

    public function normalizeIp(?string $ipAddress): ?string
    {
        if (!$ipAddress || !filter_var($ipAddress, FILTER_VALIDATE_IP)) {
            return null;
        }

        $packed = @inet_pton($ipAddress);
        if ($packed === false) {
            return null;
        }

        $normalized = @inet_ntop($packed);
        return $normalized !== false ? $normalized : null;
    }
}
