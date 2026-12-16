<?php

namespace RedeLivre\Security;

use RuntimeException;

final class SessionManager
{
    private bool $started = false;
    private string $name;
    private ?string $savePath;

    public function __construct(string $name, ?string $savePath = null, private bool $https = false)
    {
        $this->name = $name;
        $this->savePath = $savePath ? rtrim($savePath, DIRECTORY_SEPARATOR) : null;
    }

    public function start(): void
    {
        if ($this->started) {
            return;
        }
        if (session_status() === PHP_SESSION_NONE) {
            if ($this->savePath) {
                if (!is_dir($this->savePath) && !mkdir($concurrentDirectory = $this->savePath, 0700, true) && !is_dir($concurrentDirectory)) {
                    throw new RuntimeException('Unable to create session save path: ' . $this->savePath);
                }
                if (!is_writable($this->savePath)) {
                    throw new RuntimeException('Session save path is not writable: ' . $this->savePath);
                }
                session_save_path($this->savePath);
            }
            $cookieParams = session_get_cookie_params();
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $cookieParams['path'] ?? '/',
                'domain' => $cookieParams['domain'] ?? '',
                'secure' => $this->https || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_name($this->name);
            session_start(['use_strict_mode' => 1, 'use_only_cookies' => 1, 'use_trans_sid' => 0]);
            $this->started = true;
            if (!isset($_SESSION['_flash'])) {
                $_SESSION['_flash'] = [];
            }
        }
    }

    public function regenerate(): void
    {
        if (!$this->started) {
            $this->start();
        }
        session_regenerate_id(true);
    }

    public function set(string $key, mixed $value): void
    {
        $this->ensureStarted();
        $_SESSION[$key] = $value;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();
        return $_SESSION[$key] ?? $default;
    }

    public function forget(string $key): void
    {
        $this->ensureStarted();
        unset($_SESSION[$key]);
    }

    public function flash(string $key, mixed $value): void
    {
        $this->ensureStarted();
        $_SESSION['_flash'][$key] = $value;
    }

    public function getFlash(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();
        if (!array_key_exists($key, $_SESSION['_flash'])) {
            return $default;
        }
        $value = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $value;
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }
}
