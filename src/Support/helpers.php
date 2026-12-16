<?php

use RedeLivre\Core\Application;

// The cPanel package keeps the front controller and uploads in a sibling
// directory. Use the same public path for HTTP, CLI tasks and health checks.
if (defined('BASE_PATH') && is_file(BASE_PATH . '/config/public_html.enabled')) {
    define('REDE_PUBLIC_ROOT', dirname(BASE_PATH) . '/public_html');
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $base = BASE_PATH ?? __DIR__ . '/..';
        if ($path === '') {
            return rtrim($base, '/');
        }
        $relative = ltrim($path, '/');
        if (defined('REDE_PUBLIC_ROOT') && ($relative === 'public' || str_starts_with($relative, 'public/'))) {
            return REDE_PUBLIC_ROOT . substr($relative, 6);
        }
        return rtrim($base, '/') . '/' . $relative;
    }
}

if (!function_exists('app')) {
    function app(): Application
    {
        return Application::getInstance();
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return app()->config($key, $default);
    }
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $tokenName = config('security.csrf_token_name');
        $tokenValue = app()->csrf()->getOrCreateToken();
        return '<input type="hidden" data-token name="' . e($tokenName) . '" value="' . e($tokenValue) . '">';
    }
}

if (!function_exists('redirect_url')) {
    function redirect_url(string $path): string
    {
        $base = rtrim(config('app.base_url'), '/');
        return $base . ($path === '/' ? '' : $path);
    }
}

if (!function_exists('timezone_time')) {
    function timezone_time(?string $datetime, ?string $timezone, string $format = 'Y-m-d H:i'): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }

        $resolvedTz = \RedeLivre\Support\Timezones::resolve($timezone);
        $display = \RedeLivre\Support\Timezones::format($datetime, $resolvedTz, $format);
        $iso = \RedeLivre\Support\Timezones::formatIso($datetime, $resolvedTz);
        $label = \RedeLivre\Support\Timezones::describe($resolvedTz);

        return '<time datetime="' . e($iso) . '" title="' . e($label) . '">' . e($display) . '</time>';
    }
}

if (!function_exists('__')) {
    function __(string $key, array $replace = [], ?string $locale = null): string
    {
        return app()->translator()->translate($key, $replace, $locale);
    }
}

if (!function_exists('__t')) {
    function __t(string $key, string $default, array $replace = [], ?string $locale = null): string
    {
        return app()->translator()->translate($key, $replace, $locale, $default);
    }
}
