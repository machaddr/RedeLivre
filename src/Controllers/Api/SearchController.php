<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Support\Api\Formatter;
use RedeLivre\Support\NetworkSearch;
use RedeLivre\Support\Markdown;

final class SearchController extends ApiController
{
    public function search(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'search:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $query = NetworkSearch::query($request->query('q'));
        if ($query === '') {
            return $this->badRequest('Query parameter "q" is required.');
        }

        $limit = (int)$request->query('limit', 12);
        $limit = max(1, min(50, $limit));

        $requestedTypes = NetworkSearch::types($request->query('type'));
        $viewerId = (int)$auth['user']['id'];
        $results = (new NetworkSearch($this->app->db()))->find($query, $viewerId, $requestedTypes, $limit);
        $results['users'] = array_map(static fn(array $user) => Formatter::userSummary($user) + [
            'bio' => Markdown::summary((string)$user['bio'], 150),
            'node' => $user['federation_node_id'],
        ], $results['users']);
        $results['spaces'] = array_map([Formatter::class, 'space'], $results['spaces']);
        $results['posts'] = array_map(static function (array $post) {
            $summary = Formatter::post($post);
            $summary['excerpt'] = Markdown::summary($post['body'], 180);
            return $summary;
        }, $results['posts']);
        $results['newsletters'] = array_map(static function (array $row) use ($viewerId) {
            $row['can_manage'] = (int)$row['owner_id'] === $viewerId;
            return Formatter::newsletter($row);
        }, $results['newsletters']);

        return $this->json([
            'query' => $query,
            'types' => $requestedTypes,
            'limit' => $limit,
            'results' => $results,
        ]);
    }
}
