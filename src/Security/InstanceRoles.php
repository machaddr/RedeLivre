<?php

declare(strict_types=1);

namespace RedeLivre\Security;

use PDO;
use RedeLivre\Core\Application;

/** Shared by the browser and the token-authenticated mobile API. */
final class InstanceRoles
{
    public function __construct(private Application $app)
    {
    }

    public function eligible(array $member, int $actorId): bool
    {
        if ((int)$member['id'] === $actorId || $actorId <= 0) return false;
        // An existing grant can still be removed after a suspension.
        return !empty($member['is_admin']) || $this->activeLocal($member);
    }

    private function activeLocal(array $user): bool
    {
        return !empty($user['is_active']) && empty($user['is_blocked']) && empty($user['ban_id'])
            && $user['federation_node_id'] === $this->app->config('federation.node_id', 'rede-node');
    }

    /** Returns a translation key on rejection and null on success. */
    public function change(array $actor, int $id, array $fields, ?string $ip): ?string
    {
        $actorId = (int)$actor['id'];
        $action = $fields['action'] ?? null;
        $confirm = $fields['confirm'] ?? null;
        if ($id < 1 || $id === $actorId || empty($actor['is_admin']) || !is_string($confirm)
            || !in_array($action, ['grant', 'revoke'], true)) {
            return 'admin.changed';
        }

        $key = 'admin:' . $actorId;
        $throttle = $this->app->loginThrottler();
        if ($throttle->tooManyAttempts($key, $ip)) return 'admin.role_limit';
        $password = $fields['password'] ?? null;
        if (!is_string($password) || $password === '' || !password_verify($password, $actor['password_hash'])) {
            $throttle->record($key, $ip, false);
            $this->app->audit()->log($actorId, 'admin.role.failed', ['target_user_id' => $id]);
            return 'admin.role_password_error';
        }
        $throttle->clearAttempts($key);

        $db = $this->app->db();
        $db->beginTransaction();
        try {
            // Lock in primary key order. Checking the other administrator under this
            // lock prevents two administrators from removing each other at once.
            $stmt = $db->prepare('SELECT id, username, password_hash, federation_node_id, is_active, is_blocked, is_admin
                FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $stmt->execute([$actorId, $id]);
            $users = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'id');
            $banned = $db->prepare('SELECT user_id, id FROM instance_bans WHERE user_id IN (?, ?)
                AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP()) FOR UPDATE');
            $banned->execute([$actorId, $id]);
            foreach ($banned->fetchAll(PDO::FETCH_KEY_PAIR) as $uid => $ban) {
                $users[$uid]['ban_id'] = $ban;
            }
            $grant = $action === 'grant';
            if (empty($users[$actorId]['is_admin']) || !$this->activeLocal($users[$actorId])
                || !hash_equals($users[$actorId]['password_hash'], $actor['password_hash'])
                || !isset($users[$id]) || !$this->eligible($users[$id], $actorId)
                || $users[$id]['username'] !== $confirm || (bool)$users[$id]['is_admin'] === $grant) {
                $db->rollBack();
                return 'admin.changed';
            }

            $db->prepare('UPDATE users SET is_admin = ? WHERE id = ?')->execute([(int)$grant, $id]);
            $db->prepare('UPDATE user_sessions SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND revoked_at IS NULL')
                ->execute([$id]);
            $db->prepare("UPDATE api_tokens SET revoked_at = UTC_TIMESTAMP(), revoke_reason = 'instance_role_changed'
                WHERE user_id = ? AND revoked_at IS NULL")->execute([$id]);
            $this->app->audit()->log($actorId, 'admin.role.' . $action,
                ['target_user_id' => $id, 'username' => $confirm]);
            $db->commit();
            return null;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
