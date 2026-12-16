<?php

namespace RedeLivre\Support;

use PDO;
use RedeLivre\Core\Application;
use RedeLivre\Models\FederationRepository;
use RedeLivre\Models\InstanceBanRepository;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Insights\InstanceMetrics;
use RedeLivre\Support\Timezones;
use function __t;

final class AdminInsights
{
    private FederationRepository $federation;
    private InstanceBanRepository $bans;
    private NewsletterRepository $newsletters;

    public function __construct(private Application $app)
    {
        $this->federation = new FederationRepository($this->app->db());
        $this->bans = new InstanceBanRepository($this->app->db());
        $this->newsletters = new NewsletterRepository($this->app->db());
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public function metrics(mixed $days = 30): array
    {
        return InstanceMetrics::report($this->app->db(), $days)['metrics'];
    }

    /**
     * @return array<string,string>
     */
    public function localeMap(): array
    {
        return $this->app->translator()->supportedLocales();
    }

    /**
     * @return array<int,array{code:string,label:string}>
     */
    public function localeOptions(): array
    {
        $options = [];
        foreach ($this->localeMap() as $code => $label) {
            $options[] = [
                'code' => $code,
                'label' => $label,
            ];
        }
        return $options;
    }

    public function selectedLocale(): string
    {
        $defaultLocale = $this->app->translator()->instanceLocale();
        $stored = $this->app->instanceSettings()->get('instance_locale', $defaultLocale) ?? $defaultLocale;
        return $this->app->translator()->hasLocale($stored) ? $stored : $defaultLocale;
    }

    /**
     * @return array<int,array{value:string,label:string,offset:int}>
     */
    public function timezoneOptions(): array
    {
        return Timezones::all();
    }

    public function selectedTimezone(): string
    {
        $fallback = $this->app->config('app.default_timezone', 'UTC');
        $stored = $this->app->instanceSettings()->get('instance_timezone', $fallback) ?? $fallback;
        return Timezones::resolve(is_string($stored) ? $stored : null, $fallback);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function peers(): array
    {
        $nodes = $this->federation->allNodes();
        $peers = array_map([$this, 'formatPeer'], $nodes);
        return array_values(array_filter($peers));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function instanceBans(): array
    {
        return $this->bans->allActive();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function newsletters(int $limit = 50): array
    {
        $records = $this->newsletters->listAll($limit);
        return array_map(static function (array $row): array {
            return [
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'slug' => (string)$row['slug'],
                'visibility' => (string)($row['visibility'] ?? 'public'),
                'subscribers_count' => (int)($row['subscribers_count'] ?? 0),
                'issues_count' => (int)($row['issues_count'] ?? 0),
                'owner_username' => $row['owner_username'] ?? null,
                'owner_display_name' => $row['owner_display_name'] ?? null,
                'created_at' => $row['created_at'] ?? null,
                'last_published_at' => $row['last_published_at'] ?? null,
            ];
        }, $records);
    }

    public function pendingPeerCount(): int
    {
        return (int)$this->app->db()->query("SELECT COUNT(*) FROM federation_nodes WHERE status = 'pending'")->fetchColumn();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function recentActivity(int $limit = 6, int $offset = 0, string $filter = ''): array
    {
        $pdo = $this->app->db();
        $query = "SELECT a.id, a.event, a.metadata, a.created_at, u.username, u.display_name
            FROM audit_trails a LEFT JOIN users u ON u.id = a.user_id
            WHERE (a.event LIKE 'admin.%' OR a.event LIKE 'federation.%' OR a.event LIKE 'api.admin.%')";
        if ($filter !== '') $query .= " AND LOCATE(:term, CONCAT_WS(' ', a.event, u.username, u.display_name)) > 0";
        $stmt = $pdo->prepare($query . ' ORDER BY a.id DESC LIMIT :limit OFFSET :offset');
        if ($filter !== '') $stmt->bindValue(':term', $filter);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $activity = [];
        foreach ($rows as $row) {
            $metadata = [];
            if (!empty($row['metadata'])) {
                $decoded = json_decode((string)$row['metadata'], true);
                if (is_array($decoded)) {
                    $metadata = $decoded;
                }
            }

            $createdIso = null;
            $createdAt = null;
            if (!empty($row['created_at'])) {
                $createdAt = (string)$row['created_at'];
                $created = DateTimes::tryParseToUtc($createdAt);
                $createdIso = $created ? DateTimes::isoString($created) : $createdAt;
            }

            $activity[] = [
                'id' => (int)$row['id'],
                'event' => (string)$row['event'],
                'summary' => $this->summarizeEvent((string)$row['event'], $metadata),
                'actor' => $row['display_name'] ?? $row['username'] ?? null,
                'username' => $row['username'] ?? null,
                'metadata' => (object)array_intersect_key($metadata, array_flip(['node_id', 'space_id', 'post_id', 'comment_id', 'newsletter_id', 'target_user_id'])),
                'created_at' => $createdAt,
                'created_at_iso' => $createdIso,
            ];
        }

        return $activity;
    }

    /**
     * @return array<string,mixed>
     */
    public function overviewPayload(mixed $days = 30): array
    {
        return [
            'metrics' => $this->metrics($days),
            'locales' => $this->localeOptions(),
            'selected_locale' => $this->selectedLocale(),
            'timezones' => $this->timezoneOptions(),
            'selected_timezone' => $this->selectedTimezone(),
            'peers' => $this->peers(),
            'pending_peer_count' => $this->pendingPeerCount(),
            'bans' => $this->instanceBans(),
            'activity' => $this->recentActivity(),
            'newsletters' => $this->newsletters(),
        ];
    }

    /**
     * @param array<string,mixed>|false|null $node
     */
    public function formatPeer($node): ?array
    {
        if (!$node) {
            return null;
        }

        return [
            'id' => (int)$node['id'],
            'domain' => $node['domain'],
            'display_name' => $node['display_name'],
            'status' => $node['status'],
            'last_seen_at' => $node['last_seen_at'],
            'delivery_started_at' => $node['delivery_started_at'] ?? null,
            'last_delivery_at' => $node['last_delivery_at'] ?? null,
            'delivery_status' => $node['delivery_status'] ?? null,
            'created_at' => $node['created_at'],
            'updated_at' => $node['updated_at'],
        ];
    }

    private function summarizeEvent(string $event, array $metadata): string
    {
        return match ($event) {
            'admin.locale.update' => __t(
                'admin.activity.locale_updated',
                'Instance language set to :locale.',
                ['locale' => strtoupper((string)($metadata['locale'] ?? ''))]
            ),
            'admin.timezone.update' => __t(
                'admin.activity.timezone_updated',
                'Instance time zone set to :timezone.',
                ['timezone' => (string)($metadata['timezone'] ?? '')]
            ),
            'federation.node_add' => __t(
                'admin.activity.peer_added',
                'Added federation peer :domain.',
                ['domain' => (string)($metadata['domain'] ?? 'node #' . ($metadata['node_id'] ?? '?'))]
            ),
            'federation.node_update' => __t(
                'admin.activity.peer_status',
                'Updated :domain to :status status.',
                [
                    'domain' => (string)($metadata['domain'] ?? 'node #' . ($metadata['node_id'] ?? '?')),
                    'status' => (string)($metadata['status'] ?? 'unknown'),
                ]
            ),
            'api.admin.confirm' => __('admin.activity.login'),
            'api.admin.confirm.failed', 'admin.role.failed' => __('admin.activity.failed'),
            'admin.role.grant', 'admin.role.revoke' => __('admin.activity.' . substr($event, 11),
                ['username' => (string)($metadata['username'] ?? '')]),
            'admin.space.archive' => __('admin.activity.archived', ['slug' => (string)($metadata['slug'] ?? '')]),
            'admin.space.restore' => __('admin.activity.restored', ['slug' => (string)($metadata['slug'] ?? '')]),
            'admin.newsletter.delete' => __('admin.activity.newsletter_removed'),
            'admin.instance_ban.user', 'admin.instance_ban.ip', 'admin.instance_ban.space' => __('admin.activity.ban'),
            'admin.instance_ban.remove' => __('admin.activity.unban'),
            'federation.post_received' => __('admin.activity.post'),
            'federation.comment_received' => __('admin.activity.reply'),
            default => __t('admin.activity.generic', 'Recorded :event.', ['event' => $event]),
        };
    }
}
