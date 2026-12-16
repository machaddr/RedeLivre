<?php
use RedeLivre\Support\Ui;
use RedeLivre\Support\Insights\ChartPresenter;

$monthly = $period === 'monthly';
$countKey = $monthly ? 'months' : 'weeks';
$args = ['period' => $period, $countKey => $count, 'metric' => $selected];
$url = static fn(array $overrides) => '/stats?' . http_build_query($overrides + $args);
$metric = $metrics[$selected];
$key = $metric['key'];
$current = $series[$count - 1][$key];
$previous = $series[$count - 2][$key];
$delta = $current - $previous;
$totals = [];
foreach ($metrics as $slug => $meta) {
    $totals[$slug] = array_sum(array_column($series, $meta['key']));
}
$chart = ChartPresenter::prepareChartData($series, $metric, $period, 'UTC');
$chartUrl = '/stats/chart/' . $selected . '?' . http_build_query($args + ['size' => 'hd', 'format' => 'svg']);
$today = gmdate('Y-m-d');
$dates = $series[0]['period_start'] . ' – ' . $today;
?>
<section class="insights">
    <header class="insights-header">
        <h1><?= Ui::silk('chart_bar') ?><?= e(__('titles.stats')) ?></h1>
        <nav class="feed-tabs" aria-label="<?= e(__('insights.range')) ?>">
            <?php foreach (['weekly', 'monthly'] as $option): ?>
                <a href="<?= e($url(['period' => $option])) ?>" <?= $option === $period ? 'aria-current="page"' : '' ?>><?= e(__('stats.period.' . $option)) ?></a>
            <?php endforeach; ?>
        </nav>
    </header>
    <div class="board">
        <header class="board-bar">
            <h2><?= Ui::silk('calendar') ?><?= e($dates) ?></h2>
            <a href="/stats/export?<?= e(http_build_query($args)) ?>" download><?= Ui::silk('application_view_list') ?><?= e(__('insights.download')) ?></a>
        </header>
        <div class="report-layout">
            <nav class="report-metrics" aria-label="<?= e(__('insights.range_heading')) ?>">
                <?php foreach ($metrics as $slug => $meta): ?>
                    <a href="<?= e($url(['metric' => $slug])) ?>" <?= $slug === $selected ? 'aria-current="page"' : '' ?>>
                        <?= Ui::silk($meta['icon']) ?><span><?= e($meta['label']) ?></span>
                        <strong><?= number_format($totals[$slug]) ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="report-detail">
                <div class="report-heading">
                    <h2><?= e($metric['label']) ?></h2>
                    <nav class="report-dates">
                        <?php foreach ($monthly ? [3, 6, 12, 24] : [4, 8, 12, 26] as $span): ?>
                            <a href="<?= e($url([$countKey => $span])) ?>" <?= $span === $count ? 'aria-current="page"' : '' ?>>
                                <?= e(__('insights.' . $countKey, ['n' => $span])) ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>
                <dl class="report-summary">
                    <div><dt><?= e(__('insights.total')) ?></dt><dd><?= number_format($totals[$selected]) ?></dd></div>
                    <div><dt><?= e(__('insights.previous')) ?></dt><dd><?= number_format($previous) ?></dd></div>
                    <div><dt><?= e(__('insights.current')) ?></dt><dd><?= number_format($current) ?>
                        <?php if ($delta): ?><small><?= $delta > 0 ? '+' : '' ?><?= number_format($delta) ?> <?= e(__('insights.vs')) ?></small><?php endif; ?>
                    </dd></div>
                </dl>
                <?php if (array_filter($chart['values'])): ?>
                    <div class="report-chart" tabindex="0">
                        <?= ChartPresenter::buildSvgChart($chart['labels'], $chart['values'], $metric, $period, 'UTC', max(760, $count * 28), 254) ?>
                    </div>
                <?php else: ?>
                    <div class="report-no-data"><?= Ui::silk('chart_bar') ?><?= e(__('insights.empty')) ?></div>
                <?php endif; ?>
                <div class="report-caption">
                    <p><?= e($metric['description']) ?></p>
                    <a href="<?= e($chartUrl) ?>" download="rede-livre-<?= e($selected) ?>.svg"><?= e(__('insights.graph')) ?></a>
                </div>
            </div>
        </div>
    </div>
    <section class="board">
        <header class="board-bar"><h2><?= Ui::silk('book_open') ?><?= e(__('insights.top')) ?></h2></header>
        <?php if (!$mostRead): ?>
            <p class="board-empty"><?= e(__('insights.noviews')) ?> <a href="/posts/create"><?= e(__('connections.post')) ?></a></p>
        <?php else: ?>
            <div class="report-table">
                <table>
                    <thead><tr>
                        <th scope="col"><?= e(__('directory.topic')) ?></th>
                        <th scope="col"><?= e(__('insights.readers')) ?></th>
                        <th scope="col"><?= e(__('insights.post_impressions')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($mostRead as $post): ?>
                        <tr>
                            <th scope="row"><a href="/posts/<?= e($post['public_id']) ?>"><?= e($post['title']) ?></a></th>
                            <td><?= number_format((int)$post['readers']) ?></td>
                            <td><?= number_format((int)$post['views']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <section class="board">
        <header class="board-bar"><h2><?= Ui::silk('application_view_list') ?><?= e(__('insights.history')) ?></h2></header>
        <p class="report-note"><?= e(__('insights.currentnote')) ?></p>
        <div class="report-table" tabindex="0" role="region" aria-label="<?= e(__('insights.history')) ?>">
            <table>
                <thead><tr>
                    <th scope="col"><?= e(__($monthly ? 'insights.month' : 'insights.week')) ?></th>
                    <?php foreach ($metrics as $meta): ?><th scope="col"><?= e($meta['label']) ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach (array_reverse($series) as $row): ?>
                    <tr>
                        <th scope="row"><?= e(substr($row['period_start'], 0, $monthly ? 7 : 10)) ?></th>
                        <?php foreach ($metrics as $meta): ?><td><?= number_format($row[$meta['key']]) ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
