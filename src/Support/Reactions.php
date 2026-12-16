<?php

namespace RedeLivre\Support;

final class Reactions
{
    private const REACTIONS = [
        'like' => [
            'label' => 'Like',
            'emoji' => '👍',
        ],
        'applause' => [
            'label' => 'Applause',
            'emoji' => '👏',
        ],
        'heart' => [
            'label' => 'Heart',
            'emoji' => '❤️',
        ],
        'laugh' => [
            'label' => 'Laugh',
            'emoji' => '😄',
        ],
        'support' => [
            'label' => 'Support',
            'emoji' => '🤝',
        ],
        'enlight' => [
            'label' => 'Enlight',
            'emoji' => '💡',
        ],
    ];

    public static function all(): array
    {
        return self::REACTIONS;
    }

    public static function keys(): array
    {
        return array_keys(self::REACTIONS);
    }

    public static function has(string $reaction): bool
    {
        return array_key_exists($reaction, self::REACTIONS);
    }
}
