<?php

namespace RedeLivre\Http;

final class Response
{
    private string $content;
    private int $status;
    private array $headers = [];
    private ?\Closure $stream = null;

    private function __construct(string $content, int $status = 200)
    {
        $this->content = $content;
        $this->status = $status;
    }

    public static function make(string $content, int $status = 200): self
    {
        return new self($content, $status);
    }

    /** Serve a single byte range so browsers can seek within private media. */
    public static function file(string $path, string $range = ''): self
    {
        $size = (int)filesize($path);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        if (preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $matches) && ($matches[1] !== '' || $matches[2] !== '')) {
            $status = 206;
            if ($matches[1] === '') {
                $start = max(0, $size - (int)$matches[2]);
            } else {
                $start = (int)$matches[1];
                if ($matches[2] !== '') $end = min($end, (int)$matches[2]);
            }
            if ($start > $end) return self::make('', 416)->header('Content-Range', "bytes */$size");
        }
        $length = $end - $start + 1;
        $response = self::make('', $status)->header('Accept-Ranges', 'bytes')->header('Content-Length', (string)$length);
        if ($status === 206) $response->header('Content-Range', "bytes $start-$end/$size");
        $response->stream = static function () use ($path, $start, $length): void {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $file = fopen($path, 'rb');
            if (!$file) return;
            try {
                fseek($file, $start);
                while ($length > 0 && !feof($file) && !connection_aborted()) {
                    $buffer = fread($file, min($length, 65536));
                    if ($buffer === false || $buffer === '') break;
                    $length -= strlen($buffer);
                    echo $buffer;
                }
            } finally {
                fclose($file);
            }
        };
        return $response;
    }

    public static function view(string $template, array $data = [], int $status = 200): self
    {
        $content = app()->view()->render($template, $data);
        return self::make($content, $status);
    }

    public static function redirect(string $url, int $status = 302): self
    {
        // All application redirects are site-local, including form return paths.
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')
            || str_contains($url, '\\') || preg_match('/[\x00-\x1f\x7f]/', $url)) {
            $url = '/';
        }
        $response = new self('', $status);
        $response->headers['Location'] = $url;
        return $response;
    }

    public static function json(array $data, int $status = 200): self
    {
        $response = new self(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $status);
        $response->headers['Content-Type'] = 'application/json; charset=UTF-8';
        return $response;
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        // A self-hosted instance might not use Apache. Keep endpoint-specific
        // policies (especially sandboxed downloads and chat frames) intact.
        $this->headers += [
            'Content-Security-Policy' => "script-src 'self'; worker-src 'self' blob:; object-src 'none'; "
                . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->stream) {
            ($this->stream)();
        } else {
            echo $this->content;
        }
    }
}
