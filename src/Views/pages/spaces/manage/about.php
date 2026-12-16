<?php use RedeLivre\Support\Ui; ?>
<section class="board composer">
    <header class="board-bar"><h2><?= Ui::silk('pencil') ?><?= e(__('manage.about_tab')) ?></h2></header>
    <form class="form manager-form" id="post-editor" action="<?= e($path) ?>/home" method="post">
        <?= csrf_field() ?>
        <p><?= e(__('manage.intro')) ?></p>
        <?php
        $text = $space['description'] ?? '';
        $maxBody = $homeDescriptionLimit;
        $bodyOptional = true;
        $bodyName = 'home_description';
        $bodyLabel = __('manage.describe');
        include base_path('src/Views/components/markdown_editor.php');
        ?>
        <div class="editor-actions">
            <a href="<?= e($path) ?>?tab=home"><?= e(__('common.cancel')) ?></a>
            <button type="submit" class="button button-primary"><?= e(__('editor.save')) ?></button>
        </div>
    </form>
    <?php include base_path('src/Views/components/preview_form.php'); ?>
</section>
