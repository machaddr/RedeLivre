<?php

declare(strict_types=1);

namespace RedeLivre\Database;

use PDO;
use RuntimeException;

/** Check required columns and report targets without changing the database. */
final class SchemaCheck
{
    /** @return array{tables:int,missing:list<string>} */
    public static function inspect(PDO $db, ?string $schemaPath = null): array
    {
        $path = $schemaPath ?? base_path('database/schema.sql');
        if (!is_readable($path)) throw new RuntimeException('Cannot read the schema.');
        $schema = file_get_contents($path);
        preg_match_all('/CREATE TABLE (\w+) \((.*?)\n\) ENGINE/s', (string)$schema, $tables, PREG_SET_ORDER);
        $columns = $db->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        if (!$tables || !$columns) throw new RuntimeException('Cannot read the schema.');
        $missing = [];
        foreach ($tables as [, $table, $body]) {
            preg_match_all('/^\s+([a-z]\w+)\s+/m', $body, $fields);
            foreach (array_diff($fields[1], $columns[$table] ?? []) as $field) {
                $missing[] = "$table.$field";
            }
        }
        // A pre-upgrade reports table can have all the columns but reject newer targets.
        if (in_array('kind', $columns['content_reports'] ?? [], true)) {
            $type = $db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='content_reports' AND COLUMN_NAME='kind'")->fetchColumn();
            if (str_starts_with(strtolower((string)$type), 'enum(')) {
                foreach (\RedeLivre\Moderation\ReportTarget::KINDS as $kind) {
                    if (!str_contains($type, "'$kind'")) $missing[] = "content_reports.kind ($kind)";
                }
            }
        }
        return ['tables' => count($tables), 'missing' => $missing];
    }
}
