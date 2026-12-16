<?php

namespace RedeLivre\Support\Api;

use RedeLivre\Documents\ConversationFile;
use RedeLivre\Documents\PostDocument;

use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Timezones;
use function config;

final class Formatter
{
    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public static function user(array $user): array
    {
        return [
            'id' => (int)$user['id'],
            'username' => (string)$user['username'],
            'display_name' => (string)($user['display_name'] ?? $user['username']),
            'bio' => $user['bio'],
            'homepage_url' => $user['homepage_url'],
            'profile_tagline' => $user['profile_tagline'],
            'timezone' => $user['timezone'] ?? 'UTC',
            'locale' => isset($user['locale']) && is_string($user['locale']) ? strtolower($user['locale']) : null,
            'is_private' => (bool)($user['require_follow_request'] ?? false),
            'created_at' => self::formatDate($user['created_at'] ?? null),
            'profile_image_url' => self::assetUrl($user['profile_image_path'] ?? null),
            'profile_cover_url' => self::assetUrl($user['profile_cover_path'] ?? null),
            'profile_layout' => isset($user['profile_layout']) && in_array($user['profile_layout'], ['classic', 'spotlight', 'magazine'], true)
                ? (string)$user['profile_layout']
                : 'classic',
            'profile_accent_color' => isset($user['profile_accent_color']) && is_string($user['profile_accent_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $user['profile_accent_color'])
                ? strtolower($user['profile_accent_color'])
                : null,
            'is_admin' => !empty($user['is_admin']),
        ];
    }

    /**
     * @param array<string,mixed> $space
     * @return array<string,mixed>
     */
    public static function space(array $space): array
    {
        return [
            'id' => (int)$space['id'],
            'name' => (string)$space['name'],
            'slug' => (string)$space['slug'],
            'description' => $space['description'],
            'visibility' => (string)$space['visibility'],
            'is_archived' => !empty($space['archived']),
            'followers_count' => isset($space['followers_count']) ? (int)$space['followers_count'] : null,
            'created_at' => self::formatDate($space['created_at'] ?? null),
            'image_url' => self::assetUrl($space['image_path'] ?? null),
            'is_following' => isset($space['is_following']) ? (bool)$space['is_following'] : false,
            'owner' => [
                'username' => $space['owner_username'] ?? null,
                'display_name' => $space['owner_display_name'] ?? null,
            ],
            'folders' => isset($space['folders']) && is_array($space['folders'])
                ? array_map(static function ($folder) {
                    return [
                        'id' => isset($folder['id']) ? (int)$folder['id'] : null,
                        'name' => $folder['name'] ?? null,
                        'slug' => $folder['slug'] ?? null,
                        'description' => $folder['description'] ?? null,
                        'sort_order' => isset($folder['sort_order']) ? (int)$folder['sort_order'] : 0,
                    ];
                }, $space['folders'])
                : [],
        ];
    }

    /**
     * @param array<string,mixed> $space
     * @return array<string,mixed>
     */
    public static function spaceSummary(array $space): array
    {
        return [
            'id' => (int)$space['id'],
            'name' => (string)$space['name'],
            'slug' => (string)$space['slug'],
            'visibility' => isset($space['visibility']) ? (string)$space['visibility'] : 'public',
            'is_archived' => !empty($space['archived']),
            'image_url' => self::assetUrl($space['image_path'] ?? null),
            'owner' => [
                'username' => $space['owner_username'] ?? null,
                'display_name' => $space['owner_display_name'] ?? null,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $newsletter
     * @return array<string,mixed|null>
     */
    public static function newsletter(array $newsletter): array
    {
        $baseUrl = rtrim((string)config('app.base_url'), '/');
        return [
            'id' => (int)$newsletter['id'],
            'slug' => (string)$newsletter['slug'],
            'title' => (string)$newsletter['title'],
            'description' => $newsletter['description'],
            'about' => $newsletter['about'],
            'visibility' => (string)($newsletter['visibility'] ?? 'public'),
            'cover_image_url' => self::assetUrl($newsletter['cover_image_path'] ?? null),
            'subscribers_count' => isset($newsletter['subscribers_count']) ? (int)$newsletter['subscribers_count'] : 0,
            'issues_count' => isset($newsletter['issues_count']) ? (int)$newsletter['issues_count'] : null,
            'last_published_at' => self::formatDate($newsletter['last_published_at'] ?? null),
            'owner' => [
                'username' => $newsletter['owner_username'] ?? null,
                'display_name' => $newsletter['owner_display_name'] ?? null,
            ],
            'is_subscribed' => !empty($newsletter['is_subscribed']),
            'can_manage' => !empty($newsletter['can_manage']),
            'url' => $baseUrl . '/newsletters/' . $newsletter['slug'],
            'rss_url' => $baseUrl . '/newsletters/' . $newsletter['slug'] . '/rss',
        ];
    }

    /**
     * @param array<string,mixed> $stats
     * @return array<string,int|string|null>
     */
    public static function newsletterStats(array $stats): array
    {
        $avgWordCount = isset($stats['avg_word_count']) ? (int)$stats['avg_word_count'] : 0;
        $avgReadMinutes = $avgWordCount > 0 ? max(1, (int)ceil($avgWordCount / 200)) : 0;
        return [
            'total_issues' => (int)($stats['total_issues'] ?? 0),
            'published_issues' => (int)($stats['published_issues'] ?? 0),
            'draft_issues' => (int)($stats['draft_issues'] ?? 0),
            'issues_last_30_days' => (int)($stats['issues_last_30_days'] ?? 0),
            'total_subscribers' => (int)($stats['total_subscribers'] ?? 0),
            'subscribers_last_30_days' => (int)($stats['subscribers_last_30_days'] ?? 0),
            'avg_word_count' => $avgWordCount,
            'avg_read_minutes' => $avgReadMinutes,
            'last_published_at' => self::formatDate($stats['last_published_at'] ?? null),
        ];
    }

    /**
     * @param array<string,mixed> $subscriber
     * @return array<string,mixed>
     */
    public static function newsletterSubscriber(array $subscriber): array
    {
        return [
            'username' => $subscriber['username'] ?? null,
            'display_name' => $subscriber['display_name'] ?? ($subscriber['username'] ?? null),
            'email' => $subscriber['email'] ?? null,
            'joined_at' => self::formatDate($subscriber['created_at'] ?? null),
        ];
    }

    /**
     * @param array<string,mixed> $issue
     * @return array<string,mixed|null>
     */
    public static function newsletterIssue(array $issue, bool $includeBody = false): array
    {
        $payload = [
            'id' => isset($issue['id']) ? (int)$issue['id'] : null,
            'public_id' => $issue['public_id'] ?? null,
            'title' => (string)($issue['title'] ?? ''),
            'excerpt' => $issue['excerpt'] ?? (isset($issue['body']) ? self::excerpt((string)$issue['body']) : null),
            'status' => $issue['status'] ?? 'published',
            'published_at' => self::formatDate($issue['published_at'] ?? null),
            'created_at' => self::formatDate($issue['created_at'] ?? null),
            'updated_at' => self::formatDate($issue['updated_at'] ?? null),
            'url' => (isset($issue['newsletter_slug'], $issue['public_id']))
                ? rtrim((string)config('app.base_url'), '/') . '/newsletters/' . $issue['newsletter_slug'] . '/issues/' . $issue['public_id']
                : null,
        ];

        if ($includeBody) {
            $payload['body'] = (string)($issue['body'] ?? '');
        }

        return $payload;
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private static function attachment(string $key, string $endpoint): ?array
    {
        $info = PostDocument::metadata($key);
        if (!$info) return null;
        return [
            'path' => 'api/v1/' . $endpoint, 'name' => $info['name'], 'type' => $info['type'],
            'kind' => $info['kind'] ?? 'document', 'bytes' => $info['bytes'],
        ];
    }

    public static function post(array $post, bool $includeBody = false): array
    {
        $authorTimezone = Timezones::resolve($post['author_timezone'] ?? null, config('app.default_timezone', 'UTC'));
        $payload = [
            'id' => (int)$post['id'],
            'public_id' => (string)$post['public_id'],
            'attachment' => self::attachment($post['public_id'], 'posts/' . rawurlencode($post['public_id']) . '/document'),
            'title' => (string)$post['title'],
            'excerpt' => self::excerpt((string)$post['body']),
            'visibility' => (string)$post['visibility'],
            'published_at' => self::formatDate($post['published_at'] ?? null),
            'updated_at' => self::formatDate($post['updated_at'] ?? null),
            'image_url' => self::assetUrl($post['image_path'] ?? null),
            'timezone' => $authorTimezone,
            'published_at_local' => self::formatLocal($post['published_at'] ?? null, $authorTimezone),
            'updated_at_local' => self::formatLocal($post['updated_at'] ?? null, $authorTimezone),
            'author' => [
                'username' => $post['username'] ?? null,
                'display_name' => $post['display_name'] ?? null,
                'profile_image_url' => self::assetUrl($post['profile_image_path'] ?? null),
            ],
            'space' => null,
            'comments_count' => isset($post['comments_count']) ? (int)$post['comments_count'] : 0,
        ];

        // The short excerpt collapses line breaks and strips tags. Preserve source
        // for fenced snippets so the mobile feed can use the full Markdown renderer.
        if ($includeBody || preg_match('/(?:^|\n) {0,3}(?:`{3,}|~{3,})/', (string)$post['body'])) {
            $payload['body'] = (string)$post['body'];
        }

        if (!empty($post['space_id'])) {
            $payload['space'] = [
                'id' => (int)$post['space_id'],
                'name' => $post['space_name'] ?? null,
                'slug' => $post['space_slug'] ?? null,
                'visibility' => $post['space_visibility'] ?? null,
            ];
        }

        if (!empty($post['folder_id'])) {
            $payload['folder'] = [
                'id' => (int)$post['folder_id'],
                'name' => $post['folder_name'] ?? null,
                'slug' => $post['folder_slug'] ?? null,
            ];
        } else {
            $payload['folder'] = null;
        }

        if (!empty($post['quoted_post'])) {
            $payload['quoted_post'] = self::quotedPostPayload($post['quoted_post']);
        } else {
            $payload['quoted_post'] = null;
        }

        $payload['source_deleted'] = !empty($post['source_deleted']);

        $payload['boosts'] = [
            'count' => isset($post['boost_count']) ? (int)$post['boost_count'] : 0,
            'viewer_has_boosted' => !empty($post['viewer_has_boosted']),
            'recent' => [],
        ];
        if (!empty($post['boost_recent']) && is_array($post['boost_recent'])) {
            $payload['boosts']['recent'] = array_map(static function ($row) {
                return [
                    'id' => isset($row['user_id']) ? (int)$row['user_id'] : null,
                    'username' => $row['username'] ?? null,
                    'display_name' => $row['display_name'] ?? ($row['username'] ?? null),
                    'profile_image_url' => self::assetUrl($row['profile_image_path'] ?? null),
                ];
            }, $post['boost_recent']);
        }

        if (($post['feed_event_type'] ?? '') === 'boost' && (!empty($post['boost_username']) || !empty($post['boost_user_id']))) {
            $payload['boosted_by'] = [
                'id' => isset($post['boost_user_id']) ? (int)$post['boost_user_id'] : null,
                'username' => $post['boost_username'] ?? null,
                'display_name' => $post['boost_display_name'] ?? ($post['boost_username'] ?? null),
                'profile_image_url' => self::assetUrl($post['boost_profile_image_path'] ?? null),
            ];
            $payload['boosted_at'] = self::formatDate($post['feed_event_at'] ?? null);
        } else {
            $payload['boosted_by'] = null;
            $payload['boosted_at'] = null;
        }

        $mediaRecords = [];
        if (isset($post['media']) && is_array($post['media'])) {
            $mediaRecords = $post['media'];
        } elseif (isset($post['media_records']) && is_array($post['media_records'])) {
            $mediaRecords = $post['media_records'];
        }
        $payload['media'] = array_map(static function ($item) {
            return [
                'type' => $item['media_type'] ?? $item['type'] ?? null,
                'mime_type' => $item['mime_type'] ?? null,
                'url' => self::assetUrl($item['file_path'] ?? $item['url'] ?? null),
                'sort_order' => isset($item['sort_order']) ? (int)$item['sort_order'] : 0,
            ];
        }, $mediaRecords);

        return $payload;
    }

    /**
     * @param array<string,mixed> $comment
     * @return array<string,mixed>
     */
    public static function comment(array $comment, string $postId = ''): array
    {
        $commentTimezone = Timezones::resolve($comment['author_timezone'] ?? null, config('app.default_timezone', 'UTC'));
        return [
            'id' => (int)$comment['id'],
            'public_id' => (string)$comment['public_id'],
            'attachment' => $postId !== '' ? self::attachment(ConversationFile::commentKey($comment['public_id']),
                'posts/' . rawurlencode($postId) . '/comments/' . rawurlencode($comment['public_id']) . '/attachment') : null,
            'parent_id' => isset($comment['parent_comment_id']) ? (int)$comment['parent_comment_id'] : null,
            'body' => (string)$comment['body'],
            'created_at' => self::formatDate($comment['created_at'] ?? null),
            'updated_at' => self::formatDate($comment['updated_at'] ?? null),
            'timezone' => $commentTimezone,
            'created_at_local' => self::formatLocal($comment['created_at'] ?? null, $commentTimezone),
            'updated_at_local' => self::formatLocal($comment['updated_at'] ?? null, $commentTimezone),
            'author' => [
                'username' => $comment['username'] ?? null,
                'display_name' => $comment['display_name'] ?? null,
                'profile_image_url' => self::assetUrl($comment['profile_image_path'] ?? null),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $chat
     * @param array<int, array<string,mixed>> $participants
     * @return array<string,mixed>
     */
    public static function chat(array $chat, array $participants = []): array
    {
        return [
            'id' => (int)$chat['id'],
            'public_id' => isset($chat['public_id']) ? (string)$chat['public_id'] : null,
            'title' => (string)$chat['title'],
            'owner_id' => isset($chat['owner_id']) ? (int)$chat['owner_id'] : null,
            'space' => isset($chat['space_id']) && $chat['space_id'] !== null ? [
                'id' => (int)$chat['space_id'],
                'slug' => $chat['space_slug'] ?? null,
                'name' => $chat['space_name'] ?? null,
            ] : null,
            'created_at' => self::formatDate($chat['created_at'] ?? null),
            'updated_at' => self::formatDate($chat['updated_at'] ?? null),
            'last_message' => isset($chat['last_body']) ? [
                'id' => (int)($chat['last_id'] ?? 0),
                'body' => (string)$chat['last_body'],
                'preview' => \RedeLivre\Support\ChatPreview::forChat($chat),
                'attachment' => isset($chat['last_id'], $chat['public_id'])
                    ? self::messageAttachment($chat['public_id'], (int)$chat['last_id']) : null,
                'created_at' => self::formatDate($chat['last_created_at'] ?? null),
            ] : null,
            'participants' => array_map(static fn ($participant) => self::userSummary($participant), $participants),
        ];
    }

    private static function messageAttachment(string $chat, int $id): ?array
    {
        return self::attachment(ConversationFile::messageKey($chat, $id),
            'chats/' . rawurlencode($chat) . '/messages/' . $id . '/attachment');
    }

    /**
     * @param array<string,mixed> $message
     * @return array<string,mixed>
     */
    public static function chatMessage(array $message, string $chatKey = ''): array
    {
        return [
            'id' => (int)$message['id'],
            'chat_id' => (int)$message['chat_id'],
            'attachment' => $chatKey !== '' ? self::messageAttachment($chatKey, (int)$message['id']) : null,
            'body' => (string)$message['body'],
            'created_at' => self::formatDate($message['created_at'] ?? null),
            'author' => self::userSummary([
                'id' => $message['user_id'] ?? null,
                'username' => $message['username'] ?? null,
                'display_name' => $message['display_name'] ?? null,
                'profile_image_path' => $message['profile_image_path'] ?? null,
            ]),
        ];
    }

    /**
     * @param array<string,mixed> $quoted
     * @return array<string,mixed|null>
     */
    private static function quotedPostPayload(array $quoted): array
    {
        $excerptSource = isset($quoted['body']) ? (string)$quoted['body'] : '';
        return [
            'id' => isset($quoted['id']) ? (int)$quoted['id'] : null,
            'public_id' => $quoted['public_id'] ?? null,
            'title' => $quoted['title'] ?? null,
            'excerpt' => self::excerpt($excerptSource, 220),
            'author' => self::userSummary([
                'id' => $quoted['user_id'] ?? null,
                'username' => $quoted['username'] ?? null,
                'display_name' => $quoted['display_name'] ?? null,
                'profile_image_path' => $quoted['profile_image_path'] ?? null,
            ]),
            'is_snapshot' => !empty($quoted['is_snapshot']),
            'image_url' => self::assetUrl($quoted['image_path'] ?? null),
            'published_at' => self::formatDate($quoted['published_at'] ?? null),
            'space' => !empty($quoted['space_slug']) ? [
                'slug' => $quoted['space_slug'],
                'name' => $quoted['space_name'] ?? null,
            ] : null,
            'media' => array_map(static function ($item) {
                return [
                    'type' => $item['media_type'] ?? $item['type'] ?? null,
                    'mime_type' => $item['mime_type'] ?? null,
                    'url' => self::assetUrl($item['file_path'] ?? $item['url'] ?? null),
                    'sort_order' => isset($item['sort_order']) ? (int)$item['sort_order'] : 0,
                ];
            }, isset($quoted['media']) && is_array($quoted['media']) ? $quoted['media'] : []),
        ];
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed|null>
     */
    public static function userSummary(array $user): array
    {
        return [
            'id' => isset($user['id']) ? (int)$user['id'] : null,
            'username' => $user['username'] ?? null,
            'display_name' => $user['display_name'] ?? null,
            'profile_image_url' => self::assetUrl($user['profile_image_path'] ?? null),
        ];
    }

    private static function assetUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        return rtrim((string)config('app.base_url'), '/') . '/' . ltrim($path, '/');
    }

    public static function formatDate(null|string $value): ?string
    {
        $dateTime = DateTimes::tryParseToUtc($value);
        return $dateTime ? DateTimes::isoString($dateTime) : null;
    }

    private static function formatLocal(null|string $value, string $timezone, string $format = 'Y-m-d H:i'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $formatted = Timezones::format($value, $timezone, $format);
        return $formatted !== '' ? $formatted : null;
    }

    private static function excerpt(string $body, int $length = 280): string
    {
        $stripped = trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? '');
        if (mb_strlen($stripped) <= $length) {
            return $stripped;
        }
        return mb_substr($stripped, 0, $length - 1) . '…';
    }
}
