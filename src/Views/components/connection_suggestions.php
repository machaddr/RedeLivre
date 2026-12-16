<?php
use RedeLivre\Support\Ui;

[$intro, $action, $destination, $button, $subheading] = match ($tab) {
    'followers' => [
        __t('connections.no_followers', 'No followers yet. Share your profile with a friend, or introduce yourself in a Space.'),
        __t('connections.post', 'Write a post'), '/posts/create', 'pencil',
        __t('connections.join', 'Conversations to join'),
    ],
    'following' => [
        __t('connections.no_following', 'When you find someone you’d like to read again, open their profile and choose Follow.'),
        __t('connections.read', 'Browse discussions'), '/discussions', 'comments',
        __t('connections.people', 'People posting recently'),
    ],
    'spaces_followed' => [
        __t('connections.no_spaces', 'Follow a Space to see its latest discussions in your feed.'),
        __t('welcome.browse', 'Browse spaces'), '/spaces', 'folder',
        __t('connections.active', 'Active Spaces'),
    ],
};
?>
<div class="connection-intro">
    <p><?= e($intro) ?></p>
    <div class="welcome-actions">
        <a href="<?= e($destination) ?>" class="button button-primary"><?= Ui::silk($button) ?><?= e($action) ?></a>
        <?php if ($tab === 'followers'): ?>
            <button type="button" class="button button-secondary" data-copy-profile hidden
                    data-success="<?= e(__t('connections.copied', 'Link copied')) ?>" aria-live="polite">
                <?= Ui::silk('connect') ?><span><?= e(__t('connections.copy', 'Copy profile link')) ?></span>
            </button>
        <?php endif; ?>
    </div>
</div>
<?php if ($suggestions): ?>
    <h2 class="connection-subheading"><?= e($subheading) ?></h2>
    <ul class="connection-list">
        <?php foreach ($suggestions as $item): ?>
            <?php
            $avatarName = $isSpace ? $item['name'] : ($item['display_name'] ?: $item['username']);
            $avatarImage = $isSpace ? $item['image_path'] : $item['profile_image_path'];
            $avatarSize = 'medium';
            $avatarAlt = '';
            $entryPath = match ($tab) {
                'spaces_followed' => '/spaces/' . rawurlencode($item['slug']),
                'following' => '/users/' . rawurlencode($item['username']),
                'followers' => '/posts/' . rawurlencode($item['public_id']),
            };
            ?>
            <li>
                <a class="connection-entry" href="<?= e($entryPath) ?>">
                    <?php if ($isSpace && !$avatarImage): ?>
                        <span class="connection-folder"><?= Ui::silk('folder_page') ?></span>
                    <?php else: ?>
                        <?php include base_path('src/Views/components/avatar.php'); ?>
                    <?php endif; ?>
                    <span class="connection-info">
                        <?php if ($isSpace): ?>
                            <strong><?= e($avatarName) ?></strong>
                            <span>/<?= e($item['slug']) ?></span>
                        <?php elseif ($tab === 'following'): ?>
                            <strong><?= e($avatarName) ?> <small>@<?= e($item['username']) ?></small></strong>
                            <span><?= e($item['title']) ?></span>
                        <?php else: ?>
                            <strong><?= e($item['title']) ?></strong>
                            <span>@<?= e($item['username']) ?><?= $item['forum'] ? ' · ' . e($item['forum']) : '' ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="connection-date">
                        <?= $isSpace ? e(__t('user.profile.stats.posts', 'Posts')) . ' ' . number_format((int)$item['topics']) : Ui::relativeTime($item['published_at']) ?>
                    </span>
                    <?= Ui::icon('caret-right') ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
