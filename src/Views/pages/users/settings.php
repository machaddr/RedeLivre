<?php
use RedeLivre\Support\Ui;

[$icon, $label] = $sections[$section];
?>
<div class="account-layout">
    <aside class="account-sidebar">
        <?php include base_path('src/Views/components/profile_identity.php'); ?>
        <nav class="connection-tabs settings-tabs" aria-label="<?= e(__t('user.settings.page_title', 'Profile settings')) ?>">
            <?php foreach ($sections as $name => [$tabIcon, $tabLabel]): ?>
                <a href="/settings/profile?section=<?= e($name) ?>" <?= $section === $name ? 'aria-current="page"' : '' ?>>
                    <?= Ui::silk($tabIcon) ?><?= e($tabLabel) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <section class="board settings-section">
        <header class="board-bar">
            <h1><?= Ui::silk($icon) ?><?= e($section === 'profile' ? __t('user.settings.page_title', 'Profile settings') : $label) ?></h1>
        </header>
        <div class="settings-content">
            <?php if ($section === 'blocks'): ?>
                <?php include __DIR__ . '/settings/blocks.php'; ?>
            <?php elseif ($section === 'password'): ?>
                <?php include __DIR__ . '/settings/password.php'; ?>
            <?php else: ?>
                <form method="post" action="/settings/profile" class="form" <?= $section === 'appearance' ? 'enctype="multipart/form-data"' : '' ?>>
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="<?= e($section) ?>">
                    <?php
                    $fields = match ($section) {
                        'profile' => 'profile',
                        'appearance' => 'appearance',
                        'privacy', 'notifications' => 'options',
                    };
                    include __DIR__ . '/settings/' . $fields . '.php';
                    ?>
                    <div class="settings-submit">
                        <button type="submit" class="button button-primary"><?= e(__t('settings.save', 'Save changes')) ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
