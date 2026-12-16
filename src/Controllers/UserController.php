<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\StatsRepository;
use RedeLivre\Support\Reactions;
use RedeLivre\Models\ProfileConnections;

final class UserController extends Controller
{
    private UserRepository $users;
    private PostRepository $posts;
    private PostMediaRepository $media;
    private SpaceRepository $spaces;
    private NotificationRepository $notifications;
    private StatsRepository $stats;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->users = new UserRepository($this->app->db());
        $this->posts = new PostRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
        $this->notifications = new NotificationRepository($this->app->db());
        $this->stats = new StatsRepository($this->app->db());
    }

    public function show(Request $request, array $params): Response
    {
        $username = strtolower($params['username'] ?? '');
        $user = $this->users->findByUsername($username);
        if (!$user) {
            return $this->view('errors/404', ['requestedPath' => '/users/' . $username], 404);
        }

        $authUser = $this->app->auth()->user();
        $authUserId = $authUser ? (int)$authUser['id'] : null;
        if ($authUserId === null || $authUserId !== (int)$user['id']) {
            $this->stats->recordProfileView((int)$user['id'], $authUserId);
        }
        $currentPage = max(1, min(1000000, (int)$request->query('page', 1)));
        $pageSize = 20;
        $posts = $this->posts->listByUser((int)$user['id'], $pageSize, $authUserId, ($currentPage - 1) * $pageSize);
        if (!$posts && $currentPage > 1) {
            return $this->redirect('/users/' . rawurlencode($user['username']) . '#recent-posts');
        }
        $postIds = array_map(static fn ($post) => (int)$post['id'], $posts);
        $reactionSummaries = $this->posts->getReactionSummaries($postIds);
        $userReactions = $authUser ? $this->posts->getUserReactions($postIds, (int)$authUser['id']) : [];
        $mediaAttachments = $this->media->listForPosts($postIds);
        $isSelf = $authUser && (int)$authUser['id'] === (int)$user['id'];
        $isFollowing = !$isSelf && $authUser ? $this->users->isFollowing((int)$authUser['id'], (int)$user['id']) : false;
        $counts = (new ProfileConnections($this->app->db()))->counts($user, $authUserId);
        $requiresFollowRequest = !empty($user['require_follow_request']);
        $hasPendingRequest = false;
        if ($authUser && !$isSelf) {
            $hasPendingRequest = $this->users->hasFollowRequest((int)$authUser['id'], (int)$user['id']);
        }

        if ($authUser && !$isSelf && !empty($posts)) {
            $latestId = null;
            foreach ($posts as $postRow) {
                $latestId = max($latestId ?? 0, (int)$postRow['id']);
            }
            if ($latestId !== null) {
                $this->notifications->recordUserPostRead((int)$user['id'], (int)$authUser['id'], $latestId);
            }
        }

        return $this->view('users/show', [
            'profile' => $user,
            'posts' => $posts,
            'reactionSummaries' => $reactionSummaries,
            'userReactions' => $userReactions,
            'mediaAttachments' => $mediaAttachments,
            'currentPage' => $currentPage,
            'pageCount' => (int)ceil(($posts[0]['profile_post_count'] ?? 0) / $pageSize),
            'boostCounts' => $this->posts->getBoostCounts($postIds),
            'userBoosts' => $authUserId ? $this->posts->getUserBoostMap($postIds, $authUserId) : [],
            'availableReactions' => Reactions::all(),
            'authUser' => $authUser,
            'isSelf' => $isSelf,
            'isFollowingProfile' => $isFollowing,
            'requiresFollowRequest' => $requiresFollowRequest,
            'hasPendingFollowRequest' => $hasPendingRequest,
            'followerCount' => $counts['followers'],
            'followingCount' => $counts['following'],
            'followedSpaceCount' => $counts['spaces_followed'],
        ]);
    }

    public function follow(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to follow people.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/users/' . ($params['username'] ?? ''));
        }

        $targetUsername = strtolower($params['username'] ?? '');
        $target = $this->users->findByUsername($targetUsername);
        if (!$target) {
            $this->app->session()->flash('error', 'User not found.');
            return $this->redirect('/users/' . $targetUsername);
        }

        $authUser = $this->app->auth()->user();
        if ($authUser && (int)$authUser['id'] === (int)$target['id']) {
            $this->app->session()->flash('error', 'You cannot follow yourself.');
            return $this->redirect('/users/' . $targetUsername);
        }

        $returnPath = (string)$request->input('return_to', '/users/' . $targetUsername);
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/users/' . $targetUsername;
        }

        $authId = $this->app->auth()->id();
        $targetId = (int)$target['id'];

        if ($this->users->hasBlockBetween($authId, $targetId)) {
            $this->app->session()->flash('error', 'You cannot follow this user while a block is active.');
            return $this->redirect($returnPath);
        }

        if (!empty($target['require_follow_request']) && !$this->users->isFollowing($authId, $targetId)) {
            if ($this->users->hasFollowRequest($authId, $targetId)) {
                $this->app->session()->flash('success', 'Follow request already pending approval.');
            } else {
                $this->users->createFollowRequest($authId, $targetId);
                $this->app->audit()->log($authId, 'user.follow_request', ['target_user_id' => $targetId]);
                $this->app->session()->flash('success', 'Follow request sent. You will be notified if it is approved.');
            }
            return $this->redirect($returnPath);
        }

        if (!$this->users->isFollowing($authId, $targetId)) {
            $this->users->followUser($authId, $targetId);
            $this->app->audit()->log($authId, 'user.follow', ['target_user_id' => $targetId]);
        }
        $this->app->session()->flash('success', 'You are now following ' . ($target['display_name'] ?? $target['username']) . '.');
        return $this->redirect($returnPath);
    }

    public function unfollow(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage follows.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/users/' . ($params['username'] ?? ''));
        }

        $targetUsername = strtolower($params['username'] ?? '');
        $target = $this->users->findByUsername($targetUsername);
        if ($target) {
            $authId = $this->app->auth()->id();
            $targetId = (int)$target['id'];
            if ($this->users->hasFollowRequest($authId, $targetId)) {
                $this->users->deleteFollowRequest($authId, $targetId);
                $this->app->audit()->log($authId, 'user.follow_request_cancel', ['target_user_id' => $targetId]);
                $this->app->session()->flash('success', 'Follow request cancelled.');
            } elseif ($this->users->isFollowing($authId, $targetId)) {
                $this->users->unfollowUser($authId, $targetId);
                $this->app->audit()->log($authId, 'user.unfollow', ['target_user_id' => $targetId]);
                $this->app->session()->flash('success', 'Follow removed.');
            }
        }

        $returnPath = (string)$request->input('return_to', '/users/' . $targetUsername);
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/users/' . $targetUsername;
        }
        return $this->redirect($returnPath);
    }

    public function block(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in as an administrator to moderate accounts.');
            return $this->redirect('/login');
        }

        $authUser = $this->app->auth()->user();
        if (empty($authUser['is_admin'])) {
            $this->app->session()->flash('error', 'Only administrators can block users.');
            return $this->redirect('/users/' . ($params['username'] ?? ''));
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/users/' . ($params['username'] ?? ''));
        }

        $targetUsername = strtolower($params['username'] ?? '');
        $target = $this->users->findByUsername($targetUsername);
        if (!$target) {
            $this->app->session()->flash('error', 'User not found.');
            return $this->redirect('/users/' . $targetUsername);
        }

        $path = '/users/' . rawurlencode($target['username']);
        $action = $request->input('action');
        $confirm = $request->input('confirm');
        $reason = $request->input('reason', '');
        if (!in_array($action, ['block', 'unblock'], true) || $confirm !== $target['username']
            || !is_string($reason) || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 255
            || !$this->users->setBlocked((int)$authUser['id'], (int)$target['id'], $confirm,
                $action === 'block', trim($reason) === '' ? null : trim($reason))) {
            $this->app->session()->flash('error', __('member.access_failed'));
            return $this->redirect($path);
        }
        $this->app->audit()->log((int)$authUser['id'], 'user.' . $action, ['target_user_id' => (int)$target['id']]);
        $this->app->session()->flash('success', __('member.access_' . $action));
        return $this->redirect($path);
    }

    public function acceptFollowRequest(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage follow requests.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/notifications');
        }

        $requestId = (int)($params['id'] ?? 0);
        $authUser = $this->app->auth()->user();
        $returnPath = (string)$request->input('return_to', '/notifications');
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/notifications';
        }

        if ($requestId <= 0) {
            $this->app->session()->flash('error', 'Invalid follow request.');
            return $this->redirect($returnPath);
        }

        $followRequest = $this->users->findFollowRequestById($requestId);
        if (!$followRequest || (int)$followRequest['target_user_id'] !== (int)$authUser['id']) {
            $this->app->session()->flash('error', 'Follow request not found.');
            return $this->redirect($returnPath);
        }

        $requesterId = (int)$followRequest['requester_id'];
        $targetId = (int)$followRequest['target_user_id'];
        $this->users->followUser($requesterId, $targetId);
        $this->users->deleteFollowRequest($requesterId, $targetId);

        $this->app->audit()->log((int)$authUser['id'], 'user.follow_request_accept', [
            'target_user_id' => $targetId,
            'requester_user_id' => $requesterId,
        ]);

        $this->app->session()->flash('success', 'Follow request approved.');
        return $this->redirect($returnPath);
    }

    public function declineFollowRequest(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage follow requests.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/notifications');
        }

        $requestId = (int)($params['id'] ?? 0);
        $authUser = $this->app->auth()->user();
        $returnPath = (string)$request->input('return_to', '/notifications');
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/notifications';
        }

        if ($requestId <= 0) {
            $this->app->session()->flash('error', 'Invalid follow request.');
            return $this->redirect($returnPath);
        }

        $followRequest = $this->users->findFollowRequestById($requestId);
        if (!$followRequest || (int)$followRequest['target_user_id'] !== (int)$authUser['id']) {
            $this->app->session()->flash('error', 'Follow request not found.');
            return $this->redirect($returnPath);
        }

        $requesterId = (int)$followRequest['requester_id'];
        $targetId = (int)$followRequest['target_user_id'];
        $this->users->deleteFollowRequest($requesterId, $targetId);

        $this->app->audit()->log((int)$authUser['id'], 'user.follow_request_decline', [
            'target_user_id' => $targetId,
            'requester_user_id' => $requesterId,
        ]);

        $this->app->session()->flash('success', 'Follow request declined.');
        return $this->redirect($returnPath);
    }
}
