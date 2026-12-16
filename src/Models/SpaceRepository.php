<?php
namespace RedeLivre\Models;

use PDO;
use RedeLivre\Support\NetworkSearch;
use RedeLivre\Documents\AttachmentCleanup;
use PDOException;
use RedeLivre\Models\ChatRepository;
use RedeLivre\Support\DateTimes;

final class SpaceRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    private ?ChatRepository $chatRepository = null;

    // Mirror SpaceAccess::canView for a whole result set. Bind :space_viewer once.
    public const VISIBLE_IDS = <<<'SQL'
        SELECT s.id FROM spaces s
        CROSS JOIN (SELECT CAST(:space_viewer AS UNSIGNED) AS id) viewer
        WHERE (s.visibility = 'public' OR (viewer.id IS NOT NULL AND (
            s.visibility = 'restricted' OR s.owner_id = viewer.id
            OR EXISTS (SELECT 1 FROM space_followers WHERE space_id = s.id AND user_id = viewer.id)
            OR EXISTS (SELECT 1 FROM space_administrators WHERE space_id = s.id AND user_id = viewer.id)
        )))
        AND NOT EXISTS (SELECT 1 FROM space_bans WHERE space_id = s.id AND user_id = viewer.id)
        AND NOT EXISTS (SELECT 1 FROM space_blocks WHERE space_id = s.id AND user_id = viewer.id)
        SQL;

    public function visibleIds(?int $viewerId, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $ids = implode(',', array_unique(array_map('intval', $ids)));
        $stmt = $this->pdo->prepare(self::VISIBLE_IDS . " AND s.id IN ($ids)");
        $stmt->execute([':space_viewer' => $viewerId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }


    public function create(int $ownerId, string $name, string $slug, ?string $description, ?string $imagePath = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO spaces (owner_id, name, slug, description, image_path) VALUES (:owner_id, :name, :slug, :description, :image_path)');
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':name' => $name,
            ':slug' => $slug,
            ':description' => $description,
            ':image_path' => $imagePath,
        ]);
        $spaceId = (int)$this->pdo->lastInsertId();
        $this->addAdministrator($spaceId, $ownerId, $ownerId);
        // Owners/admins should automatically follow their space to receive updates
        $this->followSpace($ownerId, $spaceId);
        $this->ensureSpaceChat($spaceId, $ownerId, $name);
        return $spaceId;
    }

    public function updateDescription(int $spaceId, ?string $description): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE spaces
             SET description = :description
             WHERE id = :id'
        );
        $stmt->execute([
            ':description' => $description,
            ':id' => $spaceId,
        ]);
    }

    public function listPublic(int $limit = 20, ?int $viewerId = null, int $offset = 0): array
    {
        $limit = max(1, $limit);
        $followSelect = '0 AS is_following';
        $params = [':limit' => $limit, ':offset' => max(0, $offset), ':space_viewer' => $viewerId];
        if ($viewerId !== null) {
            $followSelect = 'EXISTS(SELECT 1 FROM space_followers sf2 WHERE sf2.space_id = s.id AND sf2.user_id = :viewer_id) AS is_following';
            $params[':viewer_id'] = $viewerId;
        }
        $sql = 'SELECT s.*,
                u.username AS owner_username,
                u.display_name AS owner_display_name,
                u.federation_node_id AS owner_node,
                (SELECT COUNT(*) FROM space_followers sf WHERE sf.space_id = s.id) AS followers_count,
                ' . $followSelect . '
            FROM spaces s
            JOIN users u ON u.id = s.owner_id
            WHERE s.visibility = "public" AND s.id IN (' . self::VISIBLE_IDS . ')
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $param => $value) {
            $stmt->bindValue($param, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listForUser(int $userId): array
    {
        $sql = 'SELECT DISTINCT s.*,
                u.username AS owner_username,
                u.display_name AS owner_display_name,
                u.federation_node_id AS owner_node,
                (SELECT COUNT(*) FROM space_followers sf WHERE sf.space_id = s.id) AS followers_count
            FROM spaces s
            JOIN users u ON u.id = s.owner_id
            LEFT JOIN space_administrators sa ON sa.space_id = s.id
            WHERE s.owner_id = :owner_user OR sa.user_id = :admin_user
            ORDER BY s.name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':owner_user' => $userId,
            ':admin_user' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    /** One query for the composer. Never send hidden folder names to the browser. */
    public function postingDestinations(int $viewerId): array
    {
        $allowed = self::VISIBLE_IDS;
        $stmt = $this->pdo->prepare(<<<SQL
            SELECT s.slug, s.name, f.slug AS folder_slug, f.name AS folder_name
            FROM spaces s
            LEFT JOIN space_folders f ON f.space_id = s.id
            WHERE s.id IN ($allowed) AND s.archived = 0
            ORDER BY s.name, f.sort_order, f.name
            SQL);
        $stmt->execute([':space_viewer' => $viewerId]);
        $spaces = [];
        while ($row = $stmt->fetch()) {
            $slug = $row['slug'];
            $spaces[$slug] ??= ['name' => $row['name'], 'folders' => []];
            if ($row['folder_slug'] !== null) {
                $spaces[$slug]['folders'][$row['folder_slug']] = $row['folder_name'];
            }
        }
        return $spaces;
    }

    public function listForSelect(): array
    {
        $stmt = $this->pdo->query(
            'SELECT s.id, s.name, s.slug, s.visibility, s.owner_id,
                    s.archived,
                    s.image_path,
                    owner.username AS owner_username,
                    owner.display_name AS owner_display_name
            FROM spaces s
            JOIN users owner ON owner.id = s.owner_id
            ORDER BY s.name ASC'
        );
        return $stmt->fetchAll();
    }

    public function listFolders(int $spaceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, space_id, slug, name, description, sort_order, created_at, updated_at
             FROM space_folders
             WHERE space_id = :space_id
             ORDER BY sort_order ASC, name ASC'
        );
        $stmt->execute([':space_id' => $spaceId]);
        return $stmt->fetchAll();
    }

    public function findFolderBySlug(int $spaceId, string $slug): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM space_folders WHERE space_id = :space_id AND slug = :slug LIMIT 1'
        );
        $stmt->execute([
            ':space_id' => $spaceId,
            ':slug' => $slug,
        ]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findFolderById(int $folderId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM space_folders WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $folderId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createFolder(int $spaceId, string $name, string $slug, ?string $description = null, ?int $sortOrder = null): int
    {
        $order = $sortOrder ?? $this->nextFolderOrder($spaceId);
        $stmt = $this->pdo->prepare(
            'INSERT INTO space_folders (space_id, name, slug, description, sort_order)
             VALUES (:space_id, :name, :slug, :description, :sort_order)'
        );
        $stmt->execute([
            ':space_id' => $spaceId,
            ':name' => $name,
            ':slug' => $slug,
            ':description' => $description,
            ':sort_order' => $order,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * @param array{name?:string,slug?:string,description?:?string,sort_order?:?int} $attributes
     */
    public function updateFolder(int $folderId, array $attributes): void
    {
        $fields = [];
        $params = [':id' => $folderId];

        if (array_key_exists('name', $attributes)) {
            $fields[] = 'name = :name';
            $params[':name'] = $attributes['name'];
        }
        if (array_key_exists('slug', $attributes)) {
            $fields[] = 'slug = :slug';
            $params[':slug'] = $attributes['slug'];
        }
        if (array_key_exists('description', $attributes)) {
            $fields[] = 'description = :description';
            $params[':description'] = $attributes['description'];
        }
        if (array_key_exists('sort_order', $attributes) && $attributes['sort_order'] !== null) {
            $fields[] = 'sort_order = :sort_order';
            $params[':sort_order'] = (int)$attributes['sort_order'];
        }

        if (empty($fields)) {
            return;
        }

        $sql = 'UPDATE space_folders SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function deleteFolder(int $folderId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM space_folders WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $folderId]);
    }

    public function search(string $query, int $limit = 10, ?int $viewerId = null): array
    {
        $sql = 'SELECT s.id, s.owner_id, s.name, s.slug, s.description, s.image_path, s.created_at,
                s.archived, s.visibility, u.username AS owner_username, u.display_name AS owner_display_name,
                u.federation_node_id AS owner_node,
                (SELECT COUNT(*) FROM space_followers sf WHERE sf.space_id = s.id) AS followers_count,
                EXISTS(SELECT 1 FROM space_followers sf WHERE sf.space_id = s.id AND sf.user_id = :follower) AS is_following
            FROM spaces s JOIN users u ON u.id = s.owner_id
            WHERE s.id IN (' . self::VISIBLE_IDS . ') AND ' . self::SEARCHABLE . '
              AND (s.name LIKE :name ESCAPE "!" OR s.slug LIKE :slug ESCAPE "!" OR s.description LIKE :description ESCAPE "!")
            ORDER BY s.name = :exact DESC, s.name LIKE :prefix ESCAPE "!" DESC, s.name, s.id LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach (['name', 'slug', 'description', 'exact', 'prefix'] as $key) {
            $value = match ($key) {
                'exact', 'name_exact' => $query,
                default => NetworkSearch::pattern($query, $key === 'prefix'),
            };
            $stmt->bindValue(':' . $key, $value);
        }
        $type = $viewerId === null ? PDO::PARAM_NULL : PDO::PARAM_INT;
        $stmt->bindValue(':follower', $viewerId, $type);
        $stmt->bindValue(':space_viewer', $viewerId, $type);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public const SEARCHABLE = <<<'SQL'
        NOT EXISTS (SELECT 1 FROM instance_bans sb WHERE sb.space_id = s.id
            AND (sb.expires_at IS NULL OR sb.expires_at > UTC_TIMESTAMP()))
        SQL;

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*,
                u.username AS owner_username,
                u.display_name AS owner_display_name,
                u.federation_node_id AS owner_node,
                (SELECT COUNT(*) FROM space_followers sf WHERE sf.space_id = s.id) AS followers_count
            FROM spaces s
            JOIN users u ON u.id = s.owner_id
            WHERE s.slug = :slug
            LIMIT 1'
        );
        $stmt->execute([':slug' => $slug]);
        $space = $stmt->fetch();
        return $space ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*,
                u.username AS owner_username,
                u.display_name AS owner_display_name,
                u.federation_node_id AS owner_node,
                (SELECT COUNT(*) FROM space_followers sf WHERE sf.space_id = s.id) AS followers_count
            FROM spaces s
            JOIN users u ON u.id = s.owner_id
            WHERE s.id = :id
            LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $space = $stmt->fetch();
        return $space ?: null;
    }

    public function userOwnsSpace(int $userId, int $spaceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM spaces WHERE id = :id AND owner_id = :owner LIMIT 1');
        $stmt->execute([
            ':id' => $spaceId,
            ':owner' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function findOrCreateRemoteSpace(string $domain, string $remoteSlug, string $name, int $ownerId, ?string $description = null): array
    {
        $localSlug = 'remote-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($domain)) . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($remoteSlug));
        if (strlen($localSlug) > 60) {
            $localSlug = substr($localSlug, 0, 45) . '-' . substr(hash('sha256', $domain . '|' . $remoteSlug), 0, 14);
        }
        $existing = $this->findBySlug($localSlug);
        if ($existing) {
            if ($existing['owner_node'] !== $domain || $existing['visibility'] !== 'public' || $existing['archived']) {
                throw new \RuntimeException('Remote space is unavailable.');
            }
            return $existing;
        }

        $spaceId = $this->create($ownerId, mb_substr($name, 0, 147 - strlen($domain)) . ' @ ' . $domain, $localSlug, $description);
        $stmt = $this->pdo->prepare('UPDATE spaces SET visibility = "public" WHERE id = :id');
        $stmt->execute([':id' => $spaceId]);
        return $this->findBySlug($localSlug);
    }

    public function listAdministrators(int $spaceId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT u.id, u.username, u.display_name FROM space_administrators sa
                JOIN users u ON u.id = sa.user_id
                WHERE sa.space_id = :space_id ORDER BY u.display_name ASC'
            );
            $stmt->execute([':space_id' => $spaceId]);
            $admins = $stmt->fetchAll();
        } catch (PDOException $exception) {
            if ($this->isMissingTable($exception, 'space_administrators')) {
                $owner = $this->getSpaceOwnerDetails($spaceId);
                return $owner ? [$owner] : [];
            }
            throw $exception;
        }

        $owner = $this->getSpaceOwnerDetails($spaceId);
        if ($owner && !in_array((int)$owner['id'], array_map(static fn ($row) => (int)$row['id'], $admins), true)) {
            $admins[] = $owner;
        }

        $normalizeName = static function (array $row): string {
            $name = $row['display_name'] ?? $row['username'] ?? '';
            if (!is_string($name)) {
                return '';
            }
            return strtolower($name);
        };

        usort($admins, static function ($a, $b) use ($normalizeName): int {
            $normalizedA = $normalizeName((array)$a);
            $normalizedB = $normalizeName((array)$b);
            return $normalizedA <=> $normalizedB;
        });
        return $admins;
    }

    public function getAdministratorIds(int $spaceId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT user_id FROM space_administrators WHERE space_id = :space_id');
            $stmt->execute([':space_id' => $spaceId]);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (PDOException $exception) {
            if ($this->isMissingTable($exception, 'space_administrators')) {
                return [];
            }
            throw $exception;
        }
    }

    public function userIsAdministrator(int $userId, int $spaceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM spaces WHERE id = :space_id AND owner_id = :user_id LIMIT 1');
        $stmt->execute([
            ':space_id' => $spaceId,
            ':user_id' => $userId,
        ]);
        if ($stmt->fetchColumn()) {
            return true;
        }

        try {
            $stmt = $this->pdo->prepare('SELECT 1 FROM space_administrators WHERE space_id = :space_id AND user_id = :user_id LIMIT 1');
            $stmt->execute([
                ':space_id' => $spaceId,
                ':user_id' => $userId,
            ]);
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $exception) {
            if ($this->isMissingTable($exception, 'space_administrators')) {
                return false;
            }
            throw $exception;
        }
    }

    public function syncAdministrators(int $spaceId, array $userIds, int $actingUserId): void
    {
        $userIds = array_unique(array_map('intval', $userIds));
        $ownerId = $this->getSpaceOwnerId($spaceId);
        if ($ownerId !== null && !in_array($ownerId, $userIds, true)) {
            $userIds[] = $ownerId;
        }

        $existing = $this->getAdministratorIds($spaceId);
        sort($existing);
        sort($userIds);

        $toAdd = array_diff($userIds, $existing);
        $toRemove = array_diff($existing, $userIds);

        $this->pdo->beginTransaction();
        try {
            if (!empty($toAdd)) {
                $stmt = $this->pdo->prepare('INSERT INTO space_administrators (space_id, user_id, assigned_by) VALUES (:space_id, :user_id, :assigned_by)');
                foreach ($toAdd as $userId) {
                    if ($this->userIsBanned($userId, $spaceId)) {
                        continue;
                    }
                    $stmt->execute([
                        ':space_id' => $spaceId,
                        ':user_id' => $userId,
                        ':assigned_by' => $actingUserId,
                    ]);
                }
            }

            if (!empty($toRemove)) {
                $placeholders = implode(',', array_fill(0, count($toRemove), '?'));
                $sql = "DELETE FROM space_administrators WHERE space_id = ? AND user_id IN ($placeholders)";
                $stmt = $this->pdo->prepare($sql);
                $stmt->bindValue(1, $spaceId, PDO::PARAM_INT);
                $index = 2;
                foreach ($toRemove as $userId) {
                    $stmt->bindValue($index, $userId, PDO::PARAM_INT);
                    $index++;
                }
                $stmt->execute();
            }

            $this->pdo->commit();
        } catch (PDOException $exception) {
            $this->pdo->rollBack();
            if ($this->isMissingTable($exception, 'space_administrators')) {
                return;
            }
            throw $exception;
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    private function addAdministrator(int $spaceId, int $userId, ?int $assignedBy = null): void
    {
        try {
            $stmt = $this->pdo->prepare('INSERT IGNORE INTO space_administrators (space_id, user_id, assigned_by) VALUES (:space_id, :user_id, :assigned_by)');
            $stmt->execute([
                ':space_id' => $spaceId,
                ':user_id' => $userId,
                ':assigned_by' => $assignedBy,
            ]);
        } catch (PDOException $exception) {
            if (!$this->isMissingTable($exception, 'space_administrators')) {
                throw $exception;
            }
        }
    }

    private function getSpaceOwnerId(int $spaceId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT owner_id FROM spaces WHERE id = :space_id LIMIT 1');
        $stmt->execute([':space_id' => $spaceId]);
        $ownerId = $stmt->fetchColumn();
        return $ownerId !== false ? (int)$ownerId : null;
    }

    private function getSpaceOwnerDetails(int $spaceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.username, u.display_name FROM spaces s
            JOIN users u ON u.id = s.owner_id
            WHERE s.id = :space_id LIMIT 1'
        );
        $stmt->execute([':space_id' => $spaceId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function removeParticipant(int $spaceId, int $userId): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM space_administrators WHERE space_id = :space AND user_id = :user');
            $stmt->execute([
                ':space' => $spaceId,
                ':user' => $userId,
            ]);
        } catch (PDOException $exception) {
            if (!$this->isMissingTable($exception, 'space_administrators')) {
                throw $exception;
            }
        }
    }

    public function userFollowsSpace(int $userId, int $spaceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM space_followers WHERE space_id = :space AND user_id = :user LIMIT 1');
        $stmt->execute([
            ':space' => $spaceId,
            ':user' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function followSpace(int $userId, int $spaceId): void
    {
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO space_followers (space_id, user_id) VALUES (:space, :user)');
        $stmt->execute([
            ':space' => $spaceId,
            ':user' => $userId,
        ]);

        $chatId = $this->ensureSpaceChat($spaceId);
        if ($chatId !== null) {
            $this->addUserToChat($chatId, $userId, $userId);
        }
    }

    public function unfollowSpace(int $userId, int $spaceId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM space_followers WHERE space_id = :space AND user_id = :user');
        $stmt->execute([
            ':space' => $spaceId,
            ':user' => $userId,
        ]);

        $chatId = $this->findChatIdForSpace($spaceId);
        if ($chatId !== null) {
            $this->removeUserFromChat($chatId, $userId);
        }
    }

    public function blockSpace(int $userId, int $spaceId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO space_blocks (user_id, space_id) VALUES (:user, :space)
            ON DUPLICATE KEY UPDATE created_at = created_at'
        );
        $stmt->execute([
            ':user' => $userId,
            ':space' => $spaceId,
        ]);
        $this->unfollowSpace($userId, $spaceId);
    }

    public function unblockSpace(int $userId, int $spaceId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM space_blocks WHERE user_id = :user AND space_id = :space');
        $stmt->execute([
            ':user' => $userId,
            ':space' => $spaceId,
        ]);
    }

    public function userHasBlockedSpace(int $userId, int $spaceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM space_blocks WHERE user_id = :user AND space_id = :space LIMIT 1');
        $stmt->execute([
            ':user' => $userId,
            ':space' => $spaceId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function countFollowers(int $spaceId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM space_followers WHERE space_id = :space');
        $stmt->execute([':space' => $spaceId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public function countFollowedSpaces(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM space_followers WHERE user_id = :user');
        $stmt->execute([':user' => $userId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public function listMembers(int $spaceId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT u.id, u.username, u.display_name, sf.created_at
                FROM space_followers sf
                JOIN users u ON u.id = sf.user_id
                WHERE sf.space_id = :space_id
                ORDER BY u.display_name ASC'
            );
            $stmt->execute([':space_id' => $spaceId]);
            return $stmt->fetchAll();
        } catch (PDOException $exception) {
            if ($this->isMissingColumn($exception, 'created_at', 'sf')) {
                $stmt = $this->pdo->prepare(
                    'SELECT u.id, u.username, u.display_name, NULL AS created_at
                    FROM space_followers sf
                    JOIN users u ON u.id = sf.user_id
                    WHERE sf.space_id = :space_id
                    ORDER BY u.display_name ASC'
                );
                $stmt->execute([':space_id' => $spaceId]);
                return $stmt->fetchAll();
            }
            throw $exception;
        }
    }

    public function listBlockedSpaces(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.name, s.slug, s.visibility, s.image_path, sb.created_at,
                    owner.username AS owner_username,
                    owner.display_name AS owner_display_name
            FROM space_blocks sb
            JOIN spaces s ON s.id = sb.space_id
            JOIN users owner ON owner.id = s.owner_id
            WHERE sb.user_id = :user
            ORDER BY sb.created_at DESC'
        );
        $stmt->execute([':user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listBlockedSpaceIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT space_id FROM space_blocks WHERE user_id = :user');
        $stmt->execute([':user' => $userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function userIsBanned(int $userId, int $spaceId): bool
    {
        $sql = 'SELECT 1 FROM space_bans WHERE space_id = :space AND user_id = :user LIMIT 1';
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':space' => $spaceId,
                ':user' => $userId,
            ]);
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $exception) {
            if ($this->isMissingTable($exception, 'space_bans')) {
                return false;
            }
            if ($this->isMissingColumn($exception, 'space_id')) {
                $stmt = $this->pdo->prepare(
                    'SELECT 1 FROM space_bans WHERE user_id = :user AND space_id = :space LIMIT 1'
                );
                $stmt->execute([
                    ':space' => $spaceId,
                    ':user' => $userId,
                ]);
                return (bool)$stmt->fetchColumn();
            }
            throw $exception;
        }
    }

    public function banUser(int $spaceId, int $userId, int $actorId, ?string $reason = null): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO space_bans (space_id, user_id, banned_by, reason) VALUES (:space, :user, :actor, :reason)
                ON DUPLICATE KEY UPDATE banned_by = VALUES(banned_by), reason = VALUES(reason), created_at = CURRENT_TIMESTAMP'
            );
            $stmt->execute([
                ':space' => $spaceId,
                ':user' => $userId,
                ':actor' => $actorId,
                ':reason' => $reason,
            ]);
        } catch (PDOException $exception) {
            if (!$this->isMissingTable($exception, 'space_bans')) {
                throw $exception;
            }
        }

        $this->unfollowSpace($userId, $spaceId);
        $this->removeParticipant($spaceId, $userId);
    }

    public function liftBan(int $spaceId, int $userId): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM space_bans WHERE space_id = :space AND user_id = :user');
            $stmt->execute([
                ':space' => $spaceId,
                ':user' => $userId,
            ]);
        } catch (PDOException $exception) {
            if (!$this->isMissingTable($exception, 'space_bans')) {
                throw $exception;
            }
        }
    }

    public function listBannedUsers(int $spaceId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT sb.user_id, sb.reason, sb.created_at, u.username, u.display_name
                FROM space_bans sb
                JOIN users u ON u.id = sb.user_id
                WHERE sb.space_id = :space
                ORDER BY sb.created_at DESC'
            );
            $stmt->execute([':space' => $spaceId]);
            return $stmt->fetchAll();
        } catch (PDOException $exception) {
            if ($this->isMissingTable($exception, 'space_bans')) {
                return [];
            }
            if ($this->isMissingColumn($exception, 'reason', 'sb') || $this->isMissingColumn($exception, 'created_at', 'sb')) {
                $stmt = $this->pdo->prepare(
                    'SELECT sb.user_id, NULL AS reason, NULL AS created_at, u.username, u.display_name
                    FROM space_bans sb
                    JOIN users u ON u.id = sb.user_id
                    WHERE sb.space_id = :space
                    ORDER BY u.display_name ASC'
                );
                $stmt->execute([':space' => $spaceId]);
                return $stmt->fetchAll();
            }
            throw $exception;
        }
    }

    public function deleteById(int $spaceId): void
    {
        AttachmentCleanup::deleting($this->pdo, function (AttachmentCleanup $files) use ($spaceId): void {
            $files->space($spaceId);
            $this->pdo->prepare('DELETE FROM posts WHERE space_id = ?')->execute([$spaceId]);
            $this->pdo->prepare('DELETE FROM spaces WHERE id = ?')->execute([$spaceId]);
        });
    }

    public function setArchived(int $spaceId, bool $archived): void
    {
        $archivedValue = $archived ? 1 : 0;
        $archivedAt = $archived ? DateTimes::storageString(DateTimes::nowUtc()) : null;

        $stmt = $this->pdo->prepare(
            'UPDATE spaces
             SET archived = :archived, archived_at = :archived_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':archived' => $archivedValue,
            ':archived_at' => $archivedAt,
            ':id' => $spaceId,
        ]);
    }

    private function nextFolderOrder(int $spaceId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM space_folders WHERE space_id = :space_id');
        $stmt->execute([':space_id' => $spaceId]);
        $max = $stmt->fetchColumn();
        return ((int)$max) + 10;
    }

    public function ensureSpaceChat(int $spaceId, ?int $ownerId = null, ?string $spaceName = null): ?int
    {
        $existing = $this->findChatIdForSpace($spaceId);
        if ($existing !== null) {
            return $existing;
        }

        $space = $this->loadSpaceBasics($spaceId, $ownerId, $spaceName);
        if ($space === null) {
            return null;
        }

        try {
            $title = $this->formatSpaceChatTitle($space['name']);
            $chatId = $this->chatRepository()->create($space['owner_id'], $title, $spaceId);
            $this->bootstrapChatParticipants($chatId, $spaceId, $space['owner_id']);
            return $chatId;
        } catch (PDOException $exception) {
            if ((int)$exception->getCode() === 23000) {
                $conflict = $this->findChatIdForSpace($spaceId);
                if ($conflict !== null) {
                    return $conflict;
                }
            }
            throw $exception;
        }
    }

    private function chatRepository(): ChatRepository
    {
        if ($this->chatRepository === null) {
            $this->chatRepository = new ChatRepository($this->pdo);
        }
        return $this->chatRepository;
    }

    private function findChatIdForSpace(int $spaceId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM chats WHERE space_id = :space LIMIT 1');
        $stmt->execute([':space' => $spaceId]);
        $chatId = $stmt->fetchColumn();
        return $chatId !== false ? (int)$chatId : null;
    }

    /**
     * @return array{id:int,owner_id:int,name:string}|null
     */
    private function loadSpaceBasics(int $spaceId, ?int $ownerId, ?string $spaceName): ?array
    {
        if ($ownerId !== null && $spaceName !== null) {
            return [
                'id' => $spaceId,
                'owner_id' => $ownerId,
                'name' => $spaceName,
            ];
        }

        $stmt = $this->pdo->prepare('SELECT id, owner_id, name FROM spaces WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $spaceId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return [
            'id' => (int)$row['id'],
            'owner_id' => (int)$row['owner_id'],
            'name' => (string)$row['name'],
        ];
    }

    private function bootstrapChatParticipants(int $chatId, int $spaceId, int $ownerId): void
    {
        $this->addUserToChat($chatId, $ownerId, $ownerId);
        $stmt = $this->pdo->prepare('SELECT user_id FROM space_followers WHERE space_id = :space');
        $stmt->execute([':space' => $spaceId]);
        while (($userId = $stmt->fetchColumn()) !== false) {
            $userId = (int)$userId;
            if ($userId > 0) {
                $this->addUserToChat($chatId, $userId, $ownerId);
            }
        }
    }

    private function addUserToChat(int $chatId, int $userId, int $addedBy): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO chat_participants (chat_id, user_id, added_by)
            VALUES (:chat, :user, :added)
            ON DUPLICATE KEY UPDATE added_by = VALUES(added_by)'
        );
        $stmt->execute([
            ':chat' => $chatId,
            ':user' => $userId,
            ':added' => $addedBy,
        ]);
    }

    private function removeUserFromChat(int $chatId, int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM chat_participants WHERE chat_id = :chat AND user_id = :user');
        $stmt->execute([
            ':chat' => $chatId,
            ':user' => $userId,
        ]);

        $stmt = $this->pdo->prepare('DELETE FROM chat_reads WHERE chat_id = :chat AND user_id = :user');
        $stmt->execute([
            ':chat' => $chatId,
            ':user' => $userId,
        ]);
    }

    private function formatSpaceChatTitle(string $spaceName): string
    {
        $base = trim($spaceName) !== '' ? trim($spaceName) : 'Space';
        $title = $base . ' community chat';
        if (mb_strlen($title) > 150) {
            $title = mb_substr($title, 0, 147) . '...';
        }
        return $title;
    }

    private function isMissingTable(PDOException $exception, string $tableName): bool
    {
        if ($exception->getCode() === '42S02') {
            return true;
        }

        $message = strtolower($exception->getMessage());
        $needle = strtolower($tableName);

        if (!str_contains($message, $needle)) {
            return false;
        }

        return str_contains($message, 'does not exist')
            || str_contains($message, "doesn't exist")
            || str_contains($message, 'unknown table');
    }

    private function isMissingColumn(PDOException $exception, string $column, ?string $tableAlias = null): bool
    {
        if ($exception->getCode() !== '42S22') {
            return false;
        }

        $message = strtolower($exception->getMessage());
        $column = strtolower($column);

        if ($tableAlias !== null) {
            $tableAlias = strtolower($tableAlias);
            if (str_contains($message, $tableAlias . '.' . $column)) {
                return true;
            }
        }

        return str_contains($message, $column) && str_contains($message, 'unknown column');
    }
}
