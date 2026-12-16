<?php
/** @var array $attachments Media entries or a legacy single image. */
$items = [];
if (!empty($imagePath)) {
    array_unshift($attachments, ['media_type' => 'image', 'file_path' => $imagePath]);
}
foreach ($attachments as $entry) {
    $kind = strtolower((string)($entry['media_type'] ?? $entry['type'] ?? ''));
    if (!in_array($kind, ['image', 'video', 'audio'], true)) continue;
    $src = !empty($entry['file_path']) ? '/' . ltrim($entry['file_path'], '/') : ($entry['url'] ?? '');
    if (!is_string($src) || str_contains($src, '\\') || preg_match('/[\x00-\x1f]/', $src)) continue;
    $local = str_starts_with($src, '/') && !str_starts_with($src, '//');
    if (!$local && !(str_starts_with($src, 'https://') && filter_var($src, FILTER_VALIDATE_URL))) continue;
    $items[$src] = $kind;
}
if (!$items) return;
?>
<div class="attached-media">
    <?php foreach ($items as $src => $kind): ?>
        <?php
        // Previous releases saved a random file key, without the original upload name.
        $ext = strtolower(pathinfo((string)parse_url($src, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (!preg_match('/^(?:png|jpe?g|gif|webp|mp3|ogg|aac|m4a|wav|flac|mp4|mpeg|avi|mkv|mov|webm)$/', $ext)) $ext = '';
        $local = preg_match('~^/uploads/[a-zA-Z0-9/_-]+\.[a-zA-Z0-9]+$~', $src) ? base_path('public' . $src) : null;
        $basename = trim(preg_replace('/[^\p{L}\p{N}_. -]/u', '', (string)$title) ?? '') ?: $kind;
        $file = [
            'name' => mb_strcut($basename, 0, 130) . ($ext ? '.' . $ext : ''),
            'bytes' => $local && is_file($local) ? filesize($local) : null,
            'type' => $ext ?: $kind,
        ];
        ?>
        <?= $this->component('playable_card', compact('src', 'kind', 'title') + ['metadata' => $file]) ?>
    <?php endforeach; ?>
</div>
