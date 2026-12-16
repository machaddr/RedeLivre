<?php
use RedeLivre\Moderation\ContentReports;
use RedeLivre\Moderation\ReportTarget;

$filters = array_intersect_key($queue, array_flip(['kind', 'reason', 'status', 'page']));
$fields = [
    'status' => ['open', 'mine', 'resolved', 'dismissed', 'banned', 'all'],
    'kind' => array_merge([''], ReportTarget::KINDS),
    'reason' => array_merge([''], ContentReports::REASONS),
];
?>
<section class="admin-card report-queue">
    <div class="report-actions">
        <h2><?= e(__('reports.title')) ?> · <?= (int)$queue['total'] ?></h2>
        <a href="/admin/settings?<?= e(http_build_query(['section' => 'reports'] + $filters)) ?>"><?= e(__('reports.refresh')) ?></a>
    </div>
    <form method="get" action="/admin/settings" class="report-filters">
        <input type="hidden" name="section" value="reports">
        <?php foreach ($fields as $field => $choices): ?>
            <label class="form-group">
                <?= e(__('reports.' . $field)) ?>
                <select name="<?= e($field) ?>">
                    <?php foreach ($choices as $option): ?>
                        <option value="<?= e($option) ?>" <?= $filters[$field] === $option ? 'selected' : '' ?>>
                            <?= e(__('reports.' . ($option ?: 'all'))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <button class="button button-primary"><?= e(__('reports.filter')) ?></button>
    </form>
    <?php if (!$queue['entries']): ?><p><?= e(__('reports.empty')) ?></p><?php endif; ?>
    <?php foreach ($queue['entries'] as $entry): ?>
        <article class="report-item" id="report-<?= (int)$entry['id'] ?>">
            <header class="report-actions">
                <strong>#<?= (int)$entry['id'] ?> · <?= e(__('reports.' . $entry['kind'])) ?> · <?= e(__('reports.' . $entry['reason'])) ?></strong>
                <span class="report-state"><?= e(__('reports.' . ($entry['withdrawn'] ? 'withdrawn' : ($entry['status'] === 'open' && $entry['reviewer'] ? 'reviewing' : $entry['status'])))) ?></span>
            </header>
            <div class="report-panel">
                <div class="report-actions">
                    <?php if ($entry['url']): ?>
                        <a dir="auto" href="<?= e($entry['url']) ?>"><?= e($entry['title'] ?: __('reports.view')) ?></a>
                    <?php elseif ($entry['title'] || $entry['excerpt'] !== null): ?>
                        <strong dir="auto"><?= e($entry['title'] ?: __('reports.message')) ?></strong>
                    <?php else: ?><span><?= e(__('reports.missing')) ?></span><?php endif; ?>
                    <small><?= e(__('reports.related')) ?> · <?= (int)$entry['related'] ?></small>
                </div>
                <div class="report-meta">
                    <span><?= timezone_time($entry['created_at'], $authUser['timezone'] ?? null, 'Y-m-d H:i') ?></span>
                    <?php foreach (['reporter' => 'from', 'owner' => 'owner', 'reviewer' => 'assigned_to'] as $key => $label): ?>
                        <?php if ($entry[$key]): ?><span><?= e(__('reports.' . $label)) ?> <bdi>@<?= e($entry[$key]) ?></bdi></span><?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php if ($entry['excerpt'] !== null): ?>
                    <small><?= e(__('reports.' . $entry['kind'])) ?> · <?= timezone_time($entry['written_at'], $authUser['timezone'] ?? null) ?></small>
                    <blockquote dir="auto"><?= e($entry['excerpt'] !== '' ? $entry['excerpt'] : __('reports.attachment_only')) ?></blockquote>
                <?php endif; ?>
                <?php if ($entry['details'] !== ''): ?><strong><?= e(__('reports.details')) ?></strong><?php endif; ?>
                <?php if ($entry['details'] !== ''): ?><blockquote dir="auto"><?= e($entry['details']) ?></blockquote><?php endif; ?>
                <?php foreach ($entry['comments'] as $update): ?>
                    <small><?= e(__('reports.context')) ?> · <?= timezone_time($update['created_at'], $authUser['timezone'] ?? null) ?></small>
                    <blockquote dir="auto"><?= e($update['message']) ?></blockquote>
                <?php endforeach; ?>
                <?php if ($entry['status'] !== 'open'): ?>
                    <small><?= e(__('reports.note')) ?> · <?= timezone_time($entry['reviewed_at'], $authUser['timezone'] ?? null, 'Y-m-d H:i') ?></small>
                    <?php if ($entry['decision_note']): ?><p dir="auto"><?= e($entry['decision_note']) ?></p><?php endif; ?>
                <?php else: ?>
                    <?php require __DIR__ . '/report-actions.php'; ?>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if ($queue['pages'] > 1): ?>
        <nav class="directory-pages" aria-label="<?= e(__('reports.title')) ?>">
            <?php foreach ([-1 => 'previous', 1 => 'next'] as $step => $label): ?>
                <?php $pageNumber = $queue['page'] + $step;
                if ($pageNumber < 1 || $pageNumber > $queue['pages']) continue; ?>
                <a class="button button-secondary" href="/admin/settings?<?= e(http_build_query(['section' => 'reports', 'page' => $pageNumber] + $filters)) ?>"><?= e(__('admin.' . $label)) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</section>
