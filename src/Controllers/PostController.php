<?php

namespace RedeLivre\Controllers;


use RedeLivre\Documents\PostDocument;

use RedeLivre\Documents\ConversationFile;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\CommentRepository;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\StatsRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\Markdown;
use RedeLivre\Support\QuoteSnapshots;
use RedeLivre\Support\Reactions;
use RedeLivre\Support\SpaceAccess;
use RedeLivre\Support\Mentions;

final class PostController extends Controller
{
    private PostRepository $posts;
    private CommentRepository $comments;
    private SpaceRepository $spaces;
    private PostMediaRepository $media;
    private NotificationRepository $notifications;
    private StatsRepository $stats;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->posts = new PostRepository($this->app->db());
        $this->comments = new CommentRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->notifications = new NotificationRepository($this->app->db());
        $this->stats = new StatsRepository($this->app->db());
    }

    private function ensureCanManagePost(array $post): bool
    {
        $authUser = $this->app->auth()->user();
        if (!$authUser) {
            return false;
        }
        $userId = (int)$authUser['id'];
        if ((int)$post['user_id'] === $userId) {
            return true;
        }
        if (!empty($post['space_id'])) {
            return $this->spaces->userIsAdministrator($userId, (int)$post['space_id']);
        }
        return false;
    }

    private function canBoostPost(array $post, ?array $space = null): bool
    {
        if (($post['visibility'] ?? 'public') !== 'public') {
            return false;
        }
        if (!empty($post['space_id'])) {
            $space ??= $this->spaces->findById((int)$post['space_id']);
            if (!$space) {
                return false;
            }
            return ($space['visibility'] ?? 'public') === 'public';
        }
        return true;
    }

    private function canQuotePost(array $post, ?array $space = null): bool
    {
        return $this->canBoostPost($post, $space);
    }

    private function resolveQuoteTarget(array $quoteSource): array
    {
        if (!empty($quoteSource['quoted_post_id'])) {
            $target = $this->posts->findById((int)$quoteSource['quoted_post_id']);
            if ($target && $this->canQuotePost($target)) {
                return $target;
            }
        }
        return $quoteSource;
    }

    public function showCreate(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }

        $spaces = $this->spaces->postingDestinations((int)$this->app->auth()->id());
        $selectedSpaceSlug = trim((string)$request->query('space', ''));
        $selectedFolderSlug = trim((string)$request->query('folder', ''));
        if ($selectedSpaceSlug !== '' && !isset($spaces[$selectedSpaceSlug])) {
            $this->app->session()->flash('error', __('editor.unavailable'));
            return $this->redirect('/spaces');
        }

        $quoteParam = trim((string)$request->query('quote', ''));
        $quoteTarget = null;
        if ($quoteParam !== '') {
            $quoteCandidate = $this->posts->findByPublicId($quoteParam);
            if (!$quoteCandidate || !$this->canQuotePost($quoteCandidate)) {
                $this->app->session()->flash('error', 'That post cannot be reposted.');
                return $this->redirect('/posts/create');
            }
            $quoteTarget = $this->resolveQuoteTarget($quoteCandidate);
        }

        return $this->view('posts/create', [
            'draft' => $this->app->session()->getFlash('post_draft', []),
            'spaces' => $spaces,
            'selectedSpace' => $selectedSpaceSlug,
            'selectedFolder' => $selectedFolderSlug,
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
            'quoteTarget' => $quoteTarget,
        ]);
    }

    public function preview(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check() || !$this->validateCsrf($request)) {
            return Response::json([], 403);
        }
        $body = $request->input('body', '');
        if (!is_string($body) || mb_strlen($body) > 10000) {
            return $this->formJson([], 422);
        }
        return $this->formJson(['html' => Markdown::render(trim($body))]);
    }

    public function store(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to publish.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/posts/create');
        }

        if (!$this->validateCsrf($request)) {
            return $this->redirect('/posts/create');
        }

        $title = trim((string)$request->input('title', ''));
        $body = trim((string)$request->input('body', ''));
        $spaceSlug = $request->input('space');
        $visibility = $request->input('visibility', 'public');
        $visibility = in_array($visibility, ['public', 'unlisted', 'private'], true) ? $visibility : 'public';
        $folderSlug = trim((string)$request->input('folder', ''));
        if ($folderSlug !== '') {
            $folderSlug = strtolower($folderSlug);
        }

        if ($title === '' || mb_strlen($title) > 200) {
            $this->app->session()->flash('error', 'Title is required (max 200 characters).');
            return $this->redirect('/posts/create');
        }

        if ($body === '' || mb_strlen($body) > 5000) {
            $this->app->session()->flash('error', 'Body is required and limited to 5000 characters.');
            return $this->redirect('/posts/create');
        }

        $spaceId = null;
        $space = null;
        if ($spaceSlug !== null && $spaceSlug !== '') {
            $space = $this->spaces->findBySlug($spaceSlug);
            if ($space) {
                $spaceId = (int)$space['id'];
                if (!SpaceAccess::canView($this->app->auth()->user(), $space, $this->spaces)) {
                    $this->app->session()->flash('error', 'You do not have permission to post in that space.');
                    return $this->redirect('/posts/create');
                }
                if (!empty($space['archived'])) {
                    $this->app->session()->flash('error', 'This space is archived. Posting is currently disabled.');
                    return $this->redirect('/posts/create');
                }
                if ($this->spaces->userIsBanned((int)$this->app->auth()->id(), $spaceId)) {
                    $this->app->session()->flash('error', 'You have been banned from this space.');
                    return $this->redirect('/spaces/' . $space['slug']);
                }
            } else {
                $this->app->session()->flash('error', 'Selected space was not found.');
                return $this->redirect('/posts/create');
            }
        }

        $folderId = null;
        if ($folderSlug !== '') {
            if ($spaceId === null) {
                $this->app->session()->flash('error', 'Select a space before choosing a folder.');
                return $this->redirect('/posts/create');
            }
            $folder = $this->spaces->findFolderBySlug($spaceId, $folderSlug);
            if (!$folder) {
                $this->app->session()->flash('error', 'Selected folder was not found.');
                return $this->redirect('/posts/create?space=' . $space['slug']);
            }
            $folderId = (int)$folder['id'];
        }

        $quoteInput = trim((string)$request->input('quote_post', ''));
        $quotedPostId = null;
        $quoteSnapshot = null;
        if ($quoteInput !== '') {
            $quoteSource = $this->posts->findByPublicId($quoteInput);
            if (!$quoteSource || !$this->canQuotePost($quoteSource)) {
                $this->app->session()->flash('error', 'That post cannot be reposted.');
                return $this->redirect('/posts/create');
            }
            $quoteResolved = $this->resolveQuoteTarget($quoteSource);
            $quotedPostId = (int)$quoteResolved['id'];
            $quoteSnapshot = QuoteSnapshots::capture($quoteResolved, $this->media);
        }

        $upload = ['ok' => true, 'path' => null, 'message' => null];
        $mediaUpload = ['ok' => true, 'items' => [], 'message' => null];
        $attachmentFile = $this->editorAttachment($request);
        $retryUpload = function (string $message) use ($title, $body, $visibility, $space, $folderSlug, $quoteInput): Response {
            $this->app->session()->flash('error', $message);
            $this->app->session()->flash('post_draft', compact('title', 'body', 'visibility'));
            $query = http_build_query(array_filter([
                'space' => $space['slug'] ?? null, 'folder' => $folderSlug, 'quote' => $quoteInput,
            ]));
            return $this->redirect('/posts/create' . ($query === '' ? '' : '?' . $query));
        };

        $document = null;
        if ($this->hasUploadedFile($attachmentFile) && PostDocument::accepts($attachmentFile)) {
            try {
                $document = PostDocument::inspect($attachmentFile);
            } catch (\Throwable) {
                return $retryUpload(__('documents.invalid'));
            }
        } elseif ($this->hasUploadedFile($attachmentFile)) {
            $attachmentMime = $this->detectUploadedMime($attachmentFile);
            if ($attachmentMime !== null && str_starts_with($attachmentMime, 'image/')) {
                $upload = $this->handleImageUpload($attachmentFile, 'posts');
                $mediaUpload = ['ok' => true, 'items' => [], 'message' => null];
            } else {
                $upload = ['ok' => true, 'path' => null, 'message' => null];
                $mediaUpload = $this->handleMediaUploads($attachmentFile, 'post-media', 1);
            }
        } else {
            $upload = $this->handleImageUpload($request->file('image'), 'posts');
            $mediaUpload = $this->handleMediaUploads($request->file('media'), 'post-media');
        }

        if (!$upload['ok']) {
            return $retryUpload($upload['message']);
        }

        if (!$mediaUpload['ok']) {
            if (!empty($upload['path'])) {
                $this->removeUpload($upload['path']);
            }
            return $retryUpload($mediaUpload['message']);
        }

        $db = $this->app->db();
        if ($document) $db->beginTransaction();
        try {
            $postRecord = $this->posts->create(
                $this->app->auth()->id(),
                $spaceId,
                $title,
                $body,
                $visibility,
                $upload['path'],
                $folderId,
                $quotedPostId,
                $quoteSnapshot
            );
            $this->posts->assignFederatedId($postRecord['id'], (string)$this->app->config('federation.node_id', 'local'));
            if ($document) {
                PostDocument::store($postRecord['public_id'], $document, $attachmentFile);
                $db->commit();
            }
        } catch (\Throwable $error) {
            if (!$document) throw $error;
            if ($db->inTransaction()) $db->rollBack();
            if (isset($postRecord)) PostDocument::remove($postRecord['public_id']);
            error_log('Post document save failed: ' . $error->getMessage());
            return $retryUpload(__('documents.failed'));
        }
        if (!empty($mediaUpload['items'])) {
            $attachments = [];
            foreach ($mediaUpload['items'] as $position => $item) {
                $attachments[] = [
                    'media_type' => $item['media_type'],
                    'mime_type' => $item['mime_type'],
                    'file_path' => $item['path'],
                    'sort_order' => $position,
                    'duration_seconds' => null,
                ];
            }
            $this->media->attachMany($postRecord['id'], $attachments);
        }
        $this->app->audit()->log($this->app->auth()->id(), 'post.create', [
            'post_id' => $postRecord['id'],
            'public_id' => $postRecord['public_id'],
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);

        $mentionTargets = Mentions::fromPost($title, $body);
        if (!empty($mentionTargets)) {
            $this->notifications->recordMentionsByUsernames(
                (int)$this->app->auth()->id(),
                $mentionTargets,
                (int)$postRecord['id']
            );
        }

        $this->app->session()->flash('success', 'Post published successfully.');
        return $this->redirect('/posts/' . $postRecord['public_id']);
    }

    private function hasUploadedFile(?array $file): bool
    {
        if (!$file || !is_array($file)) {
            return false;
        }
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        return $error !== UPLOAD_ERR_NO_FILE;
    }

    private function detectUploadedMime(?array $file): ?string
    {
        if (!$file || !is_array($file)) {
            return null;
        }
        $tmpPath = $file['tmp_name'] ?? '';
        if (!is_string($tmpPath) || $tmpPath === '' || !\RedeLivre\Documents\UploadParts::valid($file)) {
            return null;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        return $finfo->file($tmpPath) ?: null;
    }

    public function show(Request $request, array $params): Response
    {
        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $authUser = $this->app->auth()->user();
        $post = $this->posts->findByPublicId($publicId);
        if ($post && !SpaceAccess::postVisibleTo($post, $authUser)) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        if (!$post) {
            $preserved = $this->posts->findBoostSnapshotByPublicId($publicId);
            if ($preserved) {
                $snapshot = $preserved['snapshot'];
                $boostSummary = $this->posts->getBoostSummary((int)$preserved['source_post_id'], 10);
                return $this->view('posts/preserved', [
                    'snapshot' => $snapshot,
                    'boost' => $preserved,
                    'authUser' => $authUser,
                    'boostSummary' => $boostSummary,
                ]);
            }
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $postId = (int)$post['id'];
        $space = null;
        if (!empty($post['space_id'])) {
            $space = $this->spaces->findById((int)$post['space_id']);
            if (!$space) {
                return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
            }
            if (!SpaceAccess::canView($authUser, $space, $this->spaces)) {
                if ($space['visibility'] === 'restricted' && !$authUser) {
                    $this->app->session()->flash('error', 'Sign in to view this post.');
                    return $this->redirect('/login');
                }
                return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
            }
        }

        $viewerId = $authUser ? (int)$authUser['id'] : null;
        if ((int)$post['user_id'] !== $viewerId) {
            $this->stats->recordPostImpression((int)$post['id'], $viewerId);
        }

        $comments = $this->comments->listForPost($postId);
        $mediaAttachments = $this->media->listForPost($postId);
        $reactionSummary = $this->posts->getReactionSummary($postId);
        $userReaction = $authUser ? $this->posts->getUserReaction($postId, (int)$authUser['id']) : null;
        $commentSummaries = [];
        $commentUserReactions = [];
        $commentTree = [];
        $commentLookup = [];
        $commentLookupByNumeric = [];
        $latestCommentId = null;

        if (!empty($comments)) {
            $commentIds = array_map(static fn ($comment) => (int)$comment['id'], $comments);
            foreach ($comments as $commentRow) {
                $publicId = (string)$commentRow['public_id'];
                $commentLookup[$publicId] = $commentRow;
                $commentLookupByNumeric[(int)$commentRow['id']] = $commentRow;
                $latestCommentId = max($latestCommentId ?? 0, (int)$commentRow['id']);
            }
            $commentSummaries = $this->comments->getReactionSummaries($commentIds);
            $commentUserReactions = $authUser ? $this->comments->getUserReactions($commentIds, (int)$authUser['id']) : [];
            $commentTree = $this->buildCommentTree($comments, $commentSummaries, $commentUserReactions);
        }

        $replyToParam = $request->query('reply');
        $replyTo = null;
        if (is_string($replyToParam) && $replyToParam !== '') {
            if (isset($commentLookup[$replyToParam])) {
                $replyTo = $replyToParam;
            } elseif (ctype_digit($replyToParam)) {
                $numericKey = (int)$replyToParam;
                if (isset($commentLookupByNumeric[$numericKey])) {
                    $replyTo = (string)$commentLookupByNumeric[$numericKey]['public_id'];
                }
            }
        }

        if ($authUser && (int)$post['user_id'] === (int)$authUser['id'] && $latestCommentId !== null) {
            $this->notifications->recordCommentRead($postId, (int)$authUser['id'], $latestCommentId);
        }

        if ($authUser && (int)$post['user_id'] !== (int)$authUser['id']) {
            $this->notifications->recordUserPostRead((int)$post['user_id'], (int)$authUser['id'], (int)$post['id']);
        }

        $boostSummary = $this->posts->getBoostSummary($postId, 5);
        $viewerBoosted = $authUser ? $this->posts->userHasBoosted($postId, (int)$authUser['id']) : false;
        $canBoostPost = $authUser ? $this->canBoostPost($post, $space) : false;
        $quotedPost = $post['quoted_post'] ?? null;

        return $this->view('posts/show', [
            'post' => $post,
            'quotedPost' => $quotedPost,
            'comments' => $commentTree,
            'commentLookup' => $commentLookup,
            'canManagePost' => $this->ensureCanManagePost($post),
            'reactionSummary' => $reactionSummary,
            'userReaction' => $userReaction,
            'availableReactions' => Reactions::all(),
            'commentReactions' => Reactions::all(),
            'commentReplyTo' => $replyTo,
            'space' => $space,
            'postHtml' => Markdown::render((string)$post['body']),
            'authUser' => $authUser,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
            'mediaAttachments' => $mediaAttachments,
            'boostSummary' => $boostSummary,
            'viewerBoosted' => $viewerBoosted,
            'canBoostPost' => $canBoostPost,
        ]);
    }

    public function showEdit(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }
        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        if (!$this->ensureCanManagePost($post)) {
            $this->app->session()->flash('error', 'You do not have permission to edit that post.');
            return $this->redirect('/posts/' . $publicId);
        }
        $space = null;
        $folderOptions = [];
        if (!empty($post['space_id'])) {
            $space = $this->spaces->findById((int)$post['space_id']);
            if ($space) {
                $folderOptions = $this->spaces->listFolders((int)$space['id']);
            }
        }
        return $this->view('posts/edit', [
            'post' => $post,
            'space' => $space,
            'folderOptions' => $folderOptions,
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function update(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in first.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/');
        }
        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        if (!$this->ensureCanManagePost($post)) {
            $this->app->session()->flash('error', 'You do not have permission to edit that post.');
            return $this->redirect('/posts/' . $publicId);
        }

        $title = (string)$request->input('title', '');
        $body = trim((string)$request->input('body', ''));
        $visibilityValue = strtolower((string)$request->input('visibility', 'public'));
        $visibility = in_array($visibilityValue, ['public', 'unlisted', 'private'], true) ? $visibilityValue : 'public';
        $folderInput = trim((string)$request->input('folder', ''));
        $folderSlug = $folderInput !== '' ? strtolower($folderInput) : '';

        if ($title === '' || mb_strlen($title) > 200) {
            $this->app->session()->flash('error', 'Title is required (max 200 characters).');
            return $this->redirect('/posts/' . $publicId . '/edit');
        }
        if ($body === '' || mb_strlen($body) > 5000) {
            $this->app->session()->flash('error', 'Body is required and limited to 5000 characters.');
            return $this->redirect('/posts/' . $publicId . '/edit');
        }

        $folderId = null;
        if (!empty($post['space_id'])) {
            $space = $this->spaces->findById((int)$post['space_id']);
            if (!$space) {
                $this->app->session()->flash('error', 'Space not found.');
                return $this->redirect('/posts/' . $publicId);
            }
            if ($folderSlug !== '') {
                $folder = $this->spaces->findFolderBySlug((int)$space['id'], $folderSlug);
                if (!$folder) {
                    $this->app->session()->flash('error', 'Selected folder was not found.');
                    return $this->redirect('/posts/' . $publicId . '/edit');
                }
                $folderId = (int)$folder['id'];
            }
        } else {
            $folderSlug = '';
        }

        $this->posts->updateContent((int)$post['id'], $title, $body, $visibility);
        $this->posts->assignFolder((int)$post['id'], !empty($post['space_id']) ? $folderId : null);
        $mentionTargets = Mentions::fromPost($title, $body);
        if (!empty($mentionTargets)) {
            $this->notifications->recordMentionsByUsernames(
                (int)$this->app->auth()->id(),
                $mentionTargets,
                (int)$post['id']
            );
        }
        $this->app->audit()->log($this->app->auth()->id(), 'post.update', [
            'post_id' => (int)$post['id'],
            'public_id' => $post['public_id'],
            'visibility' => $visibility,
            'folder_id' => $folderId,
        ]);

        $updatedPost = $this->posts->findById((int)$post['id']);
        if ($updatedPost) {
            QuoteSnapshots::refreshDependents($updatedPost, $this->posts, $this->media);
            $this->posts->refreshBoostSnapshots($updatedPost);
        }

        $this->app->session()->flash('success', 'Post updated successfully.');
        return $this->redirect('/posts/' . $publicId);
    }

    public function boost(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to boost posts.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/');
        }
        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }
        $space = null;
        if (!empty($post['space_id'])) {
            $space = $this->spaces->findById((int)$post['space_id']);
            if (!$space || !SpaceAccess::canView($this->app->auth()->user(), $space, $this->spaces)) {
                $this->app->session()->flash('error', 'You do not have access to that post.');
                return $this->redirect('/posts/' . $publicId);
            }
        }
        $returnTo = $this->resolveReturnPath((string)$request->input('return_to', ''), $publicId);
        if (!$this->canBoostPost($post, $space)) {
            $this->app->session()->flash('error', 'This post cannot be boosted.');
            return $this->redirect($returnTo);
        }
        $userId = (int)$this->app->auth()->id();
        $action = strtolower((string)$request->input('action', 'boost'));

        if ($action === 'remove') {
            $this->posts->removeBoost((int)$post['id'], $userId);
            $this->app->audit()->log($userId, 'post.boost_remove', [
                'post_id' => (int)$post['id'],
            ]);
            $message = 'Boost removed.';
        } else {
            $mediaAttachments = $this->media->listForPost((int)$post['id']);
            $snapshot = QuoteSnapshots::capture($post, $this->media, $mediaAttachments);
            $this->posts->createBoost((int)$post['id'], $userId, $snapshot, (string)$post['public_id']);
            $this->app->audit()->log($userId, 'post.boost', [
                'post_id' => (int)$post['id'],
            ]);
            $message = 'Post boosted.';
        }

        if ($request->wantsJson()) {
            $id = (int)$post['id'];
            return $this->formJson([
                'count' => (int)($this->posts->getBoostCounts([$id])[$id] ?? 0),
                'boosted' => $this->posts->userHasBoosted($id, $userId),
            ]);
        }
        $this->app->session()->flash('success', $message);
        return $this->redirect($returnTo);
    }

    public function destroy(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to manage posts.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/');
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $postId = (int)$post['id'];
        if (!$this->ensureCanManagePost($post)) {
            $this->app->session()->flash('error', 'You do not have permission to delete this post.');
            return $this->redirect('/posts/' . $publicId);
        }

        $this->posts->refreshBoostSnapshots($post);
        $this->posts->markBoostSourceDeleted($postId);
        $this->purgePostUploads($post);
        $this->posts->deleteById($postId);
        $this->app->audit()->log($this->app->auth()->id(), 'post.delete', ['post_id' => $postId]);
        $this->app->session()->flash('success', 'Post deleted successfully.');

        $target = $request->input('return_to', '');
        if (is_string($target) && str_starts_with($target, '/')) {
            return $this->redirect($target);
        }

        if (!empty($post['space_slug'])) {
            return $this->redirect('/spaces/' . $post['space_slug']);
        }

        return $this->redirect('/');
    }

    public function moderate(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to manage posts.');
            return $this->redirect('/login');
        }
        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/');
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post || !SpaceAccess::postVisibleTo($post, $this->app->auth()->user())) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $postId = (int)$post['id'];
        if (empty($post['space_id'])) {
            $this->app->session()->flash('error', 'Moderation actions are only available within spaces.');
            return $this->redirect('/posts/' . $publicId);
        }

        if (!$this->ensureCanManagePost($post)) {
            $this->app->session()->flash('error', 'You do not have permission to moderate this post.');
            return $this->redirect('/posts/' . $publicId);
        }

        $action = $request->input('action', '');
        if ($action === 'delete_post') {
            $this->posts->refreshBoostSnapshots($post);
            $this->posts->markBoostSourceDeleted($postId);
            $this->purgePostUploads($post);
            $this->posts->deleteById($postId);
            $this->app->audit()->log($this->app->auth()->id(), 'post.moderate_delete', ['post_id' => $postId]);
            $this->app->session()->flash('success', 'Post deleted.');
            return $this->redirect('/spaces/' . $post['space_slug']);
        }
        if ($action === 'move_post') {
            $targetSlug = strtolower(trim((string)$request->input('target_folder', '')));
            $targetSlug = $targetSlug === '' ? null : $targetSlug;
            $spaceId = (int)$post['space_id'];
            $folderId = null;
            $folderName = 'All discussions';
            if ($targetSlug !== null) {
                $folder = $this->spaces->findFolderBySlug($spaceId, $targetSlug);
                if (!$folder) {
                    $this->app->session()->flash('error', 'Folder not found.');
                    return $this->redirect('/spaces/' . $post['space_slug']);
                }
                $folderId = (int)$folder['id'];
                $folderName = (string)($folder['name'] ?: $folder['slug']);
            }
            $currentSlug = isset($post['folder_slug']) && $post['folder_slug'] !== '' ? strtolower((string)$post['folder_slug']) : null;
            if ($currentSlug === $targetSlug) {
                $this->app->session()->flash('success', 'Post is already in that folder.');
                return $this->redirect('/spaces/' . $post['space_slug']);
            }

            $this->posts->assignFolder($postId, $folderId);
            $this->app->audit()->log($this->app->auth()->id(), 'post.moderate_move', [
                'post_id' => $postId,
                'space_id' => $spaceId,
                'folder_id' => $folderId,
            ]);
            $message = $folderId ? 'Post moved to "' . $folderName . '".' : 'Post moved to All discussions.';
            $this->app->session()->flash('success', $message);
            return $this->redirect('/spaces/' . $post['space_slug']);
        }

        $this->app->session()->flash('error', 'Unknown moderation action.');
        return $this->redirect('/posts/' . $publicId);
    }

    public function comment(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to take part in the conversation.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/');
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if (!$this->validateCsrf($request)) {
            return $this->redirect('/posts/' . $publicId);
        }

        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post || !SpaceAccess::postVisibleTo($post, $this->app->auth()->user())) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $postId = (int)$post['id'];
        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            $space = $this->spaces->findById($spaceId);
            if (!$space || !SpaceAccess::canView($this->app->auth()->user(), $space, $this->spaces)) {
                $this->app->session()->flash('error', 'You do not have access to that space.');
                return $this->redirect('/posts/' . $publicId);
            }
            if ($this->spaces->userIsBanned((int)$this->app->auth()->id(), $spaceId)) {
                $this->app->session()->flash('error', 'You are banned from interacting in that space.');
                return $this->redirect('/spaces/' . $space['slug']);
            }
        }

        $parentIdentifier = trim((string)$request->input('parent_id', ''));
        $parentId = null;
        $parentComment = null;

        if ($parentIdentifier !== '') {
            $parentComment = $this->comments->findByPublicId($parentIdentifier);
            if (!$parentComment && ctype_digit($parentIdentifier)) {
                $parentComment = $this->comments->findById((int)$parentIdentifier);
            }
            if (!$parentComment || (int)$parentComment['post_id'] !== $postId) {
                $this->app->session()->flash('error', 'Unable to reply to that comment.');
                return $this->redirect('/posts/' . $publicId);
            }
            $parentId = (int)$parentComment['id'];
        }

        $body = trim((string)$request->input('body', ''));
        $back = '/posts/' . $publicId . '#discussion';
        $upload = $this->editorAttachment($request);
        try {
            $file = ConversationFile::inspect($upload);
        } catch (\Throwable) {
            $problem = \RedeLivre\Documents\PostDocument::accepts($upload ?? []) ? 'documents.invalid' : 'documents.unsupported';
            return $this->composerError($request, $back, __($problem));
        }
        if (($body === '' && !$file) || mb_strlen($body) > 3000) {
            return $this->composerError($request, $back, __('files.comment'));
        }
        try {
            $commentRecord = ConversationFile::publish(
                $this->app->db(), $file,
                fn() => $this->comments->create($postId, $this->app->auth()->id(), $parentId, $body),
                static fn(array $record) => ConversationFile::commentKey($record['public_id'])
            );
        } catch (\Throwable $error) {
            if (!$file) throw $error;
            error_log('Cannot save comment attachment: ' . $error::class);
            return $this->composerError($request, $back, __('files.failure'), 503);
        }
        $this->comments->assignFederatedId($commentRecord['id'], (string)$this->app->config('federation.node_id', 'local'));
        $this->app->audit()->log($this->app->auth()->id(), 'comment.create', ['post_id' => $postId]);

        $commentMentions = Mentions::extract($body);
        if (!empty($commentMentions)) {
            $this->notifications->recordMentionsByUsernames(
                (int)$this->app->auth()->id(),
                $commentMentions,
                $postId,
                (int)$commentRecord['id']
            );
        }

        if ($request->wantsJson()) {
            $saved = $this->comments->findById((int)$commentRecord['id']);
            if (!$saved) {
                return $this->formJson(['error' => 'Comment unavailable'], 409);
            }
            $html = $this->app->view()->component('comment_tree', [
                'commentTreeNodes' => $this->buildCommentTree([$saved], [], []),
                'commentPostId' => $publicId,
                'commentCurrentPath' => '/posts/' . $publicId,
                'commentReactionsList' => Reactions::all(),
                'commentReplyHighlight' => null,
                'commentParent' => $parentComment,
                'authUser' => $this->app->auth()->user(),
            ]);
            return $this->formJson(['html' => $html, 'id' => $commentRecord['public_id']], 201);
        }
        $this->app->session()->flash('success', 'Comment added.');
        return $this->redirect('/posts/' . $publicId . '#comment-' . $commentRecord['public_id']);
    }

    private function purgePostUploads(array $post): void
    {
        if (!empty($post['image_path'])) {
            $this->removeUpload($post['image_path']);
        }
        if (!empty($post['id'])) {
            $mediaItems = $this->media->listForPost((int)$post['id']);
            foreach ($mediaItems as $item) {
                $this->removeUpload($item['file_path'] ?? null);
            }
        }
        $snapshot = QuoteSnapshots::decode($post['quote_snapshot'] ?? null);
        QuoteSnapshots::purge($snapshot);
    }

    public function react(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to react.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/');
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if (!$this->validateCsrf($request)) {
            if ($request->wantsJson()) {
                return $this->formJson([], 409);
            }
            return $this->redirect('/posts/' . $publicId);
        }

        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post || !SpaceAccess::postVisibleTo($post, $this->app->auth()->user())) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $postId = (int)$post['id'];
        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            $space = $this->spaces->findById($spaceId);
            if (!$space || !SpaceAccess::canView($this->app->auth()->user(), $space, $this->spaces)) {
                $this->app->session()->flash('error', 'You do not have access to that space.');
                return $this->redirect('/posts/' . $publicId);
            }
            if ($this->spaces->userIsBanned((int)$this->app->auth()->id(), $spaceId)) {
                $this->app->session()->flash('error', 'You are banned from interacting in that space.');
                return $this->redirect('/posts/' . $publicId);
            }
        }

        $redirectPath = $this->resolveReturnPath((string)$request->input('return_to', ''), $publicId);

        return $this->applyReaction($request, $this->posts, $postId, $redirectPath);
    }

    public function reactComment(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Please sign in to react.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/');
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if (!$this->validateCsrf($request)) {
            if ($request->wantsJson()) {
                return $this->formJson([], 409);
            }
            return $this->redirect('/posts/' . $publicId);
        }

        if ($publicId === '') {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $commentIdentifier = trim((string)($params['commentId'] ?? ''));
        if ($commentIdentifier === '') {
            $this->app->session()->flash('error', 'Comment not found.');
            return $this->redirect('/posts/' . $publicId);
        }

        $comment = $this->comments->findByPublicId($commentIdentifier);
        if (!$comment && ctype_digit($commentIdentifier)) {
            $comment = $this->comments->findById((int)$commentIdentifier);
        }
        if (!$comment) {
            $this->app->session()->flash('error', 'Comment not found.');
            return $this->redirect('/posts/' . $publicId);
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post || !SpaceAccess::postVisibleTo($post, $this->app->auth()->user())) {
            return $this->view('errors/404', ['requestedPath' => '/posts/' . $publicId], 404);
        }

        $postId = (int)$post['id'];
        if ((int)$comment['post_id'] !== $postId) {
            $this->app->session()->flash('error', 'Comment not found.');
            return $this->redirect('/posts/' . $publicId);
        }

        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            $space = $this->spaces->findById($spaceId);
            if (!$space || !SpaceAccess::canView($this->app->auth()->user(), $space, $this->spaces)) {
                $this->app->session()->flash('error', 'You do not have access to that space.');
                return $this->redirect('/posts/' . $publicId);
            }
            if ($this->spaces->userIsBanned((int)$this->app->auth()->id(), $spaceId)) {
                $this->app->session()->flash('error', 'You are banned from interacting in that space.');
                return $this->redirect('/posts/' . $publicId);
            }
        }

        $redirectPath = $this->resolveCommentReturnPath(
            (string)$request->input('return_to', ''),
            $publicId,
            (string)$comment['public_id']
        );

        return $this->applyReaction($request, $this->comments, (int)$comment['id'], $redirectPath);
    }

    private function applyReaction(
        Request $request,
        PostRepository|CommentRepository $repository,
        int $targetId,
        string $redirectPath
    ): Response {
        $userId = (int)$this->app->auth()->id();
        $reaction = (string)$request->input('reaction', '');
        if ($request->input('action') === 'remove') {
            $repository->removeReaction($targetId, $userId);
        } elseif (Reactions::has($reaction)) {
            $repository->setReaction($targetId, $userId, $reaction);
        } elseif ($request->wantsJson()) {
            return $this->formJson([], 422);
        } else {
            $this->app->session()->flash('error', 'Unknown reaction.');
            return $this->redirect($redirectPath);
        }
        if (!$request->wantsJson()) {
            return $this->redirect($redirectPath);
        }
        return $this->formJson([
            'counts' => $repository->getReactionSummaries([$targetId])[$targetId]['breakdown'] ?? [],
            'selected' => $repository->getUserReactions([$targetId], $userId)[$targetId] ?? null,
        ]);
    }

    private function resolveReturnPath(string $candidate, string $publicId): string
    {
        if ($candidate !== '' && str_starts_with($candidate, '/')) {
            return $candidate;
        }
        return '/posts/' . $publicId;
    }

    private function resolveCommentReturnPath(string $candidate, string $publicId, string $commentPublicId): string
    {
        if ($candidate !== '' && str_starts_with($candidate, '/')) {
            return $candidate;
        }
        return '/posts/' . $publicId . '#comment-' . $commentPublicId;
    }

    /**
     * @param array<int, array<string, mixed>> $comments
     * @param array<int, array<string, mixed>> $summaries
     * @param array<int, string> $userReactions
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildCommentTree(array $comments, array $summaries, array $userReactions): array
    {
        $nodes = [];
        foreach ($comments as $comment) {
            $commentId = (int)$comment['id'];
            $nodes[$commentId] = [
                'comment' => $comment,
                'reactionSummary' => $summaries[$commentId] ?? ['total' => 0, 'breakdown' => []],
                'userReaction' => $userReactions[$commentId] ?? null,
                'children' => [],
            ];
        }

        $tree = [];
        foreach ($nodes as $commentId => &$node) {
            $parentId = $node['comment']['parent_comment_id'] ? (int)$node['comment']['parent_comment_id'] : null;
            if ($parentId && isset($nodes[$parentId])) {
                $nodes[$parentId]['children'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        unset($node);

        return $tree;
    }
}
