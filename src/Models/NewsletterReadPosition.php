<?php

declare(strict_types=1);

namespace RedeLivre\Models;

use PDO;

/**
 * An issue may spend weeks as a draft. Sort read positions by publication
 * time, using the ID only for ties. All three lists use the same ordering.
 * SQL aliases: n = newsletter, ni = candidate issue, nr = member's read row.
 */
final class NewsletterReadPosition
{
    public const LATEST = "(SELECT latest.id FROM newsletter_issues latest
        WHERE latest.newsletter_id = n.id AND latest.status = 'published' AND latest.published_at IS NOT NULL
        ORDER BY latest.published_at DESC, latest.id DESC LIMIT 1)";

    public const JOIN = "LEFT JOIN newsletter_issues seen
        ON seen.id = nr.last_issue_id AND seen.newsletter_id = n.id";

    // If a former issue disappeared, retain the previous ID-based fallback.
    public const UNREAD = "(nr.last_issue_id IS NULL
        OR (seen.published_at IS NULL AND ni.id > nr.last_issue_id)
        OR ni.published_at > seen.published_at
        OR (ni.published_at = seen.published_at AND ni.id > nr.last_issue_id))";

    /** Check access even for a cursor supplied by the notifications form. */
    public static function advance(PDO $db, int $newsletterId, int $userId, int $issueId): bool
    {
        $issue = $db->prepare("SELECT i.published_at FROM newsletters n
            JOIN newsletter_issues i ON i.newsletter_id = n.id
            WHERE n.id = ? AND i.id = ? AND i.status = 'published' AND i.published_at IS NOT NULL
            AND (n.owner_id = ? OR (n.visibility = 'public' AND EXISTS (
                SELECT 1 FROM newsletter_subscribers WHERE newsletter_id = n.id AND user_id = ?)))");
        $issue->execute([$newsletterId, $issueId, $userId, $userId]);
        $published = $issue->fetchColumn();
        if (!$published) return false;

        // Test the current position in the write itself. A slower response
        // from another tab must never move a reader back to an older issue.
        $statement = $db->prepare("INSERT INTO newsletter_reads (newsletter_id, user_id, last_issue_id)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_issue_id = IF(EXISTS (
                SELECT 1 FROM newsletter_issues previous
                WHERE previous.id = newsletter_reads.last_issue_id
                  AND (previous.published_at, previous.id) > (?, ?)
            ), newsletter_reads.last_issue_id, VALUES(last_issue_id))");
        $statement->execute([$newsletterId, $userId, $issueId, $published, $issueId]);
        return $statement->rowCount() > 0;
    }
}
