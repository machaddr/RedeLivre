<?php
use RedeLivre\Support\Ui;

$metricsLink = static fn(string $metric, string $interval) => $admin . '?' . http_build_query([
    'metric' => $metric, 'period' => $interval, 'count' => $count,
]);
$cards = [
    ['desk.subscribers', $stats['total_subscribers'], 'subscribers'],
    ['newsletters.admin.stats.published_total', $stats['published_issues'], 'issues'],
    ['desk.drafts', $stats['draft_issues'], 'issues&order=draft'],
    ['newsletters.admin.stats.avg_words', $stats['avg_word_count'], 'issues'],
];
?>
<div class="desk-numbers board">
    <?php foreach ($cards as [$title, $number, $destination]): ?>
        <a href="<?= e($admin . '?section=' . $destination) ?>">
            <?= e(__($title)) ?><strong><?= number_format($number) ?></strong>
        </a>
    <?php endforeach; ?>
</div>
<div class="desk-grid">
    <section class="board">
        <header class="board-bar"><h2><?= Ui::silk('chart_bar') ?><?= e(__('newsletters.admin.insights.title')) ?></h2></header>
        <div class="report-detail">
            <div class="report-heading">
                <nav class="report-dates">
                    <?php foreach (['weekly', 'monthly'] as $interval): ?>
                        <a href="<?= e($metricsLink($selected, $interval)) ?>" <?= $period === $interval ? 'aria-current="page"' : '' ?>><?= e(__('stats.period.' . $interval)) ?></a>
                    <?php endforeach; ?>
                </nav>
                <span><?= e($series[0]['period_start'] ?? '') ?> – <?= gmdate('Y-m-d') ?></span>
            </div>
            <nav class="desk-measures">
                <?php foreach ($metrics as $slug => $definition): ?>
                    <a href="<?= e($metricsLink($slug, $period)) ?>" <?= $slug === $selected ? 'aria-current="page"' : '' ?>>
                        <?= e($definition['title']['default']) ?>
                        <strong><?= number_format(array_sum(array_column($series, $definition['key']))) ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
            <?php if ($svg): ?>
                <figure>
                    <?= $svg ?>
                    <figcaption class="report-caption">
                        <span><?= e($metric['title'][$period]) ?></span>
                        <a href="<?= e($admin) ?>/chart/<?= e($selected) ?>?period=<?= e($period) ?>&amp;count=<?= (int)$count ?>&amp;size=hd" download><?= e(__('desk.graph')) ?></a>
                    </figcaption>
                </figure>
            <?php else: ?>
                <div class="report-no-data"><?= e(__('desk.empty')) ?></div>
            <?php endif; ?>
            <details class="desk-data">
                <summary><?= e(__('desk.table')) ?></summary>
                <div class="table-wrapper">
                    <table>
                        <thead><tr>
                            <th scope="col"><?= e(__('desk.date')) ?></th>
                            <?php foreach ($metrics as $m): ?><th scope="col"><?= e($m['title']['default']) ?></th><?php endforeach; ?>
                        </tr></thead>
                        <tbody>
                            <?php foreach (array_reverse($series) as $point): ?>
                                <tr>
                                    <th scope="row"><?= e($point['period_start']) ?></th>
                                    <?php foreach ($metrics as $m): ?><td><?= number_format($point[$m['key']]) ?></td><?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </section>
    <aside class="directory-side">
        <section class="board about-nav">
            <header class="board-bar"><h2><?= Ui::silk('pencil') ?><?= e(__('desk.drafts')) ?></h2></header>
            <?php foreach ($drafts as $draft): ?>
                <a href="<?= e($path) ?>/issues/<?= e($draft['public_id']) ?>/edit"><?= e($draft['title']) ?></a>
            <?php endforeach; ?>
            <?php if (!$drafts): ?><p class="board-empty"><?= e(__('desk.tip')) ?></p><?php endif; ?>
            <a href="<?= e($path) ?>/issues/create"><?= Ui::silk('pencil') ?><?= e(__($stats['total_issues'] ? 'newsletters.issue.new' : 'desk.new')) ?></a>
        </section>
        <section class="board">
            <header class="board-bar"><h2><?= Ui::silk('calendar') ?><?= e(__('desk.30')) ?></h2></header>
            <dl class="desk-stats">
                <dt><?= e(__('newsletters.admin.stats.published_total')) ?></dt><dd><?= number_format($stats['issues_last_30_days']) ?></dd>
                <dt><?= e(__('newsletters.admin.metrics.new_subscribers.default')) ?></dt><dd><?= number_format($stats['subscribers_last_30_days']) ?></dd>
            </dl>
        </section>
    </aside>
</div>
