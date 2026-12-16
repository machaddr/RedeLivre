<?php
use RedeLivre\Support\Timezones;
use RedeLivre\Support\Ui;

$viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$path = '/newsletters/' . rawurlencode($newsletter['slug']);
$admin = $path . '/admin';
$icons = ['overview' => 'chart_bar', 'issues' => 'email', 'subscribers' => 'group', 'settings' => 'cog'];
?>
<div class="newsletter-desk">
    <header class="desk-heading">
        <div>
            <a href="<?= e($path) ?>"><?= Ui::icon('arrow-right') ?> <?= e(__('newsletters.issue.back')) ?></a>
            <h1><?= e($newsletter['title']) ?></h1>
        </div>
        <a class="button button-primary" href="<?= e($path) ?>/issues/create"><?= Ui::silk('pencil') ?><?= e(__('newsletters.issue.new')) ?></a>
    </header>
    <nav class="feed-tabs" aria-label="<?= e(__('newsletters.admin.panel_title')) ?>">
        <?php foreach ($sections as $name): ?>
            <a href="<?= e($admin) ?>?section=<?= $name ?>" <?= $section === $name ? 'aria-current="page"' : '' ?>>
                <?= Ui::silk($icons[$name]) ?><?= e(__('desk.' . $name)) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if ($section === 'overview'): ?>
        <?php include __DIR__ . '/admin/overview.php'; ?>
    <?php elseif ($section === 'settings'): ?>
        <?php include __DIR__ . '/admin/settings.php'; ?>
    <?php else: ?>
        <?php include __DIR__ . '/admin/list.php'; ?>
    <?php endif; ?>
</div>
