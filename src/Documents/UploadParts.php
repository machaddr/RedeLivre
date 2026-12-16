<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use RedeLivre\Http\Request;
use RedeLivre\Security\SessionManager;
use RuntimeException;

/**
 * For hosts with small multipart limits. One in-progress upload per signed-in
 * session, sequential offsets, random one-use receipts, no client-provided paths.
 */
final class UploadParts
{
    private const SLOT = 'editor_upload';
    public const TTL = 1800;

    private function __construct(private string $path)
    {
    }

    private static function path(string $token): string
    {
        return base_path('storage/cache/upload-' . hash('sha256', $token) . '.part');
    }

    public static function append(Request $request, SessionManager|ApiUploadSlot $session, int $user): array
    {
        $part = $request->file('part');
        $total = filter_var($request->input('total'), FILTER_VALIDATE_INT);
        $offset = filter_var($request->input('offset'), FILTER_VALIDATE_INT);
        $name = $request->input('filename');
        if (!$total || $total < 1 || $total > MediaTypes::PLAYABLE_BYTES ||
            $offset === false || $offset < 0 || !is_string($name) || !strlen($name) || strlen($name) > 1024 ||
            !mb_check_encoding($name, 'UTF-8') || str_contains($name, "\0") ||
            !is_array($part) || ($part['error'] ?? null) !== UPLOAD_ERR_OK ||
            !is_string($part['tmp_name'] ?? null) || !is_uploaded_file($part['tmp_name']) ||
            ($size = filesize($part['tmp_name'])) < 1 || $size > 1048576 || $offset + $size > $total ||
            ($offset + $size < $total && $size < 65536)) {
            throw new RuntimeException('Invalid upload part.');
        }
        if (PostDocument::accepts(['name' => $name]) && $total > MediaTypes::DOCUMENT_BYTES) {
            throw new RuntimeException('Document exceeds size limit.');
        }
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && $total > MediaTypes::IMAGE_BYTES) {
            throw new RuntimeException('Image exceeds size limit.');
        }
        $state = $session->get(self::SLOT);
        if ($offset === 0) {
            if ($state) @unlink(self::path($state['token']));
            $state = ['token' => bin2hex(random_bytes(24)), 'name' => $name, 'user' => $user,
                'total' => $total, 'offset' => 0, 'expires' => time() + self::TTL];
            foreach (glob(base_path('storage/cache/upload-*.part')) ?: [] as $stale) {
                $modified = @filemtime($stale);
                if ($modified !== false && $modified < time() - self::TTL) @unlink($stale);
            }
        } elseif (!$state || !is_string($request->input('receipt')) ||
            !hash_equals($state['token'], $request->input('receipt')) || $state['user'] !== $user ||
            $state['total'] !== $total || $state['offset'] !== $offset ||
            $state['name'] !== $name || $state['expires'] < time()) {
            throw new RuntimeException('Upload expired.');
        }
        $path = self::path($state['token']);
        if ($offset && (!is_file($path) || filesize($path) !== $offset)) {
            throw new RuntimeException('Incomplete upload.');
        }
        if (file_put_contents($path, file_get_contents($part['tmp_name']), FILE_APPEND | LOCK_EX) !== $size) {
            @unlink($path);
            throw new RuntimeException('Storage unavailable.');
        }
        $state['offset'] += $size;
        try {
            $session->set(self::SLOT, $state);
        } catch (\Throwable $error) {
            @unlink($path);
            throw $error;
        }
        return ['receipt' => $state['token'], 'offset' => $state['offset']];
    }

    /** Substitute a completed receipt only after the receiving action has checked CSRF and access. */
    public static function take(Request $request, SessionManager|ApiUploadSlot $session, int $user): ?array
    {
        $receipt = $request->input('upload_receipt');
        if ($receipt === null) return $request->file('attachment');
        $state = $session->get(self::SLOT);
        if (!$state || !is_string($receipt) || !hash_equals($state['token'], $receipt) ||
            $state['user'] !== $user || $state['offset'] !== $state['total'] || $state['expires'] < time()) {
            return ['error' => UPLOAD_ERR_PARTIAL];
        }
        $session->forget(self::SLOT);
        $path = self::path($state['token']);
        if (!is_file($path) || filesize($path) !== $state['total']) return ['error' => UPLOAD_ERR_PARTIAL];
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) @unlink($path);
        });
        return ['tmp_name' => $path, 'name' => $state['name'], 'size' => $state['total'],
            'error' => UPLOAD_ERR_OK, 'assembled' => new self($path)];
    }

    public static function valid(array $file): bool
    {
        $path = $file['tmp_name'] ?? null;
        $parts = $file['assembled'] ?? null;
        return is_string($path) && (is_uploaded_file($path) ||
            ($parts instanceof self && $parts->path === $path && is_file($path)));
    }

    public static function move(array $file, string $to): bool
    {
        if (!self::valid($file)) return false;
        return ($file['assembled'] ?? null) instanceof self
            ? rename($file['tmp_name'], $to) : move_uploaded_file($file['tmp_name'], $to);
    }
}
