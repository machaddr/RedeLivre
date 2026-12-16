<?php

namespace RedeLivre\Security;

use RuntimeException;

final class PasswordHasher
{
    private int|string $algorithm;
    private array $options = [];

    public function __construct(int|string $algorithm, array $config)
    {
        $this->algorithm = $this->resolveAlgorithm($algorithm);
        $this->options = $this->buildOptions($config);
    }

    public function hash(string $password): string
    {
        $hash = password_hash($password, $this->algorithm, $this->options);
        if ($hash === false) {
            throw new RuntimeException('Failed to hash password.');
        }
        return $hash;
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm, $this->options);
    }

    private function resolveAlgorithm(int|string $algorithm): int|string
    {
        if (is_string($algorithm)) {
            $map = [
                'bcrypt' => PASSWORD_BCRYPT,
            ];
            if (defined('PASSWORD_ARGON2ID')) {
                $map['argon2id'] = PASSWORD_ARGON2ID;
            }
            if (defined('PASSWORD_ARGON2I')) {
                $map['argon2i'] = PASSWORD_ARGON2I;
            }
            $key = strtolower($algorithm);
            if (isset($map[$key])) {
                return $map[$key];
            }
        }
        return $algorithm;
    }

    private function buildOptions(array $config): array
    {
        $options = [];
        if (in_array($this->algorithm, [PASSWORD_BCRYPT, PASSWORD_DEFAULT], true)) {
            $cost = (int)($config['password_cost'] ?? 12);
            $options['cost'] = max(10, min($cost, 18));
        }
        if (defined('PASSWORD_ARGON2ID') && $this->algorithm === PASSWORD_ARGON2ID) {
            $options['memory_cost'] = (int)($config['password_memory_cost'] ?? PASSWORD_ARGON2_DEFAULT_MEMORY_COST);
            $options['time_cost'] = (int)($config['password_time_cost'] ?? PASSWORD_ARGON2_DEFAULT_TIME_COST);
            $options['threads'] = (int)($config['password_threads'] ?? PASSWORD_ARGON2_DEFAULT_THREADS);
        }
        if (defined('PASSWORD_ARGON2I') && $this->algorithm === PASSWORD_ARGON2I) {
            $options['memory_cost'] = (int)($config['password_memory_cost'] ?? PASSWORD_ARGON2_DEFAULT_MEMORY_COST);
            $options['time_cost'] = (int)($config['password_time_cost'] ?? PASSWORD_ARGON2_DEFAULT_TIME_COST);
            $options['threads'] = (int)($config['password_threads'] ?? PASSWORD_ARGON2_DEFAULT_THREADS);
        }
        return $options;
    }
}
