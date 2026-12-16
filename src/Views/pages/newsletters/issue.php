<?php
use RedeLivre\Support\Ui;

$path = '/newsletters/' . rawurlencode($newsletter['slug']);
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$isDraft = $issue['status'] !== 'published';
$minutes = max(1, (int)ceil(preg_match_all('/\S+/u', strip_tags($issue['rendered_body'])) / 220));
?>
<div class="letters-layout">
    <article class="board letter-reader">
        <header class="board-bar">
            <a href="<?= e($path) ?>"><?= Ui::silk('email_open') ?> <?= e($newsletter['title']) ?></a>
            <?php if ($isOwner): ?>
                <a href="<?= e($path) ?>/issues/<?= e($issue['public_id']) ?>/edit">
                    <?= e(__($isDraft ? 'newsletters.issue.edit_draft' : 'newsletters.issue.edit')) ?>
                </a>
            <?php endif; ?>
        </header>
        <div class="letter-paper">
            <h1><?= e($issue['title']) ?></h1>
            <div class="letter-stamp">
                <a href="/users/<?= e($newsletter['owner_username']) ?>"><?= e($newsletter['owner_display_name']) ?></a>
                <span>·</span>
                <?= $isDraft ? e(__('newsletters.issues.draft')) : timezone_time($issue['published_at'], $viewerTimezone, 'Y-m-d') ?>
                <span>·</span> <?= e(__('letters.minutes', ['n' => $minutes])) ?>
            </div>
            <?php if (!empty($authUser) && !$isDraft): ?><?= Ui::report('issue', $issue['public_id']) ?><?php endif; ?>
            <div class="reader-tools" hidden>
                <button type="button" data-size="-1" aria-label="<?= e(__('letters.smaller')) ?>">A−</button>
                <button type="button" data-size="1" aria-label="<?= e(__('letters.larger')) ?>">A+</button>
                <?php if (!$isDraft && $newsletter['visibility'] === 'public'): ?>
                    <button type="button" data-copy data-done="<?= e(__('letters.copied')) ?>"><?= e(__('letters.copy')) ?></button>
                <?php endif; ?>
                <button type="button" data-print><?= e(__('letters.print')) ?></button>
                <span role="status"></span>
            </div>
            <div class="post-body"><?= $issue['rendered_body'] ?></div>
            <nav class="letter-pager">
                <a href="<?= e($path) ?>"><?= Ui::icon('arrow-right') ?> <?= e(__('newsletters.issue.back')) ?></a>
                <?php if ($isOwner): ?><a href="<?= e($path) ?>/issues/create"><?= e(__('newsletters.issue.new')) ?></a><?php endif; ?>
            </nav>
        </div>
    </article>
    <?php include base_path('src/Views/components/letter_sidebar.php'); ?>
</div>
