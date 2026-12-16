<section class="auth-card">
    <h1><?= e(__('nav.sign_in')) ?></h1>
    <form method="post" action="/login" class="form">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="identifier"><?= e(__('auth.identifier')) ?></label>
            <input type="text" id="identifier" name="identifier" required maxlength="190" autocomplete="username">
        </div>
        <div class="form-group">
            <label for="password"><?= e(__('user.settings.password.title')) ?></label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>
        <button type="submit" class="button button-primary"><?= e(__('nav.sign_in')) ?></button>
    </form>
    <p class="auth-link"><a href="/register"><?= e(__('welcome.join', ['name' => config('app.name')])) ?></a></p>
</section>
