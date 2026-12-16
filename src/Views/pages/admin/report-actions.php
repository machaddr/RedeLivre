<?php
use RedeLivre\Moderation\ContentReports;

$assignment = $entry['reviewer'] ? 'release' : 'claim';
$canReview = !$entry['reviewer'] || $entry['mine'];
$url = '/admin/reports/' . (int)$entry['id'];
$hidden = static function (array $filters): void {
    echo csrf_field();
    foreach ($filters as $field => $value) {
        echo '<input type="hidden" name="' . e($field) . '" value="' . e((string)$value) . '">';
    }
};
?>
<form method="post" action="<?= e($url) ?>" class="report-actions">
    <?php $hidden($filters); ?>
    <?php if (!$canReview): ?><small><?= e(__('reports.assigned')) ?></small><?php endif; ?>
    <button class="button button-secondary" name="action" value="<?= e($assignment) ?>"><?= e(__('reports.' . $assignment)) ?></button>
</form>
<?php if ($canReview): ?>
    <details>
        <summary><?= e(__('reports.review')) ?></summary>
        <form method="post" action="<?= e($url) ?>" class="report-panel">
            <?php $hidden($filters); ?>
            <label class="form-group"><?= e(__('reports.note')) ?><textarea name="note" dir="auto" rows="2" maxlength="500"></textarea></label>
            <div class="report-actions">
                <button class="button button-primary" name="action" value="resolve"><?= e(__('reports.resolve')) ?></button>
                <button class="button button-secondary" name="action" value="dismiss"><?= e(__('reports.dismiss')) ?></button>
            </div>
        </form>
    </details>
    <?php if ($entry['ban_target']): ?>
        <details class="report-ban">
            <summary><?= e(__('reports.' . ($entry['kind'] === 'space' ? 'ban_space' : 'ban_user'))) ?> · <bdi><?= e($entry['ban_target']) ?></bdi></summary>
            <form method="post" action="<?= e($url) ?>" class="report-panel">
                <?php $hidden($filters); ?>
                <label class="form-group"><?= e(__('reports.duration')) ?>
                    <select name="days">
                        <?php foreach (ContentReports::DURATIONS as $days): ?>
                            <option value="<?= $days ?>"><?= e(__('reports.day' . $days)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-group"><?= e(__('reports.reason')) ?><textarea name="note" dir="auto" required rows="2" maxlength="255"></textarea></label>
                <label class="form-group"><?= e(__('reports.confirm')) ?> · <bdi><?= e($entry['ban_target']) ?></bdi>
                    <input type="text" name="confirm" required maxlength="80" autocomplete="off" spellcheck="false">
                </label>
                <button class="button button-danger" name="action" value="ban"><?= e(__('reports.ban')) ?></button>
            </form>
        </details>
    <?php endif; ?>
<?php endif; ?>
