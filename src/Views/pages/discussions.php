<?php use RedeLivre\Support\Ui; ?>
<section class="board">
    <header class="board-bar">
        <h1><?= Ui::silk('comments') ?><?= e($title) ?></h1>
        <a href="/spaces"><?= e(__t('welcome.browse', 'Browse spaces')) ?><?= Ui::icon('arrow-right') ?></a>
    </header>
    <?php include base_path('src/Views/components/topics.php'); ?>
    <?php if ($currentPage > 1 || $hasNext): ?>
        <nav class="pagination">
            <?php if ($currentPage > 1): ?>
                <a href="/discussions?page=<?= $currentPage - 1 ?>" rel="prev"><?= Ui::icon('arrow-left') ?> <?= e(__t('directory.newer', 'Newer')) ?></a>
            <?php endif; ?>
            <?php if ($hasNext): ?>
                <a href="/discussions?page=<?= $currentPage + 1 ?>" rel="next"><?= e(__t('directory.older', 'Older')) ?> <?= Ui::icon('arrow-right') ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
