<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Documents\ApiUploadSlot;
use RedeLivre\Documents\ConversationFile;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\CommentRepository;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\Api\Formatter;
use RedeLivre\Support\QuoteSnapshots;
use RedeLivre\Support\SpaceAccess;
use RedeLivre\Support\Reactions;
use RedeLivre\Models\StatsRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Support\Mentions;

final class PostController extends ApiController
{
    private PostRepository $posts;
    private CommentRepository $comments;
    private SpaceRepository $spaces;
    private StatsRepository $stats;
    private PostMediaRepository $media;
    private NotificationRepository $notifications;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->posts = new PostRepository($this->app->db());
        $this->comments = new CommentRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
        $this->stats = new StatsRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->notifications = new NotificationRepository($this->app->db());
    }

    public function show(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            $preserved = $this->posts->findBoostSnapshotByPublicId($publicId);
            if ($preserved) {
                $snapshot = $preserved['snapshot'];
                $virtualPost = [
                    'id' => (int)$preserved['source_post_id'],
                    'public_id' => $publicId,
                    'title' => $snapshot['title'] ?? '[deleted post]',
                    'body' => $snapshot['body'] ?? '',
                    'visibility' => 'public',
                    'published_at' => $snapshot['published_at'] ?? $preserved['created_at'],
                    'updated_at' => $preserved['source_deleted_at'] ?? $preserved['snapshot_refreshed_at'] ?? null,
                    'image_path' => $snapshot['image_path'] ?? null,
                    'username' => $snapshot['username'] ?? null,
                    'display_name' => $snapshot['display_name'] ?? null,
                    'profile_image_path' => $snapshot['profile_image_path'] ?? null,
                    'space_slug' => $snapshot['space_slug'] ?? null,
                    'space_name' => $snapshot['space_name'] ?? null,
                    'comments_count' => 0,
                    'media' => $snapshot['media'] ?? [],
                    'feed_event_type' => 'boost',
                    'boost_username' => $preserved['boost_username'] ?? null,
                    'boost_display_name' => $preserved['boost_display_name'] ?? null,
                    'boost_profile_image_path' => $preserved['boost_profile_image_path'] ?? null,
                    'feed_event_at' => $preserved['created_at'] ?? null,
                    'source_deleted' => true,
                ];
                $viewerId = (int)$auth['user']['id'];
                $summary = $this->posts->getBoostSummary((int)$preserved['source_post_id'], 5);
                $virtualPost['boost_count'] = $summary['total'];
                $virtualPost['boost_recent'] = $summary['recent'];
                $virtualPost['viewer_has_boosted'] = $this->posts->userHasBoosted((int)$preserved['source_post_id'], $viewerId);
                $postPayload = Formatter::post($virtualPost, true);
                $postPayload['reactions'] = ['total' => 0, 'breakdown' => []];
                $postPayload['viewer_reaction'] = null;

                return $this->json([
                    'post' => $postPayload,
                    'comments' => [],
                    'meta' => [
                        'available_reactions' => Reactions::all(),
                        'viewer_can_manage' => false,
                    ],
                ]);
            }
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to view this post.');
        }

        $postId = (int)$post['id'];
        if ((int)$post['user_id'] !== (int)$auth['user']['id']) {
            $this->stats->recordPostImpression($postId, (int)$auth['user']['id']);
        }

        $post = $this->attachBoostMetadata($post, $auth['user'], true);
        $post['media_records'] = $this->media->listForPost($postId);
        $postPayload = Formatter::post($post, true);
        $postPayload['reactions'] = $this->posts->getReactionSummary($postId);
        $postPayload['viewer_reaction'] = $this->posts->getUserReaction($postId, (int)$auth['user']['id']);

        $commentRows = $this->comments->listForPost($postId);
        $commentIds = array_map(static fn ($row) => (int)$row['id'], $commentRows);
        $commentSummaries = $this->comments->getReactionSummaries($commentIds);
        $viewerReactions = $this->comments->getUserReactions($commentIds, (int)$auth['user']['id']);

        $comments = [];
        foreach ($commentRows as $row) {
            $formatted = Formatter::comment($row, $publicId);
            $cid = (int)$row['id'];
            $formatted['reactions'] = $commentSummaries[$cid] ?? ['total' => 0, 'breakdown' => []];
            $formatted['viewer_reaction'] = $viewerReactions[$cid] ?? null;
            $comments[] = $formatted;
        }

        $viewerId = (int)$auth['user']['id'];
        if ((int)$post['user_id'] === $viewerId && !empty($commentRows)) {
            $latestCommentId = null;
            foreach ($commentRows as $row) {
                $latestCommentId = max($latestCommentId ?? 0, (int)$row['id']);
            }
            if ($latestCommentId !== null) {
                $this->notifications->recordCommentRead($postId, $viewerId, $latestCommentId);
            }
        } elseif ((int)$post['user_id'] !== $viewerId) {
            $this->notifications->recordUserPostRead((int)$post['user_id'], $viewerId, $postId);
        }

        return $this->json([
            'post' => $postPayload,
            'comments' => $comments,
            'meta' => [
                'available_reactions' => Reactions::all(),
                'viewer_can_manage' => $this->canManagePost($post, $auth['user']),
            ],
        ]);
    }

    public function create(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $contentType = strtolower((string)$request->header('Content-Type', ''));
        $isMultipart = str_contains($contentType, 'multipart/form-data');
        $imagePath = null;
        $mediaItems = [];
        $folderSlug = null;

        if ($isMultipart) {
            $title = trim((string)$request->input('title', ''));
            $body = trim((string)$request->input('body', ''));
            $spaceValue = $request->input('space_slug');
            $spaceSlug = is_string($spaceValue) ? strtolower(trim($spaceValue)) : null;
            if ($spaceSlug === '') {
                $spaceSlug = null;
            }
            $visibility = strtolower((string)$request->input('visibility', 'public'));
            $folderValue = $request->input('folder_slug');
            $folderSlug = is_string($folderValue) ? strtolower(trim($folderValue)) : null;
            if ($folderSlug === '') {
                $folderSlug = null;
            }
        } else {
            $payload = $this->requireJsonBody($request);
            if ($payload instanceof Response) {
                return $payload;
            }

            $title = trim((string)($payload['title'] ?? ''));
            $body = trim((string)($payload['body'] ?? ''));
            $spaceSlug = isset($payload['space_slug']) ? strtolower(trim((string)$payload['space_slug'])) : null;
            $visibility = strtolower((string)($payload['visibility'] ?? 'public'));
            $folderSlug = isset($payload['folder_slug']) ? strtolower(trim((string)$payload['folder_slug'])) : null;
        }

        if ($title === '' || mb_strlen($title) > 200) {
            return $this->badRequest('Title is required and limited to 200 characters.');
        }

        if ($body === '' || mb_strlen($body) > 5000) {
            return $this->badRequest('Body is required and limited to 5000 characters.');
        }

        if (!in_array($visibility, ['public', 'unlisted', 'private'], true)) {
            $visibility = 'public';
        }

        $spaceId = null;
        $space = null;
        if ($spaceSlug) {
            $space = $this->spaces->findBySlug($spaceSlug);
            if (!$space) {
                return $this->badRequest('Space not found.');
            }
            if (!SpaceAccess::canView($auth['user'], $space, $this->spaces)) {
                return $this->forbidden('You do not have access to that space.');
            }
            if (!empty($space['archived'])) {
                return $this->forbidden('This space is archived. Posting is disabled.');
            }
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], (int)$space['id'])) {
                return $this->forbidden('You are banned from that space.');
            }
            $spaceId = (int)$space['id'];
        }

        $folderId = null;
        if ($folderSlug !== null && $folderSlug !== '') {
            if ($spaceId === null) {
                return $this->badRequest('Select a space before assigning a folder.');
            }
            $folder = $this->spaces->findFolderBySlug($spaceId, $folderSlug);
            if (!$folder) {
                return $this->badRequest('Folder not found.');
            }
            $folderId = (int)$folder['id'];
        }

        $quotePostInput = null;
        $quoteSnapshot = null;
        if ($isMultipart) {
            $rawQuote = $request->input('quote_post');
            $quotePostInput = is_string($rawQuote) ? trim($rawQuote) : null;
        } else {
            $quotePostInput = isset($payload['quote_post']) ? trim((string)$payload['quote_post']) : null;
        }
        $quotedPostId = null;
        if (!empty($quotePostInput)) {
            $quoteSource = $this->posts->findByPublicId($quotePostInput);
            if (!$quoteSource || !$this->canQuotePost($quoteSource)) {
                return $this->badRequest('That post cannot be reposted.');
            }
            $quoteResolved = $this->resolveQuoteTarget($quoteSource);
            $quotedPostId = (int)$quoteResolved['id'];
            $quoteSnapshot = QuoteSnapshots::capture($quoteResolved, $this->media);
        }

        $file = null;
        if ($isMultipart && ($request->file('attachment') || $request->input('upload_receipt') !== null)) {
            if ($request->file('image') || $request->file('media')) {
                return $this->badRequest(__('files.choose'));
            }
            try {
                $file = ConversationFile::inspect(ApiUploadSlot::attachment($request, $auth, 'posts'));
                if (!$file) return $this->badRequest(__('files.failure'));
            } catch (\Throwable) {
                return $this->badRequest(__('documents.unsupported'));
            }
        } elseif ($isMultipart) {
            $upload = $this->handleImageUpload($request->file('image'), 'posts');
            if (!$upload['ok']) {
                return $this->badRequest($upload['message'] ?? 'Image upload failed.');
            }
            $imagePath = $upload['path'];

            $mediaUpload = $this->handleMediaUploads($request->file('media'), 'post-media');
            if (!$mediaUpload['ok']) {
                if ($imagePath) {
                    $this->removeUpload($imagePath);
                }
                return $this->badRequest($mediaUpload['message'] ?? 'Media upload failed.');
            }
            $mediaItems = $mediaUpload['items'];
        }

        $record = ConversationFile::publish(
            $this->app->db(), $file,
            fn() => $this->posts->create(
                (int)$auth['user']['id'],
                $spaceId,
                $title,
                $body,
                $visibility,
                $imagePath,
                $folderId,
                $quotedPostId,
                $quoteSnapshot
            ),
            static fn(array $post) => $post['public_id']
        );
        $this->posts->assignFederatedId($record['id'], (string)$this->app->config('federation.node_id', 'local'));
        if (!empty($mediaItems)) {
            $attachments = [];
            foreach ($mediaItems as $index => $item) {
                $attachments[] = [
                    'media_type' => $item['media_type'],
                    'mime_type' => $item['mime_type'],
                    'file_path' => $item['path'],
                    'sort_order' => $index,
                    'duration_seconds' => null,
                ];
            }
            $this->media->attachMany($record['id'], $attachments);
        }
        $this->app->audit()->log((int)$auth['user']['id'], 'api.post.create', [
            'post_id' => $record['id'],
            'space_id' => $spaceId,
            'folder_id' => $folderId,
        ]);

        $mentionTargets = Mentions::fromPost($title, $body);
        if (!empty($mentionTargets)) {
            $this->notifications->recordMentionsByUsernames(
                (int)$auth['user']['id'],
                $mentionTargets,
                (int)$record['id']
            );
        }

        $fresh = $this->posts->findById($record['id']);
        if (!$fresh) {
            return $this->serverError('Post created but could not be loaded.');
        }
        $fresh['media_records'] = $this->media->listForPost($record['id']);
        $fresh = $this->attachBoostMetadata($fresh, $auth['user']);

        return $this->json([
            'post' => Formatter::post($fresh, true),
        ], 201);
    }

    public function update(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canManagePost($post, $auth['user'])) {
            return $this->forbidden('You do not have permission to edit this post.');
        }

        $title = trim((string)($payload['title'] ?? ''));
        $body = trim((string)($payload['body'] ?? ''));
        $visibilityValue = strtolower((string)($payload['visibility'] ?? $post['visibility'] ?? 'public'));
        $visibility = in_array($visibilityValue, ['public', 'unlisted', 'private'], true) ? $visibilityValue : ($post['visibility'] ?? 'public');
        $folderSlugValue = isset($payload['folder_slug']) ? strtolower(trim((string)$payload['folder_slug'])) : '';
        $folderSlug = $folderSlugValue !== '' ? $folderSlugValue : null;

        if ($title === '' || mb_strlen($title) > 200) {
            return $this->badRequest('Title is required and limited to 200 characters.');
        }

        if ($body === '' || mb_strlen($body) > 5000) {
            return $this->badRequest('Body is required and limited to 5000 characters.');
        }

        $folderId = null;
        if (!empty($post['space_id'])) {
            $space = $this->spaces->findById((int)$post['space_id']);
            if (!$space) {
                return $this->badRequest('Space not found.');
            }
            if ($folderSlug !== null) {
                $folder = $this->spaces->findFolderBySlug((int)$space['id'], $folderSlug);
                if (!$folder) {
                    return $this->badRequest('Folder not found.');
                }
                $folderId = (int)$folder['id'];
            }
        } elseif ($folderSlug !== null) {
            return $this->badRequest('Folders can only be used inside spaces.');
        }

        $postId = (int)$post['id'];
        $this->posts->updateContent($postId, $title, $body, $visibility);
        $this->posts->assignFolder($postId, !empty($post['space_id']) ? $folderId : null);
        $mentionTargets = Mentions::fromPost($title, $body);
        if (!empty($mentionTargets)) {
            $this->notifications->recordMentionsByUsernames(
                (int)$auth['user']['id'],
                $mentionTargets,
                $postId
            );
        }
        $this->app->audit()->log((int)$auth['user']['id'], 'api.post.update', [
            'post_id' => $postId,
            'folder_id' => $folderId,
        ]);

        $fresh = $this->posts->findById($postId);
        if (!$fresh) {
            return $this->serverError('Post updated but could not be loaded.');
        }
        $fresh['media_records'] = $this->media->listForPost($postId);
        $fresh = $this->attachBoostMetadata($fresh, $auth['user'], true);
        QuoteSnapshots::refreshDependents($fresh, $this->posts, $this->media);
        $this->posts->refreshBoostSnapshots($fresh);

        return $this->json([
            'post' => Formatter::post($fresh, true),
        ]);
    }

    public function listComments(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to view that post.');
        }

        $postId = (int)$post['id'];
        $commentRows = $this->comments->listForPost($postId);
        $commentIds = array_map(static fn ($row) => (int)$row['id'], $commentRows);
        $summaries = $this->comments->getReactionSummaries($commentIds);
        $viewerReactions = $this->comments->getUserReactions($commentIds, (int)$auth['user']['id']);

        $data = [];
        foreach ($commentRows as $row) {
            $formatted = Formatter::comment($row, $publicId);
            $cid = (int)$row['id'];
            $formatted['reactions'] = $summaries[$cid] ?? ['total' => 0, 'breakdown' => []];
            $formatted['viewer_reaction'] = $viewerReactions[$cid] ?? null;
            $data[] = $formatted;
        }

        return $this->json([
            'comments' => $data,
            'meta' => [
                'count' => count($data),
                'available_reactions' => Reactions::all(),
            ],
        ]);
    }

    public function createComment(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $multipart = str_contains(strtolower((string)$request->header('Content-Type')), 'multipart/form-data');
        $payload = $multipart ? $request->inputs(['body', 'parent_id']) : $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        $postId = (int)$post['id'];
        $parentIdentifier = trim((string)($payload['parent_id'] ?? ''));
        $parentId = null;

        if ($parentIdentifier !== '') {
            $parentComment = $this->comments->findByPublicId($parentIdentifier);
            if (!$parentComment && ctype_digit($parentIdentifier)) {
                $parentComment = $this->comments->findById((int)$parentIdentifier);
            }
            if (!$parentComment || (int)$parentComment['post_id'] !== $postId) {
                return $this->badRequest('Unable to reply to that comment.');
            }
            $parentId = (int)$parentComment['id'];
        }

        $body = trim((string)($payload['body'] ?? ''));
        try {
            $file = $multipart ? ConversationFile::inspect(ApiUploadSlot::attachment($request, $auth, 'posts')) : null;
        } catch (\Throwable) {
            return $this->badRequest(__('documents.unsupported'));
        }
        if (($body === '' && !$file) || mb_strlen($body) > 3000) {
            return $this->badRequest(__('files.comment'));
        }

        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
        }

        $record = ConversationFile::publish(
            $this->app->db(), $file,
            fn() => $this->comments->create($postId, (int)$auth['user']['id'], $parentId, $body),
            static fn(array $record) => ConversationFile::commentKey($record['public_id'])
        );
        $this->comments->assignFederatedId($record['id'], (string)$this->app->config('federation.node_id', 'local'));
        $this->app->audit()->log((int)$auth['user']['id'], 'api.comment.create', [
            'post_id' => $postId,
            'comment_id' => $record['id'],
        ]);

        $fresh = $this->comments->findById($record['id']);
        if (!$fresh) {
            return $this->serverError('Comment created but could not be loaded.');
        }

        $comment = Formatter::comment($fresh, $publicId);
        $comment['reactions'] = ['total' => 0, 'breakdown' => []];
        $comment['viewer_reaction'] = null;

        $commentMentions = Mentions::extract($body);
        if (!empty($commentMentions)) {
            $this->notifications->recordMentionsByUsernames(
                (int)$auth['user']['id'],
                $commentMentions,
                $postId,
                (int)$record['id']
            );
        }

        return $this->json([
            'comment' => $comment,
        ], 201);
    }

    public function setReaction(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
        }

        $reaction = (string)($payload['reaction'] ?? '');
        if (!Reactions::has($reaction)) {
            return $this->badRequest('Unknown reaction.');
        }

        $postId = (int)$post['id'];
        $userId = (int)$auth['user']['id'];
        $this->posts->setReaction($postId, $userId, $reaction);
        $summary = $this->posts->getReactionSummary($postId);
        $viewerReaction = $this->posts->getUserReaction($postId, $userId);

        $this->app->audit()->log($userId, 'api.post.react', [
            'post_id' => $postId,
            'reaction' => $reaction,
        ]);

        $post['media_records'] = $this->media->listForPost($postId);
        $post = $this->attachBoostMetadata($post, $auth['user']);
        $postPayload = Formatter::post($post, true);
        $postPayload['reactions'] = $summary;
        $postPayload['viewer_reaction'] = $viewerReaction;

        return $this->json([
            'post' => $postPayload,
            'meta' => [
                'available_reactions' => Reactions::all(),
            ],
        ]);
    }

    public function removeReaction(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
        }

        $postId = (int)$post['id'];
        $userId = (int)$auth['user']['id'];
        $this->posts->removeReaction($postId, $userId);

        $summary = $this->posts->getReactionSummary($postId);
        $viewerReaction = $this->posts->getUserReaction($postId, $userId);

        $this->app->audit()->log($userId, 'api.post.react_remove', [
            'post_id' => $postId,
        ]);

        $post['media_records'] = $this->media->listForPost($postId);
        $post = $this->attachBoostMetadata($post, $auth['user']);
        $postPayload = Formatter::post($post, true);
        $postPayload['reactions'] = $summary;
        $postPayload['viewer_reaction'] = $viewerReaction;

        return $this->json([
            'post' => $postPayload,
            'meta' => [
                'available_reactions' => Reactions::all(),
            ],
        ]);
    }

    public function setCommentReaction(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        $commentIdentifier = trim((string)($params['commentId'] ?? ''));
        if ($publicId === '' || $commentIdentifier === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
        }

        $comment = $this->comments->findByPublicId($commentIdentifier);
        if (!$comment && ctype_digit($commentIdentifier)) {
            $comment = $this->comments->findById((int)$commentIdentifier);
        }
        if (!$comment || (int)$comment['post_id'] !== (int)$post['id']) {
            return $this->notFound('Comment not found.');
        }

        $reaction = (string)($payload['reaction'] ?? '');
        if (!Reactions::has($reaction)) {
            return $this->badRequest('Unknown reaction.');
        }

        $commentId = (int)$comment['id'];
        $userId = (int)$auth['user']['id'];
        $this->comments->setReaction($commentId, $userId, $reaction);
        $summary = $this->comments->getReactionSummary($commentId);
        $viewerMap = $this->comments->getUserReactions([$commentId], $userId);

        $this->app->audit()->log($userId, 'api.comment.react', [
            'comment_id' => $commentId,
            'post_id' => (int)$post['id'],
            'reaction' => $reaction,
        ]);

        $fresh = $this->comments->findById($commentId) ?: $comment;
        $formatted = Formatter::comment($fresh, $publicId);
        $formatted['reactions'] = $summary;
        $formatted['viewer_reaction'] = $viewerMap[$commentId] ?? $reaction;

        return $this->json([
            'comment' => $formatted,
            'meta' => [
                'available_reactions' => Reactions::all(),
            ],
        ]);
    }

    public function removeCommentReaction(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        $commentIdentifier = trim((string)($params['commentId'] ?? ''));
        if ($publicId === '' || $commentIdentifier === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
        }

        $comment = $this->comments->findByPublicId($commentIdentifier);
        if (!$comment && ctype_digit($commentIdentifier)) {
            $comment = $this->comments->findById((int)$commentIdentifier);
        }
        if (!$comment || (int)$comment['post_id'] !== (int)$post['id']) {
            return $this->notFound('Comment not found.');
        }

        $commentId = (int)$comment['id'];
        $userId = (int)$auth['user']['id'];
        $this->comments->removeReaction($commentId, $userId);

        $summary = $this->comments->getReactionSummary($commentId);
        $viewerMap = $this->comments->getUserReactions([$commentId], $userId);

        $this->app->audit()->log($userId, 'api.comment.react_remove', [
            'comment_id' => $commentId,
            'post_id' => (int)$post['id'],
        ]);

        $fresh = $this->comments->findById($commentId) ?: $comment;
        $formatted = Formatter::comment($fresh, $publicId);
        $formatted['reactions'] = $summary;
        $formatted['viewer_reaction'] = $viewerMap[$commentId] ?? null;

        return $this->json([
            'comment' => $formatted,
            'meta' => [
                'available_reactions' => Reactions::all(),
            ],
        ]);
    }

    public function boost(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        $space = null;
        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
            $space = $this->spaces->findById($spaceId);
        }

        if (!$this->canBoostPost($post, $space)) {
            return $this->badRequest('This post cannot be boosted.');
        }

        $postId = (int)$post['id'];
        $userId = (int)$auth['user']['id'];
        $mediaAttachments = $this->media->listForPost($postId);
        $snapshot = QuoteSnapshots::capture($post, $this->media, $mediaAttachments);
        $this->posts->createBoost($postId, $userId, $snapshot, (string)$post['public_id']);
        $this->app->audit()->log($userId, 'api.post.boost', [
            'post_id' => $postId,
        ]);

        $post['media_records'] = $this->media->listForPost($postId);
        $post = $this->attachBoostMetadata($post, $auth['user']);

        return $this->json([
            'post' => Formatter::post($post, true),
            'meta' => [
                'message' => 'Post boosted.',
            ],
        ]);
    }

    public function removeBoost(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canViewPost($auth['user'], $post)) {
            return $this->forbidden('You do not have permission to interact with that post.');
        }

        $space = null;
        if (!empty($post['space_id'])) {
            $spaceId = (int)$post['space_id'];
            if ($this->spaces->userIsBanned((int)$auth['user']['id'], $spaceId)) {
                return $this->forbidden('You are banned from interacting in that space.');
            }
            $space = $this->spaces->findById($spaceId);
        }

        if (!$this->canBoostPost($post, $space)) {
            return $this->badRequest('This post cannot be boosted.');
        }

        $postId = (int)$post['id'];
        $userId = (int)$auth['user']['id'];
        $this->posts->removeBoost($postId, $userId);
        $this->app->audit()->log($userId, 'api.post.boost_remove', [
            'post_id' => $postId,
        ]);

        $post['media_records'] = $this->media->listForPost($postId);
        $post = $this->attachBoostMetadata($post, $auth['user']);

        return $this->json([
            'post' => Formatter::post($post, true),
            'meta' => [
                'message' => 'Boost removed.',
            ],
        ]);
    }

    public function moderate(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (empty($post['space_id'])) {
            return $this->badRequest('Only posts inside spaces can be moderated.');
        }

        if (!$this->canManagePost($post, $auth['user'])) {
            return $this->forbidden('You do not have permission to moderate this post.');
        }

        $action = strtolower((string)($payload['action'] ?? ''));
        if ($action !== 'move_post') {
            return $this->badRequest('Unknown moderation action.');
        }

        $folderValue = $payload['folder_slug'] ?? $payload['target_folder'] ?? null;
        $folderSlug = is_string($folderValue) ? strtolower(trim($folderValue)) : null;
        if ($folderSlug === '') {
            $folderSlug = null;
        }

        $postId = (int)$post['id'];
        $spaceId = (int)$post['space_id'];
        $targetFolderId = null;
        $targetFolderName = null;
        if ($folderSlug !== null) {
            $folder = $this->spaces->findFolderBySlug($spaceId, $folderSlug);
            if (!$folder) {
                return $this->badRequest('Folder not found.');
            }
            $targetFolderId = (int)$folder['id'];
            $targetFolderName = (string)($folder['name'] ?? $folder['slug'] ?? '');
        }

        $currentSlug = isset($post['folder_slug']) && $post['folder_slug'] !== '' ? strtolower((string)$post['folder_slug']) : null;
        $post['media_records'] = $this->media->listForPost($postId);
        if ($currentSlug === $folderSlug) {
            return $this->json([
                'post' => Formatter::post($post, true),
                'meta' => [
                    'message' => 'Post already in that folder.',
                ],
            ]);
        }

        $this->posts->assignFolder($postId, $targetFolderId);
        $this->app->audit()->log((int)$auth['user']['id'], 'api.post.moderate_move', [
            'post_id' => $postId,
            'space_id' => $spaceId,
            'folder_id' => $targetFolderId,
        ]);

        $fresh = $this->posts->findById($postId) ?: $post;
        $fresh['media_records'] = $this->media->listForPost($postId);
        $fresh = $this->attachBoostMetadata($fresh, $auth['user']);
        $message = $targetFolderName
            ? 'Post moved to ' . $targetFolderName . '.'
            : 'Post moved to All discussions.';

        return $this->json([
            'post' => Formatter::post($fresh, true),
            'meta' => [
                'message' => $message,
            ],
        ]);
    }

    public function delete(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $publicId = trim((string)($params['id'] ?? ''));
        if ($publicId === '') {
            return $this->notFound();
        }

        $post = $this->posts->findByPublicId($publicId);
        if (!$post) {
            return $this->notFound();
        }

        if (!$this->canManagePost($post, $auth['user'])) {
            return $this->forbidden('You do not have permission to delete this post.');
        }

        $postId = (int)$post['id'];
        $this->posts->refreshBoostSnapshots($post);
        $this->posts->markBoostSourceDeleted($postId);
        $this->removeUpload($post['image_path'] ?? null);
        $this->posts->deleteById($postId);
        $this->app->audit()->log((int)$auth['user']['id'], 'api.post.delete', [
            'post_id' => $postId,
        ]);

        return $this->json([
            'deleted' => true,
        ]);
    }

    private function canViewPost(array $viewer, array $post): bool
    {
        if (!SpaceAccess::postVisibleTo($post, $viewer)) {
            return false;
        }
        if (empty($post['space_id'])) {
            return true;
        }
        $space = $this->spaces->findById((int)$post['space_id']);
        if (!$space) {
            return false;
        }
        return SpaceAccess::canView($viewer, $space, $this->spaces);
    }

    private function canManagePost(array $post, array $viewer): bool
    {
        $viewerId = (int)$viewer['id'];
        if ((int)$post['user_id'] === $viewerId) {
            return true;
        }
        if (!empty($post['space_id'])) {
            return $this->spaces->userIsAdministrator($viewerId, (int)$post['space_id']);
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

    private function attachBoostMetadata(array $post, array $viewer, bool $withRecent = false): array
    {
        $postId = (int)$post['id'];
        if ($withRecent) {
            $summary = $this->posts->getBoostSummary($postId, 5);
            $post['boost_count'] = $summary['total'];
            $post['boost_recent'] = $summary['recent'];
        } else {
            $counts = $this->posts->getBoostCounts([$postId]);
            $post['boost_count'] = $counts[$postId] ?? 0;
        }
        $post['viewer_has_boosted'] = $this->posts->userHasBoosted($postId, (int)$viewer['id']);
        return $post;
    }
}
