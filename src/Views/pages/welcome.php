<?php
use RedeLivre\Support\Ui;

$name = config('app.name', 'Rede Livre');
?>
<section class="welcome">
    <img class="welcome-art" src="/assets/img/coast.webp" width="2179" height="721" alt="" fetchpriority="high">
    <div class="welcome-copy">
        <h1><?= e(__t('welcome.title', 'Welcome to :name', ['name' => $name])) ?></h1>
        <p><?= e(__t('welcome.intro', 'A decentralised social network for people who miss a good forum thread. Join a space, follow a newsletter or start one of your own.')) ?></p>
        <div class="welcome-actions">
            <a class="button button-primary" href="/register">
                <?= e(__t('welcome.join', 'Join :name', ['name' => $name])) ?><?= Ui::icon('arrow-right') ?>
            </a>
            <a class="button button-secondary" href="/spaces"><?= e(__t('welcome.browse', 'Browse spaces')) ?></a>
        </div>
    </div>
</section>
<div class="directory">
    <section class="board">
        <header class="board-bar">
            <h2><?= Ui::silk('comments') ?><?= e(__t('welcome.latest', 'Latest discussions')) ?></h2>
            <a href="/discussions"><?= e(__t('directory.all', 'View all')) ?><?= Ui::icon('arrow-right') ?></a>
        </header>
        <?php include base_path('src/Views/components/topics.php'); ?>
    </section>
    <aside class="directory-side">
        <section class="board">
            <header class="board-bar">
                <h2><?= Ui::silk('email') ?><?= e(__t('nav.newsletters', 'Newsletters')) ?></h2>
                <a href="/newsletters"><?= e(__t('directory.all', 'View all')) ?><?= Ui::icon('arrow-right') ?></a>
            </header>
            <?php if ($editions): ?>
                <ul class="editions">
                    <?php foreach ($editions as $edition): ?>
                        <li>
                            <a class="edition" href="/newsletters/<?= e($edition['slug']) ?>/issues/<?= e($edition['public_id']) ?>">
                                <?php if ($edition['cover_image_path']): ?>
                                    <img class="edition-cover" src="/<?= e(ltrim($edition['cover_image_path'], '/')) ?>" alt="" width="58" height="58">
                                <?php else: ?>
                                    <span class="edition-cover"><?= Ui::silk('newspaper') ?></span>
                                <?php endif; ?>
                                <span>
                                    <strong><?= e($edition['title']) ?></strong>
                                    <span class="edition-issue"><?= e($edition['issue']) ?></span>
                                    <?= Ui::relativeTime($edition['published_at']) ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="board-empty"><?= e(__t('welcome.no_issues', 'New issues will appear here as soon as someone publishes one.')) ?></p>
            <?php endif; ?>
        </section>
        <section class="board">
            <header class="board-bar">
                <h2><?= Ui::silk('folder') ?><?= e(__t('welcome.spaces', 'Active spaces')) ?></h2>
                <a href="/spaces"><?= e(__t('directory.all', 'View all')) ?><?= Ui::icon('arrow-right') ?></a>
            </header>
            <?php if ($forums): ?>
                <ul class="active-spaces">
                    <?php foreach ($forums as $forum): ?>
                        <li>
                            <a href="/spaces/<?= e($forum['slug']) ?>?tab=discussions">
                                <?= Ui::silk('folder_page') ?>
                                <strong><?= e($forum['name']) ?></strong>
                                <span><?= e(__t((int)$forum['topics'] === 1 ? 'directory.one_topic' : 'directory.topics', (int)$forum['topics'] === 1 ? '1 topic' : ':n topics', ['n' => number_format($forum['topics'])])) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="board-empty"><?= e(__t('welcome.no_spaces', 'Start a space for a subject you could talk about all day.')) ?></p>
            <?php endif; ?>
        </section>
    </aside>
</div>
