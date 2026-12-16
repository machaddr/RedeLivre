<?php
use RedeLivre\Support\Ui;

$profilePath = '/users/' . rawurlencode($profile['username']);
$highlights = [
    ['newspaper', __t('user.profile.stats.posts', 'Posts'), (int)($posts[0]['profile_post_count'] ?? 0), '#recent-posts'],
    ['group', __t('user.profile.stats.followers', 'Followers'), $followerCount, $profilePath . '/followers'],
    ['user_add', __t('user.profile.stats.following', 'Following'), $followingCount, $profilePath . '/following'],
    ['folder_page', __t('user.profile.stats.spaces', 'Spaces followed'), $followedSpaceCount, $profilePath . '/spaces'],
];
?>
<section class="board profile-highlights">
    <header class="board-bar">
        <h2><?= Ui::silk('star') ?><?= e(__t('user.profile.highlights', 'Highlights')) ?></h2>
    </header>
    <ul class="profile-stats">
        <?php foreach ($highlights as [$icon, $label, $value, $link]): ?>
            <li>
                <?php if ($value !== null): ?>
                    <a href="<?= e($link) ?>">
                        <?= Ui::silk($icon) ?><span><?= e($label) ?></span>
                        <strong><?= e(number_format((int)$value)) ?></strong>
                    </a>
                <?php else: ?>
                    <div class="profile-stat-private">
                        <?= Ui::silk('key') ?><span><?= e($label) ?></span>
                        <span><?= e(__t('user.profile.stats.private', 'Private')) ?></span>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        <li>
            <div>
                <?= Ui::silk('calendar') ?><span><?= e(__t('user.profile.stats.joined', 'Joined')) ?></span>
                <?= timezone_time($profile['created_at'], $viewerTimezone, 'M Y') ?>
            </div>
        </li>
    </ul>
</section>
