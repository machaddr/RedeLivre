<?php

declare(strict_types=1);

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\ProfileConnections;
use RedeLivre\Models\PublicDirectoryRepository;
use RedeLivre\Models\UserRepository;

final class ConnectionsController extends Controller
{
    public function followers(Request $request, array $params): Response
    {
        return $this->listing($request, $params, 'followers');
    }

    public function following(Request $request, array $params): Response
    {
        return $this->listing($request, $params, 'following');
    }

    public function followedSpaces(Request $request, array $params): Response
    {
        return $this->listing($request, $params, 'spaces_followed');
    }

    private function listing(Request $request, array $params, string $tab): Response
    {
        $username = strtolower($params['username'] ?? '');
        $profile = (new UserRepository($this->app->db()))->findByUsername($username);
        $authUser = $this->app->auth()->user();
        $viewer = $authUser ? (int)$authUser['id'] : null;
        $lists = new ProfileConnections($this->app->db());
        $counts = $profile ? $lists->counts($profile, $viewer) : [];
        if (!isset($counts[$tab])) {
            return $this->view('errors/404', ['requestedPath' => '/users/' . $username], 404);
        }

        $id = (int)$profile['id'];
        $isSelf = $id === $viewer;
        $lastPage = max(1, (int)ceil($counts[$tab] / ProfileConnections::PAGE_SIZE));
        $currentPage = min($lastPage, max(1, (int)$request->query('page', 1)));
        $offset = ($currentPage - 1) * ProfileConnections::PAGE_SIZE;
        $rows = $tab === 'spaces_followed'
            ? $lists->spaces($id, $viewer, $offset)
            : $lists->people($id, $tab === 'followers', $offset);

        $suggestions = [];
        if ($isSelf && !$rows) {
            $directory = new PublicDirectoryRepository($this->app->db());
            if ($tab === 'spaces_followed') {
                $suggestions = $directory->activeSpaces(4, $id);
            } else {
                // Pick different authors from the public directory without exposing a member index.
                foreach ($directory->topics(16, 0, $id) as $topic) {
                    if ($topic['username'] === $username || isset($suggestions[$topic['username']])) {
                        continue;
                    }
                    $suggestions[$topic['username']] = $topic;
                    if (count($suggestions) === 3) {
                        break;
                    }
                }
            }
        }

        $tabs = [
            'followers' => ['followers', 'group', __t('user.profile.stats.followers', 'Followers')],
            'following' => ['following', 'user_add', __t('user.profile.stats.following', 'Following')],
            'spaces_followed' => ['spaces', 'folder_page', __t('spaces.title', 'Spaces')],
        ];
        $title = $tabs[$tab][2] . ' · ' . ($profile['display_name'] ?: $username);
        return $this->view('users/connections', compact('profile', 'authUser', 'isSelf', 'tab', 'tabs',
            'title', 'counts', 'rows', 'suggestions', 'currentPage', 'lastPage'));
    }
}
