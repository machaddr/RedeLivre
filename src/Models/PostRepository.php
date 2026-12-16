<?php

namespace RedeLivre\Models;

use PDO;
use RedeLivre\Support\NetworkSearch;
use RedeLivre\Documents\AttachmentCleanup;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\QuoteSnapshots;

final class PostRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{id:int,public_id:string}
     */
    public function create(int $userId, ?int $spaceId, string $title, string $body, string $visibility = 'public', ?string $imagePath = null, ?int $folderId = null, ?int $quotedPostId = null, ?array $quoteSnapshot = null): array
    {
        $publicId = $this->generatePublicId();
        $now = DateTimes::storageString(DateTimes::nowUtc());
        $stmt = $this->pdo->prepare('INSERT INTO posts (public_id, user_id, space_id, folder_id, quoted_post_id, quote_snapshot, title, body, visibility, image_path, published_at) VALUES (:public_id, :user_id, :space_id, :folder_id, :quoted_post_id, :quote_snapshot, :title, :body, :visibility, :image_path, :published_at)');
        $stmt->execute([
            ':public_id' => $publicId,
            ':user_id' => $userId,
            ':space_id' => $spaceId,
            ':folder_id' => $folderId,
            ':quoted_post_id' => $quotedPostId,
            ':quote_snapshot' => $this->encodeQuoteSnapshot($quoteSnapshot),
            ':title' => $title,
            ':body' => $body,
            ':visibility' => $visibility,
            ':image_path' => $imagePath,
            ':published_at' => $now,
        ]);
        return [
            'id' => (int)$this->pdo->lastInsertId(),
            'public_id' => $publicId,
        ];
    }

    public function assignFederatedId(int $postId, string $nodeId): void
    {
        $federatedId = 'post|' . $nodeId . '|' . $postId;
        $stmt = $this->pdo->prepare('UPDATE posts SET federated_id = :federated_id, federated_source = :source WHERE id = :id');
        $stmt->execute([
            ':federated_id' => $federatedId,
            ':source' => $nodeId,
            ':id' => $postId,
        ]);
    }

    public function updateContent(int $postId, string $title, string $body, string $visibility): void
    {
        $stmt = $this->pdo->prepare('UPDATE posts SET title = :title, body = :body, visibility = :visibility WHERE id = :id');
        $stmt->execute([
            ':title' => $title,
            ':body' => $body,
            ':visibility' => $visibility,
            ':id' => $postId,
        ]);
    }

    public function listRecent(int $limit = 20): array
    {
        $sql = 'SELECT p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
            s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
            f.name AS folder_name, f.slug AS folder_slug,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.visibility = "public"
            ORDER BY p.published_at DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return $this->attachQuoteData($rows);
    }

    public function listFollowedFeed(int $userId, int $limit = 25): array
    {
        $limit = max(1, $limit);
        $sql = 'SELECT
                p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
                s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
                f.name AS folder_name, f.slug AS folder_slug,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count,
                feed.follow_source,
                feed.feed_event_type,
                feed.feed_event_at,
                feed.boost_user_id,
                booster.username AS boost_username,
                booster.display_name AS boost_display_name,
                booster.profile_image_path AS boost_profile_image_path,
                pb.id AS boost_id,
                pb.snapshot AS boost_snapshot,
                pb.source_post_id AS boost_source_post_id,
                pb.source_public_id AS boost_source_public_id,
                pb.snapshot_refreshed_at,
                pb.source_deleted_at
            FROM (
                SELECT *
                FROM (
                    SELECT p.id AS post_id,
                        NULL AS boost_id,
                        NULL AS boost_user_id,
                        "user" AS follow_source,
                        "post" AS feed_event_type,
                        p.published_at AS feed_event_at
                    FROM posts p
                    WHERE p.visibility = "public"
                      AND EXISTS (
                            SELECT 1 FROM user_follows uf
                            WHERE uf.followed_user_id = p.user_id
                              AND uf.follower_id = :viewer_follow
                        )
                    UNION ALL
                    SELECT pb.post_id AS post_id,
                        pb.id AS boost_id,
                        pb.user_id AS boost_user_id,
                        "boost" AS follow_source,
                        "boost" AS feed_event_type,
                        pb.created_at AS feed_event_at
                    FROM post_boosts pb
                    WHERE (pb.source_deleted_at IS NOT NULL OR EXISTS (
                            SELECT 1 FROM posts p2 WHERE p2.id = pb.post_id AND p2.visibility = "public"
                        ))
                      AND pb.user_id IN (
                            SELECT uf.followed_user_id FROM user_follows uf WHERE uf.follower_id = :viewer_boost_follow
                        )
                ) feed_source
                ORDER BY feed_source.feed_event_at DESC
                LIMIT :limit
            ) feed
            LEFT JOIN posts p ON p.id = feed.post_id
            LEFT JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            LEFT JOIN post_boosts pb ON pb.id = feed.boost_id
            LEFT JOIN users booster ON booster.id = feed.boost_user_id
            ORDER BY feed.feed_event_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':viewer_follow', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':viewer_boost_follow', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        $rows = $this->attachQuoteData($rows);
        return $this->applyBoostSnapshotFallback($rows);
    }

    public function listFollowedSpacesFeed(int $userId, int $limit = 25): array
    {
        $limit = max(1, $limit);
        $sql = 'SELECT p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
                s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
                f.name AS folder_name, f.slug AS folder_slug,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count,
                "space" AS follow_source,
                "post" AS feed_event_type,
                p.published_at AS feed_event_at,
                NULL AS boost_user_id,
                NULL AS boost_username,
                NULL AS boost_display_name,
                NULL AS boost_profile_image_path,
                NULL AS boost_id,
                NULL AS boost_snapshot,
                NULL AS boost_source_post_id,
                NULL AS boost_source_public_id,
                NULL AS snapshot_refreshed_at,
                NULL AS source_deleted_at
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.visibility = "public"
              AND p.space_id IS NOT NULL
              AND EXISTS (
                    SELECT 1 FROM space_followers sf
                    WHERE sf.space_id = p.space_id
                      AND sf.user_id = :viewer
                )
            ORDER BY p.published_at DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':viewer', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return $this->attachQuoteData($rows);
    }

    public function listForFederation(?string $since = null, int $limit = 50): array
    {
        $sql = 'SELECT p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
            s.name AS space_name, s.slug AS space_slug, f.slug AS folder_slug,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.visibility = "public" AND p.is_remote = 0
                AND (p.space_id IS NULL OR s.visibility = "public")
                AND NOT EXISTS (SELECT 1 FROM instance_bans b WHERE (b.user_id = u.id OR b.space_id = s.id)
                    AND (b.expires_at IS NULL OR b.expires_at > UTC_TIMESTAMP()))
                AND u.is_active = 1 AND u.is_blocked = 0';
        $params = [];
        if ($since) {
            $sql .= ' AND p.published_at > :since';
            $params[':since'] = $since;
        }
        $sql .= ' ORDER BY p.published_at DESC LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return $this->attachQuoteData($rows);
    }

    /**
     * @param array<int, array<string, mixed>> $posts
     * @return array<int, array<string, mixed>>
     */
    public function quotedPostSummaries(array $posts): array
    {
        $quoteIds = [];
        foreach ($posts as $post) {
            $quoted = isset($post['quoted_post_id']) ? (int)$post['quoted_post_id'] : 0;
            if ($quoted > 0) {
                $quoteIds[] = $quoted;
            }
        }
        $quoteIds = array_values(array_unique(array_filter($quoteIds)));
        if (empty($quoteIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($quoteIds), '?'));
        $sql = 'SELECT p.id, p.public_id, p.user_id, p.space_id, p.title, p.body, p.image_path, p.published_at,
                u.username, u.display_name, u.profile_image_path,
                s.slug AS space_slug, s.name AS space_name
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            WHERE p.id IN (' . $placeholders . ')';
        $stmt = $this->pdo->prepare($sql);
        foreach ($quoteIds as $index => $id) {
            $stmt->bindValue($index + 1, $id, PDO::PARAM_INT);
        }
        $stmt->execute();
        $summaries = [];
        while ($row = $stmt->fetch()) {
            $id = (int)$row['id'];
            $summaries[$id] = [
                'id' => $id,
                'user_id' => (int)$row['user_id'],
                'public_id' => $row['public_id'],
                'title' => $row['title'],
                'body' => $row['body'],
                'image_path' => $row['image_path'],
                'published_at' => $row['published_at'],
                'username' => $row['username'],
                'display_name' => $row['display_name'],
                'profile_image_path' => $row['profile_image_path'],
                'space_slug' => $row['space_slug'],
                'space_name' => $row['space_name'],
                'media' => [],
            ];
        }

        if (!empty($summaries)) {
            $mediaRepo = new PostMediaRepository($this->pdo);
            $mediaByPost = $mediaRepo->listForPosts(array_keys($summaries));
            foreach ($mediaByPost as $postId => $mediaItems) {
                if (isset($summaries[$postId])) {
                    $summaries[$postId]['media'] = $mediaItems;
                }
            }
        }

        return $summaries;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function applyBoostSnapshotFallback(array $rows): array
    {
        foreach ($rows as &$row) {
            if (($row['feed_event_type'] ?? '') !== 'boost') {
                continue;
            }
            $postExists = !empty($row['id']);
            if ($postExists) {
                continue;
            }
            $snapshot = QuoteSnapshots::decode($row['boost_snapshot'] ?? null);
            if (!$snapshot) {
                continue;
            }
            $row['source_deleted'] = true;
            $row['id'] = isset($row['boost_source_post_id']) ? (int)$row['boost_source_post_id'] : ($snapshot['id'] ?? null);
            $row['public_id'] = $row['boost_source_public_id'] ?? ($snapshot['public_id'] ?? $row['public_id'] ?? null);
            $row['title'] = $snapshot['title'] ?? ($row['title'] ?? '[deleted post]');
            $row['body'] = $snapshot['body'] ?? ($row['body'] ?? '');
            $row['image_path'] = $snapshot['image_path'] ?? ($row['image_path'] ?? null);
            if (!empty($snapshot['media'])) {
                $row['media'] = $snapshot['media'];
            }
            $row['username'] = $snapshot['username'] ?? ($row['username'] ?? null);
            $row['display_name'] = $snapshot['display_name'] ?? ($row['display_name'] ?? null);
            $row['profile_image_path'] = $snapshot['profile_image_path'] ?? ($row['profile_image_path'] ?? null);
            $row['published_at'] = $snapshot['published_at'] ?? ($row['feed_event_at'] ?? null);
            $row['space_slug'] = $snapshot['space_slug'] ?? ($row['space_slug'] ?? null);
            $row['space_name'] = $snapshot['space_name'] ?? ($row['space_name'] ?? null);
            if (!isset($row['comments_count'])) {
                $row['comments_count'] = 0;
            }
            $row['boost_snapshot'] = $snapshot;
        }
        unset($row);
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $posts
     * @return array<int, array<string, mixed>>
     */
    public function attachQuoteData(array $posts): array
    {
        $summaries = $this->quotedPostSummaries($posts);

        foreach ($posts as &$post) {
            $snapshot = QuoteSnapshots::decode($post['quote_snapshot'] ?? null);
            $post['quote_snapshot'] = $snapshot;
            $quoteId = isset($post['quoted_post_id']) ? (int)$post['quoted_post_id'] : 0;
            if ($quoteId > 0 && isset($summaries[$quoteId])) {
                $post['quoted_post'] = $summaries[$quoteId];
                continue;
            }
            if ($snapshot) {
                $snapshot['is_snapshot'] = true;
                $post['quoted_post'] = $snapshot;
            }
        }
        unset($post);

        return $posts;
    }

    public function listBySpace(int $spaceId, int $limit = 50, ?int $folderId = null): array
    {
        $sql = 'SELECT p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
            s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
            f.name AS folder_name, f.slug AS folder_slug,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.space_id = :space AND p.visibility = "public"';
        if ($folderId !== null) {
            $sql .= ' AND p.folder_id = :folder';
        }
        $sql .= ' ORDER BY p.published_at DESC LIMIT :limit';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':space', $spaceId, PDO::PARAM_INT);
        if ($folderId !== null) {
            $stmt->bindValue(':folder', $folderId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return $this->attachQuoteData($rows);
    }

    public function listByUser(int $userId, int $limit = 20, ?int $viewerId = null, int $offset = 0): array
    {
        $sql = 'SELECT COUNT(*) OVER () AS profile_post_count, p.*, s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
            u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
            f.name AS folder_name, f.slug AS folder_slug,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.user_id = :user AND (p.visibility = "public" OR p.user_id = :author_viewer)
              AND (p.space_id IS NULL OR p.space_id IN (' . SpaceRepository::VISIBLE_IDS . '))
              AND p.published_at <= UTC_TIMESTAMP()
            ORDER BY p.published_at DESC, p.id DESC
            LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':author_viewer', $viewerId, $viewerId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':space_viewer', $viewerId, $viewerId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return $this->attachQuoteData($rows);
    }

    public function findById(int $id): ?array
    {
        $sql = 'SELECT p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
            s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
            f.name AS folder_name, f.slug AS folder_slug,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.id = :id LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $post = $stmt->fetch();
        if (!$post) {
            return null;
        }
        $hydrated = $this->attachQuoteData([$post]);
        return $hydrated[0] ?? $post;
    }

    public function findByPublicId(string $publicId): ?array
    {
        $sql = 'SELECT p.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
            s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
            f.name AS folder_name, f.slug AS folder_slug,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.public_id = :public_id LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':public_id' => $publicId]);
        $post = $stmt->fetch();
        if (!$post) {
            return null;
        }
        $hydrated = $this->attachQuoteData([$post]);
        return $hydrated[0] ?? $post;
    }

    public function findByFederatedId(string $federatedId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM posts WHERE federated_id = :federated_id LIMIT 1');
        $stmt->execute([':federated_id' => $federatedId]);
        $post = $stmt->fetch();
        return $post ?: null;
    }

    /**
     * @return array<int,array{id:int,quote_snapshot:mixed}>
     */
    public function listQuoteDependents(int $sourcePostId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, quote_snapshot FROM posts WHERE quoted_post_id = :source');
        $stmt->execute([':source' => $sourcePostId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows ?: [];
    }

    public function updateQuoteSnapshot(int $postId, ?array $snapshot): void
    {
        $stmt = $this->pdo->prepare('UPDATE posts SET quote_snapshot = :snapshot WHERE id = :id');
        $stmt->execute([
            ':snapshot' => $this->encodeQuoteSnapshot($snapshot),
            ':id' => $postId,
        ]);
    }

    public function upsertRemotePost(string $federatedId, int $userId, ?int $spaceId, string $title, string $body, string $publishedAt, string $sourceDomain): int
    {
        $existing = $this->findByFederatedId($federatedId);
        if ($existing) {
            if (!$existing['is_remote'] || $existing['federated_source'] !== $sourceDomain
                || (int)$existing['user_id'] !== $userId) {
                throw new \RuntimeException('Post author does not match the stored origin.');
            }
            if ($existing['title'] === $title && $existing['body'] === $body) return (int)$existing['id'];
            $stmt = $this->pdo->prepare('UPDATE posts SET title = :title, body = :body, updated_at = NOW() WHERE id = :id');
            $stmt->execute([
                ':title' => $title,
                ':body' => $body,
                ':id' => $existing['id'],
            ]);
            return (int)$existing['id'];
        }

        $stmt = $this->pdo->prepare('INSERT INTO posts (public_id, user_id, space_id, federated_id, federated_source, title, body, visibility, is_remote, published_at) VALUES (:public_id, :user_id, :space_id, :federated_id, :federated_source, :title, :body, :visibility, 1, :published_at)');
        $stmt->execute([
            ':public_id' => $this->generatePublicId(),
            ':user_id' => $userId,
            ':space_id' => $spaceId,
            ':federated_id' => $federatedId,
            ':federated_source' => $sourceDomain,
            ':title' => $title,
            ':body' => $body,
            ':visibility' => 'public',
            ':published_at' => $publishedAt,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function setReaction(int $postId, int $userId, string $reaction): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO likes (user_id, post_id, reaction) VALUES (:user_id, :post_id, :reaction)
            ON DUPLICATE KEY UPDATE reaction = VALUES(reaction), created_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':post_id' => $postId,
            ':reaction' => $reaction,
        ]);
    }

    public function removeReaction(int $postId, int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM likes WHERE user_id = :user_id AND post_id = :post_id');
        $stmt->execute([
            ':user_id' => $userId,
            ':post_id' => $postId,
        ]);
    }

    public function createBoost(int $postId, int $userId, ?array $snapshot, string $publicId): void
    {
        $this->purgeBoostSnapshot($postId, $userId);
        $stmt = $this->pdo->prepare(
            'INSERT INTO post_boosts (post_id, source_post_id, source_public_id, user_id, snapshot, snapshot_refreshed_at)
            VALUES (:post_id, :source_post_id, :source_public_id, :user_id, :snapshot, NOW())
            ON DUPLICATE KEY UPDATE post_id = VALUES(post_id), source_public_id = VALUES(source_public_id),
                snapshot = VALUES(snapshot), snapshot_refreshed_at = VALUES(snapshot_refreshed_at), created_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':post_id' => $postId,
            ':source_post_id' => $postId,
            ':source_public_id' => $publicId,
            ':user_id' => $userId,
            ':snapshot' => $this->encodeQuoteSnapshot($snapshot),
        ]);
    }

    public function removeBoost(int $postId, int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT id, snapshot FROM post_boosts WHERE source_post_id = :post_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            ':post_id' => $postId,
            ':user_id' => $userId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            QuoteSnapshots::purge(QuoteSnapshots::decode($row['snapshot'] ?? null));
            $deleteStmt = $this->pdo->prepare('DELETE FROM post_boosts WHERE id = :id');
            $deleteStmt->execute([':id' => $row['id']]);
        }
    }

    public function deleteById(int $postId): void
    {
        AttachmentCleanup::deleting($this->pdo, function (AttachmentCleanup $files) use ($postId): void {
            $files->post($postId);
            $this->pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$postId]);
        });
    }

    public function assignFolder(int $postId, ?int $folderId): void
    {
        $stmt = $this->pdo->prepare('UPDATE posts SET folder_id = :folder_id WHERE id = :id');
        if ($folderId === null) {
            $stmt->bindValue(':folder_id', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':folder_id', $folderId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':id', $postId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function getBoostCounts(array $postIds): array
    {
        $postIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int)$id, $postIds), static fn ($id) => $id > 0)));
        if (empty($postIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $stmt = $this->pdo->prepare("SELECT source_post_id, COUNT(*) AS total FROM post_boosts WHERE source_post_id IN ($placeholders) GROUP BY source_post_id");
        foreach ($postIds as $index => $postId) {
            $stmt->bindValue($index + 1, $postId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $counts = [];
        while ($row = $stmt->fetch()) {
            $counts[(int)$row['source_post_id']] = (int)$row['total'];
        }
        return $counts;
    }

    public function getUserBoostMap(array $postIds, int $userId): array
    {
        $postIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int)$id, $postIds), static fn ($id) => $id > 0)));
        if (empty($postIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $sql = "SELECT source_post_id FROM post_boosts WHERE source_post_id IN ($placeholders) AND user_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $position = 1;
        foreach ($postIds as $postId) {
            $stmt->bindValue($position, $postId, PDO::PARAM_INT);
            $position++;
        }
        $stmt->bindValue($position, $userId, PDO::PARAM_INT);
        $stmt->execute();
        $map = [];
        while ($row = $stmt->fetch()) {
            $map[(int)$row['source_post_id']] = true;
        }
        return $map;
    }

    public function getBoostSummary(int $postId, int $limit = 5): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM post_boosts WHERE source_post_id = :post_id');
        $stmt->execute([':post_id' => $postId]);
        $total = (int)$stmt->fetchColumn();

        $stmt = $this->pdo->prepare(
            'SELECT pb.user_id, pb.created_at, u.username, u.display_name, u.profile_image_path
            FROM post_boosts pb
            JOIN users u ON u.id = pb.user_id
            WHERE pb.source_post_id = :post_id
            ORDER BY pb.created_at DESC
            LIMIT :limit'
        );
        $stmt->bindValue(':post_id', $postId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        $recent = $stmt->fetchAll() ?: [];

        return [
            'total' => $total,
            'recent' => array_map(static function ($row) {
                return [
                    'user_id' => isset($row['user_id']) ? (int)$row['user_id'] : null,
                    'username' => $row['username'] ?? null,
                    'display_name' => $row['display_name'] ?? null,
                    'profile_image_path' => $row['profile_image_path'] ?? null,
                    'created_at' => $row['created_at'] ?? null,
                ];
            }, $recent),
        ];
    }

    public function userHasBoosted(int $postId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM post_boosts WHERE source_post_id = :post_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            ':post_id' => $postId,
            ':user_id' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function refreshBoostSnapshots(array $post): void
    {
        $postId = isset($post['id']) ? (int)$post['id'] : 0;
        if ($postId <= 0) {
            return;
        }
        $mediaRepository = new PostMediaRepository($this->pdo);
        $snapshot = QuoteSnapshots::capture($post, $mediaRepository);
        if (!$snapshot) {
            return;
        }
        $stmt = $this->pdo->prepare('SELECT id, snapshot FROM post_boosts WHERE source_post_id = :post_id');
        $stmt->execute([':post_id' => $postId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return;
        }
        $jsonSnapshot = $this->encodeQuoteSnapshot($snapshot);
        $update = $this->pdo->prepare('UPDATE post_boosts SET snapshot = :snapshot, snapshot_refreshed_at = NOW(), post_id = :post_id WHERE id = :id');
        foreach ($rows as $row) {
            $this->purgeBoostSnapshotRow($row);
            $update->execute([
                ':snapshot' => $jsonSnapshot,
                ':post_id' => $postId,
                ':id' => $row['id'],
            ]);
        }
    }

    public function markBoostSourceDeleted(int $postId): void
    {
        $stmt = $this->pdo->prepare('UPDATE post_boosts SET source_deleted_at = NOW(), post_id = NULL WHERE source_post_id = :post_id');
        $stmt->execute([':post_id' => $postId]);
    }

    public function findBoostSnapshotByPublicId(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pb.*, u.username AS boost_username, u.display_name AS boost_display_name, u.profile_image_path AS boost_profile_image_path
            FROM post_boosts pb
            JOIN users u ON u.id = pb.user_id
            WHERE pb.source_public_id = :public_id
            ORDER BY COALESCE(pb.snapshot_refreshed_at, pb.created_at) DESC
            LIMIT 1'
        );
        $stmt->execute([':public_id' => $publicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $snapshot = QuoteSnapshots::decode($row['snapshot'] ?? null);
        if (!$snapshot) {
            return null;
        }
        $row['snapshot'] = $snapshot;
        return $row;
    }

    public function getReactionSummary(int $postId): array
    {
        $result = $this->getReactionSummaries([$postId]);
        return $result[$postId] ?? ['total' => 0, 'breakdown' => []];
    }

    public function getReactionSummaries(array $postIds): array
    {
        $postIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int)$id, $postIds), static fn ($id) => $id > 0)));
        if (empty($postIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $sql = "SELECT post_id, reaction, COUNT(*) AS total FROM likes WHERE post_id IN ($placeholders) GROUP BY post_id, reaction";
        $stmt = $this->pdo->prepare($sql);
        foreach ($postIds as $index => $postId) {
            $stmt->bindValue($index + 1, $postId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $summary = [];
        while ($row = $stmt->fetch()) {
            $postId = (int)$row['post_id'];
            $reaction = (string)$row['reaction'];
            $count = (int)$row['total'];
            if (!isset($summary[$postId])) {
                $summary[$postId] = [
                    'total' => 0,
                    'breakdown' => [],
                ];
            }
            $summary[$postId]['total'] += $count;
            $summary[$postId]['breakdown'][$reaction] = $count;
        }

        return $summary;
    }

    public function getUserReaction(int $postId, int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT reaction FROM likes WHERE post_id = :post_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            ':post_id' => $postId,
            ':user_id' => $userId,
        ]);
        $reaction = $stmt->fetchColumn();
        return $reaction !== false ? (string)$reaction : null;
    }

    public function getUserReactions(array $postIds, int $userId): array
    {
        if (empty($postIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $sql = "SELECT post_id, reaction FROM likes WHERE post_id IN ($placeholders) AND user_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $position = 1;
        foreach ($postIds as $postId) {
            $stmt->bindValue($position, $postId, PDO::PARAM_INT);
            $position++;
        }
        $stmt->bindValue($position, $userId, PDO::PARAM_INT);
        $stmt->execute();

        $map = [];
        while ($row = $stmt->fetch()) {
            $map[(int)$row['post_id']] = (string)$row['reaction'];
        }

        return $map;
    }

    public function search(string $query, int $limit = 10, ?int $viewerId = null): array
    {
        $sql = 'SELECT p.id, p.public_id, p.title, p.body, p.published_at, p.visibility, p.space_id, p.folder_id,
                u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone,
                s.name AS space_name, s.slug AS space_slug, s.visibility AS space_visibility, s.owner_id AS space_owner_id,
                f.name AS folder_name, f.slug AS folder_slug,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_folders f ON f.id = p.folder_id
            WHERE p.visibility = "public" AND ' . UserRepository::SEARCHABLE . '
              AND (p.space_id IS NULL OR (s.id IN (' . SpaceRepository::VISIBLE_IDS . ') AND ' . SpaceRepository::SEARCHABLE . '))
              AND (p.title LIKE :title ESCAPE "!" OR p.body LIKE :body ESCAPE "!")
            ORDER BY p.title = :exact DESC, p.title LIKE :prefix ESCAPE "!" DESC, p.published_at DESC, p.id DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach (['title', 'body', 'exact', 'prefix'] as $key) {
            $value = match ($key) {
                'exact', 'name_exact' => $query,
                default => NetworkSearch::pattern($query, $key === 'prefix'),
            };
            $stmt->bindValue(':' . $key, $value);
        }
        UserRepository::bindViewer($stmt, $viewerId);
        $stmt->bindValue(':space_viewer', $viewerId, $viewerId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function generatePublicId(): string
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $candidate = bin2hex(random_bytes(8));
            if (!$this->publicIdExists($candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Unable to allocate a unique public post identifier.');
    }

    private function publicIdExists(string $publicId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM posts WHERE public_id = :public_id LIMIT 1');
        $stmt->execute([':public_id' => $publicId]);
        return (bool)$stmt->fetchColumn();
    }

    private function encodeQuoteSnapshot(?array $snapshot): ?string
    {
        if ($snapshot === null) {
            return null;
        }
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        return $json === false ? null : $json;
    }

    private function purgeBoostSnapshot(int $postId, int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT id, snapshot FROM post_boosts WHERE source_post_id = :post_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            ':post_id' => $postId,
            ':user_id' => $userId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }
        $this->purgeBoostSnapshotRow($row);
    }

    private function purgeBoostSnapshotRow(array $row): void
    {
        $snapshot = QuoteSnapshots::decode($row['snapshot'] ?? null);
        if ($snapshot) {
            QuoteSnapshots::purge($snapshot);
        }
    }

}
