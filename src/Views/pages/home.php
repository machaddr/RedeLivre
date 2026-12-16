<?php
use RedeLivre\Support\Timezones;
use RedeLivre\Support\Ui;

$viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$tabs = [
    'following' => __t('home.tabs.followers', 'Following'),
    'spaces' => __t('home.tabs.spaces', 'Spaces'),
    'newsletters' => __t('home.tabs.newsletters', 'Newsletters'),
    'recent' => __t('home.tabs.recent', 'Recent'),
];
$emptyMessage = match ($activeFeedTab) {
    'following' => __t('home.followed_feed.empty', 'No posts from people you follow yet.'),
    'spaces' => __t('home.spaces_feed.empty', 'Follow spaces to see their latest posts here.'),
    default => __t('directory.empty', 'No discussions here yet.'),
};
?>
<div class="layout-grid layout-grid-home">
    <section class="grid-primary">
        <h1 class="visually-hidden"><?= e($tabs[$activeFeedTab]) ?></h1>
        <nav class="feed-tabs" aria-label="<?= e(__t('home.feed.heading', 'General feed')) ?>">
            <?php foreach ($tabs as $tab => $label): ?>
                <a href="/?tab=<?= e($tab) ?>" <?= $activeFeedTab === $tab ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($feedItems): ?>
            <?php include base_path('src/Views/components/feed_list.php'); ?>
        <?php elseif ($activeFeedTab === 'newsletters'): ?>
            <?php include base_path('src/Views/components/newsletter_inbox.php'); ?>
        <?php else: ?>
            <div class="panel">
                <p class="empty-state"><?= e($emptyMessage) ?></p>
                <a class="button button-secondary" href="/spaces">
                    <?= e(__t('welcome.browse', 'Browse spaces')) ?>
                </a>
            </div>
        <?php endif; ?>
    </section>
    <aside class="directory-side home-directory">
        <?php foreach (['spaces' => $spaces, 'newsletters' => $sidebarNewsletters] as $section => $entries): ?>
            <?php $isSpace = $section === 'spaces'; ?>
            <section class="board">
                <header class="board-bar">
                    <h2><?= Ui::silk($isSpace ? 'folder' : 'email') ?><?= e($tabs[$section]) ?></h2>
                    <a href="/<?= $section ?>"><?= e(__('directory.all')) ?><?= Ui::icon('arrow-right') ?></a>
                </header>
                <?php if ($entries): ?>
                    <ul class="home-directory-list">
                        <?php foreach ($entries as $entry): ?>
                            <?php
                            $picture = $entry[$isSpace ? 'image_path' : 'cover_image_path'] ?? null;
                            $following = $entry[$isSpace ? 'is_following' : 'is_subscribed'] ?? false;
                            $url = '/' . $section . '/' . rawurlencode($entry['slug']) . ($isSpace ? '?tab=discussions' : '');
                            ?>
                            <li>
                                <a href="<?= e($url) ?>">
                                    <?php if ($picture): ?>
                                        <img class="home-directory-cover" src="/<?= e(ltrim($picture, '/')) ?>" alt="" loading="lazy" width="36" height="36">
                                    <?php else: ?>
                                        <span class="home-directory-cover"><?= Ui::silk($isSpace ? 'folder_page' : 'newspaper') ?></span>
                                    <?php endif; ?>
                                    <span>
                                        <strong dir="auto"><?= e($entry[$isSpace ? 'name' : 'title']) ?></strong>
                                        <small><?= e($entry['owner_display_name']) ?>
                                            <?php if ($isSpace): ?>
                                                · <?= e($entry['owner_node']) ?>
                                            <?php else: ?>
                                                · <?= e((int)$entry['issues_count'] === 1 ? __('newsletters.stats.issue_single') : __('newsletters.stats.issue_plural', ['count' => number_format($entry['issues_count'])])) ?>
                                            <?php endif; ?>
                                        </small>
                                    </span>
                                    <?php if ($following): ?>
                                        <span title="<?= e(__($isSpace ? 'home.tabs.followers' : 'desk.subscribed')) ?>">
                                            <?= Ui::silk('star') ?><span class="visually-hidden"><?= e(__($isSpace ? 'home.tabs.followers' : 'desk.subscribed')) ?></span>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <a class="home-directory-create" href="/<?= $section ?>/create">
                    <span aria-hidden="true">+</span>
                    <?= e(__($isSpace ? 'home.sidebar.create_space' : 'newsletters.action.create')) ?>
                </a>
            </section>
        <?php endforeach; ?>
    </aside>
</div>
