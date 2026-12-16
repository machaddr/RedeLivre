<?php
use RedeLivre\Support\ProfileSettings;

$options = [
    'notify_chat_messages' => __t('user.settings.notifications.chat', 'New chat messages'),
    'notify_space_posts' => __t('user.settings.notifications.space_posts', 'New posts in spaces you follow or manage'),
    'notify_comments' => __t('user.settings.notifications.comments', 'New comments on your posts'),
    'notify_followed_users' => __t('user.settings.notifications.followed_users', 'New posts from people you follow'),
    'notify_reactions' => __t('user.settings.notifications.reactions', 'New reactions on your posts or comments'),
    'notify_mentions' => __t('user.settings.notifications.mentions', 'Mentions of @username in posts or comments'),
    'notify_new_followers' => __t('user.settings.notifications.followers', 'New people who follow you'),
    'require_follow_request' => __t('user.settings.privacy.require_approval', 'Require approval for new followers'),
    'keep_notifications' => __t('user.settings.privacy.keep_notifications', 'Keep notifications after viewing'),
    'show_following' => __t('user.settings.privacy.show_following', 'Allow others to see who I follow'),
    'show_followers' => __t('user.settings.privacy.show_followers', 'Allow others to see who follows me'),
    'show_followed_spaces' => __t('user.settings.privacy.show_spaces', 'Allow others to see the spaces I follow'),
    'notify_newsletters' => __t('settings.newsletter_alerts', 'New newsletter editions'),
];
$fields = $section === 'notifications' ? ProfileSettings::ALERTS : ProfileSettings::PRIVACY;
?>
<div class="settings-options">
    <?php foreach ($fields as $key): ?>
        <label class="form-check">
            <input type="checkbox" name="<?= e($key) ?>" value="1" <?= !empty($authUser[$key]) ? 'checked' : '' ?>>
            <span><?= e($options[$key]) ?></span>
        </label>
    <?php endforeach; ?>
</div>
