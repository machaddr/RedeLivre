<?php

namespace RedeLivre\Models;

use PDO;

final class InstanceSettingsRepository
{
    /** @var array<string, string|null> Request-local cache. */
    private array $values = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[$key] ?? $default;
        }
        $stmt = $this->pdo->prepare('SELECT setting_value FROM instance_settings WHERE setting_key = :key LIMIT 1');
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();
        $this->values[$key] = $value !== false ? (string)$value : null;
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, ?string $value): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO instance_settings (setting_key, setting_value) VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP');
        $stmt->execute([
            ':key' => $key,
            ':value' => $value,
        ]);
        $this->values[$key] = $value;
    }

    /**
     * @return array<string, string|null>
     */
    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT setting_key, setting_value FROM instance_settings');
        $settings = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    }
}
