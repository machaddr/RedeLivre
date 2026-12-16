<section class="auth-card">
    <h1><?= e(__('titles.register')) ?></h1>
    <form method="post" action="/register" class="form">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="username"><?= e(__('auth.username')) ?></label>
            <input type="text" id="username" name="username" required pattern="[a-z0-9_]{3,30}" maxlength="30" autocomplete="username">
            <small class="form-note" dir="ltr">a–z · 0–9 · _</small>
        </div>
        <div class="form-group">
            <label for="display_name"><?= e(__('user.settings.display_name')) ?></label>
            <input type="text" id="display_name" name="display_name" required maxlength="100">
        </div>
        <div class="form-group">
            <label for="email"><?= e(__('auth.email')) ?></label>
            <input type="email" id="email" name="email" required maxlength="190" autocomplete="email">
        </div>
        <div class="form-group">
            <label for="password"><?= e(__('user.settings.password.title')) ?></label>
            <input type="password" id="password" name="password" required autocomplete="new-password">
            <small class="form-note"><?= e(__('settings.password_help')) ?></small>
        </div>
        <div class="form-group">
            <label for="password_confirmation"><?= e(__('auth.confirm')) ?></label>
            <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
        </div>
        <button type="submit" class="button button-primary"><?= e(__('titles.register')) ?></button>
    </form>
    <p class="auth-link"><a href="/login"><?= e(__('nav.sign_in')) ?></a></p>
</section>
