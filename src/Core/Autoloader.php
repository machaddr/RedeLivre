<?php

namespace RedeLivre\Core;

final class Autoloader
{
    public static function register(): void
    {
        spl_autoload_register(function (string $class): void {
            $prefix = 'RedeLivre\\';
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relative);
            $file = base_path('src/' . $relativePath . '.php');
            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
