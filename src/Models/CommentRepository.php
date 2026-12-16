<?php

namespace RedeLivre\Models;

use PDO;

final class CommentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{id:int,public_id:string}
     */
    public function create(int $postId, int $userId, ?int $parentId, string $body): array
    {
        $publicId = $this->generatePublicId();
        $stmt = $this->pdo->prepare('INSERT INTO comments (public_id, post_id, user_id, parent_comment_id, body) VALUES (:public_id, :post_id, :user_id, :parent_comment_id, :body)');
        $stmt->execute([
            ':public_id' => $publicId,
            ':post_id' => $postId,
            ':user_id' => $userId,
            ':parent_comment_id' => $parentId,
            ':body' => $body,
        ]);
        return [
            'id' => (int)$this->pdo->lastInsertId(),
            'public_id' => $publicId,
        ];
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT c.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $comment = $stmt->fetch();
        return $comment ?: null;
    }

    public function findByPublicId(string $publicId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT c.*, u.username, u.display_name, u.timezone AS author_timezone FROM comments c JOIN users u ON u.id = c.user_id WHERE c.public_id = :public_id LIMIT 1');
        $stmt->execute([':public_id' => $publicId]);
        $comment = $stmt->fetch();
        return $comment ?: null;
    }

    public function assignFederatedId(int $commentId, string $nodeId): void
    {
        $federatedId = 'comment|' . $nodeId . '|' . $commentId;
        $stmt = $this->pdo->prepare('UPDATE comments SET federated_id = :federated_id, federated_source = :source WHERE id = :id');
        $stmt->execute([
            ':federated_id' => $federatedId,
            ':source' => $nodeId,
            ':id' => $commentId,
        ]);
    }

    public function findByFederatedId(string $federatedId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM comments WHERE federated_id = :federated_id LIMIT 1');
        $stmt->execute([':federated_id' => $federatedId]);
        $comment = $stmt->fetch();
        return $comment ?: null;
    }

    public function upsertRemoteComment(int $postId, int $userId, ?int $parentId, string $body, string $federatedId, string $sourceDomain, string $createdAt): int
    {
        $existing = $this->findByFederatedId($federatedId);
        if ($existing) {
            return (int)$existing['id'];
        }

        $publicId = $this->generatePublicId();
        $stmt = $this->pdo->prepare('INSERT INTO comments (public_id, post_id, user_id, parent_comment_id, body, federated_id, federated_source, is_remote, created_at) VALUES (:public_id, :post_id, :user_id, :parent_comment_id, :body, :federated_id, :federated_source, 1, :created_at)');
        $stmt->execute([
            ':public_id' => $publicId,
            ':post_id' => $postId,
            ':user_id' => $userId,
            ':parent_comment_id' => $parentId,
            ':body' => $body,
            ':federated_id' => $federatedId,
            ':federated_source' => $sourceDomain,
            ':created_at' => $createdAt,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function listForPost(int $postId): array
    {
        $sql = 'SELECT c.*, u.username, u.display_name, u.profile_image_path, u.timezone AS author_timezone FROM comments c JOIN users u ON u.id = c.user_id WHERE c.post_id = :post_id ORDER BY c.created_at ASC, c.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':post_id' => $postId]);
        return $stmt->fetchAll();
    }

    public function setReaction(int $commentId, int $userId, string $reaction): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO likes (user_id, comment_id, reaction) VALUES (:user_id, :comment_id, :reaction)
            ON DUPLICATE KEY UPDATE reaction = VALUES(reaction), created_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':comment_id' => $commentId,
            ':reaction' => $reaction,
        ]);
    }

    public function removeReaction(int $commentId, int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM likes WHERE user_id = :user_id AND comment_id = :comment_id');
        $stmt->execute([
            ':user_id' => $userId,
            ':comment_id' => $commentId,
        ]);
    }

    public function getReactionSummary(int $commentId): array
    {
        $result = $this->getReactionSummaries([$commentId]);
        return $result[$commentId] ?? ['total' => 0, 'breakdown' => []];
    }

    public function getReactionSummaries(array $commentIds): array
    {
        if (empty($commentIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($commentIds), '?'));
        $sql = "SELECT comment_id, reaction, COUNT(*) AS total FROM likes WHERE comment_id IN ($placeholders) GROUP BY comment_id, reaction";
        $stmt = $this->pdo->prepare($sql);
        foreach ($commentIds as $index => $commentId) {
            $stmt->bindValue($index + 1, $commentId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $summary = [];
        while ($row = $stmt->fetch()) {
            $commentId = (int)$row['comment_id'];
            $reaction = (string)$row['reaction'];
            $count = (int)$row['total'];
            if (!isset($summary[$commentId])) {
                $summary[$commentId] = [
                    'total' => 0,
                    'breakdown' => [],
                ];
            }
            $summary[$commentId]['total'] += $count;
            $summary[$commentId]['breakdown'][$reaction] = $count;
        }

        return $summary;
    }

    public function getUserReactions(array $commentIds, int $userId): array
    {
        if (empty($commentIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($commentIds), '?'));
        $sql = "SELECT comment_id, reaction FROM likes WHERE comment_id IN ($placeholders) AND user_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $position = 1;
        foreach ($commentIds as $commentId) {
            $stmt->bindValue($position, $commentId, PDO::PARAM_INT);
            $position++;
        }
        $stmt->bindValue($position, $userId, PDO::PARAM_INT);
        $stmt->execute();

        $map = [];
        while ($row = $stmt->fetch()) {
            $map[(int)$row['comment_id']] = (string)$row['reaction'];
        }

        return $map;
    }

    private function generatePublicId(): string
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $candidate = bin2hex(random_bytes(8));
            if (!$this->publicIdExists($candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Unable to allocate a unique public comment identifier.');
    }

    private function publicIdExists(string $publicId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM comments WHERE public_id = :public_id LIMIT 1');
        $stmt->execute([':public_id' => $publicId]);
        return (bool)$stmt->fetchColumn();
    }
}
