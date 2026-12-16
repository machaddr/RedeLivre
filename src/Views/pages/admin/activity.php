<section class="admin-card">
    <h2><?= e($tabs['activity']) ?></h2>
    <?php require __DIR__ . '/search.php'; ?>
    <?php if (!$directory['entries']): ?><p><?= e(__('admin.no_results')) ?></p><?php endif; ?>
    <ul class="directory-list">
        <?php foreach ($directory['entries'] as $entry): ?>
            <li>
                <div>
                    <strong dir="auto"><?= e($entry['summary']) ?></strong>
                    <?php if ($entry['username']): ?><span dir="auto">@<?= e($entry['username']) ?></span><?php endif; ?>
                    <small><?= e($entry['event']) ?></small>
                </div>
                <time datetime="<?= e($entry['created_at_iso']) ?>"><?= e(timezone_time($entry['created_at'], 'UTC', 'Y-m-d H:i')) ?></time>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php require __DIR__ . '/pagination.php'; ?>
</section>
