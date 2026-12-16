<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Ui;

$lists = [];
if ($ownedNewsletters) {
    $lists[] = [__t('newsletters.owned.title', 'Your newsletters'), $ownedNewsletters];
}
$lists[] = [__t('directory.public_letters', 'Public newsletters'), $newsletters];
?>
<header class="section-header">
    <div>
        <h1><?= e(__t('newsletters.title', 'Newsletters')) ?></h1>
        <p><?= e(__t('newsletters.intro', 'Read an issue here, subscribe with your account or follow along with RSS.')) ?></p>
    </div>
    <?php if ($authUser): ?>
        <a class="button button-primary" href="/newsletters/create"><?= e(__t('newsletters.action.create', 'Create a newsletter')) ?></a>
    <?php endif; ?>
</header>
<?php foreach ($lists as [$heading, $entries]): ?>
    <section class="board">
        <header class="board-bar"><h2><?= Ui::silk('email') ?><?= e($heading) ?></h2></header>
        <ul class="catalog">
            <?php foreach ($entries as $newsletter): ?>
                <?php
                $url = '/newsletters/' . $newsletter['slug'];
                $isOwner = $authUser && (int)$authUser['id'] === (int)$newsletter['owner_id'];
                $subscribed = !empty($newsletter['is_subscribed']);
                $issues = (int)$newsletter['issues_count'];
                $subscribers = (int)$newsletter['subscribers_count'];
                ?>
                <li>
                    <div class="catalog-icon">
                        <?php if ($newsletter['cover_image_path']): ?>
                            <img src="/<?= e(ltrim($newsletter['cover_image_path'], '/')) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <?= Ui::silk('newspaper') ?>
                        <?php endif; ?>
                    </div>
                    <div class="catalog-body">
                        <h3><a href="<?= e($url) ?>"><?= e($newsletter['title']) ?></a></h3>
                        <div class="markdown-content"><?= Markdown::renderPreview((string)$newsletter['description'], 200) ?></div>
                        <div class="space-meta">
                            <a href="/users/<?= e($newsletter['owner_username']) ?>"><?= e($newsletter['owner_display_name']) ?></a> ·
                            <?= e($issues === 1 ? __t('newsletters.stats.issue_single', '1 issue') : __t('newsletters.stats.issue_plural', ':count issues', ['count' => number_format($issues)])) ?> ·
                            <?= e($subscribers === 1 ? __t('newsletters.stats.subscriber_single', '1 subscriber') : __t('newsletters.stats.subscriber_plural', ':count subscribers', ['count' => number_format($subscribers)])) ?>
                            <?php if ($authUser): ?> · <?= Ui::report('newsletter', $newsletter['slug']) ?><?php endif; ?>
                            <?php if ($newsletter['visibility'] === 'private'): ?> · <?= e(__t('spaces.visibility.private', 'Private')) ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="catalog-meta">
                        <?php if ($authUser && !$isOwner): ?>
                            <form method="post" action="<?= e($url) ?>/<?= $subscribed ? 'unsubscribe' : 'subscribe' ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="button <?= $subscribed ? 'button-secondary' : 'button-primary' ?>">
                                    <?= e($subscribed ? __t('newsletters.action.unsubscribe', 'Unsubscribe') : __t('newsletters.action.subscribe', 'Subscribe')) ?>
                                </button>
                            </form>
                        <?php elseif ($isOwner): ?>
                            <a href="<?= e($url) ?>/admin"><?= e(__t('newsletters.admin.button', 'Admin')) ?></a>
                        <?php else: ?>
                            <a href="<?= e($url) ?>"><?= e(__t('directory.archive', 'Read issues')) ?> <?= Ui::icon('arrow-right') ?></a>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$entries): ?><p class="board-empty"><?= e(__t('newsletters.discover.empty', 'No newsletters have been published yet.')) ?></p><?php endif; ?>
    </section>
<?php endforeach; ?>
