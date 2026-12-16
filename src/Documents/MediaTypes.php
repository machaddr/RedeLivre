<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

/** Types are determined from the uploaded bytes. Do not trust the browser's Content-Type. */
final class MediaTypes
{
    public const IMAGE_BYTES = 2 * 1024 * 1024;
    public const DOCUMENT_BYTES = 5 * 1024 * 1024;
    public const PLAYABLE_BYTES = 25 * 1024 * 1024;

    public const IMAGES = [
        'image/jpeg' => ['type' => 'image', 'extension' => 'jpg'],
        'image/png' => ['type' => 'image', 'extension' => 'png'],
        'image/gif' => ['type' => 'image', 'extension' => 'gif'],
        'image/webp' => ['type' => 'image', 'extension' => 'webp'],
    ];

    public const PLAYABLE = [
        'audio/mpeg' => ['type' => 'audio', 'extension' => 'mp3'],
        'audio/mp3' => ['type' => 'audio', 'extension' => 'mp3'],
        'audio/ogg' => ['type' => 'audio', 'extension' => 'ogg'],
        'audio/aac' => ['type' => 'audio', 'extension' => 'aac'],
        'audio/mp4' => ['type' => 'audio', 'extension' => 'm4a'],
        'audio/x-m4a' => ['type' => 'audio', 'extension' => 'm4a'],
        'audio/x-hx-aac-adts' => ['type' => 'audio', 'extension' => 'aac'],
        'audio/wav' => ['type' => 'audio', 'extension' => 'wav'],
        'audio/x-wav' => ['type' => 'audio', 'extension' => 'wav'],
        'audio/flac' => ['type' => 'audio', 'extension' => 'flac'],
        'audio/x-flac' => ['type' => 'audio', 'extension' => 'flac'],
        'video/mp4' => ['type' => 'video', 'extension' => 'mp4'],
        'video/mpeg' => ['type' => 'video', 'extension' => 'mpeg'],
        'video/x-msvideo' => ['type' => 'video', 'extension' => 'avi'],
        'video/x-matroska' => ['type' => 'video', 'extension' => 'mkv'],
        'video/quicktime' => ['type' => 'video', 'extension' => 'mov'],
        'video/webm' => ['type' => 'video', 'extension' => 'webm'],
    ];
}
