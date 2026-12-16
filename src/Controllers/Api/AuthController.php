<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Timezones;

final class AuthController extends ApiController
{
    private const DEFAULT_SCOPES = [
        'feed:read',
        'posts:read',
        'spaces:read',
        'notifications:read',
        'profile:read',
        'search:read',
        'chats:read',
        'newsletters:read',
    ];

    private const ALLOWED_SCOPES = [
        'admin:access',
        'feed:read',
        'posts:read',
        'posts:write',
        'spaces:read',
        'notifications:read',
        'profile:read',
        'profile:write',
        'search:read',
        'chats:read',
        'chats:write',
        'newsletters:read',
        'newsletters:write',
    ];

    private UserRepository $users;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->users = new UserRepository($this->app->db());
    }

    public function issueToken(Request $request, array $params = []): Response
    {
        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $identifier = strtolower(trim((string)($payload['identifier'] ?? '')));
        $password = (string)($payload['password'] ?? '');
        $deviceName = trim((string)($payload['device_name'] ?? 'api'));
        $requestedScopes = $payload['scopes'] ?? null;

        if ($identifier === '' || $password === '') {
            return $this->badRequest('Identifier and password are required.');
        }

        if ($deviceName === '') {
            $deviceName = 'api';
        }
        $deviceName = substr($deviceName, 0, 100);

        $scopes = $this->normalizeScopes($requestedScopes);

        $throttler = $this->app->loginThrottler();
        $ip = $request->ip();

        if ($throttler->tooManyAttempts($identifier, $ip)) {
            $this->app->audit()->log(null, 'api.auth.throttled', [
                'identifier_hash' => substr(hash('sha3-512', $identifier), 0, 32),
                'ip' => $ip,
            ]);
            $retryAfter = (int)$this->app->config('security.login_attempt_window_seconds', 900);
            $resetAtTimestamp = DateTimes::nowUtc()->getTimestamp() + $retryAfter;
            return $this->tooManyRequests([
                'remaining' => 0,
                'reset_at' => $resetAtTimestamp,
            ]);
        }

        $user = $this->users->findByIdentifier($identifier);
        if (!$user || !(bool)$user['is_active'] || !empty($user['is_blocked'])) {
            $throttler->record($identifier, $ip, false);
            $this->app->audit()->log(null, 'api.auth.failed', [
                'identifier_hash' => substr(hash('sha3-512', $identifier), 0, 32),
                'ip' => $ip,
            ]);
            return $this->unauthorized('Invalid credentials provided.');
        }

        if (!password_verify($password, (string)$user['password_hash'])) {
            $throttler->record($identifier, $ip, false);
            $this->app->audit()->log((int)$user['id'], 'api.auth.failed', [
                'identifier_hash' => substr(hash('sha3-512', $identifier), 0, 32),
                'ip' => $ip,
            ]);
            return $this->unauthorized('Invalid credentials provided.');
        }

        if ($this->app->passwords()->needsRehash((string)$user['password_hash'])) {
            $newHash = $this->app->passwords()->hash($password);
            $this->users->updatePassword((int)$user['id'], $newHash);
        }

        $throttler->record($identifier, $ip, true);
        $throttler->clearAttempts($identifier);

        if (empty($user['is_admin'])) {
            $scopes = array_values(array_diff($scopes, ['admin:access']));
        }
        $issued = $this->guard()->issueToken((int)$user['id'], $deviceName, $scopes, $request);

        $this->app->audit()->log((int)$user['id'], 'api.auth.token.issued', [
            'prefix' => $issued['prefix'],
            'scopes' => $scopes,
            'ip' => $ip,
            'device' => $deviceName,
        ]);

        $blocked = $this->users->listBlockedUsers((int)$user['id']);
        $userPayload = \RedeLivre\Support\Api\Formatter::user($user);
        $userPayload['blocked_users'] = array_map(static fn ($row) => \RedeLivre\Support\Api\Formatter::userSummary($row), $blocked);

        return $this->json([
            'token' => [
                'access_token' => $issued['token'],
                'token_type' => 'Bearer',
                'expires_at' => $issued['expires_at'],
                'scopes' => $scopes,
            ],
            'user' => $userPayload,
        ], 201);
    }

    public function register(Request $request, array $params = []): Response
    {
        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $username = strtolower(trim((string)($payload['username'] ?? '')));
        $email = strtolower(trim((string)($payload['email'] ?? '')));
        $displayName = trim((string)($payload['display_name'] ?? ''));
        $password = (string)($payload['password'] ?? '');
        $passwordConfirmation = (string)($payload['password_confirmation'] ?? $password);

        if ($username === '' || !preg_match('/^[a-z0-9_]{3,30}$/', $username)) {
            return $this->badRequest('Username must be 3-30 characters of lowercase letters, numbers, or underscores.');
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->badRequest('A valid email address is required.');
        }

        if ($displayName === '' || mb_strlen($displayName) > 100) {
            return $this->badRequest('Display name is required and limited to 100 characters.');
        }

        if ($password === '' || $password !== $passwordConfirmation || strlen($password) < 12) {
            return $this->badRequest('Passwords must match, contain at least 12 characters, and be non-empty.');
        }

        if ($this->users->findByUsername($username)) {
            return $this->badRequest('This username is already taken.');
        }

        if ($this->users->findByEmail($email)) {
            return $this->badRequest('This email address is already registered.');
        }

        $hash = $this->app->passwords()->hash($password);
        $nodeId = (string)$this->app->config('federation.node_id', 'rede-node');

        $defaultTimezone = (string)$this->app->config('app.default_timezone', 'UTC');
        if (!Timezones::isValid($defaultTimezone)) {
            $defaultTimezone = 'UTC';
        }

        $defaultLocale = $this->app->translator()->instanceLocale();
        $userId = $this->users->create($username, $email, $displayName, $hash, $nodeId, $defaultTimezone, $defaultLocale);
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Account created but could not be loaded.');
        }

        $this->app->audit()->log($userId, 'api.user.register', [
            'username' => $username,
            'email_hash' => substr(hash('sha3-512', $email), 0, 16),
        ]);

        $blocked = $this->users->listBlockedUsers($userId);
        $userPayload = \RedeLivre\Support\Api\Formatter::user($user);
        $userPayload['blocked_users'] = array_map(static fn ($row) => \RedeLivre\Support\Api\Formatter::userSummary($row), $blocked);

        return $this->json([
            'user' => $userPayload,
            'message' => 'Account created. You can now sign in.',
        ], 201);
    }

    public function revokeToken(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $header = trim((string)$request->header('Authorization', ''));
        $tokenValue = preg_replace('/^Bearer\s+/', '', $header);
        if (!is_string($tokenValue) || $tokenValue === '') {
            return $this->badRequest('Bearer token missing from Authorization header.');
        }

        $this->guard()->revokeToken($tokenValue, 'Revoked by user via API');

        $this->app->audit()->log((int)$auth['user']['id'], 'api.auth.token.revoked', [
            'token_id' => $auth['token']['id'] ?? null,
        ]);

        return $this->json([
            'revoked' => true,
        ]);
    }

    private function normalizeScopes(mixed $requestedScopes): array
    {
        if (!is_array($requestedScopes)) {
            return self::DEFAULT_SCOPES;
        }

        $valid = [];
        foreach ($requestedScopes as $scope) {
            if (!is_string($scope)) {
                continue;
            }
            $scope = strtolower(trim($scope));
            if (in_array($scope, self::ALLOWED_SCOPES, true)) {
                $valid[] = $scope;
            }
        }

        if (empty($valid)) {
            return self::DEFAULT_SCOPES;
        }

        return array_values(array_unique($valid));
    }
}
