<?php

declare(strict_types=1);

namespace RedeLivre\Support;

use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\UserRepository;

/** Present unread categories without loading nine sets of empty results. */
final class NotificationInbox
{
    public function __construct(private NotificationRepository $alerts, private UserRepository $users)
    {
    }

    public function groups(int $userId, array $counts): array
    {
        $groups = [];
        foreach ($counts as $key => $count) {
            if ($count < 1 || $key === 'total') {
                continue;
            }
            [$type, $section, $icon, $events] = match ($key) {
                'follow_requests' => ['request', 'requests', 'user_add', $this->users->listFollowRequestsForTarget($userId)],
                'messages' => ['chat', 'chat', 'comments', $this->alerts->listUnreadChats($userId)],
                'space_posts' => ['space', 'space', 'folder', $this->alerts->listUnreadSpacePosts($userId)],
                'newsletters' => ['newsletter', 'newsletters', 'email', $this->alerts->listUnreadNewsletters($userId)],
                'new_followers' => ['follower', 'followers', 'group', $this->alerts->listNewFollowers($userId)],
                'comments' => ['comment', 'comments', 'comment', $this->alerts->listUnreadComments($userId)],
                'followed_users' => ['followed_user', 'followed_users', 'user', $this->alerts->listUnreadFollowedUsers($userId)],
                'reactions' => ['reaction', 'reactions', 'star', $this->alerts->listUnreadReactions($userId)],
                'mentions' => ['mention', 'mentions', 'user_comment', $this->alerts->listUnreadMentions($userId)],
            };
            if (!$events) {
                continue;
            }
            $rows = array_map(fn(array $event) => $this->row($type, $event), $events);
            // These three categories share one read cursor each. Marking one item
            // also clears older ones, so give the whole category one explicit action.
            $fields = match ($type) {
                'mention' => ['mention_id' => max(array_column($events, 'id'))],
                'follower', 'reaction' => ['cursor_id' => max(array_column($events, 'id'))],
                default => [],
            };
            $title = __('notifications.section.' . $section . '.title');
            $latest = $type === 'request' ? '9999' : max(array_column($rows, 'when'));
            $groups[] = compact('type', 'title', 'icon', 'rows', 'fields', 'count', 'latest');
        }
        usort($groups, static fn($a, $b) => $b['latest'] <=> $a['latest']);
        return $groups;
    }

    private function row(string $type, array $event): array
    {
        $id = (int)$event['id'];
        $when = $event['last_message_at'] ?? $event['last_post_at'] ?? $event['last_issue_at']
            ?? $event['last_comment_at'] ?? $event['created_at'] ?? '';
        $count = (int)($event['unread_count'] ?? 1);
        $name = $event['display_name'] ?? $event['username'] ?? __('notifications.fallback.someone');
        $post = $event['post_public_id'] ?? $event['comment_post_public_id'] ?? null;
        $comment = $event['comment_public_id'] ?? null;
        $permalink = $post ? '/posts/' . $post . ($comment ? '#comment-' . rawurlencode($comment) : '') : null;
        $detail = $event['post_title'] ?? $event['comment_post_title'] ?? '';
        $snippet = mb_strimwidth((string)($event['comment_body'] ?? ''), 0, 130, '…');
        $reaction = $event['reaction'] ?? '';
        [$url, $title, $fields] = match ($type) {
            'chat' => ['/chats/' . ($event['public_id'] ?? $id), $event['title'],
                ['chat_id' => $id, 'cursor_id' => $event['last_message_id']]],
            'space' => ['/spaces/' . $event['slug'], $event['name'],
                ['space_id' => $id, 'cursor_id' => $event['last_post_id']]],
            'newsletter' => ['/newsletters/' . $event['slug'], $event['title'],
                ['newsletter_id' => $id, 'cursor_id' => $event['last_issue_id']]],
            'followed_user' => ['/users/' . $event['username'], $name,
                ['author_id' => $id, 'cursor_id' => $event['last_post_id']]],
            'comment' => ['/posts/' . ($event['public_id'] ?? $id), $event['title'],
                ['post_id' => $id, 'cursor_id' => $event['last_comment_id']]],
            'request' => ['/users/' . $event['username'], __('notifications.section.requests.requested', ['name' => $name]), []],
            'follower' => ['/users/' . $event['username'], __('notifications.section.followers.started_following', ['name' => $name]), []],
            'mention' => [$permalink, __('notifications.section.mentions.mentioned', [
                'name' => $event['actor_display_name'] ?: $event['actor_username'] ?? __('notifications.fallback.someone'),
            ]), []],
            'reaction' => [$permalink, __('notifications.section.reactions.reacted', [
                'name' => $event['reactor_display_name'] ?? $name, 'emoji' => '',
                'label' => Reactions::all()[$reaction]['label'] ?? $reaction,
            ]), []],
        };
        return compact('id', 'url', 'title', 'when', 'count', 'fields', 'detail', 'snippet', 'reaction');
    }
}
