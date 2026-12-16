<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Controllers\Controller;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Security\ApiTokenGuard;
use RedeLivre\Support\DateTimes;

abstract class ApiController extends Controller
{
    protected function json(array $data, int $status = 200, array $headers = []): Response
    {
        $response = Response::json($data, $status);
        return $this->applyCors($response, $headers)->header('Cache-Control', 'private, no-store');
    }

    protected function badRequest(string $message, array $details = []): Response
    {
        return $this->json([
            'error' => [
                'code' => 'bad_request',
                'message' => $message,
                'details' => $details,
            ],
        ], 400);
    }

    protected function unauthorized(string $message, bool $missing = false): Response
    {
        $headers = [
            'WWW-Authenticate' => 'Bearer realm="RedeLivre API"' . ($missing ? ', error="invalid_request"' : ', error="invalid_token"'),
        ];
        return $this->json([
            'error' => [
                'code' => 'unauthorized',
                'message' => $message,
            ],
        ], 401, $headers);
    }

    protected function forbidden(string $message): Response
    {
        return $this->json([
            'error' => [
                'code' => 'forbidden',
                'message' => $message,
            ],
        ], 403);
    }

    protected function notFound(string $message = 'Resource not found.'): Response
    {
        return $this->json([
            'error' => [
                'code' => 'not_found',
                'message' => $message,
            ],
        ], 404);
    }

    protected function tooManyRequests(array $limitMeta): Response
    {
        $now = DateTimes::nowUtc();
        $resetTimestamp = isset($limitMeta['reset_at']) ? (int)$limitMeta['reset_at'] : $now->getTimestamp();
        $retryAfter = max(1, $resetTimestamp - $now->getTimestamp());
        $resetAt = DateTimes::normalizeToUtc('@' . $resetTimestamp);
        $headers = [
            'Retry-After' => $retryAfter,
        ];
        return $this->json([
            'error' => [
                'code' => 'rate_limited',
                'message' => 'Request rate limit exceeded. Please slow down.',
                'reset_at' => DateTimes::isoString($resetAt),
                'remaining' => (int)($limitMeta['remaining'] ?? 0),
            ],
        ], 429, $headers);
    }

    protected function serverError(string $message = 'Unexpected error.'): Response
    {
        return $this->json([
            'error' => [
                'code' => 'server_error',
                'message' => $message,
            ],
        ], 500);
    }

    protected function requireJsonBody(Request $request): array|Response
    {
        if ($request->jsonError()) {
            return $this->badRequest('Malformed JSON payload: ' . $request->jsonError());
        }
        if (!$request->hasJson()) {
            return $this->badRequest('Request body must be JSON.');
        }
        $data = $request->json();
        return is_array($data) ? $data : [];
    }

    protected function authenticate(Request $request, ?string $ability = null): array|Response
    {
        $result = $this->guard()->authenticate($request);
        if ($result['status'] === 'ok') {
            if ($ability !== null && !$this->guard()->tokenHasAbility($result['token'], $ability)) {
                return $this->forbidden('This token does not have permission to perform that action.');
            }
            return [
                'user' => $result['user'],
                'token' => $result['token'],
                'limit' => $result['limit'],
            ];
        }

        if ($result['status'] === 'rate_limited') {
            return $this->tooManyRequests($result['limit'] ?? []);
        }

        if ($result['status'] === 'missing') {
            return $this->unauthorized('Bearer token is required.', true);
        }

        return $this->unauthorized('Invalid or revoked bearer token.');
    }

    protected function guard(): ApiTokenGuard
    {
        return $this->app->apiTokens();
    }

    protected function authenticateOptional(Request $request, ?string $ability = null): array|Response|null
    {
        $result = $this->guard()->authenticate($request);
        if ($result['status'] === 'ok') {
            if ($ability !== null && !$this->guard()->tokenHasAbility($result['token'], $ability)) {
                return $this->forbidden('This token does not have permission to perform that action.');
            }
            return [
                'user' => $result['user'],
                'token' => $result['token'],
                'limit' => $result['limit'],
            ];
        }
        if ($result['status'] === 'rate_limited') {
            return $this->tooManyRequests($result['limit'] ?? []);
        }
        if ($result['status'] === 'missing') {
            return null;
        }
        return $this->unauthorized('Invalid or revoked bearer token.');
    }

    protected function preflight(): Response
    {
        $response = Response::make('', 204);
        return $this->applyCors($response, [
            'Access-Control-Max-Age' => '300',
        ]);
    }

    /**
     * @param array<string,string> $extraHeaders
     */
    private function applyCors(Response $response, array $extraHeaders = []): Response
    {
        $config = (array)$this->app->config('api', []);
        $allowedOrigins = $config['allowed_origins'] ?? ['*'];
        $allowedHeaders = $config['allowed_headers'] ?? ['Authorization', 'Content-Type', 'Accept'];
        $allowedMethods = $config['allowed_methods'] ?? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $originHeader = '*';
        $varyOrigin = false;

        if (is_array($allowedOrigins) && !in_array('*', $allowedOrigins, true)) {
            $varyOrigin = true;
            if ($origin && in_array($origin, $allowedOrigins, true)) {
                $originHeader = $origin;
            } else {
                $originHeader = reset($allowedOrigins) ?: '*';
            }
        }

        $response->header('Access-Control-Allow-Origin', $originHeader);
        if ($varyOrigin) {
            $response->header('Vary', 'Origin');
        }
        $response->header('Access-Control-Allow-Headers', implode(', ', array_unique($allowedHeaders)));
        $response->header('Access-Control-Allow-Methods', implode(', ', array_unique($allowedMethods)));
        $response->header('Access-Control-Expose-Headers', 'Retry-After');
        $response->header('X-Content-Type-Options', 'nosniff');
        $response->header('X-Frame-Options', 'DENY');
        $response->header('Referrer-Policy', 'no-referrer');

        foreach ($extraHeaders as $name => $value) {
            $response->header($name, (string)$value);
        }

        return $response;
    }
}
