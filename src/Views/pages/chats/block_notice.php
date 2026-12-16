<?php if ($chatBlocked): ?>
    <div class="chat-blocked-notice">
        <?php if (!empty($viewerBlockNames)): ?>
            <p><?php echo e(__t('chats.show.block_notice_you', 'You blocked :names. Unblock them to resume messaging.', ['names' => implode(', ', $viewerBlockNames)])); ?></p>
        <?php endif; ?>
        <?php if (!empty($blocksViewerNames)): ?>
            <p><?php echo e(__t('chats.show.block_notice_other', ':names blocked you. You cannot send messages in this chat.', ['names' => implode(', ', $blocksViewerNames)])); ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>
