<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Ui;

if (empty($feedItems ?? [])) {
    return;
}
?>
<ul class="post-list" data-posts data-more="<?= e(__('posts.feed.more')) ?>" data-less="<?= e(__('chats.index.less')) ?>">
    <?php foreach ($feedItems as $item): ?>
        <?php $postIdentifier = (string)($item['public_id'] ?? $item['id']); ?>
        <?php
        $postAuthorName = (string)($item['display_name'] ?? $item['username']);
        $avatarName = $postAuthorName !== '' ? $postAuthorName : (string)$item['username'];
        $avatarImage = $item['profile_image_path'] ?? null;
        $avatarSize = 'small';
        $avatarClass = 'post-card-avatar';
        $sourceDeleted = !empty($item['source_deleted']);
        $mayEditPost = !$sourceDeleted && isset($authUser['id'], $item['user_id']) && (int)$authUser['id'] === (int)$item['user_id'];
        ?>
        <li class="post-card">
            <div class="post-card-content">
                <div class="post-card-author">
                    <?php include base_path('src/Views/components/avatar.php'); ?>
                    <div class="post-card-author-info">
                        <a class="post-card-author-name" href="/users/<?php echo e($item['username']); ?>"><?php echo e($postAuthorName); ?></a>
                        <span class="post-card-author-meta">
                            <?php if (!empty($item['space_slug'])): ?>
                                <a href="/spaces/<?= e(rawurlencode($item['space_slug'])) ?>"><?= e($item['space_name']) ?></a>
                                &middot;
                            <?php endif; ?>
                            <a class="post-timestamp" href="/posts/<?= e($postIdentifier) ?>"><?= Ui::relativeTime($item['published_at']) ?></a>
                        </span>
                    </div>
                    <?php if ($mayEditPost): ?>
                        <a class="feed-edit" href="/posts/<?= e($postIdentifier) ?>/edit" aria-label="<?= e(__('posts.actions.edit')) ?>">
                            <?= Ui::icon('edit') ?><span><?= e(__('common.edit')) ?></span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php unset($avatarName, $avatarImage, $avatarSize, $avatarClass, $avatarAlt, $postAuthorName); ?>
                <h2 class="post-title">
                    <a href="/posts/<?php echo e($postIdentifier); ?>"><?php echo e($item['title']); ?></a>
                </h2>
                <div class="post-body-preview" dir="auto"><?= Markdown::renderListing($item['body']) ?></div>
                <?php
                $internalPostId = (int)$item['id'];
                $attachments = $mediaAttachments[$internalPostId] ?? [];
                if (empty($attachments) && $sourceDeleted && !empty($item['media']) && is_array($item['media'])) {
                    $attachments = $item['media'];
                }
                ?>
                <?php if ($sourceDeleted): ?>
                    <p class="post-card-notice"><?php echo e(__t('home.snapshot_notice', 'Preserved snapshot of a deleted post.')); ?></p>
                <?php endif; ?>
                <?php if ($attachments || !empty($item['image_path'])): ?>
                    <?= $this->component('post_media', [
                        'title' => $item['title'], 'imagePath' => $item['image_path'] ?? null,
                        'attachments' => $attachments,
                    ]) ?>
                <?php endif; ?>
                <?php if (!$sourceDeleted): ?>
                    <?= $this->component('post_document', ['publicId' => $postIdentifier]) ?>
                <?php endif; ?>
                <?php if (!empty($item['quoted_post'])): ?>
                    <?php $quotedPost = $item['quoted_post']; ?>
                    <?php include base_path('src/Views/components/quoted_post.php'); ?>
                    <?php unset($quotedPost); ?>
                <?php endif; ?>
            </div>
            <div class="post-card-footer">
                <?php
                $boostCount = (int)($boostCounts[$internalPostId] ?? 0);
                $viewerBoosted = !empty($authUser) && !empty($userBoosts[$internalPostId]);
                $canBoost = !empty($authUser) && ($item['visibility'] ?? 'public') === 'public'
                    && (empty($item['space_id']) || (($item['space_visibility'] ?? 'public') === 'public'));
                $boostedContext = [
                    'feed_event_type' => $item['feed_event_type'] ?? 'post',
                    'boost_username' => $item['boost_username'] ?? null,
                    'boost_display_name' => $item['boost_display_name'] ?? null,
                    'feed_event_at' => $item['feed_event_at'] ?? ($item['published_at'] ?? null),
                ];
                $currentPath = $_SERVER['REQUEST_URI'] ?? '/';
                $hasSnapshotQuote = !empty($item['quoted_post']['is_snapshot']);
                $repostIdentifier = !$hasSnapshotQuote && !empty($item['quoted_post']['public_id'])
                    ? (string)$item['quoted_post']['public_id']
                    : $postIdentifier;
                include base_path('src/Views/components/boost_bar.php');
                unset($repostIdentifier, $hasSnapshotQuote, $mayEditPost);

                $postId = $postIdentifier;
                $postPublicId = $postIdentifier;
                $reactionSummary = $reactionSummaries[$internalPostId] ?? ['total' => 0, 'breakdown' => []];
                $userReaction = $userReactions[$internalPostId] ?? null;
                $availableReactions = $availableReactions ?? [];
                $commentsCount = (int)($item['comments_count'] ?? 0);
                include base_path('src/Views/components/reactions.php');
                unset($commentsCount, $sourceDeleted);
                ?>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
