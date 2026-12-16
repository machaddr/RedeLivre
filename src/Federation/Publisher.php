<?php

declare(strict_types=1);

namespace RedeLivre\Federation;

use PDO;
use RedeLivre\Models\FederationRepository;
use RuntimeException;

/**
 * Send new text discussions to one explicitly configured peer. Use the existing
 * events table for delivery checkpoints. Each acknowledgement advances one ID.
 */
final class Publisher
{
    private FederationRepository $nodes;

    public function __construct(private PDO $db, private string $domain, private string $algorithm)
    {
        $this->nodes = new FederationRepository($db);
    }

    /** @param callable(string,array,string):void $deliver Throws if the peer did not accept the event. */
    public function publish(string $domain, string $mode, callable $deliver): int
    {
        $peer = $this->nodes->findByDomain($domain);
        if (!$peer || $peer['status'] !== 'active' || $this->domain === $domain) {
            throw new RuntimeException('An active remote peer is required.');
        }
        if (!in_array($mode, ['--from-now', '--include-existing', '--run'], true)) {
            throw new RuntimeException('Choose a delivery mode.');
        }
        $lock = hash('sha256', 'rede-delivery|' . $this->domain . '|' . $domain);
        $get = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        $get->execute([$lock]);
        if ((int)$get->fetchColumn() !== 1) throw new RuntimeException('Another delivery job is running.');
        try {
            return $this->run($peer, $mode, $deliver);
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }

    private function run(array $peer, string $mode, callable $deliver): int
    {
        $lookup = $this->db->prepare("SELECT id, payload FROM federation_events
            WHERE node_id = ? AND event_type = 'delivery.cursor' ORDER BY id DESC LIMIT 1");
        $lookup->execute([$peer['id']]);
        $row = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            if ($mode === '--run') throw new RuntimeException('Choose --from-now or --include-existing once.');
            $cursor = ['posts' => 0, 'comments' => 0, 'start' => 0];
            if ($mode === '--from-now') {
                $cursor['start'] = $cursor['posts'] = (int)$this->db->query('SELECT MAX(id) FROM posts')->fetchColumn();
                $cursor['comments'] = (int)$this->db->query('SELECT MAX(id) FROM comments')->fetchColumn();
            }
            $this->nodes->recordEvent((int)$peer['id'], 'delivery.cursor', $cursor, '', 'processed');
            return 0;
        }
        if ($mode !== '--run') throw new RuntimeException('Delivery already initialised. Use --run.');
        $cursor = json_decode($row['payload'], true, 8, JSON_THROW_ON_ERROR);
        $save = $this->db->prepare("UPDATE federation_events SET payload = ?, processed_at = UTC_TIMESTAMP(),
            status = 'processed' WHERE id = ?");
        $sent = 0;
        $domain = $peer['domain'];
        foreach (['posts', 'comments'] as $stream) {
            $records = $stream === 'posts'
                ? $this->posts($cursor['posts'])
                : $this->comments($cursor['comments'], $cursor['start'], $domain);
            foreach ($records as $record) {
                if ($stream === 'comments' && !$record['remote_post'] && $record['post_id'] > $cursor['posts']) {
                    break; // The post belongs to the next batch.
                }
                $active = $this->nodes->findByDomain($domain);
                if (($active['status'] ?? '') !== 'active' || $active['id'] != $peer['id']) {
                    throw new RuntimeException('Delivery paused by the administrator.');
                }
                $payload = $this->event($stream, $record);
                $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $timestamp = gmdate(DATE_ATOM);
                try {
                    $deliver($domain, [
                        'Content-Type: application/json',
                        'X-RedeLivre-Domain: ' . $this->domain,
                        'X-RedeLivre-Timestamp: ' . $timestamp,
                        'X-RedeLivre-Signature: ' . hash_hmac($this->algorithm, $timestamp . '.' . $json, $active['shared_secret_hash']),
                    ], $json);
                } catch (\Throwable $error) {
                    // Preserve the last successful delivery time and retry from the same ID.
                    $this->db->prepare("UPDATE federation_events SET status = 'failed' WHERE id = ?")->execute([$row['id']]);
                    throw $error;
                }
                $cursor[$stream] = (int)$record['id'];
                $save->execute([json_encode($cursor, JSON_THROW_ON_ERROR), $row['id']]);
                $sent++;
            }
        }
        return $sent;
    }

    private function posts(int $after): array
    {
        $stmt = $this->db->prepare("SELECT p.id, p.title, p.body, p.published_at, u.username, u.display_name,
                s.slug, s.name
            FROM posts p JOIN users u ON u.id = p.user_id LEFT JOIN spaces s ON s.id = p.space_id
            WHERE p.id > ? AND p.is_remote = 0 AND p.visibility = 'public'
              AND (p.space_id IS NULL OR s.visibility = 'public') AND u.is_active = 1 AND u.is_blocked = 0
              AND NOT EXISTS (SELECT 1 FROM instance_bans b WHERE (b.user_id = u.id OR b.space_id = s.id)
                  AND (b.expires_at IS NULL OR b.expires_at > UTC_TIMESTAMP()))
            ORDER BY p.id LIMIT 25");
        $stmt->execute([$after]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function comments(int $after, int $firstPost, string $domain): array
    {
        $stmt = $this->db->prepare("SELECT c.id, c.body, c.created_at, u.username, u.display_name,
                p.id AS post_id, p.is_remote AS remote_post, p.federated_id AS post_key,
                parent.id AS parent_id, parent.is_remote AS remote_parent, parent.federated_id AS parent_key
            FROM comments c JOIN posts p ON p.id = c.post_id JOIN users u ON u.id = c.user_id
            JOIN users author ON author.id = p.user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            LEFT JOIN comments parent ON parent.id = c.parent_comment_id AND parent.post_id = p.id
            WHERE c.id > ? AND c.is_remote = 0 AND p.visibility = 'public'
              AND (p.space_id IS NULL OR s.visibility = 'public') AND u.is_active = 1 AND u.is_blocked = 0
              AND author.is_blocked = 0
              AND NOT EXISTS (SELECT 1 FROM instance_bans b WHERE (b.user_id IN (u.id, author.id) OR b.space_id = s.id)
                  AND (b.expires_at IS NULL OR b.expires_at > UTC_TIMESTAMP()))
              AND ((p.is_remote = 0 AND p.id > ? AND author.is_active = 1) OR (p.is_remote = 1 AND p.federated_source = ?))
              AND (parent.id IS NULL OR parent.is_remote = 0 OR parent.federated_source = ?)
            ORDER BY c.id LIMIT 25");
        $stmt->execute([$after, $firstPost, $domain, $domain]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function event(string $stream, array $row): array
    {
        $data = [
            'id' => (string)$row['id'],
            'author' => ['username' => $row['username'], 'display_name' => $row['display_name']],
            'body' => $row['body'],
        ];
        if ($stream === 'posts') {
            $data['title'] = $row['title'];
            $data['published_at'] = $row['published_at'];
            $data['space'] = $row['slug'] ? ['slug' => $row['slug'], 'name' => $row['name']] : null;
            return ['type' => 'post.published', 'data' => $data];
        }
        $data['created_at'] = $row['created_at'];
        foreach (['post', 'parent'] as $field) {
            if (!$row[$field . '_id']) continue;
            $data[$field . '_id'] = (string)$row[$field . '_id'];
            if ($row['remote_' . $field]) {
                [, $origin, $id] = explode('|', $row[$field . '_key'], 3);
                $data[$field . '_id'] = $id;
                $data[$field . '_origin'] = $origin;
            }
        }
        return ['type' => 'comment.created', 'data' => $data];
    }
}
