<?php

namespace RedeLivre\Models;

use PDO;
use RedeLivre\Models\UserRepository;

final class NotificationRepository
{
    /** Re-check access on read so a change of membership also affects old alerts. */
    private const VISIBLE_MENTION = '
        AND (p.visibility <> "private" OR p.user_id = um.mentioned_user_id)
        AND (p.space_id IS NULL OR p.space_id IN (' . SpaceRepository::VISIBLE_IDS . '))
        AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_id = um.actor_user_id AND blocked_user_id = um.mentioned_user_id)
        AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_id = um.mentioned_user_id AND blocked_user_id = um.actor_user_id)';

    /** @var array<int, array<string, bool>> */
    private array $preferenceCache = [];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{messages:int,space_posts:int,new_followers:int,followed_users:int,comments:int,reactions:int,mentions:int,newsletters:int,follow_requests:int,total:int}
     */
    public function unreadCounts(int $userId): array
    {
        $prefs = $this->preferences($userId);
        $messages = $prefs['chat'] ? $this->countUnreadChatMessages($userId) : 0;
        $spaces = $prefs['spaces'] ? $this->countUnreadSpacePosts($userId) : 0;
        $newFollowers = $prefs['new_followers'] ? $this->countUnreadNewFollowers($userId) : 0;
        $followedUsers = $prefs['followed_users'] ? $this->countUnreadFollowedUsers($userId) : 0;
        $comments = $prefs['comments'] ? $this->countUnreadComments($userId) : 0;
        $reactions = $prefs['reactions'] ? $this->countUnreadReactions($userId) : 0;
        $mentions = $prefs['mentions'] ? $this->countUnreadMentions($userId) : 0;
        $newsletters = $prefs['newsletters'] ? $this->countUnreadNewsletters($userId) : 0;

        $userRepo = new UserRepository($this->pdo);
        $followRequests = $userRepo->countFollowRequests($userId);

        return [
            'messages' => $messages,
            'space_posts' => $spaces,
            'new_followers' => $newFollowers,
            'followed_users' => $followedUsers,
            'comments' => $comments,
            'reactions' => $reactions,
            'mentions' => $mentions,
            'newsletters' => $newsletters,
            'follow_requests' => $followRequests,
            'total' => $messages + $spaces + $newFollowers + $followedUsers + $comments + $reactions + $mentions + $newsletters + $followRequests,
        ];
    }

    public function markAllAsRead(int $userId): void
    {
        unset($this->preferenceCache[$userId]);
        $this->pdo->beginTransaction();
        try {
            $this->markChatsAsReadNow($userId);
            $this->markSpacesAsReadNow($userId);
            $this->markCommentsAsReadNow($userId);
            $this->markFollowedUsersAsReadNow($userId);
            $this->markFollowersAsReadNow($userId);
            $this->markReactionsAsReadNow($userId);
            $this->markMentionsAsReadNow($userId);
            $this->markNewslettersAsReadNow($userId);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function recordChatRead(int $chatId, int $userId, ?int $lastMessageId, bool $force = false): void
    {
        if ($lastMessageId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO chat_reads (chat_id, user_id, last_message_id) VALUES (:chat_id, :user_id, :last_message_id)
            ON DUPLICATE KEY UPDATE last_message_id = GREATEST(IFNULL(last_message_id, 0), VALUES(last_message_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':chat_id' => $chatId,
            ':user_id' => $userId,
            ':last_message_id' => $lastMessageId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    public function recordSpaceRead(int $spaceId, int $userId, ?int $lastPostId, bool $force = false): void
    {
        if ($lastPostId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO space_post_reads (space_id, user_id, last_post_id) VALUES (:space_id, :user_id, :last_post_id)
            ON DUPLICATE KEY UPDATE last_post_id = GREATEST(IFNULL(last_post_id, 0), VALUES(last_post_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':space_id' => $spaceId,
            ':user_id' => $userId,
            ':last_post_id' => $lastPostId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    public function recordNewsletterRead(int $newsletterId, int $userId, ?int $lastIssueId, bool $force = false): void
    {
        if ($lastIssueId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        if (NewsletterReadPosition::advance($this->pdo, $newsletterId, $userId, $lastIssueId)) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadChats(int $userId): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['chat']) {
            return [];
        }

        $sql = 'SELECT c.id, c.public_id, c.title, COUNT(*) AS unread_count, MAX(m.created_at) AS last_message_at, MAX(m.id) AS last_message_id
            FROM chat_messages m
            JOIN chats c ON c.id = m.chat_id
            JOIN chat_participants cp ON cp.chat_id = c.id AND cp.user_id = :participant_user
            LEFT JOIN chat_reads cr ON cr.chat_id = c.id AND cr.user_id = :read_user
            WHERE m.user_id <> :message_user
              AND (cr.last_message_id IS NULL OR m.id > cr.last_message_id)
              AND NOT EXISTS (
                  SELECT 1 FROM user_blocks ub
                  WHERE (ub.blocker_id = :participant_user_blocker AND ub.blocked_user_id = m.user_id)
                     OR (ub.blocker_id = m.user_id AND ub.blocked_user_id = :participant_user_blocked)
              )
            GROUP BY c.id, c.public_id, c.title
            ORDER BY last_message_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':participant_user' => $userId,
            ':read_user' => $userId,
            ':message_user' => $userId,
            ':participant_user_blocker' => $userId,
            ':participant_user_blocked' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadSpacePosts(int $userId): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['spaces']) {
            return [];
        }

        $sql = 'SELECT s.id, s.name, s.slug, COUNT(*) AS unread_count, MAX(p.published_at) AS last_post_at, MAX(p.id) AS last_post_id
            FROM posts p
            JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_post_reads spr ON spr.space_id = s.id AND spr.user_id = :read_user
            WHERE p.space_id IS NOT NULL AND p.visibility = "public"
              AND s.id IN (' . SpaceRepository::VISIBLE_IDS . ')
              AND p.user_id <> :author_user
              AND (s.owner_id = :owner_user OR EXISTS (
                  SELECT 1 FROM space_administrators sa WHERE sa.space_id = s.id AND sa.user_id = :admin_user
              ) OR EXISTS (
                  SELECT 1 FROM space_followers sf WHERE sf.space_id = s.id AND sf.user_id = :follower_user
              ))
              AND (spr.last_post_id IS NULL OR p.id > spr.last_post_id)
            GROUP BY s.id, s.name, s.slug
            ORDER BY last_post_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':space_viewer' => $userId,
            ':read_user' => $userId,
            ':author_user' => $userId,
            ':owner_user' => $userId,
            ':admin_user' => $userId,
            ':follower_user' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadNewsletters(int $userId): array
    {
        $prefs = $this->preferences($userId);
        if (empty($prefs['newsletters'])) {
            return [];
        }

        $sql = 'SELECT n.id, n.title, n.slug,
                COUNT(*) AS unread_count,
                MAX(ni.published_at) AS last_issue_at,
                ' . NewsletterReadPosition::LATEST . ' AS last_issue_id
            FROM newsletters n
            JOIN newsletter_issues ni ON ni.newsletter_id = n.id AND ni.status = "published" AND ni.published_at IS NOT NULL
            LEFT JOIN newsletter_reads nr ON nr.newsletter_id = n.id AND nr.user_id = :reader_user
            ' . NewsletterReadPosition::JOIN . '
            WHERE (n.owner_id = :owner_user OR n.visibility = "public" AND EXISTS (
                    SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = :subscriber_user
                ))
              AND ' . NewsletterReadPosition::UNREAD . '
            GROUP BY n.id, n.title, n.slug
            ORDER BY last_issue_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':reader_user' => $userId,
            ':owner_user' => $userId,
            ':subscriber_user' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listNewFollowers(int $userId, int $limit = 50): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['new_followers']) {
            return [];
        }

        $cursor = $this->followerCursor($userId);
        $sql = 'SELECT uf.id, uf.created_at, follower.username, follower.display_name
            FROM user_follows uf
            JOIN users follower ON follower.id = uf.follower_id
            WHERE uf.followed_user_id = :user_id AND uf.id > :cursor
            ORDER BY uf.created_at DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':cursor', $cursor, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadFollowedUsers(int $userId): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['followed_users']) {
            return [];
        }

        $sql = 'SELECT u.id, u.username, u.display_name,
                COUNT(*) AS unread_count,
                MAX(p.published_at) AS last_post_at,
                MAX(p.id) AS last_post_id
            FROM user_follows uf
            JOIN users u ON u.id = uf.followed_user_id
            JOIN posts p ON p.user_id = uf.followed_user_id
            LEFT JOIN user_post_reads upr ON upr.author_id = uf.followed_user_id AND upr.user_id = uf.follower_id
            LEFT JOIN spaces s ON s.id = p.space_id
            WHERE uf.follower_id = :follower_id
              AND p.visibility = "public"
              AND p.user_id <> :exclude_user
              AND (s.visibility IS NULL OR s.visibility = "public")
              AND (upr.last_post_id IS NULL OR p.id > upr.last_post_id)
            GROUP BY u.id, u.username, u.display_name
            ORDER BY last_post_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':follower_id' => $userId,
            ':exclude_user' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadReactions(int $userId, int $limit = 50): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['reactions']) {
            return [];
        }

        $cursor = $this->reactionCursor($userId);
        $sql = 'SELECT l.id, l.created_at, l.reaction, l.post_id, l.comment_id,
                reactor.username AS reactor_username,
                reactor.display_name AS reactor_display_name,
                p.id AS post_target_id,
                p.public_id AS post_public_id,
                p.title AS post_title,
                p.space_id AS post_space_id,
                c.id AS comment_target_id,
                c.public_id AS comment_public_id,
                c.body AS comment_body,
                cp.id AS comment_post_id,
                cp.public_id AS comment_post_public_id,
                cp.title AS comment_post_title
            FROM likes l
            JOIN users reactor ON reactor.id = l.user_id
            LEFT JOIN posts p ON p.id = l.post_id
            LEFT JOIN comments c ON c.id = l.comment_id
            LEFT JOIN posts cp ON cp.id = c.post_id
            WHERE l.id > :cursor
              AND l.user_id <> :reaction_actor
              AND (
                    (l.post_id IS NOT NULL AND p.user_id = :owner_post_user)
                    OR
                    (l.comment_id IS NOT NULL AND c.user_id = :owner_comment_user)
                  )
            ORDER BY l.created_at DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':cursor', $cursor, PDO::PARAM_INT);
        $stmt->bindValue(':reaction_actor', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':owner_post_user', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':owner_comment_user', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll();

        return $results;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadMentions(int $userId, int $limit = 50): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['mentions']) {
            return [];
        }
        $cursor = $this->mentionCursor($userId);
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT um.id, um.created_at, um.post_id, um.comment_id,
                actor.username AS actor_username,
                actor.display_name AS actor_display_name,
                actor.profile_image_path AS actor_profile_image_path,
                p.public_id AS post_public_id,
                p.title AS post_title,
                c.public_id AS comment_public_id,
                c.body AS comment_body,
                cp.public_id AS comment_post_public_id,
                cp.title AS comment_post_title
            FROM user_mentions um
            JOIN users actor ON actor.id = um.actor_user_id
            JOIN posts p ON p.id = um.post_id
            LEFT JOIN comments c ON c.id = um.comment_id AND c.post_id = p.id
            LEFT JOIN posts cp ON cp.id = c.post_id
            WHERE um.mentioned_user_id = :user_id
              AND um.id > :cursor ' . self::VISIBLE_MENTION . '
            ORDER BY um.created_at DESC
            LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':space_viewer', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':cursor', $cursor, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnreadComments(int $userId): array
    {
        $prefs = $this->preferences($userId);
        if (!$prefs['comments']) {
            return [];
        }

        $sql = 'SELECT p.id, p.public_id, p.title, COUNT(*) AS unread_count, MAX(c.created_at) AS last_comment_at, MAX(c.id) AS last_comment_id
            FROM comments c
            JOIN posts p ON p.id = c.post_id
            LEFT JOIN comment_reads cr ON cr.post_id = p.id AND cr.user_id = :read_user
            WHERE p.user_id = :owner_user
              AND c.user_id <> :comment_user
              AND (cr.last_comment_id IS NULL OR c.id > cr.last_comment_id)
            GROUP BY p.id, p.public_id, p.title
            ORDER BY last_comment_at DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':read_user' => $userId,
            ':owner_user' => $userId,
            ':comment_user' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    private function countUnreadChatMessages(int $userId): int
    {
        $sql = 'SELECT COUNT(*)
            FROM chat_messages m
            JOIN chat_participants cp ON cp.chat_id = m.chat_id AND cp.user_id = :participant_user
            LEFT JOIN chat_reads cr ON cr.chat_id = m.chat_id AND cr.user_id = :read_user
            WHERE m.user_id <> :message_user
              AND (cr.last_message_id IS NULL OR m.id > cr.last_message_id)
              AND NOT EXISTS (
                  SELECT 1 FROM user_blocks ub
                  WHERE (ub.blocker_id = :participant_user_blocker AND ub.blocked_user_id = m.user_id)
                     OR (ub.blocker_id = m.user_id AND ub.blocked_user_id = :participant_user_blocked)
              )';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':participant_user' => $userId,
            ':read_user' => $userId,
            ':message_user' => $userId,
            ':participant_user_blocker' => $userId,
            ':participant_user_blocked' => $userId,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadSpacePosts(int $userId): int
    {
        $sql = 'SELECT COUNT(*)
            FROM posts p
            JOIN spaces s ON s.id = p.space_id
            LEFT JOIN space_post_reads spr ON spr.space_id = s.id AND spr.user_id = :read_user
            WHERE p.space_id IS NOT NULL AND p.visibility = "public"
              AND s.id IN (' . SpaceRepository::VISIBLE_IDS . ')
              AND p.user_id <> :author_user
              AND (s.owner_id = :owner_user OR EXISTS (
                  SELECT 1 FROM space_administrators sa WHERE sa.space_id = s.id AND sa.user_id = :admin_user
              ) OR EXISTS (
                  SELECT 1 FROM space_followers sf WHERE sf.space_id = s.id AND sf.user_id = :follower_user
              ))
              AND (spr.last_post_id IS NULL OR p.id > spr.last_post_id)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':space_viewer' => $userId,
            ':read_user' => $userId,
            ':author_user' => $userId,
            ':owner_user' => $userId,
            ':admin_user' => $userId,
            ':follower_user' => $userId,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadFollowedUsers(int $userId): int
    {
        $sql = 'SELECT COUNT(*)
            FROM user_follows uf
            JOIN posts p ON p.user_id = uf.followed_user_id
            LEFT JOIN user_post_reads upr ON upr.author_id = uf.followed_user_id AND upr.user_id = uf.follower_id
            LEFT JOIN spaces s ON s.id = p.space_id
            WHERE uf.follower_id = :follower_id
              AND p.visibility = "public"
              AND p.user_id <> :exclude_user
              AND (s.visibility IS NULL OR s.visibility = "public")
              AND (upr.last_post_id IS NULL OR p.id > upr.last_post_id)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':follower_id' => $userId,
            ':exclude_user' => $userId,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadNewFollowers(int $userId): int
    {
        $cursor = $this->followerCursor($userId);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE followed_user_id = :user_id AND id > :cursor');
        $stmt->execute([
            ':user_id' => $userId,
            ':cursor' => $cursor,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadNewsletters(int $userId): int
    {
        $sql = 'SELECT COUNT(*)
            FROM newsletter_issues ni
            JOIN newsletters n ON n.id = ni.newsletter_id
            LEFT JOIN newsletter_reads nr ON nr.newsletter_id = n.id AND nr.user_id = :reader_user
            ' . NewsletterReadPosition::JOIN . '
            WHERE ni.status = "published"
              AND ni.published_at IS NOT NULL
              AND (n.owner_id = :owner_user OR n.visibility = "public" AND EXISTS (
                    SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = :subscriber_user
                  ))
              AND ' . NewsletterReadPosition::UNREAD;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':reader_user' => $userId,
            ':owner_user' => $userId,
            ':subscriber_user' => $userId,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadComments(int $userId): int
    {
        $sql = 'SELECT COUNT(*)
            FROM comments c
            JOIN posts p ON p.id = c.post_id
            LEFT JOIN comment_reads cr ON cr.post_id = p.id AND cr.user_id = :read_user
            WHERE p.user_id = :owner_user
              AND c.user_id <> :comment_user
              AND (cr.last_comment_id IS NULL OR c.id > cr.last_comment_id)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':read_user' => $userId,
            ':owner_user' => $userId,
            ':comment_user' => $userId,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadReactions(int $userId): int
    {
        $cursor = $this->reactionCursor($userId);
        $sql = 'SELECT COUNT(*)
            FROM likes l
            LEFT JOIN posts p ON p.id = l.post_id
            LEFT JOIN comments c ON c.id = l.comment_id
            WHERE l.id > :cursor
              AND l.user_id <> :reactor_user
              AND (
                    (l.post_id IS NOT NULL AND p.user_id = :owner_user)
                    OR
                    (l.comment_id IS NOT NULL AND c.user_id = :owner_comment_user)
                  )';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':cursor' => $cursor,
            ':reactor_user' => $userId,
            ':owner_user' => $userId,
            ':owner_comment_user' => $userId,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function countUnreadMentions(int $userId): int
    {
        $cursor = $this->mentionCursor($userId);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_mentions um
            JOIN posts p ON p.id = um.post_id
            WHERE um.mentioned_user_id = :user_id AND um.id > :cursor ' . self::VISIBLE_MENTION);
        $stmt->execute([
            ':space_viewer' => $userId,
            ':user_id' => $userId,
            ':cursor' => $cursor,
        ]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /**
     * @return array{chat:bool,spaces:bool,new_followers:bool,followed_users:bool,comments:bool,reactions:bool,mentions:bool,keep_notifications:bool}
     */
    private function preferences(int $userId): array
    {
        if (isset($this->preferenceCache[$userId])) {
            return $this->preferenceCache[$userId];
        }
        $stmt = $this->pdo->prepare('SELECT notify_chat_messages, notify_space_posts, notify_comments, notify_followed_users, notify_reactions, notify_mentions, notify_new_followers, notify_newsletters, keep_notifications FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return $this->preferenceCache[$userId] = [
                'chat' => false,
                'spaces' => false,
                'new_followers' => false,
                'followed_users' => false,
                'comments' => false,
                'reactions' => false,
                'mentions' => false,
                'newsletters' => false,
                'keep_notifications' => false,
            ];
        }

        return $this->preferenceCache[$userId] = [
            'chat' => (bool)$row['notify_chat_messages'],
            'spaces' => (bool)$row['notify_space_posts'],
            'new_followers' => (bool)($row['notify_new_followers'] ?? false),
            'comments' => (bool)$row['notify_comments'],
            'followed_users' => (bool)($row['notify_followed_users'] ?? false),
            'reactions' => (bool)($row['notify_reactions'] ?? false),
            'mentions' => (bool)($row['notify_mentions'] ?? false),
            'newsletters' => (bool)($row['notify_newsletters'] ?? false),
            'keep_notifications' => (bool)($row['keep_notifications'] ?? false),
        ];
    }

    public function recordCommentRead(int $postId, int $userId, ?int $lastCommentId, bool $force = false): void
    {
        if ($lastCommentId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO comment_reads (post_id, user_id, last_comment_id) VALUES (:post_id, :user_id, :last_comment_id)
            ON DUPLICATE KEY UPDATE last_comment_id = GREATEST(IFNULL(last_comment_id, 0), VALUES(last_comment_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':post_id' => $postId,
            ':user_id' => $userId,
            ':last_comment_id' => $lastCommentId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    public function recordUserPostRead(int $authorId, int $userId, ?int $lastPostId, bool $force = false): void
    {
        if ($lastPostId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $followCheck = $this->pdo->prepare('SELECT 1 FROM user_follows WHERE follower_id = :user AND followed_user_id = :author LIMIT 1');
        $followCheck->execute([
            ':user' => $userId,
            ':author' => $authorId,
        ]);
        if (!$followCheck->fetchColumn()) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_post_reads (author_id, user_id, last_post_id) VALUES (:author_id, :user_id, :last_post_id)
            ON DUPLICATE KEY UPDATE last_post_id = GREATEST(IFNULL(last_post_id, 0), VALUES(last_post_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':author_id' => $authorId,
            ':user_id' => $userId,
            ':last_post_id' => $lastPostId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    /**
     * @param string[] $usernames
     */
    public function recordMentionsByUsernames(int $actorId, array $usernames, int $postId, ?int $commentId = null): void
    {
        $postId = (int)$postId;
        if ($postId <= 0) {
            return;
        }
        $normalized = [];
        foreach ($usernames as $username) {
            $candidate = strtolower(trim((string)$username));
            if ($candidate !== '') {
                $normalized[$candidate] = true;
            }
            if (count($normalized) >= 20) {
                break;
            }
        }
        if (empty($normalized)) {
            return;
        }
        $list = array_keys($normalized);
        $placeholders = implode(',', array_fill(0, count($list), '?'));
        $sql = 'SELECT id, username, notify_mentions FROM users WHERE username IN (' . $placeholders . ')';
        $stmt = $this->pdo->prepare($sql);
        foreach ($list as $index => $username) {
            $stmt->bindValue($index + 1, $username, PDO::PARAM_STR);
        }
        $stmt->execute();
        $targets = [];
        while ($row = $stmt->fetch()) {
            $notify = array_key_exists('notify_mentions', $row) ? (bool)$row['notify_mentions'] : true;
            $userId = (int)$row['id'];
            if (!$notify || $userId === $actorId) {
                continue;
            }
            $targets[$userId] = true;
        }
        if (empty($targets)) {
            return;
        }
        $userRepo = new UserRepository($this->pdo);
        $targetIds = array_keys($targets);
        $blockingMap = $userRepo->blockingMap($actorId, $targetIds);
        $blockedByMap = $userRepo->blockedByMap($actorId, $targetIds);
        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO user_mentions (mentioned_user_id, actor_user_id, post_id, comment_id, target_hash)
            VALUES (:mentioned_user_id, :actor_user_id, :post_id, :comment_id, :target_hash)'
        );
        foreach ($targetIds as $targetId) {
            if (!empty($blockingMap[$targetId]) || !empty($blockedByMap[$targetId])) {
                continue;
            }
            $hash = hash('sha256', $targetId . ':' . $actorId . ':' . $postId . ':' . ($commentId ?? 0));
            $insert->execute([
                ':mentioned_user_id' => $targetId,
                ':actor_user_id' => $actorId,
                ':post_id' => $postId,
                ':comment_id' => $commentId,
                ':target_hash' => $hash,
            ]);
        }
    }

    private function reactionCursor(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT last_like_id FROM reaction_reads WHERE user_id = :user LIMIT 1');
        $stmt->execute([':user' => $userId]);
        $value = $stmt->fetchColumn();
        return $value !== false ? (int)$value : 0;
    }

    private function mentionCursor(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT last_mention_id FROM mention_reads WHERE user_id = :user LIMIT 1');
        $stmt->execute([':user' => $userId]);
        $value = $stmt->fetchColumn();
        return $value !== false ? (int)$value : 0;
    }

    public function recordReactionsRead(int $userId, int $likeId, bool $force = false): void
    {
        if ($likeId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO reaction_reads (user_id, last_like_id) VALUES (:user, :like_id)
            ON DUPLICATE KEY UPDATE last_like_id = GREATEST(IFNULL(last_like_id, 0), VALUES(last_like_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user' => $userId,
            ':like_id' => $likeId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    public function recordMentionsRead(int $userId, int $mentionId, bool $force = false): void
    {
        if ($mentionId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO mention_reads (user_id, last_mention_id) VALUES (:user, :mention_id)
            ON DUPLICATE KEY UPDATE last_mention_id = GREATEST(IFNULL(last_mention_id, 0), VALUES(last_mention_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user' => $userId,
            ':mention_id' => $mentionId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    private function markChatsAsReadNow(int $userId): void
    {
        $sql = 'INSERT INTO chat_reads (chat_id, user_id, last_message_id)
            SELECT c.id, ?, MAX(m.id)
            FROM chats c
            JOIN chat_participants cp ON cp.chat_id = c.id AND cp.user_id = ?
            JOIN chat_messages m ON m.chat_id = c.id
            GROUP BY c.id
            ON DUPLICATE KEY UPDATE last_message_id = GREATEST(IFNULL(last_message_id, 0), VALUES(last_message_id)),
                updated_at = CURRENT_TIMESTAMP';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId]);
    }

    private function markSpacesAsReadNow(int $userId): void
    {
        $sql = 'INSERT INTO space_post_reads (space_id, user_id, last_post_id)
            SELECT s.id, ?, MAX(p.id)
            FROM spaces s
            JOIN posts p ON p.space_id = s.id
            WHERE p.space_id IS NOT NULL
              AND (
                    s.owner_id = ?
                    OR EXISTS (SELECT 1 FROM space_administrators sa WHERE sa.space_id = s.id AND sa.user_id = ?)
                    OR EXISTS (SELECT 1 FROM space_followers sf WHERE sf.space_id = s.id AND sf.user_id = ?)
                  )
            GROUP BY s.id
            ON DUPLICATE KEY UPDATE last_post_id = GREATEST(IFNULL(last_post_id, 0), VALUES(last_post_id)),
                updated_at = CURRENT_TIMESTAMP';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId, $userId, $userId]);
    }

    private function markCommentsAsReadNow(int $userId): void
    {
        $sql = 'INSERT INTO comment_reads (post_id, user_id, last_comment_id)
            SELECT p.id, ?, MAX(c.id)
            FROM posts p
            JOIN comments c ON c.post_id = p.id
            WHERE p.user_id = ?
            GROUP BY p.id
            ON DUPLICATE KEY UPDATE last_comment_id = GREATEST(IFNULL(last_comment_id, 0), VALUES(last_comment_id)),
                updated_at = CURRENT_TIMESTAMP';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId]);
    }

    private function markFollowedUsersAsReadNow(int $userId): void
    {
        $sql = 'INSERT INTO user_post_reads (author_id, user_id, last_post_id)
            SELECT uf.followed_user_id, ?, MAX(p.id)
            FROM user_follows uf
            JOIN posts p ON p.user_id = uf.followed_user_id
            LEFT JOIN spaces s ON s.id = p.space_id
            WHERE uf.follower_id = ?
              AND p.visibility = "public"
              AND p.user_id <> ?
              AND (s.visibility IS NULL OR s.visibility = "public")
            GROUP BY uf.followed_user_id
            ON DUPLICATE KEY UPDATE last_post_id = GREATEST(IFNULL(last_post_id, 0), VALUES(last_post_id)),
                updated_at = CURRENT_TIMESTAMP';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId, $userId]);
    }

    private function markNewslettersAsReadNow(int $userId): void
    {
        $sql = 'INSERT INTO newsletter_reads (newsletter_id, user_id, last_issue_id)
            SELECT n.id, ?, ni.id
            FROM newsletters n
            JOIN newsletter_issues ni ON ni.id = ' . NewsletterReadPosition::LATEST . '
            WHERE n.owner_id = ?
               OR (n.visibility = "public" AND EXISTS (
                   SELECT 1 FROM newsletter_subscribers ns WHERE ns.newsletter_id = n.id AND ns.user_id = ?))
            ON DUPLICATE KEY UPDATE last_issue_id = VALUES(last_issue_id)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId, $userId]);
    }

    private function markFollowersAsReadNow(int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT MAX(id) FROM user_follows WHERE followed_user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);
        $maxId = $stmt->fetchColumn();
        if ($maxId === null) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO follower_reads (user_id, last_follow_id)
            VALUES (:user_id, :follow_id)
            ON DUPLICATE KEY UPDATE last_follow_id = VALUES(last_follow_id), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':follow_id' => (int)$maxId,
        ]);
    }

    private function markReactionsAsReadNow(int $userId): void
    {
        $sql = 'SELECT MAX(l.id) AS max_id
            FROM likes l
            LEFT JOIN posts p ON p.id = l.post_id
            LEFT JOIN comments c ON c.id = l.comment_id
            WHERE (l.post_id IS NOT NULL AND p.user_id = ?)
               OR (l.comment_id IS NOT NULL AND c.user_id = ?)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId, $userId]);
        $maxId = $stmt->fetchColumn();
        if ($maxId === null) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO reaction_reads (user_id, last_like_id)
            VALUES (:user_id, :like_id)
            ON DUPLICATE KEY UPDATE last_like_id = VALUES(last_like_id), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':like_id' => (int)$maxId,
        ]);
    }

    private function markMentionsAsReadNow(int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT MAX(id) FROM user_mentions WHERE mentioned_user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);
        $maxId = $stmt->fetchColumn();
        if ($maxId === null) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO mention_reads (user_id, last_mention_id)
            VALUES (:user_id, :mention_id)
            ON DUPLICATE KEY UPDATE last_mention_id = VALUES(last_mention_id), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':mention_id' => (int)$maxId,
        ]);
    }


    private function followerCursor(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT last_follow_id FROM follower_reads WHERE user_id = :user LIMIT 1');
        $stmt->execute([':user' => $userId]);
        $value = $stmt->fetchColumn();
        return $value !== false ? (int)$value : 0;
    }

    public function recordFollowerRead(int $userId, int $followId, bool $force = false): void
    {
        if ($followId === null) {
            return;
        }
        if (!$force && $this->shouldKeepNotifications($userId)) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO follower_reads (user_id, last_follow_id) VALUES (:user, :follow_id)
            ON DUPLICATE KEY UPDATE last_follow_id = GREATEST(IFNULL(last_follow_id, 0), VALUES(last_follow_id)), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user' => $userId,
            ':follow_id' => $followId,
        ]);
        if ($stmt->rowCount()) {
            \RedeLivre\Live\LiveUpdates::readChanged();
        }
    }

    private function shouldKeepNotifications(int $userId): bool
    {
        $prefs = $this->preferences($userId);
        return !empty($prefs['keep_notifications']);
    }
}
