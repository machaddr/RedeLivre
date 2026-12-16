<?php

namespace RedeLivre\Controllers;


use RedeLivre\Documents\ConversationFile;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\ChatRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\UserRepository;

final class ChatController extends Controller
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
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to access chats.');
            return $this->redirect('/login');
        }

        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        $chats = $this->chats->listForUser($userId);
        $chatIds = array_map(static fn ($chat) => (int)$chat['id'], $chats);
        $participants = $this->chats->listParticipantsForChats($chatIds);

        return $this->view('chats/index', [
            'chats' => $chats,
            'chatParticipants' => $participants,
            '_layout' => $request->query('fragment') === '1' ? 'layouts/fragment' : 'layouts/main',
            'authUser' => $authUser,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
        ]);
    }

    public function showCreate(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to start a chat.');
            return $this->redirect('/login');
        }

        $session = $this->app->session();
        $oldTitle = (string)$session->getFlash('chat.draft.title', '');
        $oldParticipants = (string)$session->getFlash('chat.draft.participants', '');

        return $this->view('chats/create', [
            'authUser' => $this->app->auth()->user(),
            'flashError' => $this->app->session()->getFlash('error'),
            'oldTitle' => $oldTitle,
            'oldParticipants' => $oldParticipants,
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to start a chat.');
            return $this->redirect('/login');
        }

        if (!$request->isPost() || !$this->validateCsrf($request)) {
            return $this->redirect('/chats/create');
        }

        $title = trim((string)$request->input('title', ''));
        $participantsRaw = trim((string)$request->input('participants', ''));

        if ($title === '' || mb_strlen($title) > 150) {
            $this->rememberChatDraft($title, $participantsRaw);
            $this->app->session()->flash('error', 'Chat title is required and limited to 150 characters.');
            return $this->redirect('/chats/create');
        }

        $authUser = $this->app->auth()->user();
        $ownerId = (int)$authUser['id'];

        $usernamePieces = array_filter(array_unique(array_map(
            static fn ($value) => strtolower(trim((string)$value)),
            preg_split('/[\s,]+/', $participantsRaw) ?: []
        )));

        $participantIds = [$ownerId];
        $missing = [];
        $participantRecords = [];

        foreach ($usernamePieces as $username) {
            if ($username === '' || $username === ($authUser['username'] ?? '')) {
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

        if (!empty($missing)) {
            $this->rememberChatDraft($title, $participantsRaw);
            $this->app->audit()->log($ownerId, 'chat.invite_missing_users', ['usernames' => $missing]);
            $this->app->session()->flash('error', 'One or more usernames could not be found. Please double-check and try again.');
            return $this->redirect('/chats/create');
        }

        $otherParticipantIds = array_values(array_filter(array_unique($participantIds), static fn ($id) => $id !== $ownerId));
        if (!empty($otherParticipantIds)) {
            $blockedByOwner = $this->users->blockingMap($ownerId, $otherParticipantIds);
            $blockedOwner = $this->users->blockedByMap($ownerId, $otherParticipantIds);
            if (!empty($blockedByOwner) || !empty($blockedOwner)) {
                $this->rememberChatDraft($title, $participantsRaw);
                $conflictedNames = [];
                foreach (array_keys($blockedByOwner + $blockedOwner) as $participantId) {
                    if (isset($participantRecords[$participantId])) {
                        $record = $participantRecords[$participantId];
                        $conflictedNames[] = $record['display_name'] ?? $record['username'];
                    }
                }
                $conflictedNames = array_values(array_unique($conflictedNames));
                $message = 'You cannot start a chat with users you have blocked or who have blocked you.';
                if (!empty($conflictedNames)) {
                    $message .= ' Affected: ' . implode(', ', $conflictedNames) . '.';
                }
                $this->app->session()->flash('error', $message);
                return $this->redirect('/chats/create');
            }
        }

        $chatId = $this->chats->create($ownerId, $title);
        $this->chats->addParticipants($chatId, $participantIds, $ownerId);

        $chat = $this->chats->findById($chatId);
        $chatPublicId = is_array($chat) && isset($chat['public_id']) ? (string)$chat['public_id'] : null;
        $chatIdentifier = (string)($chatPublicId ?? $chatId);

        $this->app->audit()->log($ownerId, 'chat.create', [
            'chat_id' => $chatId,
            'chat_public_id' => $chatPublicId,
        ]);
        $this->app->session()->flash('success', 'Chat created successfully.');
        return $this->redirect('/chats/' . $chatIdentifier);
    }

    public function show(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to view chats.');
            return $this->redirect('/login');
        }

        $identifier = trim((string)($params['id'] ?? ''));
        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return $this->view('errors/404', ['requestedPath' => '/chats/' . $identifier], 404);
        }

        $chatId = (int)$chat['id'];

        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            $this->app->session()->flash('error', 'You are not part of that chat.');
            return $this->redirect('/chats');
        }

        $messages = $this->chats->listMessages($chatId, 200);
        $participants = $this->chats->listParticipants($chatId);
        $blockMaps = $this->resolveBlockMaps($userId, $participants);
        $viewerBlocks = $blockMaps['blocked'];
        $blocksViewer = $blockMaps['blockedBy'];
        $viewerBlockNames = $this->participantNames($participants, $viewerBlocks);
        $blocksViewerNames = $this->participantNames($participants, $blocksViewer);
        $chatBlocked = !empty($viewerBlocks) || !empty($blocksViewer);
        $lastMessageId = null;
        foreach ($messages as $messageRow) {
            $lastMessageId = max($lastMessageId ?? 0, (int)$messageRow['id']);
        }
        if ($lastMessageId !== null) {
            $this->notifications->recordChatRead($chatId, $userId, $lastMessageId);
        }

        return $this->view('chats/show', [
            'chat' => $chat,
            'messages' => $messages,
            'participants' => $participants,
            'authUser' => $authUser,
            'flashSuccess' => $this->app->session()->getFlash('success'),
            'flashError' => $this->app->session()->getFlash('error'),
            'viewerBlocks' => $viewerBlocks,
            'blocksViewer' => $blocksViewer,
            'viewerBlockNames' => $viewerBlockNames,
            'blocksViewerNames' => $blocksViewerNames,
            'chatBlocked' => $chatBlocked,
            'lastMessageId' => $lastMessageId ?? 0,
        ]);
    }

    public function sendMessage(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to send a message.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/chats');
        }

        $identifier = trim((string)($params['id'] ?? ''));
        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return $this->view('errors/404', ['requestedPath' => '/chats/' . $identifier], 404);
        }

        $chatIdentifier = (string)($chat['public_id'] ?? $chat['id']);
        if (!$this->validateCsrf($request)) {
            if ($request->wantsJson()) {
                return $this->sendResult(null, 409);
            }
            return $this->redirect('/chats/' . $chatIdentifier);
        }

        $chatId = (int)$chat['id'];
        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            $this->app->session()->flash('error', 'You are not part of that chat.');
            return $this->redirect('/chats');
        }

        $participants = $this->chats->listParticipants($chatId);
        $blockMaps = $this->resolveBlockMaps($userId, $participants);
        if (!empty($blockMaps['blocked'])) {
            $names = $this->participantNames($participants, $blockMaps['blocked']);
            $message = 'You have blocked participant' . (count($blockMaps['blocked']) > 1 ? 's' : '') . '. Unblock them to send new messages.';
            if (!empty($names)) {
                $message = 'You have blocked ' . implode(', ', $names) . '. Unblock them to send new messages.';
            }
            if ($request->wantsJson()) {
                return $this->sendResult(null, 403);
            }
            $this->app->session()->flash('error', $message);
            return $this->redirect('/chats/' . $chatIdentifier);
        }
        if (!empty($blockMaps['blockedBy'])) {
            $names = $this->participantNames($participants, $blockMaps['blockedBy']);
            $message = 'One or more participants have blocked you.';
            if (!empty($names)) {
                $message = 'These participants have blocked you: ' . implode(', ', $names) . '.';
            }
            if ($request->wantsJson()) {
                return $this->sendResult(null, 403);
            }
            $this->app->session()->flash('error', $message);
            return $this->redirect('/chats/' . $chatIdentifier);
        }

        $body = trim((string)$request->input('body', ''));
        $back = '/chats/' . $chatIdentifier;
        $upload = $this->editorAttachment($request);
        try {
            $file = ConversationFile::inspect($upload);
        } catch (\Throwable) {
            $problem = \RedeLivre\Documents\PostDocument::accepts($upload ?? []) ? 'documents.invalid' : 'documents.unsupported';
            return $this->composerError($request, $back, __($problem));
        }
        if (($body === '' && !$file) || mb_strlen($body) > 4000) {
            return $this->composerError($request, $back, __('files.empty'));
        }
        try {
            $messageId = ConversationFile::publish(
                $this->app->db(), $file,
                fn() => $this->chats->createMessage($chatId, $userId, $body),
                static fn(int $id) => ConversationFile::messageKey($chatIdentifier, $id)
            );
        } catch (\Throwable $error) {
            if (!$file) throw $error;
            error_log('Cannot save chat attachment: ' . $error::class);
            return $this->composerError($request, $back, __('files.failure'), 503);
        }
        $this->app->audit()->log($userId, 'chat.message', ['chat_id' => $chatId]);

        if ($request->wantsJson()) {
            return $this->sendResult($messageId, 201);
        }
        return $this->redirect('/chats/' . $chatIdentifier . '#messages');
    }

    private function sendResult(?int $id, int $status): Response
    {
        return $this->formJson(['id' => $id === null ? null : (string)$id], $status);
    }

    public function close(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', 'Sign in to manage chats.');
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->redirect('/chats');
        }

        $identifier = trim((string)($params['id'] ?? ''));
        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return $this->view('errors/404', ['requestedPath' => '/chats/' . $identifier], 404);
        }

        $chatId = (int)$chat['id'];
        $chatIdentifier = (string)($chat['public_id'] ?? $chatId);
        if (!$this->validateCsrf($request)) {
            return $this->redirect('/chats/' . $chatIdentifier);
        }

        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            $this->app->session()->flash('error', 'You are not part of that chat.');
            return $this->redirect('/chats');
        }

        $returnPath = (string)$request->input('return_to', '/chats');
        if ($returnPath === '' || !str_starts_with($returnPath, '/')) {
            $returnPath = '/chats';
        }

        if (!empty($chat['space_id'])) {
            $this->app->session()->flash('error', 'Space chats cannot be closed directly. Unfollow the space if you need to leave the conversation.');
            return $this->redirect($returnPath);
        }

        $this->chats->removeParticipant($chatId, $userId);
        $remaining = $this->chats->countParticipants($chatId);
        if ($remaining === 0) {
            $this->chats->delete($chatId);
            $this->app->audit()->log($userId, 'chat.delete', ['chat_id' => $chatId]);
            $this->app->session()->flash('success', 'Chat deleted and removed for everyone.');
        } else {
            if ($userId === (int)($chat['owner_id'] ?? 0)) {
                $newOwner = $this->chats->oldestParticipantId($chatId);
                if ($newOwner !== null) {
                    $this->chats->updateOwner($chatId, $newOwner);
                }
            }
            $this->app->audit()->log($userId, 'chat.leave', [
                'chat_id' => $chatId,
                'remaining_participants' => $remaining,
            ]);
            $this->app->session()->flash('success', 'Chat closed. Others can continue the conversation without you.');
        }

        return $this->redirect($returnPath);
    }

    public function stream(Request $request, array $params): Response
    {
        if (!$this->app->auth()->check()) {
            return Response::make('<p>Sign in to view messages.</p>', 401);
        }

        $identifier = trim((string)($params['id'] ?? ''));
        $chat = $this->findChatByIdentifier($identifier);
        if (!$chat) {
            return Response::make('<p>Chat not found.</p>', 404);
        }

        $chatId = (int)$chat['id'];
        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        if (!$this->chats->userInChat($chatId, $userId)) {
            return Response::make('<p>You are not part of this chat.</p>', 403);
        }

        $after = $request->query('after');
        $messages = $this->chats->listMessages($chatId, 200, $after === null ? null : max(0, (int)$after));
        $last = $messages ? (int)end($messages)['id'] : null;
        if ($last !== null) {
            $this->notifications->recordChatRead($chatId, $userId, $last);
        }
        if ($after !== null) {
            $blocks = $this->chats->participantBlocks($chatId, $userId);
            $mine = array_filter($blocks, static fn(array $row): bool => $row['outgoing'] !== null);
            $theirs = array_filter($blocks, static fn(array $row): bool => $row['incoming'] !== null);
            return $this->view('chats/stream', [
                '_layout' => 'layouts/fragment',
                'blockSnapshot' => true,
                'viewerBlocks' => array_column($mine, 'id'),
                'blocksViewer' => array_column($theirs, 'id'),
                'viewerBlockNames' => array_column($mine, 'display_name'),
                'blocksViewerNames' => array_column($theirs, 'display_name'),
                'chatBlocked' => (bool)$blocks,
                'chat' => $chat,
                'messages' => $messages,
                'authUser' => $authUser,
            ])->header('Cache-Control', 'private, no-store');
        }

        $response = $this->view('chats/stream', [
            '_layout' => 'layouts/snippet',
            'chat' => $chat,
            'messages' => $messages,
            'authUser' => $authUser,
            'refreshInterval' => 5,
        ]);
        return $response
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', "default-src 'self'; img-src 'self' https: data:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    }

    private function rememberChatDraft(string $title, string $participants): void
    {
        $session = $this->app->session();
        $session->flash('chat.draft.title', $title);
        $session->flash('chat.draft.participants', $participants);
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

    /**
     * @param array<int, array<string, mixed>> $participants
     * @param array<int, bool> $idMap
     * @return array<int, string>
     */
    private function participantNames(array $participants, array $idMap): array
    {
        if (empty($idMap)) {
            return [];
        }

        $names = [];
        foreach ($participants as $participant) {
            $id = isset($participant['id']) ? (int)$participant['id'] : 0;
            if (isset($idMap[$id])) {
                $names[] = (string)($participant['display_name'] ?? $participant['username'] ?? '');
            }
        }

        return array_values(array_unique(array_filter($names, static fn ($name) => $name !== '')));
    }

    private function findChatByIdentifier(string $identifier): ?array
    {
        if ($identifier === '') {
            return null;
        }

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
