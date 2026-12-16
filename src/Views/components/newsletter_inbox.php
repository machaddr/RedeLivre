<?php
use RedeLivre\Models\NewsletterInbox;
use RedeLivre\Support\Ui;

$meta = $inbox['meta'];
$filters = array_intersect_key($meta, array_flip(['section', 'order', 'q', 'page']));
$linkTo = static fn(array $changes) => '/?' . http_build_query(['tab' => 'newsletters'] + $changes + $filters);
$filtered = $meta['q'] !== '' || $meta['order'] !== 'recent';
?>
<div class="letter-inbox" data-newsletter-inbox>
    <div class="board">
        <nav class="inbox-sections" aria-label="<?= e(__('home.tabs.newsletters')) ?>">
            <?php foreach (NewsletterInbox::SECTIONS as $section): ?>
                <a href="<?= e($linkTo(['section' => $section, 'page' => 1])) ?>"
                    <?= $meta['section'] === $section ? 'aria-current="page"' : '' ?>>
                    <span><?= e(__('inbox.' . $section)) ?></span>
                    <strong><?= (int)$meta['counts'][$section] ?></strong>
                </a>
            <?php endforeach; ?>
        </nav>
        <form class="inbox-search" action="/" method="get" role="search" aria-label="<?= e(__('inbox.search')) ?>">
            <input type="hidden" name="tab" value="newsletters">
            <input type="hidden" name="section" value="<?= e($meta['section']) ?>">
            <input type="search" name="q" dir="auto" maxlength="100" value="<?= e($meta['q']) ?>"
                aria-label="<?= e(__('inbox.search')) ?>" placeholder="<?= e(__('inbox.search')) ?>">
            <select name="order" aria-label="<?= e(__('inbox.sort')) ?>">
                <?php foreach (NewsletterInbox::orders($meta['section']) as $order): ?>
                    <option value="<?= e($order) ?>" <?= $order === $meta['order'] ? 'selected' : '' ?>>
                        <?= e(__('inbox.' . ($order === 'unread' ? 'unread_first' : $order))) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button button-secondary"><?= Ui::silk('magnifier') ?> <?= e(__('nav.search_submit')) ?></button>
        </form>
        <div class="inbox-tools">
            <a href="/newsletters"><?= Ui::silk('email') ?> <?= e(__('inbox.browse')) ?></a>
            <a href="/newsletters/create"><?= Ui::silk('pencil') ?> <?= e(__('newsletters.action.create')) ?></a>
            <?php if ($filtered): ?>
                <a href="<?= e($linkTo(['q' => '', 'order' => 'recent', 'page' => 1])) ?>"><?= e(__('inbox.clear')) ?></a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$inbox['data']): ?>
        <div class="board inbox-empty">
            <p><?= e(__('inbox.' . ($meta['q'] !== '' ? 'no_results' : match ($meta['section']) {
                'owned' => 'no_publications', 'unread' => 'caught_up', default => 'empty',
            }))) ?></p>
        </div>
    <?php endif; ?>

    <?php foreach ($inbox['data'] as $letter): ?>
        <?php
        $archive = '/newsletters/' . rawurlencode($letter['slug']);
        $latest = $letter['latest_issue'];
        $count = (int)$letter['issues_count'];
        $subscribers = (int)$letter['subscribers_count'];
        $unreadIssues = (int)$letter['unread_count'];
        ?>
        <article class="board inbox-publication">
            <header>
                <?php if ($letter['cover_image_path']): ?>
                    <img alt="" class="inbox-cover" loading="lazy" src="/<?= e(ltrim($letter['cover_image_path'], '/')) ?>">
                <?php else: ?>
                    <span class="inbox-cover"><?= Ui::silk('email') ?></span>
                <?php endif; ?>
                <div>
                    <h2><a href="<?= e($archive) ?>" dir="auto"><?= e($letter['title']) ?></a></h2>
                    <div class="inbox-byline">
                        <a dir="auto" href="/users/<?= e(rawurlencode($letter['owner_username'])) ?>"><?= e($letter['owner_display_name']) ?></a>
                        <span><?= e($count === 1 ? __('newsletters.stats.issue_single') : __('newsletters.stats.issue_plural', ['count' => number_format($count)])) ?></span>
                        <span><?= e($subscribers === 1 ? __('newsletters.stats.subscriber_single') : __('newsletters.stats.subscriber_plural', ['count' => number_format($subscribers)])) ?></span>
                    </div>
                </div>
                <?php if ($letter['visibility'] !== 'public'): ?>
                    <strong class="inbox-unread"><?= e(__('inbox.private')) ?></strong>
                <?php elseif ($unreadIssues && $meta['section'] !== 'owned'): ?>
                    <strong class="inbox-unread"><?= e(__('inbox.unread')) ?> · <?= $unreadIssues ?></strong>
                <?php endif; ?>
            </header>
            <div class="inbox-story">
                <?php if (isset($letter['latest_draft'])): ?>
                    <a class="inbox-shortcut" href="<?= e($archive . '/issues/' . rawurlencode($letter['latest_draft']['public_id']) . '/edit') ?>">
                        <strong><?= Ui::silk('pencil') ?> <?= e(__('inbox.resume')) ?></strong>
                        <span dir="auto"><?= e($letter['latest_draft']['title']) ?></span>
                    </a>
                <?php endif; ?>
                <?php if ($latest): ?>
                    <?php $issuePath = $archive . '/issues/' . rawurlencode($latest['public_id']); ?>
                    <div class="inbox-date">
                        <?= e(__('inbox.latest')) ?> · <?= timezone_time($latest['published_at'], $viewerTimezone, 'Y-m-d') ?>
                    </div>
                    <h3><a dir="auto" href="<?= e($issuePath) ?>"><?= e($latest['title']) ?></a></h3>
                    <?php if ($latest['excerpt'] !== ''): ?><p dir="auto"><?= e($latest['excerpt']) ?></p><?php endif; ?>
                    <a class="inbox-read" href="<?= e($issuePath) ?>"><?= e(__('inbox.read')) ?> <?= Ui::icon('arrow-right') ?></a>
                    <?php if (isset($letter['oldest_unread'])): ?>
                        <a class="inbox-shortcut" href="<?= e($archive . '/issues/' . rawurlencode($letter['oldest_unread']['public_id'])) ?>">
                            <strong><?= e(__('inbox.oldest')) ?></strong>
                            <span dir="auto"><?= e($letter['oldest_unread']['title']) ?></span>
                        </a>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if ($letter['description']): ?><p dir="auto"><?= e($letter['description']) ?></p><?php endif; ?>
                    <small><?= e(__('newsletters.issues.empty')) ?></small>
                <?php endif; ?>
            </div>
            <footer>
                <a href="<?= e($archive) ?>"><?= e(__('inbox.archive')) ?></a>
                <?php if ($letter['can_manage']): ?>
                    <a href="<?= e($archive) ?>/issues/create"><?= Ui::silk('pencil') ?> <?= e(__('newsletters.issue.new')) ?></a>
                    <a href="<?= e($archive) ?>/admin"><?= e(__('inbox.manage')) ?></a>
                <?php else: ?>
                    <?= Ui::report('newsletter', $letter['slug']) ?>
                <?php endif; ?>
                <?php if ($unreadIssues && $latest && $meta['section'] !== 'owned'): ?>
                    <form method="post" action="<?= e($archive . '/read?' . http_build_query($filters)) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="issue" value="<?= e($latest['public_id']) ?>">
                        <button class="button button-secondary"><?= e(__('inbox.mark')) ?></button>
                    </form>
                <?php endif; ?>
            </footer>
        </article>
    <?php endforeach; ?>
    <?php if ($meta['pages'] > 1): ?>
        <nav class="pagination" aria-label="<?= e(__('home.tabs.newsletters')) ?>">
            <?php if ($meta['page'] > 1): ?><a rel="prev" href="<?= e($linkTo(['page' => $meta['page'] - 1])) ?>"><?= Ui::icon('arrow-left') ?> <?= e(__('admin.previous')) ?></a><?php endif; ?>
            <span dir="ltr"><?= $meta['page'] ?> / <?= $meta['pages'] ?></span>
            <?php if ($meta['page'] < $meta['pages']): ?><a rel="next" href="<?= e($linkTo(['page' => $meta['page'] + 1])) ?>"><?= e(__('admin.next')) ?> <?= Ui::icon('arrow-right') ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
