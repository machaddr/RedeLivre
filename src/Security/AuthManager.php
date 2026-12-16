<?php

namespace RedeLivre\Security;

use DateInterval;
use DateTimeImmutable;
use PDO;
use RedeLivre\Models\InstanceBanRepository;
use RedeLivre\Security\PasswordHasher;
use RedeLivre\Support\AuditLogger;
use RedeLivre\Support\IpUtils;

final class AuthManager
{
    private const SESSION_KEY = 'auth_session_id';
    private ?array $user = null;

    public function __construct(
        private PDO $pdo,
        private SessionManager $session,
        private LoginThrottler $throttler,
        private AuditLogger $auditLogger,
        private PasswordHasher $hasher,
        private InstanceBanRepository $instanceBans
    ) {
        $this->session->start();
    }

    public function attempt(string $identifier, string $password): bool
    {
        $identifier = trim($identifier);
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        if ($this->instanceBans->isIpBanned($ip)) {
            $this->throttler->record($identifier, $ip, false);
            $this->auditLogger->log(null, 'auth.banned_ip', ['identifier' => $identifier, 'ip' => $ip]);
            return false;
        }

        if ($this->throttler->tooManyAttempts($identifier, $ip)) {
            $this->auditLogger->log(null, 'auth.locked', ['identifier' => $identifier]);
            return false;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE (username = :username OR email = :email) LIMIT 1');
        $stmt->execute([
            ':username' => $identifier,
            ':email' => $identifier,
        ]);
        $user = $stmt->fetch();

        if (!$user || !(bool)$user['is_active'] || !empty($user['is_blocked'])) {
            $this->throttler->record($identifier, $ip, false);
            $this->auditLogger->log(null, 'auth.failed', ['identifier' => $identifier]);
            return false;
        }

        if (!password_verify($password, $user['password_hash'])) {
            $this->throttler->record($identifier, $ip, false);
            $this->auditLogger->log($user['id'], 'auth.failed', ['identifier' => $identifier]);
            return false;
        }

        if ($this->instanceBans->isUserBanned((int)$user['id'])) {
            $this->throttler->record($identifier, $ip, false);
            $this->auditLogger->log((int)$user['id'], 'auth.banned_user', ['identifier' => $identifier]);
            return false;
        }

        if ($this->hasher->needsRehash($user['password_hash'])) {
            $this->rehashPassword((int)$user['id'], $password);
        }

        $sessionId = bin2hex(random_bytes(64));
        $expiresAt = (new DateTimeImmutable())->add(new DateInterval('P14D'));

        $insert = $this->pdo->prepare('INSERT INTO user_sessions (id, user_id, csrf_token, ip_address, user_agent, expires_at) VALUES (:id, :user_id, :csrf_token, :ip_address, :user_agent, :expires_at)');
        $insert->execute([
            ':id' => $sessionId,
            ':user_id' => (int)$user['id'],
            ':csrf_token' => bin2hex(random_bytes(64)),
            ':ip_address' => IpUtils::toBinary($ip),
            ':user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 255),
            ':expires_at' => $expiresAt->format('Y-m-d H:i:s'),
        ]);

        $this->session->regenerate();
        $this->session->set(self::SESSION_KEY, $sessionId);
        $this->session->set('user_id', (int)$user['id']);

        $this->throttler->record($identifier, $ip, true);
        $this->throttler->clearAttempts($identifier);
        $this->auditLogger->log((int)$user['id'], 'auth.login', ['session' => $sessionId]);

        $this->user = $user;

        return true;
    }

    public function logout(): void
    {
        $sessionId = $this->session->get(self::SESSION_KEY);
        if ($sessionId) {
            $stmt = $this->pdo->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE id = :id');
            $stmt->execute([':id' => $sessionId]);
            $this->auditLogger->log($this->session->get('user_id'), 'auth.logout', ['session' => $sessionId]);
        }

        $this->session->forget(self::SESSION_KEY);
        $this->session->forget('user_id');
        $this->user = null;
        $this->session->regenerate();
    }

    public function user(): ?array
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $sessionId = $this->session->get(self::SESSION_KEY);
        if (!$sessionId) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT u.* FROM user_sessions us JOIN users u ON u.id = us.user_id WHERE us.id = :id AND us.revoked_at IS NULL AND us.expires_at > NOW() LIMIT 1');
        $stmt->execute([':id' => $sessionId]);
        $row = $stmt->fetch();
        if (
            !$row
            || !(bool)$row['is_active']
            || !empty($row['is_blocked'])
            || $this->instanceBans->isUserBanned((int)$row['id'])
        ) {
            $this->logout();
            return null;
        }

        $this->user = $row;
        return $this->user;
    }

    public function id(): ?int
    {
        $user = $this->user();
        return $user ? (int)$user['id'] : null;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function requireAuth(): void
    {
        if (!$this->check()) {
            header('Location: /login');
            exit;
        }
    }

    private function rehashPassword(int $userId, string $password): void
    {
        $newHash = $this->hasher->hash($password);
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute([
            ':hash' => $newHash,
            ':id' => $userId,
        ]);
    }
}
