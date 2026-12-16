<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Ui;

$subscribers = (int)$newsletter['subscribers_count'];
$issueCount = (int)$newsletter['issues_count'];
$about = trim((string)$newsletter['about']) ?: trim((string)$newsletter['description']);
$subscribed = !empty($newsletter['is_subscribed']);
$more = array_filter($recentIssues ?? [], static fn($edition) => $edition['id'] !== $issue['id']);
?>
<aside class="directory-side">
    <section class="board">
        <header class="board-bar"><h2><?= Ui::silk('information') ?><?= e(__('newsletters.about.title')) ?></h2></header>
        <div class="letter-info">
            <?php if (!empty($newsletter['cover_image_path'])): ?>
                <img class="letter-cover" src="/<?= e(ltrim($newsletter['cover_image_path'], '/')) ?>" alt="">
            <?php endif; ?>
            <a class="letter-name" href="<?= e($path) ?>"><?= e($newsletter['title']) ?></a>
            <div class="letter-stamp"><?= e(__('newsletters.owner')) ?> <a href="/users/<?= e($newsletter['owner_username']) ?>"><?= e($newsletter['owner_display_name']) ?></a></div>
            <?php if ($about !== ''): ?><div class="post-body"><?= Markdown::render($about) ?></div><?php endif; ?>
            <div class="letter-stamp">
                <?= e(__('newsletters.stats.' . ($issueCount === 1 ? 'issue_single' : 'issue_plural'), ['count' => number_format($issueCount)])) ?>
                · <?= e(__('newsletters.stats.' . ($subscribers === 1 ? 'subscriber_single' : 'subscriber_plural'), ['count' => number_format($subscribers)])) ?>
            </div>
            <?php if ($isOwner): ?>
                <a class="button button-secondary" href="<?= e($path) ?>/admin"><?= Ui::silk('cog') ?> <?= e(__('newsletters.admin.button')) ?></a>
            <?php elseif ($authUser): ?>
                <form method="post" action="<?= e($path) ?>/<?= $subscribed ? 'unsubscribe' : 'subscribe' ?>">
                    <?= csrf_field() ?>
                    <button class="button <?= $subscribed ? 'button-secondary' : 'button-primary' ?>" type="submit">
                        <?= e(__($subscribed ? 'newsletters.action.unsubscribe' : 'newsletters.action.subscribe')) ?>
                    </button>
                </form>
            <?php else: ?>
                <a class="button button-primary" href="/login"><?= e(__('letters.subscribe')) ?></a>
            <?php endif; ?>
            <?php if ($newsletter['visibility'] === 'public'): ?>
                <a class="letter-link" href="<?= e($path) ?>/rss"><?= Ui::silk('feed') ?> <?= e(__('newsletters.action.rss')) ?></a>
            <?php endif; ?>
            <?php if (!empty($authUser)): ?><?= Ui::report('newsletter', $newsletter['slug']) ?><?php endif; ?>
        </div>
    </section>
    <?php if ($more): ?>
        <nav class="board about-nav">
            <header class="board-bar"><h2><?= Ui::silk('book_open') ?><?= e(__('letters.more')) ?></h2></header>
            <?php foreach (array_slice($more, 0, 4) as $entry): ?>
                <a href="<?= e($path) ?>/issues/<?= e($entry['public_id']) ?>"><?= e($entry['title']) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</aside>
