<?php
$editing = false;
$action = '/posts';
$post = $draft ?? [];
$visibility = $post['visibility'] ?? 'public';
include base_path('src/Views/components/post_editor.php');
