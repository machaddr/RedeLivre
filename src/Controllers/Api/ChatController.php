<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Documents\ApiUploadSlot;
use RedeLivre\Documents\ConversationFile;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\ChatRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Support\Api\Formatter;

final class ChatController extends ApiController
{
    private ChatRepository $chats;
    private UserRepository $users;
    private NotificationRepository $notifications;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->chats = new ChatRepository($this->app->db());
        $this->users = new UserRepository($this->app->db());
        $this->notifications = new NotificationRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'chats:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $limit = (int)$request->query('limit', 20);
        $limit = max(1, min(50, $limit));

        $offset = max(0, (int)$request->query('offset', 0));
        $rows = $this->chats->listForUser((int)$auth['user']['id'], $limit + 1, $offset);
        $more = count($rows) > $limit;
        if ($more) array_pop($rows);

        $chatIds = array_map(static fn ($row) => (int)$row['id'], $rows);
        $participantsMap = $this->chats->listParticipantsForChats($chatIds);

        $data = [];
        foreach ($rows as $row) {
            $chatId = (int)$row['id'];
            $participants = $participantsMap[$chatId] ?? [];
            $data[] = Formatter::chat($row, $participants);
        }

        return $this->json([
            'data' => $data,
            'meta' => [
                'limit' => $limit,
                'count' => count($data),
                'offset' => $offset,
                'next_offset' => $more ? $offset + $limit : null,
            ],
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'chats:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $identifier = trim((string)($params['id'] ?? ''));
        if ($identifier === '') {
            return $this->notFound('Chat not found.');
        }

        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return $this->notFound('Chat not found.');
        }

        $chatId = (int)$chat['id'];
        $userId = (int)$auth['user']['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            return $this->forbidden('You are not a member of this chat.');
        }

        $limit = (int)$request->query('limit', 100);
        $limit = max(10, min(400, $limit));

        $after = $request->query('after');
        $messages = $this->chats->listMessages($chatId, $limit, $after === null ? null : max(0, (int)$after));
        $participants = $this->chats->listParticipants($chatId);

        $formattedMessages = array_map(static fn ($row) => Formatter::chatMessage($row, $chat['public_id']), $messages);
        $blockMaps = $this->resolveBlockMaps($userId, $participants);
        $formattedChat = Formatter::chat($chat, $participants);
        $formattedChat['viewer_blocked_user_ids'] = array_map('intval', array_keys($blockMaps['blocked']));
        $formattedChat['blocked_viewer_user_ids'] = array_map('intval', array_keys($blockMaps['blockedBy']));

        $lastMessageId = null;
        foreach ($messages as $row) {
            $lastMessageId = max($lastMessageId ?? 0, (int)$row['id']);
        }
        if ($lastMessageId !== null) {
            $this->notifications->recordChatRead($chatId, $userId, $lastMessageId);
        }

        return $this->json([
            'chat' => $formattedChat,
            'messages' => $formattedMessages,
            'meta' => [
                'limit' => $limit,
                'count' => count($formattedMessages),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function sendMessage(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'chats:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $multipart = str_contains(strtolower((string)$request->header('Content-Type')), 'multipart/form-data');
        $payload = $multipart ? $request->inputs(['body', 'parent_id']) : $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $identifier = trim((string)($params['id'] ?? ''));
        if ($identifier === '') {
            return $this->notFound('Chat not found.');
        }

        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return $this->notFound('Chat not found.');
        }

        $chatId = (int)$chat['id'];
        $userId = (int)$auth['user']['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            return $this->forbidden('You are not a member of this chat.');
        }

        $participants = $this->chats->listParticipants($chatId);
        $blockMaps = $this->resolveBlockMaps($userId, $participants);
        if (!empty($blockMaps['blocked'])) {
            return $this->forbidden('You have blocked one or more participants in this chat.', [
                'blocked_user_ids' => array_map('intval', array_keys($blockMaps['blocked'])),
            ]);
        }
        if (!empty($blockMaps['blockedBy'])) {
            return $this->forbidden('One or more participants have blocked you.', [
                'blocked_by_user_ids' => array_map('intval', array_keys($blockMaps['blockedBy'])),
            ]);
        }

        $body = trim((string)($payload['body'] ?? ''));
        try {
            $file = $multipart ? ConversationFile::inspect(ApiUploadSlot::attachment($request, $auth, 'chats')) : null;
        } catch (\Throwable) {
            return $this->badRequest(__('documents.unsupported'));
        }
        if (($body === '' && !$file) || mb_strlen($body) > 4000) {
            return $this->badRequest(__('files.empty'));
        }

        $messageId = ConversationFile::publish(
            $this->app->db(), $file,
            fn() => $this->chats->createMessage($chatId, $userId, $body),
            static fn(int $id) => ConversationFile::messageKey($chat['public_id'], $id)
        );
        $row = $this->chats->findMessageById($messageId);
        if (!$row) {
            return $this->serverError('Message created but could not be loaded.');
        }

        $this->notifications->recordChatRead($chatId, $userId, $messageId);
        $this->app->audit()->log($userId, 'api.chat.message', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);

        return $this->json([
            'message' => Formatter::chatMessage($row, $chat['public_id']),
        ], 201);
    }

    public function create(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'chats:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $payload = $this->requireJsonBody($request);
        if ($payload instanceof Response) {
            return $payload;
        }

        $title = trim((string)($payload['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            return $this->badRequest('Chat title is required and limited to 150 characters.');
        }

        $participants = $payload['participants'] ?? [];
        if ($participants !== null && !is_array($participants)) {
            return $this->badRequest('Participants must be an array of usernames.');
        }

        $owner = $auth['user'];
        $ownerId = (int)$owner['id'];
        $ownerUsername = strtolower((string)$owner['username']);

        $participantIds = [$ownerId];
        $missing = [];
        $participantRecords = [];
        if (is_array($participants)) {
            foreach ($participants as $participant) {
                if (!is_string($participant)) {
                    continue;
                }
                $username = strtolower(trim($participant));
                if ($username === '' || $username === $ownerUsername) {
                    continue;
                }
                $user = $this->users->findByUsername($username);
                if ($user) {
                    $participantIds[] = (int)$user['id'];
                    $participantRecords[(int)$user['id']] = $user;
                } else {
                    $missing[] = $username;
                }
            }
        }

        if (!empty($missing)) {
            return $this->badRequest('One or more participants could not be found.', [
                'missing_usernames' => $missing,
            ]);
        }

        $otherIds = array_values(array_filter(array_unique($participantIds), static fn ($id) => $id !== $ownerId));
        if (!empty($otherIds)) {
            $blockedByOwner = $this->users->blockingMap($ownerId, $otherIds);
            $blockedOwner = $this->users->blockedByMap($ownerId, $otherIds);
            if (!empty($blockedByOwner) || !empty($blockedOwner)) {
                $conflicted = [];
                foreach (array_keys($blockedByOwner + $blockedOwner) as $userId) {
                    if (isset($participantRecords[$userId])) {
                        $record = $participantRecords[$userId];
                        $conflicted[] = $record['username'];
                    }
                }
                $conflicted = array_values(array_unique($conflicted));
                return $this->badRequest('Cannot start a chat with users you have blocked or who have blocked you.', [
                    'blocked_usernames' => $conflicted,
                ]);
            }
        }

        $chatId = $this->chats->create($ownerId, $title);
        $this->chats->addParticipants($chatId, $participantIds, $ownerId);

        $chat = $this->chats->findById($chatId);
        if (!$chat) {
            return $this->serverError('Chat created but could not be loaded.');
        }

        $participantsList = $this->chats->listParticipants($chatId);
        $this->app->audit()->log($ownerId, 'api.chat.create', [
            'chat_id' => $chatId,
            'participant_count' => count(array_unique($participantIds)),
        ]);

        return $this->json([
            'chat' => Formatter::chat($chat, $participantsList),
        ], 201);
    }

    public function delete(Request $request, array $params): Response
    {
        $auth = $this->authenticate($request, 'chats:write');
        if ($auth instanceof Response) {
            return $auth;
        }

        $identifier = trim((string)($params['id'] ?? ''));
        if ($identifier === '') {
            return $this->notFound('Chat not found.');
        }

        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return $this->notFound('Chat not found.');
        }

        $chatId = (int)$chat['id'];
        $userId = (int)$auth['user']['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            return $this->forbidden('You are not a member of this chat.');
        }

        if (!empty($chat['space_id'])) {
            return $this->forbidden('Space chats cannot be closed via the API. Unfollow the space to leave it.');
        }

        $this->chats->removeParticipant($chatId, $userId);
        $remaining = $this->chats->countParticipants($chatId);
        $message = null;

        if ($remaining === 0) {
            $this->chats->delete($chatId);
            $this->app->audit()->log($userId, 'api.chat.delete', ['chat_id' => $chatId]);
            $message = 'Chat deleted and removed for everyone.';
        } else {
            if ($userId === (int)($chat['owner_id'] ?? 0)) {
                $newOwner = $this->chats->oldestParticipantId($chatId);
                if ($newOwner !== null) {
                    $this->chats->updateOwner($chatId, $newOwner);
                }
            }
            $this->app->audit()->log($userId, 'api.chat.leave', [
                'chat_id' => $chatId,
                'remaining_participants' => $remaining,
            ]);
            $message = 'You left the chat.';
        }

        return $this->json([
            'deleted' => true,
            'remaining_participants' => $remaining,
            'message' => $message,
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $participants
     * @return array{blocked: array<int, bool>, blockedBy: array<int, bool>}
     */
    private function resolveBlockMaps(int $viewerId, array $participants): array
    {
        $participantIds = [];
        foreach ($participants as $participant) {
            $id = isset($participant['id']) ? (int)$participant['id'] : 0;
            if ($id > 0 && $id !== $viewerId) {
                $participantIds[] = $id;
            }
        }

        if (empty($participantIds)) {
            return ['blocked' => [], 'blockedBy' => []];
        }

        $blocked = $this->users->blockingMap($viewerId, $participantIds);
        $blockedBy = $this->users->blockedByMap($viewerId, $participantIds);

        return [
            'blocked' => $blocked,
            'blockedBy' => $blockedBy,
        ];
    }

    private function findChatByIdentifier(string $identifier): ?array
    {
        $chat = $this->chats->findByPublicId($identifier);
        if ($chat) {
            return $chat;
        }

        if (ctype_digit($identifier)) {
            return $this->chats->findById((int)$identifier);
        }

        return null;
    }
}
