<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use RedeLivre\Http\Request;
use RuntimeException;

/** API clients have no PHP session. Serialize each token's upload state across requests. */
final class ApiUploadSlot
{
    private function __construct(private readonly string $path)
    {
    }

    private static function locked(array $auth, string $channel, callable $work): mixed
    {
        $key = hash('sha256', implode(':', [$auth['user']['id'], $auth['token']['id'], $channel]));
        // A separate stable lock lets us delete consumed receipts even when another
        // request is waiting. The number of lock files stays bounded at 16.
        $prefix = base_path('storage/cache/upload-');
        $handle = fopen($prefix . $key[0] . '.lock', 'c+b');
        if (!$handle) throw new RuntimeException('Upload cache unavailable.');
        try {
            if (!flock($handle, LOCK_EX)) throw new RuntimeException('Upload busy.');
            if ((int)fread($handle, 16) < time() - 300) {
                self::sweep($prefix . $key[0]);
                rewind($handle);
                fwrite($handle, (string)time());
            }
            return $work(new self($prefix . $key . '.state'));
        } finally {
            fclose($handle);
        }
    }

    private static function sweep(string $prefix): void
    {
        $cutoff = time() - UploadParts::TTL;
        foreach (glob($prefix . '*.state*') ?: [] as $file) {
            if (!preg_match('/^upload-[a-f0-9]{64}\.state(?:\.tmp)?$/D', basename($file))) continue;
            $modified = @filemtime($file);
            if ($modified !== false && $modified < $cutoff) @unlink($file);
        }
    }

    public static function append(Request $request, array $auth, string $channel): array
    {
        return self::locked($auth, $channel, static fn(self $slot) =>
            UploadParts::append($request, $slot, (int)$auth['user']['id']));
    }

    public static function attachment(Request $request, array $auth, string $channel): ?array
    {
        if ($request->input('upload_receipt') === null) return $request->file('attachment');
        if ($request->file('attachment')) throw new RuntimeException('Choose one file.');
        return self::locked($auth, $channel, static fn(self $slot) =>
            UploadParts::take($request, $slot, (int)$auth['user']['id']));
    }

    public function get(string $slot): ?array
    {
        if (!is_file($this->path)) return null;
        $data = json_decode((string)file_get_contents($this->path), true);
        return is_array($data[$slot] ?? null) ? $data[$slot] : null;
    }

    public function set(string $slot, array $state): void
    {
        $json = json_encode([$slot => $state], JSON_THROW_ON_ERROR);
        $temporary = $this->path . '.tmp';
        if (file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $this->path)) {
            @unlink($temporary);
            throw new RuntimeException('Cannot persist upload progress.');
        }
    }

    public function forget(string $slot): void
    {
        if (!unlink($this->path)) throw new RuntimeException('Cannot consume upload.');
    }
}
