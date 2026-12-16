<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use PDO;
use Throwable;

/**
 * Capture the IDs before InnoDB cascades remove them. A failed transaction must leave
 * the originals intact. Only private files are handled here, never public media.
 */
final class AttachmentCleanup
{
    /** @var list<string> */
    private array $keys = [];

    private function __construct(private PDO $db)
    {
    }

    public static function deleting(PDO $db, callable $work): void
    {
        $files = new self($db);
        $db->beginTransaction();
        try {
            $work($files);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        foreach ($files->keys as $key) PostDocument::remove($key);
    }

    private function remember(string $key): void
    {
        // Most messages have no file. Keep memory proportional to actual attachments.
        if (is_file(PostDocument::binaryPath($key))) $this->keys[] = $key;
    }

    public function post(int $postId): void
    {
        $post = $this->db->prepare('SELECT public_id FROM posts WHERE id = ? FOR UPDATE');
        $post->execute([$postId]);
        $publicId = $post->fetchColumn();
        if ($publicId === false) return;
        $this->remember((string)$publicId);
        $this->collect('SELECT c.id, c.public_id FROM comments c WHERE c.post_id = ?', $postId,
            static fn(array $row) => ConversationFile::commentKey($row['public_id']));
    }

    public function chat(int $chatId): void
    {
        $chat = $this->db->prepare('SELECT public_id FROM chats WHERE id = ? FOR UPDATE');
        $chat->execute([$chatId]);
        $publicId = $chat->fetchColumn();
        if ($publicId === false) return;
        $this->collect('SELECT c.id FROM chat_messages c WHERE c.chat_id = ?', $chatId,
            static fn(array $row) => ConversationFile::messageKey($publicId, (int)$row['id']));
    }

    private function collect(string $query, int $parent, callable $key): void
    {
        $statement = $this->db->prepare($query . ' AND c.id > ? ORDER BY c.id LIMIT 500 FOR UPDATE');
        $cursor = 0;
        do {
            $statement->execute([$parent, $cursor]);
            $count = 0;
            while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                $cursor = (int)$row['id'];
                $this->remember($key($row));
                $count++;
            }
        } while ($count === 500);
    }

    public function space(int $spaceId): void
    {
        $space = $this->db->prepare('SELECT id FROM spaces WHERE id = ? FOR UPDATE');
        $space->execute([$spaceId]);
        if ($space->fetchColumn() === false) return;

        $posts = $this->db->prepare('SELECT public_id FROM posts WHERE space_id = ? FOR UPDATE');
        $posts->execute([$spaceId]);
        while (($id = $posts->fetchColumn()) !== false) $this->remember($id);

        $this->collect('SELECT c.id, c.public_id FROM comments c JOIN posts p ON p.id = c.post_id WHERE p.space_id = ?', $spaceId,
            static fn(array $row) => ConversationFile::commentKey($row['public_id']));
        $chats = $this->db->prepare('SELECT id FROM chats WHERE space_id = ? FOR UPDATE');
        $chats->execute([$spaceId]);
        foreach ($chats->fetchAll(PDO::FETCH_COLUMN) as $chatId) $this->chat((int)$chatId);
    }
}
