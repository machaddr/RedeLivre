<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('REDE_LIVRE_PREVIEW') !== '1') {
    exit(1);
}
define('BASE_PATH', dirname(__DIR__, 2));
require BASE_PATH . '/src/Support/helpers.php';
$config = require __DIR__ . '/config.php';
$db = new PDO('mysql:host=127.0.0.1;port=3308;dbname=redelivre_preview;charset=utf8mb4',
    'preview', $config['database']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!$db->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
    $db->exec(file_get_contents(base_path('database/schema.sql')));
}
if (!$db->query("SHOW INDEX FROM chat_messages WHERE Key_name = 'idx_chat_messages_cursor'")->fetch()) {
    $db->exec(file_get_contents(base_path('database/migrations/001_chat_cursor.sql')));
}
if (!$db->query("SHOW TABLES LIKE 'content_reports'")->fetchColumn()) {
    $db->exec(file_get_contents(base_path('database/migrations/002_content_reports.sql')));
}
if (!$db->query("SHOW TABLES LIKE 'content_report_events'")->fetchColumn()) {
    $db->exec(file_get_contents(base_path('database/migrations/003_report_timeline.sql')));
}
if ($db->query("SELECT COUNT(*) FROM users")->fetchColumn()) {
    exit(0);
}

$data = require __DIR__ . '/community.php';
$at = static fn(int $minutes): string => gmdate('Y-m-d H:i:s', time() - $minutes * 60);
$art = static fn(string $name): string => 'assets/img/portraits/' . $name . '.webp';
$id = static fn(): string => bin2hex(random_bytes(8));
$db->beginTransaction();
$member = $db->prepare("INSERT INTO users (username,email,display_name,bio,password_hash,profile_image_path,federation_node_id)
                       VALUES (?,?,?,?,?,?,'localhost')");
foreach ($data['members'] as $name => [$display, $avatar, $bio]) {
    $member->execute([$name, $name . '@example.invalid', $display, $bio, '!', $art($avatar)]);
    $users[$name] = (int)$db->lastInsertId();
}
$forum = $db->prepare("INSERT INTO spaces (slug,name,owner_id,description) VALUES (?,?,?,?)");
foreach ($data['forums'] as $slug => [$name, $owner, $intro]) {
    $forum->execute([$slug, $name, $users[$owner], $intro]);
    $forums[$slug] = (int)$db->lastInsertId();
}
$topic = $db->prepare("INSERT INTO posts (public_id,user_id,space_id,title,body,published_at) VALUES (?,?,?,?,?,?)");
$reply = $db->prepare("INSERT INTO comments (public_id,post_id,user_id,body,created_at) VALUES (?,?,?,?,?)");
$reaction = $db->prepare("INSERT INTO likes (post_id,user_id,reaction) VALUES (?,?,?)");
$names = array_keys($users);
foreach ($data['topics'] as $i => [$owner, $slug, $title, $body, $replies]) {
    $age = [3, 12, 27, 46, 73, 128, 218, 340, 652, 754, 1000, 1740][$i];
    $topic->execute([$id(), $users[$owner], $forums[$slug], $title, str_replace('\\n', "\n", $body), $at($age + 4 * count($replies))]);
    $post = (int)$db->lastInsertId();
    foreach ($replies as $j => $text) {
        $author = $users[$names[($i + 2 * $j + 3) % count($users)]];
        $reply->execute([$id(), $post, $author, $text, $at($age + 4 * (count($replies) - $j - 1))]);
    }
    foreach (array_slice(['like','heart','laugh','support','applause','enlight'], 0, count($replies)) as $k => $kind) {
        $reaction->execute([$post, $users[$names[($i + $k + 1) % count($users)]], $kind]);
    }
}
$letter = $db->prepare('INSERT INTO newsletters (slug,title,owner_id,cover_image_path,description,last_published_at) VALUES (?,?,?,?,?,?)');
$issue = $db->prepare('INSERT INTO newsletter_issues (public_id,newsletter_id,title,body,published_at) VALUES (?,?,?,?,?)');
foreach ($data['editions'] as $i => [$slug, $title, $owner, $cover, $headline, $intro, $body]) {
    $date = $at(110 + $i * 1440);
    $letter->execute([$slug, $title, $users[$owner], $art($cover), $intro, $date]);
    $issue->execute([$id(), $db->lastInsertId(), $headline, str_replace('\\n', "\n", $body), $date]);
}
$db->commit();
