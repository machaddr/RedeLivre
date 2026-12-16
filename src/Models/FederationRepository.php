<?php

namespace RedeLivre\Models;

use PDO;

final class FederationRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function allNodes(): array
    {
        $stmt = $this->pdo->query("SELECT n.id, n.domain, n.display_name, n.status, n.last_seen_at,
                n.created_at, n.updated_at, c.created_at AS delivery_started_at,
                c.processed_at AS last_delivery_at, c.status AS delivery_status
            FROM federation_nodes n
            LEFT JOIN federation_events c ON c.id = (
                SELECT e.id FROM federation_events e
                WHERE e.node_id = n.id AND e.event_type = 'delivery.cursor' ORDER BY e.id DESC LIMIT 1
            )
            ORDER BY n.created_at DESC, n.id DESC");
        return $stmt->fetchAll();
    }

    public function findByDomain(string $domain): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM federation_nodes WHERE domain = :domain LIMIT 1');
        $stmt->execute([':domain' => strtolower($domain)]);
        $node = $stmt->fetch();
        return $node ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM federation_nodes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $node = $stmt->fetch();
        return $node ?: null;
    }

    public function addNode(string $domain, string $displayName, string $sharedSecretHash): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO federation_nodes (domain, display_name, shared_secret_hash, status) VALUES (:domain, :display_name, :shared_secret_hash, :status)');
        $stmt->execute([
            ':domain' => strtolower($domain),
            ':display_name' => $displayName,
            ':shared_secret_hash' => $sharedSecretHash,
            ':status' => 'pending',
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateStatus(int $nodeId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE federation_nodes SET status = :status, updated_at = NOW() WHERE id = :id');
        $stmt->execute([
            ':status' => $status,
            ':id' => $nodeId,
        ]);
    }

    public function touchNode(int $nodeId): void
    {
        $stmt = $this->pdo->prepare('UPDATE federation_nodes SET last_seen_at = NOW(), updated_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $nodeId]);
    }

    public function recordEvent(int $nodeId, string $type, array $payload, string $signature, string $status = 'pending'): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO federation_events (node_id, event_type, payload, signature, status) VALUES (:node_id, :event_type, :payload, :signature, :status)');
        $stmt->execute([
            ':node_id' => $nodeId,
            ':event_type' => $type,
            ':payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':signature' => $signature,
            ':status' => $status,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function listPendingEvents(string $type): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM federation_events WHERE event_type = :event_type AND status = "pending" ORDER BY created_at ASC');
        $stmt->execute([':event_type' => $type]);
        return $stmt->fetchAll();
    }
}
