<?php

declare(strict_types=1);

namespace RedeLivre\Documents;

use PDO;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\ChatRepository;
use RedeLivre\Models\CommentRepository;
use RedeLivre\Models\PostRepository;
use RedeLivre\Models\SpaceRepository;
use RedeLivre\Support\SpaceAccess;

/** One authorization path for API and web downloads, previews and byte ranges. */
final class AttachmentReader
{
    public function __construct(private PDO $db)
    {
    }

    private function missing(): Response
    {
        return Response::make('', 404)->header('Cache-Control', 'private, no-store');
    }

    private function visiblePost(string $publicId, ?array $viewer): ?array
    {
        $post = (new PostRepository($this->db))->findByPublicId($publicId);
        if (!$post || !SpaceAccess::postVisibleTo($post, $viewer)) return null;
        if (!empty($post['space_id'])) {
            $spaces = new SpaceRepository($this->db);
            $space = $spaces->findById((int)$post['space_id']);
            if (!$space || !SpaceAccess::canView($viewer, $space, $spaces)) return null;
        }
        return $post;
    }

    public function read(Request $request, array $params, ?array $viewer): Response
    {
        $post = $this->visiblePost((string)$params['id'], $viewer);
        return $post ? $this->serve($request, (string)$post['public_id']) : $this->missing();
    }

    public function comment(Request $request, array $params, ?array $viewer): Response
    {
        $post = $this->visiblePost((string)$params['id'], $viewer);
        if (!$post) return $this->missing();
        $comment = (new CommentRepository($this->db))->findByPublicId((string)$params['commentId']);
        if (!$comment || (int)$comment['post_id'] !== (int)$post['id']) return $this->missing();
        return $this->serve($request, ConversationFile::commentKey($comment['public_id']));
    }

    public function message(Request $request, array $params, ?array $viewer): Response
    {
        if (!$viewer || !ctype_digit((string)$params['messageId'])) return $this->missing();
        $chats = new ChatRepository($this->db);
        $chat = $chats->findByPublicId((string)$params['id']);
        if (!$chat || !$chats->userInChat((int)$chat['id'], (int)$viewer['id'])) return $this->missing();
        $message = $chats->findMessageById((int)$params['messageId']);
        if (!$message || (int)$message['chat_id'] !== (int)$chat['id']) return $this->missing();
        return $this->serve($request, ConversationFile::messageKey($chat['public_id'], (int)$message['id']));
    }

    private function serve(Request $request, string $id): Response
    {
        $data = PostDocument::metadata($id);
        if (!$data) return $this->missing();
        $media = isset($data['kind']);
        if (!$media && $request->query('preview') === '1') {
            if ($data['type'] !== 'pdf') {
                try {
                    $data = PostDocument::preview($id, $data['type']);
                } catch (\Throwable) {
                    return Response::json([], 422)->header('Cache-Control', 'private, no-store');
                }
            }
            return Response::json($data)->header('Cache-Control', 'private, no-store');
        }
        $disposition = $media ? 'inline' : 'attachment';
        return Response::file(PostDocument::binaryPath($id), (string)$request->server('HTTP_RANGE', ''))
            ->header('Content-Type', $media ? $data['mime'] : 'application/octet-stream')
            ->header('Content-Disposition', "$disposition; filename=\"attachment." . $data['type'] . "\"; filename*=UTF-8''" . rawurlencode($data['name']))
            ->header('Cache-Control', 'private, no-store')
            ->header('Cross-Origin-Resource-Policy', 'same-origin')
            ->header('Content-Security-Policy', "default-src 'none'; sandbox");
    }
}
