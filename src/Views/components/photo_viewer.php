<div class="inline-photo">
    <div class="file-tools photo-tools" role="group" aria-label="<?= e(__('media.image_alt', ['title' => $title])) ?>">
        <button type="button" data-step="-1" aria-label="<?= e(__('media.less')) ?>" title="<?= e(__('media.less')) ?>" disabled>−</button>
        <output dir="ltr" aria-live="polite">…</output>
        <button type="button" data-step="1" aria-label="<?= e(__('media.more')) ?>" title="<?= e(__('media.more')) ?>" disabled>+</button>
        <button type="button" data-actual aria-label="<?= e(__('media.actual')) ?>" title="<?= e(__('media.actual')) ?>" disabled>1:1</button>
        <button type="button" data-fit disabled><?= e(__('media.contain')) ?></button>
    </div>
    <div class="photo-stage" tabindex="0" role="region" aria-label="<?= e(__('media.image_alt', ['title' => $title])) ?>">
        <img src="<?= e($src) ?>" alt="<?= e(__('media.image_alt', ['title' => $title])) ?>" decoding="async" draggable="false">
    </div>
    <p role="status" hidden><?= e(__('media.photo_error')) ?></p>
</div>
