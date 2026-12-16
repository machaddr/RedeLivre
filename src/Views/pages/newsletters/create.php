<section class="form-card">
    <h1><?php echo e(__t('newsletters.create.title', 'Create newsletter')); ?></h1>
    <p class="page-intro">
        <?php echo e(__t('newsletters.create.intro', 'Share recurring updates. Each newsletter includes its own RSS feed and subscription list.')); ?>
    </p>

    <form method="post" action="/newsletters" class="form" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="newsletter-title"><?php echo e(__t('newsletters.fields.title', 'Title')); ?></label>
            <input type="text" id="newsletter-title" name="title" maxlength="180" required>
        </div>
        <div class="form-group">
            <label for="newsletter-slug"><?php echo e(__t('newsletters.fields.slug', 'Custom slug (optional)')); ?></label>
            <input type="text" id="newsletter-slug" name="slug" maxlength="80" placeholder="<?php echo e(__t('newsletters.fields.slug_hint', 'Automatically generated when left blank.')); ?>">
        </div>
        <div class="form-group">
            <label for="newsletter-description"><?php echo e(__t('newsletters.fields.description', 'Short description')); ?></label>
            <textarea id="newsletter-description" name="description" rows="3" maxlength="500"></textarea>
            <small class="form-note"><?php echo e(__t('newsletters.fields.description_help', 'Shown on cards and feeds (500 characters).')); ?></small>
        </div>
        <div class="form-group">
            <label for="newsletter-about"><?php echo e(__t('newsletters.fields.about', 'About this newsletter')); ?></label>
            <textarea id="newsletter-about" name="about" rows="6" maxlength="5000"></textarea>
            <small class="form-note"><?php echo e(__t('newsletters.fields.about_help', 'Supports Markdown for richer introductions.')); ?></small>
        </div>
        <div class="form-group">
            <label for="newsletter-visibility"><?php echo e(__t('newsletters.fields.visibility', 'Visibility')); ?></label>
            <select id="newsletter-visibility" name="visibility">
                <option value="public"><?php echo e(__t('newsletters.visibility.public', 'Public (anyone can subscribe)')); ?></option>
                <option value="private"><?php echo e(__t('newsletters.visibility.private', 'Private (only you can view)')); ?></option>
            </select>
        </div>
        <div class="form-group">
            <label for="newsletter-cover"><?php echo e(__t('newsletters.fields.cover', 'Cover image (optional)')); ?></label>
            <input type="file" id="newsletter-cover" name="cover" accept="image/png,image/jpeg,image/gif,image/webp">
            <small class="form-note"><?php echo e(__t('newsletters.fields.cover_help', 'PNG, JPG, GIF, or WebP up to 2 MB.')); ?></small>
        </div>
        <button type="submit" class="button button-primary">
            <?php echo e(__t('newsletters.create.submit', 'Create newsletter')); ?>
        </button>
    </form>
</section>
