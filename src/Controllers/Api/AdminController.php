<?php

namespace RedeLivre\Controllers\Api;

use DateTimeImmutable;
use DateTimeZone;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\FederationRepository;
use RedeLivre\Models\InstanceBanRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\AdminInsights;
use RedeLivre\Support\Timezones;
use function __t;

final class AdminController extends ApiController
{
    private FederationRepository $federation;
    private AdminInsights $insights;
    private InstanceBanRepository $instanceBans;
    private UserRepository $users;
    private SpaceRepository $spaces;
    private NewsletterRepository $newsletters;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->federation = new FederationRepository($this->app->db());
        $this->insights = new AdminInsights($this->app);
        $this->instanceBans = new InstanceBanRepository($this->app->db());
        $this->users = new UserRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
        $this->newsletters = new NewsletterRepository($this->app->db());
    }

    private function authorizeAdmin(Request $request, bool $requireConfirmation = true): array|Response
    {
        $auth = $this->authenticate($request, 'admin:access');
        if ($auth instanceof Response) {
            return $auth;
        }
        if (empty($auth['user']['is_admin'])) {
            return $this->forbidden('Administrator access required.');
        }
        $confirmation = (string)$request->header('X-Admin-Session', '');
        if ($requireConfirmation && !$this->guard()->hasAdminConfirmation($auth, $confirmation)) {
            return $this->forbidden('Please confirm your password to open administration.');
        }
        return $auth;
    }

    public function confirm(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request, false);
        if ($auth instanceof Response) {
            return $auth;
        }
        $body = $this->requireJsonBody($request);
        if ($body instanceof Response) {
            return $body;
        }
        $user = $auth['user'];
        $key = 'admin:' . $user['id'];
        $throttle = $this->app->loginThrottler();
        if ($throttle->tooManyAttempts($key, $request->ip())) {
            return $this->tooManyRequests(['remaining' => 0,
                'reset_at' => time() + (int)$this->app->config('security.login_attempt_window_seconds', 900)]);
        }
        if (!is_string($body['password'] ?? null) || !password_verify($body['password'], $user['password_hash'])) {
            $throttle->record($key, $request->ip(), false);
            $this->app->audit()->log((int)$user['id'], 'api.admin.confirm.failed');
            return $this->forbidden('Confirmation failed.');
        }
        $throttle->clearAttempts($key);
        $this->app->audit()->log((int)$user['id'], 'api.admin.confirm');
        return $this->json(['confirmation' => $this->guard()->adminConfirmation($auth, time() + 600)]);
    }

    public function reports(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) return $auth;
        $page = (new \RedeLivre\Moderation\ReportQueue($this->app->db()))->page($request, $auth['user']);
        return $this->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, array $params = []): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) return $auth;
        $fields = $this->requireJsonBody($request);
        if ($fields instanceof Response) return $fields;
        try {
            $id = ctype_digit((string)$params['id']) ? (int)$params['id'] : 0;
            (new \RedeLivre\Moderation\ContentReports($this->app))->review($auth['user'], $id, $fields);
            return $this->json(['updated' => true]);
        } catch (\DomainException $error) {
            return ReportController::failure($error);
        }
    }

    public function directory(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) return $auth;
        $section = $request->query('section', 'directory');
        if (!in_array($section, ['directory', 'newsletters', 'activity'], true)) {
            return $this->badRequest('Unknown directory.');
        }
        return $this->json((new \RedeLivre\Support\AdminDirectory($this->app))->page($request, $section, (int)$auth['user']['id']));
    }

    public function role(Request $request, array $params = []): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) return $auth;
        $fields = $this->requireJsonBody($request);
        if ($fields instanceof Response) return $fields;
        $error = (new \RedeLivre\Security\InstanceRoles($this->app))->change(
            $auth['user'], (int)($params['id'] ?? 0), $fields, $request->ip()
        );
        if ($error === null) return $this->json(['updated' => true]);
        $status = match ($error) {
            'admin.role_limit' => 429,
            'admin.role_password_error' => 422,
            default => 409,
        };
        return $this->json(['error' => ['code' => $error, 'message' => __($error)]], $status);
    }

    public function overview(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        return $this->json($this->insights->overviewPayload($request->query('days')));
    }

    public function updateSettings(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $locale = $payload['instance_locale'] ?? null;
        $timezone = $payload['instance_timezone'] ?? null;

        $changes = false;

        if ($locale !== null) {
            $locale = strtolower(trim((string)$locale));
            if ($locale === '' || !$this->app->translator()->hasLocale($locale)) {
                return $this->badRequest('Please provide a supported locale.');
            }
            if ($this->insights->selectedLocale() !== $locale) {
                $this->app->instanceSettings()->set('instance_locale', $locale);
                $this->app->translator()->setInstanceLocale($locale);
                $this->app->audit()->log((int)$auth['user']['id'], 'admin.locale.update', [
                    'locale' => $locale,
                ]);
                $changes = true;
            }
        }

        if ($timezone !== null) {
            $timezone = trim((string)$timezone);
            if ($timezone === '' || !Timezones::isValid($timezone)) {
                return $this->badRequest('Please provide a supported time zone.');
            }
            if ($this->insights->selectedTimezone() !== $timezone) {
                $this->app->instanceSettings()->set('instance_timezone', $timezone);
                $this->app->audit()->log((int)$auth['user']['id'], 'admin.timezone.update', [
                    'timezone' => $timezone,
                ]);
                $changes = true;
            }
        }

        if (!$changes) {
            return $this->json($this->insights->overviewPayload());
        }

        return $this->json($this->insights->overviewPayload());
    }

    public function addPeer(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $domain = strtolower(trim((string)($payload['domain'] ?? '')));
        $displayName = trim((string)($payload['display_name'] ?? ''));
        $sharedSecret = trim((string)($payload['shared_secret'] ?? ''));

        if (!\RedeLivre\Federation\HttpsDelivery::validDomain($domain)
            || $domain === strtolower((string)$this->app->config('federation.node_id'))) {
            return $this->badRequest('Please provide a valid domain name.');
        }
        if ($displayName === '' || mb_strlen($displayName) > 150) {
            return $this->badRequest('Enter a display name of up to 150 characters.');
        }
        if (strlen($sharedSecret) < 32) {
            return $this->badRequest('Shared secret must have at least 32 characters.');
        }
        if ($this->federation->findByDomain($domain)) {
            return $this->badRequest('Node already exists.');
        }

        $algorithm = $this->app->config('federation.signature_algorithm', 'sha3-512');
        $sharedSecretHash = hash($algorithm, $sharedSecret);
        $nodeId = $this->federation->addNode($domain, $displayName, $sharedSecretHash);

        $this->app->audit()->log((int)$auth['user']['id'], 'federation.node_add', [
            'node_id' => $nodeId,
            'domain' => $domain,
        ]);

        $peer = $this->insights->formatPeer($this->federation->findByDomain($domain));
        return $this->json([
            'peer' => $peer,
        ], 201);
    }

    public function updatePeerStatus(Request $request, array $params): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $nodeId = (int)($params['id'] ?? 0);
        $status = strtolower(trim((string)($payload['status'] ?? '')));
        if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
            return $this->badRequest('Invalid status provided.');
        }

        $node = $this->federation->findById($nodeId);
        if (!$node) {
            return $this->notFound('Node not found.');
        }

        $this->federation->updateStatus($nodeId, $status);
        $this->app->audit()->log((int)$auth['user']['id'], 'federation.node_update', [
            'node_id' => $nodeId,
            'domain' => $node['domain'] ?? null,
            'status' => $status,
        ]);

        return $this->json([
            'peers' => $this->insights->peers(),
        ]);
    }

    public function deleteNewsletter(Request $request, array $params = []): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->badRequest('Newsletter slug is required.');
        }

        $newsletter = $this->newsletters->findBySlug($slug);
        if (!$newsletter) {
            return $this->notFound('Newsletter not found.');
        }

        $this->newsletters->deleteNewsletter((int)$newsletter['id']);
        $this->app->audit()->log((int)$auth['user']['id'], 'admin.newsletter.delete', [
            'newsletter_id' => (int)$newsletter['id'],
            'slug' => $slug,
        ]);

        return $this->json([
            'deleted' => true,
            'slug' => $slug,
            'message' => __t('newsletters.delete.success', 'Newsletter deleted.'),
            'newsletters' => $this->insights->newsletters(),
        ]);
    }

    public function addInstanceBan(Request $request): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $type = strtolower(trim((string)($payload['type'] ?? '')));
        if (!in_array($type, ['user', 'ip', 'space'], true)) {
            return $this->badRequest('Ban type must be user, ip, or space.');
        }

        $reason = $payload['reason'] ?? null;
        if ($reason !== null) {
            $reason = trim((string)$reason);
            if (mb_strlen($reason) > 255) {
                return $this->badRequest('Reason must be 255 characters or fewer.');
            }
            if ($reason === '') {
                $reason = null;
            }
        }

        $expiresAt = null;
        if (!empty($payload['expires_at'])) {
            $expiresAt = $this->parseExpiry((string)$payload['expires_at']);
            if (!$expiresAt) {
                return $this->badRequest('Invalid expiration date provided.');
            }
        }

        if ($type === 'user') {
            $identifier = trim((string)($payload['user_identifier'] ?? ''));
            if ($identifier === '') {
                return $this->badRequest('Username or email is required.');
            }
            $user = $this->users->findByIdentifier($identifier);
            if (!$user) {
                return $this->badRequest('User not found.');
            }
            if ((int)$user['id'] === (int)$auth['user']['id']) {
                return $this->badRequest('You cannot ban your own account.');
            }
            if (!$this->instanceBans->banUser((int)$user['id'], (int)$auth['user']['id'], $reason, $expiresAt)) {
                return $this->badRequest(__('admin.ban_admin'));
            }
            $this->app->audit()->log((int)$auth['user']['id'], 'admin.instance_ban.user', [
                'target_user_id' => (int)$user['id'],
            ]);
        } elseif ($type === 'ip') {
            $ipAddress = trim((string)($payload['ip_address'] ?? ''));
            $normalized = $this->instanceBans->normalizeIp($ipAddress);
            if ($normalized === null) {
                return $this->badRequest('Please provide a valid IP address.');
            }
            if ($normalized === $this->instanceBans->normalizeIp($request->ip())) {
                return $this->badRequest(__('admin.own_address'));
            }
            $this->instanceBans->banIp($normalized, (int)$auth['user']['id'], $reason, $expiresAt);
            $this->app->audit()->log((int)$auth['user']['id'], 'admin.instance_ban.ip', [
                'ip_address' => $normalized,
            ]);
        } else {
            $spaceSlug = trim((string)($payload['space_slug'] ?? ''));
            if ($spaceSlug === '') {
                return $this->badRequest('Space slug is required.');
            }
            $space = $this->spaces->findBySlug($spaceSlug);
            if (!$space) {
                return $this->badRequest('Space not found.');
            }
            $this->instanceBans->banSpace((int)$space['id'], (int)$auth['user']['id'], $reason, $expiresAt);
            $this->app->audit()->log((int)$auth['user']['id'], 'admin.instance_ban.space', [
                'space_id' => (int)$space['id'],
            ]);
        }

        return $this->json([
            'bans' => $this->instanceBans->allActive(),
        ], 201);
    }

    public function removeInstanceBan(Request $request, array $params): Response
    {
        $auth = $this->authorizeAdmin($request);
        if ($auth instanceof Response) {
            return $auth;
        }

        $banId = (int)($params['id'] ?? 0);
        if ($banId <= 0) {
            return $this->badRequest('Invalid ban identifier.');
        }

        $ban = $this->instanceBans->findById($banId);
        if (!$ban) {
            return $this->notFound('Ban not found.');
        }

        $this->instanceBans->remove($banId);
        $this->app->audit()->log((int)$auth['user']['id'], 'admin.instance_ban.remove', [
            'ban_id' => $banId,
            'target_type' => $ban['target_type'] ?? null,
            'user_id' => $ban['user_id'] ?? null,
            'ip_address' => $ban['ip_address'] ?? null,
        ]);

        return $this->json([
            'bans' => $this->instanceBans->allActive(),
        ]);
    }

    private function parseExpiry(string $input): ?DateTimeImmutable
    {
        $configured = $this->app->instanceSettings()->get('instance_timezone', $this->app->config('app.default_timezone', 'UTC'));
        $timezone = is_string($configured) && Timezones::isValid($configured) ? $configured : 'UTC';
        $date = DateTimeImmutable::createFromFormat(DATE_ATOM, $input, new DateTimeZone($timezone))
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $input, new DateTimeZone($timezone));
        if (!$date) {
            return null;
        }
        return $date->setTimezone(new DateTimeZone('UTC'));
    }
}
