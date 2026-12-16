<?php

declare(strict_types=1);

namespace RedeLivre\Moderation;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use RedeLivre\Core\Application;
use RedeLivre\Models\InstanceBanRepository;
use Throwable;

/** All submissions and decisions go through these checks, including the native application. */
final class ContentReports
{
    public const REASONS = ['spam', 'abuse', 'hate', 'safety', 'privacy', 'other'];
    public const DURATIONS = [1, 7, 30, 0];
    private PDO $db;

    public function __construct(private Application $app)
    {
        $this->db = $app->db();
    }

    private static function field(array $body, string $key, int $limit): string
    {
        $value = $body[$key] ?? '';
        if (!is_string($value) || mb_strlen($value) > $limit || !mb_check_encoding($value, 'UTF-8')) {
            throw new DomainException('reports.invalid');
        }
        return trim($value);
    }

    public function submit(array $actor, string $kind, string $key, array $fields): int
    {
        $reason = self::field($fields, 'reason', 16);
        $details = self::field($fields, 'details', 1000);
        if (!in_array($reason, self::REASONS, true) || ($reason === 'other' && $details === '')) {
            throw new DomainException('reports.invalid');
        }
        $target = ReportTarget::find($this->db, $actor, $kind, $key);
        if (!$target) throw new DomainException('reports.missing');
        $this->db->beginTransaction();
        try {
            // Serialize submissions per member, including simultaneous browser and app requests.
            $lock = $this->db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $lock->execute([$actor['id']]);
            if (!$lock->fetchColumn()) throw new DomainException('reports.missing');
            $find = $this->db->prepare("SELECT id FROM content_reports WHERE reporter_id=? AND kind=? AND target_id=? AND status='open'");
            $find->execute([$actor['id'], $kind, $target['id']]);
            if ($find->fetchColumn()) throw new DomainException('reports.duplicate');
            $rate = $this->db->prepare('SELECT COUNT(*) FROM content_reports WHERE reporter_id=? AND created_at >= UTC_TIMESTAMP() - INTERVAL 1 HOUR');
            $rate->execute([$actor['id']]);
            if ((int)$rate->fetchColumn() >= 12) throw new DomainException('reports.rate');
            $add = $this->db->prepare('INSERT INTO content_reports
                (reporter_id, kind, target_id, owner_id, reason, details, created_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
            $add->execute([$actor['id'], $kind, $target['id'], $target['owner'], $reason, $details]);
            $id = (int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function review(array $actor, int $id, array $fields): void
    {
        if (empty($actor['is_admin'])) throw new DomainException('reports.denied');
        $action = self::field($fields, 'action', 16);
        $note = self::field($fields, 'note', $action === 'ban' ? 255 : 500);
        if (!in_array($action, ['claim', 'release', 'resolve', 'dismiss', 'ban'], true)) {
            throw new DomainException('reports.invalid');
        }
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM content_reports WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row || $row['status'] !== 'open') throw new DomainException('reports.stale');
            $admin = (int)$actor['id'];
            $access = $this->db->prepare('SELECT is_admin FROM users WHERE id=? FOR UPDATE');
            $access->execute([$admin]);
            if (!$access->fetchColumn()) throw new DomainException('reports.denied');
            $assigned = (int)$row['reviewer_id'];
            if ($action === 'claim' || $action === 'release') {
                if (($action === 'claim' && $assigned) || ($action === 'release' && !$assigned)) {
                    throw new DomainException('reports.stale');
                }
                $this->db->prepare('UPDATE content_reports SET reviewer_id=? WHERE id=?')
                    ->execute([$action === 'claim' ? $admin : null, $id]);
            } else {
                if ($assigned && $assigned !== $admin) throw new DomainException('reports.assigned');
                if ($action === 'ban') $this->ban($row, $admin, $fields, $note);
                $status = ['resolve' => 'resolved', 'dismiss' => 'dismissed', 'ban' => 'banned'][$action];
                $this->db->prepare('UPDATE content_reports SET status=?, decision_note=?, reviewer_id=?, reviewed_at=UTC_TIMESTAMP() WHERE id=?')
                    ->execute([$status, $note, $admin, $id]);
            }
            (new ReportHistory($this->db))->record($id, match ($action) {
                'claim' => 'reviewing',
                'release' => 'released',
                default => 'closed',
            });
            $this->app->audit()->log($admin, 'admin.report.' . $action, ['report_id' => $id, 'kind' => $row['kind']]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function ban(array $row, int $admin, array $fields, string $note): void
    {
        $days = $fields['days'] ?? null;
        if ((!is_string($days) && !is_int($days)) || !in_array((string)$days, array_map('strval', self::DURATIONS), true)
            || $note === '') throw new DomainException('reports.ban_invalid');
        $confirm = self::field($fields, 'confirm', 80);
        $until = (int)$days ? (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify("+$days days") : null;

        // A removed item or a change of ownership must never redirect a ban to somebody else.
        $query = match ($row['kind']) {
            'user' => 'SELECT id AS owner_id FROM users WHERE id=? AND is_active=1',
            'post' => 'SELECT user_id AS owner_id FROM posts WHERE id=?',
            'comment' => 'SELECT user_id AS owner_id FROM comments WHERE id=?',
            'message' => 'SELECT user_id AS owner_id FROM chat_messages WHERE id=?',
            'chat' => throw new DomainException('reports.ban_invalid'),
            'space' => 'SELECT owner_id, slug FROM spaces WHERE id=?',
            'newsletter' => 'SELECT owner_id FROM newsletters WHERE id=?',
            'issue' => "SELECT n.owner_id FROM newsletter_issues i JOIN newsletters n ON i.newsletter_id=n.id
                        WHERE i.id=? AND i.status='published'",
        };
        $read = $this->db->prepare($query . ' FOR UPDATE');
        $read->execute([$row['target_id']]);
        $target = $read->fetch();
        if (!$target || (int)$target['owner_id'] !== (int)$row['owner_id']) throw new DomainException('reports.stale');
        $bans = new InstanceBanRepository($this->db);
        if ($row['kind'] === 'space') {
            $space = (int)$row['target_id'];
            if ($confirm !== $target['slug'] || $bans->isSpaceBanned($space)) throw new DomainException('reports.ban_invalid');
            $bans->banSpace($space, $admin, $note, $until);
        } else {
            $owner = (int)$row['owner_id'];
            $account = $this->db->prepare('SELECT username FROM users WHERE id=? AND is_admin=0 FOR UPDATE');
            $account->execute([$owner]);
            if ($confirm !== $account->fetchColumn() || $bans->isUserBanned($owner)
                || !$bans->banUser($owner, $admin, $note, $until)) throw new DomainException('reports.ban_invalid');
        }
    }
}
