<?php

namespace RedeLivre\Models;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class StatsRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function recordProfileView(int $profileUserId, ?int $viewerUserId): void
    {
        if ($viewerUserId === null || $profileUserId === $viewerUserId) {
            return;
        }
        $viewDate = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
        $stmt = $this->pdo->prepare(
            'INSERT INTO profile_views (user_id, viewer_user_id, viewed_on)
             VALUES (:user_id, :viewer_id, :viewed_on)
             ON DUPLICATE KEY UPDATE created_at = created_at'
        );
        $stmt->execute([
            ':user_id' => $profileUserId,
            ':viewer_id' => $viewerUserId,
            ':viewed_on' => $viewDate,
        ]);
    }

    public function recordPostImpression(int $postId, ?int $viewerUserId): void
    {
        if ($viewerUserId === null) {
            return;
        }
        $viewDate = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
        $stmt = $this->pdo->prepare(
            'INSERT INTO post_impressions (post_id, viewer_user_id, viewed_on)
             VALUES (:post_id, :viewer_id, :viewed_on)
             ON DUPLICATE KEY UPDATE created_at = created_at'
        );
        $stmt->execute([
            ':post_id' => $postId,
            ':viewer_id' => $viewerUserId,
            ':viewed_on' => $viewDate,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function timelineStats(int $userId, string $period = 'weekly', int $count = 12): array
    {
        $period = $period === 'monthly' ? 'monthly' : 'weekly';
        $maxCount = $period === 'monthly' ? 24 : 52;
        $count = max(1, min($count, $maxCount));

        $range = $this->buildPeriodRange($period, $count);
        $start = reset($range);
        $startDate = $start instanceof DateTimeImmutable ? $start->format('Y-m-d') : (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d');

        $profileViews = $this->indexByPeriod($this->fetchProfileViews($userId, $period, $startDate));
        $postImpressions = $this->indexByPeriod($this->fetchPostImpressions($userId, $period, $startDate));
        $followers = $this->indexByPeriod($this->fetchFollowers($userId, $period, $startDate));
        $netFollowers = $this->indexByPeriod($this->fetchNetFollowers($userId, $period, $startDate));
        $activity = $this->indexByPeriod($this->postActivity($userId, $period, $startDate));

        $series = [];
        foreach ($range as $periodKey => $periodStart) {
            $periodStartString = $periodStart->format('Y-m-d');
            $series[] = [
                'period_key' => $periodKey,
                'period_start' => $periodStartString,
                'profile_views' => (int)($profileViews[$periodKey]['total'] ?? 0),
                'post_impressions' => (int)($postImpressions[$periodKey]['total'] ?? 0),
                'new_followers' => (int)($followers[$periodKey]['total'] ?? 0),
                'net_followers' => (int)($netFollowers[$periodKey]['total'] ?? 0),
                'replies' => (int)($activity[$periodKey]['replies'] ?? 0),
                'reactions' => (int)($activity[$periodKey]['reactions'] ?? 0),
                'boosts' => (int)($activity[$periodKey]['boosts'] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexByPeriod(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $key = (string)$row['period_key'];
            $indexed[$key] = $row;
        }
        return $indexed;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchProfileViews(int $userId, string $period, string $startDate): array
    {
        $expr = $this->periodExpressions($period, 'viewed_on');
        $sql = 'SELECT ' . $expr['key'] . ' AS period_key,
                       ' . $expr['start'] . ' AS period_start,
                       COUNT(*) AS total
                FROM profile_views
                WHERE user_id = :user_id
                  AND viewed_on >= :start_date
                GROUP BY period_key, period_start
                ORDER BY period_key ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':start_date' => $startDate,
        ]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchPostImpressions(int $userId, string $period, string $startDate): array
    {
        $expr = $this->periodExpressions($period, 'pi.viewed_on');
        $sql = 'SELECT ' . $expr['key'] . ' AS period_key,
                       ' . $expr['start'] . ' AS period_start,
                       COUNT(*) AS total
                FROM post_impressions pi
                JOIN posts p ON p.id = pi.post_id
                WHERE p.user_id = :user_id
                  AND pi.viewed_on >= :start_date
                GROUP BY period_key, period_start
                ORDER BY period_key ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':start_date' => $startDate,
        ]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchFollowers(int $userId, string $period, string $startDate): array
    {
        $expr = $this->periodExpressions($period, 'uf.created_at');
        $sql = 'SELECT ' . $expr['key'] . ' AS period_key,
                       ' . $expr['start'] . ' AS period_start,
                       COUNT(*) AS total
                FROM user_follows uf
                WHERE uf.followed_user_id = :user_id
                  AND uf.created_at >= :start_date
                GROUP BY period_key, period_start
                ORDER BY period_key ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':start_date' => $startDate,
        ]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchNetFollowers(int $userId, string $period, string $startDate): array
    {
        // A block is not an unfollow. Use the recorded changes, including approved requests.
        $expr = $this->periodExpressions($period, 'created_at');
        $sql = "SELECT {$expr['key']} AS period_key,
                SUM(CASE WHEN event IN ('user.unfollow', 'api.user.unfollow') THEN -1 ELSE 1 END) AS total
            FROM audit_trails
            WHERE created_at >= :start_date
              AND event IN ('user.follow', 'api.user.follow', 'user.follow_request_accept',
                            'api.user.follow_request_accept', 'user.unfollow', 'api.user.unfollow')
              AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.target_user_id')) = :user_id
            GROUP BY period_key";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['start_date' => $startDate, 'user_id' => (string)$userId]);
        return $stmt->fetchAll();
    }

    /** Count interactions on the author's own posts, excluding their own activity. */
    private function postActivity(int $userId, string $period, string $startDate): array
    {
        $key = $this->periodExpressions($period, 'activity.created_at')['key'];
        $query = $this->pdo->prepare(<<<SQL
            SELECT $key AS period_key, SUM(kind = 'reply') AS replies,
                   SUM(kind = 'reaction') AS reactions, SUM(kind = 'boost') AS boosts
            FROM (
                SELECT 'reply' AS kind, c.created_at FROM posts p
                JOIN comments c ON c.post_id = p.id AND c.user_id <> p.user_id
                WHERE p.user_id = ? AND c.created_at >= ?
                UNION ALL
                SELECT 'reaction', l.created_at FROM posts p
                JOIN likes l ON l.post_id = p.id AND l.user_id <> p.user_id
                WHERE p.user_id = ? AND l.created_at >= ?
                UNION ALL
                SELECT 'boost', b.created_at FROM posts p
                JOIN post_boosts b ON b.source_post_id = p.id AND b.user_id <> p.user_id
                WHERE p.user_id = ? AND b.created_at >= ?
            ) activity
            GROUP BY period_key
            SQL);
        $query->execute([$userId, $startDate, $userId, $startDate, $userId, $startDate]);
        return $query->fetchAll();
    }

    /** Top posts opened during this date range. Only the account owner receives the results. */
    public function mostRead(int $userId, string $since): array
    {
        $query = $this->pdo->prepare(<<<'SQL'
            SELECT p.title, p.public_id, p.published_at, COUNT(*) AS views,
                   COUNT(DISTINCT i.viewer_user_id) AS readers
            FROM posts p
            JOIN post_impressions i ON i.post_id = p.id
            WHERE p.user_id = :user AND i.viewed_on >= :since AND p.user_id <> i.viewer_user_id
            GROUP BY p.id, p.title, p.public_id, p.published_at
            ORDER BY views DESC, p.id DESC LIMIT 5
            SQL);
        $query->execute(['user' => $userId, 'since' => $since]);
        return $query->fetchAll();
    }

    /**
     * @return array<string, DateTimeImmutable>
     */
    private function buildPeriodRange(string $period, int $count): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($period === 'monthly') {
            $current = $now->modify('first day of this month');
            $start = $current->sub(new DateInterval('P' . ($count - 1) . 'M'));
            $map = [];
            for ($i = 0; $i < $count; $i++) {
                $point = $start->add(new DateInterval('P' . $i . 'M'));
                $key = $point->format('Ym');
                $map[$key] = $point;
            }
            return $map;
        }

        $current = $now->modify('monday this week');
        $start = $current->sub(new DateInterval('P' . ($count - 1) . 'W'));
        $map = [];
        for ($i = 0; $i < $count; $i++) {
            $point = $start->add(new DateInterval('P' . $i . 'W'));
            $key = $point->format('oW');
            $map[$key] = $point;
        }
        return $map;
    }

    /**
     * @return array{key: string, start: string}
     */
    private function periodExpressions(string $period, string $column): array
    {
        if ($period === 'monthly') {
            return [
                'key' => "DATE_FORMAT($column, '%Y%m')",
                'start' => "DATE_FORMAT($column, '%Y-%m-01')",
            ];
        }

        return [
            'key' => "DATE_FORMAT(DATE_SUB($column, INTERVAL WEEKDAY($column) DAY), '%x%v')",
            'start' => "DATE_FORMAT(DATE_SUB($column, INTERVAL WEEKDAY($column) DAY), '%Y-%m-%d')",
        ];
    }
}
