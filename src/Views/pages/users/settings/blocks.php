<div class="settings-blocked-users">
    <h3><?php echo e(__t('user.settings.blocked_users.title', 'Blocked users')); ?></h3>
    <form method="post" action="/settings/blocks" class="form blocked-users-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="return_to" value="/settings/profile?section=blocks">
        <div class="form-group">
            <label for="blocked_username"><?php echo e(__t('user.settings.blocked_users.field', 'Block a username')); ?></label>
            <input type="text" id="blocked_username" name="username" maxlength="50" autocomplete="off" required>
            <small class="form-note"><?php echo e(__t('user.settings.blocked_users.help', 'Blocking stops direct messages and follow requests from that user.')); ?></small>
        </div>
        <button type="submit" class="button button-secondary"><?php echo e(__t('user.settings.blocked_users.submit', 'Block user')); ?></button>
    </form>
    <?php if (!empty($blockedList)): ?>
        <ul class="blocked-users-list">
            <?php foreach ($blockedList as $blocked): ?>
                <?php
                $blockedName = $blocked['display_name'] ?? $blocked['username'];
                $blockedUsername = $blocked['username'] ?? '';
                $avatarName = $blockedName;
                $avatarImage = $blocked['profile_image_path'] ?? null;
                $avatarSize = 'small';
                $avatarClass = 'blocked-user-avatar-image';
                ?>
                <li class="blocked-users-item">
                    <div class="blocked-user-info">
                        <?php include base_path('src/Views/components/avatar.php'); ?>
                        <div class="blocked-user-meta">
                            <a href="/users/<?php echo e($blockedUsername); ?>"><?php echo e($blockedName); ?></a>
                            <span class="blocked-user-username">@<?php echo e($blockedUsername); ?></span>
                        </div>
                    </div>
                    <form method="post" action="/settings/blocks" class="blocked-user-unblock-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="username" value="<?php echo e($blockedUsername); ?>">
                        <input type="hidden" name="action" value="unblock">
                        <input type="hidden" name="return_to" value="/settings/profile?section=blocks">
                        <button type="submit" class="button button-link"><?php echo e(__t('user.settings.unblock', 'Unblock')); ?></button>
                    </form>
                    <?php unset($avatarName, $avatarImage, $avatarSize, $avatarClass, $avatarAlt); ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="form-note"><?php echo e(__t('user.settings.blocked_users.empty', 'You have not blocked any users.')); ?></p>
    <?php endif; ?>

    <h3><?php echo e(__t('user.settings.blocked_spaces.title', 'Blocked spaces')); ?></h3>
    <form method="post" action="/settings/space-blocks" class="form blocked-spaces-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="return_to" value="/settings/profile?section=blocks">
        <div class="form-group">
            <label for="blocked_space_slug"><?php echo e(__t('user.settings.blocked_spaces.field', 'Block a space')); ?></label>
            <input type="text" id="blocked_space_slug" name="space_slug" maxlength="64" autocomplete="off" required>
            <small class="form-note"><?php echo e(__t('user.settings.blocked_spaces.help', 'Blocking hides posts and notifications from that space.')); ?></small>
        </div>
        <button type="submit" class="button button-secondary"><?php echo e(__t('user.settings.blocked_spaces.submit', 'Block space')); ?></button>
    </form>
    <?php if (!empty($blockedSpaces ?? [])): ?>
        <ul class="blocked-spaces-list">
            <?php foreach (($blockedSpaces ?? []) as $blockedSpace): ?>
                <?php
                $spaceName = $blockedSpace['name'] ?? '';
                $spaceSlug = $blockedSpace['slug'] ?? '';
                $spaceOwnerName = $blockedSpace['owner_display_name'] ?? null;
                $spaceOwnerUsername = $blockedSpace['owner_username'] ?? null;
                ?>
                <li class="blocked-spaces-item">
                    <div class="blocked-space-info">
                        <a href="/spaces/<?php echo e($spaceSlug); ?>"><?php echo e($spaceName); ?></a>
                        <span class="blocked-space-slug">/<?php echo e($spaceSlug); ?></span>
                        <?php if ($spaceOwnerName || $spaceOwnerUsername): ?>
                            <span class="blocked-space-owner">
                                <?php echo e(__t(
                                    'user.settings.blocked_spaces.owner',
                                    'Owned by :owner',
                                    ['owner' => $spaceOwnerName ?: '@' . $spaceOwnerUsername]
                                )); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="/settings/space-blocks" class="blocked-space-unblock-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="space_slug" value="<?php echo e($spaceSlug); ?>">
                        <input type="hidden" name="action" value="unblock">
                        <input type="hidden" name="return_to" value="/settings/profile?section=blocks">
                        <button type="submit" class="button button-link"><?php echo e(__t('user.settings.unblock', 'Unblock')); ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="form-note"><?php echo e(__t('user.settings.blocked_spaces.empty', 'You have not blocked any spaces.')); ?></p>
    <?php endif; ?>
</div>
