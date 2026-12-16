<?php
use RedeLivre\Moderation\ContentReports;
use RedeLivre\Moderation\ReportHistory;
use RedeLivre\Moderation\ReportTarget;
use RedeLivre\Support\Ui;

$filters = array_intersect_key($meta, array_flip(['kind','reason','status','page','order','q']));
$link = static function (array $changes = []) use ($filters): string {
    $query = array_filter($changes + $filters, static fn($v) => $v !== '' && $v !== null);
    return '/reports?' . http_build_query($query);
};
$fields = ['kind' => array_merge([''], ReportTarget::KINDS), 'reason' => array_merge([''], ContentReports::REASONS),
    'order' => ['newest','oldest']];
$zone = $authUser['timezone'] ?? null;
$hidden = static function () use ($filters): void {
    echo csrf_field();
    foreach ($filters as $field => $value) {
        echo '<input type="hidden" name="' . e($field) . '" value="' . e((string)$value) . '">';
    }
};
?>
<section class="my-reports">
    <header class="section-header">
        <h1><?= e(__('reports.history')) ?></h1>
        <a class="button button-secondary" href="<?= e($link()) ?>"><?= e(__('reports.refresh')) ?></a>
    </header>
    <?php if (!empty($success)): ?><div role="status" class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div role="alert" class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <nav class="receipt-tabs" aria-label="<?= e(__('reports.status')) ?>">
        <?php foreach (ReportHistory::STATES as $state): ?>
            <a href="<?= e($link(['status' => $state, 'page' => 1])) ?>" <?= $state === $meta['status'] ? 'aria-current="page"' : '' ?>>
                <?= e(__('reports.' . $state)) ?><b><?= (int)$meta['counts'][$state] ?></b>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="receipt-layout">
        <div class="receipt-list">
            <form method="get" action="/reports" class="board receipt-search">
                <input type="hidden" name="status" value="<?= e($meta['status']) ?>">
                <label class="form-group">
                    <span><?= e(__('reports.find')) ?></span>
                    <input type="search" name="q" value="<?= e($meta['q']) ?>" dir="auto" maxlength="100">
                </label>
                <?php foreach ($fields as $field => $options): ?>
                    <label class="form-group">
                        <span><?= e(__('reports.' . $field)) ?></span>
                        <select name="<?= e($field) ?>">
                            <?php foreach ($options as $option): ?>
                                <option value="<?= e($option) ?>" <?= $meta[$field] === $option ? 'selected' : '' ?>><?= e(__('reports.' . ($option ?: 'all'))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endforeach; ?>
                <button class="button button-primary"><?= Ui::silk('magnifier') ?> <?= e(__('reports.filter')) ?></button>
            </form>
            <div class="report-actions receipt-count">
                <strong><?= e(__('reports.results')) ?> · <?= (int)$meta['total'] ?></strong>
                <a href="/reports"><?= e(__('reports.clear')) ?></a>
            </div>
            <?php if (!$rows): ?>
                <div class="board report-panel">
                    <strong><?= e(__($meta['counts']['all'] ? 'reports.no_matches' : 'reports.empty')) ?></strong>
                    <a href="<?= $meta['counts']['all'] ? '/reports' : '/' ?>"><?= e(__($meta['counts']['all'] ? 'reports.clear' : 'nav.home')) ?> <?= Ui::icon('arrow-right') ?></a>
                </div>
            <?php else: ?>
                <ol class="report-history">
                    <?php foreach ($rows as $item): ?>
                        <li id="case-<?= (int)$item['id'] ?>" class="board receipt">
                            <header class="report-actions">
                                <strong>#<?= (int)$item['id'] ?> · <?= e(__('reports.' . $item['kind'])) ?></strong>
                                <span class="report-state state-<?= e($item['status']) ?>"><?= e(__('reports.' . $item['status'])) ?></span>
                            </header>
                            <div class="report-panel">
                                <h2 dir="auto"><?php if ($item['url']): ?>
                                    <a href="<?= e($item['url']) ?>"><?= e($item['title'] ?: __('reports.view')) ?></a>
                                <?php else: ?><?= e(__('reports.missing')) ?><?php endif; ?></h2>
                                <div class="report-meta">
                                    <strong><?= e(__('reports.' . $item['reason'])) ?></strong>
                                    <span><?= timezone_time($item['created_at'], $zone) ?></span>
                                </div>
                                <?php if ($item['excerpt'] !== null): ?>
                                    <p class="receipt-excerpt" dir="auto"><?= e($item['excerpt']) ?></p>
                                <?php endif; ?>
                                <details>
                                    <summary><?= e(__('reports.timeline')) ?></summary>
                                    <div class="receipt-timeline">
                                        <?php $first = ['event_type' => 'submitted', 'created_at' => $item['created_at'], 'message' => $item['details']]; ?>
                                        <?php foreach (array_merge([$first], $item['events']) as $event): ?>
                                            <div>
                                                <div class="report-actions">
                                                    <strong><?= e(__('reports.' . $event['event_type'])) ?></strong>
                                                    <small><?= timezone_time($event['created_at'], $zone) ?></small>
                                                </div>
                                                <?php if ($event['message'] !== null && $event['message'] !== ''): ?>
                                                    <p dir="auto"><?= e($event['message']) ?></p>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                                <?php if ($item['can_add'] || $item['can_withdraw']): ?>
                                    <div class="receipt-tools">
                                        <?php if ($item['can_add']): ?>
                                            <details>
                                                <summary><?= e(__('reports.add')) ?></summary>
                                                <form method="post" class="report-panel" action="/reports/<?= (int)$item['id'] ?>/updates">
                                                    <?php $hidden(); ?>
                                                    <label class="form-group"><?= e(__('reports.context')) ?>
                                                        <textarea dir="auto" rows="3" maxlength="1000" name="message" required></textarea>
                                                    </label>
                                                    <button name="action" value="context" class="button button-primary"><?= e(__('reports.add')) ?></button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                        <?php if ($item['can_withdraw']): ?>
                                            <details>
                                                <summary><?= e(__('reports.withdraw')) ?></summary>
                                                <form method="post" class="report-panel" action="/reports/<?= (int)$item['id'] ?>/updates">
                                                    <?php $hidden(); ?>
                                                    <label class="receipt-check"><input type="checkbox" name="confirm" value="withdraw" required><?= e(__('reports.confirm_withdraw')) ?></label>
                                                    <button name="action" value="withdraw" class="button button-danger"><?= e(__('reports.withdraw')) ?></button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <?php if ($meta['pages'] > 1): ?>
                <nav class="report-actions" aria-label="<?= e(__('reports.results')) ?>">
                    <?php if ($meta['page'] > 1): ?><a class="button button-secondary" href="<?= e($link(['page' => $meta['page'] - 1])) ?>"><?= e(__('admin.previous')) ?></a><?php endif; ?>
                    <span><?= (int)$meta['page'] ?> / <?= (int)$meta['pages'] ?></span>
                    <?php if ($meta['page'] < $meta['pages']): ?><a class="button button-secondary" href="<?= e($link(['page' => $meta['page'] + 1])) ?>"><?= e(__('admin.next')) ?></a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
        <aside class="board receipt-guide">
            <header class="board-bar"><h2><?= Ui::silk('information') ?> <?= e(__('reports.how')) ?></h2></header>
            <p><?= e(__('reports.guide')) ?></p>
            <dl>
                <?php foreach (array_slice(ReportHistory::STATES, 1) as $state): ?>
                    <div>
                        <dt class="state-<?= e($state) ?>"><?= e(__('reports.' . $state)) ?></dt>
                        <dd><?= e(__('reports.' . $state . '_help')) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
            <p><?= e(__('reports.private')) ?></p>
        </aside>
    </div>
</section>
