<?php if (!empty($quotedPost)): ?>
    <?php
    $quotePublicId = (string)($quotedPost['public_id'] ?? '');
    $quoteTitle = (string)($quotedPost['title'] ?? 'Untitled');
    $quoteBody = (string)($quotedPost['body'] ?? '');
    $quoteExcerpt = \RedeLivre\Support\Markdown::renderPreview($quoteBody, 220);
    $quoteAuthorName = (string)($quotedPost['display_name'] ?? $quotedPost['username'] ?? 'Unknown');
    $avatarName = $quoteAuthorName;
    $avatarImage = $quotedPost['profile_image_path'] ?? null;
    $avatarSize = 'xsmall';
    $avatarClass = 'quoted-post-avatar';
    $quotedMedia = isset($quotedPost['media']) && is_array($quotedPost['media']) ? $quotedPost['media'] : [];
    $quoteImagePath = isset($quotedPost['image_path']) ? (string)$quotedPost['image_path'] : '';
    $isSnapshot = !empty($quotedPost['is_snapshot']);
    $hasAuthor = !$isSnapshot && !empty($quotedPost['username']);
    ?>
    <article class="quoted-post">
        <div class="quoted-post-content">
            <header class="quoted-post-author">
                <?php include base_path('src/Views/components/avatar.php'); ?>
                <?php if ($hasAuthor): ?>
                    <a class="quoted-post-author-name" href="/users/<?= e(rawurlencode($quotedPost['username'])) ?>"><?= e($quoteAuthorName) ?></a>
                <?php else: ?>
                    <span class="quoted-post-author-name"><?= e($quoteAuthorName) ?></span>
                <?php endif; ?>
                <?php if (!empty($quotedPost['space_slug'])): ?>
                    <span class="quoted-post-space"><?= e(__t('posts.feed.in_space', 'in')) ?> <?= e($quotedPost['space_name'] ?? $quotedPost['space_slug']) ?></span>
                <?php endif; ?>
                <?= \RedeLivre\Support\Ui::icon('quote') ?>
            </header>
            <h3 class="quoted-post-title">
                <?php if ($isSnapshot || $quotePublicId === ''): ?>
                    <?= e($quoteTitle) ?>
                <?php else: ?>
                    <a href="/posts/<?= e(rawurlencode($quotePublicId)) ?>"><?= e($quoteTitle) ?></a>
                <?php endif; ?>
            </h3>
            <?php if ($quoteExcerpt !== ''): ?>
                <div class="quoted-post-excerpt"><?= $quoteExcerpt ?></div>
            <?php endif; ?>
            <?= $this->component('post_media', [
                'title' => $quoteTitle, 'imagePath' => $quoteImagePath, 'attachments' => $quotedMedia,
            ]) ?>
        </div>
    </article>
    <?php unset($avatarName, $avatarImage, $avatarSize, $avatarClass, $avatarAlt, $quotedMedia, $quoteImagePath); ?>
<?php endif; ?>
