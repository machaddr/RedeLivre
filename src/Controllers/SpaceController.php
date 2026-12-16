<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\SpaceBoardRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\Reactions;
use RedeLivre\Support\SpaceAccess;
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Rss;
use RedeLivre\Support\Text;
use function config;

final class SpaceController extends Controller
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
        $authUser = $this->app->auth()->user();
        $viewerId = $authUser ? (int)$authUser['id'] : null;
        $pageNumber = max(1, min(100000, (int)$request->query('page', 1)));
        $spaces = $this->spaces->listPublic(26, $viewerId, 25 * ($pageNumber - 1));
        $hasNext = count($spaces) > 25;
        $spaces = array_slice($spaces, 0, 25);
        $managedSpaces = [];
        if ($authUser) {
            $managedSpaces = array_values(array_filter(
                $this->spaces->listForUser((int)$authUser['id']),
                static fn ($space) => ($space['visibility'] ?? 'public') !== 'public'
            ));
        }
        $board = new SpaceBoardRepository($this->app->db());
        return $this->view('spaces/index', [
            'overview' => $board->overview(array_column([...$spaces, ...$managedSpaces], 'id')),
            'pageNumber' => $pageNumber,
            'hasNext' => $hasNext,
            'spaces' => $spaces,
            'managedSpaces' => $managedSpaces,
            'authUser' => $authUser,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function showCreate(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'You need to sign in to create a space.');
            return $this->redirect('/login');
        }

        return $this->view('spaces/create', [
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to create a space.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/spaces/create');
        }

        if (!$this->validateCsrf($request)) {
            return $this->redirect('/spaces/create');
        }

        $name = trim((string)$request->input('name', ''));
        $description = trim((string)$request->input('description', ''));
        $visibility = $request->input('visibility', 'public');
        $visibility = in_array($visibility, ['public', 'restricted', 'private'], true) ? $visibility : 'public';

        if ($name === '' || mb_strlen($name) > 150) {
            $this->app->session()->flash('error', 'The space name is required and limited to 150 characters.');
            return $this->redirect('/spaces/create');
        }

        if ($description !== '' && mb_strlen($description) > self::HOME_DESCRIPTION_LIMIT) {
            $this->app->session()->flash('error', 'The description is limited to ' . self::HOME_DESCRIPTION_LIMIT . ' characters.');
            return $this->redirect('/spaces/create');
        }

        $slug = Text::slugify($name);
        if ($this->spaces->findBySlug($slug)) {
            $slug .= '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        }

        $upload = $this->handleImageUpload($request->file('image'), 'spaces');
        if (!$upload['ok']) {
            $this->app->session()->flash('error', $upload['message']);
            return $this->redirect('/spaces/create');
        }

        $ownerId = $this->app->auth()->id();
        $spaceId = $this->spaces->create($ownerId, $name, $slug, $description === '' ? null : $description, $upload['path']);

        // Update visibility manually since create uses defaults.
        $stmt = $this->app->db()->prepare('UPDATE spaces SET visibility = :visibility WHERE id = :id');
        $stmt->execute([
            ':visibility' => $visibility,
            ':id' => $spaceId,
        ]);

        $defaultAdminUsernames = (array)$this->app->config('spaces.default_administrators', []);
        $defaultAdminIds = [$ownerId];
        foreach ($defaultAdminUsernames as $username) {
            $username = trim((string)$username);
            if ($username === '') {
                continue;
            }
            $user = $this->users->findByUsername(ltrim($username, '@'));
            if ($user) {
                $defaultAdminIds[] = (int)$user['id'];
            }
        }
        $this->spaces->syncAdministrators($spaceId, $defaultAdminIds, $ownerId);

        $this->app->audit()->log($ownerId, 'space.create', ['space_id' => $spaceId]);
        $this->app->session()->flash('success', 'Space created successfully.');
        return $this->redirect('/spaces/' . $slug);
    }

    public function show(Request $request, array $params): Response
    {
        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        if (!SpaceAccess::canView($authUser, $space, $this->spaces)) {
            if ($space['visibility'] === 'restricted' && !$authUser) {
                $this->app->session()->flash('error', 'Sign in to view this space.');
                return $this->redirect('/login');
            }
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }
        $spaceId = (int)$space['id'];
        $folderSlug = trim((string)$request->query('folder', ''));
        $tab = (string)$request->query('tab', 'discussions');
        $activeTab = in_array($tab, ['home', 'posts'], true) ? $tab : 'discussions';
        $folders = $this->spaces->listFolders($spaceId);
        $activeFolder = null;
        if ($folderSlug !== '') {
            $activeFolder = array_column($folders, null, 'slug')[$folderSlug] ?? null;
            if (!$activeFolder) {
                return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
            }
        }

        $board = new SpaceBoardRepository($this->app->db());
        $sort = (string)$request->query('sort', 'active');
        $sort = in_array($sort, SpaceBoardRepository::SORTS, true) ? $sort : 'active';
        $search = mb_substr(trim((string)$request->query('q', '')), 0, 100);
        $pageNumber = max(1, min(100000, (int)$request->query('page', 1)));
        $folderId = $activeFolder ? (int)$activeFolder['id'] : null;
        $topics = $activeTab === 'discussions' ? $board->topics($spaceId, $folderId, $sort, $search, $pageNumber) : [];
        $feed = [];
        if ($activeTab === 'posts') {
            $items = $this->posts->listBySpace($spaceId, 50, $folderId);
            $ids = array_column($items, 'id');
            $feed = [
                'feedItems' => $items,
                'reactionSummaries' => $this->posts->getReactionSummaries($ids),
                'userReactions' => $authUser ? $this->posts->getUserReactions($ids, (int)$authUser['id']) : [],
                'availableReactions' => Reactions::all(),
                'mediaAttachments' => $this->media->listForPosts($ids),
                'boostCounts' => $this->posts->getBoostCounts($ids),
                'userBoosts' => $authUser ? $this->posts->getUserBoostMap($ids, (int)$authUser['id']) : [],
            ];
        }
        $visible = $topics ?: ($feed['feedItems'] ?? []);
        if ($authUser && $visible && !$folderId && $search === '' && $pageNumber === 1 && in_array($sort, ['active', 'new'], true)) {
            $this->notifications->recordSpaceRead($spaceId, (int)$authUser['id'], (int)max(array_column($visible, 'id')));
        }

        return $this->view('spaces/show', $feed + compact(
            'space', 'topics', 'sort', 'search', 'folders', 'activeFolder', 'activeTab', 'pageNumber', 'authUser'
        ) + [
            'folderCounts' => $board->counts($spaceId),
            'sorts' => SpaceBoardRepository::SORTS,
            'pageSize' => SpaceBoardRepository::PAGE_SIZE,
            'administrators' => $this->spaces->listAdministrators($spaceId),
            'canManageSpace' => $authUser && $this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId),
            'isFollowingSpace' => $authUser && $this->spaces->userFollowsSpace((int)$authUser['id'], $spaceId),
            'followerCount' => (int)($space['followers_count'] ?? $this->spaces->countFollowers($spaceId)),
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function rss(Request $request, array $params): Response
    {
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') {
            return Response::redirect('/spaces');
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return Response::make('Not found', 404)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        if (!SpaceAccess::canView(null, $space, $this->spaces) || ($space['visibility'] ?? 'public') !== 'public') {
            return Response::make('Not found', 404)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $posts = $this->posts->listBySpace((int)$space['id'], 50);
        $posts = array_values(array_filter($posts, static function ($post) {
            return ($post['visibility'] ?? 'public') === 'public' && !empty($post['published_at']);
        }));

        $baseUrl = rtrim((string)config('app.base_url', ''), '/');
        $spaceLink = $baseUrl !== '' ? $baseUrl . '/spaces/' . $space['slug'] : '/spaces/' . $space['slug'];
        $description = trim((string)($space['description'] ?? ''));
        if ($description === '') {
            $description = 'Updates from ' . ($space['name'] ?? 'space');
        }

        $channel = [
            'title' => ($space['name'] ?? 'Space') . ' — ' . (string)config('app.name', 'Rede Livre'),
            'link' => $spaceLink,
            'description' => $description,
            'language' => $this->app->translator()->locale(),
            'lastBuildDate' => !empty($posts)
                ? (new \DateTimeImmutable($posts[0]['published_at']))->format(DATE_RSS)
                : null,
        ];

        $items = array_map(function ($post) use ($baseUrl, $space) {
            $link = ($baseUrl !== '' ? $baseUrl : '') . '/posts/' . $post['public_id'];
            $pubDate = (new \DateTimeImmutable($post['published_at']))->format(DATE_RSS);
            return [
                'title' => $post['title'] ?? 'Post',
                'link' => $link,
                'description' => Markdown::render((string)$post['body']),
                'guid' => $link,
                'pubDate' => $pubDate,
            ];
        }, $posts);

        $xml = Rss::render($channel, $items);
        return Response::make($xml, 200)->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function settings(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage space settings.');
            return $this->redirect('/login');
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], (int)$space['id'])) {
            $this->app->session()->flash('error', 'You do not have permission to manage this space.');
            return $this->redirect('/spaces/' . $slug);
        }

        $spaceId = (int)$space['id'];
        $isOwner = (int)$space['owner_id'] === (int)$authUser['id'];
        $section = $request->query('section', 'about');
        if (!in_array($section, ['about', 'folders', 'people', 'moderation'], true)) {
            $section = 'about';
        }
        $isPrivate = ($space['visibility'] ?? 'public') === 'private';
        $administrators = $this->spaces->listAdministrators($spaceId);
        $allowCustom = $isOwner && (bool)$this->app->config('spaces.allow_custom_administrators', true);
        $bannedUsers = $section === 'moderation' ? $this->spaces->listBannedUsers($spaceId) : [];
        $members = $section === 'people' && $isPrivate ? $this->spaces->listMembers($spaceId) : [];
        $folders = $this->spaces->listFolders($spaceId);
        $board = new SpaceBoardRepository($this->app->db());

        return $this->view('spaces/settings', [
            'space' => $space,
            'administrators' => $administrators,
            'allowCustomAdministrators' => $allowCustom,
            'bannedUsers' => $bannedUsers,
            'authUser' => $authUser,
            'isPrivateSpace' => $isPrivate,
            'members' => $members,
            'folders' => $folders,
            'canDeleteSpace' => $isOwner,
            'section' => $section,
            'folderCounts' => $board->counts($spaceId),
            'followerCount' => $this->spaces->countFollowers($spaceId),
            'isArchivedSpace' => !empty($space['archived']),
            'homeDescriptionLimit' => self::HOME_DESCRIPTION_LIMIT,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function updateHome(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to update the Space description.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? '') . '/settings');
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], (int)$space['id'])) {
            $this->app->session()->flash('error', 'You do not have permission to update this space.');
            return $this->redirect('/spaces/' . $slug);
        }

        $description = trim((string)$request->input('home_description', ''));
        if ($description !== '' && mb_strlen($description) > self::HOME_DESCRIPTION_LIMIT) {
            $this->app->session()->flash('error', 'Space description is limited to ' . self::HOME_DESCRIPTION_LIMIT . ' characters.');
            return $this->redirect('/spaces/' . $slug . '/settings');
        }

        $this->spaces->updateDescription((int)$space['id'], $description === '' ? null : $description);
        $this->app->audit()->log((int)$authUser['id'], 'space.home.update', [
            'space_id' => (int)$space['id'],
        ]);

        $message = $description === '' ? 'Space description cleared.' : 'Space description updated.';
        $this->app->session()->flash('success', $message);
        return $this->redirect('/spaces/' . $slug . '/settings');
    }

    public function updateAdministrators(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage space administrators.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        if (!$this->validateCsrf($request)) {
            $this->app->session()->flash('error', 'Security validation failed.');
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        if (!$authUser || (int)$space['owner_id'] !== (int)$authUser['id']) {
            $this->app->session()->flash('error', 'You do not have permission to update administrators.');
            return $this->redirect('/spaces/' . $slug);
        }

        if (!(bool)$this->app->config('spaces.allow_custom_administrators', true)) {
            $this->app->session()->flash('error', 'Administrator management is disabled by configuration.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        $submitted = trim((string)$request->input('administrators', ''));
        $parts = preg_split('/[\s,]+/', $submitted) ?: [];
        $candidates = array_filter(array_unique(array_map(static fn ($value) => strtolower(trim((string)$value)), $parts)));

        $userIds = [];
        $missing = [];
        foreach ($candidates as $username) {
            if ($username === '') {
                continue;
            }
            $user = $this->users->findByUsername(ltrim($username, '@'));
            if ($user && !$this->spaces->userIsBanned((int)$user['id'], (int)$space['id'])) {
                $userIds[] = (int)$user['id'];
            } else {
                $missing[] = $username;
            }
        }

        if (!empty($missing)) {
            $this->app->session()->flash('error', 'Unknown or banned users: ' . implode(', ', $missing));
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        $this->spaces->syncAdministrators((int)$space['id'], $userIds, (int)$authUser['id']);
        $this->app->session()->flash('success', 'Administrators updated.');
        return $this->redirect('/spaces/' . $slug . '/settings?section=people');
    }

    public function updateMembers(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage space members.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId)) {
            $this->app->session()->flash('error', 'You do not have permission to manage members.');
            return $this->redirect('/spaces/' . $slug);
        }

        if (($space['visibility'] ?? 'public') !== 'private') {
            $this->app->session()->flash('error', 'Member management is only available for private spaces.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        $action = strtolower((string)$request->input('action', 'add'));
        $username = strtolower(ltrim(trim((string)$request->input('username', '')), '@'));
        if ($username === '') {
            $this->app->session()->flash('error', 'Provide a username to manage membership.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        $target = $this->users->findByUsername($username);
        if (!$target) {
            $this->app->session()->flash('error', 'User not found.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        $targetId = (int)$target['id'];
        if ($targetId === (int)$space['owner_id']) {
            $this->app->session()->flash('error', 'The owner already has full access.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        if ($action === 'remove') {
            if ($this->spaces->userIsAdministrator($targetId, $spaceId)) {
                $this->app->session()->flash('error', __('manage.remove_role'));
                return $this->redirect('/spaces/' . $slug . '/settings?section=people');
            }
            $this->spaces->unfollowSpace($targetId, $spaceId);
            $this->app->audit()->log((int)$authUser['id'], 'space.member_remove', [
                'space_id' => $spaceId,
                'target_user_id' => $targetId,
            ]);
            $this->app->session()->flash('success', 'Member removed.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        if ($this->spaces->userIsBanned($targetId, $spaceId)) {
            $this->app->session()->flash('error', 'That user is currently banned from the space.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=people');
        }

        $this->spaces->followSpace($targetId, $spaceId);
        $this->app->audit()->log((int)$authUser['id'], 'space.member_add', [
            'space_id' => $spaceId,
            'target_user_id' => $targetId,
        ]);
        $this->app->session()->flash('success', 'Member added.');
        return $this->redirect('/spaces/' . $slug . '/settings?section=people');
    }

    public function storeFolder(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage folders.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? '') . '/settings?section=folders');
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }
        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId)) {
            $this->app->session()->flash('error', 'You do not have permission to manage folders in this space.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $name = trim((string)$request->input('name', ''));
        $description = trim((string)$request->input('description', ''));
        $sortOrderInput = trim((string)$request->input('sort_order', ''));
        $sortOrder = $sortOrderInput !== '' ? (int)$sortOrderInput : null;

        if ($name === '' || mb_strlen($name) > 150) {
            $this->app->session()->flash('error', 'Folder name is required and limited to 150 characters.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }
        if ($description !== '' && mb_strlen($description) > 255) {
            $this->app->session()->flash('error', 'Folder description is limited to 255 characters.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $folderSlug = Text::slugify($name);
        if ($folderSlug === '') {
            $this->app->session()->flash('error', 'Folder name must contain alphanumeric characters.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }
        $folderSlug = $this->uniqueFolderSlug($spaceId, $folderSlug);

        $this->spaces->createFolder(
            $spaceId,
            $name,
            $folderSlug,
            $description === '' ? null : $description,
            $sortOrder
        );
        $this->app->audit()->log((int)$authUser['id'], 'space.folder.create', [
            'space_id' => $spaceId,
            'folder_slug' => $folderSlug,
        ]);
        $this->app->session()->flash('success', 'Folder created.');
        return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
    }

    public function updateFolder(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage folders.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? '') . '/settings?section=folders');
        }

        $slug = $params['slug'] ?? '';
        $folderId = isset($params['folder']) ? (int)$params['folder'] : 0;
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }
        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId)) {
            $this->app->session()->flash('error', 'You do not have permission to manage folders in this space.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $folder = $this->spaces->findFolderById($folderId);
        if (!$folder || (int)$folder['space_id'] !== $spaceId) {
            $this->app->session()->flash('error', 'Folder not found.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $name = trim((string)$request->input('name', ''));
        $description = trim((string)$request->input('description', ''));
        $sortOrderInput = trim((string)$request->input('sort_order', ''));
        $sortOrder = $sortOrderInput !== '' ? (int)$sortOrderInput : null;

        $updates = [];
        if ($name !== '' && mb_strlen($name) <= 150 && $name !== $folder['name']) {
            $updates['name'] = $name;
            $newSlug = Text::slugify($name);
            if ($newSlug === '') {
                $this->app->session()->flash('error', 'Folder name must contain alphanumeric characters.');
                return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
            }
            if ($newSlug !== $folder['slug']) {
                $updates['slug'] = $this->uniqueFolderSlug($spaceId, $newSlug, (int)$folder['id']);
            }
        }
        if ($description !== '' && mb_strlen($description) > 255) {
            $this->app->session()->flash('error', 'Folder description is limited to 255 characters.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }
        $updates['description'] = $description === '' ? null : $description;
        if ($sortOrder !== null) {
            $updates['sort_order'] = $sortOrder;
        }

        $this->spaces->updateFolder($folderId, $updates);
        $this->app->audit()->log((int)$authUser['id'], 'space.folder.update', [
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);
        $this->app->session()->flash('success', 'Folder updated.');
        return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
    }

    public function deleteFolder(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage folders.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? '') . '/settings?section=folders');
        }

        $slug = $params['slug'] ?? '';
        $folderId = isset($params['folder']) ? (int)$params['folder'] : 0;
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }
        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId)) {
            $this->app->session()->flash('error', 'You do not have permission to manage folders in this space.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $folder = $this->spaces->findFolderById($folderId);
        if (!$folder || (int)$folder['space_id'] !== $spaceId) {
            $this->app->session()->flash('error', 'Folder not found.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $confirmation = trim((string)$request->input('confirm_folder', ''));
        if ($confirmation === '' || strtolower($confirmation) !== strtolower((string)$folder['slug'])) {
            $this->app->session()->flash('error', 'Type the folder slug to confirm deletion.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
        }

        $this->spaces->deleteFolder($folderId);
        $this->app->audit()->log((int)$authUser['id'], 'space.folder.delete', [
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);
        $this->app->session()->flash('success', 'Folder deleted.');
        return $this->redirect('/spaces/' . $slug . '/settings?section=folders');
    }

    public function updateArchive(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage this space.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId)) {
            $this->app->session()->flash('error', 'You do not have permission to update this space.');
            return $this->redirect('/spaces/' . $slug . '/settings');
        }

        $action = strtolower((string)$request->input('action', ''));
        if (!in_array($action, ['archive', 'unarchive'], true)) {
            $this->app->session()->flash('error', 'Invalid archive action requested.');
            return $this->redirect('/spaces/' . $slug . '/settings');
        }

        $shouldArchive = $action === 'archive';
        $currentlyArchived = !empty($space['archived']);
        if ($shouldArchive === $currentlyArchived) {
            $this->app->session()->flash('success', $shouldArchive
                ? 'This space is already archived.'
                : 'This space is already active.');
            return $this->redirect('/spaces/' . $slug . '/settings');
        }
        $this->spaces->setArchived($spaceId, $shouldArchive);

        $this->app->audit()->log((int)$authUser['id'], 'space.archive', [
            'space_id' => $spaceId,
            'archived' => $shouldArchive,
        ]);

        $message = $shouldArchive
            ? 'Space archived. Members can still view it, but posting has been disabled.'
            : 'Space unarchived. Posting has been restored.';
        $this->app->session()->flash('success', $message);

        return $this->redirect('/spaces/' . $slug . '/settings');
    }

    public function destroy(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage spaces.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || (int)$space['owner_id'] !== (int)$authUser['id']) {
            $this->app->session()->flash('error', 'You do not have permission to delete this space.');
            return $this->redirect('/spaces/' . $slug . '/settings');
        }

        $confirmation = strtolower(trim((string)$request->input('confirm_name', '')));
        $expected = strtolower((string)$space['slug']);
        if ($confirmation !== $expected) {
            $this->app->session()->flash('error', 'Type the space slug to confirm deletion.');
            return $this->redirect('/spaces/' . $slug . '/settings');
        }

        $imagePath = $space['image_path'] ?? null;
        $this->spaces->deleteById($spaceId);
        if ($imagePath) {
            $this->removeUpload($imagePath);
        }

        $this->app->audit()->log((int)$authUser['id'], 'space.delete', ['space_id' => $spaceId]);
        $this->app->session()->flash('success', 'Space deleted successfully.');
        return $this->redirect('/spaces');
    }

    public function follow(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to follow spaces.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $spaceId = (int)$space['id'];
        $userId = $this->app->auth()->id();
        if (!SpaceAccess::canView($this->app->auth()->user(), $space, $this->spaces)) {
            $this->app->session()->flash('error', 'You do not have permission to follow this space.');
            return $this->redirect('/spaces/' . $slug);
        }
        if ($this->spaces->userIsBanned($userId, $spaceId)) {
            $this->app->session()->flash('error', 'You are banned from this space.');
            return $this->redirect('/spaces/' . $slug);
        }

        $this->spaces->followSpace($userId, $spaceId);
        $this->app->audit()->log($userId, 'space.follow', ['space_id' => $spaceId]);

        $returnPath = (string)$request->input('return_to', '/spaces/' . $slug);
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/spaces/' . $slug;
        }

        $this->app->session()->flash('success', 'Space followed.');
        return $this->redirect($returnPath);
    }

    public function unfollow(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage space follows.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $spaceId = (int)$space['id'];
        $userId = $this->app->auth()->id();
        $this->spaces->unfollowSpace($userId, $spaceId);
        $this->app->audit()->log($userId, 'space.unfollow', ['space_id' => $spaceId]);

        $returnPath = (string)$request->input('return_to', '/spaces/' . $slug);
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/spaces/' . $slug;
        }

        $this->app->session()->flash('success', 'Space unfollowed.');
        return $this->redirect($returnPath);
    }

    public function updateBan(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to moderate spaces.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/spaces/' . ($params['slug'] ?? ''));
        }

        $slug = $params['slug'] ?? '';
        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->view('errors/404', ['requestedPath' => '/spaces/' . $slug], 404);
        }

        $authUser = $this->app->auth()->user();
        $spaceId = (int)$space['id'];
        if (!$authUser || !$this->spaces->userIsAdministrator((int)$authUser['id'], $spaceId)) {
            $this->app->session()->flash('error', 'You do not have permission to ban members.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }

        $action = (string)$request->input('action', '');
        if (!in_array($action, ['ban', 'unban'], true) || mb_strlen((string)$request->input('reason', '')) > 255) {
            $this->app->session()->flash('error', __('manage.invalid_ban'));
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }
        $username = strtolower(ltrim(trim((string)$request->input('username', '')), '@'));
        if ($username === '') {
            $this->app->session()->flash('error', 'Provide a username to manage bans.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }

        $target = $this->users->findByUsername($username);
        if (!$target) {
            $this->app->session()->flash('error', 'User not found.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }

        $targetId = (int)$target['id'];
        if ($targetId === (int)$space['owner_id']) {
            $this->app->session()->flash('error', 'The space owner cannot be banned.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }

        if ($targetId === (int)$authUser['id']) {
            $this->app->session()->flash('error', 'You cannot ban yourself.');
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }

        if ($action === 'ban' && $this->spaces->userIsAdministrator($targetId, $spaceId)) {
            $this->app->session()->flash('error', __('manage.remove_role'));
            return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
        }
        if ($action === 'unban') {
            $this->spaces->liftBan($spaceId, $targetId);
            $this->app->audit()->log((int)$authUser['id'], 'space.unban_member', ['space_id' => $spaceId, 'target_user_id' => $targetId]);
            $this->app->session()->flash('success', 'User unbanned from the space.');
        } else {
            $reason = trim((string)$request->input('reason', ''));
            $this->spaces->banUser($spaceId, $targetId, (int)$authUser['id'], $reason === '' ? null : $reason);
            $this->app->audit()->log((int)$authUser['id'], 'space.ban_member', ['space_id' => $spaceId, 'target_user_id' => $targetId, 'reason' => $reason]);
            $this->app->session()->flash('success', 'User banned from the space.');
        }

        return $this->redirect('/spaces/' . $slug . '/settings?section=moderation');
    }

    private function uniqueFolderSlug(int $spaceId, string $candidate, ?int $ignoreId = null): string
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
}
