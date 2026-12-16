<?php
$chatId = (int)$chat['id'];
$chatPublicId = (string)($chat['public_id'] ?? $chatId);
$authId = $authUser['id'] ?? null;
$defaultTimezone = \RedeLivre\Core\Application::getInstance()->config('app.default_timezone', 'UTC');
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
$viewerBlocks = $viewerBlocks ?? [];
$blocksViewer = $blocksViewer ?? [];
$viewerBlockNames = $viewerBlockNames ?? [];
$blocksViewerNames = $blocksViewerNames ?? [];
$chatBlocked = $chatBlocked ?? false;
$canSendMessages = !$chatBlocked;
$spaceSlug = $chat['space_slug'] ?? null;
$spaceName = $chat['space_name'] ?? null;
$returnToPath = '/chats/' . $chatPublicId;
?>
<section class="chat-room">
    <header class="section-header">
        <div class="chat-title">
            <h1 dir="auto"><?= e($chat['title']) ?></h1>
            <?php if ($spaceSlug): ?>
                <p class="chat-space-link">
                    <?= e(__('chats.show.space_label')) ?>
                    <a href="/spaces/<?= e(rawurlencode($spaceSlug)) ?>"><?= e($spaceName ?: $spaceSlug) ?></a>
                </p>
            <?php endif; ?>
        </div>
        <div class="chat-detail-actions">
            <?= \RedeLivre\Support\Ui::report('chat', $chatPublicId) ?>
            <a class="button button-secondary" href="/chats"><?php echo e(__t('chats.show.back', 'Back to chats')); ?></a>
            <form method="post" action="/chats/<?php echo e($chatPublicId); ?>/close" data-confirm="<?= e(__t('chats.show.close_confirm', 'Close this chat? You will be removed from the conversation.')) ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="return_to" value="/chats">
                <button type="submit" class="button button-danger"><?php echo e(__t('chats.show.close', 'Close chat')); ?></button>
            </form>
        </div>
    </header>

    <div class="chat-layout">
        <?php include __DIR__ . '/people.php'; ?>

        <div class="chat-content">
            <div class="chat-messages-container" id="messages" data-after="<?= (int)$lastMessageId ?>"
                 data-stream="<?= e($returnToPath) ?>/stream">
                <div class="chat-messages-toolbar">
                    <span class="chat-refresh-status" role="status"
                          data-live="<?= e(__t('live.connected', 'Live')) ?>"
                          data-retry="<?= e(__t('live.retry', 'Reconnecting…')) ?>"
                          data-ended="<?= e(__t('live.ended', 'Chat unavailable. Refresh to continue.')) ?>"></span>
                    <button class="chat-jump" type="button" hidden><?= e(__t('live.jump', 'New messages ↓')) ?></button>
                    <noscript><a href="<?= e($returnToPath) ?>/stream"><?= e(__t('chats.show.messages_fallback_link', 'Open messages')) ?></a></noscript>
                </div>
                <?php include base_path('src/Views/pages/chats/stream.php'); ?>
            </div>

            <form method="post" action="/chats/<?php echo e($chatPublicId); ?>/messages" class="form composer conversation-editor chat-message-form" data-editor data-required="<?= e(__('files.empty')) ?>" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <div class="chat-permissions" role="status"><?php include __DIR__ . '/block_notice.php'; ?></div>
                <?= $this->component('conversation_editor', [
                    'inputId' => 'chat-body', 'label' => __('chats.show.message_label'), 'limit' => 4000,
                    'locked' => !$canSendMessages,
                ]) ?>
                <small class="chat-hint"><?= e(__('files.chat_hint')) ?></small>
                <p class="chat-send-error" role="alert" hidden><?= e(__t('live.send_error', 'Could not confirm delivery. Check the conversation before retrying.')) ?></p>
                <button type="submit" class="button button-primary" <?php echo $canSendMessages ? '' : 'disabled'; ?>><?php echo e(__t('chats.show.send', 'Send')); ?></button>
            </form>
        </div>
    </div>
</section>
