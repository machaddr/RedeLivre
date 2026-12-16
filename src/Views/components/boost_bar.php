<?php
use RedeLivre\Support\Ui;
/** @var string|null $postIdentifier */
/** @var int $boostCount */
/** @var bool $viewerBoosted */
/** @var bool $canBoost */
/** @var array|null $authUser */
/** @var string $currentPath */
/** @var array $boostedContext */
/** @var string|null $repostIdentifier */
/** @var bool $sourceDeleted */
if (!isset($postIdentifier)) {
    $postIdentifier = $postId ?? $postPublicId ?? '';
}
$postIdentifier = (string)$postIdentifier;
$boostCount = (int)$boostCount;
$currentPath = $currentPath ?? ($_SERVER['REQUEST_URI'] ?? '/');
$feedEventType = $boostedContext['feed_event_type'] ?? 'post';
$boostUsername = $boostedContext['boost_username'] ?? null;
$boostDisplayName = $boostedContext['boost_display_name'] ?? $boostUsername;
$boostEventAt = $boostedContext['feed_event_at'] ?? null;
$repostTarget = isset($repostIdentifier) && $repostIdentifier !== ''
    ? (string)$repostIdentifier
    : $postIdentifier;
$sourceDeleted = !empty($sourceDeleted);
$canReport = $authUser && $postIdentifier !== '' && !$sourceDeleted;
$canShare = $authUser && $canBoost && !$sourceDeleted;
$hasContext = $feedEventType === 'boost' && $boostUsername;
$boostLabel = __t('boost.actions.boost', 'Boost');
$undoLabel = __t('boost.actions.undo', 'Undo boost');
?>
<?php if ($canReport || $canShare || $boostCount || $hasContext || $sourceDeleted): ?>
<div class="boost-bar">
    <?php if ($hasContext): ?>
        <span class="boost-context">
            <?= Ui::icon('boost') ?> <?= e(__t('boost.context.by', 'Boosted by')) ?>
            <a href="/users/<?= e(rawurlencode($boostUsername)) ?>"><?= e($boostDisplayName ?: $boostUsername) ?></a>
            <?php if ($boostEventAt): ?> · <?= Ui::relativeTime($boostEventAt) ?><?php endif; ?>
        </span>
    <?php endif; ?>
    <?php if (!$canShare && $boostCount): ?>
        <span class="boost-count"><?= Ui::icon('boost') ?><?= e($boostCount === 1
            ? __t('boost.count_single', '1 boost')
            : __t('boost.count_plural', ':count boosts', ['count' => $boostCount])) ?></span>
    <?php endif; ?>
    <?php if ($sourceDeleted): ?>
        <p class="boost-signin-hint"><?= e(__t('boost.snapshot_disabled', 'Boosting unavailable for preserved snapshots.')) ?></p>
    <?php endif; ?>
    <?php if ($canShare): ?>
        <div class="boost-actions">
            <form method="post" action="/posts/<?= e($postIdentifier) ?>/boost" class="inline-form" data-boost>
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($currentPath) ?>">
                <input type="hidden" name="action" value="<?= $viewerBoosted ? 'remove' : 'boost' ?>">
                <button type="submit" class="button button-small" aria-pressed="<?= $viewerBoosted ? 'true' : 'false' ?>"
                        data-boost-label="<?= e($boostLabel) ?>" data-undo-label="<?= e($undoLabel) ?>">
                    <?= Ui::icon('boost') ?><span><?= e($viewerBoosted ? $undoLabel : $boostLabel) ?></span>
                    <b aria-live="polite" <?= $boostCount ? '' : 'hidden' ?>><?= $boostCount ?></b>
                </button>
            </form>
            <a href="/posts/create?quote=<?= e(rawurlencode($repostTarget)) ?>" class="button button-small">
                <?= Ui::icon('quote') ?><?= e(__t('boost.actions.repost', 'Repost')) ?>
            </a>
        </div>
    <?php endif; ?>
    <?php if ($canReport): ?><?= Ui::report('post', $postIdentifier) ?><?php endif; ?>
    <span role="alert" class="boost-error" hidden><?= e(__t('boost.failed', 'Couldn’t update the boost. Please try again.')) ?></span>
</div>
<?php endif; ?>
