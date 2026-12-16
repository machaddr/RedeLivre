<?php

declare(strict_types=1);

namespace RedeLivre\Controllers;

use DomainException;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Moderation\ContentReports;
use RedeLivre\Moderation\ReportHistory;
use RedeLivre\Moderation\ReportTarget;

final class ReportController extends Controller
{
    public function history(Request $request): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) return $this->redirect('/login');
        $history = (new ReportHistory($this->app->db()))->page($request, $user);
        return $this->view('reports/history', [
            'rows' => $history['data'], 'meta' => $history['meta'],
            'success' => $this->app->session()->getFlash('success'),
            'error' => $this->app->session()->getFlash('error'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, array $params = []): Response
    {
        $user = $this->app->auth()->user();
        if (!$user || !$this->validateCsrf($request)) return Response::make('Forbidden', 403);
        $id = ctype_digit((string)$params['id']) ? (int)$params['id'] : 0;
        try {
            (new ReportHistory($this->app->db()))->update((int)$user['id'], $id, $request->all());
            $this->app->session()->flash('success', __('reports.updated') . ' #' . $id);
        } catch (DomainException $error) {
            $this->app->session()->flash('error', __($error->getMessage()));
        }
        $filters = array_filter($request->inputs(['status','kind','reason','q','order','page']), 'is_string');
        return $this->redirect('/reports' . ($filters ? '?' . http_build_query($filters) : '') . '#case-' . $id);
    }

    public function create(Request $request): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) return $this->redirect('/login');
        $kind = $request->query('kind');
        $key = $request->query('key');
        $target = is_string($kind) && is_string($key)
            ? ReportTarget::find($this->app->db(), $user, $kind, $key) : null;
        if (!$target) return Response::make(__('reports.missing'), 404);
        return $this->view('reports/new', compact('kind', 'key', 'target'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) return $this->redirect('/login');
        if (!$this->validateCsrf($request)) return Response::make('Forbidden', 403);
        $kind = $request->input('kind');
        $key = $request->input('key');
        if (!is_string($kind) || !is_string($key)) return Response::make(__('reports.missing'), 404);
        try {
            $id = (new ContentReports($this->app))->submit($user, $kind, $key, $request->all());
            $this->app->session()->flash('success', __('reports.sent') . ' #' . $id);
            return $this->redirect('/reports');
        } catch (DomainException $error) {
            $target = ReportTarget::find($this->app->db(), $user, $kind, $key);
            if (!$target) return Response::make(__('reports.missing'), 404);
            return $this->view('reports/new', compact('kind', 'key', 'target') + [
                'error' => __($error->getMessage()),
                'reason' => $request->input('reason'),
                'details' => is_string($request->input('details')) ? mb_substr($request->input('details'), 0, 1000) : '',
            ], 422)->header('Cache-Control', 'private, no-store');
        }
    }

    public function review(Request $request, array $params = []): Response
    {
        $user = $this->app->auth()->user();
        if (empty($user['is_admin']) || !$this->validateCsrf($request)) return Response::make('Forbidden', 403);
        try {
            $id = ctype_digit((string)$params['id']) ? (int)$params['id'] : 0;
            (new ContentReports($this->app))->review($user, $id, $request->all());
            $this->app->session()->flash('success', __('reports.updated') . ' #' . $id);
        } catch (DomainException $e) {
            $this->app->session()->flash('error', __($e->getMessage()));
        }
        $filters = array_filter($request->inputs(['kind', 'reason', 'status', 'page']), 'is_string');
        return $this->redirect('/admin/settings?' . http_build_query(['section' => 'reports'] + $filters));
    }
}
