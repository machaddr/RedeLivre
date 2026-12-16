<?php
$chatId = (int)$chat['id'];
$authId = $authUser['id'] ?? null;
$defaultTimezone = \RedeLivre\Core\Application::getInstance()->config('app.default_timezone', 'UTC');
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
?>
<div class="chat-messages chat-messages-stream" role="log" aria-live="polite" tabindex="0">
    <?php if (empty($messages)): ?>
        <div class="empty-state chat-start">
            <?= \RedeLivre\Support\Ui::icon('chat-circle') ?>
            <strong><?= e(__t('chats.show.empty_title', 'No messages yet')) ?></strong>
            <?php if (!empty($canSendMessages)): ?>
                <a href="#chat-body"><?= e(__t('chats.show.first', 'Write the first message')) ?></a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php foreach ($messages as $message): ?>
            <?php
            $messageId = (int)$message['id'];
            $isOwn = (int)$message['user_id'] === (int)$authId;
            $classes = 'chat-message' . ($isOwn ? ' chat-message-own' : '');
            ?>
            <article class="<?php echo $classes; ?>" id="message-<?php echo $messageId; ?>">
                <header class="chat-message-meta">
                    <a class="chat-message-author" href="/users/<?php echo e($message['username']); ?>" target="_parent"><?php echo e($message['display_name']); ?></a>
                    <?php echo timezone_time($message['created_at'], $viewerTimezone, 'Y-m-d H:i'); ?>
                    <?php if ($authId && !empty($chat['public_id'])): ?>
                        <?= \RedeLivre\Support\Ui::report('message', $chat['public_id'] . ':' . $messageId) ?>
                    <?php endif; ?>
                </header>
                <?= $this->component('chat_content', [
                    'chatKey' => (string)($chat['public_id'] ?? $chatId),
                    'messageId' => $messageId,
                    'body' => (string)$message['body'],
                ]) ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if (!empty($blockSnapshot)): ?>
<template data-blocks="<?= e(implode(',', $viewerBlocks)) ?>" data-blocked-by="<?= e(implode(',', $blocksViewer)) ?>"><?php include __DIR__ . '/block_notice.php'; ?></template>
<?php endif; ?>
