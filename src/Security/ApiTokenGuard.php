<?php

namespace RedeLivre\Security;

use DateInterval;
use DateTimeImmutable;
use RedeLivre\Http\Request;
use RedeLivre\Models\ApiTokenRepository;
use RedeLivre\Models\InstanceBanRepository;
use RedeLivre\Models\UserRepository;
use RuntimeException;

final class ApiTokenGuard
{
    public function __construct(
        private ApiTokenRepository $tokens,
        private UserRepository $users,
        private InstanceBanRepository $instanceBans,
        private ApiRateLimiter $rateLimiter,
        private string $tokenSecret,
        private int $tokenTtlHours,
        private int $maxActiveTokens,
        private int $maxRequestsPerMinute
    ) {
        if ($this->tokenSecret === '' || strlen($this->tokenSecret) < 32) {
            throw new RuntimeException('API token secret must be a long random string.');
        }
    }

    /**
     * @param array<string> $abilities
     * @return array{token:string,expires_at:?string,token_id:int,prefix:string}
     */
    public function issueToken(int $userId, string $name, array $abilities, Request $request): array
    {
        $this->tokens->pruneExpired();

        if ($this->instanceBans->isUserBanned($userId)) {
            throw new RuntimeException('User is banned from this instance.');
        }

        if ($this->maxActiveTokens > 0 && $this->tokens->countActiveForUser($userId) >= $this->maxActiveTokens) {
            $this->tokens->revokeOldestActiveForUser($userId, 'Rotated due to max token policy');
        }

        $prefix = strtoupper(bin2hex(random_bytes(8)));
        $body = bin2hex(random_bytes(32));
        $plainToken = $prefix . '.' . $body;

        $expiresAt = null;
        if ($this->tokenTtlHours > 0) {
            $expiresAt = (new DateTimeImmutable())->add(new DateInterval('PT' . $this->tokenTtlHours . 'H'));
        }

        $tokenHash = $this->hashToken($plainToken);
        $tokenId = $this->tokens->create(
            $userId,
            $name,
            $prefix,
            $tokenHash,
            $abilities,
            $expiresAt,
            $request->ip(),
            $request->userAgent()
        );

        return [
            'token' => $plainToken,
            'expires_at' => $expiresAt ? $expiresAt->format(DATE_ATOM) : null,
            'token_id' => $tokenId,
            'prefix' => $prefix,
        ];
    }

    /**
     * @return array{status:string,user:?array,token:?array,limit:?array}
     */
    public function authenticate(Request $request): array
    {
        $header = trim((string)$request->header('Authorization', ''));
        if ($header === '') {
            return [
                'status' => 'missing',
                'user' => null,
                'token' => null,
                'limit' => null,
            ];
        }

        if (!preg_match('/^Bearer\s+([A-Za-z0-9\.\-_]{32,})$/', $header, $matches)) {
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => null,
            ];
        }

        $tokenValue = $matches[1];
        if (!str_contains($tokenValue, '.')) {
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => null,
            ];
        }

        [$prefix, $secretPart] = explode('.', $tokenValue, 2);
        if ($prefix === '' || $secretPart === '') {
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => null,
            ];
        }

        $record = $this->tokens->findActiveByPrefix($prefix);
        if (!$record) {
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => null,
            ];
        }

        $expectedHash = $this->hashToken($prefix . '.' . $secretPart);
        if (!hash_equals($record['token_hash'], $expectedHash)) {
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => null,
            ];
        }

        if ($this->maxRequestsPerMinute > 0) {
            $rateKey = $record['id'] . '|' . ($request->ip() ?? '0.0.0.0');
            $limit = $this->rateLimiter->hit($rateKey, $this->maxRequestsPerMinute, 60);
            if (!$limit['allowed']) {
                return [
                    'status' => 'rate_limited',
                    'user' => null,
                    'token' => null,
                    'limit' => $limit,
                ];
            }
            $rateMeta = $limit;
        } else {
            $rateMeta = null;
        }

        $user = $this->users->findById((int)$record['user_id']);
        if (!$user || !(bool)$user['is_active'] || !empty($user['is_blocked'])) {
            $this->tokens->revoke((int)$record['id'], 'User inactive or blocked');
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => $rateMeta,
            ];
        }

        if ($this->instanceBans->isUserBanned((int)$user['id'])) {
            $this->tokens->revoke((int)$record['id'], 'User banned');
            return [
                'status' => 'invalid',
                'user' => null,
                'token' => null,
                'limit' => $rateMeta,
            ];
        }

        $record['abilities'] = $this->decodeAbilities($record['abilities'] ?? null);

        $this->tokens->touchUsage((int)$record['id'], $request->ip(), $request->userAgent());

        return [
            'status' => 'ok',
            'user' => $user,
            'token' => $record,
            'limit' => $rateMeta,
        ];
    }

    /**
     * @param array<string> $token
     */
    public function tokenHasAbility(array $token, string $ability): bool
    {
        if (!isset($token['abilities']) || !is_array($token['abilities'])) {
            return false;
        }
        return in_array('*', $token['abilities'], true) || in_array($ability, $token['abilities'], true);
    }

    /** A short-lived confirmation bound to this token, password and account. */
    public function adminConfirmation(array $auth, int $expires): string
    {
        $claim = implode('|', ['admin-v1', $auth['user']['id'], $auth['token']['id'],
            $auth['user']['password_hash'], $expires]);
        return $expires . '.' . hash_hmac('sha256', $claim, $this->tokenSecret);
    }

    public function hasAdminConfirmation(array $auth, string $confirmation): bool
    {
        $expires = (int)explode('.', $confirmation, 2)[0];
        return $expires > time() && $expires <= time() + 600
            && hash_equals($this->adminConfirmation($auth, $expires), $confirmation);
    }

    public function revokeToken(string $plainToken, ?string $reason = null): bool
    {
        if (!str_contains($plainToken, '.')) {
            return false;
        }
        [$prefix] = explode('.', $plainToken, 2);
        $record = $this->tokens->findActiveByPrefix($prefix);
        if (!$record) {
            return false;
        }
        $this->tokens->revoke((int)$record['id'], $reason);
        return true;
    }

    private function hashToken(string $token): string
    {
        return hash('sha3-512', $token . '|' . $this->tokenSecret);
    }

    /**
     * @return array<string>
     */
    private function decodeAbilities(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded)));
        }
        return [];
    }
}
