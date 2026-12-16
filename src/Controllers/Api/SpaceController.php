<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;
use PDOException;
use RedeLivre\Support\Api\Formatter;
use RedeLivre\Support\Reactions;
use RedeLivre\Support\SpaceAccess;
use RedeLivre\Support\Text;
use Throwable;

final class SpaceController extends ApiController
{
    private const HOME_DESCRIPTION_LIMIT = 5000;
    private SpaceRepository $spaces;
    private PostRepository $posts;
    private PostMediaRepository $media;
    private UserRepository $users;
    private NotificationRepository $notifications;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->spaces = new SpaceRepository($this->app->db());
        $this->posts = new PostRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->users = new UserRepository($this->app->db());
        $this->notifications = new NotificationRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $limit = (int)$request->query('limit', 25);
        $limit = max(5, min(50, $limit));
        $query = trim((string)$request->query('q', ''));

        $viewerId = (int)$auth['user']['id'];

        $spaces = $query !== ''
            ? $this->spaces->search($query, $limit, $viewerId)
            : $this->spaces->listPublic($limit, $viewerId);

        $blockedIds = $this->spaces->listBlockedSpaceIds($viewerId);
        if (!empty($blockedIds)) {
            $spaces = array_values(array_filter($spaces, static function ($space) use ($blockedIds) {
                $spaceId = isset($space['id']) ? (int)$space['id'] : null;
                return $spaceId === null || !in_array($spaceId, $blockedIds, true);
            }));
        }

        $data = array_map(static fn ($space) => Formatter::space($space), $spaces);

