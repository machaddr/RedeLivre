<?php
use RedeLivre\Support\Ui;

$path = '/newsletters/' . rawurlencode($newsletter['slug']);
$action = $path . '/issues' . ($editing ? '/' . rawurlencode($issue['public_id']) : '');
$published = $editing && $issue['status'] === 'published';
?>
<section class="form-card composer">
    <h1><?= Ui::silk('email') ?><?= e(__($editing ? 'newsletters.issue.edit_title' : 'newsletters.issue.create_title', ['title' => $newsletter['title']])) ?></h1>
    <form method="post" action="<?= e($action) ?>" class="form" id="post-editor" data-required="<?= e(__('editor.required')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="title"><?= e(__('newsletters.issue.fields.title')) ?></label>
            <input id="title" type="text" name="title" value="<?= e($issue['title'] ?? '') ?>" maxlength="200" required>
        </div>
        <?php
        $maxBody = 10000;
        $text = $issue['body'] ?? '';
        include base_path('src/Views/components/markdown_editor.php');
        ?>
        <div class="editor-actions">
            <a href="<?= e($path) ?>"><?= e(__('common.cancel')) ?></a>
            <?php if (!$published): ?>
                <button type="submit" class="button button-secondary" name="status" value="draft"><?= e(__('newsletters.issue.status.draft')) ?></button>
            <?php endif; ?>
            <button type="submit" class="button button-primary" name="status" value="published">
                <?= e(__($published ? 'editor.save' : 'posts.create.publish')) ?>
            </button>
        </div>
    </form>
    <?php include base_path('src/Views/components/preview_form.php'); ?>
</section>
