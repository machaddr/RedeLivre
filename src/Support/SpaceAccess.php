<?php

namespace RedeLivre\Support;

use RedeLivre\Models\SpaceRepository;

final class SpaceAccess
{
    /** Unlisted posts remain accessible by link. Private posts belong to their author. */
    public static function postVisibleTo(array $post, ?array $viewer): bool
    {
        return ($post['visibility'] ?? 'public') !== 'private'
            || ($viewer && (int)$viewer['id'] === (int)$post['user_id']);
    }

    public static function canView(?array $user, array $space, SpaceRepository $spaces): bool
    {
        $visibility = $space['visibility'] ?? 'public';
        $spaceId = isset($space['id']) ? (int)$space['id'] : 0;
        $userId = $user ? (int)$user['id'] : null;

        if ($userId !== null && $spaceId > 0 && $spaces->userIsBanned($userId, $spaceId)) {
            return false;
        }

        if ($userId !== null && $spaceId > 0 && $spaces->userHasBlockedSpace($userId, $spaceId)) {
            return false;
        }

        if ($visibility === 'public') {
            return true;
        }

        if ($visibility === 'restricted') {
            return $user !== null;
        }

        if ($visibility === 'private') {
            if ($userId === null) {
                return false;
            }
            if (isset($space['owner_id']) && (int)$space['owner_id'] === $userId) {
                return true;
            }
            if ($spaces->userIsAdministrator($userId, $spaceId)) {
                return true;
            }
            return $spaces->userFollowsSpace($userId, $spaceId);
        }

        return false;
    }

    /** Resolve access for all spaces in one query. */
    public static function visiblePosts(?array $viewer, array $posts, SpaceRepository $spaces): array
    {
        $ids = array_filter(array_column($posts, 'space_id'));
        if (!$ids) {
            return $posts;
        }
        $allowed = array_fill_keys($spaces->visibleIds($viewer['id'] ?? null, $ids), true);
        return array_values(array_filter($posts, static fn(array $post): bool =>
            empty($post['space_id']) || isset($allowed[$post['space_id']])
        ));
    }
}
