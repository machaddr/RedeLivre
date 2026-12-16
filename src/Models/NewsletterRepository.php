<?php

namespace RedeLivre\Models;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RedeLivre\Support\NetworkSearch;
use RuntimeException;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Markdown;

final class NewsletterRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createNewsletter(int $ownerId, string $title, string $slug, ?string $description = null, ?string $about = null, string $visibility = 'public', ?string $coverImagePath = null): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO newsletters (owner_id, title, slug, description, about, visibility, cover_image_path)
             VALUES (:owner_id, :title, :slug, :description, :about, :visibility, :cover_image_path)'
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':title' => $title,
            ':slug' => $slug,
            ':description' => $description,
            ':about' => $about,
            ':visibility' => $visibility,
            ':cover_image_path' => $coverImagePath,
        ]);

        return $this->findById((int)$this->pdo->lastInsertId()) ?? [];
    }

    public function deleteNewsletter(int $newsletterId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM newsletters WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $newsletterId]);
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public function updateNewsletter(int $newsletterId, array $attributes): void
    {
        $fields = [];
        $params = [':id' => $newsletterId];

        foreach (['title', 'slug', 'description', 'about', 'visibility', 'cover_image_path'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $fields[] = $field . ' = :' . $field;
                $params[':' . $field] = $attributes[$field];
            }
        }

        if (array_key_exists('last_published_at', $attributes)) {
            $fields[] = 'last_published_at = :last_published_at';
            $params[':last_published_at'] = $attributes['last_published_at'];
        }

        if (array_key_exists('subscribers_count', $attributes)) {
            $fields[] = 'subscribers_count = :subscribers_count';
            $params[':subscribers_count'] = (int)$attributes['subscribers_count'];
        }

        if (empty($fields)) {
            return;
        }

        $fields[] = 'updated_at = NOW()';
        $sql = 'UPDATE newsletters SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function listPublic(int $limit = 25, ?int $viewerId = null): array
    {
        $limit = max(1, min(100, $limit));
        $selectSubscription = $viewerId !== null
            ? 'EXISTS(SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = :viewer_id) AS is_subscribed'
            : '0 AS is_subscribed';

        $sql = 'SELECT n.*, u.username AS owner_username, u.display_name AS owner_display_name, ' . $selectSubscription . ',
                (SELECT COUNT(*) FROM newsletter_issues ni WHERE ni.newsletter_id = n.id AND ni.status = "published") AS issues_count
            FROM newsletters n
            JOIN users u ON u.id = n.owner_id
            WHERE n.visibility = "public"
            ORDER BY COALESCE(n.last_published_at, n.created_at) DESC, n.created_at DESC
            LIMIT :limit';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        if ($viewerId !== null) {
            $stmt->bindValue(':viewer_id', $viewerId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listAll(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT n.*, u.username AS owner_username, u.display_name AS owner_display_name,
                (SELECT COUNT(*) FROM newsletter_issues ni WHERE ni.newsletter_id = n.id) AS issues_count
            FROM newsletters n
            JOIN users u ON u.id = n.owner_id
            ORDER BY COALESCE(n.last_published_at, n.updated_at, n.created_at) DESC
            LIMIT :limit';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function search(string $query, int $limit = 12, ?int $viewerId = null): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $limit = max(1, min(50, $limit));
        $selectSubscription = $viewerId !== null
            ? 'EXISTS(SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = :viewer_id_select) AS is_subscribed'
            : '0 AS is_subscribed';
        $visibilityFilter = $viewerId !== null
            ? '(n.visibility = "public" OR n.owner_id = :viewer_id_filter)'
            : 'n.visibility = "public"';

        $sql = 'SELECT n.*, u.username AS owner_username, u.display_name AS owner_display_name, ' . $selectSubscription . ',
                (SELECT COUNT(*) FROM newsletter_issues ni WHERE ni.newsletter_id = n.id AND ni.status = "published") AS issues_count
            FROM newsletters n
            JOIN users u ON u.id = n.owner_id
            WHERE ' . $visibilityFilter . ' AND ' . UserRepository::SEARCHABLE . ' AND (
                n.title LIKE :query_title ESCAPE "!" OR n.slug LIKE :query_slug ESCAPE "!" OR n.description LIKE :query_description ESCAPE "!"
            )
            ORDER BY n.title = :exact DESC, n.title LIKE :prefix ESCAPE "!" DESC, n.title, n.id
            LIMIT :limit';

        $stmt = $this->pdo->prepare($sql);
        UserRepository::bindViewer($stmt, $viewerId);
        $stmt->bindValue(':exact', $query);
        $stmt->bindValue(':prefix', NetworkSearch::pattern($query, true));
        $stmt->bindValue(':query_title', NetworkSearch::pattern($query));
        $stmt->bindValue(':query_slug', NetworkSearch::pattern($query));
        $stmt->bindValue(':query_description', NetworkSearch::pattern($query));
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        if ($viewerId !== null) {
            $stmt->bindValue(':viewer_id_select', $viewerId, PDO::PARAM_INT);
            $stmt->bindValue(':viewer_id_filter', $viewerId, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listOwned(int $ownerId): array
    {
        $sql = 'SELECT n.*, u.username AS owner_username, u.display_name AS owner_display_name,
                (SELECT COUNT(*) FROM newsletter_issues ni WHERE ni.newsletter_id = n.id) AS issues_count
            FROM newsletters n
            JOIN users u ON u.id = n.owner_id
            WHERE n.owner_id = :owner_id
            ORDER BY n.title ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':owner_id' => $ownerId]);
        return $stmt->fetchAll();
    }

    public function findBySlug(string $slug, ?int $viewerId = null): ?array
    {
        $selectSubscription = $viewerId !== null
            ? 'EXISTS(SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = :viewer_id) AS is_subscribed'
            : '0 AS is_subscribed';
        $sql = 'SELECT n.*, u.username AS owner_username, u.display_name AS owner_display_name, ' . $selectSubscription . ',
                (SELECT COUNT(*) FROM newsletter_issues ni WHERE ni.newsletter_id = n.id AND ni.status = "published") AS issues_count
            FROM newsletters n
            JOIN users u ON u.id = n.owner_id
            WHERE n.slug = :slug
            LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':slug', $slug);
        if ($viewerId !== null) {
            $stmt->bindValue(':viewer_id', $viewerId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $newsletterId, ?int $viewerId = null): ?array
    {
        $selectSubscription = $viewerId !== null
            ? 'EXISTS(SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = :viewer_id) AS is_subscribed'
            : '0 AS is_subscribed';
        $sql = 'SELECT n.*, u.username AS owner_username, u.display_name AS owner_display_name, ' . $selectSubscription . '
            FROM newsletters n
            JOIN users u ON u.id = n.owner_id
            WHERE n.id = :id
            LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':id', $newsletterId, PDO::PARAM_INT);
        if ($viewerId !== null) {
            $stmt->bindValue(':viewer_id', $viewerId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createIssue(int $newsletterId, string $title, string $body, string $status = 'published', ?string $publishedAt = null): array
    {
        $status = $status === 'draft' ? 'draft' : 'published';
        $publicId = $this->generatePublicId();
        $excerpt = Markdown::excerpt($body, 360);
        $now = DateTimes::storageString(DateTimes::nowUtc());
        $published = $status === 'published'
            ? ($publishedAt ?: $now)
            : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO newsletter_issues (newsletter_id, public_id, title, body, excerpt, status, published_at)
             VALUES (:newsletter_id, :public_id, :title, :body, :excerpt, :status, :published_at)'
        );
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':public_id' => $publicId,
            ':title' => $title,
            ':body' => $body,
            ':excerpt' => $excerpt === '' ? null : $excerpt,
            ':status' => $status,
            ':published_at' => $published,
        ]);

        if ($published !== null) {
            $this->pdo->prepare('UPDATE newsletters SET last_published_at = :published_at WHERE id = :id')
                ->execute([':published_at' => $published, ':id' => $newsletterId]);
        }

        return $this->findIssueByPublicId($newsletterId, $publicId) ?? [];
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public function updateIssue(int $issueId, array $attributes): void
    {
        $fields = [];
        $params = [':id' => $issueId];
        foreach (['title', 'body', 'excerpt', 'status', 'published_at'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $fields[] = $field . ' = :' . $field;
                if ($field === 'excerpt' && $attributes[$field] === null) {
                    $params[':' . $field] = null;
                } else {
                    $params[':' . $field] = $attributes[$field];
                }
            }
        }

        if (empty($fields)) {
            return;
        }

        $fields[] = 'updated_at = NOW()';
        $sql = 'UPDATE newsletter_issues SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function listIssues(int $newsletterId, int $limit = 25, bool $includeDrafts = false, int $offset = 0, string $search = '', string $order = 'recent'): array
    {
        $limit = max(1, min(100, $limit));
        $where = 'newsletter_id = :newsletter_id';
        if (!$includeDrafts) {
            $where .= ' AND status = "published"';
        }
        if ($search !== '') {
            $where .= ' AND (LOCATE(:title, title) OR LOCATE(:body, body))';
        }
        if ($includeDrafts && $order === 'draft') {
            $where .= ' AND status = "draft"';
        }
        $direction = $order === 'oldest' ? 'ASC' : 'DESC';
        $sql = 'SELECT * FROM newsletter_issues
            WHERE ' . $where . '
            ORDER BY COALESCE(published_at, created_at) ' . $direction . ', id ' . $direction . '
            LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':newsletter_id', $newsletterId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        if ($search !== '') {
            $stmt->bindValue(':title', $search);
            $stmt->bindValue(':body', $search);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findIssueByPublicId(int $newsletterId, string $publicId): ?array
    {
        $sql = 'SELECT ni.* FROM newsletter_issues ni
            WHERE ni.newsletter_id = :newsletter_id AND ni.public_id = :public_id
            LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':public_id' => $publicId,
        ]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listRecentIssuesBySlug(string $slug, int $limit = 20): array
    {
        $sql = 'SELECT ni.*, n.slug, n.title AS newsletter_title, n.description AS newsletter_description,
                n.owner_id, u.username AS owner_username, u.display_name AS owner_display_name
            FROM newsletter_issues ni
            JOIN newsletters n ON n.id = ni.newsletter_id
            JOIN users u ON u.id = n.owner_id
            WHERE n.slug = :slug AND ni.status = "published"
            ORDER BY ni.published_at DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':slug', $slug);
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function stats(int $newsletterId): array
    {
        $issueStmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_issues,
                SUM(status = "published") AS published_issues,
                SUM(status = "draft") AS draft_issues,
                SUM(CASE WHEN status = "published" AND published_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS issues_last_30_days,
                MAX(published_at) AS last_published_at,
                AVG(CASE WHEN status = "published" THEN CHAR_LENGTH(body) END) AS avg_body_length
            FROM newsletter_issues
            WHERE newsletter_id = :newsletter_id'
        );
        $issueStmt->execute([':newsletter_id' => $newsletterId]);
        $issueStats = $issueStmt->fetch() ?: [];

        $subscriberStmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_subscribers,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS subscribers_last_30_days
            FROM newsletter_subscribers
            WHERE newsletter_id = :newsletter_id'
        );
        $subscriberStmt->execute([':newsletter_id' => $newsletterId]);
        $subscriberStats = $subscriberStmt->fetch() ?: [];

        $avgBodyLength = isset($issueStats['avg_body_length']) ? (float)$issueStats['avg_body_length'] : 0.0;
        $avgWords = $avgBodyLength > 0 ? (int)round($avgBodyLength / 5) : 0;

        return [
            'total_issues' => isset($issueStats['total_issues']) ? (int)$issueStats['total_issues'] : 0,
            'published_issues' => isset($issueStats['published_issues']) ? (int)$issueStats['published_issues'] : 0,
            'draft_issues' => isset($issueStats['draft_issues']) ? (int)$issueStats['draft_issues'] : 0,
            'issues_last_30_days' => isset($issueStats['issues_last_30_days']) ? (int)$issueStats['issues_last_30_days'] : 0,
            'last_published_at' => $issueStats['last_published_at'] ?? null,
            'avg_word_count' => $avgWords,
            'total_subscribers' => isset($subscriberStats['total_subscribers']) ? (int)$subscriberStats['total_subscribers'] : 0,
            'subscribers_last_30_days' => isset($subscriberStats['subscribers_last_30_days'])
                ? (int)$subscriberStats['subscribers_last_30_days']
                : 0,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function timelineStats(int $newsletterId, string $period = 'weekly', int $count = 12): array
    {
        $period = $period === 'monthly' ? 'monthly' : 'weekly';
        $maxCount = $period === 'monthly' ? 24 : 52;
        $count = max(1, min($count, $maxCount));

        $range = $this->buildPeriodRange($period, $count);
        $start = reset($range) ?: new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $startDate = $start->format('Y-m-d');

        $subscriberTimeline = $this->indexByPeriod($this->fetchSubscriberTimeline($newsletterId, $period, $startDate));
        $issueTimeline = $this->indexByPeriod($this->fetchIssueTimeline($newsletterId, $period, $startDate));

        $series = [];
        foreach ($range as $periodKey => $periodStart) {
            $periodStartString = $periodStart->format('Y-m-d');
            $issuePoint = $issueTimeline[$periodKey] ?? [];
            $series[] = [
                'period_key' => $periodKey,
                'period_start' => $periodStartString,
                'new_subscribers' => (int)($subscriberTimeline[$periodKey]['total'] ?? 0),
                'issues_published' => (int)($issuePoint['total'] ?? 0),
                'words_published' => (int)($issuePoint['words'] ?? 0),
                'avg_word_count' => (int)($issuePoint['avg_words'] ?? 0),
            ];
        }

        return $series;
    }

    public function listSubscribers(int $newsletterId, int $limit = 50, int $offset = 0, string $search = ''): array
    {
        $limit = max(1, min(200, $limit));
        $filter = $search === '' ? '' : ' AND (LOCATE(:username, u.username) OR LOCATE(:display, u.display_name))';
        $sql = 'SELECT ns.created_at, u.username, u.display_name, u.email
            FROM newsletter_subscribers ns
            JOIN users u ON u.id = ns.user_id
            WHERE ns.newsletter_id = :newsletter_id
            ' . $filter . '
            ORDER BY ns.created_at DESC, ns.user_id DESC
            LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':newsletter_id', $newsletterId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        if ($search !== '') {
            $stmt->bindValue(':username', $search);
            $stmt->bindValue(':display', $search);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function exportSubscribers(int $newsletterId): array
    {
        $sql = 'SELECT u.username, u.display_name, u.email, ns.created_at
            FROM newsletter_subscribers ns
            JOIN users u ON u.id = ns.user_id
            WHERE ns.newsletter_id = :newsletter_id
            ORDER BY ns.created_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':newsletter_id' => $newsletterId]);
        return $stmt->fetchAll();
    }

    public function subscribe(int $newsletterId, int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO newsletter_subscribers (newsletter_id, user_id)
             VALUES (:newsletter_id, :user_id)'
        );
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':user_id' => $userId,
        ]);
        $added = $stmt->rowCount() > 0;
        if ($added) {
            $this->pdo->prepare('UPDATE newsletters SET subscribers_count = subscribers_count + 1 WHERE id = :id')
                ->execute([':id' => $newsletterId]);
        }
        return $added;
    }

    public function unsubscribe(int $newsletterId, int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM newsletter_subscribers WHERE newsletter_id = :newsletter_id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':user_id' => $userId,
        ]);
        $removed = $stmt->rowCount() > 0;
        if ($removed) {
            $this->pdo->prepare('UPDATE newsletters SET subscribers_count = GREATEST(subscribers_count - 1, 0) WHERE id = :id')
                ->execute([':id' => $newsletterId]);
        }
        return $removed;
    }

    public function isSubscriber(int $newsletterId, int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM newsletter_subscribers WHERE newsletter_id = :newsletter_id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':user_id' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function countIssues(int $newsletterId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM newsletter_issues WHERE newsletter_id = :newsletter_id');
        $stmt->execute([':newsletter_id' => $newsletterId]);
        return (int)$stmt->fetchColumn();
    }

    public function countPublishedIssues(int $newsletterId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM newsletter_issues WHERE newsletter_id = :newsletter_id AND status = "published"');
        $stmt->execute([':newsletter_id' => $newsletterId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchSubscriberTimeline(int $newsletterId, string $period, string $startDate): array
    {
        $periodKey = $this->periodKey($period, 'created_at');
        $sql = 'SELECT ' . $periodKey . ' AS period_key,
                       COUNT(*) AS total
                FROM newsletter_subscribers
                WHERE newsletter_id = :newsletter_id
                  AND created_at >= :start_date
                GROUP BY period_key
                ORDER BY period_key ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':start_date' => $startDate,
        ]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchIssueTimeline(int $newsletterId, string $period, string $startDate): array
    {
        $periodKey = $this->periodKey($period, 'published_at');
        $sql = 'SELECT ' . $periodKey . ' AS period_key,
                       COUNT(*) AS total,
                       AVG(CASE WHEN status = "published" THEN CHAR_LENGTH(body) END) AS avg_body_length,
                       SUM(CHAR_LENGTH(body)) AS total_body_length
                FROM newsletter_issues
                WHERE newsletter_id = :newsletter_id
                  AND status = "published"
                  AND published_at IS NOT NULL
                  AND published_at >= :start_date
                GROUP BY period_key
                ORDER BY period_key ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':newsletter_id' => $newsletterId,
            ':start_date' => $startDate,
        ]);

        $rows = $stmt->fetchAll() ?: [];
        foreach ($rows as &$row) {
            $avgLength = isset($row['avg_body_length']) ? (float)$row['avg_body_length'] : 0.0;
            $sumLength = isset($row['total_body_length']) ? (float)$row['total_body_length'] : 0.0;
            $row['avg_words'] = $avgLength > 0 ? (int)round($avgLength / 5) : 0;
            $row['words'] = $sumLength > 0 ? (int)round($sumLength / 5) : 0;
        }
        unset($row);
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexByPeriod(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $key = (string)($row['period_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $indexed[$key] = $row;
        }
        return $indexed;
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
                $map[$point->format('Ym')] = $point;
            }
            return $map;
        }

        $current = $now->modify('monday this week');
        $start = $current->sub(new DateInterval('P' . ($count - 1) . 'W'));
        $map = [];
        for ($i = 0; $i < $count; $i++) {
            $point = $start->add(new DateInterval('P' . $i . 'W'));
            $map[$point->format('oW')] = $point;
        }
        return $map;
    }

    /**
     * @return array{key: string, start: string}
     */
    private function periodKey(string $period, string $column): string
    {
        // The range supplies the bucket start. Select only the grouped key and aggregates.
        return $period === 'monthly' ? "DATE_FORMAT($column, '%Y%m')" : "DATE_FORMAT($column, '%x%v')";
    }

    private function generatePublicId(): string
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $candidate = bin2hex(random_bytes(6));
            if (!$this->issuePublicIdExists($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to allocate a unique issue identifier.');
    }

    private function issuePublicIdExists(string $publicId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM newsletter_issues WHERE public_id = :public_id LIMIT 1');
        $stmt->execute([':public_id' => $publicId]);
        return (bool)$stmt->fetchColumn();
    }
}
