<section class="chat-create">
    <header class="section-header">
        <h1><?php echo e(__t('chats.create.title', 'Start a chat')); ?></h1>
        <p class="page-intro"><?php echo e(__t('chats.create.subtitle', 'Name your conversation and invite people by username. You can chat solo or with a group.')); ?></p>
    </header>

    <?php
    $oldTitle = $oldTitle ?? '';
    $oldParticipants = $oldParticipants ?? '';
    ?>

    <form method="post" action="/chats" class="form chat-form">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="chat-title"><?php echo e(__t('chats.create.title_label', 'Chat title')); ?></label>
            <input type="text" id="chat-title" name="title" maxlength="150" required value="<?php echo e($oldTitle); ?>">
            <small class="form-note"><?php echo e(__t('chats.create.title_help', 'Appears in your chat list for all participants.')); ?></small>
        </div>
        <div class="form-group">
            <label for="chat-participants"><?php echo e(__t('chats.create.participants_label', 'Participants')); ?></label>
            <textarea id="chat-participants" name="participants" rows="3" placeholder="<?php echo e(__t('chats.create.participants_placeholder', 'alice bob charlie')); ?>"><?php echo e($oldParticipants); ?></textarea>
            <small class="form-note"><?php echo e(__t('chats.create.participants_help', 'Optional. Enter usernames separated by spaces or commas. You are included automatically.')); ?></small>
        </div>
        <button type="submit" class="button button-primary"><?php echo e(__t('chats.create.submit', 'Create chat')); ?></button>
        <a href="/chats" class="button button-secondary"><?php echo e(__t('chats.create.cancel', 'Cancel')); ?></a>
    </form>
</section>
