<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\NotificationRepository;

final class NotificationController extends ApiController
{
    private NotificationRepository $notifications;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->notifications = new NotificationRepository($this->app->db());
    }

    public function summary(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'notifications:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        $counts = $this->notifications->unreadCounts($userId);

        $include = array_filter(array_map('trim', explode(',', (string)$request->query('include', ''))));
        $details = [];
        foreach ($include as $segment) {
            switch ($segment) {
                case 'chats':
                    $details['chats'] = $this->notifications->listUnreadChats($userId);
                    break;
                case 'spaces':
                    $details['spaces'] = $this->notifications->listUnreadSpacePosts($userId);
                    break;
                case 'followers':
                    $details['followers'] = $this->notifications->listNewFollowers($userId, 20);
                    break;
                case 'followed_users':
                    $details['followed_users'] = $this->notifications->listUnreadFollowedUsers($userId);
                    break;
                case 'comments':
                    $details['comments'] = $this->notifications->listUnreadComments($userId);
                    break;
                case 'reactions':
                    $details['reactions'] = $this->notifications->listUnreadReactions($userId, 50);
                    break;
                case 'mentions':
                    $details['mentions'] = $this->notifications->listUnreadMentions($userId, 50);
                    break;
                case 'newsletters':
                    $details['newsletters'] = $this->notifications->listUnreadNewsletters($userId);
                    break;
            }
        }

        $response = [
            'counts' => $counts,
        ];

        if (!empty($details)) {
            $response['details'] = $details;
        }

        return $this->json($response);
    }

    public function counts(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'notifications:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        $counts = $this->notifications->unreadCounts($userId);

        $payload = ['counts' => $counts];
        if ($request->query('connect') === '1' && $this->guard()->tokenHasAbility($auth['token'], 'chats:read')) {
            $payload['ticket'] = \RedeLivre\Live\LiveUpdates::ticket($userId, $this->app->config('live', []));
        }
        return $this->json($payload)->header('Cache-Control', 'private, no-store');
    }

    public function markAllRead(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'notifications:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $userId = (int)$auth['user']['id'];
        try {
            $this->notifications->markAllAsRead($userId);
        } catch (\Throwable $exception) {
            return $this->serverError('Unable to mark notifications as read.');
        }

        return $this->json([
            'marked' => true,
        ]);
    }
}
