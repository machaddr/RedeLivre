<?php

declare(strict_types=1);

namespace RedeLivre\Moderation;

use PDO;
use RedeLivre\Http\Request;

/** Separate projections prevent moderation notes and member identities leaking into receipts. */
final class ReportQueue
{
    private const SIZE = 15;

    public function __construct(private PDO $db) {}

    public function countOpen(): int
    {
        try {
            return (int)$this->db->query("SELECT COUNT(*) FROM content_reports WHERE status='open'")->fetchColumn();
        } catch (\PDOException $error) {
            // Keep the Health section available during an upgrade.
            if ($error->getCode() === '42S02') return 0;
            throw $error;
        }
    }

    public function page(Request $request, array $viewer): array
    {
        if (empty($viewer['is_admin'])) throw new \DomainException('reports.denied');
        $status = $request->query('status');
        if (!in_array($status, ['open','mine','resolved','dismissed','banned','all'], true)) $status = 'open';
        $kind = $request->query('kind');
        if (!in_array($kind, ReportTarget::KINDS, true)) $kind = '';
        $reason = $request->query('reason');
        if (!in_array($reason, ContentReports::REASONS, true)) $reason = '';
        $page = max(1, min(100000, (int)$request->query('page', 1)));
        $where = ['1=1'];
        $values = [];
        if ($status === 'mine') {
            $where[] = "r.reviewer_id=? AND r.status='open'";
            $values[] = $viewer['id'];
        } elseif ($status !== 'all') {
            $where[] = 'r.status=?';
            $values[] = $status;
        }
        foreach (['kind' => $kind, 'reason' => $reason] as $column => $value) {
            if ($value !== '') {
                $where[] = "r.$column=?";
                $values[] = $value;
            }
        }
        $filter = implode(' AND ', $where);
        $count = $this->db->prepare("SELECT COUNT(*) FROM content_reports r WHERE $filter");
        $count->execute($values);
        $total = (int)$count->fetchColumn();
        $pages = max(1, (int)ceil($total / self::SIZE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::SIZE;
        $order = in_array($status, ['open', 'mine'], true) ? 'ASC' : 'DESC';
        $sql = "SELECT r.id, r.kind, r.reason, r.details, r.created_at, r.status, r.reviewed_at, r.decision_note,
            author.username AS reporter, staff.username AS reviewer, r.reviewer_id,
            owner.username AS owner, owner.is_admin AS protected_owner, owner.id AS owner_id,
            COALESCE(p.title, s.name, i.title, n.title, cp.title, h.title, CONCAT('@', u.username)) AS title,
            u.username AS user_key,
            c.public_id AS comment_key, cp.public_id AS parent_key, h.id AS chat_key, m.id AS message_key,
            COALESCE(c.body, m.body) AS excerpt, COALESCE(c.created_at, m.created_at) AS written_at,
            p.public_id AS post_key, s.slug AS space_key, n.slug AS newsletter_key, i.public_id AS issue_key,
            COALESCE(p.user_id, s.owner_id, n.owner_id, c.user_id, m.user_id, u.id) AS current_owner,
            (SELECT COUNT(*) FROM content_reports other WHERE other.kind=r.kind AND other.target_id=r.target_id
               AND other.status='open') AS related
            FROM content_reports r
            LEFT JOIN users author ON author.id=r.reporter_id
            LEFT JOIN users owner ON owner.id=r.owner_id
            LEFT JOIN users staff ON staff.id=r.reviewer_id
            LEFT JOIN users u ON r.kind='user' AND u.id=r.target_id AND u.id=r.owner_id AND u.is_active=1
            LEFT JOIN posts p ON r.kind='post' AND p.id=r.target_id
            LEFT JOIN comments c ON r.kind='comment' AND c.id=r.target_id
            LEFT JOIN posts cp ON cp.id=c.post_id
            LEFT JOIN chats h ON r.kind='chat' AND h.id=r.target_id
            LEFT JOIN chat_messages m ON r.kind='message' AND m.id=r.target_id
            LEFT JOIN spaces s ON r.kind='space' AND s.id=r.target_id
            LEFT JOIN newsletter_issues i ON r.kind='issue' AND i.id=r.target_id AND i.status='published'
            LEFT JOIN newsletters n ON (r.kind='newsletter' AND n.id=r.target_id) OR n.id=i.newsletter_id
            WHERE $filter ORDER BY r.id $order LIMIT " . self::SIZE . " OFFSET $offset";
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        $entries = [];
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $updates = (new ReportHistory($this->db))->events(array_column($rows, 'id'));
        foreach ($rows as $row) {
            $events = $updates[$row['id']] ?? [];
            $row['comments'] = array_values(array_filter($events, static fn(array $e): bool => $e['event_type'] === 'context'));
            $row['withdrawn'] = in_array('withdrawn', array_column($events, 'event_type'), true);
            $key = $row[$row['kind'] . '_key'];
            // A report gives access to the selected text only, never a private conversation URL or key.
            $row['key'] = in_array($row['kind'], ['chat','message'], true) ? null : $key;
            $row['url'] = !$key ? null : match ($row['kind']) {
                'post' => '/posts/' . rawurlencode($key),
                'user' => '/users/' . rawurlencode($key),
                'comment' => '/posts/' . rawurlencode($row['parent_key']) . '#comment-' . rawurlencode($key),
                'chat', 'message' => null,
                'space' => '/spaces/' . rawurlencode($key),
                'newsletter' => '/newsletters/' . rawurlencode($key),
                'issue' => '/newsletters/' . rawurlencode($row['newsletter_key']) . '/issues/' . rawurlencode($key),
            };
            $row['mine'] = (int)$row['reviewer_id'] === (int)$viewer['id'];
            $row['ban_target'] = null;
            if ($row['status'] === 'open' && $key && $row['owner_id'] && $row['current_owner'] == $row['owner_id']) {
                if ($row['kind'] === 'space') $row['ban_target'] = $key;
                elseif (!$row['protected_owner'] && $row['owner_id'] != $viewer['id']) $row['ban_target'] = $row['owner'];
            }
            unset($row['current_owner'], $row['protected_owner'], $row['owner_id'], $row['reviewer_id'],
                $row['message_key'], $row['chat_key'], $row['comment_key'], $row['parent_key'], $row['user_key'],
                $row['post_key'], $row['space_key'], $row['newsletter_key'], $row['issue_key']);
            $entries[] = $row;
        }
        return compact('entries', 'total', 'page', 'pages', 'status', 'kind', 'reason') + ['open' => $this->countOpen()];
    }
}
