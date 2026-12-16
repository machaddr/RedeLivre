<section class="board">
    <header class="board-bar"><h2><?= e(__('newsletters.admin.settings.title')) ?></h2></header>
    <form method="post" action="/newsletters/<?php echo e($newsletter['slug']); ?>/settings" class="form" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="newsletter-title"><?php echo e(__t('newsletters.admin.fields.title', 'Title')); ?></label>
            <input type="text" id="newsletter-title" name="title" maxlength="180" value="<?php echo e($newsletter['title']); ?>" required>
        </div>
        <div class="form-group">
            <label for="newsletter-slug"><?php echo e(__t('newsletters.admin.fields.slug', 'Slug')); ?></label>
            <input type="text" id="newsletter-slug" name="slug" maxlength="80" value="<?php echo e($newsletter['slug']); ?>">
            <small class="form-note"><?php echo e(__t('newsletters.fields.slug_hint', 'Automatically generated when left blank.')); ?></small>
        </div>
        <div class="form-group">
            <label for="newsletter-description"><?php echo e(__t('newsletters.admin.fields.description', 'Short description')); ?></label>
            <textarea id="newsletter-description" name="description" maxlength="500" rows="3"><?php echo e($newsletter['description'] ?? ''); ?></textarea>
        </div>
        <div class="form-group">
            <label for="newsletter-about"><?php echo e(__t('newsletters.admin.fields.about', 'About section')); ?></label>
            <textarea id="newsletter-about" name="about" maxlength="5000" rows="5"><?php echo e($newsletter['about'] ?? ''); ?></textarea>
            <small class="form-note"><?php echo e(__t('newsletters.fields.about_help', 'Supports Markdown for richer introductions.')); ?></small>
        </div>
        <div class="form-group">
            <label for="newsletter-visibility"><?php echo e(__t('newsletters.admin.fields.visibility', 'Visibility')); ?></label>
            <select id="newsletter-visibility" name="visibility">
                <option value="public" <?php echo ($newsletter['visibility'] ?? 'public') === 'public' ? 'selected' : ''; ?>>
                    <?php echo e(__t('newsletters.visibility.public', 'Public (anyone can subscribe)')); ?>
                </option>
                <option value="private" <?php echo ($newsletter['visibility'] ?? 'public') === 'private' ? 'selected' : ''; ?>>
                    <?php echo e(__t('newsletters.visibility.private', 'Private (only you can view)')); ?>
                </option>
            </select>
        </div>
        <div class="form-group">
            <label for="newsletter-cover"><?php echo e(__t('newsletters.admin.fields.cover', 'Cover image (optional)')); ?></label>
            <input type="file" id="newsletter-cover" name="cover" accept="image/png,image/jpeg,image/gif,image/webp">
            <small class="form-note"><?php echo e(__t('newsletters.fields.cover_help', 'PNG, JPG, GIF, or WebP up to 2 MB.')); ?></small>
            <?php if (!empty($newsletter['cover_image_path'])): ?>
                <label class="checkbox-inline">
                    <input type="checkbox" name="remove_cover" value="1">
                    <?php echo e(__t('newsletters.admin.fields.remove_cover', 'Remove current cover')); ?>
                </label>
            <?php endif; ?>
        </div>
        <button type="submit" class="button button-primary">
            <?php echo e(__t('newsletters.admin.save', 'Save changes')); ?>
        </button>
    </form>
</section>
<details class="board desk-danger">
    <summary><?= e(__('newsletters.action.delete')) ?></summary>
    <p><?= e(__('newsletters.delete.confirm')) ?></p>
    <form method="post" action="<?= e($path) ?>/delete" class="form">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="confirm-slug"><?= e(__('desk.confirm', ['slug' => $newsletter['slug']])) ?></label>
            <input id="confirm-slug" name="confirm_slug" required autocomplete="off">
        </div>
        <button type="submit" class="button button-danger"><?= e(__('newsletters.action.delete')) ?></button>
    </form>
</details>
