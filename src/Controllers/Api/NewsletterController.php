<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\NewsletterInbox;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Support\Api\Formatter;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Text;

final class NewsletterController extends ApiController
{
    private NewsletterRepository $newsletters;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->newsletters = new NewsletterRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        $auth = $this->authenticateOptional($request, 'newsletters:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $viewerId = isset($auth['user']) ? (int)$auth['user']['id'] : null;
        $limit = (int)$request->query('limit', 25);
        $limit = max(5, min(50, $limit));
        $records = $this->newsletters->listPublic($limit, $viewerId);
        $ownedPayload = [];
        if ($viewerId !== null) {
            $owned = $this->newsletters->listOwned($viewerId);
            $ownedPayload = array_map(function (array $row) {
                $row['can_manage'] = true;
                return Formatter::newsletter($row);
            }, $owned);
        }
        $payload = array_map(function (array $row) use ($auth) {
            $row['can_manage'] = isset($auth['user']) && (int)$row['owner_id'] === (int)$auth['user']['id'];
            return Formatter::newsletter($row);
        }, $records);

        return $this->json([
            'data' => $payload,
            'owned' => $ownedPayload,
            'meta' => [
                'limit' => $limit,
                'count' => count($payload),
            ],
        ]);
    }

    public function create(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $title = trim((string)($payload['title'] ?? ''));
        $slugInput = trim((string)($payload['slug'] ?? ''));
        $description = trim((string)($payload['description'] ?? ''));
        $about = trim((string)($payload['about'] ?? ''));
        $visibility = strtolower((string)($payload['visibility'] ?? 'public'));

        if ($title === '' || mb_strlen($title) > 180) {
            return $this->badRequest('Title is required and limited to 180 characters.');
        }

        if ($description !== '' && mb_strlen($description) > 500) {
            return $this->badRequest('Description is limited to 500 characters.');
        }

        if ($about !== '' && mb_strlen($about) > 5000) {
            return $this->badRequest('About content is limited to 5000 characters.');
        }

        if (!in_array($visibility, ['public', 'private'], true)) {
            $visibility = 'public';
        }

        $slug = $slugInput !== '' ? Text::slugify($slugInput) : Text::slugify($title);
        if ($slug === '') {
            return $this->badRequest('Unable to derive a slug from the provided title.');
        }

        $existing = $this->newsletters->findBySlug($slug);
        if ($existing) {
            return $this->badRequest('That newsletter slug is already in use.');
        }

        $newsletter = $this->newsletters->createNewsletter(
            (int)$auth['user']['id'],
            $title,
            $slug,
            $description !== '' ? $description : null,
            $about !== '' ? $about : null,
            $visibility
        );
        $newsletter['can_manage'] = true;

        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter),
        ], 201);
    }

    public function show(Request $request, array $params = []): Response
    {
        $auth = $this->authenticateOptional($request, 'newsletters:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $viewerId = isset($auth['user']) ? (int)$auth['user']['id'] : null;
        $newsletter = $this->newsletters->findBySlug($slug, $viewerId);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ($newsletter['visibility'] !== 'public' && (int)$newsletter['owner_id'] !== $viewerId) {
            return $this->forbidden('You do not have permission to view this newsletter.');
        }

        $includeDrafts = $viewerId !== null && (int)$newsletter['owner_id'] === $viewerId;
        $limit = (int)$request->query('limit', 25);
        $limit = max(5, min(50, $limit));
        $issues = $this->newsletters->listIssues((int)$newsletter['id'], $limit, $includeDrafts);
        $issuePayload = array_map(function (array $issue) use ($newsletter, $includeDrafts) {
            $issue['newsletter_slug'] = $newsletter['slug'];
            if (!$includeDrafts && ($issue['status'] ?? 'published') !== 'published') {
                return null;
            }
            return Formatter::newsletterIssue($issue, false);
        }, $issues);
        $issuePayload = array_values(array_filter($issuePayload));

        $newsletter['can_manage'] = $includeDrafts;
        $statsPayload = null;
        $subscriberPayload = [];
        if ($includeDrafts) {
            $statsPayload = Formatter::newsletterStats($this->newsletters->stats((int)$newsletter['id']));
            $recentSubscribers = $this->newsletters->listSubscribers((int)$newsletter['id'], 25);
            $subscriberPayload = array_map(static function (array $row) {
                return Formatter::newsletterSubscriber($row);
            }, $recentSubscribers);
        }

        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter),
            'issues' => $issuePayload,
            'stats' => $statsPayload,
            'subscribers' => $subscriberPayload,
            'meta' => [
                'limit' => $limit,
                'count' => count($issuePayload),
            ],
        ]);
    }

    public function listIssues(Request $request, array $params = []): Response
    {
        $auth = $this->authenticateOptional($request, 'newsletters:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $viewerId = isset($auth['user']) ? (int)$auth['user']['id'] : null;
        $newsletter = $this->newsletters->findBySlug($slug, $viewerId);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ($newsletter['visibility'] !== 'public' && (int)$newsletter['owner_id'] !== $viewerId) {
            return $this->forbidden('You do not have permission to view this newsletter.');
        }

        $includeDrafts = $viewerId !== null && (int)$newsletter['owner_id'] === $viewerId;
        $limit = (int)$request->query('limit', 25);
        $limit = max(5, min(50, $limit));
        $records = $this->newsletters->listIssues((int)$newsletter['id'], $limit, $includeDrafts);
        $issues = [];
        foreach ($records as $record) {
            if (!$includeDrafts && ($record['status'] ?? 'published') !== 'published') {
                continue;
            }
            $record['newsletter_slug'] = $newsletter['slug'];
            $issues[] = Formatter::newsletterIssue($record, false);
        }

        return $this->json([
            'data' => $issues,
            'meta' => [
                'limit' => $limit,
                'count' => count($issues),
            ],
        ]);
    }

    public function showIssue(Request $request, array $params = []): Response
    {
        $auth = $this->authenticateOptional($request, 'newsletters:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $issueId = trim((string)($params['issue'] ?? ''));
        if ($slug === '' || $issueId === '') {
            return $this->notFound();
        }

        $viewerId = isset($auth['user']) ? (int)$auth['user']['id'] : null;
        $newsletter = $this->newsletters->findBySlug($slug, $viewerId);
        if (!$newsletter) {
            return $this->notFound();
        }

        $isOwner = $viewerId !== null && (int)$newsletter['owner_id'] === $viewerId;
        if ($newsletter['visibility'] !== 'public' && !$isOwner) {
            return $this->notFound();
        }

        $issue = $this->newsletters->findIssueByPublicId((int)$newsletter['id'], $issueId);
        if (!$issue) {
            return $this->notFound();
        }

        if (($issue['status'] ?? 'published') !== 'published' && !$isOwner) {
            return $this->forbidden('Issue not available.');
        }

        $issue['newsletter_slug'] = $newsletter['slug'];
        if ($viewerId && $issue['status'] === 'published' && ($isOwner || !empty($newsletter['is_subscribed']))) {
            (new NotificationRepository($this->app->db()))->recordNewsletterRead(
                (int)$newsletter['id'], $viewerId, (int)$issue['id']
            );
        }
        $payload = Formatter::newsletterIssue($issue, true);

        return $this->json([
            'issue' => $payload,
            'newsletter' => Formatter::newsletter($newsletter + ['can_manage' => $isOwner]),
        ]);
    }

    public function createIssue(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ((int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can publish newsletter issues.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $title = trim((string)($payload['title'] ?? ''));
        $body = trim((string)($payload['body'] ?? ''));
        $status = strtolower((string)($payload['status'] ?? 'published'));
        if ($title === '' || mb_strlen($title) > 200) {
            return $this->badRequest('Issue title is required and limited to 200 characters.');
        }
        if ($body === '' || mb_strlen($body) > 10000) {
            return $this->badRequest('Issue body is required and limited to 10000 characters.');
        }
        if (!in_array($status, ['draft', 'published'], true)) {
            $status = 'published';
        }

        $issue = $this->newsletters->createIssue((int)$newsletter['id'], $title, $body, $status);
        $issue['newsletter_slug'] = $newsletter['slug'];

        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter + ['can_manage' => true]),
            'issue' => Formatter::newsletterIssue($issue, true),
        ], 201);
    }

    public function updateIssue(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $issueId = trim((string)($params['issue'] ?? ''));
        if ($slug === '' || $issueId === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ((int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can update newsletter issues.');
        }

        $issue = $this->newsletters->findIssueByPublicId((int)$newsletter['id'], $issueId);
        if (!$issue) {
            return $this->notFound();
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $updates = [];
        $title = array_key_exists('title', $payload) ? trim((string)$payload['title']) : null;
        $body = array_key_exists('body', $payload) ? trim((string)$payload['body']) : null;
        $status = array_key_exists('status', $payload) ? strtolower((string)$payload['status']) : null;

        if ($title !== null) {
            if ($title === '' || mb_strlen($title) > 200) {
                return $this->badRequest('Issue title is required and limited to 200 characters.');
            }
            $updates['title'] = $title;
        }

        if ($body !== null) {
            if ($body === '' || mb_strlen($body) > 10000) {
                return $this->badRequest('Issue body is required and limited to 10000 characters.');
            }
            $updates['body'] = $body;
            $updates['excerpt'] = Markdown::excerpt($body, 360) ?: null;
        }

        if ($status !== null && !in_array($status, ['draft', 'published'], true)) {
            $status = null;
        }

        $currentStatus = $issue['status'] ?? 'published';
        $targetStatus = $status ?? $currentStatus;
        if ($currentStatus === 'published' && $targetStatus === 'draft') {
            return $this->badRequest('Published issues cannot be reverted to draft.');
        }

        if ($targetStatus !== $currentStatus) {
            $updates['status'] = $targetStatus;
        }

        if ($targetStatus === 'published' && $currentStatus !== 'published') {
            $publishedAt = DateTimes::storageString(DateTimes::nowUtc());
            $updates['published_at'] = $publishedAt;
            $this->newsletters->updateNewsletter((int)$newsletter['id'], [
                'last_published_at' => $publishedAt,
            ]);
        }

        if (!empty($updates)) {
            $this->newsletters->updateIssue((int)$issue['id'], $updates);
        }

        $fresh = $this->newsletters->findIssueByPublicId((int)$newsletter['id'], $issueId);
        if (!$fresh) {
            return $this->serverError('Unable to refresh issue.');
        }

        $fresh['newsletter_slug'] = $newsletter['slug'];

        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter + ['can_manage' => true]),
            'issue' => Formatter::newsletterIssue($fresh, true),
        ]);
    }

    public function subscribe(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ($newsletter['visibility'] !== 'public' && (int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Cannot follow this newsletter.');
        }

        $this->newsletters->subscribe((int)$newsletter['id'], (int)$auth['user']['id']);
        $fresh = $this->newsletters->findById((int)$newsletter['id'], (int)$auth['user']['id']);
        if ($fresh) {
            $fresh['can_manage'] = (int)$fresh['owner_id'] === (int)$auth['user']['id'];
        }

        return $this->json([
            'newsletter' => Formatter::newsletter($fresh ?? $newsletter),
            'subscribed' => true,
        ]);
    }

    public function unsubscribe(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        $this->newsletters->unsubscribe((int)$newsletter['id'], (int)$auth['user']['id']);
        $fresh = $this->newsletters->findById((int)$newsletter['id'], (int)$auth['user']['id']);
        if ($fresh) {
            $fresh['can_manage'] = (int)$fresh['owner_id'] === (int)$auth['user']['id'];
        }

        return $this->json([
            'newsletter' => Formatter::newsletter($fresh ?? $newsletter),
            'subscribed' => false,
        ]);
    }

    public function delete(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ((int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can delete this newsletter.');
        }

        $this->newsletters->deleteNewsletter((int)$newsletter['id']);
        $this->app->audit()->log((int)$auth['user']['id'], 'api.newsletter.delete', [
            'newsletter_id' => (int)$newsletter['id'],
        ]);

        return $this->json([
            'deleted' => true,
            'slug' => $newsletter['slug'],
            'message' => __t('newsletters.delete.success', 'Newsletter deleted.'),
        ]);
    }

    public function update(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ((int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can update this newsletter.');
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $updates = [];

        if (array_key_exists('title', $payload)) {
            $title = trim((string)$payload['title']);
            if ($title === '' || mb_strlen($title) > 180) {
                return $this->badRequest('Title is required and limited to 180 characters.');
            }
            if ($title !== $newsletter['title']) {
                $updates['title'] = $title;
            }
        }

        if (array_key_exists('description', $payload)) {
            $description = trim((string)$payload['description']);
            if ($description !== '' && mb_strlen($description) > 500) {
                return $this->badRequest('Description is limited to 500 characters.');
            }
            $target = $description !== '' ? $description : null;
            if ($target !== ($newsletter['description'] ?? null)) {
                $updates['description'] = $target;
            }
        }

        if (array_key_exists('about', $payload)) {
            $about = trim((string)$payload['about']);
            if ($about !== '' && mb_strlen($about) > 5000) {
                return $this->badRequest('About content is limited to 5000 characters.');
            }
            $target = $about !== '' ? $about : null;
            if ($target !== ($newsletter['about'] ?? null)) {
                $updates['about'] = $target;
            }
        }

        if (array_key_exists('visibility', $payload)) {
            $visibility = strtolower((string)$payload['visibility']);
            if (!in_array($visibility, ['public', 'private'], true)) {
                return $this->badRequest('Visibility must be public or private.');
            }
            if ($visibility !== ($newsletter['visibility'] ?? 'public')) {
                $updates['visibility'] = $visibility;
            }
        }

        if (array_key_exists('slug', $payload)) {
            $slugInput = trim((string)$payload['slug']);
            $candidate = Text::slugify($slugInput);
            if ($candidate === '') {
                return $this->badRequest('Unable to derive a slug from the provided value.');
            }
            if ($candidate !== $newsletter['slug']) {
                $existing = $this->newsletters->findBySlug($candidate);
                if ($existing && (int)$existing['id'] !== (int)$newsletter['id']) {
                    return $this->badRequest('That slug is already assigned to another newsletter.');
                }
                $updates['slug'] = $candidate;
            }
        }

        if (!empty($updates)) {
            $this->newsletters->updateNewsletter((int)$newsletter['id'], $updates);
        }

        $fresh = $this->newsletters->findById((int)$newsletter['id'], (int)$auth['user']['id']);
        if (!$fresh) {
            return $this->serverError('Unable to refresh newsletter.');
        }

        $fresh['can_manage'] = true;
        $stats = Formatter::newsletterStats($this->newsletters->stats((int)$fresh['id']));
        $recentSubscribers = $this->newsletters->listSubscribers((int)$fresh['id'], 25);
        $subscriberPayload = array_map(static function (array $row) {
            return Formatter::newsletterSubscriber($row);
        }, $recentSubscribers);

        return $this->json([
            'newsletter' => Formatter::newsletter($fresh),
            'stats' => $stats,
            'subscribers' => $subscriberPayload,
        ]);
    }

    public function adminPanel(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can access this page.');
        }

        $stats = Formatter::newsletterStats($this->newsletters->stats((int)$newsletter['id']));
        $subscribers = array_map(static function (array $row) {
            return Formatter::newsletterSubscriber($row);
        }, $this->newsletters->listSubscribers((int)$newsletter['id'], 50));
        $issues = array_map(static function (array $row) {
            return Formatter::newsletterIssue($row, true);
        }, $this->newsletters->listIssues((int)$newsletter['id'], 25, true));

        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter + ['can_manage' => true]),
            'stats' => $stats,
            'subscribers' => $subscribers,
            'issues' => $issues,
        ]);
    }

    public function stats(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ((int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can view these stats.');
        }

        $stats = Formatter::newsletterStats($this->newsletters->stats((int)$newsletter['id']));
        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter + ['can_manage' => true]),
            'stats' => $stats,
        ]);
    }

    public function subscribers(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->notFound();
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$auth['user']['id']);
        if (!$newsletter) {
            return $this->notFound();
        }

        if ((int)$newsletter['owner_id'] !== (int)$auth['user']['id']) {
            return $this->forbidden('Only the owner can view subscribers.');
        }

        $limit = (int)$request->query('limit', 50);
        $limit = max(1, min(200, $limit));
        $records = $this->newsletters->listSubscribers((int)$newsletter['id'], $limit);
        $subscribers = array_map(static function (array $row) {
            return Formatter::newsletterSubscriber($row);
        }, $records);

        return $this->json([
            'newsletter' => Formatter::newsletter($newsletter + ['can_manage' => true]),
            'subscribers' => $subscribers,
            'meta' => [
                'limit' => $limit,
                'count' => count($subscribers),
            ],
        ]);
    }

    public function subscriptions(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $inbox = new NewsletterInbox($this->app->db());
        $page = $inbox->page((int)$auth['user']['id'], NewsletterInbox::filters($request), (int)$request->query('limit', 25));
        $page['data'] = array_map(static fn(array $row) => Formatter::newsletter($row) + [
            'unread_count' => (int)$row['unread_count'],
            'latest_issue' => $row['latest_issue'] ? Formatter::newsletterIssue($row['latest_issue']) : null,
            'oldest_unread' => $row['oldest_unread'] ?? null,
            'latest_draft' => $row['latest_draft'] ?? null,
        ], $page['data']);
        return $this->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function markRead(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'newsletters:write');
        if ($auth instanceof Response) return $auth;
        $fields = $this->requireJsonBody($request);
        if ($fields instanceof Response) return $fields;
        $issue = $fields['issue'] ?? null;
        $inbox = new NewsletterInbox($this->app->db());
        if (!is_string($issue) || !$inbox->markRead((int)$auth['user']['id'], $params['slug'], $issue)) {
            return $this->notFound();
        }
        return $this->json(['updated' => true])->header('Cache-Control', 'private, no-store');
    }
}
