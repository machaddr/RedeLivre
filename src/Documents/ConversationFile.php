<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use InvalidArgumentException;
use PDO;
use Throwable;

/** One attachment accompanies a chat message or a comment. All bytes stay outside public/. */
final class ConversationFile
{
    private function __construct(private array $upload, public readonly array $info)
    {
    }

    public static function inspect(?array $upload): ?self
    {
        if (!$upload || ($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) return null;
        if (PostDocument::accepts($upload)) {
            return new self($upload, PostDocument::inspect($upload));
        }

        $path = $upload['tmp_name'] ?? null;
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !UploadParts::valid($upload)
            || !is_string($upload['name'] ?? null)) {
            throw new InvalidArgumentException('Invalid upload.');
        }
        $bytes = filesize($path);
        if (!$bytes || $bytes > MediaTypes::PLAYABLE_BYTES) {
            throw new InvalidArgumentException('Invalid size.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $format = (MediaTypes::IMAGES + MediaTypes::PLAYABLE)[$mime] ?? null;
        if (!$format) throw new InvalidArgumentException('Unsupported attachment.');
        if ($format['type'] === 'image') {
            $dimensions = @getimagesize($path);
            if ($bytes > MediaTypes::IMAGE_BYTES || !$dimensions || $dimensions['mime'] !== $mime ||
                $dimensions[0] * $dimensions[1] > 40000000) {
                throw new InvalidArgumentException('Invalid image.');
            }
        }
        $base = preg_replace('/[\p{C}\/\\\\]/u', '', pathinfo($upload['name'], PATHINFO_FILENAME)) ?: $format['type'];
        return new self($upload, [
            'kind' => $format['type'],
            'type' => $format['extension'],
            'mime' => $mime,
            'name' => mb_strcut($base, 0, 130) . '.' . $format['extension'],
            'bytes' => $bytes,
        ]);
    }

    public static function messageKey(string $chat, int $id): string
    {
        return 'chat:' . $chat . ':' . $id;
    }

    public static function commentKey(string $id): string
    {
        return 'comment:' . $id;
    }

    /** Publish the row only once the attachment is safely stored. */
    public static function publish(PDO $db, ?self $file, callable $create, callable $key): mixed
    {
        if (!$file) return $create();
        $stored = null;
        $db->beginTransaction();
        try {
            $record = $create();
            $id = $key($record);
            PostDocument::store($id, $file->info, $file->upload);
            $stored = $id;
            $db->commit();
            return $record;
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            if ($stored !== null) PostDocument::remove($stored);
            throw $error;
        }
    }
}
