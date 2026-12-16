<?php

declare(strict_types=1);

namespace RedeLivre\Models;

use PDO;
use RedeLivre\Http\Request;
use RedeLivre\Support\Markdown;

/** A member's home tab. Publication access and read cursors are shared by HTML and API clients. */
final class NewsletterInbox
{
    public const SECTIONS = ['subscriptions', 'unread', 'owned'];
    public static function orders(string $section): array
    {
        return ['recent', 'title', $section === 'owned' ? 'draft' : 'unread'];
    }

    public function __construct(private PDO $db) {}

    public static function filters(Request $request): array
    {
        $section = $request->query('section');
        $section = in_array($section, self::SECTIONS, true) ? $section : 'subscriptions';
        $order = $request->query('order');
        $text = $request->query('q');
        return [
            'section' => $section,
            'order' => in_array($order, self::orders($section), true) ? $order : 'recent',
            'q' => is_string($text) && mb_check_encoding($text, 'UTF-8') ? mb_substr(trim($text), 0, 100) : '',
            'page' => min(100000, max(1, (int)$request->query('page', 1))),
        ];
    }

    public function page(int $userId, array $filters, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $section = $filters['section'];
        $order = $filters['order'];
        $q = $filters['q'];
        $page = $filters['page'];
        $cursor = NewsletterReadPosition::JOIN;
        $latest = NewsletterReadPosition::LATEST;
        $subscribed = " FROM newsletter_subscribers ns
            JOIN newsletters n ON n.id=ns.newsletter_id
            LEFT JOIN newsletter_reads nr ON nr.user_id=ns.user_id AND nr.newsletter_id=n.id
            $cursor
            WHERE ns.user_id=? AND (n.visibility='public' OR n.owner_id=?)";
        $published = "ni.newsletter_id=n.id AND ni.status='published' AND ni.published_at IS NOT NULL";
        $unread = $published . " AND " . NewsletterReadPosition::UNREAD;
        $totals = $this->db->prepare("SELECT COUNT(*) AS subscriptions,
            COALESCE(SUM(EXISTS(SELECT 1 FROM newsletter_issues ni WHERE $unread)),0) AS unread,
            (SELECT COUNT(*) FROM newsletters owned WHERE owned.owner_id=?) AS owned $subscribed");
        $totals->execute([$userId, $userId, $userId]);
        $counts = array_map('intval', $totals->fetch(PDO::FETCH_ASSOC));

        $owned = $section === 'owned';
        $where = $owned ? 'n.owner_id=?' : "ns.id IS NOT NULL AND (n.visibility='public' OR n.owner_id=?)";
        if ($section === 'unread') $where .= " AND EXISTS(SELECT 1 FROM newsletter_issues ni WHERE $unread)";
        $args = [$userId, $userId, $userId];
        $from = " FROM newsletters n
            JOIN users u ON u.id=n.owner_id
            LEFT JOIN newsletter_subscribers ns ON ns.newsletter_id=n.id AND ns.user_id=?
            LEFT JOIN newsletter_reads nr ON nr.newsletter_id=n.id AND nr.user_id=?
            $cursor
            LEFT JOIN newsletter_issues last_issue ON last_issue.id=$latest";
        // Never select private drafts on a reader's query. Both shortcuts
        // need only a title and public identifier, never another issue body.
        $shortcut = $owned
            ? "SELECT ni.id FROM newsletter_issues ni WHERE ni.newsletter_id=n.id AND ni.status='draft'
                ORDER BY ni.updated_at DESC,ni.id DESC LIMIT 1"
            : "SELECT ni.id FROM newsletter_issues ni WHERE $unread ORDER BY ni.published_at,ni.id LIMIT 1";
        $joinShortcut = " LEFT JOIN newsletter_issues shortcut ON shortcut.id=($shortcut)";
        $total = $counts[$section];
        if ($q !== '') {
            $where .= " AND (LOCATE(?,n.title)>0 OR LOCATE(?,u.display_name)>0 OR LOCATE(?,CONCAT('@',u.username))>0
                OR LOCATE(?,last_issue.title)>0 OR LOCATE(?,n.description)>0";
            array_push($args, $q, $q, $q, $q, $q);
            $countFrom = $from;
            if ($owned) {
                $countFrom .= $joinShortcut;
                $where .= " OR LOCATE(?,shortcut.title)>0";
                $args[] = $q;
            }
            $where .= ")";
            $count = $this->db->prepare("SELECT COUNT(*) $countFrom WHERE $where");
            $count->execute($args);
            $total = (int)$count->fetchColumn();
        }
        $pages = max(1, (int)ceil($total / $limit));
        $page = min($pages, $page);
        $offset = ($page - 1) * $limit;
        $sort = match ($order) {
            'title' => 'n.title, n.id',
            'unread' => 'unread_count DESC, last_issue.published_at DESC, n.id DESC',
            'draft' => 'shortcut.updated_at DESC, last_issue.published_at DESC, n.id DESC',
            default => 'last_issue.published_at DESC, n.id DESC',
        };
        $query = $this->db->prepare("SELECT n.id,n.owner_id,n.slug,n.title,n.description,n.about,n.visibility,
            n.cover_image_path,n.subscribers_count,u.username AS owner_username,u.display_name AS owner_display_name,
            ns.id IS NOT NULL AS is_subscribed, ns.created_at AS subscribed_at,
            (SELECT COUNT(*) FROM newsletter_issues ni WHERE $published) AS issues_count,
            (SELECT COUNT(*) FROM newsletter_issues ni WHERE $unread) AS unread_count,
            last_issue.published_at AS last_published_at, last_issue.title AS issue_title,
            last_issue.public_id AS issue_key, LEFT(last_issue.body,1200) AS issue_body,
            shortcut.public_id AS shortcut_key, shortcut.title AS shortcut_title
            $from $joinShortcut WHERE $where ORDER BY $sort LIMIT $limit OFFSET $offset");
        $query->execute($args);
        $data = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['can_manage'] = (int)$row['owner_id'] === $userId;
            $row['latest_issue'] = !$row['issue_key'] ? null : [
                'public_id' => $row['issue_key'],
                'newsletter_slug' => $row['slug'],
                'title' => $row['issue_title'],
                'published_at' => $row['last_published_at'],
                'excerpt' => Markdown::summary((string)$row['issue_body'], 205),
            ];
            if ($row['shortcut_key'] && ($owned || $row['unread_count'] > 1)) {
                $row[$owned ? 'latest_draft' : 'oldest_unread'] = [
                    'public_id' => $row['shortcut_key'], 'title' => $row['shortcut_title'],
                ];
            }
            unset($row['issue_key'], $row['issue_title'], $row['issue_body'], $row['shortcut_key'], $row['shortcut_title']);
            $data[] = $row;
        }
        $meta = compact('section', 'order', 'q', 'page', 'pages', 'total', 'limit', 'counts');
        $meta['count'] = count($data);
        return compact('data', 'meta');
    }

    /** Do not acknowledge an issue delivered while the reader had this page open. */
    public function markRead(int $userId, string $slug, string $issue): bool
    {
        $query = $this->db->prepare("SELECT n.id, i.id AS issue_id FROM newsletters n
            JOIN newsletter_issues i ON i.newsletter_id=n.id
            WHERE n.slug=? AND i.public_id=? AND i.status='published' AND i.published_at IS NOT NULL
              AND (n.owner_id=? OR (n.visibility='public' AND EXISTS (
                SELECT 1 FROM newsletter_subscribers ns WHERE ns.user_id=? AND ns.newsletter_id=n.id)))");
        $query->execute([$slug, $issue, $userId, $userId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) return false;
        (new NotificationRepository($this->db))->recordNewsletterRead((int)$row['id'], $userId, (int)$row['issue_id'], true);
        return true;
    }
}
