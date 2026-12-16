<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\NotificationInbox;

final class NotificationController extends Controller
{
    private NotificationRepository $notifications;
    private UserRepository $users;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->notifications = new NotificationRepository($this->app->db());
        $this->users = new UserRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to view notifications.');
            return $this->redirect('/login');
        }

        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        $counts = $this->notifications->unreadCounts($userId);
        $inbox = new NotificationInbox($this->notifications, $this->users);
        return $this->view('notifications/index', [
            'authUser' => $authUser,
            'counts' => $counts,
            'groups' => $inbox->groups($userId, $counts),
            'title' => __t('notifications.title', 'Notifications'),
            '_layout' => $request->query('fragment') === '1' ? 'layouts/fragment' : 'layouts/main',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function counts(Request $request): Response
    {
        if (!$this->app->auth()->check()) {
            return Response::json([], 401);
        }
        $id = (int)$this->app->auth()->id();
        $payload = ['counts' => $this->notifications->unreadCounts($id)];
        if ($request->query('connect') === '1') {
            $settings = $this->app->config('live', []);
            $payload['ticket'] = \RedeLivre\Live\LiveUpdates::ticket($id, $settings);
            $payload['url'] = $settings['url'] ?? '/ws';
        }
        return Response::json($payload)->header('Cache-Control', 'private, no-store');
    }

    public function markAllRead(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage notifications.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/notifications');
        }

        $userId = (int)$this->app->auth()->id();
        try {
            $this->notifications->markAllAsRead($userId);
            $this->app->session()->flash('success', 'All notifications marked as read.');
        } catch (\Throwable $exception) {
            error_log('[NotificationController] Failed to mark notifications as read: ' . $exception->getMessage());
            $this->app->session()->flash('error', 'Could not mark notifications as read. Please try again.');
        }

        return $this->redirect('/notifications');
    }

    public function markItem(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage notifications.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/notifications');
        }

        $type = strtolower((string)$request->input('type', ''));
        $returnTo = (string)$request->input('return_to', '/notifications');
        if ($returnTo === '' || !str_starts_with($returnTo, '/')) {
            $returnTo = '/notifications';
        }

        $userId = (int)$this->app->auth()->id();
        $handled = false;
        $message = 'Notification updated.';

        try {
            switch ($type) {
                case 'chat':
                    $chatId = (int)$request->input('chat_id', 0);
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($chatId > 0 && $cursor > 0) {
                        $this->notifications->recordChatRead($chatId, $userId, $cursor, true);
                        $handled = true;
                        $message = 'Chat marked as read.';
                    }
                    break;
                case 'space':
                    $spaceId = (int)$request->input('space_id', 0);
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($spaceId > 0 && $cursor > 0) {
                        $this->notifications->recordSpaceRead($spaceId, $userId, $cursor, true);
                        $handled = true;
                        $message = 'Space notifications cleared.';
                    }
                    break;
                case 'newsletter':
                    $newsletterId = (int)$request->input('newsletter_id', 0);
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($newsletterId > 0 && $cursor > 0) {
                        $this->notifications->recordNewsletterRead($newsletterId, $userId, $cursor, true);
                        $handled = true;
                        $message = 'Newsletter notifications cleared.';
                    }
                    break;
                case 'followed_user':
                    $authorId = (int)$request->input('author_id', 0);
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($authorId > 0 && $cursor > 0) {
                        $this->notifications->recordUserPostRead($authorId, $userId, $cursor, true);
                        $handled = true;
                        $message = 'Updates from that user marked as read.';
                    }
                    break;
                case 'follower':
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($cursor > 0) {
                        $this->notifications->recordFollowerRead($userId, $cursor, true);
                        $handled = true;
                        $message = 'Follower notification dismissed.';
                    }
                    break;
                case 'comment':
                    $postId = (int)$request->input('post_id', 0);
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($postId > 0 && $cursor > 0) {
                        $this->notifications->recordCommentRead($postId, $userId, $cursor, true);
                        $handled = true;
                        $message = 'Comment notifications cleared.';
                    }
                    break;
                case 'reaction':
                    $cursor = (int)$request->input('cursor_id', 0);
                    if ($cursor > 0) {
                        $this->notifications->recordReactionsRead($userId, $cursor, true);
                        $handled = true;
                        $message = 'Reaction dismissed.';
                    }
                    break;
                case 'mention':
                    $mentionId = (int)$request->input('mention_id', 0);
                    if ($mentionId > 0) {
                        $this->notifications->recordMentionsRead($userId, $mentionId, true);
                        $handled = true;
                        $message = 'Mention dismissed.';
                    }
                    break;
                default:
                    $handled = false;
                    break;
            }
        } catch (\Throwable $exception) {
            $handled = false;
            error_log('[NotificationController] Failed to mark notification item: ' . $exception->getMessage() . ' type=' . $type . ' user_id=' . $userId);
        }

        if ($handled) {
            $this->app->session()->flash('success', $message);
        } else {
            $this->app->session()->flash('error', 'Unable to update that notification. Please try again.');
        }

        return $this->redirect($returnTo);
    }

    public function snippet(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            return Response::make('<a class="nav-link nav-link-notification" href="/login" target="_parent">🔔</a>', 200)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        $authUser = $this->app->auth()->user();
        $counts = $this->notifications->unreadCounts((int)$authUser['id']);

        $response = $this->view('notifications/snippet', [
            '_layout' => 'layouts/snippet',
            'counts' => $counts,
            'refreshInterval' => 7,
        ]);
        return $response->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }
}
