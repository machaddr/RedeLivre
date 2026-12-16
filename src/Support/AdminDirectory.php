<?php

declare(strict_types=1);

namespace RedeLivre\Support;

use PDO;
use RedeLivre\Core\Application;
use RedeLivre\Http\Request;

/** Search only the administration projections. Never return account secrets or private message bodies. */
final class AdminDirectory
{
    private const SIZE = 20;

    public function __construct(private Application $app)
    {
    }

    public function page(Request $request, string $section, int $actorId): array
    {
        $filter = $request->query('q', '');
        $filter = is_string($filter) ? mb_substr(trim($filter), 0, 80) : '';
        $page = max(1, min(50000, (int)$request->query('p', 1)));
        $group = $section === 'directory' ? ($request->query('group') === 'spaces' ? 'spaces' : 'members') : $section;
        $params = [];
        $limit = self::SIZE + 1;
        $offset = ($page - 1) * self::SIZE;

        if ($section === 'activity') {
            $entries = (new AdminInsights($this->app))->recentActivity($limit, $offset, $filter);
        } else {
            [$base, $search] = match ($group) {
                'spaces' => [
                    "SELECT s.id, s.slug, s.name, s.archived, s.visibility, s.created_at,
                        u.username AS owner, b.id AS ban_id
                    FROM spaces s JOIN users u ON u.id = s.owner_id
                    LEFT JOIN instance_bans b ON b.space_id = s.id
                        AND (b.expires_at IS NULL OR b.expires_at > UTC_TIMESTAMP())",
                    "CONCAT_WS(' ', s.slug, s.name, u.username)",
                ],
                'members' => [
                    "SELECT u.id, u.username, u.display_name, u.created_at, u.is_active, u.is_admin, u.is_blocked, u.federation_node_id,
                        b.id AS ban_id FROM users u LEFT JOIN instance_bans b ON b.user_id = u.id
                        AND (b.expires_at IS NULL OR b.expires_at > UTC_TIMESTAMP())",
                    "CONCAT_WS(' ', u.username, u.display_name, u.federation_node_id)",
                ],
                'newsletters' => [
                    "SELECT n.id, n.slug, n.title, n.visibility, n.subscribers_count, u.username AS owner_username,
                        u.display_name AS owner_display_name,
                        (SELECT COUNT(*) FROM newsletter_issues WHERE newsletter_id = n.id AND status = 'published') AS issues_count
                     FROM newsletters n JOIN users u ON u.id = n.owner_id",
                    "CONCAT_WS(' ', n.slug, n.title, u.username)",
                ],
            };
            if ($filter !== '') {
                $base .= " WHERE LOCATE(:term, $search) > 0";
                $params[':term'] = $group === 'members' ? ltrim($filter, '@') : $filter;
            }
            $stmt = $this->app->db()->prepare($base . " ORDER BY 1 DESC LIMIT $limit OFFSET $offset");
            $stmt->execute($params);
            $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $hasNext = count($entries) > self::SIZE;
        if ($hasNext) array_pop($entries);
        if ($group === 'members') {
            $roles = new \RedeLivre\Security\InstanceRoles($this->app);
            foreach ($entries as $key => $member) {
                $entries[$key]['can_manage_role'] = $roles->eligible($member, $actorId);
            }
        }
        return compact('entries', 'page', 'filter', 'group', 'hasNext');
    }
}
