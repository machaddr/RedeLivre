<?php use RedeLivre\Moderation\ContentReports; ?>
<section class="board report-sheet">
    <header class="board-bar"><h1><?= e(__('reports.new')) ?></h1></header>
    <div class="report-panel">
        <div class="report-subject">
            <small><?= e(__('reports.' . $kind)) ?></small>
            <a dir="auto" href="<?= e($target['url']) ?>"><?= e($target['title']) ?></a>
        </div>
        <?php if (isset($target['excerpt'])): ?>
            <blockquote dir="auto"><?= e($target['excerpt'] !== '' ? $target['excerpt'] : __('reports.attachment_only')) ?></blockquote>
        <?php endif; ?>
        <?php if (in_array($kind, ['user','chat','message'], true)): ?>
            <small><?= e(__('reports.' . $kind . '_hint')) ?></small>
        <?php endif; ?>
        <?php if (!empty($error)): ?><div role="alert" class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/reports" class="report-panel">
            <?= csrf_field() ?>
            <input type="hidden" name="kind" value="<?= e($kind) ?>">
            <input type="hidden" name="key" value="<?= e($key) ?>">
            <fieldset class="report-choices">
                <legend><?= e(__('reports.reason')) ?></legend>
                <?php foreach (ContentReports::REASONS as $option): ?>
                    <label>
                        <input type="radio" name="reason" value="<?= e($option) ?>" required <?= ($reason ?? '') === $option ? 'checked' : '' ?>>
                        <?= e(__('reports.' . $option)) ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <label class="form-group">
                <?= e(__('reports.details')) ?>
                <textarea name="details" maxlength="1000" rows="4" dir="auto" aria-describedby="report-help"><?= e($details ?? '') ?></textarea>
            </label>
            <small id="report-help"><?= e(__('reports.privacy_help')) ?></small>
            <div class="report-actions">
                <a href="/reports"><?= e(__('reports.history')) ?></a>
                <button class="button button-primary"><?= e(__('reports.send')) ?></button>
            </div>
        </form>
    </div>
</section>
