<?php
$bytes = $attachmentInfo['bytes'] ?? null;
$size = $bytes === null ? '' : ($bytes >= 1048576
    ? number_format($bytes / 1048576, 1) . ' MB'
    : number_format($bytes / 1024, 1) . ' KB');
?>
<header class="attachment-header">
    <strong class="attachment-type" dir="ltr"><?= e(strtoupper($attachmentInfo['type'])) ?></strong>
    <div class="attachment-name">
        <b dir="auto"><?= e($attachmentInfo['name']) ?></b>
        <?php if ($size !== ''): ?><small dir="ltr"><?= e($size) ?></small><?php endif; ?>
    </div>
    <div class="attachment-actions">
        <button type="button" class="button button-secondary" data-read data-hide="<?= e(__('documents.close')) ?>" aria-expanded="false" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3.3"/></svg>
            <span><?= e(__('editor.preview')) ?></span>
        </button>
        <a class="button button-secondary" href="<?= e($url) ?>" download="<?= e($attachmentInfo['name']) ?>" rel="noreferrer">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3V15M7 10L12 15L17 10M4 15V20H20V15"/></svg>
            <?= e(__('documents.download')) ?>
        </a>
    </div>
</header>
