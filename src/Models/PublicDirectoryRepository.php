<?php

declare(strict_types=1);

namespace RedeLivre\Models;

use PDO;

/** Lightweight public listings. Never fetch post bodies, draft issues or private forum titles. */
final class PublicDirectoryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** A varied front page, without ranking the entire archive or fetching bodies.
     * Show the newest topic from each Space or independent author first. Fill any
     * remaining rows from the same recent window, retaining chronological order.
     */
    public function frontPageTopics(): array
    {
        return $this->topicPage(8, 0, null, true);
    }

    public function topics(int $limit, int $offset = 0, ?int $viewerId = null): array
    {
        return $this->topicPage($limit, $offset, $viewerId, false);
    }

    private function topicPage(int $limit, int $offset, ?int $viewerId, bool $frontPage): array
    {
        $filter = $viewerId === null ? '' : '
            AND NOT EXISTS (SELECT 1 FROM space_blocks WHERE space_id = s.id AND user_id = :blocker)
            AND NOT EXISTS (SELECT 1 FROM space_bans WHERE space_id = s.id AND user_id = :viewer)
            AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_id = :hidden_by AND blocked_user_id = u.id)
            AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_id = u.id AND blocked_user_id = :hidden_user)';
        $selection = '
                SELECT p.id, p.public_id, p.title, p.published_at, u.username, u.display_name, u.profile_image_path,
                       s.name AS forum, s.slug
                FROM posts p
                JOIN users u ON u.id = p.user_id
                LEFT JOIN spaces s ON s.id = p.space_id
                WHERE p.visibility = "public" AND p.published_at <= UTC_TIMESTAMP() AND (p.space_id IS NULL OR s.visibility = "public")
                  AND u.is_active = 1 AND u.is_blocked = 0 ' . $filter . '
                ORDER BY p.published_at DESC, p.id DESC';
        if ($frontPage) {
            $selection = '
                SELECT recent.* FROM (' . $selection . ' LIMIT 48) recent
                ORDER BY ROW_NUMBER() OVER (
                    PARTITION BY slug, IF(slug IS NULL, username, NULL)
                    ORDER BY published_at DESC, id DESC
                ), published_at DESC, id DESC';
        }
        $query = $this->pdo->prepare('
            SELECT t.*, c.public_id AS reply_id, author.username AS reply_user,
                   COALESCE(c.created_at, t.published_at) AS active_at,
                   (SELECT COUNT(*) FROM comments WHERE post_id = t.id) AS replies
            FROM (' . $selection . ' LIMIT :limit OFFSET :offset) t
            LEFT JOIN comments c ON c.id = (
                SELECT id FROM comments WHERE post_id = t.id ORDER BY created_at DESC, id DESC LIMIT 1
            )
            LEFT JOIN users author ON author.id = c.user_id
            ORDER BY t.published_at DESC, t.id DESC');
        if ($viewerId !== null) {
            $query->bindValue(':blocker', $viewerId, PDO::PARAM_INT);
            $query->bindValue(':viewer', $viewerId, PDO::PARAM_INT);
            $query->bindValue(':hidden_by', $viewerId, PDO::PARAM_INT);
            $query->bindValue(':hidden_user', $viewerId, PDO::PARAM_INT);
        }
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->execute();
        return $query->fetchAll();
    }

    public function latestEditions(int $limit): array
    {
        $query = $this->pdo->prepare('
            SELECT n.title, n.slug, n.cover_image_path, i.public_id, i.title AS issue, i.published_at
            FROM newsletters n
            JOIN newsletter_issues i ON i.id = (
                SELECT id FROM newsletter_issues
                WHERE newsletter_id = n.id AND status = "published" AND published_at <= UTC_TIMESTAMP()
                ORDER BY published_at DESC, id DESC LIMIT 1
            )
            WHERE n.visibility = "public"
            ORDER BY i.published_at DESC, i.id DESC LIMIT :limit');
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();
        return $query->fetchAll();
    }

    public function activeSpaces(int $limit, ?int $viewerId = null): array
    {
        $filter = $viewerId === null ? '' : ' AND s.id IN (' . SpaceRepository::VISIBLE_IDS . ')';
        $query = $this->pdo->prepare('
            SELECT s.name, s.slug, s.image_path, COUNT(p.id) AS topics
            FROM spaces s
            LEFT JOIN posts p ON p.space_id = s.id AND p.visibility = "public" AND p.published_at <= UTC_TIMESTAMP()
            WHERE s.visibility = "public" AND s.archived = 0 ' . $filter . '
            GROUP BY s.id, s.name, s.slug, s.image_path
            ORDER BY MAX(p.published_at) DESC, s.id DESC LIMIT :limit');
        if ($viewerId !== null) {
            $query->bindValue(':space_viewer', $viewerId, PDO::PARAM_INT);
        }
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();
        return $query->fetchAll();
    }
}
