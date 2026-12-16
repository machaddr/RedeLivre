<?= $this->component('conversation_file', [
    'key' => $publicId,
    'url' => '/posts/' . rawurlencode($publicId) . '/document',
]) ?>
