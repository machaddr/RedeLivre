<template id="document-reader">
    <section class="file-reader" aria-label="<?= e(__('documents.label')) ?>"
        data-error="<?= e(__('documents.error')) ?>" data-limited="<?= e(__('documents.partial')) ?>"
        data-blank="<?= e(__('documents.blank')) ?>">
        <div class="file-tools">
            <button type="button" data-prev aria-label="<?= e(__('board.previous')) ?>">‹</button>
            <output dir="ltr" aria-live="polite"></output>
            <button type="button" data-next aria-label="<?= e(__('board.next')) ?>">›</button>
            <button type="button" data-less aria-label="<?= e(__('media.less')) ?>">−</button>
            <button type="button" data-more aria-label="<?= e(__('media.more')) ?>">+</button>
            <button type="button" data-expand aria-label="<?= e(__('documents.expand')) ?>" data-restore="<?= e(__('documents.restore')) ?>">⛶</button>
        </div>
        <p role="status"><?= e(__('documents.loading')) ?></p>
        <div class="file-window" tabindex="0"></div>
    </section>
</template>
