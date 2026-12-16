<?php

namespace RedeLivre\Support;

use JsonException;
use PDO;
use PDOException;

final class AuditLogger
{
    public function __construct(private PDO $pdo)
    {
    }

    public function log(?int $userId, string $event, array $metadata = []): void
    {
        try {
            $encoded = '{}';
            try {
                $encoded = json_encode($metadata, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $encoded = json_encode(['failed_to_encode' => true]);
            }
            $stmt = $this->pdo->prepare('INSERT INTO audit_trails (user_id, event, ip_address, user_agent, metadata) VALUES (:user_id, :event, :ip_address, :user_agent, :metadata)');
            $stmt->execute([
                ':user_id' => $userId,
                ':event' => $event,
                ':ip_address' => IpUtils::toBinary($_SERVER['REMOTE_ADDR'] ?? null),
                ':user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 255),
                ':metadata' => $encoded,
            ]);
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                throw $exception;
            }
            error_log('Audit log failure: ' . $exception->getMessage());
        }
    }
}