        return $this->json([
            'data' => $data,
            'meta' => [
                'limit' => $limit,
                'count' => count($data),
                'query' => $query !== '' ? $query : null,
            ],
        ]);
    }

    public function create(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $name = trim((string)($payload['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            return $this->badRequest('Space name is required and limited to 150 characters.');
        }

        $description = trim((string)($payload['description'] ?? ''));
        if ($description !== '' && mb_strlen($description) > 2000) {
            return $this->badRequest('Description must be at most 2000 characters.');
        }

        $visibility = strtolower((string)($payload['visibility'] ?? 'public'));
        if (!in_array($visibility, ['public', 'restricted', 'private'], true)) {
            $visibility = 'public';
        }

        $slug = Text::slugify($name);
        $attempts = 0;
        while ($this->spaces->findBySlug($slug)) {
            $slug = Text::slugify($name . '-' . substr(bin2hex(random_bytes(3)), 0, 6));
            $attempts++;
            if ($attempts > 5) {
                return $this->serverError('Unable to allocate a unique space slug.');
            }
        }

        $ownerId = (int)$auth['user']['id'];
        $spaceId = $this->spaces->create(
            $ownerId,
            $name,
            $slug,
            $description !== '' ? $description : null,
            null
        );

        $stmt = $this->app->db()->prepare('UPDATE spaces SET visibility = :visibility WHERE id = :id');
        $stmt->execute([
            ':visibility' => $visibility,
            ':id' => $spaceId,
        ]);

        $defaultAdminIds = [$ownerId];
        $defaultAdminUsernames = (array)$this->app->config('spaces.default_administrators', []);
        foreach ($defaultAdminUsernames as $username) {
            $username = trim((string)$username);
            if ($username === '') {
                continue;
            }
            $user = $this->users->findByUsername(strtolower($username));
            if ($user) {
                $defaultAdminIds[] = (int)$user['id'];
            }
        }
        $this->spaces->syncAdministrators($spaceId, $defaultAdminIds, $ownerId);

        $space = $this->spaces->findById($spaceId);
        if (!$space) {
            return $this->serverError('Space created but could not be loaded.');
        }

        $this->app->audit()->log($ownerId, 'api.space.create', [
            'space_id' => $spaceId,
            'visibility' => $visibility,
        ]);

        return $this->json([
            'space' => Formatter::space($space),
            'membership' => $this->membershipForViewer($space, $auth['user']),
        ], 201);
    }

    public function show(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewer = $auth['user'];
        if (!SpaceAccess::canView($viewer, $space, $this->spaces)) {
            return $this->forbidden('You do not have access to this space.');
        }

        $spaceId = (int)$space['id'];
        $folders = $this->spaces->listFolders($spaceId);
        $space['folders'] = $folders;

        $requestedFolder = strtolower(trim((string)$request->query('folder', '')));
        $activeFolder = null;
        if ($requestedFolder !== '') {
            $activeFolder = $this->spaces->findFolderBySlug($spaceId, $requestedFolder);
            if (!$activeFolder) {
                return $this->notFound();
            }
        }

        $posts = $this->posts->listBySpace($spaceId, 20, $activeFolder ? (int)$activeFolder['id'] : null);
        $postIds = array_map(static fn ($row) => (int)$row['id'], $posts);
        $mediaByPost = !empty($postIds) ? $this->media->listForPosts($postIds) : [];
        $reactionSummaries = !empty($postIds) ? $this->posts->getReactionSummaries($postIds) : [];
        $viewerReactions = !empty($postIds) ? $this->posts->getUserReactions($postIds, (int)$viewer['id']) : [];
        $formattedPosts = array_map(function ($row) use ($mediaByPost, $reactionSummaries, $viewerReactions) {
            $postId = (int)$row['id'];
            if (!empty($mediaByPost[$postId])) {
                $row['media'] = $mediaByPost[$postId];
            }
            $payload = Formatter::post($row);
            $payload['reactions'] = $reactionSummaries[$postId] ?? ['total' => 0, 'breakdown' => []];
            $payload['viewer_reaction'] = $viewerReactions[$postId] ?? null;
            return $payload;
        }, $posts);

        $space['is_following'] = $this->spaces->userFollowsSpace((int)$viewer['id'], (int)$space['id']);

        return $this->json([
            'space' => Formatter::space($space),
            'membership' => $this->membershipForViewer($space, $viewer),
            'recent_posts' => $formattedPosts,
            'active_folder' => $activeFolder ? $this->formatFolder($activeFolder) : null,
            'available_reactions' => Reactions::all(),
        ]);
    }

    public function posts(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewer = $auth['user'];
        if (!SpaceAccess::canView($viewer, $space, $this->spaces)) {
            return $this->forbidden('You do not have access to this space.');
        }

        $limit = (int)$request->query('limit', 25);
        $limit = max(5, min(100, $limit));

        $spaceId = (int)$space['id'];
        $folderSlug = strtolower(trim((string)$request->query('folder', '')));
        $folder = null;
        if ($folderSlug !== '') {
            $folder = $this->spaces->findFolderBySlug($spaceId, $folderSlug);
            if (!$folder) {
                return $this->notFound();
            }
        }

        $posts = $this->posts->listBySpace($spaceId, $limit, $folder ? (int)$folder['id'] : null);
        $postIds = array_map(static fn ($row) => (int)$row['id'], $posts);
        $mediaByPost = !empty($postIds) ? $this->media->listForPosts($postIds) : [];
        $reactionSummaries = !empty($postIds) ? $this->posts->getReactionSummaries($postIds) : [];
        $viewerReactions = !empty($postIds) ? $this->posts->getUserReactions($postIds, (int)$viewer['id']) : [];
        $latestId = null;
        foreach ($posts as $row) {
            $latestId = max($latestId ?? 0, (int)$row['id']);
        }
        if ($latestId !== null) {
            $this->notifications->recordSpaceRead($spaceId, (int)$viewer['id'], $latestId);
        }

        $data = array_map(function ($row) use ($mediaByPost, $reactionSummaries, $viewerReactions) {
            $postId = (int)$row['id'];
            if (!empty($mediaByPost[$postId])) {
                $row['media'] = $mediaByPost[$postId];
            }
            $payload = Formatter::post($row, true);
            $payload['reactions'] = $reactionSummaries[$postId] ?? ['total' => 0, 'breakdown' => []];
            $payload['viewer_reaction'] = $viewerReactions[$postId] ?? null;
            return $payload;
        }, $posts);

        $space['is_following'] = $this->spaces->userFollowsSpace((int)$viewer['id'], (int)$space['id']);

        return $this->json([
            'space' => Formatter::space($space),
            'data' => $data,
            'meta' => [
                'limit' => $limit,
                'count' => count($data),
                'folder' => $folderSlug !== '' ? $folderSlug : null,
            ],
            'active_folder' => $folder ? $this->formatFolder($folder) : null,
            'available_reactions' => Reactions::all(),
        ]);
    }

    public function follow(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewer = $auth['user'];
        if (!SpaceAccess::canView($viewer, $space, $this->spaces)) {
            return $this->forbidden('You do not have permission to follow this space.');
        }

        $spaceId = (int)$space['id'];
        $viewerId = (int)$viewer['id'];
        if ($this->spaces->userIsBanned($viewerId, $spaceId)) {
            return $this->forbidden('You are banned from that space.');
        }

        $this->spaces->followSpace($viewerId, $spaceId);
        $this->app->audit()->log($viewerId, 'api.space.follow', [
            'space_id' => $spaceId,
        ]);

        $space = $this->spaces->findById($spaceId) ?? $space;
        $space['is_following'] = true;
        return $this->json([
            'space' => Formatter::space($space),
            'membership' => $this->membershipForViewer($space, $viewer),
        ]);
    }

    public function unfollow(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewer = $auth['user'];
        $spaceId = (int)$space['id'];
        $viewerId = (int)$viewer['id'];

        $this->spaces->unfollowSpace($viewerId, $spaceId);
        $this->app->audit()->log($viewerId, 'api.space.unfollow', [
            'space_id' => $spaceId,
        ]);

        $space = $this->spaces->findById($spaceId) ?? $space;
        $space['is_following'] = false;
        return $this->json([
            'space' => Formatter::space($space),
            'membership' => $this->membershipForViewer($space, $viewer),
        ]);
    }

    public function settings(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator($viewerId, $spaceId)) {
            return $this->forbidden('You do not have permission to manage this space.');
        }

        $fresh = $this->spaces->findById($spaceId) ?? $space;

        try {
            $payload = $this->buildSpaceManagementPayload($fresh, $viewerId);
        } catch (PDOException $exception) {
            $payload = $this->fallbackSpaceManagementPayload($fresh, $viewerId, $spaceId, $exception);
        } catch (Throwable $exception) {
            $payload = $this->fallbackSpaceManagementPayload($fresh, $viewerId, $spaceId, $exception);
        }

        return $this->json($payload);
    }

    public function selection(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $viewer = $auth['user'];
        $spaces = $this->spaces->listForSelect();
        $data = [];
       foreach ($spaces as $space) {
           if (!SpaceAccess::canView($viewer, $space, $this->spaces)) {
               continue;
           }
           $data[] = [
               'id' => isset($space['id']) ? (int)$space['id'] : null,
               'name' => $space['name'] ?? null,
               'slug' => $space['slug'] ?? null,
               'visibility' => $space['visibility'] ?? 'public',
                'archived' => !empty($space['archived']),
               'owner' => [
                   'username' => $space['owner_username'] ?? null,
                   'display_name' => $space['owner_display_name'] ?? null,
               ],
           ];
        }

        return $this->json([
            'spaces' => $data,
        ]);
    }

    public function updateHome(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator($viewerId, $spaceId)) {
            return $this->forbidden('You do not have permission to update this space.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $description = trim((string)($payload['description'] ?? ''));
        if ($description !== '' && mb_strlen($description) > self::HOME_DESCRIPTION_LIMIT) {
            return $this->badRequest('Home description is limited to ' . self::HOME_DESCRIPTION_LIMIT . ' characters.');
        }

        $this->spaces->updateDescription($spaceId, $description === '' ? null : $description);
        $this->app->audit()->log($viewerId, 'api.space.home.update', [
            'space_id' => $spaceId,
        ]);

        $fresh = $this->spaces->findById($spaceId) ?? $space;
        $response = $this->buildSpaceManagementPayload($fresh, $viewerId);
        $response['message'] = $description === ''
            ? 'Home description cleared.'
            : 'Home description updated.';

        return $this->json($response);
    }

    public function updateAdministrators(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if ((int)$space['owner_id'] !== $viewerId) {
            return $this->forbidden('You do not have permission to manage administrators.');
        }

        if (!(bool)$this->app->config('spaces.allow_custom_administrators', true)) {
            return $this->badRequest('Administrator management is disabled.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $usernames = $payload['usernames'] ?? null;
        if (!is_array($usernames)) {
            return $this->badRequest('Provide an array of usernames.');
        }

        $normalized = [];
        foreach ($usernames as $username) {
            $normalizedUsername = strtolower(trim((string)$username));
            if ($normalizedUsername !== '') {
                $normalized[] = $normalizedUsername;
            }
        }
        $normalized = array_values(array_unique($normalized));

        $userIds = [];
        $missing = [];
        foreach ($normalized as $username) {
            $user = $this->users->findByUsername($username);
            if ($user && !$this->spaces->userIsBanned((int)$user['id'], (int)$space['id'])) {
                $userIds[] = (int)$user['id'];
            } else {
                $missing[] = $username;
            }
        }

        if (!empty($missing)) {
            return $this->badRequest('Unknown or banned users: ' . implode(', ', $missing));
        }

        $this->spaces->syncAdministrators($spaceId, $userIds, $viewerId);
        $this->app->audit()->log($viewerId, 'api.space.administrators.update', [
            'space_id' => $spaceId,
            'administrator_ids' => $userIds,
        ]);

        $fresh = $this->spaces->findById($spaceId) ?? $space;
        $response = $this->buildSpaceManagementPayload($fresh, $viewerId);
        $response['message'] = 'Administrators updated.';
        return $this->json($response);
    }

    public function updateMembers(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator($viewerId, $spaceId)) {
            return $this->forbidden('You do not have permission to manage members.');
        }

        $isPrivate = ($space['visibility'] ?? 'public') === 'private';
        if (!$isPrivate) {
            return $this->badRequest('Member management is only available for private spaces.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $action = strtolower((string)($payload['action'] ?? 'add'));
        if (!in_array($action, ['add', 'remove'], true)) {
            return $this->badRequest('Action must be add or remove.');
        }
        $username = strtolower(trim((string)($payload['username'] ?? '')));
        if ($username === '') {
            return $this->badRequest('Provide a username.');
        }

        $target = $this->users->findByUsername($username);
        if (!$target) {
            return $this->badRequest('User not found.');
        }
        $targetId = (int)$target['id'];

        if ($targetId === (int)$space['owner_id']) {
            return $this->badRequest('The owner already has full access.');
        }

        if ($action === 'remove') {
            if ($this->spaces->userIsAdministrator($targetId, $spaceId)) {
                return $this->badRequest('Remove the administrator role first.');
            }
            $this->spaces->unfollowSpace($targetId, $spaceId);
            $this->app->audit()->log($viewerId, 'api.space.member.remove', [
                'space_id' => $spaceId,
                'target_user_id' => $targetId,
            ]);
            $message = 'Member removed.';
        } else {
            if ($this->spaces->userIsBanned($targetId, $spaceId)) {
                return $this->badRequest('That user is currently banned from the space.');
            }
            if ($this->spaces->userHasBlockedSpace($targetId, $spaceId)) {
                return $this->badRequest('That user has blocked this space.');
            }
            $this->spaces->followSpace($targetId, $spaceId);
            $this->app->audit()->log($viewerId, 'api.space.member.add', [
                'space_id' => $spaceId,
                'target_user_id' => $targetId,
            ]);
            $message = 'Member added.';
        }

        $fresh = $this->spaces->findById($spaceId) ?? $space;
        $response = $this->buildSpaceManagementPayload($fresh, $viewerId);
        $response['message'] = $message;
        return $this->json($response);
    }

    public function updateBans(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator($viewerId, $spaceId)) {
            return $this->forbidden('You do not have permission to manage bans.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $action = strtolower((string)($payload['action'] ?? 'ban'));
        if (!in_array($action, ['ban', 'unban'], true)) {
            return $this->badRequest('Action must be ban or unban.');
        }
        $username = strtolower(trim((string)($payload['username'] ?? '')));
        if ($username === '') {
            return $this->badRequest('Provide a username.');
        }

        $target = $this->users->findByUsername($username);
        if (!$target) {
            return $this->badRequest('User not found.');
        }

        $targetId = (int)$target['id'];
        if ($targetId === (int)$space['owner_id']) {
            return $this->badRequest('The space owner cannot be banned.');
        }
        if ($targetId === $viewerId) {
            return $this->badRequest('You cannot ban yourself.');
        }

        $reason = trim((string)($payload['reason'] ?? ''));
        if ($action === 'ban' && $reason !== '' && mb_strlen($reason) > 255) {
            return $this->badRequest('Reason must be at most 255 characters.');
        }

        if ($action === 'ban' && $this->spaces->userIsAdministrator($targetId, $spaceId)) {
            return $this->badRequest('Remove the administrator role first.');
        }
        if ($action === 'unban') {
            $this->spaces->liftBan($spaceId, $targetId);
            $this->app->audit()->log($viewerId, 'api.space.unban_member', [
                'space_id' => $spaceId,
                'target_user_id' => $targetId,
            ]);
            $message = 'User unbanned from the space.';
        } else {
            $normalizedReason = $reason === '' ? null : $reason;
            $this->spaces->banUser($spaceId, $targetId, $viewerId, $normalizedReason);
            $this->app->audit()->log($viewerId, 'api.space.ban_member', [
                'space_id' => $spaceId,
                'target_user_id' => $targetId,
                'reason' => $normalizedReason,
            ]);
            $message = 'User banned from the space.';
        }

        $fresh = $this->spaces->findById($spaceId) ?? $space;
        $response = $this->buildSpaceManagementPayload($fresh, $viewerId);
        $response['message'] = $message;
        return $this->json($response);
    }

    public function updateArchive(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator($viewerId, $spaceId)) {
            return $this->forbidden('You do not have permission to update this space.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $action = strtolower((string)($payload['action'] ?? ''));
        if (!in_array($action, ['archive', 'unarchive'], true)) {
            return $this->badRequest('Action must be archive or unarchive.');
        }

        $shouldArchive = $action === 'archive';
        $currentlyArchived = !empty($space['archived']);
        if ($shouldArchive === $currentlyArchived) {
            $fresh = $this->spaces->findById($spaceId) ?? $space;
            $response = $this->buildSpaceManagementPayload($fresh, $viewerId);
            $response['message'] = $shouldArchive
                ? 'This space is already archived.'
                : 'This space is already active.';
            return $this->json($response);
        }
        $this->spaces->setArchived($spaceId, $shouldArchive);

        $this->app->audit()->log($viewerId, 'api.space.archive', [
            'space_id' => $spaceId,
            'archived' => $shouldArchive,
        ]);

        $message = $shouldArchive
            ? 'Space archived. Posting has been disabled.'
            : 'Space unarchived. Posting has been re-enabled.';

        $fresh = $this->spaces->findById($spaceId) ?? $space;
        $response = $this->buildSpaceManagementPayload($fresh, $viewerId);
        $response['message'] = $message;
        return $this->json($response);
    }

    public function deleteSpace(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        $viewerId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if ((int)$space['owner_id'] !== $viewerId) {
            return $this->forbidden('You do not have permission to delete this space.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $confirmation = strtolower(trim((string)($payload['confirm_slug'] ?? '')));
        $expected = strtolower((string)$space['slug']);
        if ($confirmation !== $expected) {
            return $this->badRequest('Type the space slug to confirm deletion.');
        }

        $imagePath = $space['image_path'] ?? null;
        $this->spaces->deleteById($spaceId);
        if ($imagePath) {
            $this->removeUpload($imagePath);
        }

        $this->app->audit()->log($viewerId, 'api.space.delete', [
            'space_id' => $spaceId,
        ]);

        return $this->json([
            'deleted' => true,
            'message' => 'Space deleted successfully.',
        ]);
    }

    public function folders(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'spaces:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }

        if (!SpaceAccess::canView($auth['user'], $space, $this->spaces)) {
            return $this->forbidden('You do not have access to this space.');
        }

        $folders = $this->spaces->listFolders((int)$space['id']);
        return $this->json([
            'folders' => array_map([$this, 'formatFolder'], $folders),
        ]);
    }

    public function createFolder(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator((int)$auth['user']['id'], $spaceId)) {
            return $this->forbidden('You do not have permission to manage folders in this space.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $name = trim((string)($payload['name'] ?? ''));
        $description = trim((string)($payload['description'] ?? ''));
        $sortOrder = isset($payload['sort_order']) ? (int)$payload['sort_order'] : null;
        if ($name === '' || mb_strlen($name) > 150) {
            return $this->badRequest('Folder name is required and limited to 150 characters.');
        }
        if ($description !== '' && mb_strlen($description) > 255) {
            return $this->badRequest('Description must be at most 255 characters.');
        }

        $slugCandidate = Text::slugify($name);
        if ($slugCandidate === '') {
            return $this->badRequest('Folder name must contain letters or numbers.');
        }
        $folderSlug = $this->allocateFolderSlug($spaceId, $slugCandidate);

        $folderId = $this->spaces->createFolder(
            $spaceId,
            $name,
            $folderSlug,
            $description === '' ? null : $description,
            $sortOrder
        );
        $folder = $this->spaces->findFolderById($folderId);

        $this->app->audit()->log((int)$auth['user']['id'], 'api.space.folder.create', [
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);

        return $this->json([
            'folder' => $this->formatFolder($folder ?? [
                'id' => $folderId,
                'name' => $name,
                'slug' => $folderSlug,
                'description' => $description,
                'sort_order' => $sortOrder,
            ]),
        ], 201);
    }

    public function updateFolder(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        $folderId = isset($params['folder']) ? (int)$params['folder'] : 0;
        if ($slug === '' || $folderId <= 0) {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator((int)$auth['user']['id'], $spaceId)) {
            return $this->forbidden('You do not have permission to manage folders in this space.');
        }

        $folder = $this->spaces->findFolderById($folderId);
        if (!$folder || (int)$folder['space_id'] !== $spaceId) {
            return $this->notFound();
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $updates = [];
        if (array_key_exists('name', $payload)) {
            $name = trim((string)$payload['name']);
            if ($name === '' || mb_strlen($name) > 150) {
                return $this->badRequest('Folder name must be between 1 and 150 characters.');
            }
            if ($name !== $folder['name']) {
                $updates['name'] = $name;
                $slugCandidate = Text::slugify($name);
                if ($slugCandidate === '') {
                    return $this->badRequest('Folder name must contain letters or numbers.');
                }
                $updates['slug'] = $this->allocateFolderSlug($spaceId, $slugCandidate, $folderId);
            }
        }
        if (array_key_exists('description', $payload)) {
            $description = trim((string)$payload['description']);
            if ($description !== '' && mb_strlen($description) > 255) {
                return $this->badRequest('Description must be at most 255 characters.');
            }
            $updates['description'] = $description === '' ? null : $description;
        }
        if (array_key_exists('sort_order', $payload)) {
            $updates['sort_order'] = (int)$payload['sort_order'];
        }

        $this->spaces->updateFolder($folderId, $updates);
        $updated = $this->spaces->findFolderById($folderId) ?? $folder;

        $this->app->audit()->log((int)$auth['user']['id'], 'api.space.folder.update', [
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);

        return $this->json([
            'folder' => $this->formatFolder($updated),
        ]);
    }

    public function deleteFolder(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        $folderId = isset($params['folder']) ? (int)$params['folder'] : 0;
        if ($slug === '' || $folderId <= 0) {
            return $this->notFound();
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound();
        }
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userIsAdministrator((int)$auth['user']['id'], $spaceId)) {
            return $this->forbidden('You do not have permission to manage folders in this space.');
        }

        $folder = $this->spaces->findFolderById($folderId);
        if (!$folder || (int)$folder['space_id'] !== $spaceId) {
            return $this->notFound();
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }
        $confirmation = strtolower(trim((string)($payload['confirm_slug'] ?? '')));
        if ($confirmation !== strtolower((string)$folder['slug'])) {
            return $this->badRequest('Type the folder slug to confirm deletion.');
        }

        $this->spaces->deleteFolder($folderId);
        $this->app->audit()->log((int)$auth['user']['id'], 'api.space.folder.delete', [
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);

        return $this->json([
            'deleted' => true,
        ]);
    }

    private function membershipForViewer(array $space, array $viewer): array
    {
        $viewerId = (int)$viewer['id'];
        $spaceId = (int)$space['id'];
        $isOwner = $viewerId === (int)$space['owner_id'];
        $isAdmin = $isOwner || $this->spaces->userIsAdministrator($viewerId, $spaceId);
        $isMember = $this->spaces->userFollowsSpace($viewerId, $spaceId);
        $isBanned = $this->spaces->userIsBanned($viewerId, $spaceId);

        return [
            'is_owner' => $isOwner,
            'is_administrator' => $isAdmin,
            'is_member' => $isMember,
            'is_banned' => $isBanned,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function buildSpaceManagementPayload(array $space, int $viewerId): array
    {
        $spaceId = (int)$space['id'];

        $admins = $this->spaces->listAdministrators($spaceId);
        $adminIds = array_map(static fn ($admin) => (int)$admin['id'], $admins);
        $ownerId = (int)$space['owner_id'];
        $formattedAdmins = array_map(static function ($admin) use ($ownerId) {
            return [
                'id' => isset($admin['id']) ? (int)$admin['id'] : null,
                'username' => $admin['username'] ?? null,
                'display_name' => $admin['display_name'] ?? null,
                'is_owner' => isset($admin['id']) ? (int)$admin['id'] === $ownerId : false,
            ];
        }, $admins);

        $isPrivate = ($space['visibility'] ?? 'public') === 'private';
        $memberRows = $isPrivate ? $this->spaces->listMembers($spaceId) : [];
        $formattedMembers = array_map(function ($member) use ($adminIds, $ownerId) {
            $memberId = isset($member['id']) ? (int)$member['id'] : null;
            return [
                'id' => $memberId,
                'username' => $member['username'] ?? null,
                'display_name' => $member['display_name'] ?? null,
                'joined_at' => Formatter::formatDate($member['created_at'] ?? null),
                'is_owner' => $memberId !== null && $memberId === $ownerId,
                'is_administrator' => $memberId !== null && in_array($memberId, $adminIds, true),
            ];
        }, $memberRows);

        $bannedRows = $this->spaces->listBannedUsers($spaceId);
        $formattedBans = array_map(static function ($ban) {
            return [
                'id' => isset($ban['user_id']) ? (int)$ban['user_id'] : null,
                'username' => $ban['username'] ?? null,
                'display_name' => $ban['display_name'] ?? null,
                'reason' => $ban['reason'] ?? null,
                'banned_at' => Formatter::formatDate($ban['created_at'] ?? null),
            ];
        }, $bannedRows);

        $folderRows = $this->spaces->listFolders($spaceId);
        $formattedFolders = array_map([$this, 'formatFolder'], $folderRows);

        $allowCustom = (bool)$this->app->config('spaces.allow_custom_administrators', true);
        $canDelete = (int)$space['owner_id'] === $viewerId;

        return [
            'space' => Formatter::space($space),
            'settings' => [
                'allow_custom_administrators' => $allowCustom && (int)$space['owner_id'] === $viewerId,
                'is_private' => $isPrivate,
                'is_archived' => !empty($space['archived']),
                'can_manage_members' => $isPrivate,
                'can_delete_space' => $canDelete,
                'can_archive_space' => true,
                'archived_at' => Formatter::formatDate($space['archived_at'] ?? null),
                'administrators' => $formattedAdmins,
                'members' => $formattedMembers,
                'banned_users' => $formattedBans,
                'folders' => $formattedFolders,
                'home_description' => $space['description'] ?? null,
                'home_description_limit' => self::HOME_DESCRIPTION_LIMIT,
                'home_description_supports_markdown' => true,
            ],
        ];
    }

    private function allocateFolderSlug(int $spaceId, string $candidate, ?int $ignoreId = null): string
    {
        $base = $candidate;
        $slug = $candidate;
        $attempts = 0;
        while (true) {
            $existing = $this->spaces->findFolderBySlug($spaceId, $slug);
            if (!$existing || ($ignoreId !== null && (int)$existing['id'] === $ignoreId)) {
                return $slug;
            }
            $attempts++;
            if ($attempts > 10) {
                throw new \RuntimeException('Unable to allocate a unique folder slug.');
            }
            $slug = $base . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }
    }

    private function formatFolder(array $folder): array
    {
        return [
            'id' => isset($folder['id']) ? (int)$folder['id'] : null,
            'name' => $folder['name'] ?? null,
            'slug' => $folder['slug'] ?? null,
            'description' => $folder['description'] ?? null,
            'sort_order' => isset($folder['sort_order']) ? (int)$folder['sort_order'] : 0,
        ];
    }

    /**
     * Generate a minimal payload when the detailed management data cannot be loaded.
     *
     * @param array<string,mixed> $space
     */
    private function fallbackSpaceManagementPayload(array $space, int $viewerId, int $spaceId, Throwable $exception): array
    {
        $this->app->audit()->log($viewerId, 'api.space.settings.fallback', [
            'space_id' => $spaceId,
            'message' => $exception->getMessage(),
        ]);

        $isPrivate = ($space['visibility'] ?? 'public') === 'private';
        $allowCustom = (bool)$this->app->config('spaces.allow_custom_administrators', true);

        return [
            'space' => Formatter::space($space),
            'settings' => [
                'allow_custom_administrators' => $allowCustom && (int)$space['owner_id'] === $viewerId,
                'is_private' => $isPrivate,
                'is_archived' => !empty($space['archived']),
                'can_manage_members' => false,
                'can_delete_space' => (int)$space['owner_id'] === $viewerId,
                'can_archive_space' => true,
                'archived_at' => null,
                'administrators' => [],
                'members' => [],
                'banned_users' => [],
                'folders' => [],
                'home_description' => $space['description'] ?? null,
                'home_description_limit' => self::HOME_DESCRIPTION_LIMIT,
                'home_description_supports_markdown' => true,
                'limited' => true,
                'notice' => 'Detailed management data is unavailable on this server. Some moderation actions are temporarily unavailable.',
            ],
        ];
    }
}
