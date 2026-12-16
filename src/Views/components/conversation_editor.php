<fieldset class="conversation-fields" <?= !empty($locked) ? 'disabled' : '' ?>>
    <?= $this->component('markdown_editor', [
        'bodyId' => $inputId, 'bodyName' => 'body', 'bodyLabel' => $label, 'bodyOptional' => true,
        'rows' => 3, 'text' => '', 'maxBody' => $limit,
    ]) ?>
    <?= $this->component('file_picker', []) ?>
    <div id="preview-document"></div>
</fieldset>
