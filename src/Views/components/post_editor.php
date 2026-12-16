<?php
use RedeLivre\Support\Ui;
use RedeLivre\Documents\PostDocument;

?>
<section class="form-card composer">
    <h1><?= Ui::silk('pencil') ?> <?= e(__($editing ? 'posts.actions.edit' : 'posts.create.title')) ?></h1>
    <form method="post" id="post-editor" action="<?= e($action) ?>" class="form" data-required="<?= e(__('editor.required')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="post-destination">
            <div class="form-group">
                <label for="space-picker"><?= e(__('posts.create.posting_to')) ?></label>
                <select id="space-picker" name="space" <?= $editing ? 'disabled' : '' ?>>
                    <option value=""><?= e(__('posts.create.space_default')) ?></option>
                    <?php foreach ($spaces as $slug => $destination): ?>
                        <option value="<?= e($slug) ?>" <?= (string)$slug === $selectedSpace ? 'selected' : '' ?>><?= e($destination['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="post-folder" <?= !array_filter(array_column($spaces, 'folders')) ? 'hidden' : '' ?>>
                <label for="folder"><?= e(__('posts.create.folder_label')) ?></label>
                <select id="folder" name="folder">
                    <option value=""><?= e(__('posts.create.folder_none')) ?></option>
                    <?php foreach ($spaces as $slug => $destination): ?>
                        <?php if (!$destination['folders']) continue; ?>
                        <optgroup label="<?= e($destination['name']) ?>" data-space="<?= e($slug) ?>">
                            <?php foreach ($destination['folders'] as $folder => $name): ?>
                                <option value="<?= e($folder) ?>" <?= (string)$slug === $selectedSpace && (string)$folder === $selectedFolder ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="visibility"><?= e(__('posts.create.visibility_label')) ?></label>
                <select id="visibility" name="visibility">
                    <?php foreach (['public', 'unlisted', 'private'] as $option): ?>
                        <option value="<?= $option ?>" <?= $option === $visibility ? 'selected' : '' ?>><?= e(__('posts.visibility.' . $option)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if (!empty($quoteTarget)): ?>
            <div class="quoted-post-editor">
                <input type="hidden" name="quote_post" value="<?= e($quoteTarget['public_id']) ?>">
                <div class="quoted-post-editor-header">
                    <span><?= e(__('posts.create.reposting', ['name' => $quoteTarget['display_name'] ?? $quoteTarget['username']])) ?></span>
                    <a href="/posts/create" data-remove-quote><?= e(__('posts.create.remove_quote')) ?></a>
                </div>
                <?php $quotedPost = $quoteTarget; include base_path('src/Views/components/quoted_post.php'); ?>
            </div>
        <?php endif; ?>
        <div class="form-group">
            <label for="title"><?= e(__('posts.create.title_label')) ?></label>
            <input id="title" name="title" type="text" required maxlength="200" value="<?= e($post['title'] ?? '') ?>">
        </div>
        <?php
        $text = $post['body'] ?? '';
        $maxBody = 5000;
        include base_path('src/Views/components/markdown_editor.php');
        ?>
        <?php if (!$editing): ?>
            <?= $this->component('file_picker', []) ?>
        <?php elseif (!empty($post['image_path']) || !empty($post['media']) || PostDocument::metadata($post['public_id'])): ?>
            <small><?= e(__('editor.keep')) ?></small>
        <?php endif; ?>
        <?php if (!$editing): ?><div id="preview-document"></div><?php endif; ?>
        <div class="editor-actions">
            <a href="<?= $editing ? '/posts/' . e($post['public_id']) : '/' ?>"><?= e(__('common.cancel')) ?></a>
            <button type="submit" class="button button-primary"><?= e(__($editing ? 'editor.save' : 'posts.create.publish')) ?></button>
        </div>
    </form>
    <?php if (!$editing): ?>
        <form id="document-request" action="/posts/preview-document" method="post" hidden><?= csrf_field() ?></form>
    <?php endif; ?>
    <?php include base_path('src/Views/components/preview_form.php'); ?>
</section>
