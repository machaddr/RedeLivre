<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Timezones;
use RedeLivre\Support\Ui;

$viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));
$boardPath = '/spaces/' . rawurlencode($space['slug']);
$archived = !empty($space['archived']);
$currentFolder = $activeFolder['slug'] ?? null;
$writeUrl = '/posts/create?' . http_build_query(['space' => $space['slug'], 'folder' => $currentFolder]);
$totalTopics = array_sum(array_column($folderCounts, 'topics'));
$totalReplies = array_sum(array_column($folderCounts, 'replies'));
$boardLink = static function (array $changes = []) use ($boardPath, $currentFolder, $sort, $search): string {
    $query = $changes + ['folder' => $currentFolder, 'sort' => $sort === 'active' ? null : $sort, 'q' => $search === '' ? null : $search];
    $params = http_build_query($query);
    return $boardPath . ($params === '' ? '' : '?' . $params);
};
?>
<div class="space-board">
    <nav class="space-path">
        <a href="/spaces"><?= Ui::silk('folder') ?><?= e(__('nav.spaces')) ?></a>
        <span>›</span><a href="<?= e($boardPath) ?>"><?= e($space['name']) ?></a>
        <?php if ($activeFolder): ?><span>›</span><?= e($activeFolder['name']) ?><?php endif; ?>
    </nav>
    <header class="space-banner">
        <?php if (!empty($space['image_path'])): ?><img src="/<?= e(ltrim($space['image_path'], '/')) ?>" alt=""><?php endif; ?>
        <div>
            <h1><?= e($space['name']) ?></h1>
            <?php if ($archived): ?><strong><?= e(__('board.archive')) ?></strong><?php endif; ?>
            <?php if (!empty($space['description'])): ?><p><?= e(Markdown::summary($space['description'], 160)) ?></p><?php endif; ?>
        </div>
        <div class="space-actions">
            <?php if ($authUser): ?>
                <form method="post" action="<?= e($boardPath) ?>/<?= $isFollowingSpace ? 'unfollow' : 'follow' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? $boardPath) ?>">
                    <button class="button button-secondary" type="submit"><?= e(__($isFollowingSpace ? 'board.unfollow' : 'board.follow')) ?></button>
                </form>
            <?php endif; ?>
            <?php if (!$archived): ?>
                <a class="button button-primary" href="<?= $authUser ? e($writeUrl) : '/login' ?>"><?= Ui::silk('pencil') ?><?= e(__($authUser ? 'directory.start' : 'board.join')) ?></a>
            <?php endif; ?>
        </div>
    </header>
    <div class="space-columns">
        <div class="space-main">
            <nav class="space-views">
                <?php foreach (['discussions' => 'board.threads', 'posts' => 'board.posts', 'home' => 'nav.about'] as $name => $label): ?>
                    <a href="<?= e($boardPath . '?' . http_build_query(['tab' => $name, 'folder' => $currentFolder])) ?>" <?= $activeTab === $name ? 'aria-current="page"' : '' ?>><?= e(__($label)) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($activeTab === 'home'): ?>
                <section class="board">
                    <header class="board-bar"><h2><?= Ui::silk('information') ?><?= e(__('nav.about')) ?> · <?= e($space['name']) ?></h2></header>
                    <div class="space-about post-body">
                        <?php if (Markdown::summary((string)$space['description'], 160) !== trim((string)$space['description'])): ?>
                            <?= Markdown::render((string)$space['description']) ?>
                        <?php endif; ?>
                        <p><?= e(__('spaces.led_by_label')) ?> <a href="/users/<?= e($space['owner_username']) ?>"><?= e($space['owner_display_name']) ?></a> · <?= e($space['owner_node'] ?? '') ?></p>
                        <?php if (!empty($space['created_at'])): ?><p><?= Ui::silk('calendar') ?> <?= e(__('board.created')) ?> <?= timezone_time($space['created_at'], $viewerTimezone, 'Y-m-d') ?></p><?php endif; ?>
                        <a href="<?= e($boardPath) ?>"><?= e(__('directory.discussions')) ?></a>
                    </div>
                </section>
            <?php elseif ($activeTab === 'posts'): ?>
                <?php if ($feedItems): ?>
                    <?php include base_path('src/Views/components/feed_list.php'); ?>
                <?php else: ?>
                    <div class="board board-empty"><?= e(__('directory.empty')) ?></div>
                <?php endif; ?>
            <?php else: ?>
                <section class="board">
                    <header class="board-bar">
                        <h2><?= Ui::silk('comments') ?><?= e($activeFolder['name'] ?? __('directory.discussions')) ?></h2>
                        <?php if ($search !== '' || $sort !== 'active'): ?><a href="<?= e($boardLink(['sort' => null, 'q' => null])) ?>"><?= e(__('board.clear')) ?></a><?php endif; ?>
                    </header>
                    <?php if (!empty($activeFolder['description'])): ?><p class="space-about"><?= e($activeFolder['description']) ?></p><?php endif; ?>
                    <form class="topic-filter" method="get" action="<?= e($boardPath) ?>" role="search">
                        <?php if ($currentFolder): ?><input type="hidden" name="folder" value="<?= e($currentFolder) ?>"><?php endif; ?>
                        <select name="sort" aria-label="<?= e(__('board.view')) ?>">
                            <?php foreach ($sorts as $mode): ?>
                                <option value="<?= e($mode) ?>" <?= $sort === $mode ? 'selected' : '' ?>><?= e(__('board.' . $mode)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="search" name="q" maxlength="100" placeholder="<?= e(__('board.search')) ?>" aria-label="<?= e(__('board.search')) ?>" value="<?= e($search) ?>">
                        <button class="button button-secondary" type="submit"><?= Ui::silk('magnifier') ?> <?= e(__('nav.search_submit')) ?></button>
                    </form>
                    <?php if ($topics): ?>
                        <?php include base_path('src/Views/components/topics.php'); ?>
                    <?php else: ?>
                        <p class="board-empty"><?= e(__($search !== '' || $sort !== 'active' ? 'board.no_results' : 'directory.empty')) ?></p>
                    <?php endif; ?>
                    <?php $pages = max($pageNumber, (int)ceil(($topics[0]['total_matches'] ?? 0) / $pageSize)); ?>
                    <?php if ($pages > 1): ?>
                        <nav class="space-pager">
                            <?php if ($pageNumber > 1): ?><a href="<?= e($boardLink(['page' => $pageNumber - 1])) ?>"><?= e(__('board.previous')) ?></a><?php endif; ?>
                            <span><?= e(__('board.page', ['page' => $pageNumber, 'total' => $pages])) ?></span>
                            <?php if ($pageNumber < $pages): ?><a href="<?= e($boardLink(['page' => $pageNumber + 1])) ?>"><?= e(__('board.next')) ?></a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
        <?php include base_path('src/Views/components/space_sidebar.php'); ?>
    </div>
</div>
