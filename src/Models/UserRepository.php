<?php

namespace RedeLivre\Models;

use PDO;
use RedeLivre\Support\NetworkSearch;
use RedeLivre\Support\ProfileSettings;

final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(string $username, string $email, string $displayName, string $passwordHash, string $federationNodeId, string $timezone = 'UTC', ?string $locale = null, bool $isAdmin = false): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO users (username, email, display_name, password_hash, federation_node_id, timezone, locale, is_admin) VALUES (:username, :email, :display_name, :password_hash, :federation_node_id, :timezone, :locale, :is_admin)');
        $stmt->execute([
            ':username' => strtolower($username),
            ':email' => strtolower($email),
            ':display_name' => $displayName,
            ':password_hash' => $passwordHash,
            ':federation_node_id' => $federationNodeId,
            ':timezone' => $timezone,
            ':locale' => $locale,
            ':is_admin' => $isAdmin ? 1 : 0,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => strtolower($username)]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => strtolower($email)]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findByIdentifier(string $identifier): ?array
    {
        $normalized = strtolower($identifier);
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = :username OR email = :email LIMIT 1');
        $stmt->execute([
            ':username' => $normalized,
            ':email' => $normalized,
        ]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function updateProfile(int $userId, array $data): void
    {
        $setParts = [];
        $params = [':id' => $userId];
        $flags = [...ProfileSettings::ALERTS, ...ProfileSettings::PRIVACY];
        $fields = [
            'display_name', 'bio', 'homepage_url', 'profile_tagline', 'profile_accent_color',
            'profile_layout', 'timezone', 'locale', 'profile_image_path', 'profile_cover_path', ...$flags,
        ];
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $setParts[] = "$field = :$field";
                $params[':' . $field] = in_array($field, $flags, true) ? (int)$data[$field] : $data[$field];
            }
        }
        if (!$setParts) {
            return;
        }
        $setParts[] = 'updated_at = NOW()';
        $sql = 'UPDATE users SET ' . implode(', ', $setParts) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute([
            ':hash' => $passwordHash,
            ':id' => $userId,
        ]);
    }

    public function listRecent(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare('SELECT username, display_name, bio, profile_image_path, created_at FROM users ORDER BY created_at DESC LIMIT :limit');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getOrCreateRemoteUser(string $domain, string $remoteIdentifier, string $displayName, ?string $profileUrl = null): array
    {
        $username = $this->buildRemoteUsername($domain, $remoteIdentifier);
        $existing = $this->findByUsername($username);
        if ($existing) {
            if ($existing['federation_node_id'] !== $domain || $existing['is_active'] || $existing['is_blocked']) {
                throw new \RuntimeException('Remote identity is unavailable.');
            }
            return $existing;
        }

        $email = hash('sha256', $domain . '|' . $remoteIdentifier) . '@remote.invalid';
        $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare('INSERT INTO users (username, email, display_name, password_hash, federation_node_id, homepage_url, timezone, locale, is_active) VALUES (:username, :email, :display_name, :password_hash, :federation_node_id, :homepage_url, :timezone, :locale, 0)');
        $stmt->execute([
            ':username' => $username,
            ':email' => $email,
            ':display_name' => $displayName ?: ($remoteIdentifier . '@' . $domain),
            ':password_hash' => $passwordHash,
            ':federation_node_id' => $domain,
            ':homepage_url' => $profileUrl,
            ':timezone' => 'UTC',
            ':locale' => null,
        ]);
        $id = (int)$this->pdo->lastInsertId();
        return $this->findById($id);
    }

    /** Autocomplete only needs the public identity. Respect both block directions. */
    public function mentionSuggestions(string $prefix, int $viewerId): array
    {
        if (!preg_match('/^[a-z0-9_]{1,30}$/D', $prefix)) {
            return [];
        }
        $query = $this->pdo->prepare(<<<'SQL'
            SELECT u.username, u.display_name, u.profile_image_path
            FROM users u
            WHERE u.is_active = 1 AND u.is_blocked = 0 AND u.id <> :viewer
              AND u.username LIKE :prefix ESCAPE '!'
              AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_id = :actor AND blocked_user_id = u.id)
              AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_id = u.id AND blocked_user_id = :target)
            ORDER BY u.username LIMIT 6
            SQL);
        $query->execute([
            'prefix' => str_replace('_', '!_', $prefix) . '%',
            'viewer' => $viewerId, 'actor' => $viewerId, 'target' => $viewerId,
        ]);
        return $query->fetchAll();
    }

    public function search(string $query, int $limit = 10, ?int $viewerId = null): array
    {
        $term = ltrim($query, '@');
        if ($term === '') return [];
        $sql = 'SELECT u.id, u.username, u.display_name, u.bio, u.profile_image_path, u.federation_node_id
            FROM users u WHERE ' . self::SEARCHABLE . '
              AND (u.username LIKE :username ESCAPE "!" OR u.display_name LIKE :display ESCAPE "!")
            ORDER BY u.username = :exact DESC, u.username LIKE :prefix ESCAPE "!" DESC,
                u.display_name = :name_exact DESC, u.display_name, u.id
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach (['username', 'display', 'exact', 'prefix', 'name_exact'] as $key) {
            $value = match ($key) {
                'exact', 'name_exact' => $term,
                default => NetworkSearch::pattern($term, $key === 'prefix'),
            };
            $stmt->bindValue(':' . $key, $value);
        }
        self::bindViewer($stmt, $viewerId);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Shared by public search projections. A remote profile may lack local sign-in.
    public const SEARCHABLE = <<<'SQL'
        u.is_blocked = 0
        AND NOT EXISTS (SELECT 1 FROM instance_bans ib WHERE ib.user_id = u.id
            AND (ib.expires_at IS NULL OR ib.expires_at > UTC_TIMESTAMP()))
        AND NOT EXISTS (SELECT 1 FROM user_blocks ub WHERE ub.blocker_id = :viewer AND ub.blocked_user_id = u.id)
        AND NOT EXISTS (SELECT 1 FROM user_blocks ub WHERE ub.blocked_user_id = :blocked AND ub.blocker_id = u.id)
        SQL;

    public static function bindViewer(\PDOStatement $stmt, ?int $viewerId): void
    {
        foreach ([':viewer', ':blocked'] as $key) {
            $stmt->bindValue($key, $viewerId, $viewerId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        }
    }

    private function buildRemoteUsername(string $domain, string $identifier): string
    {
        $slugDomain = preg_replace('/[^a-z0-9]+/', '_', strtolower($domain)) ?? 'remote';
        $slugId = preg_replace('/[^a-z0-9]+/', '_', strtolower($identifier)) ?? 'user';
        $username = 'remote_' . trim($slugDomain, '_') . '_' . trim($slugId, '_');
        return strlen($username) <= 50 ? $username
            : substr($username, 0, 35) . '_' . substr(hash('sha256', $domain . '|' . $identifier), 0, 14);
    }

    public function followUser(int $followerId, int $followedId): void
    {
        if ($followerId === $followedId) {
            return;
        }
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO user_follows (follower_id, followed_user_id) VALUES (:follower, :followed)');
        $stmt->execute([
            ':follower' => $followerId,
            ':followed' => $followedId,
        ]);
        $cleanup = $this->pdo->prepare('DELETE FROM follow_requests WHERE requester_id = :follower AND target_user_id = :followed');
        $cleanup->execute([
            ':follower' => $followerId,
            ':followed' => $followedId,
        ]);
    }

    public function unfollowUser(int $followerId, int $followedId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM user_follows WHERE follower_id = :follower AND followed_user_id = :followed');
        $stmt->execute([
            ':follower' => $followerId,
            ':followed' => $followedId,
        ]);
    }

    public function blockUser(int $blockerId, int $blockedId): void
    {
        if ($blockerId === $blockedId) {
            return;
        }

        // A block and the removal of both directions of a follow are one operation.
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->prepare('INSERT INTO user_blocks (blocker_id, blocked_user_id) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE created_at = created_at')
                ->execute([$blockerId, $blockedId]);

            $pair = [$blockerId, $blockedId, $blockedId, $blockerId];
            $this->pdo->prepare('DELETE FROM user_follows
                WHERE (follower_id = ? AND followed_user_id = ?) OR (follower_id = ? AND followed_user_id = ?)')
                ->execute($pair);
            $this->pdo->prepare('DELETE FROM follow_requests
                WHERE (requester_id = ? AND target_user_id = ?) OR (requester_id = ? AND target_user_id = ?)')
                ->execute($pair);

            if ($ownsTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function unblockUser(int $blockerId, int $blockedId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM user_blocks WHERE blocker_id = :blocker AND blocked_user_id = :blocked');
        $stmt->execute([
            ':blocker' => $blockerId,
            ':blocked' => $blockedId,
        ]);
    }

    public function isBlocking(int $blockerId, int $blockedId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM user_blocks WHERE blocker_id = :blocker AND blocked_user_id = :blocked LIMIT 1');
        $stmt->execute([
            ':blocker' => $blockerId,
            ':blocked' => $blockedId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * @return array<int, int>
     */
    public function listBlockedUserIds(int $blockerId): array
    {
        $stmt = $this->pdo->prepare('SELECT blocked_user_id FROM user_blocks WHERE blocker_id = :blocker ORDER BY created_at DESC');
        $stmt->execute([':blocker' => $blockerId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listBlockedUsers(int $blockerId): array
    {
        $sql = 'SELECT u.id, u.username, u.display_name, u.profile_image_path, ub.created_at
            FROM user_blocks ub
            JOIN users u ON u.id = ub.blocked_user_id
            WHERE ub.blocker_id = :blocker
            ORDER BY ub.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':blocker' => $blockerId]);
        return $stmt->fetchAll();
    }

    public function hasBlockBetween(int $userId, int $otherUserId): bool
    {
        $sql = 'SELECT 1 FROM user_blocks
            WHERE (blocker_id = :user_one AND blocked_user_id = :other_one)
            OR (blocker_id = :other_two AND blocked_user_id = :user_two)
            LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':user_one' => $userId,
            ':other_one' => $otherUserId,
            ':user_two' => $userId,
            ':other_two' => $otherUserId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * @param int[] $otherUserIds
     * @return array<int, bool>
     */
    public function blockingMap(int $blockerId, array $otherUserIds): array
    {
        $otherUserIds = array_values(array_unique(array_map('intval', $otherUserIds)));
        if (empty($otherUserIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($otherUserIds), '?'));
        $sql = 'SELECT blocked_user_id FROM user_blocks WHERE blocker_id = ? AND blocked_user_id IN (' . $placeholders . ')';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $blockerId, PDO::PARAM_INT);
        foreach ($otherUserIds as $index => $id) {
            $stmt->bindValue($index + 2, $id, PDO::PARAM_INT);
        }
        $stmt->execute();

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $blockedId = isset($row['blocked_user_id']) ? (int)$row['blocked_user_id'] : null;
            if ($blockedId !== null) {
                $map[$blockedId] = true;
            }
        }

        return $map;
    }

    /**
     * @param int[] $otherUserIds
     * @return array<int, bool>
     */
    public function blockedByMap(int $userId, array $otherUserIds): array
    {
        $otherUserIds = array_values(array_unique(array_map('intval', $otherUserIds)));
        if (empty($otherUserIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($otherUserIds), '?'));
        $sql = 'SELECT blocker_id FROM user_blocks WHERE blocked_user_id = ? AND blocker_id IN (' . $placeholders . ')';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        foreach ($otherUserIds as $index => $id) {
            $stmt->bindValue($index + 2, $id, PDO::PARAM_INT);
        }
        $stmt->execute();

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $blockerId = isset($row['blocker_id']) ? (int)$row['blocker_id'] : null;
            if ($blockerId !== null) {
                $map[$blockerId] = true;
            }
        }

        return $map;
    }

    public function isFollowing(int $followerId, int $followedId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM user_follows WHERE follower_id = :follower AND followed_user_id = :followed LIMIT 1');
        $stmt->execute([
            ':follower' => $followerId,
            ':followed' => $followedId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function countFollowers(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE followed_user_id = :user');
        $stmt->execute([':user' => $userId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public function countFollowing(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE follower_id = :user');
        $stmt->execute([':user' => $userId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public function listFollowedUserIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT followed_user_id FROM user_follows WHERE follower_id = :user');
        $stmt->execute([':user' => $userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function createFollowRequest(int $requesterId, int $targetId): void
    {
        if ($requesterId === $targetId) {
            return;
        }
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO follow_requests (requester_id, target_user_id) VALUES (:requester, :target)');
        $stmt->execute([
            ':requester' => $requesterId,
            ':target' => $targetId,
        ]);
    }

    public function hasFollowRequest(int $requesterId, int $targetId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM follow_requests WHERE requester_id = :requester AND target_user_id = :target LIMIT 1');
        $stmt->execute([
            ':requester' => $requesterId,
            ':target' => $targetId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function deleteFollowRequest(int $requesterId, int $targetId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM follow_requests WHERE requester_id = :requester AND target_user_id = :target');
        $stmt->execute([
            ':requester' => $requesterId,
            ':target' => $targetId,
        ]);
    }

    public function findFollowRequestById(int $requestId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT fr.*, u.username AS requester_username, u.display_name AS requester_display_name
            FROM follow_requests fr
            JOIN users u ON u.id = fr.requester_id
            WHERE fr.id = :id LIMIT 1');
        $stmt->execute([':id' => $requestId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listFollowRequestsForTarget(int $targetId): array
    {
        $stmt = $this->pdo->prepare('SELECT fr.id, fr.requester_id, fr.created_at, u.username, u.display_name
            FROM follow_requests fr
            JOIN users u ON u.id = fr.requester_id
            WHERE fr.target_user_id = :target
            ORDER BY fr.created_at DESC');
        $stmt->execute([':target' => $targetId]);
        return $stmt->fetchAll();
    }

    public function countFollowRequests(int $targetId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM follow_requests WHERE target_user_id = :target');
        $stmt->execute([':target' => $targetId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /** This changes instance access. Personal block lists are managed separately. */
    public function setBlocked(int $actorId, int $userId, string $username, bool $blocked, ?string $reason): bool
    {
        if ($actorId === $userId) return false;
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT id, username, is_admin, is_active, is_blocked FROM users
                WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $lock->execute([$actorId, $userId]);
            $accounts = $lock->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
            $actor = $accounts[$actorId] ?? null;
            $target = $accounts[$userId] ?? null;
            if (!$actor || !$actor['is_admin'] || !$actor['is_active'] || $actor['is_blocked']
                || !$target || $target['is_admin'] || $username !== $target['username']
                || (bool)$target['is_blocked'] === $blocked) {
                $this->pdo->rollBack();
                return false;
            }
            if ($blocked) {
                $this->pdo->prepare('UPDATE users SET is_blocked=1, blocked_at=UTC_TIMESTAMP(), blocked_reason=? WHERE id=?')
                    ->execute([$reason, $userId]);
                $this->pdo->prepare('UPDATE user_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND revoked_at IS NULL')
                    ->execute([$userId]);
                (new ApiTokenRepository($this->pdo))->revokeAllForUser($userId);
            } else {
                $this->pdo->prepare('UPDATE users SET is_blocked=0, blocked_at=NULL, blocked_reason=NULL WHERE id=?')
                    ->execute([$userId]);
            }
            $this->pdo->commit();
            return true;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
