<figure class="attachment-player player-<?= $kind ?>">
    <<?= $kind ?> controls <?= $kind === 'video' ? 'playsinline' : '' ?>
        aria-label="<?= e($title) ?>" preload="metadata" <?php if ($src !== null): ?>src="<?= e($src) ?>"<?php endif; ?>>
        <?= e(__('media.' . $kind . '_fallback')) ?>
    </<?= $kind ?>>
    <p hidden role="status"><?= e(__('media.error')) ?></p>
    <?php include __DIR__ . '/playback_controls.php'; ?>
</figure>
