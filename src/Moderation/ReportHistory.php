<?php

declare(strict_types=1);

namespace RedeLivre\Moderation;

use DomainException;
use PDO;
use RedeLivre\Http\Request;
use Throwable;

/**
 * Member-side data only. Staff identities, enforcement actions and internal notes
 * are never returned, even to administrators viewing their own reports.
 */
final class ReportHistory
{
    private const SIZE = 10;
    private const MAX_NOTES = 5;
    public const STATES = ['all', 'open', 'reviewing', 'closed', 'withdrawn'];
    private const STATE = "CASE WHEN r.status='open' THEN IF(r.reviewer_id IS NULL,'open','reviewing')
        WHEN EXISTS (SELECT 1 FROM content_report_events ev WHERE ev.report_id=r.id AND ev.event_type='withdrawn')
        THEN 'withdrawn' ELSE 'closed' END";

    public function __construct(private PDO $db) {}

    public function page(
        Request $request,
        array $viewer,
        array $readable = ReportTarget::KINDS,
        array $writable = ReportTarget::KINDS
    ): array {
        $id = (int)$viewer['id'];
        $status = self::choice($request, 'status', self::STATES, 'all');
        $kind = self::choice($request, 'kind', ReportTarget::KINDS);
        $reason = self::choice($request, 'reason', ContentReports::REASONS);
        $order = self::choice($request, 'order', ['newest','oldest'], 'newest');
        $text = $request->query('q', '');
        $q = is_string($text) && mb_check_encoding($text, 'UTF-8') ? mb_substr(trim($text), 0, 100) : '';
        $page = max(1, (int)$request->query('page', 1));
        $state = self::STATE;
        $args = [$id, ...array_values($readable)];
        $slots = implode(',', array_fill(0, count($readable), '?'));
        $channel = $slots === '' ? ' AND 1=0' : " AND r.kind IN ($slots)";
        $totals = $this->db->prepare("SELECT $state AS progress, COUNT(*) AS n
            FROM content_reports r WHERE r.reporter_id=?$channel GROUP BY progress");
        $totals->execute($args);
        $counts = array_fill_keys(self::STATES, 0);
        foreach ($totals->fetchAll(PDO::FETCH_KEY_PAIR) as $value => $count) {
            $counts[$value] = (int)$count;
            $counts['all'] += (int)$count;
        }

        $where = ['r.reporter_id=?' . $channel];
        foreach (['kind' => $kind, 'reason' => $reason] as $column => $filter) {
            if ($filter === '') continue;
            $where[] = "r.$column=?";
            $args[] = $filter;
        }
        if ($status !== 'all') {
            $where[] = "($state)=?";
            $args[] = $status;
        }
        if ($q !== '') {
            if (preg_match('/^#?([0-9]{1,19})$/D', $q, $number)) {
                $where[] = 'r.id=?';
                $args[] = $number[1];
            } else {
                // Literal substring search only within the member's own submissions.
                $where[] = "(LOCATE(?,r.details)>0 OR EXISTS (SELECT 1 FROM content_report_events ev
                    WHERE ev.report_id=r.id AND ev.event_type='context' AND LOCATE(?,ev.message)>0))";
                array_push($args, $q, $q);
            }
        }
        $filter = implode(' AND ', $where);
        $count = $this->db->prepare("SELECT COUNT(*) FROM content_reports r WHERE $filter");
        $count->execute($args);
        $total = (int)$count->fetchColumn();
        $pages = max(1, (int)ceil($total / self::SIZE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::SIZE;
        $direction = $order === 'oldest' ? 'ASC' : 'DESC';
        $query = $this->db->prepare("SELECT r.id,r.kind,r.reason,r.details,r.created_at,r.reviewed_at,
            $state AS status, COALESCE(p.public_id,s.slug,n.slug,i.public_id,c.public_id,u.username,
                IF(m.id IS NULL,h.public_id,CONCAT(h.public_id,':',m.id))) AS target_key
            FROM content_reports r
            LEFT JOIN posts p ON r.kind='post' AND p.id=r.target_id
            LEFT JOIN spaces s ON r.kind='space' AND s.id=r.target_id
            LEFT JOIN newsletters n ON r.kind='newsletter' AND n.id=r.target_id
            LEFT JOIN newsletter_issues i ON r.kind='issue' AND i.id=r.target_id
            LEFT JOIN comments c ON r.kind='comment' AND c.id=r.target_id
            LEFT JOIN users u ON r.kind='user' AND u.id=r.target_id AND u.id=r.owner_id AND u.is_active=1
            LEFT JOIN chat_messages m ON r.kind='message' AND m.id=r.target_id
            LEFT JOIN chats h ON h.id=CASE WHEN r.kind='chat' THEN r.target_id ELSE m.chat_id END
            WHERE $filter ORDER BY r.id $direction LIMIT " . self::SIZE . " OFFSET $offset");
        $query->execute($args);
        $data = $query->fetchAll(PDO::FETCH_ASSOC);
        $events = $this->events(array_column($data, 'id'));
        foreach ($data as &$row) {
            $row['id'] = (int)$row['id'];
            $key = $row['target_key'];
            unset($row['target_key']);
            // Recheck read access now. A Space may have gone private since the original report.
            $item = $key ? ReportTarget::find($this->db, $viewer, $row['kind'], $key) : null;
            $row['key'] = $item ? $key : null;
            $row['title'] = $item['title'] ?? null;
            $row['url'] = $item['url'] ?? null;
            $row['excerpt'] = null;
            if (isset($item['excerpt'])) {
                $text = \RedeLivre\Support\Markdown::summary($item['excerpt'], 150);
                $row['excerpt'] = $text === '' ? __('reports.attachment_only') : $text;
            }
            $timeline = $events[$row['id']] ?? [];
            $notes = count(array_filter($timeline, static fn(array $e): bool => $e['event_type'] === 'context'));
            $canUpdate = in_array($row['kind'], $writable, true);
            $row['can_add'] = $canUpdate && in_array($row['status'], ['open','reviewing'], true) && $notes < self::MAX_NOTES;
            $row['can_withdraw'] = $canUpdate && $row['status'] === 'open';
            if ($row['reviewed_at'] && !$timeline) {
                $timeline[] = ['event_type' => 'closed', 'message' => null, 'created_at' => $row['reviewed_at']];
            }
            $row['events'] = $timeline;
        }
        unset($row);
        $meta = compact('status', 'kind', 'reason', 'q', 'order', 'page', 'pages', 'total', 'counts');
        return compact('data', 'meta');
    }

    private static function choice(Request $request, string $key, array $choices, string $fallback = ''): string
    {
        $value = $request->query($key);
        return in_array($value, $choices, true) ? $value : $fallback;
    }

    /** Fetch a bounded page of case timelines in one query after the caller has checked ownership. */
    public function events(array $ids, bool $notesOnly = false): array
    {
        if (!$ids) return [];
        $slots = implode(',', array_fill(0, count($ids), '?'));
        $filter = $notesOnly ? " AND event_type='context'" : '';
        $stmt = $this->db->prepare("SELECT report_id,event_type,message,created_at
            FROM content_report_events WHERE report_id IN ($slots)$filter ORDER BY id");
        $stmt->execute(array_values($ids));
        return $stmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
    }

    public function update(int $userId, int $reportId, array $fields, array $writable = ReportTarget::KINDS): void
    {
        $action = $fields['action'] ?? '';
        $message = $fields['message'] ?? '';
        if (!in_array($action, ['context','withdraw'], true)) throw new DomainException('reports.invalid');
        if ($action === 'withdraw' && ($fields['confirm'] ?? null) !== 'withdraw') {
            throw new DomainException('reports.confirm_withdraw');
        }
        if ($action === 'context' && (!is_string($message) || !mb_check_encoding($message, 'UTF-8')
            || trim($message) === '' || mb_strlen($message) > 1000)) throw new DomainException('reports.invalid');
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT status, reviewer_id, kind FROM content_reports WHERE id=? AND reporter_id=? FOR UPDATE');
            $stmt->execute([$reportId, $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || !in_array($row['kind'], $writable, true)) throw new DomainException('reports.missing');
            if ($row['status'] !== 'open') throw new DomainException('reports.stale');
            if ($action === 'withdraw') {
                if ($row['reviewer_id'] !== null) throw new DomainException('reports.stale');
                $this->db->prepare("UPDATE content_reports SET status='dismissed', reviewed_at=UTC_TIMESTAMP() WHERE id=?")
                    ->execute([$reportId]);
                $this->record($reportId, 'withdrawn');
            } else {
                $notes = $this->events([$reportId], true)[$reportId] ?? [];
                if (count($notes) >= self::MAX_NOTES) throw new DomainException('reports.note_limit');
                if (in_array(trim($message), array_column($notes, 'message'), true)) throw new DomainException('reports.same_note');
                $this->record($reportId, 'context', trim($message));
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function record(int $id, string $type, ?string $message = null): void
    {
        $this->db->prepare('INSERT INTO content_report_events (report_id,event_type,message,created_at)
            VALUES (?,?,?,UTC_TIMESTAMP())')->execute([$id, $type, $message]);
    }
}
