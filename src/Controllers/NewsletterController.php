<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\NewsletterRepository;
use RedeLivre\Models\NewsletterInbox;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Support\GraphFactory;
use RedeLivre\Support\Insights\ChartPresenter;
use RedeLivre\Support\DateTimes;
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Rss;
use RedeLivre\Support\Text;
use RedeLivre\Support\Timezones;
use function config;
use function __t;

final class NewsletterController extends Controller
{
    private NewsletterRepository $newsletters;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->newsletters = new NewsletterRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        $viewer = $this->app->auth()->user();
        $viewerId = $viewer ? (int)$viewer['id'] : null;
        $newsletters = $this->newsletters->listPublic(25, $viewerId);
        $owned = $viewer ? $this->newsletters->listOwned((int)$viewer['id']) : [];

        return $this->view('newsletters/index', [
            'newsletters' => $newsletters,
            'ownedNewsletters' => $owned,
            'authUser' => $viewer,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function show(Request $request, array $params = []): Response
    {
        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        $viewer = $this->app->auth()->user();
        $viewerId = $viewer ? (int)$viewer['id'] : null;
        $newsletter = $this->newsletters->findBySlug($slug, $viewerId);
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        $isOwner = $viewerId !== null && (int)$newsletter['owner_id'] === $viewerId;
        if ($newsletter['visibility'] !== 'public' && !$isOwner) {
            $this->app->session()->flash('error', 'You do not have permission to view that newsletter.');
            return $this->redirect('/newsletters');
        }

        $pageNumber = max(1, min(100000, (int)$request->query('page', 1)));
        $search = mb_substr(trim((string)$request->query('q', '')), 0, 100);
        $orders = $isOwner ? ['recent', 'oldest', 'draft'] : ['recent', 'oldest'];
        $order = (string)$request->query('order', 'recent');
        $order = in_array($order, $orders, true) ? $order : 'recent';
        $issues = $this->newsletters->listIssues((int)$newsletter['id'], 13, $isOwner, ($pageNumber - 1) * 12, $search, $order);
        if ($viewerId && ($isOwner || !empty($newsletter['is_subscribed'])) && $issues
            && $search === '' && $pageNumber === 1 && $order === 'recent') {
            $published = array_values(array_filter($issues, static fn($item) => $item['status'] === 'published'));
            if ($published) {
                (new NotificationRepository($this->app->db()))->recordNewsletterRead(
                    (int)$newsletter['id'], $viewerId, (int)$published[0]['id']
                );
            }
        }
        return $this->view('newsletters/show', [
            'newsletter' => $newsletter,
            'issues' => array_slice($issues, 0, 12),
            'hasNext' => count($issues) > 12,
            'search' => $search,
            'order' => $order,
            'orders' => $orders,
            'pageNumber' => $pageNumber,
            'authUser' => $viewer,
            'isOwner' => $isOwner,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function admin(Request $request, array $params = []): Response
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser) {
            $this->app->session()->flash('error', 'Please sign in to manage newsletters.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$authUser['id']);
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$authUser['id']) {
            $this->app->session()->flash('error', 'You do not have permission to manage that newsletter.');
            return $this->redirect('/newsletters/' . $slug);
        }

        $newsletterId = (int)$newsletter['id'];
        $section = (string)$request->query('section', 'overview');
        $sections = ['overview', 'issues', 'subscribers', 'settings'];
        if (!in_array($section, $sections, true)) {
            $section = 'overview';
        }
        $pageNumber = max(1, min(100000, (int)$request->query('page', 1)));
        $search = mb_substr(trim((string)$request->query('q', '')), 0, 100);
        $data = compact('authUser', 'newsletter', 'section', 'sections', 'pageNumber', 'search');
        if ($section === 'overview') {
            [$period, $count] = ChartPresenter::resolvePeriod($request);
            $stats = $this->newsletters->stats($newsletterId);
            $drafts = $this->newsletters->listIssues($newsletterId, 4, true, 0, '', 'draft');
            $metrics = $this->newsletterMetricDefinitions();
            $selected = (string)$request->query('metric', '');
            if (!isset($metrics[$selected])) {
                $selected = $stats['total_subscribers'] > 0 ? 'new-subscribers' : 'issues-published';
            }
            $metric = $metrics[$selected];
            $metric['color'] = '#124559';
            $series = $this->newsletters->timelineStats($newsletterId, $period, $count);
            $chart = ChartPresenter::prepareChartData($series, $metric, $period, 'UTC');
            $svg = array_sum($chart['values']) ? ChartPresenter::buildSvgChart(
                $chart['labels'], $chart['values'], $metric, $period, 'UTC'
            ) : null;
            $data += compact('stats', 'drafts', 'period', 'count', 'series', 'metrics', 'selected', 'metric', 'svg');
        } elseif ($section === 'issues') {
            $order = $request->query('order') === 'draft' ? 'draft' : 'recent';
            $rows = $this->newsletters->listIssues($newsletterId, 16, true, ($pageNumber - 1) * 15, $search, $order);
            $data += compact('rows', 'order');
        } elseif ($section === 'subscribers') {
            $rows = $this->newsletters->listSubscribers($newsletterId, 16, ($pageNumber - 1) * 15, ltrim($search, '@'));
            $data += compact('rows');
        }
        return $this->view('newsletters/admin', $data)->header('Cache-Control', 'private, no-store');
    }

    public function adminChart(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            return Response::make(__t('stats.errors.unauthorized', 'Unauthorized'), 401)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $authUser = $this->app->auth()->user();
        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $metricSlug = (string)($params['metric'] ?? '');
        $definitions = $this->newsletterMetricDefinitions();

        if ($slug === '' || !isset($definitions[$metricSlug])) {
            return Response::make(__t('stats.errors.metric_not_found', 'Metric not found'), 404)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$authUser['id']);
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$authUser['id']) {
            return Response::make(__t('stats.errors.unauthorized', 'Unauthorized'), 403)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        [$period, $count] = ChartPresenter::resolvePeriod($request);
        $series = $this->newsletters->timelineStats((int)$newsletter['id'], $period, $count);
        $series = ChartPresenter::trimSeries($series, $period);

        $defaultTimezone = (string)$this->app->config('app.default_timezone', 'UTC');
        $viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
        $metric = $definitions[$metricSlug];
        $chartData = ChartPresenter::prepareChartData($series, $metric, $period, $viewerTimezone);
        $labels = $chartData['labels'];
        $values = $chartData['values'];

        $sizeOption = strtolower((string)$request->query('size', 'default'));
        $width = 780;
        $height = 360;
        if ($sizeOption === 'hd') {
            $width = 1560;
            $height = 720;
        }

        if (!GraphFactory::isAvailable()) {
            $fallback = GraphFactory::fallbackPng('Chart unavailable', $width, $height);
            if ($fallback !== '') {
                return Response::make($fallback)->header('Content-Type', 'image/png');
            }
            return Response::make('Chart unavailable', 503)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $title = $metric['title'][$period] ?? ($metric['title']['default'] ?? ($metric['title'] ?? __t('newsletters.admin.panel_title', 'Newsletter admin')));
        $yAxis = (string)($metric['y_axis'] ?? 'Value');
        $color = (string)($metric['color'] ?? '#0f172a');

        try {
            $imageData = GraphFactory::withQuietDeprecations(function () use ($metric, $values, $labels, $title, $yAxis, $color, $width, $height) {
                if (($metric['type'] ?? 'line') === 'bar') {
                    $graph = GraphFactory::makeBarGraph($values, $labels, $title, $yAxis, $color, $width, $height);
                } else {
                    $graph = GraphFactory::makeLineGraph($values, $labels, $title, $yAxis, $color, $width, $height);
                }

                $graph->Stroke(_IMG_HANDLER);
                ob_start();
                $graph->img->Stream();
                $imageData = (string)ob_get_clean();

                if ($imageData === '') {
                    throw new \RuntimeException('Generated graph output was empty.');
                }

                return $imageData;
            });

            return Response::make($imageData)->header('Content-Type', 'image/png');
        } catch (\Throwable $exception) {
            error_log('[NewsletterController] Failed to render JPGraph chart: ' . $exception->getMessage());
            $fallback = GraphFactory::fallbackPng('Chart unavailable', $width, $height);
            if ($fallback !== '') {
                return Response::make($fallback)->header('Content-Type', 'image/png');
            }
            return Response::make('Chart unavailable', 500)->header('Content-Type', 'text/plain; charset=UTF-8');
        }
    }

    public function showIssue(Request $request, array $params = []): Response
    {
        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $issueId = trim((string)($params['issue'] ?? ''));
        if ($slug === '' || $issueId === '') {
            return $this->redirect('/newsletters');
        }

        $viewer = $this->app->auth()->user();
        $viewerId = $viewer ? (int)$viewer['id'] : null;
        $newsletter = $this->newsletters->findBySlug($slug, $viewerId);
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        $isOwner = $viewerId !== null && (int)$newsletter['owner_id'] === $viewerId;
        if ($newsletter['visibility'] !== 'public' && !$isOwner) {
            return $this->view('errors/404', ['requestedPath' => '/newsletters/' . $slug], 404);
        }

        $issue = $this->newsletters->findIssueByPublicId((int)$newsletter['id'], $issueId);
        if (!$issue) {
            $this->app->session()->flash('error', 'Issue not found.');
            return $this->redirect('/newsletters/' . $newsletter['slug']);
        }

        if (($issue['status'] ?? 'published') !== 'published' && !$isOwner) {
            $this->app->session()->flash('error', 'That issue is not available.');
            return $this->redirect('/newsletters/' . $newsletter['slug']);
        }

        if ($viewerId && $issue['status'] === 'published' && ($isOwner || !empty($newsletter['is_subscribed']))) {
            (new NotificationRepository($this->app->db()))->recordNewsletterRead(
                (int)$newsletter['id'], $viewerId, (int)$issue['id']
            );
        }
        $issue['rendered_body'] = Markdown::render((string)$issue['body']);

        return $this->view('newsletters/issue', [
            'recentIssues' => $this->newsletters->listIssues((int)$newsletter['id'], 5),
            'newsletter' => $newsletter,
            'issue' => $issue,
            'isOwner' => $isOwner,
            'authUser' => $viewer,
        ]);
    }

    public function showCreate(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to create a newsletter.');
            return $this->redirect('/login');
        }

        return $this->view('newsletters/create', [
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to create a newsletter.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters/create');
        }

        $title = trim((string)$request->input('title', ''));
        $slugInput = trim((string)$request->input('slug', ''));
        $description = trim((string)$request->input('description', ''));
        $about = trim((string)$request->input('about', ''));
        $visibility = strtolower((string)$request->input('visibility', 'public'));

        if ($title === '' || mb_strlen($title) > 180) {
            $this->app->session()->flash('error', 'Title is required and limited to 180 characters.');
            return $this->redirect('/newsletters/create');
        }

        if ($description !== '' && mb_strlen($description) > 500) {
            $this->app->session()->flash('error', 'Description is limited to 500 characters.');
            return $this->redirect('/newsletters/create');
        }

        if ($about !== '' && mb_strlen($about) > 5000) {
            $this->app->session()->flash('error', 'About content is limited to 5000 characters.');
            return $this->redirect('/newsletters/create');
        }

        if (!in_array($visibility, ['public', 'private'], true)) {
            $visibility = 'public';
        }

        $slug = $slugInput !== '' ? Text::slugify($slugInput) : Text::slugify($title);
        if ($slug === '') {
            $this->app->session()->flash('error', 'Unable to derive a slug from the provided title.');
            return $this->redirect('/newsletters/create');
        }

        if ($this->newsletters->findBySlug($slug)) {
            $this->app->session()->flash('error', 'That slug is already in use.');
            return $this->redirect('/newsletters/create');
        }

        $coverUpload = $this->handleImageUpload($request->file('cover'), 'newsletters/covers');
        if (!$coverUpload['ok']) {
            $this->app->session()->flash('error', $coverUpload['message'] ?? 'Unable to upload image.');
            return $this->redirect('/newsletters/create');
        }

        $newsletter = $this->newsletters->createNewsletter(
            (int)$this->app->auth()->id(),
            $title,
            $slug,
            $description !== '' ? $description : null,
            $about !== '' ? $about : null,
            $visibility,
            $coverUpload['path'] ?? null
        );

        $this->app->session()->flash('success', 'Newsletter created. Start publishing issues.');
        return $this->redirect('/newsletters/' . $newsletter['slug']);
    }

    public function showCreateIssue(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'You do not have permission to publish there.');
            return $this->redirect('/newsletters');
        }

        return $this->view('newsletters/create_issue', [
            'newsletter' => $newsletter,
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function storeIssue(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters/' . $slug . '/issues/create');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'You do not have permission to publish there.');
            return $this->redirect('/newsletters');
        }

        $title = trim((string)$request->input('title', ''));
        $body = trim((string)$request->input('body', ''));
        $status = strtolower((string)$request->input('status', 'published'));

        if ($title === '' || mb_strlen($title) > 200) {
            $this->app->session()->flash('error', 'Title is required.');
            return $this->redirect('/newsletters/' . $slug . '/issues/create');
        }

        if ($body === '' || mb_strlen($body) > 10000) {
            $this->app->session()->flash('error', 'Body is required and limited to 10,000 characters.');
            return $this->redirect('/newsletters/' . $slug . '/issues/create');
        }

        if (!in_array($status, ['draft', 'published'], true)) {
            $status = 'published';
        }

        $issue = $this->newsletters->createIssue((int)$newsletter['id'], $title, $body, $status);

        $message = $status === 'published' ? 'Issue published.' : 'Draft saved.';
        $this->app->session()->flash('success', $message);
        return $this->redirect('/newsletters/' . $slug . '/issues/' . $issue['public_id']);
    }

    public function showEditIssue(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $issueId = trim((string)($params['issue'] ?? ''));
        if ($slug === '' || $issueId === '') {
            return $this->redirect('/newsletters');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'You do not have permission to edit that issue.');
            return $this->redirect('/newsletters');
        }

        $issue = $this->newsletters->findIssueByPublicId((int)$newsletter['id'], $issueId);
        if (!$issue) {
            $this->app->session()->flash('error', 'Issue not found.');
            return $this->redirect('/newsletters/' . $newsletter['slug']);
        }

        return $this->view('newsletters/edit_issue', [
            'newsletter' => $newsletter,
            'issue' => $issue,
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function updateIssue(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $issueId = trim((string)($params['issue'] ?? ''));
        if ($slug === '' || $issueId === '') {
            return $this->redirect('/newsletters');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters/' . $slug . '/issues/' . $issueId . '/edit');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter || (int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'You do not have permission to edit that issue.');
            return $this->redirect('/newsletters');
        }

        $issue = $this->newsletters->findIssueByPublicId((int)$newsletter['id'], $issueId);
        if (!$issue) {
            $this->app->session()->flash('error', 'Issue not found.');
            return $this->redirect('/newsletters/' . $newsletter['slug']);
        }

        $title = trim((string)$request->input('title', ''));
        $body = trim((string)$request->input('body', ''));
        $status = strtolower((string)$request->input('status', $issue['status'] ?? 'draft'));

        if ($title === '' || mb_strlen($title) > 200) {
            $this->app->session()->flash('error', 'Title is required and limited to 200 characters.');
            return $this->redirect('/newsletters/' . $slug . '/issues/' . $issueId . '/edit');
        }

        if ($body === '' || mb_strlen($body) > 10000) {
            $this->app->session()->flash('error', 'Body is required and limited to 10,000 characters.');
            return $this->redirect('/newsletters/' . $slug . '/issues/' . $issueId . '/edit');
        }

        if (!in_array($status, ['draft', 'published'], true)) {
            $status = $issue['status'] ?? 'draft';
        }

        $currentStatus = $issue['status'] ?? 'published';
        if ($currentStatus === 'published' && $status === 'draft') {
            $this->app->session()->flash('error', 'Published issues cannot be reverted to draft.');
            return $this->redirect('/newsletters/' . $slug . '/issues/' . $issueId . '/edit');
        }

        $updates = [
            'title' => $title,
            'body' => $body,
            'excerpt' => Markdown::excerpt($body, 360) ?: null,
        ];

        if ($status !== $currentStatus) {
            $updates['status'] = $status;
        }

        if ($status === 'published' && $currentStatus !== 'published') {
            $publishedAt = DateTimes::storageString(DateTimes::nowUtc());
            $updates['published_at'] = $publishedAt;
            $this->newsletters->updateNewsletter((int)$newsletter['id'], [
                'last_published_at' => $publishedAt,
            ]);
        }

        $this->newsletters->updateIssue((int)$issue['id'], $updates);

        $message = $status === 'published' ? 'Issue published.' : 'Draft updated.';
        $this->app->session()->flash('success', $message);
        return $this->redirect('/newsletters/' . $slug . '/issues/' . $issue['public_id']);
    }

    public function subscribe(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to subscribe.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $newsletter = $slug !== '' ? $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id()) : null;
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        if ($newsletter['visibility'] !== 'public' && (int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'Subscriptions are disabled for this newsletter.');
            return $this->redirect('/newsletters/' . $slug);
        }

        $this->newsletters->subscribe((int)$newsletter['id'], (int)$this->app->auth()->id());
        $this->app->session()->flash('success', 'Subscribed.');
        return $this->redirect('/newsletters/' . $slug);
    }

    public function markRead(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) return $this->redirect('/login');
        if (!$this->validateCsrf($request)) return Response::make('Forbidden', 403);
        $issue = $request->input('issue');
        $inbox = new NewsletterInbox($this->app->db());
        $ok = is_string($issue) && $inbox->markRead((int)$this->app->auth()->id(), $params['slug'], $issue);
        $this->app->session()->flash($ok ? 'success' : 'error', __($ok ? 'inbox.marked' : 'inbox.changed'));
        return $this->redirect('/?' . http_build_query(['tab' => 'newsletters'] + NewsletterInbox::filters($request)));
    }

    public function unsubscribe(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        $newsletter = $slug !== '' ? $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id()) : null;
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        $this->newsletters->unsubscribe((int)$newsletter['id'], (int)$this->app->auth()->id());
        $this->app->session()->flash('success', 'Subscription removed.');
        return $this->redirect('/newsletters/' . $slug);
    }

    public function destroy(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters/' . $slug);
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        if ((int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'Only the owner can delete that newsletter.');
            return $this->redirect('/newsletters/' . $slug);
        }

        if (!hash_equals($slug, trim((string)$request->input('confirm_slug', '')))) {
            $this->app->session()->flash('error', __('desk.confirm_error'));
            return $this->redirect('/newsletters/' . $slug . '/admin?section=settings');
        }
        $this->newsletters->deleteNewsletter((int)$newsletter['id']);
        $this->app->audit()->log((int)$this->app->auth()->id(), 'newsletter.delete', [
            'newsletter_id' => (int)$newsletter['id'],
        ]);

        $this->app->session()->flash('success', __t('newsletters.delete.success', 'Newsletter deleted.'));
        return $this->redirect('/newsletters');
    }

    public function update(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/newsletters/' . $slug);
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        if ((int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'Only the owner can update that newsletter.');
            return $this->redirect('/newsletters/' . $slug);
        }

        $title = trim((string)$request->input('title', $newsletter['title'] ?? ''));
        $slugInput = trim((string)$request->input('slug', $newsletter['slug'] ?? ''));
        $description = trim((string)$request->input('description', $newsletter['description'] ?? ''));
        $about = trim((string)$request->input('about', $newsletter['about'] ?? ''));
        $visibility = strtolower((string)$request->input('visibility', $newsletter['visibility'] ?? 'public'));
        $removeCover = in_array((string)$request->input('remove_cover', ''), ['1', 'on', 'true'], true);

        if ($title === '' || mb_strlen($title) > 180) {
            $this->app->session()->flash('error', 'Title is required and limited to 180 characters.');
            return $this->redirect('/newsletters/' . $slug);
        }

        if ($description !== '' && mb_strlen($description) > 500) {
            $this->app->session()->flash('error', 'Description is limited to 500 characters.');
            return $this->redirect('/newsletters/' . $slug);
        }

        if ($about !== '' && mb_strlen($about) > 5000) {
            $this->app->session()->flash('error', 'About content is limited to 5000 characters.');
            return $this->redirect('/newsletters/' . $slug);
        }

        if (!in_array($visibility, ['public', 'private'], true)) {
            $visibility = 'public';
        }

        $newSlug = $slug;
        if ($slugInput !== '' && $slugInput !== $newsletter['slug']) {
            $candidate = Text::slugify($slugInput);
            if ($candidate === '') {
                $this->app->session()->flash('error', 'Unable to derive a slug from that value.');
                return $this->redirect('/newsletters/' . $slug);
            }
            $existing = $this->newsletters->findBySlug($candidate);
            if ($existing && (int)$existing['id'] !== (int)$newsletter['id']) {
                $this->app->session()->flash('error', 'That slug is already in use.');
                return $this->redirect('/newsletters/' . $slug);
            }
            $newSlug = $candidate;
        }

        $coverUpload = $this->handleImageUpload($request->file('cover'), 'newsletters/covers');
        if (!$coverUpload['ok']) {
            $this->app->session()->flash('error', $coverUpload['message'] ?? 'Unable to upload image.');
            return $this->redirect('/newsletters/' . $slug);
        }

        $updates = [];
        if ($title !== $newsletter['title']) {
            $updates['title'] = $title;
        }
        if ($description !== ($newsletter['description'] ?? '')) {
            $updates['description'] = $description !== '' ? $description : null;
        }
        if ($about !== ($newsletter['about'] ?? '')) {
            $updates['about'] = $about !== '' ? $about : null;
        }
        if ($visibility !== ($newsletter['visibility'] ?? 'public')) {
            $updates['visibility'] = $visibility;
        }
        if ($newSlug !== $newsletter['slug']) {
            $updates['slug'] = $newSlug;
        }
        if (!empty($coverUpload['path'])) {
            $updates['cover_image_path'] = $coverUpload['path'];
        } elseif ($removeCover) {
            $updates['cover_image_path'] = null;
        }

        if (!empty($updates)) {
            $this->newsletters->updateNewsletter((int)$newsletter['id'], $updates);
            $this->app->audit()->log((int)$this->app->auth()->id(), 'newsletter.update', [
                'newsletter_id' => (int)$newsletter['id'],
                'changes' => array_keys($updates),
            ]);
        }

        $this->app->session()->flash('success', __t('newsletters.admin.settings.success', 'Newsletter settings updated.'));
        return $this->redirect('/newsletters/' . $newSlug . '/admin?section=settings');
    }

    public function exportSubscribers(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return $this->redirect('/newsletters');
        }

        $newsletter = $this->newsletters->findBySlug($slug, (int)$this->app->auth()->id());
        if (!$newsletter) {
            $this->app->session()->flash('error', 'Newsletter not found.');
            return $this->redirect('/newsletters');
        }

        if ((int)$newsletter['owner_id'] !== (int)$this->app->auth()->id()) {
            $this->app->session()->flash('error', 'Only the owner can export subscribers.');
            return $this->redirect('/newsletters/' . $slug);
        }

        $rows = $this->newsletters->exportSubscribers((int)$newsletter['id']);
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['username', 'display_name', 'email', 'subscribed_at'], ',', '"', '');
        foreach ($rows as $row) {
            $cells = array_map(static function (string $cell): string {
                // Spreadsheet applications can interpret user-supplied names as formulas.
                return preg_match('/^\s*[=+@-]/u', $cell) ? "'" . $cell : $cell;
            }, [$row['username'] ?? '', $row['display_name'] ?? '', $row['email'] ?? '', $row['created_at'] ?? '']);
            fputcsv($handle, $cells, ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        $filename = 'newsletter-' . $newsletter['slug'] . '-subscribers.csv';
        return Response::make($csv, 200)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    public function rss(Request $request, array $params = []): Response
    {
        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '') {
            return Response::redirect('/newsletters');
        }

        $newsletter = $this->newsletters->findBySlug($slug);
        if (!$newsletter || ($newsletter['visibility'] ?? 'public') !== 'public') {
            return Response::make('Not found', 404)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $issues = $this->newsletters->listIssues((int)$newsletter['id'], 50, false);
        $baseUrl = rtrim((string)config('app.base_url'), '/');
        $channel = [
            'title' => $newsletter['title'] ?? ('Newsletter ' . $newsletter['slug']),
            'link' => $baseUrl . '/newsletters/' . $newsletter['slug'],
            'description' => (string)($newsletter['description'] ?? 'Updates from ' . ($newsletter['title'] ?? 'newsletter')),
            'language' => $this->app->translator()->locale(),
            'lastBuildDate' => $issues && !empty($issues[0]['published_at'])
                ? (new \DateTimeImmutable($issues[0]['published_at']))->format(DATE_RSS)
                : null,
        ];

        $items = array_map(function ($issue) use ($baseUrl, $newsletter) {
            $link = $baseUrl . '/newsletters/' . $newsletter['slug'] . '/issues/' . $issue['public_id'];
            $pubDate = !empty($issue['published_at'])
                ? (new \DateTimeImmutable($issue['published_at']))->format(DATE_RSS)
                : null;
            return [
                'title' => $issue['title'] ?? 'Issue',
                'link' => $link,
                'description' => Markdown::render((string)$issue['body']),
                'guid' => $link,
                'pubDate' => $pubDate,
            ];
        }, $issues);

        $xml = Rss::render($channel, $items);
        return Response::make($xml, 200)->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function newsletterMetricDefinitions(): array
    {
        return [
            'new-subscribers' => [
                'key' => 'new_subscribers',
                'title' => [
                    'weekly' => __t('newsletters.admin.metrics.new_subscribers.weekly', 'New subscribers per week'),
                    'monthly' => __t('newsletters.admin.metrics.new_subscribers.monthly', 'New subscribers per month'),
                    'default' => __t('newsletters.admin.metrics.new_subscribers.default', 'New subscribers'),
                ],
                'description' => __t('newsletters.admin.metrics.new_subscribers.description', 'Members who joined your mailing list.'),
                'y_axis' => __t('newsletters.admin.metrics.new_subscribers.y_axis', 'Subscribers'),
                'type' => 'bar',
                'color' => '#2563EB',
            ],
            'issues-published' => [
                'key' => 'issues_published',
                'title' => [
                    'weekly' => __t('newsletters.admin.metrics.issues.weekly', 'Issues published per week'),
                    'monthly' => __t('newsletters.admin.metrics.issues.monthly', 'Issues published per month'),
                    'default' => __t('newsletters.admin.metrics.issues.default', 'Issues published'),
                ],
                'description' => __t('newsletters.admin.metrics.issues.description', 'Long-form posts shared with subscribers.'),
                'y_axis' => __t('newsletters.admin.metrics.issues.y_axis', 'Issues'),
                'type' => 'bar',
                'color' => '#059669',
            ],
            'words-published' => [
                'key' => 'words_published',
                'title' => [
                    'weekly' => __t('newsletters.admin.metrics.words.weekly', 'Words published per week'),
                    'monthly' => __t('newsletters.admin.metrics.words.monthly', 'Words published per month'),
                    'default' => __t('newsletters.admin.metrics.words.default', 'Words published'),
                ],
                'description' => __t('newsletters.admin.metrics.words.description', 'Estimated volume of content sent to readers.'),
                'y_axis' => __t('newsletters.admin.metrics.words.y_axis', 'Words'),
                'type' => 'line',
                'color' => '#7C3AED',
            ],
        ];
    }
}
