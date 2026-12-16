<?php

namespace RedeLivre\Models;

use PDO;
use RedeLivre\Documents\AttachmentCleanup;

final class ChatRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(int $ownerId, string $title, ?int $spaceId = null): int
    {
        $publicId = $this->generatePublicId();
        $stmt = $this->pdo->prepare('INSERT INTO chats (public_id, owner_id, space_id, title) VALUES (:public_id, :owner_id, :space_id, :title)');
        $stmt->bindValue(':public_id', $publicId);
        $stmt->bindValue(':owner_id', $ownerId, PDO::PARAM_INT);
        if ($spaceId === null) {
            $stmt->bindValue(':space_id', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':space_id', $spaceId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':title', $title);
        $stmt->execute();
        return (int)$this->pdo->lastInsertId();
    }

    public function findById(int $chatId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, s.slug AS space_slug, s.name AS space_name
            FROM chats c
            LEFT JOIN spaces s ON s.id = c.space_id
            WHERE c.id = :id
            LIMIT 1'
        );
        $stmt->execute([':id' => $chatId]);
        $chat = $stmt->fetch();
        return $chat ? $this->ensureChatHasPublicId($chat) : null;
    }

    public function findByPublicId(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, s.slug AS space_slug, s.name AS space_name
            FROM chats c
            LEFT JOIN spaces s ON s.id = c.space_id
            WHERE c.public_id = :public_id
            LIMIT 1'
        );
        $stmt->execute([':public_id' => $publicId]);
        $chat = $stmt->fetch();
        return $chat ? $this->ensureChatHasPublicId($chat) : null;
    }

    public function findBySpaceId(int $spaceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, s.slug AS space_slug, s.name AS space_name
            FROM chats c
            JOIN spaces s ON s.id = c.space_id
            WHERE c.space_id = :space
            LIMIT 1'
        );
        $stmt->execute([':space' => $spaceId]);
        $chat = $stmt->fetch();
        return $chat ? $this->ensureChatHasPublicId($chat) : null;
    }

    public function userInChat(int $chatId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM chat_participants WHERE chat_id = :chat AND user_id = :user LIMIT 1');
        $stmt->execute([
            ':chat' => $chatId,
            ':user' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /** Only the viewer's own block relationships are visible in a group chat. */
    public function participantBlocks(int $chatId, int $viewerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.display_name, u.username, mine.id AS outgoing, theirs.id AS incoming
             FROM chat_participants p
             JOIN users u ON u.id = p.user_id
             LEFT JOIN user_blocks mine ON mine.blocked_user_id = p.user_id AND mine.blocker_id = ?
             LEFT JOIN user_blocks theirs ON theirs.blocker_id = p.user_id AND theirs.blocked_user_id = ?
             WHERE p.chat_id = ? AND (mine.id IS NOT NULL OR theirs.id IS NOT NULL)
             ORDER BY u.display_name, u.id'
        );
        $stmt->execute([$viewerId, $viewerId, $chatId]);
        return $stmt->fetchAll();
    }

    public function addParticipants(int $chatId, array $userIds, int $addedBy): void
    {
        if (empty($userIds)) {
            return;
        }

        $stmt = $this->pdo->prepare('INSERT INTO chat_participants (chat_id, user_id, added_by) VALUES (:chat_id, :user_id, :added_by) ON DUPLICATE KEY UPDATE added_by = VALUES(added_by)');
        foreach (array_unique($userIds) as $userId) {
            $stmt->execute([
                ':chat_id' => $chatId,
                ':user_id' => $userId,
                ':added_by' => $addedBy,
            ]);
        }
    }

    public function listParticipants(int $chatId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.username, u.display_name, u.profile_image_path FROM chat_participants cp
            JOIN users u ON u.id = cp.user_id
            WHERE cp.chat_id = :chat
            ORDER BY u.display_name ASC'
        );
        $stmt->execute([':chat' => $chatId]);
        return $stmt->fetchAll();
    }

    public function listForUser(int $userId, ?int $limit = null, int $offset = 0): array
    {
        $sql = 'SELECT c.*,
            s.slug AS space_slug,
            s.name AS space_name,
            latest.id AS last_id, latest.body AS last_body, latest.created_at AS last_created_at
            FROM chats c
            JOIN chat_participants cp ON cp.chat_id = c.id
            LEFT JOIN spaces s ON s.id = c.space_id
            LEFT JOIN chat_messages latest ON latest.id = (SELECT MAX(m.id) FROM chat_messages m WHERE m.chat_id = c.id)
            WHERE cp.user_id = :user
            ORDER BY COALESCE(last_created_at, c.updated_at) DESC, c.id DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':user' => $userId]);
        $rows = $stmt->fetchAll();
        return array_map(fn ($row) => $this->ensureChatHasPublicId($row), $rows);
    }

    /**
     * @param int[] $chatIds
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function listParticipantsForChats(array $chatIds): array
    {
        if (empty($chatIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($chatIds), '?'));
        $sql = 'SELECT cp.chat_id, u.id, u.username, u.display_name, u.profile_image_path
            FROM chat_participants cp
            JOIN users u ON u.id = cp.user_id
            WHERE cp.chat_id IN (' . $placeholders . ')
            ORDER BY cp.chat_id ASC, u.display_name ASC';
        $stmt = $this->pdo->prepare($sql);
        foreach ($chatIds as $index => $chatId) {
            $stmt->bindValue($index + 1, $chatId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $grouped = [];
        while ($row = $stmt->fetch()) {
            $chatId = (int)$row['chat_id'];
            if (!isset($grouped[$chatId])) {
                $grouped[$chatId] = [];
            }
            $grouped[$chatId][] = [
                'id' => (int)$row['id'],
                'username' => $row['username'],
                'display_name' => $row['display_name'],
                'profile_image_path' => $row['profile_image_path'] ?? null,
            ];
        }

        return $grouped;
    }

    /** Return the newest page or the next contiguous batch, always oldest first. */
    public function listMessages(int $chatId, int $limit = 200, ?int $after = null): array
    {
        $direction = $after === null ? 'DESC' : 'ASC';
        $stmt = $this->pdo->prepare(
            "SELECT m.*, u.username, u.display_name, u.profile_image_path
             FROM chat_messages m
             JOIN users u ON u.id = m.user_id
             WHERE m.chat_id = :chat AND m.id > :after
             ORDER BY m.id $direction LIMIT :limit"
        );
        $stmt->bindValue(':chat', $chatId, PDO::PARAM_INT);
        $stmt->bindValue(':after', max(0, $after ?? 0), PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(400, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $messages = $stmt->fetchAll();
        return $after === null ? array_reverse($messages) : $messages;
    }

    public function createMessage(int $chatId, int $userId, string $body): int
    {
        // Serialize writers in this chat so a cursor cannot skip an uncommitted lower ID.
        $owned = !$this->pdo->inTransaction();
        if ($owned) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->prepare('UPDATE chats SET updated_at = NOW() WHERE id = ?')->execute([$chatId]);
            $stmt = $this->pdo->prepare('INSERT INTO chat_messages (chat_id, user_id, body) VALUES (?, ?, ?)');
            $stmt->execute([$chatId, $userId, $body]);
            $id = (int)$this->pdo->lastInsertId();
            if ($owned) {
                $this->pdo->commit();
            }
            return $id;
        } catch (\Throwable $error) {
            if ($owned && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function findMessageById(int $messageId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, u.username, u.display_name, u.profile_image_path
             FROM chat_messages m
             JOIN users u ON u.id = m.user_id
             WHERE m.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function removeParticipant(int $chatId, int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM chat_participants WHERE chat_id = :chat AND user_id = :user');
        $stmt->execute([
            ':chat' => $chatId,
            ':user' => $userId,
        ]);

        $stmt = $this->pdo->prepare('DELETE FROM chat_reads WHERE chat_id = :chat AND user_id = :user');
        $stmt->execute([
            ':chat' => $chatId,
            ':user' => $userId,
        ]);
    }

    public function countParticipants(int $chatId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM chat_participants WHERE chat_id = :chat');
        $stmt->execute([':chat' => $chatId]);
        return (int)$stmt->fetchColumn();
    }

    public function oldestParticipantId(int $chatId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT user_id FROM chat_participants WHERE chat_id = :chat ORDER BY created_at ASC LIMIT 1'
        );
        $stmt->execute([':chat' => $chatId]);
        $userId = $stmt->fetchColumn();
        return $userId !== false ? (int)$userId : null;
    }

    public function updateOwner(int $chatId, int $ownerId): void
    {
        $stmt = $this->pdo->prepare('UPDATE chats SET owner_id = :owner WHERE id = :chat');
        $stmt->execute([
            ':owner' => $ownerId,
            ':chat' => $chatId,
        ]);
    }

    public function delete(int $chatId): void
    {
        AttachmentCleanup::deleting($this->pdo, function (AttachmentCleanup $files) use ($chatId): void {
            $files->chat($chatId);
            $this->pdo->prepare('DELETE FROM chats WHERE id = ?')->execute([$chatId]);
        });
    }

    private function ensureChatHasPublicId(array $chat): array
    {
        if (!empty($chat['public_id'])) {
            return $chat;
        }

        $publicId = $this->generatePublicId();
        $stmt = $this->pdo->prepare('UPDATE chats SET public_id = :public_id WHERE id = :id');
        $stmt->execute([
            ':public_id' => $publicId,
            ':id' => (int)$chat['id'],
        ]);
        $chat['public_id'] = $publicId;
        return $chat;
    }

    private function generatePublicId(): string
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $candidate = bin2hex(random_bytes(8));
            if (!$this->publicIdExists($candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Unable to allocate a unique public chat identifier.');
    }

    private function publicIdExists(string $publicId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM chats WHERE public_id = :public_id LIMIT 1');
        $stmt->execute([':public_id' => $publicId]);
        return (bool)$stmt->fetchColumn();
    }
}
