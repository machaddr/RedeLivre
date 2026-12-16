<?php
$editing = true;
$action = '/posts/' . $post['public_id'] . '/edit';
$visibility = $post['visibility'] ?? 'public';
$selectedSpace = $space['slug'] ?? '';
$selectedFolder = $post['folder_slug'] ?? '';
$spaces = $space ? [$selectedSpace => [
    'name' => $space['name'],
    'folders' => array_column($folderOptions, 'name', 'slug'),
]] : [];
include base_path('src/Views/components/post_editor.php');
