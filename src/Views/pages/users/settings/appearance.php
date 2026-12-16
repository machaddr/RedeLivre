<?php if (!empty($authUser['profile_image_path'])): ?>
    <div class="form-group">
        <span class="form-note"><?php echo e(__t('user.settings.current_photo', 'Current photo')); ?></span>
        <img class="avatar-preview" src="/<?php echo e($authUser['profile_image_path']); ?>" alt="<?php echo e(__t('user.settings.current_photo_alt', 'Current profile photo')); ?>">
        <label class="form-check"><input type="checkbox" name="remove_photo" value="1"> <?= e(__t('settings.remove_photo', 'Remove profile photo')) ?></label>
    </div>
<?php endif; ?>
<div class="form-group">
    <label for="profile_image"><?php echo e(__t('user.settings.profile_photo', 'Profile photo')); ?></label>
    <input type="file" id="profile_image" name="profile_image" accept="image/png,image/jpeg,image/gif,image/webp">
    <small class="form-note"><?php echo e(__t('user.settings.profile_photo_help', 'Optional. PNG, JPG, GIF, or WebP up to 2 MB.')); ?></small>
</div>
<?php if (!empty($authUser['profile_cover_path'])): ?>
    <div class="form-group">
        <span class="form-note"><?php echo e(__t('user.settings.current_cover', 'Current cover')); ?></span>
        <img class="cover-preview" src="/<?php echo e($authUser['profile_cover_path']); ?>" alt="<?php echo e(__t('user.settings.current_cover_alt', 'Current cover image')); ?>">
        <label class="form-check form-check-inline">
            <input type="checkbox" name="remove_cover" value="1">
            <span><?php echo e(__t('user.settings.remove_cover', 'Remove cover image')); ?></span>
        </label>
    </div>
<?php endif; ?>
<div class="form-group">
    <label for="cover_image"><?php echo e(__t('user.settings.cover_image', 'Cover image')); ?></label>
    <input type="file" id="cover_image" name="cover_image" accept="image/png,image/jpeg,image/gif,image/webp">
    <small class="form-note"><?php echo e(__t('user.settings.cover_image_help', 'Large image shown at the top of your profile. Up to 2 MB.')); ?></small>
</div>
<div class="form-group form-group-inline">
    <div>
        <label for="profile_accent_color"><?php echo e(__t('user.settings.accent_label', 'Accent colour')); ?></label>
        <input type="color" id="profile_accent_color" name="profile_accent_color" value="<?php echo e($authUser['profile_accent_color'] ?? '#124559'); ?>">
        <small class="form-note"><?php echo e(__t('user.settings.accent_help', 'Used for buttons and highlights. Pick a colour or reset below.')); ?></small>
    </div>
    <div class="form-check">
        <input type="checkbox" id="profile_accent_color_clear" name="profile_accent_color_clear" value="1">
        <label for="profile_accent_color_clear"><?php echo e(__t('user.settings.accent_reset', 'Use default accent')); ?></label>
    </div>
</div>
<?php $layoutChoice = $authUser['profile_layout'] ?? 'classic'; ?>
<div class="form-group">
    <label for="profile_layout"><?php echo e(__t('user.settings.layout_label', 'Profile layout')); ?></label>
    <select id="profile_layout" name="profile_layout">
        <option value="classic" <?php echo $layoutChoice === 'classic' ? 'selected' : ''; ?>><?php echo e(__t('user.settings.layout.classic', 'Classic')); ?></option>
        <option value="spotlight" <?php echo $layoutChoice === 'spotlight' ? 'selected' : ''; ?>><?php echo e(__t('user.settings.layout.spotlight', 'Spotlight hero')); ?></option>
        <option value="magazine" <?php echo $layoutChoice === 'magazine' ? 'selected' : ''; ?>><?php echo e(__t('user.settings.layout.magazine', 'Magazine grid')); ?></option>
    </select>
    <small class="form-note"><?php echo e(__t('user.settings.layout_help', 'Choose how your public profile is presented.')); ?></small>
</div>
