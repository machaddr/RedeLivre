<?php
$snapshot = $snapshot ?? [];
$boost = $boost ?? [];
$boostSummary = $boostSummary ?? ['total' => 0, 'recent' => []];
$authUser = $authUser ?? app()->auth()->user();
$defaultTimezone = \RedeLivre\Core\Application::getInstance()->config('app.default_timezone', 'UTC');
$viewerTimezone = \RedeLivre\Support\Timezones::resolve($authUser['timezone'] ?? null, $defaultTimezone);
$title = $snapshot['title'] ?? '[Deleted post]';
$body = $snapshot['body'] ?? '';
$postAuthorName = $snapshot['display_name'] ?? $snapshot['username'] ?? 'Unknown author';
$postUsername = $snapshot['username'] ?? null;
$avatarName = $postAuthorName;
$avatarImage = $snapshot['profile_image_path'] ?? null;
$avatarSize = 'small';
$avatarClass = 'post-card-avatar';
$publishedAt = $snapshot['published_at'] ?? ($boost['created_at'] ?? null);
$mediaAttachments = $snapshot['media'] ?? [];
$hasPostImage = !empty($snapshot['image_path']);
$boostedByName = $boost['boost_display_name'] ?? $boost['boost_username'] ?? null;
$boostedByUsername = $boost['boost_username'] ?? null;
$boostedAt = $boost['created_at'] ?? null;
?>
<article class="post-full post-preserved">
    <header>
        <h1><?php echo e($title); ?></h1>
        <p class="alert alert-info">
            This post was deleted by its author, but a preserved snapshot remains because it was reposted.
        </p>
        <div class="post-card-author">
            <?php include base_path('src/Views/components/avatar.php'); ?>
            <div class="post-card-author-info">
                <?php if ($postUsername): ?>
                    <a class="post-card-author-name" href="/users/<?php echo e($postUsername); ?>"><?php echo e($postAuthorName); ?></a>
                    <span class="post-card-author-meta">
                        Original username: @<?php echo e($postUsername); ?>
                    </span>
                <?php else: ?>
                    <span class="post-card-author-name"><?php echo e($postAuthorName); ?></span>
                <?php endif; ?>
                <?php if ($publishedAt): ?>
                    <span class="post-card-author-meta">
                        First published <?php echo timezone_time($publishedAt, $viewerTimezone, 'Y-m-d H:i'); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($boostedByUsername): ?>
            <div class="post-preserved-context">
                Reposted by <a href="/users/<?php echo e($boostedByUsername); ?>"><?php echo e($boostedByName ?? $boostedByUsername); ?></a>
                <?php if ($boostedAt): ?>
                    on <?php echo timezone_time($boostedAt, $viewerTimezone, 'Y-m-d H:i'); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </header>
    <div class="post-body">
        <?php echo \RedeLivre\Support\Markdown::render($body); ?>
    </div>
    <?php if ($hasPostImage || !empty($mediaAttachments)): ?>
        <?= $this->component('post_media', [
            'title' => $title, 'imagePath' => $snapshot['image_path'] ?? null, 'attachments' => $mediaAttachments,
        ]) ?>
    <?php endif; ?>
    <footer class="post-footer">
        <div class="boost-summary">
            <strong><?php echo (int)($boostSummary['total'] ?? 0); ?></strong>
            boost<?php echo (int)($boostSummary['total'] ?? 0) === 1 ? '' : 's'; ?>
            <?php if (!empty($boostSummary['recent'])): ?>
                <span class="boost-summary-recent">
                    · Latest:
                    <?php foreach ($boostSummary['recent'] as $index => $recent): ?>
                        <a href="/users/<?php echo e($recent['username']); ?>"><?php echo e($recent['display_name'] ?? $recent['username']); ?></a><?php echo $index < count($boostSummary['recent']) - 1 ? ', ' : ''; ?>
                    <?php endforeach; ?>
                </span>
            <?php endif; ?>
        </div>
    </footer>
</article>
