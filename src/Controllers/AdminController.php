<?php

namespace RedeLivre\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Federation\Inbox;
use RedeLivre\Models\FederationRepository;
use RedeLivre\Models\InstanceBanRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\AdminInsights;
use RedeLivre\Support\AdminDirectory;
use RedeLivre\Support\InstanceHealth;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Insights\InstanceMetrics;
use RedeLivre\Support\Timezones;
use RuntimeException;
use function __;
use function __t;
use function e;

final class AdminController extends Controller
{
    private const FEDERATION_SECTION = '/admin/settings?section=federation';
    private const MODERATION_SECTION = '/admin/settings?section=moderation';
    private NewsletterRepository $newsletters;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->newsletters = new NewsletterRepository($this->app->db());
    }

    public function settings(Request $request): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }

        $insights = new AdminInsights($this->app);
        $requested = $request->query('section');
        $sections = ['overview', 'directory', 'reports', 'moderation', 'newsletters', 'federation', 'activity', 'health', 'defaults'];
        $section = in_array($requested, $sections, true) ? $requested : 'overview';
        if ($section === 'health' && $request->query('format') === 'json') {
            return Response::json((new InstanceHealth($this->app))->report())
                ->header('Content-Disposition', 'attachment; filename="rede-livre-health-' . gmdate('Ymd-His') . '.json"')
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Content-Type-Options', 'nosniff');
        }

        // Fetch only the selected section. Counts, audit rows and large lists
        // should not run on every administration request.
        $data = match ($section) {
            'reports' => ['queue' => (new \RedeLivre\Moderation\ReportQueue($this->app->db()))->page($request, $authUser)],
            'moderation' => [
                'instanceBans' => $insights->instanceBans(),
                'prefill' => is_string($request->query('target')) ? mb_substr($request->query('target'), 0, 64) : '',
                'targetType' => $request->query('type'),
            ],
            'directory', 'newsletters', 'activity' => ['directory' => (new AdminDirectory($this->app))->page($request, $section, (int)$authUser['id'])],
            'federation' => ['peers' => $insights->peers()],
            'health' => [
                'health' => (new InstanceHealth($this->app))->report(),
                'attention' => $request->query('show') === 'attention',
            ],
            'defaults' => [
                'locales' => $insights->localeMap(),
                'selectedLocale' => $insights->selectedLocale(),
                'timezones' => $insights->timezoneOptions(),
                'selectedTimezone' => $insights->selectedTimezone(),
            ],
            default => [
                'report' => InstanceMetrics::report($this->app->db(), $request->query('days'), $request->query('metric')),
                'activity' => $insights->recentActivity(),
                'pendingPeerCount' => $insights->pendingPeerCount(),
            ],
        };

        return $this->view('admin/settings', $data + [
            'section' => $section,
            'openReports' => (new \RedeLivre\Moderation\ReportQueue($this->app->db()))->countOpen(),
            'authUser' => $authUser,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function role(Request $request, array $params = []): Response
    {
        $actor = $this->app->auth()->user();
        if (empty($actor['is_admin'])) return Response::make('Forbidden', 403);
        $to = '/admin/settings?section=directory';
        if (!$request->isPost() || !$this->validateCsrf($request)) return $this->redirect($to);
        $fields = $request->formFields(['action', 'confirm', 'password']);
        $error = (new \RedeLivre\Security\InstanceRoles($this->app))->change(
            $actor, (int)($params['id'] ?? 0), $fields, $request->ip()
        );
        if ($error !== null) {
            $this->app->session()->flash('error', __($error));
        } else {
            $this->app->session()->flash('success', __('admin.activity.' . $fields['action'], ['username' => $fields['confirm']]));
            $to .= '&q=' . rawurlencode($fields['confirm']);
        }
        return $this->redirect($to);
    }

    public function archiveSpace(Request $request, array $params = []): Response
    {
        $actor = $this->app->auth()->user();
        if (empty($actor['is_admin'])) return Response::make('Forbidden', 403);
        $to = '/admin/settings?section=directory&group=spaces';
        if (!$request->isPost() || !$this->validateCsrf($request)) return $this->redirect($to);
        $spaces = new SpaceRepository($this->app->db());
        $slug = $params['slug'] ?? '';
        $space = $spaces->findBySlug($slug);
        $action = $request->input('action');
        if (!$space || $request->input('confirm') !== $space['slug']
            || !in_array($action, ['archive', 'restore'], true)
            || (bool)$space['archived'] === ($action === 'archive')) {
            $this->app->session()->flash('error', __('admin.changed'));
            return $this->redirect($to);
        }
        $spaces->setArchived((int)$space['id'], $action === 'archive');
        $this->app->audit()->log((int)$actor['id'], 'admin.space.' . $action,
            ['space_id' => (int)$space['id'], 'slug' => $space['slug']]);
        $this->app->session()->flash('success', __('admin.activity.' . ($action === 'archive' ? 'archived' : 'restored'),
            ['slug' => $space['slug']]));
        return $this->redirect($to);
    }

    public function updateSettings(Request $request): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/admin/settings?section=defaults');
        }

        $insights = new AdminInsights($this->app);
        $localeInput = strtolower(trim((string)$request->input('instance_locale', '')));
        if ($localeInput === '' || !$this->app->translator()->hasLocale($localeInput)) {
            $this->app->session()->flash('error', 'Please choose a supported language.');
            return $this->redirect('/admin/settings?section=defaults');
        }

        $timezoneInput = trim((string)$request->input('instance_timezone', ''));
        if ($timezoneInput === '' || !Timezones::isValid($timezoneInput)) {
            $this->app->session()->flash('error', __('admin.settings.timezone_error'));
            return $this->redirect('/admin/settings?section=defaults');
        }

        if ($insights->selectedLocale() !== $localeInput) {
            $this->app->instanceSettings()->set('instance_locale', $localeInput);
            $this->app->translator()->setInstanceLocale($localeInput);
            $this->app->audit()->log((int)$authUser['id'], 'admin.locale.update', [
                'locale' => $localeInput,
            ]);
        }

        if ($insights->selectedTimezone() !== $timezoneInput) {
            $this->app->instanceSettings()->set('instance_timezone', $timezoneInput);
            $this->app->audit()->log((int)$authUser['id'], 'admin.timezone.update', [
                'timezone' => $timezoneInput,
            ]);
        }

        $this->app->session()->flash('success', __('admin.settings.updated'));

        return $this->redirect('/admin/settings?section=defaults');
    }

    public function deleteNewsletter(Request $request, array $params = []): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/admin/settings?section=newsletters');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/admin/settings?section=newsletters');
        }

        $newsletter = $this->newsletters->findBySlug($slug);
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/admin/settings?section=newsletters');
        }

        $confirmation = $request->input('confirm_slug');
        if (!is_string($confirmation) || trim($confirmation) !== $slug) {
            $this->app->session()->flash('error', __('admin.confirm_mismatch'));
            return $this->redirect('/admin/settings?section=newsletters');
        }

        $this->newsletters->deleteNewsletter((int)$newsletter['id']);
        $this->app->audit()->log((int)$authUser['id'], 'admin.newsletter.delete', [
            'newsletter_id' => (int)$newsletter['id'],
            'slug' => $slug,
        ]);
        $this->app->session()->flash('success', __t('newsletters.delete.success', 'Newsletter deleted.'));

        return $this->redirect('/admin/settings?section=newsletters');
    }

    public function addFederationPeer(Request $request): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect(self::FEDERATION_SECTION);
        }

        $domain = strtolower(trim((string)$request->input('domain', '')));
        $displayName = trim((string)$request->input('display_name', ''));
        $sharedSecret = trim((string)$request->input('shared_secret', ''));

        if (!\RedeLivre\Federation\HttpsDelivery::validDomain($domain)
            || $domain === strtolower((string)$this->app->config('federation.node_id'))) {
            $this->app->session()->flash('error', 'Please provide a valid domain name.');
            return $this->redirect(self::FEDERATION_SECTION);
        }

        if ($displayName === '' || mb_strlen($displayName) > 150) {
            $this->app->session()->flash('error', 'Enter a display name of up to 150 characters.');
            return $this->redirect(self::FEDERATION_SECTION);
        }

        if (strlen($sharedSecret) < 32) {
            $this->app->session()->flash('error', 'Shared secret must have at least 32 characters.');
            return $this->redirect(self::FEDERATION_SECTION);
        }

        $federation = new FederationRepository($this->app->db());
        if ($federation->findByDomain($domain)) {
            $this->app->session()->flash('error', 'Node already exists.');
            return $this->redirect(self::FEDERATION_SECTION);
        }

        $algorithm = $this->app->config('federation.signature_algorithm', 'sha3-512');
        $sharedSecretHash = hash($algorithm, $sharedSecret);
        $nodeId = $federation->addNode($domain, $displayName, $sharedSecretHash);

        $this->app->audit()->log((int)$authUser['id'], 'federation.node_add', ['node_id' => $nodeId, 'domain' => $domain]);
        $this->app->session()->flash('success', 'Federated node added.');
        return $this->redirect(self::FEDERATION_SECTION);
    }

    public function updateFederationPeerStatus(Request $request, array $params = []): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect(self::FEDERATION_SECTION);
        }

        $nodeId = (int)($params['id'] ?? 0);
        $status = (string)$request->input('status', '');
        if (!in_array($status, ['active', 'suspended', 'pending'], true)) {
            $this->app->session()->flash('error', 'Invalid status provided.');
            return $this->redirect(self::FEDERATION_SECTION);
        }

        $federation = new FederationRepository($this->app->db());
        $federation->updateStatus($nodeId, $status);
        $this->app->audit()->log((int)$authUser['id'], 'federation.node_update', ['node_id' => $nodeId, 'status' => $status]);
        $this->app->session()->flash('success', 'Node status updated.');
        return $this->redirect(self::FEDERATION_SECTION);
    }

    public function addInstanceBan(Request $request): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect(self::MODERATION_SECTION);
        }

        $banType = strtolower((string)$request->input('ban_type', 'user'));
        if (!in_array($banType, ['user', 'ip', 'space'], true)) {
            $this->app->session()->flash('error', 'Please choose a valid ban type.');
            return $this->redirect(self::MODERATION_SECTION);
        }

        $reasonInput = trim((string)$request->input('reason', ''));
        if (mb_strlen($reasonInput) > 255) {
            $this->app->session()->flash('error', 'Reason must be 255 characters or fewer.');
            return $this->redirect(self::MODERATION_SECTION);
        }
        $reason = $reasonInput === '' ? null : $reasonInput;

        $expiresAt = $this->parseExpiry((string)$request->input('expires_at', ''));
        if ($request->input('expires_at', '') !== '' && !$expiresAt) {
            $this->app->session()->flash('error', 'Please provide a valid expiration date.');
            return $this->redirect(self::MODERATION_SECTION);
        }

        $banRepository = new InstanceBanRepository($this->app->db());

        if ($banType === 'user') {
            $identifier = trim((string)$request->input('user_identifier', ''));
            if ($identifier === '') {
                $this->app->session()->flash('error', 'Please provide a username or email.');
                return $this->redirect(self::MODERATION_SECTION);
            }

            $userRepository = new UserRepository($this->app->db());
            $target = $userRepository->findByIdentifier($identifier);
            if (!$target) {
                $this->app->session()->flash('error', __t('admin.bans.invalid_user', 'User not found.'));
                return $this->redirect(self::MODERATION_SECTION);
            }
            if ((int)$target['id'] === (int)$authUser['id']) {
                $this->app->session()->flash('error', 'You cannot ban your own account.');
                return $this->redirect(self::MODERATION_SECTION);
            }

            if (!$banRepository->banUser((int)$target['id'], (int)$authUser['id'], $reason, $expiresAt)) {
                $this->app->session()->flash('error', __('admin.ban_admin'));
                return $this->redirect(self::MODERATION_SECTION);
            }
            $this->app->audit()->log((int)$authUser['id'], 'admin.instance_ban.user', [
                'target_user_id' => (int)$target['id'],
            ]);
            $this->app->session()->flash('success', __t('admin.bans.user_added', 'User banned from the instance.'));
            return $this->redirect(self::MODERATION_SECTION);
        }

        if ($banType === 'ip') {
            $ipAddress = trim((string)$request->input('ip_address', ''));
            $normalizedIp = $banRepository->normalizeIp($ipAddress);
            if ($normalizedIp === null) {
                $this->app->session()->flash('error', __t('admin.bans.invalid_ip', 'Please provide a valid IP address.'));
                return $this->redirect(self::MODERATION_SECTION);
            }

            if ($normalizedIp === $banRepository->normalizeIp($request->ip())) {
                $this->app->session()->flash('error', __('admin.own_address'));
                return $this->redirect(self::MODERATION_SECTION);
            }
            $banRepository->banIp($normalizedIp, (int)$authUser['id'], $reason, $expiresAt);
            $this->app->audit()->log((int)$authUser['id'], 'admin.instance_ban.ip', [
                'ip_address' => $normalizedIp,
            ]);
            $this->app->session()->flash('success', __t('admin.bans.ip_added', 'IP address banned.'));
            return $this->redirect(self::MODERATION_SECTION);
        }

        $spaceSlug = trim((string)$request->input('space_slug', ''));
        if ($spaceSlug === '') {
            $this->app->session()->flash('error', __t('admin.bans.invalid_space', 'Please provide a space slug.'));
            return $this->redirect(self::MODERATION_SECTION);
        }
        $spaceRepository = new SpaceRepository($this->app->db());
        $space = $spaceRepository->findBySlug($spaceSlug);
        if (!$space) {
            $this->app->session()->flash('error', __t('admin.bans.space_not_found', 'Space not found.'));
            return $this->redirect(self::MODERATION_SECTION);
        }
        $banRepository->banSpace((int)$space['id'], (int)$authUser['id'], $reason, $expiresAt);
        $this->app->audit()->log((int)$authUser['id'], 'admin.instance_ban.space', [
            'space_id' => (int)$space['id'],
        ]);
        $this->app->session()->flash('success', __t('admin.bans.space_added', 'Space banned from the instance.'));
        return $this->redirect(self::MODERATION_SECTION);
    }

    public function removeInstanceBan(Request $request, array $params = []): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Administrator access is required.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect(self::MODERATION_SECTION);
        }

        $banId = (int)($params['id'] ?? 0);
        if ($banId <= 0) {
            $this->app->session()->flash('error', 'Invalid ban identifier.');
            return $this->redirect(self::MODERATION_SECTION);
        }

        $banRepository = new InstanceBanRepository($this->app->db());
        $ban = $banRepository->findById($banId);
        if (!$ban) {
            $this->app->session()->flash('error', 'Ban not found.');
            return $this->redirect(self::MODERATION_SECTION);
        }

        $banRepository->remove($banId);
        $this->app->audit()->log((int)$authUser['id'], 'admin.instance_ban.remove', [
            'ban_id' => $banId,
            'target_type' => $ban['target_type'] ?? null,
            'user_id' => $ban['user_id'] ?? null,
            'ip_address' => $ban['ip_address'] ?? null,
        ]);
        $this->app->session()->flash('success', __t('admin.bans.removed', 'Ban removed.'));
        return $this->redirect(self::MODERATION_SECTION);
    }

    public function federationManifest(Request $request): Response
    {
        $data = [
            'node_id' => $this->app->config('federation.node_id'),
            'name' => $this->app->config('app.name'),
            'base_url' => $this->app->config('federation.public_url'),
            'software' => 'Rede Livre',
            'version' => '1.0.0',
            'contact' => $this->app->config('mail.sender'),
            'endpoints' => [
                'manifest' => '/federation/manifest',
                'outbox' => '/federation/outbox',
                'inbox' => '/federation/inbox',
            ],
        ];
        return Response::json($data);
    }

    public function federationOutbox(Request $request): Response
    {
        $federation = new FederationRepository($this->app->db());
        $posts = new PostRepository($this->app->db());

        try {
            $this->verifyFederationPeer($request, '', $federation);
        } catch (RuntimeException $exception) {
            return $this->federationErrorResponse($exception->getMessage(), 403);
        }

        $since = $request->query('since');
        if ($since !== null && (!is_string($since) || !DateTimes::tryParseToUtc($since))) {
            return $this->federationErrorResponse('Invalid date.', 400);
        }
        if ($since) $since = DateTimes::storageString(DateTimes::normalizeToUtc($since, 'UTC'));
        $limit = (int)$request->query('limit', 50);
        $limit = max(1, min($limit, 100));

        $rows = $posts->listForFederation($since, $limit);
        $mapped = array_map(function (array $post): array {
            return [
                'id' => $post['federated_id'] ?: ('post|' . $this->app->config('federation.node_id') . '|' . $post['id']),
                'title' => $post['title'],
                'body' => $post['body'],
                'published_at' => $post['published_at'],
                'updated_at' => $post['updated_at'],
                'author' => [
                    'username' => $post['username'],
                    'display_name' => $post['display_name'],
                ],
                'space' => $post['space_slug'],
                'space_name' => $post['space_name'],
                'origin' => $this->app->config('federation.public_url'),
            ];
        }, $rows);

        return Response::json([
            'node_id' => $this->app->config('federation.node_id'),
            'generated_at' => (new DateTimeImmutable())->format(DATE_ATOM),
            'posts' => $mapped,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function federationInbox(Request $request): Response
    {
        $federation = new FederationRepository($this->app->db());
        $body = $request->rawBody();
        try {
            $node = $this->verifyFederationPeer($request, $body, $federation);
        } catch (RuntimeException $exception) {
            return $this->federationErrorResponse($exception->getMessage(), 403);
        }

        if (strlen($body) > 524288) {
            return $this->federationErrorResponse('Federation event is too large.', 413);
        }
        try {
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->federationErrorResponse('Invalid JSON payload.', 400);
        }

        if (!is_array($payload) || !is_string($payload['type'] ?? null)) {
            return $this->federationErrorResponse('Missing event type.', 400);
        }
        try {
            $inbox = new Inbox($this->app->db(), $node['domain'], $this->app->config('federation.node_id'));
            $result = $inbox->accept($payload);
            $event = isset($result['post_id']) ? 'federation.post_received' : 'federation.comment_received';
            $this->app->audit()->log(null, $event, $result + ['node' => $node['domain']]);
        } catch (\PDOException $error) {
            $this->app->audit()->log(null, 'federation.inbox_error', ['node' => $node['domain']]);
            return $this->federationErrorResponse('Could not store the event.', 503);
        } catch (RuntimeException $error) {
            return $this->federationErrorResponse($error->getMessage(), 422);
        }

        return Response::json(['status' => 'accepted']);
    }

    private function parseExpiry(?string $input): ?DateTimeImmutable
    {
        $value = trim((string)$input);
        if ($value === '') {
            return null;
        }
        $configured = $this->app->instanceSettings()->get('instance_timezone', $this->app->config('app.default_timezone', 'UTC'));
        $timezone = is_string($configured) && Timezones::isValid($configured) ? $configured : 'UTC';
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value, new DateTimeZone($timezone));
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date <= DateTimes::nowUtc()) {
            return null;
        }
        return $date->setTimezone(new DateTimeZone('UTC'));
    }

    public function metricsChart(Request $request): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser || empty($authUser['is_admin'])) {
            return Response::make('Forbidden', 403)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $report = InstanceMetrics::report($this->app->db(), $request->query('days'), $request->query('metric'));
        $csv = $request->query('format') === 'csv';
        $name = $csv ? 'activity.csv' : $report['selected']['key'] . '.svg';
        return Response::make($csv ? InstanceMetrics::csv($report) : InstanceMetrics::chart($report))
            ->header('Content-Type', $csv ? 'text/csv; charset=UTF-8' : 'image/svg+xml; charset=UTF-8')
            ->header('Cache-Control', 'private, no-store')
            ->header('Content-Security-Policy', "default-src 'none'; sandbox")
            ->header('Content-Disposition', 'attachment; filename="rede-livre-' . $name . '"');
    }

    private function verifyFederationPeer(Request $request, string $body, FederationRepository $federation): array
    {
        $domain = strtolower((string)$request->header('X-RedeLivre-Domain'));
        $signature = $request->header('X-RedeLivre-Signature');
        $timestamp = $request->header('X-RedeLivre-Timestamp');

        if ($domain === '' || !$signature || !$timestamp) {
            throw new RuntimeException('Missing federation headers.');
        }

        $requestTimestamp = DateTimes::tryParseToUtc((string)$timestamp);
        $now = DateTimes::nowUtc();
        if (!$requestTimestamp || abs($now->getTimestamp() - $requestTimestamp->getTimestamp()) > 300) {
            throw new RuntimeException('Timestamp out of acceptable window.');
        }

        $node = $federation->findByDomain($domain);
        if (!$node) {
            throw new RuntimeException('Unknown federation node.');
        }

        if (($node['status'] ?? null) !== 'active') {
            throw new RuntimeException('Node is not active.');
        }

        $algorithm = $this->app->config('federation.signature_algorithm', 'sha3-512');
        if (!in_array($algorithm, hash_hmac_algos(), true)) {
            throw new RuntimeException('Unsupported signature algorithm.');
        }

        $expected = hash_hmac($algorithm, $timestamp . '.' . $body, $node['shared_secret_hash']);
        if (!hash_equals($expected, (string)$signature)) {
            throw new RuntimeException('Signature mismatch.');
        }

        $federation->touchNode((int)$node['id']);
        return $node;
    }

    private function federationErrorResponse(string $message, int $status): Response
    {
        return Response::json(['error' => $message], $status);
    }
}
