<?php
use RedeLivre\Support\Ui;

$name = config('app.name', 'Rede Livre');
$host = parse_url(config('app.base_url'), PHP_URL_HOST);
$sections = [
    'spaces' => ['folder_page', 'about.heading', ['about.forum', 'about.space', 'about.follow']],
    'newsletters' => ['email', 'about.letters', ['about.letter_intro', 'about.rss']],
    'sharing' => ['comments', 'about.sharing', ['about.mention', 'about.boost', 'about.copies']],
    'network' => ['connect', 'about.network', ['about.nodes', 'about.federation', 'about.server']],
];
?>
<div class="about-layout">
    <article class="board about">
        <header class="board-bar"><h1><?= Ui::silk('world') ?><?= e(__('about.title', ['name' => $name])) ?></h1></header>
        <div class="about-body">
            <h2 class="about-lead"><?= e(__('about.lead')) ?></h2>
            <p><?= e(__('about.open')) ?></p>
            <p><?= e(__('about.finish', ['name' => $name])) ?></p>
            <?php foreach ($sections as $id => [$icon, $heading, $paragraphs]): ?>
                <section id="<?= e($id) ?>">
                    <h2><?= e(__($heading)) ?></h2>
                    <?php foreach ($paragraphs as $key): ?>
                        <p><?= e(__($key, ['host' => $host])) ?></p>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </article>
    <aside class="directory-side">
        <nav class="board about-nav">
            <header class="board-bar"><h2><?= Ui::silk('book_open') ?><?= e(__('about.index')) ?></h2></header>
            <?php foreach ($sections as $id => [$icon, $heading]): ?>
                <a href="#<?= e($id) ?>"><?= Ui::silk($icon) ?><?= e(__($heading)) ?></a>
            <?php endforeach; ?>
            <a href="/credits"><?= Ui::silk('star') ?><?= e(__('about.credits')) ?></a>
        </nav>
        <nav class="board about-nav">
            <header class="board-bar"><h2><?= Ui::silk('house') ?><?= e(__('about.start')) ?></h2></header>
            <a href="/discussions"><?= Ui::silk('comments') ?><?= e(__('about.discussions')) ?></a>
            <a href="/spaces"><?= Ui::silk('folder') ?><?= e(__('welcome.browse')) ?></a>
            <a href="/newsletters"><?= Ui::silk('email_open') ?><?= e(__('home.sidebar.newsletters_browse')) ?></a>
            <?php if (app()->auth()->check()): ?>
                <a href="/settings/profile?section=privacy"><?= Ui::silk('key') ?><?= e(__('about.private')) ?></a>
            <?php else: ?>
                <a href="/register"><?= Ui::silk('user_add') ?><?= e(__('welcome.join', ['name' => $name])) ?></a>
            <?php endif; ?>
        </nav>
    </aside>
</div>
