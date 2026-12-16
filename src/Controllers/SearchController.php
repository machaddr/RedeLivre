<?php

namespace RedeLivre\Controllers;

use RedeLivre\Support\NetworkSearch;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\UserRepository;

final class SearchController extends Controller
{
    public function mentions(Request $request): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) {
            return Response::json(['profiles' => []], 401);
        }
        $prefix = $request->query('q');
        $results = is_string($prefix)
            ? (new UserRepository($this->app->db()))->mentionSuggestions(strtolower($prefix), (int)$user['id'])
            : [];
        return Response::json(['profiles' => $results])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, array $params = []): Response
    {
        $query = NetworkSearch::query($request->query('q'));
        $authUser = $this->app->auth()->user();
        $type = $request->query('type');
        $type = in_array($type, NetworkSearch::TYPES, true) ? $type : 'all';
        $results = (new NetworkSearch($this->app->db()))->find(
            $query, $authUser ? (int)$authUser['id'] : null, NetworkSearch::types($type), $type === 'all' ? 12 : 50
        );

        return $this->view('search/index', [
            'query' => $query,
            'type' => $type,
            'results' => $results,
            'authUser' => $authUser,
            'title' => __('nav.search_label') . ($query === '' ? '' : ' · ' . $query),
        ])->header('Cache-Control', 'private, no-store');
    }
}
