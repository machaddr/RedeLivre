<?php

declare(strict_types=1);

namespace RedeLivre\Moderation;

use PDO;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\SpaceAccess;

/** Resolve the same public identifiers as the reader pages. Clients never supply a ban target. */
final class ReportTarget
{
    public const KINDS = ['post', 'user', 'space', 'newsletter', 'issue', 'comment', 'chat', 'message'];

    public static function find(PDO $db, array $viewer, string $kind, string $key): ?array
    {
        if ($key === '' || strlen($key) > 160) return null;
        if ($kind === 'user') {
            $stmt = $db->prepare('SELECT id, username FROM users WHERE username=? AND id<>? AND is_active=1');
            $stmt->execute([$key, $viewer['id']]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$profile) return null;
            return self::item($profile, 'id', '@' . $profile['username'], '/users/' . rawurlencode($profile['username']));
        }
        if ($kind === 'comment') {
            $stmt = $db->prepare('SELECT c.id,c.body,c.user_id,c.public_id,p.public_id AS post_key
                FROM comments c JOIN posts p ON p.id=c.post_id WHERE c.public_id=?');
            $stmt->execute([$key]);
            $comment = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$comment) return null;
            $parent = self::find($db, $viewer, 'post', $comment['post_key']);
            if (!$parent) return null;
            return self::item($comment, 'user_id', $parent['title'],
                $parent['url'] . '#comment-' . rawurlencode($comment['public_id'])) + ['excerpt' => $comment['body']];
        }
        if ($kind === 'chat' || $kind === 'message') {
            $parts = explode(':', $key);
            if ($kind === 'message' && (count($parts) !== 2 || !preg_match('/^[1-9][0-9]{0,18}$/D', $parts[1]))) return null;
            if ($kind === 'chat' && count($parts) !== 1) return null;
            $stmt = $db->prepare('SELECT c.id,c.owner_id,c.title,c.public_id FROM chats c
                JOIN chat_participants cp ON cp.chat_id=c.id AND cp.user_id=? WHERE c.public_id=?');
            $stmt->execute([$viewer['id'], $parts[0]]);
            $chat = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$chat) return null;
            $url = '/chats/' . rawurlencode($chat['public_id']);
            if ($kind === 'chat') return self::item($chat, 'owner_id', $chat['title'], $url);
            $stmt = $db->prepare('SELECT id,user_id,body FROM chat_messages WHERE id=? AND chat_id=?');
            $stmt->execute([$parts[1], $chat['id']]);
            $message = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$message) return null;
            return self::item($message, 'user_id', $chat['title'], $url . '#message-' . (int)$message['id'])
                + ['excerpt' => $message['body']];
        }
        $spaces = new SpaceRepository($db);
        if ($kind === 'post') {
            $post = (new PostRepository($db))->findByPublicId($key);
            if (!$post || !SpaceAccess::postVisibleTo($post, $viewer)) return null;
            if ($post['space_id']) {
                $space = $spaces->findById((int)$post['space_id']);
                if (!$space || !SpaceAccess::canView($viewer, $space, $spaces)) return null;
            }
            return self::item($post, 'user_id', $post['title'], '/posts/' . rawurlencode($post['public_id']));
        }
        if ($kind === 'space') {
            $space = $spaces->findBySlug($key);
            if (!$space || !empty($space['archived']) || !SpaceAccess::canView($viewer, $space, $spaces)) return null;
            return self::item($space, 'owner_id', $space['name'], '/spaces/' . rawurlencode($space['slug']));
        }
        if (!in_array($kind, ['newsletter', 'issue'], true)) return null;
        $letters = new NewsletterRepository($db);
        if ($kind === 'issue') {
            $lookup = $db->prepare("SELECT newsletter_id FROM newsletter_issues WHERE public_id = ? AND status = 'published'");
            $lookup->execute([$key]);
            $letter = $letters->findById((int)$lookup->fetchColumn(), (int)$viewer['id']);
        } else {
            $letter = $letters->findBySlug($key, (int)$viewer['id']);
        }
        if (!$letter || ($letter['visibility'] !== 'public' && (int)$viewer['id'] !== (int)$letter['owner_id'])) return null;
        $path = '/newsletters/' . rawurlencode($letter['slug']);
        if ($kind === 'newsletter') return self::item($letter, 'owner_id', $letter['title'], $path);
        $issue = $letters->findIssueByPublicId((int)$letter['id'], $key);
        if (!$issue || $issue['status'] !== 'published') return null;
        $issue['owner_id'] = $letter['owner_id'];
        return self::item($issue, 'owner_id', $issue['title'], $path . '/issues/' . rawurlencode($issue['public_id']));
    }

    private static function item(array $row, string $field, string $title, string $url): array
    {
        return ['id' => (int)$row['id'], 'owner' => (int)$row[$field], 'title' => $title, 'url' => $url];
    }
}
