<?php

declare(strict_types=1);

namespace RedeLivre\Controllers;

use RedeLivre\Documents\AttachmentReader;
use RedeLivre\Documents\UploadParts;
use RedeLivre\Documents\PostDocument;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;

final class DocumentController extends Controller
{
    public function part(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check() || !$this->validateCsrf($request)) {
            return Response::json([], 403);
        }
        try {
            $result = UploadParts::append($request, $this->app->session(), (int)$this->app->auth()->id());
        } catch (\Throwable) {
            return $this->formJson(['error' => __('files.failure')], 422);
        }
        return $this->formJson($result);
    }

    /** Render an attachment before publishing. The temporary upload is not retained. */
    public function preview(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check() || !$this->validateCsrf($request)) {
            return Response::json([], 403);
        }
        try {
            $metadata = PostDocument::inspect($this->editorAttachment($request) ?? []);
        } catch (\Throwable) {
            return $this->formJson(['error' => __('documents.invalid')], 422);
        }
        return $this->formJson($metadata);
    }

    public function read(Request $request, array $params): Response
    {
        return (new AttachmentReader($this->app->db()))->read($request, $params, $this->app->auth()->user());
    }

    public function message(Request $request, array $params): Response
    {
        return (new AttachmentReader($this->app->db()))->message($request, $params, $this->app->auth()->user());
    }

    public function comment(Request $request, array $params): Response
    {
        return (new AttachmentReader($this->app->db()))->comment($request, $params, $this->app->auth()->user());
    }
}
