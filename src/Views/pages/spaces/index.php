<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Ui;

$lists = [];
if ($managedSpaces) {
    $lists[] = [__t('spaces.hidden.title', 'Your hidden spaces'), $managedSpaces];
}
$lists[] = [__t('directory.public_spaces', 'Public spaces'), $spaces];
?>
<header class="section-header">
    <div>
        <h1><?= e(__t('spaces.title', 'Spaces')) ?></h1>
        <p><?= e(__t('spaces.intro', 'Each space is a forum. Choose a subject and see what people are talking about.')) ?></p>
    </div>
    <?php if ($authUser): ?>
        <a class="button button-primary" href="/spaces/create"><?= e(__t('spaces.button.create', 'Create a new space')) ?></a>
    <?php endif; ?>
</header>
<?php foreach ($lists as [$heading, $entries]): ?>
    <section class="board">
        <header class="board-bar">
            <h2><?= Ui::silk('folder') ?><?= e($heading) ?></h2>
            <a href="/discussions"><?= e(__t('directory.discussions', 'All discussions')) ?><?= Ui::icon('arrow-right') ?></a>
        </header>
        <div class="forum-directory">
            <div class="forum-heading">
                <span><?= e(__('nav.spaces')) ?></span>
                <span><?= e(__('board.threads')) ?></span>
                <span><?= e(__('directory.replies')) ?></span>
                <span><?= e(__('directory.last')) ?></span>
            </div>
            <?php foreach ($entries as $space): ?>
                <?php
                $url = '/spaces/' . rawurlencode($space['slug']);
                $activity = $overview[$space['id']] ?? null;
                ?>
                <article class="forum-row">
                    <div class="forum-name">
                        <div class="catalog-icon">
                            <?php if ($space['image_path']): ?>
                                <img src="/<?= e(ltrim($space['image_path'], '/')) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <?= Ui::silk($space['visibility'] === 'public' ? 'folder_page' : 'key') ?>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h3><a href="<?= e($url) ?>"><?= e($space['name']) ?></a></h3>
                            <?php if ($space['description']): ?><p><?= e(Markdown::summary($space['description'], 125)) ?></p><?php endif; ?>
                            <small><?= e(__('spaces.led_by_label')) ?> <a href="/users/<?= e($space['owner_username']) ?>"><?= e($space['owner_display_name']) ?></a>
                                · <a href="<?= e($url) ?>?tab=home"><?= e(__('directory.details')) ?></a>
                                <?php if ($authUser && empty($space['archived'])): ?> · <?= Ui::report('space', $space['slug']) ?><?php endif; ?>
                                <?php if (!empty($space['archived'])): ?> · <?= e(__('board.archive')) ?><?php endif; ?>
                            </small>
                        </div>
                    </div>
                    <div class="forum-amount"><?= number_format($activity['topics'] ?? 0) ?> <small><?= e(__((int)($activity['topics'] ?? 0) === 1 ? 'board.topic' : 'board.threads')) ?></small></div>
                    <div class="forum-amount"><?= number_format($activity['reply_total'] ?? 0) ?> <small><?= e(__((int)($activity['reply_total'] ?? 0) === 1 ? 'board.reply' : 'directory.replies')) ?></small></div>
                    <div class="forum-last">
                        <?php if ($activity): ?>
                            <a href="/posts/<?= e($activity['public_id']) ?><?= $activity['reply_id'] ? '#comment-' . e($activity['reply_id']) : '' ?>"><?= e($activity['title']) ?></a>
                            <small><a href="/users/<?= e($activity['username']) ?>"><?= e($activity['username']) ?></a> · <?= Ui::relativeTime($activity['active_at']) ?></small>
                        <?php elseif (empty($space['archived']) && $authUser): ?>
                            <a href="/posts/create?space=<?= e($space['slug']) ?>"><?= e(__('board.first')) ?></a>
                        <?php else: ?>
                            <small><?= e(__('board.none')) ?></small>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (!$entries): ?><p class="board-empty"><?= e(__('spaces.empty')) ?></p><?php endif; ?>
        </div>
        <?php if (!$entries): ?><p class="board-empty"><?= e(__t('spaces.empty', 'No spaces have been created yet.')) ?></p><?php endif; ?>
    </section>
<?php endforeach; ?>

<?php if ($hasNext || $pageNumber > 1): ?>
    <nav class="space-pager">
        <?php if ($pageNumber > 1): ?><a href="?page=<?= $pageNumber - 1 ?>"><?= e(__('board.previous')) ?></a><?php endif; ?>
        <?php if ($hasNext): ?><a href="?page=<?= $pageNumber + 1 ?>"><?= e(__('board.next')) ?></a><?php endif; ?>
    </nav>
<?php endif; ?>
