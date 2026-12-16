<?php
use RedeLivre\Support\Ui;

$isReaderList = $section === 'subscribers';
$find = __($isReaderList ? 'desk.search' : 'letters.search');
$link = static fn(int $page) => $admin . '?' . http_build_query(['section' => $section, 'order' => $order ?? null, 'q' => $search, 'page' => $page]);
?>
<section class="board">
    <header class="board-bar">
        <h2><?= Ui::silk($icons[$section]) ?><?= e(__('desk.' . $section)) ?></h2>
        <?php if ($isReaderList && (int)$newsletter['subscribers_count'] > 0): ?>
            <a href="<?= e($path) ?>/subscribers.csv" download><?= e(__('desk.export')) ?></a>
        <?php endif; ?>
    </header>
    <form method="get" action="<?= e($admin) ?>" class="desk-search">
        <input type="hidden" name="section" value="<?= e($section) ?>">
        <?php if (!$isReaderList): ?>
            <select name="order" aria-label="<?= e(__('board.view')) ?>">
                <option value="recent"><?= e(__('letters.recent')) ?></option>
                <option value="draft" <?= $order === 'draft' ? 'selected' : '' ?>><?= e(__('desk.drafts')) ?></option>
            </select>
        <?php endif; ?>
        <input type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="<?= e($find) ?>" aria-label="<?= e($find) ?>">
        <button type="submit" class="button button-secondary"><?= e(__('nav.search_submit')) ?></button>
        <?php if ($search !== '' || ($order ?? '') === 'draft'): ?><a href="<?= e($admin) ?>?section=<?= e($section) ?>"><?= e(__('board.clear')) ?></a><?php endif; ?>
    </form>
    <?php if (!$rows): ?>
        <p class="board-empty"><?= e(__($search !== '' || ($order ?? '') === 'draft' ? 'desk.no_matches' : ($isReaderList ? 'newsletters.admin.recent_subscribers.empty' : 'newsletters.issues.empty'))) ?></p>
    <?php endif; ?>
    <?php foreach (array_slice($rows, 0, 15) as $row): ?>
        <article class="desk-row">
            <?php if ($isReaderList): ?>
                <a href="/users/<?= e($row['username']) ?>"><?= e($row['display_name']) ?> <small>@<?= e($row['username']) ?></small></a>
                <span><?= e(__('desk.subscribed')) ?> · <?= timezone_time($row['created_at'], $viewerTimezone, 'Y-m-d') ?></span>
            <?php else: ?>
                <?php $issueUrl = $path . '/issues/' . $row['public_id']; ?>
                <div>
                    <a href="<?= e($issueUrl) ?>"><?= e($row['title']) ?></a>
                    <small><?= e(__($row['status'] === 'published' ? 'newsletters.issues.published_on' : 'newsletters.issues.draft')) ?>
                        · <?= timezone_time($row['published_at'] ?? $row['updated_at'] ?? $row['created_at'], $viewerTimezone, 'Y-m-d H:i') ?></small>
                </div>
                <a class="button button-secondary" href="<?= e($issueUrl) ?>/edit"><?= e(__('common.edit')) ?></a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if ($pageNumber > 1 || count($rows) > 15): ?>
        <nav class="desk-row">
            <?php if ($pageNumber > 1): ?><a href="<?= e($link($pageNumber - 1)) ?>"><?= e(__('board.previous')) ?></a><?php endif; ?>
            <?php if (count($rows) > 15): ?><a href="<?= e($link($pageNumber + 1)) ?>"><?= e(__('board.next')) ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if ($isReaderList && $rows): ?><p class="report-note"><?= e(__('desk.subscriber_note')) ?></p><?php endif; ?>
</section>
