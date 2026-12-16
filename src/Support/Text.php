<?php

namespace RedeLivre\Support;

final class Text
{
    public static function slugify(string $value): string
    {
        $value = strtolower($value);
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? $value;
        $value = trim($value, '-');
        return $value ?: bin2hex(random_bytes(4));
    }
}
