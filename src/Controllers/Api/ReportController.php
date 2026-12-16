<?php

declare(strict_types=1);

namespace RedeLivre\Controllers\Api;

use DomainException;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Moderation\ContentReports;
use RedeLivre\Moderation\ReportHistory;

final class ReportController extends ApiController
{
    public function submit(Request $request, array $params = []): Response
    {
        $kind = (string)($params['kind'] ?? '');
        $scope = match ($kind) {
            'user' => 'profile:write',
            'newsletter', 'issue' => 'newsletters:write',
            'message', 'chat' => 'chats:write',
            default => 'posts:write',
        };
        $auth = $this->authenticate($request, $scope);
        if ($auth instanceof Response) return $auth;
        if ($kind === 'space' && !$this->guard()->tokenHasAbility($auth['token'], 'spaces:read')) {
            return $this->forbidden(__('reports.denied'));
        }
        $fields = $this->requireJsonBody($request);
        if ($fields instanceof Response) return $fields;
        $key = is_string($fields['key'] ?? null) ? $fields['key'] : '';
        try {
            $id = (new ContentReports($this->app))->submit($auth['user'], $kind, $key, $fields);
            return $this->json(['id' => $id, 'status' => 'open'], 201);
        } catch (DomainException $error) {
            return self::failure($error);
        }
    }

    public function history(Request $request): Response
    {
        $auth = $this->authenticate($request, 'posts:read');
        if ($auth instanceof Response) return $auth;
        $history = (new ReportHistory($this->app->db()))->page($request, $auth['user'],
            $this->allowedKinds($auth['token'], 'read'), $this->allowedKinds($auth['token'], 'write'));
        return $this->json($history)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'posts:write');
        if ($auth instanceof Response) return $auth;
        $fields = $this->requireJsonBody($request);
        if ($fields instanceof Response) return $fields;
        $id = ctype_digit((string)$params['id']) ? (int)$params['id'] : 0;
        try {
            (new ReportHistory($this->app->db()))->update((int)$auth['user']['id'], $id, $fields,
                $this->allowedKinds($auth['token'], 'write'));
            return $this->json(['updated' => true])->header('Cache-Control', 'private, no-store');
        } catch (DomainException $error) {
            return self::failure($error);
        }
    }

    // Keep counts, content and available actions within the same token permissions.
    private function allowedKinds(array $token, string $access): array
    {
        $guard = $this->guard();
        if (!$guard->tokenHasAbility($token, 'posts:' . $access)) return [];
        $kinds = ['post', 'comment'];
        if ($guard->tokenHasAbility($token, 'profile:' . $access)) $kinds[] = 'user';
        if ($guard->tokenHasAbility($token, 'spaces:read')) $kinds[] = 'space';
        if ($guard->tokenHasAbility($token, 'newsletters:' . $access)) {
            array_push($kinds, 'newsletter', 'issue');
        }
        if ($guard->tokenHasAbility($token, 'chats:' . $access)) {
            array_push($kinds, 'chat', 'message');
        }
        return $kinds;
    }

    public static function failure(DomainException $error): Response
    {
        $code = $error->getMessage();
        $status = match ($code) {
            'reports.rate' => 429,
            'reports.missing' => 404,
            'reports.denied' => 403,
            'reports.invalid', 'reports.ban_invalid', 'reports.confirm_withdraw' => 422,
            default => 409,
        };
        return Response::json(['error' => ['code' => $code, 'message' => __($code)]], $status)
            ->header('Cache-Control', 'private, no-store');
    }
}
