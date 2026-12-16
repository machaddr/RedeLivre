<?php
use RedeLivre\Support\Ui;
?>
<?php if (!$topics): ?>
    <p class="board-empty"><?= e(__t('directory.empty', 'No discussions here yet.')) ?>
        <a href="/posts/create"><?= e(__t('directory.start', 'Start a discussion')) ?></a>
    </p>
<?php else: ?>
    <table class="topics">
        <thead>
            <tr>
                <th scope="col"><?= e(__t('directory.topic', 'Topic')) ?></th>
                <th scope="col"><?= e(__t('directory.replies', 'Replies')) ?></th>
                <th scope="col"><?= e(__t('directory.last', 'Last activity')) ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($topics as $topic): ?>
            <?php
            $url = '/posts/' . $topic['public_id'];
            $last = $topic['reply_user'] ?? $topic['username'];
            $activity = $url . ($topic['reply_id'] ? '#comment-' . $topic['reply_id'] : '');
            ?>
            <tr>
                <td>
                    <div class="topic">
                        <?php
                        $avatarName = $topic['username'];
                        $avatarImage = $topic['profile_image_path'];
                        $avatarSize = 'medium';
                        $avatarAlt = '';
                        include base_path('src/Views/components/avatar.php');
                        ?>
                        <div>
                            <a href="<?= e($url) ?>" class="topic-title"><?= e($topic['title']) ?></a>
                            <div class="topic-meta">
                                <a href="/users/<?= e($topic['username']) ?>"><?= e($topic['username']) ?></a>
                                <?php if (!empty($topic['folder_slug']) && isset($boardLink)): ?>
                                    · <a href="<?= e($boardLink(['folder' => $topic['folder_slug']])) ?>"><?= e($topic['folder_name']) ?></a>
                                <?php elseif (!empty($topic['slug'])): ?>
                                    <?= e(__t('posts.feed.in_space', 'in')) ?>
                                    <a href="/spaces/<?= e($topic['slug']) ?>?tab=discussions"><?= e($topic['forum']) ?></a>
                                <?php endif; ?>
                                <?php if (isset($boardLink)): ?> · <?= Ui::relativeTime($topic['published_at']) ?><?php endif; ?>
                            </div>
                            <?php if (!empty($canManageSpace)): ?>
                                <?php include base_path('src/Views/components/topic_moderation.php'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </td>
                <td><span class="reply-count"><?= Ui::icon('chat-circle') ?><?= number_format($topic['replies']) ?></span></td>
                <td>
                    <a class="last-activity" href="<?= e($activity) ?>"><?= Ui::relativeTime($topic['active_at']) ?></a>
                    <a class="last-author" href="/users/<?= e($last) ?>"><?= e($last) ?></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
