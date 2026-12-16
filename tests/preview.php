<?php

declare(strict_types=1);

use RedeLivre\Core\Autoloader;
use RedeLivre\Database\Connection;
use RedeLivre\Live\LiveUpdates;
use RedeLivre\Models\ChatRepository;
use RedeLivre\Models\UserRepository;
use RedeLivre\Models\NotificationRepository;
use RedeLivre\Models\PublicDirectoryRepository;

if (PHP_SAPI !== 'cli' || !getenv('LOCALAPPDATA')) {
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';
Autoloader::register();
$config = require BASE_PATH . '/scripts/preview/config.php';
require_once BASE_PATH . '/vendor/autoload.php';

function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
    echo "PASS $test\n";
}

$translator = new RedeLivre\Support\Translator(require BASE_PATH . '/config/languages.php', 'en', 'en', BASE_PATH . '/lang');
check($translator->resolveFromHeader('de;q=0.3, pt-PT;q=0.9, fr;q=0') === 'pt', 'locale weights and region');
check($translator->resolveFromHeader('sr-Latn-RS') === 'sr-latn', 'Serbian script selection');
check($translator->resolveFromHeader('zh-TW') === 'zh-hant', 'Traditional Chinese alias');
check($translator->resolveFromHeader('nb-NO') === 'no', 'Norwegian alias');
check($translator->resolveFromHeader('fr;q=0, *') === null, 'disabled locale ignored');
$db = Connection::make($config['database']);
check($db->query('SELECT DATABASE()')->fetchColumn() === 'redelivre_preview', 'isolated preview database');
$settings = $config['live'];
$token = LiveUpdates::ticket(17, $settings);
check(LiveUpdates::verify($token, $settings) === 17, 'valid WebSocket ticket');
check(LiveUpdates::verify('18' . substr($token, 2), $settings) === null, 'altered identity rejected');
$expired = '17.' . (time() - 1);
check(LiveUpdates::verify($expired . '.' . hash_hmac('sha256', $expired, $settings['secret']), $settings) === null,
    'expired ticket rejected');

$db->beginTransaction();
try {
    $directory = new PublicDirectoryRepository($db);
    $front = $directory->frontPageTopics();
    $window = $directory->topics(48);
    $sources = static fn(array $topic): string => $topic['slug'] ?? '@' . $topic['username'];
    check(count($front) === min(8, count($window))
        && count(array_unique(array_map($sources, $front))) === min(8, count(array_unique(array_map($sources, $window)))),
        'homepage features distinct sources before repeating a Space or author');
    $ids = array_column($front, 'id');
    check($ids === array_values(array_intersect(array_column($window, 'id'), $ids)), 'front page stays chronological');
    $topics = array_filter($directory->topics(50), static fn(array $topic): bool => $topic['slug'] !== null);
    check((bool)$topics, 'a visible topic belongs to a Space');
    $topic = reset($topics);
    $space = $db->prepare('UPDATE spaces SET visibility = ? WHERE slug = ?');
    $space->execute(['private', $topic['slug']]);
    check(!in_array($topic['public_id'], array_column($directory->topics(50), 'public_id'), true),
        'public topic inside private space excluded');
    check(!in_array($topic['slug'], array_column($directory->frontPageTopics(), 'slug'), true),
        'private Spaces excluded from homepage');
    $space->execute(['public', $topic['slug']]);
    $db->prepare("UPDATE posts SET visibility = 'unlisted' WHERE id = ?")->execute([$topic['id']]);
    check(!in_array($topic['public_id'], array_column($directory->topics(50), 'public_id'), true),
        'unlisted post excluded');
    $edition = $directory->latestEditions(1)[0];
    $db->prepare("UPDATE newsletter_issues SET status = 'draft' WHERE public_id = ?")->execute([$edition['public_id']]);
    check(!in_array($edition['public_id'], array_column($directory->latestEditions(50), 'public_id'), true),
        'draft newsletter excluded');

    $chats = new ChatRepository($db);
    $notices = new NotificationRepository($db);
    [$writer, $reader, $other] = array_map('intval', $db->query(
        "SELECT id FROM users WHERE password_hash = '!' ORDER BY id LIMIT 3"
    )->fetchAll(PDO::FETCH_COLUMN));
    $users = new UserRepository($db);
    $users->unblockUser($writer, $reader);
    $users->unblockUser($reader, $writer);
    $pair = [$writer, $reader, $reader, $writer];
    $relations = ['user_follows' => 'follower_id, followed_user_id', 'follow_requests' => 'requester_id, target_user_id'];
    foreach ($relations as $table => $columns) {
        $db->prepare("INSERT IGNORE INTO $table ($columns) VALUES (?, ?), (?, ?)")->execute($pair);
    }
    $users->blockUser($writer, $reader);
    $users->blockUser($writer, $reader);
    check($users->isBlocking($writer, $reader) && $users->hasBlockBetween($reader, $writer), 'repeat block protects both directions');
    foreach ($relations as $table => $columns) {
        $query = $db->prepare("SELECT COUNT(*) FROM $table WHERE ($columns) IN ((?, ?), (?, ?))");
        $query->execute($pair);
        check((int)$query->fetchColumn() === 0, "blocking removes $table in both directions");
    }
    $users->unblockUser($writer, $reader);
    check(!$users->hasBlockBetween($writer, $reader), 'unblock resumes messaging');

    $before = $notices->unreadCounts($reader)['messages'];
    $id = $chats->create($writer, 'Temporary history');
    $chats->addParticipants($id, [$writer, $reader], $writer);
    $users->blockUser($writer, $reader);
    check(!empty($chats->participantBlocks($id, $reader)[0]['incoming']), 'recipient sees live block');
    check(!empty($chats->participantBlocks($id, $writer)[0]['outgoing']), 'sender sees live block');
    $users->unblockUser($writer, $reader);
    check(!$chats->participantBlocks($id, $reader), 'live block cleared');
    check(!$chats->userInChat($id, $other), 'nonparticipant excluded');
    $ids = [];
    for ($i = 0; $i < 205; $i++) {
        $ids[] = $chats->createMessage($id, $writer, "line $i");
    }
    $recent = $chats->listMessages($id);
    check(array_column($recent, 'id') === array_slice($ids, -200), 'newest history in chronological order');
    check(array_column($chats->listMessages($id, 3, $ids[4]), 'id') === array_slice($ids, 5, 3),
        'bounded continuation without gaps');
    check(!$chats->listMessages($id, 20, end($ids)), 'empty continuation');
    check($notices->unreadCounts($reader)['messages'] === $before + 205, 'recipient unread count');
    $notices->recordChatRead($id, $reader, end($ids));
    $notices->recordChatRead($id, $reader, $ids[4]);
    check($notices->unreadCounts($reader)['messages'] === $before, 'late receipt cannot undo a newer read');
} finally {
    $db->rollBack();
}
