<?php
use RedeLivre\Support\Timezones;
use RedeLivre\Support\Ui;

$viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$path = '/spaces/' . rawurlencode($space['slug']);
$sections = ['about' => 'manage.about', 'folders' => 'board.folders', 'people' => 'manage.people', 'moderation' => 'manage.moderation'];
$archiveAction = $isArchivedSpace ? 'manage.restore' : 'manage.archive';
$metrics = [
    'board.threads' => array_sum(array_column($folderCounts, 'topics')),
    'directory.replies' => array_sum(array_column($folderCounts, 'replies')),
    'board.followers' => $followerCount,
    'board.folders' => count($folders),
];
?>
<div class="space-board space-manager">
    <nav class="space-path">
        <a href="/spaces"><?= Ui::silk('folder') ?><?= e(__('nav.spaces')) ?></a>
        <span>›</span><a href="<?= e($path) ?>"><?= e($space['name']) ?></a>
        <span>›</span><?= e(__('board.manage')) ?>
    </nav>
    <header class="space-banner">
        <?php if (!empty($space['image_path'])): ?><img src="/<?= e(ltrim($space['image_path'], '/')) ?>" alt=""><?php endif; ?>
        <div>
            <h1><?= e(__('manage.title', ['name' => $space['name']])) ?></h1>
            <p><?= e(__('chats.show.badge_owner')) ?> · <a href="/users/<?= e($space['owner_username']) ?>"><?= e($space['owner_display_name']) ?></a>
                · <?= e(__t('spaces.visibility.' . $space['visibility'], ucfirst($space['visibility']))) ?></p>
        </div>
        <div class="space-actions">
            <a class="button button-secondary" href="<?= e($path) ?>"><?= e(__('manage.view')) ?></a>
            <?php if (!$isArchivedSpace): ?><a class="button button-primary" href="/posts/create?space=<?= e($space['slug']) ?>"><?= Ui::silk('pencil') ?><?= e(__('directory.start')) ?></a><?php endif; ?>
        </div>
    </header>
    <div class="space-columns">
        <div class="space-main">
            <nav class="space-views" aria-label="<?= e(__('board.manage')) ?>">
                <?php foreach ($sections as $key => $label): ?>
                    <a href="<?= e($path) ?>/settings?section=<?= $key ?>" <?= $section === $key ? 'aria-current="page"' : '' ?>><?= e(__($label)) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (isset($sections[$section])) include __DIR__ . '/manage/' . $section . '.php'; ?>
        </div>
        <aside class="space-aside">
            <section class="board space-info">
                <header class="board-bar"><h2><?= Ui::silk('information') ?><?= e(__('directory.details')) ?></h2></header>
                <dl>
                    <?php foreach ($metrics as $label => $count): ?>
                        <dt><?= e(__($label)) ?></dt><dd><?= number_format($count) ?></dd>
                    <?php endforeach; ?>
                    <dt><?= e(__('manage.status')) ?></dt><dd><?= e(__($isArchivedSpace ? 'board.archive' : 'manage.open')) ?></dd>
                </dl>
            </section>
            <section class="board">
                <header class="board-bar"><h2><?= Ui::silk('cog') ?><?= e(__('manage.access')) ?></h2></header>
                <details class="manager-row">
                    <summary><?= e(__($archiveAction)) ?></summary>
                    <form class="form manager-form" method="post" action="<?= e($path) ?>/archive">
                        <?= csrf_field() ?>
                        <p><?= e(__('manage.readonly')) ?></p>
                        <button class="button button-secondary" name="action" value="<?= $isArchivedSpace ? 'unarchive' : 'archive' ?>"><?= e(__($archiveAction)) ?></button>
                    </form>
                </details>
                <?php if ($canDeleteSpace): ?>
                    <details class="manager-danger">
                        <summary><?= e(__('manage.delete')) ?></summary>
                        <form class="form manager-form" method="post" action="<?= e($path) ?>/delete">
                            <?= csrf_field() ?>
                            <p><?= e(__('manage.delete_hint')) ?></p>
                            <label class="form-group"><?= e(__('manage.confirm', ['slug' => $space['slug']])) ?>
                                <input name="confirm_name" autocomplete="off" required>
                            </label>
                            <button class="button button-danger"><?= e(__('manage.delete')) ?></button>
                        </form>
                    </details>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</div>
