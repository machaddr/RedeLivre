<?php require __DIR__ . '/metrics.php'; ?>
<section class="admin-card admin-log">
    <h2><?= e(__('admin.tab.activity')) ?></h2>
    <?php if (!$activity): ?>
        <p><?= e(__('admin.activity.empty')) ?></p>
    <?php else: ?>
        <ul>
            <?php foreach ($activity as $item): ?>
                <li>
                    <div>
                        <strong dir="auto"><?= e($item['summary']) ?></strong>
                        <?php if ($item['username']): ?><span dir="auto">@<?= e($item['username']) ?></span><?php endif; ?>
                    </div>
                    <time datetime="<?= e($item['created_at_iso']) ?>"><?= e(timezone_time($item['created_at'], 'UTC', 'Y-m-d H:i')) ?></time>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
