<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Ui;

$path = '/newsletters/' . rawurlencode($newsletter['slug']);
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$pageLink = static fn(int $page) => $path . '?' . http_build_query(['q' => $search, 'order' => $order, 'page' => $page]);
?>
<div class="letters-layout">
    <article class="board letters-archive">
        <header class="board-bar">
            <h1><?= Ui::silk('email') ?><?= e($newsletter['title']) ?></h1>
            <?php if ($isOwner): ?><a href="<?= e($path) ?>/issues/create"><?= e(__('newsletters.issue.new')) ?></a><?php endif; ?>
        </header>
        <h2 class="letter-strip"><?= e(__('letters.archive')) ?></h2>
        <form class="letter-filter" method="get" role="search" action="<?= e($path) ?>">
            <input type="search" maxlength="100" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('letters.search')) ?>" aria-label="<?= e(__('letters.search')) ?>">
            <select name="order" aria-label="<?= e(__('board.view')) ?>">
                <?php foreach ($orders as $mode): ?>
                    <option value="<?= e($mode) ?>" <?= $mode === $order ? 'selected' : '' ?>><?= e(__('letters.' . $mode)) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button button-secondary"><?= Ui::silk('magnifier') ?> <?= e(__('nav.search_submit')) ?></button>
            <?php if ($search !== '' || $order !== 'recent'): ?><a href="<?= e($path) ?>"><?= e(__('board.clear')) ?></a><?php endif; ?>
        </form>
        <?php if (!$issues): ?>
            <p class="board-empty"><?= e(__($search !== '' || $order === 'draft' ? 'letters.none' : 'newsletters.issues.empty')) ?></p>
        <?php endif; ?>
        <?php foreach ($issues as $edition): ?>
            <?php
            $issueUrl = $path . '/issues/' . rawurlencode($edition['public_id']);
            $draft = $edition['status'] !== 'published';
            ?>
            <section class="letters-item">
                <div class="letter-stamp">
                    <?= Ui::silk($draft ? 'pencil' : 'calendar') ?>
                    <?= $draft ? e(__('newsletters.issues.draft')) : timezone_time($edition['published_at'], $viewerTimezone, 'Y-m-d') ?>
                </div>
                <h3><a href="<?= e($issueUrl) ?>"><?= e($edition['title']) ?></a></h3>
                <p><?= e(Markdown::summary($edition['body'])) ?></p>
                <a class="letter-link" href="<?= e($issueUrl) ?>"><?= e(__('letters.read')) ?> <?= Ui::icon('arrow-right') ?></a>
                <?php if ($isOwner && $draft): ?>
                    <a class="letter-link" href="<?= e($issueUrl) ?>/edit"><?= e(__('newsletters.issue.edit_draft')) ?></a>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        <?php if ($pageNumber > 1 || $hasNext): ?>
            <nav class="letter-pager">
                <?php if ($pageNumber > 1): ?><a href="<?= e($pageLink($pageNumber - 1)) ?>"><?= Ui::icon('arrow-right') ?> <?= e(__('directory.newer')) ?></a><?php endif; ?>
                <?php if ($hasNext): ?><a href="<?= e($pageLink($pageNumber + 1)) ?>"><span><?= e(__('directory.older')) ?></span> <?= Ui::icon('arrow-right') ?></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </article>
    <?php include base_path('src/Views/components/letter_sidebar.php'); ?>
</div>
