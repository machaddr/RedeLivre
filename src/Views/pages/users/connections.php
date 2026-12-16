<?php
use RedeLivre\Support\Ui;
use RedeLivre\Support\Timezones;

$viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$isSpace = $tab === 'spaces_followed';
$heading = $isSelf ? match ($tab) {
    'followers' => __t('connections.followers', 'Your followers'),
    'following' => __t('connections.following', 'People you follow'),
    'spaces_followed' => __t('connections.spaces', 'Spaces you follow'),
} : $tabs[$tab][2];
?>
<div class="account-layout">
    <aside class="account-sidebar">
        <?php include base_path('src/Views/components/profile_identity.php'); ?>
        <nav class="connection-tabs" aria-label="<?= e(__t('connections.nav', 'Profile lists')) ?>">
            <?php foreach ($tabs as $key => [$path, $icon, $label]): ?>
                <?php if ($counts[$key] !== null): ?>
                    <a href="<?= e($profilePath . '/' . $path) ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>>
                        <?= Ui::silk($icon) ?><span><?= e($label) ?></span><strong><?= number_format($counts[$key]) ?></strong>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </aside>
    <section class="board connection-panel">
        <header class="board-bar">
            <h1><?= Ui::silk($tabs[$tab][1]) ?><?= e($heading) ?></h1>
            <?php if ($isSelf): ?>
                <a href="/settings/profile?section=privacy"><?= Ui::silk('key') ?><?= e(__t('connections.privacy', 'Privacy')) ?></a>
            <?php endif; ?>
        </header>
        <?php if (!$rows): ?>
            <?php if ($isSelf): ?>
                <?php include base_path('src/Views/components/connection_suggestions.php'); ?>
            <?php else: ?>
                <p class="board-empty"><?= e(__t('connections.empty', 'There’s nothing to show here yet.')) ?></p>
            <?php endif; ?>
        <?php else: ?>
            <ul class="connection-list">
                <?php foreach ($rows as $item): ?>
                    <?php
                    $url = $isSpace ? '/spaces/' . rawurlencode($item['slug']) : '/users/' . rawurlencode($item['username']);
                    $avatarName = $isSpace ? $item['name'] : ($item['display_name'] ?: $item['username']);
                    $avatarImage = $isSpace ? $item['image_path'] : $item['profile_image_path'];
                    $avatarSize = 'medium';
                    $avatarAlt = '';
                    ?>
                    <li>
                        <a class="connection-entry" href="<?= e($url) ?>">
                            <?php include base_path('src/Views/components/avatar.php'); ?>
                            <span class="connection-info">
                                <strong><?= e($avatarName) ?></strong>
                                <?php if ($isSpace): ?>
                                    <span>/<?= e($item['slug']) ?> · <?= e($item['visibility']) ?> · @<?= e($item['owner_username']) ?>@<?= e($item['owner_node']) ?></span>
                                    <span><?= e(__t('user.profile.stats.followers', 'Followers')) ?> <?= number_format((int)$item['followers_count']) ?></span>
                                <?php else: ?>
                                    <span>@<?= e($item['username']) ?></span>
                                    <?php if (!empty($item['bio'])): ?><span><?= e(mb_strimwidth($item['bio'], 0, 130, '…')) ?></span><?php endif; ?>
                                <?php endif; ?>
                            </span>
                            <span class="connection-date">
                                <?= e(__t('connections.since', 'Since')) ?> <?= timezone_time($item['created_at'], $viewerTimezone, 'Y-m-d') ?>
                            </span>
                            <?= Ui::icon('caret-right') ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($lastPage > 1): ?>
                <nav class="pagination">
                    <?php if ($currentPage > 1): ?><a href="?page=<?= $currentPage - 1 ?>" rel="prev"><?= Ui::icon('arrow-left') ?><?= e(__t('directory.newer', 'Newer')) ?></a><?php endif; ?>
                    <span><?= $currentPage ?> / <?= $lastPage ?></span>
                    <?php if ($currentPage < $lastPage): ?><a href="?page=<?= $currentPage + 1 ?>" rel="next"><?= e(__t('directory.older', 'Older')) ?><?= Ui::icon('arrow-right') ?></a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
