<div class="form-group">
    <label for="display_name"><?php echo e(__t('user.settings.display_name', 'Display name')); ?></label>
    <input type="text" id="display_name" name="display_name" value="<?php echo e($authUser['display_name'] ?? ''); ?>" maxlength="100" required>
</div>
<div class="form-group">
    <label for="profile_tagline"><?php echo e(__t('user.settings.tagline', 'Tagline')); ?></label>
    <input type="text" id="profile_tagline" name="profile_tagline" value="<?php echo e($authUser['profile_tagline'] ?? ''); ?>" maxlength="160" placeholder="<?php echo e(__t('user.settings.tagline_placeholder', 'Short phrase to headline your profile')); ?>">
</div>
<div class="form-group">
    <label for="bio"><?php echo e(__t('user.settings.bio', 'Bio')); ?></label>
    <textarea id="bio" name="bio" rows="4" maxlength="1200"><?php echo e($authUser['bio'] ?? ''); ?></textarea>
</div>
<div class="form-group">
    <label for="homepage_url"><?php echo e(__t('user.settings.homepage', 'Homepage URL')); ?></label>
    <input type="url" placeholder="https://" id="homepage_url" name="homepage_url" value="<?php echo e($authUser['homepage_url'] ?? ''); ?>" maxlength="255">
</div>
<div class="settings-pair">
    <?php $selectedTimezone = $authUser['timezone'] ?? 'UTC'; ?>
    <div class="form-group">
        <label for="timezone"><?php echo e(__t('settings.timezone_label', 'Time zone')); ?></label>
        <input
            type="text"
            id="timezone"
            name="timezone"
            list="timezone-options"
            required
            value="<?php echo e($selectedTimezone); ?>"
            placeholder="<?php echo e(__t('settings.timezone_search', 'Search time zones')); ?>"
        >
        <datalist id="timezone-options">
            <?php foreach ($timezoneOptions as $timezone): ?>
                <option value="<?php echo e($timezone['value']); ?>" label="<?php echo e($timezone['label']); ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <small class="form-note"><?php echo e(__t('settings.timezone_help', 'Used to display times and dates across :app.', ['app' => config('app.name', 'Rede Livre')])); ?></small>
    </div>
    <?php $languageOptions = $locales ?? []; $selectedLanguage = $authUser['locale'] ?? ''; ?>
    <div class="form-group">
        <label for="locale"><?php echo e(__('user.settings.language_label')); ?></label>
        <select id="locale" name="locale">
            <option value=""><?php echo e(__('user.settings.language_inherited')); ?></option>
            <?php foreach ($languageOptions as $code => $label): ?>
                <option value="<?php echo e($code); ?>" <?php echo $code === $selectedLanguage ? 'selected' : ''; ?>>
                    <?php echo e($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <small class="form-note"><?php echo e(__('user.settings.language_help')); ?></small>
    </div>
</div>
