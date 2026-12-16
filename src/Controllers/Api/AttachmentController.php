<?php

declare(strict_types=1);

namespace RedeLivre\Controllers\Api;

use RedeLivre\Documents\ApiUploadSlot;
use RedeLivre\Documents\AttachmentReader;
use RedeLivre\Documents\PostDocument;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;

final class AttachmentController extends ApiController
{
    public function upload(Request $request, array $params): Response
    {
        $channel = $params['channel'] ?? '';
        if (!in_array($channel, ['posts', 'chats'], true)) return $this->notFound();
        $auth = $this->authenticate($request, $channel . ':write');
        if ($auth instanceof Response) return $auth;
        if (!$request->isPost()) {
            return $this->json([
                'direct' => PostDocument::requestLimit(),
                'part' => min(1048576, PostDocument::requestLimit()),
            ]);
        }
        try {
            return $this->json(ApiUploadSlot::append($request, $auth, $channel));
        } catch (\RuntimeException $error) {
            return $this->badRequest(__('files.failure'));
        }
    }

    public function read(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:read');
        if ($auth instanceof Response) return $auth;
        return (new AttachmentReader($this->app->db()))->read($request, $params, $auth['user']);
    }

    public function message(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'chats:read');
        if ($auth instanceof Response) return $auth;
        return (new AttachmentReader($this->app->db()))->message($request, $params, $auth['user']);
    }

    public function comment(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'posts:read');
        if ($auth instanceof Response) return $auth;
        return (new AttachmentReader($this->app->db()))->comment($request, $params, $auth['user']);
    }
}
