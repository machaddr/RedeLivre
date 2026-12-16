<section class="admin-card admin-defaults-card">
    <h2><?php echo e(__('admin.settings.language_label')); ?></h2>
    <p class="card-intro"><?php echo e(__('admin.settings.language_help')); ?></p>
    <form method="post" action="/admin/settings" class="form settings-form">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="instance_locale"><?php echo e(__('admin.settings.language_label')); ?></label>
            <select id="instance_locale" name="instance_locale" required>
                <?php foreach ($locales as $code => $label): ?>
                    <option value="<?php echo e($code); ?>" <?php echo $selectedLocale === $code ? 'selected' : ''; ?>>
                        <?php echo e($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="instance_timezone"><?php echo e(__('admin.settings.timezone_label')); ?></label>
            <select id="instance_timezone" name="instance_timezone" required>
                <?php foreach ($timezones as $timezone): ?>
                    <?php
                    $value = (string)($timezone['value'] ?? '');
                    $label = (string)($timezone['label'] ?? $value);
                    ?>
                    <option value="<?php echo e($value); ?>" <?php echo $selectedTimezone === $value ? 'selected' : ''; ?>>
                        <?php echo e($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="form-note"><?php echo e(__('admin.settings.timezone_help')); ?></small>
        </div>
        <button type="submit" class="button button-primary button-full"><?php echo e(__('admin.settings.save')); ?></button>
    </form>
</section>
