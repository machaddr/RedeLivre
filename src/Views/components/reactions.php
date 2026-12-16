<?php
use RedeLivre\Support\Ui;

// Posts and comments share the same six controls. The selected button removes the reaction.
$isComment = isset($commentId);
$target = '/posts/' . $postId . ($isComment ? '/comments/' . $commentId : '');
$canReact = !empty($authUser) && empty($sourceDeleted);
$counts = $reactionSummary['breakdown'] ?? [];
$groupLabel = $isComment ? __t('reactions.comment_aria', 'Comment reactions') : __t('reactions.aria_group', 'Post reactions');
?>
<div class="reaction-bar<?= $isComment ? ' reaction-bar--compact' : '' ?>"
     data-<?= $isComment ? 'comment' : 'post' ?>="<?= e((string)($commentId ?? $postId)) ?>">
    <?php if (!$isComment && isset($commentsCount)): ?>
        <a class="reaction-comments" href="/posts/<?= e($postId) ?>#discussion">
            <?= Ui::icon('chat-circle') ?> <span data-comment-count><?= (int)$commentsCount ?></span>
            <span class="visually-hidden"><?= e(__t('directory.replies', 'Replies')) ?></span>
        </a>
    <?php endif; ?>
    <?php if ($canReact || array_sum($counts)): ?>
        <div class="reaction-buttons" role="group" aria-label="<?= e($groupLabel) ?>"
             data-remove="<?= e(__t('reactions.remove', 'Remove reaction')) ?>">
            <?php foreach ($availableReactions as $key => $meta): ?>
                <?php
                $count = (int)($counts[$key] ?? 0);
                $label = __t('reactions.' . $key, $meta['label']);
                $selected = ($userReaction ?? null) === $key;
                $tooltip = $selected ? __t('reactions.remove', 'Remove reaction') . ' · ' . $label : $label;
                ?>
                <?php if ($canReact): ?>
                    <form method="post" action="<?= e($target) ?>/reactions">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= e($currentPath) ?>">
                        <input type="hidden" name="reaction" value="<?= e($key) ?>">
                        <input type="hidden" name="action" value="<?= $selected ? 'remove' : 'set' ?>">
                        <button class="reaction-button" type="submit" title="<?= e($tooltip) ?>"
                                data-label="<?= e($label) ?>"
                                aria-label="<?= e($label) ?> (<?= $count ?>)" aria-pressed="<?= $selected ? 'true' : 'false' ?>">
                            <?= Ui::reaction($key) ?><span <?= $count ? '' : 'hidden' ?>><?= $count ?: '' ?></span>
                        </button>
                    </form>
                <?php elseif ($count): ?>
                    <span class="reaction-stat" title="<?= e($label) ?>">
                        <?= Ui::reaction($key) ?><span class="visually-hidden"><?= e($label) ?></span><?= $count ?>
                    </span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php if ($canReact): ?>
            <span class="reaction-error" role="alert" hidden><?= e(__t('reactions.failed', 'Could not save your reaction. Please try again.')) ?></span>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($sourceDeleted)): ?>
        <span><?= e(__t('reactions.snapshot_disabled', 'Reactions are disabled for preserved snapshots.')) ?></span>
    <?php elseif (!$authUser && !$isComment): ?>
        <span><a href="/login"><?= e(__t('auth.sign_in', 'Sign in')) ?></a> <?= e(__t('reactions.sign_in_prompt', 'to react')) ?></span>
    <?php endif; ?>
</div>
