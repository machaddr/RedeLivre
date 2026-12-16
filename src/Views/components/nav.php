<?php
use RedeLivre\Support\Ui;

$area = explode('/', $page ?? '')[0];
$searchTerm = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
$navigation = [
    ['/', 'house', __t('nav.home', 'Home'), in_array($area, ['welcome', 'home'], true)],
    ['/spaces', 'comments', __t('nav.spaces', 'Spaces'), in_array($area, ['discussions', 'spaces', 'posts'], true)],
    ['/newsletters', 'email', __t('nav.newsletters', 'Newsletters'), $area === 'newsletters'],
    $authUser
        ? ['/chats', 'comment', __t('nav.chats', 'Chats'), $area === 'chats']
        : ['/about', 'world', __t('nav.about', 'About'), $area === 'about'],
];
?>
<div class="nav-bar">
    <a class="brand" href="/" aria-label="<?= e($siteName) ?>">
        <img src="/assets/img/redelivre.png" width="50" height="50" alt="">
        <span><?= e($siteName) ?></span>
    </a>
    <nav class="primary-links" aria-label="<?= e(__t('nav.primary', 'Main menu')) ?>">
        <?php foreach ($navigation as [$url, $icon, $label, $active]): ?>
            <a href="<?= e($url) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                <?= Ui::silk($icon) ?><?= e($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="nav-tools">
        <form method="get" action="/search" class="nav-search" role="search">
            <label class="visually-hidden" for="nav-search-input"><?= e(__t('nav.search_label', 'Search')) ?></label>
            <input type="search" id="nav-search-input" name="q" value="<?= e($searchTerm) ?>"
                   placeholder="<?= e(__t('nav.search_label', 'Search')) ?>">
            <button type="submit" aria-label="<?= e(__t('nav.search_submit', 'Search')) ?>"><?= Ui::icon('magnifying-glass') ?></button>
        </form>
        <a class="nav-search-link" href="/search" aria-label="<?= e(__t('nav.search_label', 'Search')) ?>"><?= Ui::icon('magnifying-glass') ?></a>
        <?php if ($authUser): ?>
            <a href="/posts/create" class="nav-action" aria-label="<?= e(__t('nav.new_post', 'New post')) ?>">
                <?= Ui::silk('pencil') ?><span><?= e(__t('nav.new_post', 'New post')) ?></span>
            </a>
            <a href="/notifications" class="nav-alerts" aria-live="polite" data-count="<?= $unread ?>"
               data-label="<?= e(__t('nav.notifications_aria', 'Notifications')) ?>" aria-label="<?= e(__t('nav.notifications_aria', 'Notifications')) ?> (<?= $unread ?>)">
                <?= Ui::silk('bell') ?><b <?= $unread ? '' : 'hidden' ?>><?= $unread > 99 ? '99+' : $unread ?></b>
            </a>
            <details class="account">
                <summary aria-label="<?= e(__t('nav.account', 'Account menu')) ?>">
                    <?php
                    $avatarSize = 'xsmall';
                    $avatarName = $authUser['display_name'];
                    $avatarImage = $authUser['profile_image_path'] ?? null;
                    $avatarAlt = '';
                    $avatarClass = '';
                    include base_path('src/Views/components/avatar.php');
                    ?>
                    <?= Ui::icon('caret-down') ?>
                </summary>
                <nav class="account-menu" aria-label="<?= e(__t('nav.account', 'Account menu')) ?>">
                    <a class="account-profile" href="/users/<?= e(rawurlencode($authUser['username'])) ?>">
                        <?php $avatarSize = 'medium'; include base_path('src/Views/components/avatar.php'); ?>
                        <span class="account-name"><strong><?= e($authUser['display_name']) ?></strong>@<?= e($authUser['username']) ?></span>
                        <?= Ui::icon('caret-right') ?>
                    </a>
                    <a href="/users/<?= e(rawurlencode($authUser['username'])) ?>/following"><?= Ui::silk('group') ?><?= e(__t('nav.connections', 'My connections')) ?></a>
                    <a href="/stats"><?= Ui::silk('chart_bar') ?><?= e(__t('nav.stats', 'Stats')) ?></a>
                    <a href="/reports"><?= Ui::silk('information') ?><?= e(__('reports.history')) ?></a>
                    <a href="/settings/profile"><?= Ui::silk('cog') ?><?= e(__t('nav.settings', 'Settings')) ?></a>
                    <?php if (!empty($authUser['is_admin'])): ?>
                        <a href="/admin/settings"><?= Ui::silk('key') ?><?= e(__t('nav.admin', 'Admin')) ?></a>
                    <?php endif; ?>
                    <form method="post" action="/logout">
                        <?= csrf_field() ?>
                        <button type="submit"><?= Ui::silk('door_out') ?><?= e(__t('nav.sign_out', 'Sign out')) ?></button>
                    </form>
                </nav>
            </details>
        <?php else: ?>
            <a class="nav-login" href="/login"><?= e(__t('nav.sign_in', 'Sign in')) ?></a>
            <a class="nav-action" href="/register"><?= e(__t('nav.join', 'Join')) ?></a>
        <?php endif; ?>
    </div>
</div>
