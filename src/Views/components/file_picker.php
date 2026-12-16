<?php
use RedeLivre\Documents\MediaTypes;
use RedeLivre\Documents\PostDocument;
use RedeLivre\Support\Ui;

$limit = MediaTypes::PLAYABLE_BYTES;
$sizeLabel = static fn(int $bytes): string => $bytes >= 1048576
    ? (floor($bytes / 104857.6) / 10) . ' MB'
    : floor($bytes / 1024) . ' KB';
$categories = [
    'image' => ['files.images', MediaTypes::IMAGE_BYTES, array_column(MediaTypes::IMAGES, 'extension')],
    'audio' => ['media.audio', $limit, []],
    'video' => ['media.video', $limit, []],
    'document' => ['files.documents', MediaTypes::DOCUMENT_BYTES, PostDocument::FORMATS],
];
foreach (MediaTypes::PLAYABLE as $format) {
    $categories[$format['type']][2][] = $format['extension'];
}
$accept = array_merge(array_keys(MediaTypes::IMAGES + MediaTypes::PLAYABLE), ['application/pdf']);
?>
<details class="editor-attachment" id="media">
    <summary><?= Ui::silk('folder_page') ?> <?= e(__('editor.attach')) ?></summary>
    <dl id="file-types">
        <?php foreach ($categories as [$label, $maximum, $extensions]): ?>
            <div>
                <dt><?= e(__($label)) ?></dt>
                <dd dir="ltr"><?= e(strtoupper(implode(' · ', array_unique($extensions)))) ?></dd>
                <dd><?= e(__('files.limit', ['size' => $sizeLabel($maximum)])) ?></dd>
            </div>
            <?php foreach ($extensions as $extension) $accept[] = '.' . $extension; ?>
        <?php endforeach; ?>
    </dl>
    <label for="attachment"><?= e(__('files.choose')) ?></label>
    <input type="file" id="attachment" name="attachment" aria-describedby="file-types"
           data-image-limit="<?= MediaTypes::IMAGE_BYTES ?>" data-document-limit="<?= MediaTypes::DOCUMENT_BYTES ?>"
           data-failed="<?= e(__('files.failure')) ?>"
           data-request-limit="<?= PostDocument::requestLimit() ?>"
           data-document-oversize="<?= e(__('files.oversize', ['size' => $sizeLabel(MediaTypes::DOCUMENT_BYTES)])) ?>"
           data-limit="<?= $limit ?>" data-formats="<?= e(implode(',', PostDocument::FORMATS)) ?>"
           data-oversize="<?= e(__('files.oversize', ['size' => $sizeLabel($limit)])) ?>"
           data-image-oversize="<?= e(__('files.oversize', ['size' => $sizeLabel(MediaTypes::IMAGE_BYTES)])) ?>"
           accept="<?= e(implode(',', array_unique($accept))) ?>">
    <div id="attachment-document"></div>
    <div class="attachment-review preview-media" hidden></div>
    <?php foreach (['video', 'audio'] as $playerKind): ?>
        <template data-player="<?= $playerKind ?>">
            <?= $this->component('attachment_player', ['kind' => $playerKind, 'title' => '', 'src' => null]) ?>
        </template>
    <?php endforeach; ?>
    <button class="button button-secondary" type="button" data-clear-media hidden><?= e(__('media.remove')) ?></button>
</details>
<progress id="attachment-progress" aria-label="<?= e(__('files.label')) ?>" hidden></progress>
