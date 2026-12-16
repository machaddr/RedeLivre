<?php

declare(strict_types=1);

namespace RedeLivre\Support;

use PDO;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;

final class NetworkSearch
{
    public const TYPES = ['users', 'spaces', 'newsletters', 'posts'];

    /** LIKE uses the column's Unicode collation. The escape character is explicit in every query. */
    public static function pattern(string $query, bool $prefix = false): string
    {
        return ($prefix ? '' : '%') . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    public function __construct(private PDO $db)
    {
    }

    public static function query(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, 120) : '';
    }

    public static function types(mixed $value): array
    {
        if (!is_string($value)) return self::TYPES;
        $types = array_intersect(self::TYPES, array_map('trim', explode(',', strtolower($value))));
        return $types ? array_values($types) : self::TYPES;
    }

    /** The web and API return identical matches, in the same order. */
    public function find(string $query, ?int $viewer, array $types, int $limit = 12): array
    {
        $results = array_fill_keys(self::TYPES, []);
        if ($query === '') return $results;
        $limit = max(1, min(50, $limit));
        foreach ($types as $type) {
            $repo = match ($type) {
                'users' => new UserRepository($this->db),
                'spaces' => new SpaceRepository($this->db),
                'newsletters' => new NewsletterRepository($this->db),
                'posts' => new PostRepository($this->db),
            };
            $results[$type] = $repo->search($query, $limit, $viewer);
        }
        return $results;
    }
}
