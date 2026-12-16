<?php
$defaultTimezone = \RedeLivre\Core\Application::getInstance()->config('app.default_timezone', 'UTC');
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
?>
<article class="post-full">
    <header>
        <h1><?php echo e($post['title']); ?></h1>
        <?php $postPublicId = (string)$post['public_id']; ?>
        <?php
        $postAuthorName = (string)($post['display_name'] ?? $post['username']);
        $avatarName = $postAuthorName !== '' ? $postAuthorName : (string)$post['username'];
        $avatarImage = $post['profile_image_path'] ?? null;
        $avatarSize = 'small';
        $avatarClass = 'post-card-avatar';
        ?>
        <div class="post-card-author">
            <?php include base_path('src/Views/components/avatar.php'); ?>
            <div class="post-card-author-info">
                <a class="post-card-author-name" href="/users/<?php echo e($post['username']); ?>"><?php echo e($postAuthorName); ?></a>
                <span class="post-card-author-meta">
                    <?php echo e(__t('posts.feed.posted_label', 'Posted')); ?> <?php echo timezone_time($post['published_at'], $viewerTimezone, 'Y-m-d H:i'); ?>
                    <?php if (!empty($post['space_slug'])): ?>
                        &middot; <?php echo e(__t('posts.feed.in_space', 'in')); ?> <a href="/spaces/<?php echo e($post['space_slug']); ?>"><?php echo e($post['space_name']); ?></a>
                        <?php if (!empty($post['folder_slug'])): ?>
                            &rsaquo; <a href="/spaces/<?php echo e($post['space_slug']); ?>?folder=<?php echo e($post['folder_slug']); ?>"><?php echo e($post['folder_name']); ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <?php unset($avatarName, $avatarImage, $avatarSize, $avatarClass, $avatarAlt, $postAuthorName); ?>
        <?php if (!empty($canManagePost)): ?>
            <details class="post-manage-actions">
                <summary aria-label="<?= e(__('media.actions')) ?>"><?= e(__('media.actions')) ?></summary>
                <div class="post-action-menu">
                    <a href="/posts/<?= e($postPublicId) ?>/edit">
                        <?= \RedeLivre\Support\Ui::icon('edit') ?><?= e(__('posts.actions.edit')) ?>
                    </a>
                    <button type="button" data-copy-url="/posts/<?= e($postPublicId) ?>" data-success="<?= e(__('letters.copied')) ?>" hidden>
                        <?= \RedeLivre\Support\Ui::icon('arrow-right') ?><span aria-live="polite"><?= e(__('letters.copy')) ?></span>
                    </button>
                    <form method="post" action="/posts/<?= e($postPublicId) ?>/delete" data-confirm="<?= e(__('posts.actions.delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
                        <button type="submit"><?= \RedeLivre\Support\Ui::icon('x') ?><?= e(__('posts.actions.delete')) ?></button>
                    </form>
                </div>
            </details>
        <?php endif; ?>
    </header>
    <div class="post-body">
        <?php echo $postHtml; ?>
    </div>
    <?php if (!empty($quotedPost)): ?>
        <div class="post-quoted">
            <?php $quotedPostData = $quotedPost; ?>
            <?php $quotedPost = $quotedPostData; include base_path('src/Views/components/quoted_post.php'); ?>
            <?php $quotedPost = $quotedPostData; unset($quotedPostData); ?>
        </div>
    <?php endif; ?>
    <?= $this->component('post_media', [
        'title' => $post['title'], 'imagePath' => $post['image_path'] ?? null,
        'attachments' => $mediaAttachments ?? [], 'detail' => true,
    ]) ?>
    <?= $this->component('post_document', ['publicId' => $postPublicId]) ?>
    <footer class="post-footer">
        <?php
        $postId = $postPublicId;
        $reactionSummary = $reactionSummary ?? ['total' => 0, 'breakdown' => []];
        $userReaction = $userReaction ?? null;
        $availableReactions = $availableReactions ?? [];
        $currentPath = $_SERVER['REQUEST_URI'] ?? '/posts/' . $postPublicId;
        $commentsCount = (int)($post['comments_count'] ?? 0);
        $boostCount = (int)($boostSummary['total'] ?? 0);
        $viewerBoosted = !empty($viewerBoosted);
        $boostedContext = [
            'feed_event_type' => 'post',
            'feed_event_at' => $post['published_at'] ?? null,
        ];
        $canBoost = !empty($canBoostPost);
        $quotedSnapshot = !empty($post['quoted_post']['is_snapshot']);
        $repostIdentifier = !$quotedSnapshot && !empty($post['quoted_post']['public_id'])
            ? (string)$post['quoted_post']['public_id']
            : $postPublicId;
        $sourceDeleted = false;
        include base_path('src/Views/components/boost_bar.php');
        include base_path('src/Views/components/reactions.php');
        unset($commentsCount, $sourceDeleted);
        ?>
    </footer>
</article>

<section class="comments" id="discussion">
    <h2><?= \RedeLivre\Support\Ui::silk('comments') ?> <?= e(__('posts.discussion.title')) ?> <span data-comment-count><?= count($commentLookup) ?></span></h2>
    <div class="comment-composer">
    <?php if ($authUser): ?>
        <?php
        $replyTo = $commentReplyTo ?? null;
        $replyTarget = ($replyTo && !empty($commentLookup[$replyTo])) ? $commentLookup[$replyTo] : null;
        ?>
        <form method="post" action="/posts/<?php echo e($postPublicId); ?>/comments" class="form composer conversation-editor comment-form" data-editor data-required="<?= e(__('files.comment')) ?>" enctype="multipart/form-data" id="comment-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="parent_id" value="<?php echo $replyTo ? e($replyTo) : ''; ?>">
            <div class="reply-context" <?= $replyTarget ? '' : 'hidden' ?>>
                <span><?= e(__('comments.replying_to')) ?>
                    <a class="reply-author" href="#comment-<?= e($replyTarget['public_id'] ?? '') ?>"><?= e($replyTarget['display_name'] ?? '') ?></a>
                </span>
                <a class="reply-cancel" href="/posts/<?= e($postPublicId) ?>#discussion"><?= e(__('common.cancel')) ?></a>
            </div>
            <?= $this->component('conversation_editor', [
                'inputId' => 'comment-body', 'label' => __('comments.form.label'), 'limit' => 3000,
            ]) ?>
            <button type="submit" class="button button-primary" data-comment="<?= e(__('comments.form.submit')) ?>"
                    data-reply="<?= e(__('comments.reply')) ?>"><?= e(__($replyTarget ? 'comments.reply' : 'comments.form.submit')) ?></button>
            <span class="comment-error" role="alert" hidden><?= e(__('comments.failed')) ?></span>
        </form>
    <?php else: ?>
        <p><a href="/login"><?php echo e(__t('auth.sign_in', 'Sign in')); ?></a> <?php echo e(__t('comments.sign_in_prompt', 'to participate in the conversation.')); ?></p>
    <?php endif; ?>

    </div>
    <?php if (empty($comments)): ?>
        <p class="empty-state"><?= e(__('comments.empty')) ?></p>
        <ol class="comment-branch"></ol>
    <?php else: ?>
        <?php
        $commentTreeNodes = $comments;
        $commentPostId = $postPublicId;
        $commentCurrentPath = $_SERVER['REQUEST_URI'] ?? '/posts/' . $commentPostId;
        $commentReactionsList = $commentReactions ?? ($availableReactions ?? []);
        $commentReplyHighlight = $commentReplyTo ?? null;
        include base_path('src/Views/components/comment_tree.php');
        ?>
    <?php endif; ?>
</section>
