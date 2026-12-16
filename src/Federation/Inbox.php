<?php

declare(strict_types=1);

namespace RedeLivre\Federation;

use PDO;
use RedeLivre\Models\CommentRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\DateTimes;
use RuntimeException;

/** Import one verified, peer-scoped event. Never use a peer's author ID as a local account ID. */
final class Inbox
{
    private PostRepository $posts;
    private CommentRepository $comments;
    private UserRepository $users;
    private SpaceRepository $spaces;

    public function __construct(private PDO $db, private string $domain, private string $localDomain)
    {
        $this->posts = new PostRepository($db);
        $this->comments = new CommentRepository($db);
        $this->users = new UserRepository($db);
        $this->spaces = new SpaceRepository($db);
    }

    /** @return array{post_id:int}|array{comment_id:int} */
    public function accept(array $event): array
    {
        $record = $event['data'] ?? $event;
        if (!is_array($record) || strlen($this->domain) > 100 || $this->domain === $this->localDomain) {
            throw new RuntimeException('Invalid federation record.');
        }
        $record['id'] ??= $event['id'] ?? null;
        $record['published_at'] ??= $event['published_at'] ?? null;
        $this->db->beginTransaction();
        try {
            $result = match ($event['type'] ?? null) {
                'post.published' => ['post_id' => $this->post($record)],
                'comment.created' => ['comment_id' => $this->comment($record)],
                default => throw new RuntimeException('Unsupported event type.'),
            };
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function post(array $data): int
    {
        $key = $this->identifier('post', $data['id'], $this->domain);
        $title = trim(self::text($data['title'] ?? 'Untitled post', 200));
        $body = self::text($data['body'] ?? '', 65535);
        $author = $this->author($data);
        $space = $data['space'] ?? null;
        $spaceId = null;
        if (is_string($space)) {
            $space = ['slug' => $space, 'name' => $data['space_name'] ?? $space];
        }
        if ($space !== null) {
            if (!is_array($space) || !is_string($space['slug'] ?? null)
                || !preg_match('/^[a-z0-9_-]{1,64}$/D', $space['slug'])) {
                throw new RuntimeException('Invalid space identifier.');
            }
            $local = $this->spaces->findOrCreateRemoteSpace(
                $this->domain, $space['slug'], self::text($space['name'] ?? $space['slug'], 150),
                $author, isset($space['description']) ? self::text($space['description'], 65535) : null
            );
            $spaceId = (int)$local['id'];
        }
        return $this->posts->upsertRemotePost(
            $key, $author, $spaceId, $title, $body, self::date($data['published_at']), $this->domain
        );
    }

    private function comment(array $data): int
    {
        $key = $this->identifier('comment', $data['id'], $this->domain);
        $origin = $this->origin($data['post_origin'] ?? $this->domain);
        $post = $this->posts->findByFederatedId($this->identifier('post', $data['post_id'] ?? null, $origin));
        if (!$post || $post['visibility'] !== 'public' || $post['federated_source'] !== $origin) {
            throw new RuntimeException('Referenced discussion is unavailable.');
        }
        if ($post['space_id']) {
            $space = $this->spaces->findById((int)$post['space_id']);
            if (!$space || $space['visibility'] !== 'public' || $space['archived']) {
                throw new RuntimeException('Referenced space is unavailable.');
            }
        }
        $parentId = null;
        if (isset($data['parent_id']) && $data['parent_id'] !== '') {
            $source = $this->origin($data['parent_origin'] ?? $this->domain);
            $parent = $this->comments->findByFederatedId($this->identifier('comment', $data['parent_id'], $source));
            if (!$parent || (int)$parent['post_id'] !== (int)$post['id']) {
                throw new RuntimeException('Parent reply does not belong to this discussion.');
            }
            $parentId = (int)$parent['id'];
        }
        return $this->comments->upsertRemoteComment(
            (int)$post['id'], $this->author($data), $parentId, self::text($data['body'] ?? '', 65535),
            $key, $this->domain, self::date($data['created_at'] ?? null)
        );
    }

    private function author(array $data): int
    {
        $author = $data['author'] ?? [];
        if (!is_array($author)) throw new RuntimeException('Invalid author.');
        $name = $author['username'] ?? 'author_' . substr(hash('sha256', (string)$data['id']), 0, 10);
        if (!is_string($name) || !preg_match('/^[a-z0-9_]{1,50}$/iD', $name)) {
            throw new RuntimeException('Invalid author name.');
        }
        $profile = $author['url'] ?? null;
        if (!is_string($profile) || strlen($profile) > 255 || !filter_var($profile, FILTER_VALIDATE_URL)
            || parse_url($profile, PHP_URL_SCHEME) !== 'https') {
            $profile = null;
        }
        $user = $this->users->getOrCreateRemoteUser(
            $this->domain, $name, self::text($author['display_name'] ?? $name, 100), $profile
        );
        return (int)$user['id'];
    }

    private function origin(mixed $domain): string
    {
        if ($domain !== $this->domain && $domain !== $this->localDomain) {
            throw new RuntimeException('Unexpected discussion origin.');
        }
        return $domain;
    }

    private function identifier(string $type, mixed $raw, string $domain): string
    {
        if (!is_string($raw)) throw new RuntimeException('Missing remote identifier.');
        $prefix = $type . '|' . $domain . '|';
        $id = str_starts_with($raw, $prefix) ? substr($raw, strlen($prefix)) : $raw;
        if ($id === '' || strlen($prefix . $id) > 191 || preg_match('/[\x00-\x20|]/', $id)) {
            throw new RuntimeException('Invalid remote identifier.');
        }
        return $prefix . $id;
    }

    private static function date(mixed $value): string
    {
        if (is_numeric($value)) $value = '@' . (int)$value;
        return DateTimes::storageString(DateTimes::normalizeToUtc(is_string($value) ? $value : null, 'UTC'));
    }

    private static function text(mixed $value, int $length): string
    {
        if (!is_string($value) || mb_strlen($value) > $length || strlen($value) > 65535) {
            throw new RuntimeException('Invalid text or field too long.');
        }
        return $value;
    }
}
