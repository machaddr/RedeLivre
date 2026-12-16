<?php

namespace RedeLivre\Database;

use PDO;
use PDOException;
use RuntimeException;

final class Connection
{
    /** @var array<string, PDO> */
    private static array $pool = [];

    public static function make(array $settings): PDO
    {
        $host = $settings['host'] ?? '127.0.0.1';
        $port = $settings['port'] ?? 3306;
        $dbname = $settings['name'] ?? '';
        $charset = $settings['charset'] ?? 'utf8mb4';
        $user = $settings['user'] ?? '';
        $password = $settings['password'] ?? '';

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);

        $poolKey = self::poolKey($host, (int)$port, $dbname, $charset, $user);
        $cached = self::$pool[$poolKey] ?? null;
        if ($cached instanceof PDO) {
            if (self::isConnectionAlive($cached)) {
                return $cached;
            }
            unset(self::$pool[$poolKey]);
        }

        try {
            $pdo = new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
            ]);
        } catch (PDOException $exception) {
            throw new RuntimeException('Unable to connect to the database: ' . $exception->getMessage(), 0, $exception);
        }

        self::$pool[$poolKey] = $pdo;

        return $pdo;
    }

    public static function disconnect(?PDO $pdo = null): void
    {
        if ($pdo === null) {
            self::$pool = [];
            return;
        }

        foreach (self::$pool as $key => $cached) {
            if ($cached === $pdo) {
                unset(self::$pool[$key]);
            }
        }
    }

    private static function poolKey(string $host, int $port, string $dbname, string $charset, string $user): string
    {
        return hash('sha256', implode('|', [$host, $port, $dbname, $charset, $user]));
    }

    private static function isConnectionAlive(PDO $pdo): bool
    {
        try {
            $statement = $pdo->query('SELECT 1');
            if ($statement === false) {
                return false;
            }
            $statement->closeCursor();
            return true;
        } catch (PDOException $exception) {
            return false;
        }
    }
}
