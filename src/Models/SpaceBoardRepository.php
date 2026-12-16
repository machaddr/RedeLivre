<?php

declare(strict_types=1);

namespace RedeLivre\Models;

use PDO;

/** Forum-style listings for Spaces the caller has already checked with SpaceAccess. */
final class SpaceBoardRepository
{
    public const PAGE_SIZE = 25;
    public const SORTS = ['active', 'new', 'popular', 'unanswered'];

    public function __construct(private PDO $pdo)
    {
    }

    /** Fetch counts and the most recent contribution for all displayed Spaces in one pass. */
    public function overview(array $spaceIds): array
    {
        if (!$spaceIds) {
            return [];
        }
        $ids = implode(',', array_unique(array_map('intval', $spaceIds)));
        $sql = <<<SQL
            WITH topics AS (
                SELECT p.space_id, p.id, p.public_id, p.title, p.user_id, p.published_at,
                    (SELECT COUNT(*) FROM comments WHERE post_id = p.id) AS replies,
                    (SELECT MAX(id) FROM comments WHERE post_id = p.id) AS last_id
                FROM posts p WHERE p.visibility = 'public' AND p.space_id IN ($ids)
            ), ranked AS (
                SELECT t.*, c.public_id AS reply_id, COALESCE(c.user_id, t.user_id) AS last_user,
                    COALESCE(c.created_at, t.published_at) AS active_at,
                    ROW_NUMBER() OVER (PARTITION BY t.space_id ORDER BY COALESCE(c.created_at, t.published_at) DESC, t.id DESC) AS position_in_space,
                    COUNT(*) OVER (PARTITION BY t.space_id) AS topics,
                    SUM(t.replies) OVER (PARTITION BY t.space_id) AS reply_total
                FROM topics t LEFT JOIN comments c ON c.id = t.last_id
            )
            SELECT r.space_id, r.topics, r.reply_total, r.public_id, r.title, r.active_at, r.reply_id, u.username
            FROM ranked r JOIN users u ON u.id = r.last_user WHERE r.position_in_space = 1
            SQL;
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    public function counts(int $spaceId): array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT COALESCE(folder_id, 0) AS folder, COUNT(*) AS topics,
                SUM((SELECT COUNT(*) FROM comments WHERE post_id = p.id)) AS replies
            FROM posts p WHERE space_id = ? AND visibility = 'public'
            GROUP BY folder_id
            SQL);
        $statement->execute([$spaceId]);
        return $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    public function topics(int $spaceId, ?int $folderId, string $sort, string $query, int $page): array
    {
        $where = ["p.visibility = 'public'", 'p.space_id = :space'];
        $bindings = [':space' => $spaceId];
        if ($folderId !== null) {
            $where[] = 'p.folder_id = :folder';
            $bindings[':folder'] = $folderId;
        }
        if ($query !== '') {
            $where[] = '(LOCATE(:term, p.title) > 0 OR u.username = :author)';
            $bindings[':term'] = $query;
            $bindings[':author'] = ltrim($query, '@');
        }
        if ($sort === 'unanswered') {
            $where[] = 'NOT EXISTS (SELECT 1 FROM comments WHERE post_id = p.id)';
        }
        $order = match ($sort) {
            'new', 'unanswered' => 'p.published_at DESC',
            'popular' => 'replies DESC, active_at DESC',
            default => 'active_at DESC',
        };
        $filter = implode(' AND ', $where);
        $statement = $this->pdo->prepare(<<<SQL
            SELECT p.id, p.public_id, p.title, p.published_at, u.username, u.profile_image_path,
                f.slug AS folder_slug, f.name AS folder_name,
                (SELECT COUNT(*) FROM comments WHERE post_id = p.id) AS replies,
                c.public_id AS reply_id, respondent.username AS reply_user,
                COALESCE(c.created_at, p.published_at) AS active_at,
                COUNT(*) OVER() AS total_matches
            FROM posts p
            JOIN users u ON u.id = p.user_id
            LEFT JOIN space_folders f ON f.id = p.folder_id AND f.space_id = p.space_id
            LEFT JOIN comments c ON c.id = (SELECT MAX(id) FROM comments WHERE post_id = p.id)
            LEFT JOIN users respondent ON respondent.id = c.user_id
            WHERE $filter
            ORDER BY $order, p.id DESC LIMIT :limit OFFSET :offset
            SQL);
        foreach ($bindings as $key => $value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', self::PAGE_SIZE, PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $page - 1) * self::PAGE_SIZE, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }
}
