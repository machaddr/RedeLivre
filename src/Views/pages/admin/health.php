<?php
use RedeLivre\Support\Ui;

$counts = $health['counts'];
$total = array_sum($counts);
$attentionCount = $counts['issue'] + $counts['review'];
$base = '/admin/settings?section=health';
$icons = ['database' => 'application_view_list', 'storage' => 'folder', 'runtime' => 'cog',
    'protection' => 'key', 'services' => 'connect'];
?>
<div class="health" data-instance-health>
    <section class="health-summary">
        <header>
            <h2><?= Ui::silk('chart_bar') ?><?= e(__('health.title')) ?></h2>
            <div class="health-actions">
                <a href="<?= $base . ($attention ? '&amp;show=attention' : '') ?>"><?= e(__('health.refresh')) ?></a>
                <a href="<?= $base ?>&amp;format=json" download><?= e(__('health.download')) ?></a>
            </div>
        </header>
        <dl class="health-totals">
            <?php foreach (['ready', 'review', 'issue', 'info'] as $status): ?>
                <div data-status="<?= $status ?>">
                    <dt><?= e(__('health.' . $status)) ?></dt>
                    <dd><?= $counts[$status] ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
        <div class="health-meta">
            <time datetime="<?= e($health['checked_at']) ?>"><?= e(__('health.checked')) ?> <?= e(gmdate('Y-m-d H:i:s', strtotime($health['checked_at']))) ?> UTC</time>
            <span><?= e(__('health.duration')) ?> <?= e((string)$health['duration_ms']) ?> ms</span>
            <span data-health-live data-connected="<?= e(__('health.connected')) ?>" data-fallback="<?= e(__('health.fallback')) ?>"
                  data-unverified="<?= e(__('health.unverified')) ?>">
                <?= e(__('health.unverified')) ?>
            </span>
        </div>
    </section>
    <nav class="health-filter" aria-label="<?= e(__('health.tab')) ?>">
        <a href="<?= $base ?>" <?= !$attention ? 'aria-current="page"' : '' ?>><?= e(__('health.all')) ?> (<?= $total ?>)</a>
        <a href="<?= $base ?>&amp;show=attention" <?= $attention ? 'aria-current="page"' : '' ?>><?= e(__('health.attention')) ?> (<?= $attentionCount ?>)</a>
    </nav>
    <?php if ($attention && !$attentionCount): ?>
        <p class="health-clear" role="status"><?= e(__('health.clear')) ?></p>
    <?php endif; ?>
    <div class="health-grid">
        <?php foreach ($health['groups'] as $group => $items): ?>
            <?php
            if ($attention) {
                $items = array_filter($items, static fn(array $item) => in_array($item['status'], ['issue', 'review'], true));
            }
            if (!$items) continue;
            ?>
            <section class="health-group">
                <h3><?= Ui::silk($icons[$group]) ?><?= e(__('health.' . $group)) ?></h3>
                <?php foreach ($items as $name => $item): ?>
                    <?php $status = $item['status']; ?>
                    <details data-status="<?= e($status) ?>" <?= in_array($status, ['issue', 'review'], true) ? 'open' : '' ?>>
                        <summary>
                            <span><?= e(__('health.' . $name)) ?></span>
                            <span class="health-value"><?= e($item['value'] ?? '') ?></span>
                            <strong><?= e(__('health.' . $status)) ?></strong>
                        </summary>
                        <p><?= e(__('health.' . $name . '_help')) ?></p>
                    </details>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
