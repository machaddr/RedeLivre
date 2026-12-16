<?php
use RedeLivre\Support\Insights\InstanceMetrics;

$series = $report['selected'];
$days = $series['days'];
$key = $series['key'];
$download = '/admin/metrics-chart?metric=' . $key . '&days=' . $days;
$end = $days - 1;
?>
<section class="admin-card admin-overview">
    <div class="admin-card-header">
        <h2><?= e(__('admin.settings.metrics_title')) ?></h2>
        <nav class="metrics-period" aria-label="<?= e(__('admin.metrics.period')) ?>">
            <?php foreach ([7, 30, 90] as $duration): ?>
                <a href="/admin/settings?days=<?= $duration ?>&amp;metric=<?= $key ?>" <?= $days === $duration ? 'aria-current="true"' : '' ?>>
                    <?= e(__('admin.metrics.days', ['count' => $duration])) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
    <div class="admin-totals">
        <?php foreach ($report['metrics'] as $metric): ?>
            <a href="/admin/settings?days=<?= $days ?>&amp;metric=<?= $metric['key'] ?>"
               <?= $key === $metric['key'] ? 'aria-current="true"' : '' ?>>
                <span><?= e($metric['label']) ?></span>
                <strong><?= number_format($metric['value']) ?></strong>
                <small><?= e(__('admin.metrics.new', ['count' => number_format($metric['current'])])) ?></small>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($pendingPeerCount): ?>
        <a class="admin-pending" href="/admin/settings?section=federation">
            <?= e(__('admin.settings.federation_pending', ['count' => $pendingPeerCount])) ?> →
        </a>
    <?php endif; ?>
    <div class="instance-chart">
        <div class="admin-card-header">
            <h3><?= e($series['label']) ?> · <?= e(__('admin.metrics.daily')) ?></h3>
            <div class="metrics-download">
                <a href="<?= e($download) ?>" download><?= e(__('admin.settings.metrics_download')) ?></a>
                <a href="<?= e($download) ?>&amp;format=csv" download><?= e(__('admin.metrics.csv')) ?></a>
            </div>
        </div>
        <div class="metrics-key">
            <?php foreach (['current' => 'dates', 'previous' => 'prior_dates'] as $field => $dates): ?>
                <span>
                    <b><?= number_format($series[$field]) ?></b>
                    <bdi><?= e($report[$dates][0]) ?> – <?= e($report[$dates][$end]) ?></bdi>
                </span>
            <?php endforeach; ?>
        </div>
        <?php if ($series['current'] || $series['previous']): ?>
            <div class="metrics-plot" dir="ltr"><?= InstanceMetrics::chart($report) ?></div>
        <?php else: ?>
            <p class="metrics-quiet"><?= e(__('admin.metrics.quiet')) ?></p>
        <?php endif; ?>
        <small><?= e(__('admin.metrics.note')) ?></small>
        <details class="metrics-table">
            <summary><?= e(__('admin.metrics.breakdown')) ?></summary>
            <table>
                <thead><tr>
                    <th scope="col"><?= e(__('admin.metrics.date')) ?></th>
                    <th scope="col"><?= e(__('admin.metrics.current')) ?></th>
                    <th scope="col"><?= e(__('admin.metrics.previous')) ?></th>
                </tr></thead>
                <tbody>
                    <?php for ($i = $end; $i >= 0; $i--): ?>
                        <tr>
                            <th scope="row"><?= e($report['dates'][$i]) ?></th>
                            <td><?= number_format($series['daily'][$i]) ?></td>
                            <td><?= number_format($series['prior_daily'][$i]) ?></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </details>
    </div>
</section>
