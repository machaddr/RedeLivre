<?php
$siteName = config('app.name', 'Rede Livre');
$authUser = $authUser ?? app()->auth()->user();
$unread = $authUser
    ? (int)($counts['total'] ?? (new \RedeLivre\Models\NotificationRepository(app()->db()))->unreadCounts((int)$authUser['id'])['total'])
    : 0;
$flashSuccess = $flashSuccess ?? app()->session()->getFlash('success');
$flashError = $flashError ?? app()->session()->getFlash('error');
$defaultTimezone = config('app.default_timezone', 'UTC');
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
$currentYear = \RedeLivre\Support\DateTimes::nowUtc()->setTimezone(new \DateTimeZone($viewerTimezone))->format('Y');
$bodyClass = trim((string)($bodyClass ?? ''));
$pageSlug = isset($page) ? strtolower((string)$page) : '';
if ($pageSlug !== '') {
    $pageSlug = preg_replace('/[^a-z0-9]+/', '-', $pageSlug);
    $pageSlug = trim($pageSlug, '-');
    if ($pageSlug !== '') {
        $bodyClass = trim($bodyClass === '' ? 'page-' . $pageSlug : $bodyClass . ' ' . 'page-' . $pageSlug);
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e(app()->translator()->locale()) ?>"<?= in_array(app()->translator()->locale(), ['ar', 'yi'], true) ? ' dir="rtl"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if (!empty($autoRefreshInterval) && is_numeric($autoRefreshInterval)): ?>
        <meta http-equiv="refresh" content="<?php echo (int)$autoRefreshInterval; ?>">
    <?php endif; ?>
    <title><?php echo e($pageTitle); ?></title>
    <meta name="description" content="<?php echo e(__t('layout.meta.description', ':appName is a text-first decentralised community network.', ['appName' => $siteName])); ?>">
    <link rel="preload" href="/assets/fonts/source-sans-3-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <?php
    $stylesheets = ['style', 'navigation', 'community', 'directory', 'chat', 'profile'];
    $hasConversation = str_contains($content, ' data-editor ');
    $hasEditor = $hasConversation || str_contains($content, 'id="post-editor"');
    $chatIndex = $page === 'chats/index';
    $hasCode = $chatIndex || str_contains($content, '<pre><code');
    $hasMedia = $chatIndex || $hasConversation || str_contains($content, 'class="attached-media"');
    $hasDocument = $chatIndex || str_contains($content, 'class="post-document"');
    if ($hasDocument || $hasEditor) $stylesheets[] = 'documents';
    if ($hasMedia || $hasEditor) {
        $stylesheets[] = 'media';
    }
    if ($hasEditor || $hasCode) {
        $stylesheets[] = 'syntax';
    }
    if ($hasEditor) {
        $stylesheets[] = 'editor';
    }
    if ($page === 'home' && str_contains($content, 'data-newsletter-inbox')) $stylesheets[] = 'newsletter-inbox';
    if (in_array($page, ['newsletters/show', 'newsletters/issue'], true)) {
        $stylesheets[] = 'letters';
    }
    if (in_array($page, ['spaces/show', 'spaces/index', 'spaces/settings'], true)) {
        $stylesheets[] = 'spaces';
    }
    if ($page === 'spaces/settings') {
        $stylesheets[] = 'space-manager';
    }
    if ($page === 'search/index') {
        $stylesheets[] = 'search';
    }
    if (str_starts_with($page, 'reports/') || ($page === 'admin/settings' && ($section ?? '') === 'reports')) {
        $stylesheets[] = 'reports';
    }
    if ($page === 'admin/settings') {
        $stylesheets[] = 'admin';
        if (str_contains($content, 'data-instance-health')) $stylesheets[] = 'health';
    }
    if ($page === 'newsletters/admin') {
        $stylesheets[] = 'newsletter-admin';
    }
    if ($page === 'stats/index' || $page === 'newsletters/admin') {
        $stylesheets[] = 'insights';
    }
    if ($page === 'notifications/index') {
        $stylesheets[] = 'notifications';
    }
    if ($page === 'posts/show') {
        $stylesheets[] = 'discussion';
    }
    ?>
    <?php foreach ($stylesheets as $stylesheet): ?>
        <link rel="stylesheet" href="/assets/css/<?= $stylesheet ?>.css?v=<?= filemtime(base_path("public/assets/css/$stylesheet.css")) ?>">
    <?php endforeach; ?>
    <link rel="icon" type="image/png" href="/assets/img/redelivre.png">
    <?php if ($authUser): ?>
        <?php foreach (['navigation', 'live', 'reactions', 'mentions'] as $module): ?>
            <script type="module" src="/assets/js/<?= $module ?>.js?v=<?= filemtime(base_path("public/assets/js/$module.js")) ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($page === 'posts/show'): ?><script type="module" src="/assets/js/discussion.js?v=<?= filemtime(base_path('public/assets/js/discussion.js')) ?>"></script><?php endif; ?>
    <?php if ($hasEditor): ?><script type="module" src="/assets/js/editor.js?v=<?= filemtime(base_path('public/assets/js/editor.js')) ?>"></script><?php endif; ?>
    <?php if ($chatIndex): ?><script type="module" src="/assets/js/chat-index.js"></script><?php endif; ?>
    <?php if (str_contains($content, ' data-posts ')): ?><script type="module" src="/assets/js/reading.js?v=<?= filemtime(base_path('public/assets/js/reading.js')) ?>"></script><?php endif; ?>
    <?php if ($hasCode): ?><script type="module" src="/assets/js/syntax.js?v=<?= filemtime(base_path('public/assets/js/syntax.js')) ?>"></script><?php endif; ?>
    <?php if ($hasMedia): ?><script type="module" src="/assets/js/media.js?v=<?= filemtime(base_path('public/assets/js/media.js')) ?>"></script><?php endif; ?>
    <?php if ($page === 'newsletters/issue'): ?><script type="module" src="/assets/js/reader.js?v=<?= filemtime(base_path('public/assets/js/reader.js')) ?>"></script><?php endif; ?>
    <?php if (isset($newsletter['slug']) && ($newsletter['visibility'] ?? '') === 'public'): ?>
        <link rel="alternate" type="application/rss+xml" href="/newsletters/<?= e($newsletter['slug']) ?>/rss" title="<?= e($newsletter['title']) ?>">
    <?php endif; ?>
</head>
<body<?php echo $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : ''; ?>>
    <a class="skip-link" href="#main"><?php echo e(__t('layout.skip_to_content', 'Skip to main content')); ?></a>
    <header class="site-header">
        <?php include base_path('src/Views/components/nav.php'); ?>
    </header>
    <main id="main" class="container">
        <?php if (!empty($flashSuccess)): ?>
            <div class="flash flash-success"><?php echo e($flashSuccess); ?></div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class="flash flash-error"><?php echo e($flashError); ?></div>
        <?php endif; ?>
        <?php echo $content; ?>
    </main>
    <?php if ($hasConversation): ?>
        <form id="document-request" action="/posts/preview-document" method="post" hidden><?= csrf_field() ?></form>
        <?php include base_path('src/Views/components/preview_form.php'); ?>
    <?php endif; ?>
    <?php if ($hasDocument || $hasEditor): ?>
        <?php include base_path('src/Views/components/document_reader.php'); ?>
        <script type="module" src="/assets/js/documents.js?v=<?= filemtime(base_path('public/assets/js/documents.js')) ?>"></script>
    <?php endif; ?>
    <footer class="site-footer">
        <span>&copy; <?= e($currentYear) ?> <?= e($siteName) ?></span>
        <?php if (!$authUser): ?>
            <form method="post" action="/language" class="locale-picker">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
                <label for="guest-locale"><?= \RedeLivre\Support\Ui::silk('world') ?><span class="visually-hidden"><?= e(__('user.settings.language_label')) ?></span></label>
                <select id="guest-locale" name="locale">
                    <?php foreach (app()->translator()->supportedLocales() as $code => $language): ?>
                        <option value="<?= e($code) ?>" <?= $code === app()->translator()->locale() ? 'selected' : '' ?>><?= e($language) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="button button-secondary" type="submit">OK</button>
            </form>
        <?php endif; ?>
        <nav>
            <a href="/about"><?= e(__t('nav.about', 'About')) ?></a>
            <a href="/spaces"><?= e(__t('nav.spaces', 'Spaces')) ?></a>
            <a href="/newsletters"><?= e(__t('nav.newsletters', 'Newsletters')) ?></a>
            <a href="/credits"><?= e(__t('about.credits', 'Credits')) ?></a>
        </nav>
    </footer>
</body>
</html>
