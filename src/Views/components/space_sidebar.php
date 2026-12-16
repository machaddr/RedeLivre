<?php use RedeLivre\Support\Ui; ?>
<aside class="space-aside">
    <?php if ($folders): ?>
        <nav class="board about-nav folder-nav">
            <header class="board-bar"><h2><?= Ui::silk('folder') ?><?= e(__('board.folders')) ?></h2></header>
            <a href="<?= e($boardPath) ?>" <?= !$currentFolder ? 'aria-current="page"' : '' ?>>
                <?= e(__('directory.discussions')) ?><b><?= number_format($totalTopics) ?></b>
            </a>
            <?php foreach ($folders as $folder): ?>
                <a href="<?= e($boardLink(['folder' => $folder['slug'], 'q' => null, 'sort' => null])) ?>" <?= $currentFolder === $folder['slug'] ? 'aria-current="page"' : '' ?>>
                    <?= Ui::silk('folder_page') ?><?= e($folder['name']) ?><b><?= number_format($folderCounts[$folder['id']]['topics'] ?? 0) ?></b>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <section class="board space-info">
        <header class="board-bar"><h2><?= Ui::silk('information') ?><?= e(__('directory.details')) ?></h2></header>
        <dl>
            <?php foreach (['board.threads' => $totalTopics, 'directory.replies' => $totalReplies, 'board.followers' => $followerCount] as $label => $count): ?>
                <dt><?= e(__($label)) ?></dt><dd><?= number_format($count) ?></dd>
            <?php endforeach; ?>
            <dt><?= e(__('posts.create.visibility_label')) ?></dt><dd><?= e(__t('spaces.visibility.' . $space['visibility'], ucfirst($space['visibility']))) ?></dd>
        </dl>
        <div class="space-staff">
            <h3><?= e(__('board.moderators')) ?></h3>
            <a href="/users/<?= e($space['owner_username']) ?>"><?= Ui::silk('star') ?><?= e($space['owner_display_name']) ?></a>
            <?php foreach ($administrators as $admin): ?>
                <?php if ($admin['username'] === $space['owner_username']) continue; ?>
                <a href="/users/<?= e($admin['username']) ?>"><?= Ui::silk('user') ?><?= e($admin['display_name']) ?></a>
            <?php endforeach; ?>
        </div>
        <nav class="about-nav">
            <?php if ($canManageSpace): ?><a href="<?= e($boardPath) ?>/settings"><?= Ui::silk('cog') ?><?= e(__('board.manage')) ?></a><?php endif; ?>
            <?php if ($space['visibility'] === 'public'): ?><a href="<?= e($boardPath) ?>/rss"><?= Ui::silk('feed') ?><?= e(__('newsletters.action.rss')) ?></a><?php endif; ?>
            <?php if (!empty($authUser) && empty($space['archived'])): ?><?= Ui::report('space', $space['slug']) ?><?php endif; ?>
        </nav>
    </section>
</aside>
