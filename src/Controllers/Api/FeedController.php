<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\PostMediaRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\Api\Formatter;
use RedeLivre\Support\Reactions;
use RedeLivre\Support\SpaceAccess;

final class FeedController extends ApiController
{
    private PostRepository $posts;
    private PostMediaRepository $media;
    private SpaceRepository $spaces;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->posts = new PostRepository($this->app->db());
        $this->media = new PostMediaRepository($this->app->db());
        $this->spaces = new SpaceRepository($this->app->db());
    }

    public function feed(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'feed:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $limit = (int)$request->query('limit', 20);
        $limit = max(5, min(50, $limit));

        $requestedType = strtolower((string)$request->query('type', ''));
        $explicitType = in_array($requestedType, ['followers', 'recent', 'spaces'], true) ? $requestedType : null;

        $viewer = $auth['user'];
        if ($explicitType === 'recent') {
            $rows = $this->posts->listRecent($limit);
        } elseif ($explicitType === 'spaces') {
            $rows = $this->posts->listFollowedSpacesFeed((int)$viewer['id'], $limit);
        } else {
            $rows = $this->posts->listFollowedFeed((int)$viewer['id'], $limit);
            if (empty($rows)) {
                $rows = $explicitType === 'followers' ? [] : $this->posts->listRecent($limit);
            }
        }

        $accessible = SpaceAccess::visiblePosts($viewer, $rows, $this->spaces);
        $postIds = array_column($accessible, 'id');

        $mediaByPost = !empty($postIds) ? $this->media->listForPosts($postIds) : [];
        $boostCounts = !empty($postIds) ? $this->posts->getBoostCounts($postIds) : [];
        $viewerBoosts = !empty($postIds) ? $this->posts->getUserBoostMap($postIds, (int)$viewer['id']) : [];

        $visible = [];
        foreach ($accessible as $row) {
            $postId = (int)$row['id'];
            if (!empty($mediaByPost[$postId])) {
                $row['media'] = $mediaByPost[$postId];
            }
            $row['boost_count'] = $boostCounts[$postId] ?? 0;
            $row['viewer_has_boosted'] = !empty($viewerBoosts[$postId]);
            if (!isset($row['feed_event_type'])) {
                $row['feed_event_type'] = 'post';
            }
            if (!isset($row['feed_event_at'])) {
                $row['feed_event_at'] = $row['published_at'] ?? null;
            }
            $visible[] = Formatter::post($row);
        }

        if (!empty($postIds)) {
            $summaries = $this->posts->getReactionSummaries($postIds);
            $viewerReactions = $this->posts->getUserReactions($postIds, (int)$viewer['id']);
            foreach ($visible as &$post) {
                $postId = (int)$post['id'];
                $post['reactions'] = $summaries[$postId] ?? ['total' => 0, 'breakdown' => []];
                $post['viewer_reaction'] = $viewerReactions[$postId] ?? null;
            }
            unset($post);
        }

        return $this->json([
            'data' => $visible,
            'meta' => [
                'limit' => $limit,
                'count' => count($visible),
                'available_reactions' => Reactions::all(),
            ],
        ]);
    }
}
