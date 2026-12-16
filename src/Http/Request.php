<?php

namespace RedeLivre\Http;

final class Request
{
    private string $method;
    private string $path;
    private array $query;
    private array $body;
    private array $files;
    private array $server;
    private array $headers = [];
    private string $rawBody;
    private ?array $jsonBody = null;
    private ?string $jsonError = null;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $this->path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $this->query = filter_input_array(INPUT_GET, FILTER_SANITIZE_SPECIAL_CHARS) ?? [];
        $this->rawBody = file_get_contents('php://input') ?: '';
        $this->body = filter_input_array(INPUT_POST, FILTER_UNSAFE_RAW) ?? [];
        $this->files = $_FILES ?? [];
        $this->server = $_SERVER ?? [];

        $this->parseJsonPayload();

        foreach ($this->server as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $this->headers[$name] = $value;
            }
        }
        if (isset($this->server['CONTENT_TYPE'])) {
            $this->headers['Content-Type'] = $this->server['CONTENT_TYPE'];
        }
        if (isset($this->server['CONTENT_LENGTH'])) {
            $this->headers['Content-Length'] = $this->server['CONTENT_LENGTH'];
        }
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return rtrim($this->path, '/') ?: '/';
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->body)) {
            return is_string($this->body[$key]) ? trim($this->body[$key]) : $this->body[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        if (is_array($this->jsonBody) && array_key_exists($key, $this->jsonBody)) {
            return $this->jsonBody[$key];
        }
        return $default;
    }

    /** Read only submitted form fields, preserving spaces in credentials. */
    public function formFields(array $keys): array
    {
        return array_intersect_key($this->body, array_flip($keys));
    }

    public function inputs(array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->input($key);
        }
        return $result;
    }

    public function all(): array
    {
        $json = $this->jsonBody ?? [];
        return array_merge($this->query, $this->body, $json);
    }

    public function file(string $key): mixed
    {
        return $this->files[$key] ?? null;
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function ip(): ?string
    {
        $forwarded = $this->server['HTTP_X_FORWARDED_FOR'] ?? null;
        if ($forwarded) {
            return trim(explode(',', $forwarded)[0]);
        }
        return $this->server['REMOTE_ADDR'] ?? null;
    }

    public function userAgent(): string
    {
        return (string)($this->server['HTTP_USER_AGENT'] ?? 'unknown');
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isGet(): bool
    {
        return $this->method === 'GET';
    }

    public function wantsJson(): bool
    {
        $accept = $this->server('HTTP_ACCEPT');
        return is_string($accept) && str_contains($accept, 'application/json');
    }

    public function header(string $name, mixed $default = null): mixed
    {
        $normalized = str_replace(' ', '-', ucwords(strtolower(str_replace('-', ' ', $name))));
        return $this->headers[$normalized] ?? $default;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function json(?string $key = null, mixed $default = null): mixed
    {
        if (!is_array($this->jsonBody)) {
            return $key === null ? [] : $default;
        }
        if ($key === null) {
            return $this->jsonBody;
        }
        return $this->jsonBody[$key] ?? $default;
    }

    public function hasJson(): bool
    {
        return is_array($this->jsonBody);
    }

    public function jsonError(): ?string
    {
        return $this->jsonError;
    }

    private function parseJsonPayload(): void
    {
        $contentType = $this->server['CONTENT_TYPE'] ?? $this->server['HTTP_CONTENT_TYPE'] ?? '';
        if (!is_string($contentType)) {
            $contentType = '';
        }
        $contentType = strtolower(trim(explode(';', $contentType)[0]));

        if (!in_array($this->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        if ($contentType === 'application/json' || str_ends_with($contentType, '+json')) {
            if ($this->rawBody === '') {
                $this->jsonBody = [];
                return;
            }

            $decoded = json_decode($this->rawBody, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $this->jsonBody = $decoded;
            } else {
                $this->jsonError = json_last_error_msg();
                $this->jsonBody = null;
            }
            return;
        }

        if ($contentType === 'application/x-www-form-urlencoded' || $contentType === 'multipart/form-data') {
            return;
        }

        // Reject unexpected bodies by default to avoid unsafe parsing tricks.
        if ($this->rawBody !== '') {
            $this->jsonError = 'Unsupported content type: ' . $contentType;
            $this->jsonBody = null;
        }
    }
}
