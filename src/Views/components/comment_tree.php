<?php
use RedeLivre\Documents\ConversationFile;
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Timezones;
use RedeLivre\Support\Ui;

$viewerTimezone = Timezones::resolve($authUser['timezone'] ?? null, config('app.default_timezone', 'UTC'));

// Keep the variables used by avatar and reaction templates local to each branch.
$branch = function (array $nodes, ?array $parent = null) use (
    &$branch, $commentPostId, $commentReactionsList, $commentCurrentPath, $commentReplyHighlight, $authUser, $viewerTimezone
): void {
    $postId = (string)$commentPostId;
    $postPath = '/posts/' . rawurlencode($postId);
    $availableReactions = $commentReactionsList;
    ?>
    <ol class="comment-branch" <?= $parent ? 'id="replies-' . e($parent['public_id']) . '"' : '' ?>>
        <?php foreach ($nodes as $node): ?>
            <?php
            $comment = $node['comment'];
            $commentId = (string)$comment['public_id'];
            $anchor = 'comment-' . $commentId;
            $avatarName = $comment['display_name'] ?: $comment['username'];
            $avatarImage = $comment['profile_image_path'] ?? null;
            $avatarSize = 'small';
            $avatarAlt = '';
            $avatarClass = 'comment-card-avatar';
            $reactionSummary = $node['reactionSummary'];
            $userReaction = $node['userReaction'];
            $currentPath = $postPath . '#' . $anchor;
            ?>
            <li class="comment-item<?= $commentId === $commentReplyHighlight ? ' is-target' : '' ?>"
                data-comment-id="<?= e($commentId) ?>" id="<?= e($anchor) ?>">
                <article class="comment-card" tabindex="-1">
                    <header class="comment-card-meta">
                        <?php include base_path('src/Views/components/avatar.php'); ?>
                        <div class="comment-byline">
                            <a class="comment-author" href="/users/<?= e(rawurlencode($comment['username'])) ?>"><?= e($avatarName) ?></a>
                            <?php if ($parent): ?>
                                <a class="comment-parent" href="#comment-<?= e($parent['public_id']) ?>">
                                    <span aria-hidden="true">↪</span>
                                    <span class="visually-hidden"><?= e(__('comments.replying_to')) ?></span>
                                    @<?= e($parent['username']) ?>
                                </a>
                            <?php endif; ?>
                            <a class="comment-permalink" href="<?= e($currentPath) ?>" title="<?= e(__('comments.permalink')) ?>">
                                <?= timezone_time($comment['created_at'], $viewerTimezone, 'Y-m-d H:i') ?>
                            </a>
                        </div>
                    </header>
                    <?php if ($comment['body'] !== ''): ?>
                        <div class="comment-card-body conversation-text"><?= Markdown::render($comment['body']) ?></div>
                    <?php endif; ?>
                    <?= $this->component('conversation_file', [
                        'key' => ConversationFile::commentKey($commentId),
                        'url' => $postPath . '/comments/' . rawurlencode($commentId) . '/attachment',
                    ]) ?>
                    <footer class="comment-card-footer">
                        <?php include base_path('src/Views/components/reactions.php'); ?>
                        <div class="thread-actions">
                            <button type="button" class="comment-toggle" hidden aria-expanded="true"
                                    aria-controls="replies-<?= e($commentId) ?>" data-label="<?= e(__('directory.replies')) ?>">
                                <?= Ui::icon('caret-down') ?><span></span>
                            </button>
                            <?php if ($authUser): ?>
                                <?= Ui::report('comment', $commentId) ?>
                                <a class="comment-reply-button" href="<?= e($postPath . '?reply=' . rawurlencode($commentId) . '#comment-form') ?>">
                                    <?= Ui::icon('chat-circle') ?><?= e(__('comments.reply')) ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </footer>
                </article>
                <?php if ($node['children']) { $branch($node['children'], $comment); } ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
};
$branch($commentTreeNodes, $commentParent ?? null);
unset($branch);
