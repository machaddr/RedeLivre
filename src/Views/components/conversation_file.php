<?php
use RedeLivre\Documents\PostDocument;

$file = PostDocument::metadata($key);
if (!$file) return;
?>
<?php if (!empty($file['kind'])): ?>
    <div class="attached-media">
        <?= $this->component('playable_card', [
            'kind' => $file['kind'], 'metadata' => $file, 'src' => $url, 'title' => $file['name'],
        ]) ?>
    </div>
<?php else: ?>
    <section class="post-document" data-type="<?= e($file['type']) ?>">
        <?= $this->component('attachment_header', ['url' => $url, 'attachmentInfo' => $file]) ?>
    </section>
<?php endif; ?>
