<?php

namespace RedeLivre\Support;

use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;

final class QuoteSnapshots
{
    public static function capture(array $post, PostMediaRepository $mediaRepository, ?array $mediaRecords = null): ?array
    {
        $postId = isset($post['id']) ? (int)$post['id'] : 0;
        if ($postId <= 0) {
            return null;
        }

        $snapshot = [
            'id' => $postId,
            'public_id' => $post['public_id'] ?? null,
            'user_id' => isset($post['user_id']) ? (int)$post['user_id'] : null,
            'username' => $post['username'] ?? null,
            'display_name' => $post['display_name'] ?? null,
            'profile_image_path' => $post['profile_image_path'] ?? null,
            'title' => $post['title'] ?? null,
            'body' => $post['body'] ?? null,
            'image_path' => self::cloneUpload($post['image_path'] ?? null, 'quote-images'),
            'published_at' => $post['published_at'] ?? null,
            'space_slug' => $post['space_slug'] ?? null,
            'space_name' => $post['space_name'] ?? null,
            'media' => [],
        ];

        $records = $mediaRecords ?? $mediaRepository->listForPost($postId);
        foreach ($records as $record) {
            $copied = self::cloneUpload($record['file_path'] ?? null, 'quote-media');
            $storedPath = $copied ?? ($record['file_path'] ?? null);
            if ($storedPath === null) {
                continue;
            }
            $snapshot['media'][] = [
                'media_type' => $record['media_type'] ?? $record['type'] ?? null,
                'mime_type' => $record['mime_type'] ?? null,
                'file_path' => $storedPath,
                'duration_seconds' => isset($record['duration_seconds']) ? (int)$record['duration_seconds'] : null,
                'sort_order' => isset($record['sort_order']) ? (int)$record['sort_order'] : 0,
            ];
        }

        return $snapshot;
    }

    public static function decode(mixed $value): ?array
    {
        if (is_array($value)) {
            return self::normalizeSnapshotArray($value);
        }
        if ($value === null || $value === '') {
            return null;
        }
        $decoded = json_decode((string)$value, true);
        if (!is_array($decoded)) {
            return null;
        }
        return self::normalizeSnapshotArray($decoded);
    }

    public static function purge(?array $snapshot): void
    {
        if (!$snapshot) {
            return;
        }
        if (!empty($snapshot['image_path'])) {
            self::removeUpload($snapshot['image_path']);
        }
        if (!empty($snapshot['media']) && is_array($snapshot['media'])) {
            foreach ($snapshot['media'] as $media) {
                if (!empty($media['file_path'])) {
                    self::removeUpload((string)$media['file_path']);
                }
            }
        }
    }

    public static function refreshDependents(array $post, PostRepository $posts, PostMediaRepository $mediaRepository): void
    {
        $sourceId = isset($post['id']) ? (int)$post['id'] : 0;
        if ($sourceId <= 0) {
            return;
        }
        $dependents = $posts->listQuoteDependents($sourceId);
        if (empty($dependents)) {
            return;
        }
        $mediaRecords = $mediaRepository->listForPost($sourceId);
        foreach ($dependents as $dependent) {
            $snapshot = self::capture($post, $mediaRepository, $mediaRecords);
            if (!$snapshot) {
                continue;
            }
            $existing = self::decode($dependent['quote_snapshot'] ?? null);
            self::purge($existing);
            $posts->updateQuoteSnapshot((int)$dependent['id'], $snapshot);
        }
    }

    private static function normalizeSnapshotArray(array $snapshot): array
    {
        if (!isset($snapshot['media']) || !is_array($snapshot['media'])) {
            $snapshot['media'] = [];
        }
        return $snapshot;
    }

    private static function cloneUpload(?string $relativePath, string $subDir): ?string
    {
        if (!$relativePath) {
            return null;
        }

        $normalized = ltrim($relativePath, '/');
        if (!str_starts_with($normalized, 'uploads/')) {
            return $relativePath;
        }

        $sourcePath = base_path('public/' . $normalized);
        if (!is_file($sourcePath)) {
            return null;
        }

        $targetDir = base_path('public/uploads/' . trim($subDir, '/'));
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            return null;
        }

        $extension = pathinfo($sourcePath, PATHINFO_EXTENSION) ?: '';
        $extension = $extension !== '' ? '.' . strtolower($extension) : '';

        try {
            $filename = bin2hex(random_bytes(12)) . $extension;
        } catch (\Throwable) {
            return null;
        }

        $targetRelative = 'uploads/' . trim($subDir, '/') . '/' . $filename;
        $targetPath = base_path('public/' . $targetRelative);

        if (!copy($sourcePath, $targetPath)) {
            return null;
        }

        @chmod($targetPath, 0640);

        return $targetRelative;
    }

    private static function removeUpload(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }
        $normalized = ltrim($relativePath, '/');
        if (!str_starts_with($normalized, 'uploads/')) {
            return;
        }
        $fullPath = base_path('public/' . $normalized);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
