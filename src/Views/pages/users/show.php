<?php
use RedeLivre\Support\Ui;

$allowedLayouts = ['classic', 'spotlight', 'magazine'];
$layout = $profile['profile_layout'] ?? 'classic';
if (!in_array($layout, $allowedLayouts, true)) {
    $layout = 'classic';
}
$accent = $profile['profile_accent_color'] ?? '';
if (!is_string($accent) || !preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
    $accent = '#124559';
}
$coverPathRaw = $profile['profile_cover_path'] ?? '';
$coverPath = null;
if (is_string($coverPathRaw) && $coverPathRaw !== '') {
    $coverPath = '/' . ltrim($coverPathRaw, '/');
}
$hasCover = $coverPath !== null;
$mediaAttachments = $mediaAttachments ?? [];
$defaultTimezone = \RedeLivre\Core\Application::getInstance()->config('app.default_timezone', 'UTC');
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
?>
<section class="profile profile--<?php echo e($layout); ?>" style="--profile-accent: <?php echo e($accent); ?>;">
    <div class="profile-hero <?= $hasCover ? 'profile-hero--with-cover' : 'profile-hero--coast' ?>">
        <?php if ($hasCover): ?>
            <div class="profile-hero-cover">
                <img src="<?php echo e($coverPath); ?>" alt="<?php echo e(__t('user.profile.cover_alt', 'Cover photo of :name', ['name' => $profile['display_name']])); ?>">
            </div>
            <div class="profile-hero-overlay"></div>
        <?php else: ?>
            <img class="profile-coast" src="/assets/img/coast.webp" alt="">
        <?php endif; ?>
        <div class="profile-hero-inner">
            <div class="profile-avatar">
                <?php if (!empty($profile['profile_image_path'])): ?>
                    <img src="/<?php echo e($profile['profile_image_path']); ?>" alt="<?php echo e(__t('user.profile.avatar_alt', 'Profile photo of :name', ['name' => $profile['display_name']])); ?>">
                <?php else: ?>
                    <?php
                    $nameSource = $profile['display_name'] ?? $profile['username'];
                    $initial = mb_strtoupper(mb_substr($nameSource, 0, 1) ?: '#');
                    ?>
                    <span class="profile-avatar-fallback" aria-hidden="true"><?php echo e($initial); ?></span>
                <?php endif; ?>
            </div>
            <div class="profile-identity">
                <h1 class="profile-name"><?php echo e($profile['display_name']); ?></h1>
                <p class="profile-username">@<?= e($profile['username']) ?>
                    <span>· <?= Ui::silk('world') ?> <?= e($profile['federation_node_id']) ?></span>
                </p>
                <?php if ($isSelf): ?>
                    <a class="profile-follow-form button button-secondary" href="/settings/profile"><?= Ui::silk('pencil') ?><?= e(__t('settings.edit', 'Edit profile')) ?></a>
                <?php elseif (!empty($authUser)): ?>
                    <?php
                    $isFollowing = !empty($isFollowingProfile);
                    $hasPending = !empty($hasPendingFollowRequest);
                    $followAction = ($isFollowing || $hasPending) ? 'unfollow' : 'follow';
                    ?>
                    <form method="post" action="/users/<?php echo e($profile['username']); ?>/<?php echo $followAction; ?>" class="inline-form profile-follow-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="return_to" value="<?php echo e($_SERVER['REQUEST_URI'] ?? ('/users/' . $profile['username'])); ?>">
                        <?php if ($isFollowing): ?>
                            <button type="submit" class="button button-secondary"><?php echo e(__t('user.profile.actions.unfollow', 'Unfollow')); ?></button>
                        <?php elseif ($hasPending): ?>
                            <button type="submit" class="button button-secondary"><?php echo e(__t('user.profile.actions.cancel_request', 'Cancel request')); ?></button>
                        <?php else: ?>
                            <button type="submit" class="button button-secondary">
                                <?php echo e(!empty($requiresFollowRequest)
                                    ? __t('user.profile.actions.request_follow', 'Request follow')
                                    : __t('user.profile.actions.follow', 'Follow')); ?>
                            </button>
                        <?php endif; ?>
                        <?php if (!empty($profile['is_active'])): ?>
                            <?= Ui::report('user', $profile['username']) ?>
                        <?php endif; ?>
                    </form>
                    <?php if (!empty($requiresFollowRequest) && !$isFollowing): ?>
                        <p class="profile-meta profile-meta-note">
                            <?php echo $hasPending
                                ? __t('user.profile.actions.pending', 'Follow request pending approval.')
                                : __t('user.profile.actions.require_approval', 'Follow requests require approval.'); ?>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!empty($profile['profile_tagline'])): ?>
                    <p class="profile-tagline"><?php echo e($profile['profile_tagline']); ?></p>
                <?php endif; ?>
                <?php if (!empty($profile['homepage_url']) && \RedeLivre\Support\ProfileSettings::validHomepage($profile['homepage_url'])): ?>
                    <p class="profile-homepage"><a href="<?php echo e($profile['homepage_url']); ?>" rel="noopener" target="_blank"><?php echo e(__t('user.profile.visit_website', 'Visit website')); ?></a></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="profile-body">
        <aside class="profile-sidebar">
            <?php if (!empty($profile['bio'])): ?>
                <section class="board profile-about">
                    <header class="board-bar">
                        <h2><?= Ui::silk('user') ?><?= e(__t('user.profile.about', 'About')) ?></h2>
                    </header>
                    <p><?= nl2br(e($profile['bio'])) ?></p>
                </section>
            <?php endif; ?>
            <?php include base_path('src/Views/components/profile_highlights.php'); ?>
            <?php if (!empty($authUser['is_admin']) && !$isSelf && empty($profile['is_admin'])): ?>
                <details class="board profile-moderation">
                    <summary><?= e(__('member.access')) ?></summary>
                    <form method="post" action="/users/<?= e(rawurlencode($profile['username'])) ?>/block" class="profile-block-form">
                        <?= csrf_field() ?>
                        <?php $blocked = !empty($profile['is_blocked']); ?>
                        <small><?= e(__($blocked ? 'member.restore_hint' : 'member.block_hint')) ?></small>
                        <?php if ($blocked && !empty($profile['blocked_reason'])): ?>
                            <p><?= e(__('user.profile.actions.blocked_reason', ['reason' => $profile['blocked_reason']])) ?></p>
                        <?php elseif (!$blocked): ?>
                            <label class="form-group"><?= e(__('user.profile.actions.block_reason')) ?>
                                <input name="reason" type="text" maxlength="255">
                            </label>
                        <?php endif; ?>
                        <label class="form-group"><?= e(__('admin.role_confirm', ['username' => $profile['username']])) ?>
                            <input name="confirm" type="text" autocomplete="off" spellcheck="false" required maxlength="50">
                        </label>
                        <button class="button <?= $blocked ? 'button-secondary' : 'button-danger' ?>" name="action" value="<?= $blocked ? 'unblock' : 'block' ?>">
                            <?= e(__($blocked ? 'user.profile.actions.unblock_user' : 'user.profile.actions.block_user')) ?>
                        </button>
                    </form>
                </details>
            <?php endif; ?>
        </aside>
        <section class="profile-main" id="recent-posts">
            <header class="board-bar">
                <h2><?= Ui::silk('newspaper') ?><?= e(__t('user.profile.recent_posts', 'Recent posts')) ?></h2>
            </header>
            <?php if (empty($posts)): ?>
                <p class="empty-state">
                    <?= e(__t('user.profile.no_posts', 'No posts yet.')) ?>
                    <?php if ($isSelf): ?><a href="/posts/create"><?= e(__('connections.post')) ?></a><?php endif; ?>
                </p>
            <?php else: ?>
                <?php
                $feedItems = $posts;
                include base_path('src/Views/components/feed_list.php');
                ?>
                <?php if ($pageCount > 1): ?>
                    <nav class="pagination" aria-label="<?= e(__('user.profile.recent_posts')) ?>">
                        <?php if ($currentPage > 1): ?>
                            <a href="<?= e($profilePath) ?>?page=<?= $currentPage - 1 ?>#recent-posts" rel="prev"><?= Ui::icon('arrow-left') ?> <?= e(__('directory.newer')) ?></a>
                        <?php endif; ?>
                        <span dir="ltr"><?= $currentPage ?> / <?= $pageCount ?></span>
                        <?php if ($currentPage < $pageCount): ?>
                            <a href="<?= e($profilePath) ?>?page=<?= $currentPage + 1 ?>#recent-posts" rel="next"><?= e(__('directory.older')) ?> <?= Ui::icon('arrow-right') ?></a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</section>
