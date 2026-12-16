<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use InvalidArgumentException;
use RuntimeException;

/** Single document per post, stored separately from publicly served media files. */
final class PostDocument
{
    public const FORMATS = ['pdf', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'];
    public const MAX_BYTES = MediaTypes::DOCUMENT_BYTES;

    public static function requestLimit(): int
    {
        $limit = MediaTypes::PLAYABLE_BYTES;
        foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
            $bytes = ini_parse_quantity((string)ini_get($setting));
            if ($bytes > 0) $limit = min($limit, $bytes - ($setting === 'post_max_size' ? 65536 : 0));
        }
        return max(0, $limit);
    }

    public static function accepts(array $file): bool
    {
        return is_string($file['name'] ?? null) && in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), self::FORMATS, true);
    }

    public static function inspect(array $file): array
    {
        if (!self::accepts($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
            !is_string($file['tmp_name'] ?? null) || !UploadParts::valid($file)) {
            throw new InvalidArgumentException('Invalid upload');
        }
        $path = $file['tmp_name'];
        $size = filesize($path);
        if (!$size || $size > self::MAX_BYTES) throw new InvalidArgumentException('Invalid size');
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = preg_replace('/[\p{C}\/\\\\]/u', '', pathinfo($file['name'], PATHINFO_FILENAME)) ?: 'document';
        $name = mb_strcut($name, 0, 130) . '.' . $extension;
        $metadata = ['name' => $name, 'type' => $extension, 'bytes' => $size];
        if ($extension === 'pdf') {
            if (file_get_contents($path, false, null, 0, 5) !== '%PDF-' ||
                (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf' ||
                !str_contains((string)file_get_contents($path, false, null, max(0, $size - 2048)), '%%EOF')) {
                throw new InvalidArgumentException('Invalid PDF');
            }
            return $metadata;
        }
        if (file_get_contents($path, false, null, 0, 4) !== "PK\x03\x04") {
            throw new InvalidArgumentException('Invalid Office file');
        }
        return $metadata + (new OfficePreview())->read($path, $extension);
    }

    private static function path(string $id): string
    {
        $hash = hash('sha256', $id);
        return base_path('storage/documents/' . substr($hash, 0, 2) . '/' . $hash);
    }

    public static function store(string $id, array $metadata, array $file): void
    {
        $path = self::path($id);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Document storage unavailable');
        }
        unset($metadata['pages'], $metadata['images'], $metadata['limited']);
        $json = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (!UploadParts::move($file, $path . '.bin') ||
            file_put_contents($path . '.json', $json, LOCK_EX) !== strlen($json)) {
            self::remove($id);
            throw new RuntimeException('Cannot store document');
        }
    }

    public static function metadata(string $id): ?array
    {
        $path = self::path($id);
        if (!is_file($path . '.json') || !is_file($path . '.bin')) return null;
        $data = json_decode((string)file_get_contents($path . '.json'), true);
        return is_array($data) ? $data : null;
    }

    public static function preview(string $id, string $type): array
    {
        return (new OfficePreview())->read(self::path($id) . '.bin', $type);
    }

    public static function binaryPath(string $id): string
    {
        return self::path($id) . '.bin';
    }

    public static function remove(string $id): void
    {
        foreach (['.bin', '.json'] as $suffix) {
            $file = self::path($id) . $suffix;
            if (is_file($file) && !unlink($file)) error_log('Unable to remove a post document.');
        }
    }
}
