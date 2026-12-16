<form method="post" action="/settings/password" class="form">
    <?php echo csrf_field(); ?>
    <div class="form-group">
        <label for="current_password"><?php echo e(__t('user.settings.password.current', 'Current password')); ?></label>
        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
    </div>
    <div class="form-group">
        <label for="new_password"><?php echo e(__t('user.settings.password.new', 'New password')); ?></label>
        <input type="password" id="new_password" name="new_password" minlength="12" maxlength="72" required autocomplete="new-password">
    </div>
    <div class="form-group">
        <label for="confirm_password"><?php echo e(__t('user.settings.password.confirm', 'Confirm new password')); ?></label>
        <input type="password" id="confirm_password" name="confirm_password" minlength="12" maxlength="72" required autocomplete="new-password">
    </div>
    <small class="form-note"><?= e(__t('settings.password_help', 'Use at least 12 characters, up to 72 bytes.')) ?></small>
    <button type="submit"  class="button button-primary"><?php echo e(__t('user.settings.password.submit', 'Update password')); ?></button>
</form>
