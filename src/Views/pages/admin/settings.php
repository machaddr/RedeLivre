<?php
$tabs = [
    'overview' => __('admin.tab.overview'),
    'directory' => __('admin.tab.directory'),
    'reports' => __('reports.title') . ($openReports ? ' (' . $openReports . ')' : ''),
    'moderation' => __('admin.tab.moderation'),
    'newsletters' => __t('admin.newsletters.title', 'Newsletters'),
    'federation' => __('admin.tab.federation'),
    'activity' => __('admin.tab.activity'),
    'health' => __('health.tab'),
    'defaults' => __('admin.tab.defaults'),
];
?>
<section class="admin-settings-page">
    <header class="admin-heading">
        <h1><?= e(__('admin.settings.title')) ?></h1>
        <span dir="auto">@<?= e($authUser['username']) ?></span>
    </header>
    <nav class="admin-navigation" aria-label="<?= e(__('admin.settings.title')) ?>">
        <?php foreach ($tabs as $name => $label): ?>
            <a href="/admin/settings?section=<?= e($name) ?>" <?= $section === $name ? 'aria-current="page"' : '' ?>>
                <?= e($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if (!empty($flashError)): ?>
        <div role="alert" class="alert alert-error"><?= e($flashError) ?></div>
    <?php elseif (!empty($flashSuccess)): ?>
        <div role="status" class="alert alert-success"><?= e($flashSuccess) ?></div>
    <?php endif; ?>
    <?php
    // Include only known templates. The query parameter is never a filename.
    require match ($section) {
        'directory' => __DIR__ . '/directory.php',
        'reports' => __DIR__ . '/reports.php',
        'moderation' => __DIR__ . '/moderation.php',
        'newsletters' => __DIR__ . '/newsletters.php',
        'federation' => __DIR__ . '/federation.php',
        'activity' => __DIR__ . '/activity.php',
        'health' => __DIR__ . '/health.php',
        'defaults' => __DIR__ . '/defaults.php',
        default => __DIR__ . '/overview.php',
    };
    ?>
</section>
