<?php
use RedeLivre\Support\Ui;

$profilePath = '/users/' . rawurlencode($profile['username']);
$avatarName = $profile['display_name'] ?: $profile['username'];
$avatarImage = $profile['profile_image_path'] ?? null;
$avatarSize = 'large';
$avatarAlt = '';
$cover = $profile['profile_cover_path'] ?? '';
?>
<a href="<?= e($profilePath) ?>" class="profile-identity-link">
    <img class="identity-landscape" src="<?= $cover ? e('/' . ltrim($cover, '/')) : '/assets/img/coast.webp' ?>" alt="">
    <?php include base_path('src/Views/components/avatar.php'); ?>
    <span class="identity-details"><strong><?= e($avatarName) ?></strong>@<?= e($profile['username']) ?></span>
    <span class="identity-back"><?= Ui::icon('arrow-left') ?><?= e(__t('connections.profile', 'Back to profile')) ?></span>
</a>
<?php unset($avatarName, $avatarImage, $avatarSize, $avatarAlt); ?>
