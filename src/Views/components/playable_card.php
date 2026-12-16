<section class="post-document" data-media="<?= $kind ?>">
    <?= $this->component('attachment_header', ['url' => $src, 'attachmentInfo' => $metadata]) ?>
    <template>
        <?php if ($kind === 'image'): ?>
            <?= $this->component('photo_viewer', compact('src', 'title')) ?>
        <?php else: ?>
            <?= $this->component('attachment_player', compact('kind', 'src', 'title')) ?>
        <?php endif; ?>
    </template>
</section>
