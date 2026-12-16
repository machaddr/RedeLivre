<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\ProfileConnections;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Models\StatsRepository;
use RedeLivre\Support\Api\Formatter;
use RedeLivre\Support\Reactions;
use RedeLivre\Support\Timezones;
use RedeLivre\Support\ProfileSettings;

final class UserController extends ApiController
{
    private UserRepository $users;
    private PostRepository $posts;
    private PostMediaRepository $media;
    private SpaceRepository $spaces;
    private StatsRepository $stats;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->users = new UserRepository($this->app->db());
        $this->posts = new PostRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
        $this->stats = new StatsRepository($this->app->db());
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    private function formatSelfResponse(array $user): array
    {
        $payload = Formatter::user($user);
        $payload['requires_follow_request'] = (bool)$user['require_follow_request'];
        $payload['settings'] = [
            'show_following' => (bool)$user['show_following'],
            'show_followers' => (bool)$user['show_followers'],
            'show_followed_spaces' => (bool)$user['show_followed_spaces'],
            'notify_chat_messages' => (bool)$user['notify_chat_messages'],
            'notify_space_posts' => (bool)$user['notify_space_posts'],
            'notify_comments' => (bool)$user['notify_comments'],
            'notify_reactions' => (bool)$user['notify_reactions'],
            'notify_mentions' => (bool)$user['notify_mentions'],
            'notify_followed_users' => (bool)$user['notify_followed_users'],
            'notify_new_followers' => (bool)$user['notify_new_followers'],
            'notify_newsletters' => (bool)$user['notify_newsletters'],
            'require_follow_request' => (bool)$user['require_follow_request'],
            'keep_notifications' => (bool)$user['keep_notifications'],
            'locale' => $payload['locale'],
        ];

        $blocked = $this->users->listBlockedUsers((int)$user['id']);
        $payload['blocked_users'] = array_map(static fn ($row) => Formatter::userSummary($row), $blocked);
        $blockedSpaces = $this->spaces->listBlockedSpaces((int)$user['id']);
        $payload['blocked_spaces'] = array_map(static fn ($row) => Formatter::spaceSummary($row), $blockedSpaces);

        $stats = (new ProfileConnections($this->app->db()))->counts($user, (int)$user['id']);

        return [
            'user' => $payload,
            'stats' => $stats,
            'meta' => [
                'available_locales' => $this->app->translator()->supportedLocales(),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    private function baseProfileUpdateData(array $user): array
    {
        return [
            'display_name' => (string)($user['display_name'] ?? $user['username']),
            'bio' => $user['bio'] ?? null,
            'homepage_url' => $user['homepage_url'] ?? null,
            'profile_tagline' => $user['profile_tagline'] ?? null,
            'profile_accent_color' => $user['profile_accent_color'] ?? null,
            'profile_layout' => !empty($user['profile_layout']) ? (string)$user['profile_layout'] : 'classic',
            'locale' => $user['locale'] ?? null,
        ];
    }

    public function me(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $user = $this->users->findById((int)$auth['user']['id']);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        return $this->json($this->formatSelfResponse($user));
    }

    public function update(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $userId = (int)$auth['user']['id'];
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        $displayName = array_key_exists('display_name', $payload)
            ? trim((string)$payload['display_name'])
            : trim((string)$user['display_name']);
        if ($displayName === '' || mb_strlen($displayName) > 100) {
            return $this->badRequest('Display name is required and must be at most 100 characters.');
        }

        $data = [
            'display_name' => $displayName,
        ];

        if (array_key_exists('bio', $payload)) {
            $bio = trim((string)$payload['bio']);
            if ($bio !== '' && mb_strlen($bio) > 1200) {
                return $this->badRequest('Bio must be at most 1200 characters.');
            }
            $data['bio'] = $bio !== '' ? $bio : null;
        }

        if (array_key_exists('homepage_url', $payload)) {
            $homepage = trim((string)$payload['homepage_url']);
            if (!ProfileSettings::validHomepage($homepage)) {
                return $this->badRequest('Homepage URL is not valid.');
            }
            $data['homepage_url'] = $homepage !== '' ? $homepage : null;
        }

        if (array_key_exists('profile_tagline', $payload)) {
            $tagline = trim((string)$payload['profile_tagline']);
            if ($tagline !== '' && mb_strlen($tagline) > 160) {
                return $this->badRequest('Profile tagline must be at most 160 characters.');
            }
            $data['profile_tagline'] = $tagline !== '' ? $tagline : null;
        }

        if (array_key_exists('profile_accent_color', $payload)) {
            $accent = trim((string)$payload['profile_accent_color']);
            if ($accent === '') {
                $data['profile_accent_color'] = null;
            } elseif (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
                return $this->badRequest('Accent color must be a valid 6-digit hex value (e.g. #336699).');
            } else {
                $data['profile_accent_color'] = strtolower($accent);
            }
        }

        if (array_key_exists('timezone', $payload)) {
            $timezone = trim((string)$payload['timezone']);
            if ($timezone !== '' && !Timezones::isValid($timezone)) {
                return $this->badRequest('Timezone is not recognized.');
            }
            $data['timezone'] = $timezone !== '' ? $timezone : 'UTC';
        }

        if (array_key_exists('profile_layout', $payload)) {
            $layout = strtolower(trim((string)$payload['profile_layout']));
            $allowedLayouts = ['classic', 'spotlight', 'magazine'];
            if (!in_array($layout, $allowedLayouts, true)) {
                $layout = 'classic';
            }
            $data['profile_layout'] = $layout;
        }

        if (array_key_exists('locale', $payload)) {
            $localeInput = strtolower(trim((string)$payload['locale']));
            if ($localeInput !== '' && !$this->app->translator()->hasLocale($localeInput)) {
                return $this->badRequest('Language is not supported.');
            }
            $data['locale'] = $localeInput === '' ? null : $localeInput;
        }

        $booleanFields = [...ProfileSettings::ALERTS, ...ProfileSettings::PRIVACY];
        foreach ($booleanFields as $field) {
            if (array_key_exists($field, $payload)) {
                $data[$field] = (bool)$payload[$field];
            }
        }

        $this->users->updateProfile($userId, $data);
        $this->app->audit()->log($userId, 'api.profile.update', [
            'fields' => array_keys($data),
        ]);

        $fresh = $this->users->findById($userId);
        if (!$fresh) {
            return $this->serverError('Profile updated but could not be reloaded.');
        }

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function uploadProfileImage(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        $upload = $this->handleImageUpload($request->file('profile_image'), 'users');
        if (!$upload['ok']) {
            return $this->badRequest($upload['message'] ?? 'Profile image upload failed.');
        }
        if (empty($upload['path'])) {
            return $this->badRequest('Profile image file is required.');
        }

        $payload = $this->baseProfileUpdateData($user);
        $payload['profile_image_path'] = $upload['path'];

        $this->users->updateProfile($userId, $payload);
        $previous = $user['profile_image_path'] ?? null;
        if ($previous && $previous !== $upload['path']) {
            $this->removeUpload($previous);
        }

        $fresh = $this->users->findById($userId);
        if (!$fresh) {
            return $this->serverError('Profile image updated but could not be reloaded.');
        }

        $this->app->audit()->log($userId, 'api.profile.update_image', [
            'path' => $upload['path'],
        ]);

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function deleteProfileImage(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        $previous = $user['profile_image_path'] ?? null;
        if (!$previous) {
            return $this->json($this->formatSelfResponse($user));
        }

        $payload = $this->baseProfileUpdateData($user);
        $payload['profile_image_path'] = null;
        $this->users->updateProfile($userId, $payload);
        $this->removeUpload($previous);

        $fresh = $this->users->findById($userId);
        if (!$fresh) {
            return $this->serverError('Profile image removed but could not be reloaded.');
        }

        $this->app->audit()->log($userId, 'api.profile.delete_image', [
            'previous_path' => $previous,
        ]);

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function uploadProfileCover(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        $upload = $this->handleImageUpload($request->file('cover_image'), 'users');
        if (!$upload['ok']) {
            return $this->badRequest($upload['message'] ?? 'Cover image upload failed.');
        }
        if (empty($upload['path'])) {
            return $this->badRequest('Cover image file is required.');
        }

        $payload = $this->baseProfileUpdateData($user);
        $payload['profile_cover_path'] = $upload['path'];

        $this->users->updateProfile($userId, $payload);
        $previous = $user['profile_cover_path'] ?? null;
        if ($previous && $previous !== $upload['path']) {
            $this->removeUpload($previous);
        }

        $fresh = $this->users->findById($userId);
        if (!$fresh) {
            return $this->serverError('Cover image updated but could not be reloaded.');
        }

        $this->app->audit()->log($userId, 'api.profile.update_cover', [
            'path' => $upload['path'],
        ]);

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function deleteProfileCover(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        $previous = $user['profile_cover_path'] ?? null;
        if (!$previous) {
            return $this->json($this->formatSelfResponse($user));
        }

        $payload = $this->baseProfileUpdateData($user);
        $payload['profile_cover_path'] = null;
        $this->users->updateProfile($userId, $payload);
        $this->removeUpload($previous);

        $fresh = $this->users->findById($userId);
        if (!$fresh) {
            return $this->serverError('Cover image removed but could not be reloaded.');
        }

        $this->app->audit()->log($userId, 'api.profile.delete_cover', [
            'previous_path' => $previous,
        ]);

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function profile(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $username = strtolower($params['username'] ?? '');
        if ($username === '') {
            return $this->notFound();
        }

        $user = $this->users->findByUsername($username);
        if (!$user || !(bool)$user['is_active']) {
            return $this->notFound();
        }

        $viewer = $this->users->findById((int)$auth['user']['id']);
        if (!$viewer) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        $isSelf = (int)$viewer['id'] === (int)$user['id'];
        $isFollowing = !$isSelf && $this->users->isFollowing((int)$viewer['id'], (int)$user['id']);
        $hasPendingRequest = !$isSelf && !$isFollowing
            ? $this->users->hasFollowRequest((int)$viewer['id'], (int)$user['id'])
            : false;

        $stats = (new ProfileConnections($this->app->db()))->counts($user, (int)$viewer['id']);

        $visible = $this->posts->listByUser((int)$user['id'], viewerId: (int)$viewer['id']);
        $stats['posts'] = (int)($visible[0]['profile_post_count'] ?? 0);
        $recentPosts = $this->formatProfilePosts($visible, $viewer);

        if (!$isSelf) {
            $this->stats->recordProfileView((int)$user['id'], (int)$viewer['id']);
        }

        return $this->json([
            'user' => Formatter::user($user),
            'relationship' => [
                'is_self' => $isSelf,
                'is_following' => $isFollowing,
                'has_pending_request' => $hasPendingRequest,
                'requires_follow_request' => (bool)$user['require_follow_request'],
            ],
            'stats' => $stats,
            'recent_posts' => $recentPosts,
            'available_reactions' => Reactions::all(),
        ]);
    }

    public function follow(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $username = strtolower($params['username'] ?? '');
        if ($username === '') {
            return $this->notFound();
        }

        $target = $this->users->findByUsername($username);
        if (!$target || empty($target['is_active'])) {
            return $this->notFound();
        }

        $viewer = $auth['user'];
        $viewerId = (int)$viewer['id'];
        $targetId = (int)$target['id'];

        if ($viewerId === $targetId) {
            return $this->badRequest('You cannot follow yourself.');
        }

        if ($this->users->hasBlockBetween($viewerId, $targetId)) {
            return $this->forbidden('You cannot follow this user while a block is active.');
        }

        $isFollowing = $this->users->isFollowing($viewerId, $targetId);
        $hasPendingRequest = $this->users->hasFollowRequest($viewerId, $targetId);

        $state = 'following';
        if ($isFollowing) {
            $state = 'following';
        } elseif (!empty($target['require_follow_request'])) {
            if (!$hasPendingRequest) {
                $this->users->createFollowRequest($viewerId, $targetId);
                $this->app->audit()->log($viewerId, 'api.user.follow_request', [
                    'target_user_id' => $targetId,
                ]);
            }
            $state = 'requested';
        } else {
            $this->users->followUser($viewerId, $targetId);
            $this->app->audit()->log($viewerId, 'api.user.follow', [
                'target_user_id' => $targetId,
            ]);
        }

        $isFollowing = $this->users->isFollowing($viewerId, $targetId);
        $hasPendingRequest = $this->users->hasFollowRequest($viewerId, $targetId);

        return $this->json([
            'user' => Formatter::user($target),
            'relationship' => [
                'is_self' => false,
                'is_following' => $isFollowing,
                'has_pending_request' => $hasPendingRequest,
                'requires_follow_request' => (bool)$target['require_follow_request'],
                'state' => $state,
            ],
            'stats' => (new ProfileConnections($this->app->db()))->counts($target, $viewerId),
        ], $state === 'following' ? 200 : 202);
    }

    public function unfollow(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $username = strtolower($params['username'] ?? '');
        if ($username === '') {
            return $this->notFound();
        }

        $target = $this->users->findByUsername($username);
        if (!$target || empty($target['is_active'])) {
            return $this->notFound();
        }

        $viewer = $auth['user'];
        $viewerId = (int)$viewer['id'];
        $targetId = (int)$target['id'];

        if ($viewerId === $targetId) {
            return $this->badRequest('You cannot unfollow yourself.');
        }

        $state = 'not_following';
        if ($this->users->hasFollowRequest($viewerId, $targetId)) {
            $this->users->deleteFollowRequest($viewerId, $targetId);
            $this->app->audit()->log($viewerId, 'api.user.follow_request_cancel', [
                'target_user_id' => $targetId,
            ]);
            $state = 'request_cancelled';
        } elseif ($this->users->isFollowing($viewerId, $targetId)) {
            $this->users->unfollowUser($viewerId, $targetId);
            $this->app->audit()->log($viewerId, 'api.user.unfollow', [
                'target_user_id' => $targetId,
            ]);
            $state = 'unfollowed';
        }

        return $this->json([
            'user' => Formatter::user($target),
            'relationship' => [
                'is_self' => false,
                'is_following' => $this->users->isFollowing($viewerId, $targetId),
                'has_pending_request' => $this->users->hasFollowRequest($viewerId, $targetId),
                'requires_follow_request' => (bool)$target['require_follow_request'],
                'state' => $state,
            ],
            'stats' => (new ProfileConnections($this->app->db()))->counts($target, $viewerId),
        ]);
    }

    public function blockUser(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $username = strtolower($params['username'] ?? '');
        if ($username === '') {
            return $this->notFound('User not found.');
        }

        $target = $this->users->findByUsername($username);
        if (!$target || empty($target['is_active'])) {
            return $this->notFound('User not found.');
        }

        $authId = (int)$auth['user']['id'];
        $targetId = (int)$target['id'];
        if ($authId === $targetId) {
            return $this->badRequest('You cannot block yourself.');
        }

        $alreadyBlocked = $this->users->isBlocking($authId, $targetId);
        $this->users->blockUser($authId, $targetId);
        if (!$alreadyBlocked) {
            $this->app->audit()->log($authId, 'api.user.block', [
                'target_user_id' => $targetId,
            ]);
        }

        $fresh = $this->users->findById($authId);
        if (!$fresh) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function unblockUser(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $username = strtolower($params['username'] ?? '');
        if ($username === '') {
            return $this->notFound('User not found.');
        }

        $target = $this->users->findByUsername($username);
        if (!$target || empty($target['is_active'])) {
            return $this->notFound('User not found.');
        }

        $authId = (int)$auth['user']['id'];
        $targetId = (int)$target['id'];
        if ($authId === $targetId) {
            return $this->badRequest('You cannot unblock yourself.');
        }

        if ($this->users->isBlocking($authId, $targetId)) {
            $this->users->unblockUser($authId, $targetId);
            $this->app->audit()->log($authId, 'api.user.unblock', [
                'target_user_id' => $targetId,
            ]);
        }

        $fresh = $this->users->findById($authId);
        if (!$fresh) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function blockSpace(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound('Space not found.');
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound('Space not found.');
        }

        $authId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if (!$this->spaces->userHasBlockedSpace($authId, $spaceId)) {
            $this->spaces->blockSpace($authId, $spaceId);
            $this->app->audit()->log($authId, 'api.space.block', [
                'space_id' => $spaceId,
            ]);
        }

        $fresh = $this->users->findById($authId);
        if (!$fresh) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function unblockSpace(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower($params['slug'] ?? '');
        if ($slug === '') {
            return $this->notFound('Space not found.');
        }

        $space = $this->spaces->findBySlug($slug);
        if (!$space) {
            return $this->notFound('Space not found.');
        }

        $authId = (int)$auth['user']['id'];
        $spaceId = (int)$space['id'];
        if ($this->spaces->userHasBlockedSpace($authId, $spaceId)) {
            $this->spaces->unblockSpace($authId, $spaceId);
            $this->app->audit()->log($authId, 'api.space.unblock', [
                'space_id' => $spaceId,
            ]);
        }

        $fresh = $this->users->findById($authId);
        if (!$fresh) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        return $this->json($this->formatSelfResponse($fresh));
    }

    public function updatePassword(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $currentPassword = (string)($payload['current_password'] ?? '');
        $newPassword = (string)($payload['new_password'] ?? '');
        $confirmPassword = (string)($payload['confirm_password'] ?? $newPassword);

        if ($newPassword === '' || $newPassword !== $confirmPassword || strlen($newPassword) < 12) {
            return $this->badRequest('New password must match confirmation and contain at least 12 characters.');
        }

        $userId = (int)$auth['user']['id'];
        $user = $this->users->findById($userId);
        if (!$user) {
            return $this->serverError('Authenticated account no longer exists.');
        }

        if (!password_verify($currentPassword, (string)($user['password_hash'] ?? ''))) {
            return $this->badRequest('Current password is incorrect.');
        }

        $hash = $this->app->passwords()->hash($newPassword);
        $this->users->updatePassword($userId, $hash);
        $this->app->audit()->log($userId, 'api.profile.update_password', []);

        $fresh = $this->users->findById($userId);
        if (!$fresh) {
            return $this->serverError('Password updated but user could not be reloaded.');
        }

        return $this->json($this->formatSelfResponse($fresh));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formatProfilePosts(array $accessible, array $viewer): array
    {
        $postIds = array_map(static fn ($row) => (int)$row['id'], $accessible);
        $mediaByPost = !empty($postIds) ? $this->media->listForPosts($postIds) : [];
        $reactionSummaries = !empty($postIds) ? $this->posts->getReactionSummaries($postIds) : [];
        $viewerReactions = !empty($postIds) ? $this->posts->getUserReactions($postIds, (int)$viewer['id']) : [];
        $filtered = array_map(function ($row) use ($mediaByPost, $reactionSummaries, $viewerReactions) {
            $postId = (int)$row['id'];
            if (!empty($mediaByPost[$postId])) {
                $row['media'] = $mediaByPost[$postId];
            }
            $payload = Formatter::post($row);
            $payload['reactions'] = $reactionSummaries[$postId] ?? ['total' => 0, 'breakdown' => []];
            $payload['viewer_reaction'] = $viewerReactions[$postId] ?? null;
            return $payload;
        }, $accessible);

        return array_slice($filtered, 0, 20);
    }
}
