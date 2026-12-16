<?php

namespace RedeLivre\Models;

use PDO;

final class PostMediaRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<int,array{media_type:string,mime_type:string,file_path:string,sort_order:int,duration_seconds:?int}>
     */
    public function attachMany(int $postId, array $mediaItems): void
    {
        if (empty($mediaItems)) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO post_media (post_id, media_type, mime_type, file_path, sort_order, duration_seconds)
             VALUES (:post_id, :media_type, :mime_type, :file_path, :sort_order, :duration_seconds)'
        );

        foreach ($mediaItems as $item) {
            $stmt->execute([
                ':post_id' => $postId,
                ':media_type' => $item['media_type'],
                ':mime_type' => $item['mime_type'],
                ':file_path' => $item['file_path'],
                ':sort_order' => $item['sort_order'],
                ':duration_seconds' => $item['duration_seconds'],
            ]);
        }
    }

    public function listForPost(int $postId): array
    {
        $all = $this->listForPosts([$postId]);
        return $all[$postId] ?? [];
    }

    /**
     * @param int[] $postIds
     * @return array<int,array<int,array<string,mixed>>>
     */
    public function listForPosts(array $postIds): array
    {
        $postIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int)$id, $postIds), static fn ($id) => $id > 0)));
        if (empty($postIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $sql = "SELECT id, post_id, media_type, mime_type, file_path, duration_seconds, sort_order
                FROM post_media
                WHERE post_id IN ($placeholders)
                ORDER BY post_id ASC, sort_order ASC, id ASC";
        $stmt = $this->pdo->prepare($sql);
        foreach ($postIds as $index => $postId) {
            $stmt->bindValue($index + 1, $postId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $grouped = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $postId = (int)$row['post_id'];
            if (!isset($grouped[$postId])) {
                $grouped[$postId] = [];
            }
            $grouped[$postId][] = [
                'id' => (int)$row['id'],
                'media_type' => $row['media_type'],
                'mime_type' => $row['mime_type'],
                'file_path' => $row['file_path'],
                'duration_seconds' => $row['duration_seconds'] !== null ? (int)$row['duration_seconds'] : null,
                'sort_order' => (int)$row['sort_order'],
            ];
        }

        return $grouped;
    }
}
