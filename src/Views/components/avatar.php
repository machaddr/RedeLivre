<?php
/**
 * @var string $avatarName
 * @var string|null $avatarImage
 * @var string $avatarSize
 * @var string|null $avatarClass
 * @var string|null $avatarAlt
 */

$avatarName = trim((string)($avatarName ?? ''));
$avatarImage = isset($avatarImage) && $avatarImage !== '' ? '/' . ltrim((string)$avatarImage, '/') : null;
$avatarSize = in_array($avatarSize ?? 'medium', ['xsmall', 'small', 'medium', 'large'], true)
    ? $avatarSize
    : 'medium';
$avatarClass = trim((string)($avatarClass ?? ''));
$avatarAlt = isset($avatarAlt)
    ? (string)$avatarAlt
    : ($avatarName !== ''
        ? __t('avatar.named_alt', 'Avatar of :name', ['name' => $avatarName])
        : __t('avatar.generic_alt', 'User avatar'));

$classes = ['avatar', 'avatar--' . $avatarSize];
if ($avatarClass !== '') {
    $classes[] = $avatarClass;
}

$initial = $avatarName !== ''
    ? mb_strtoupper(mb_substr($avatarName, 0, 1))
    : '?';
?>
<span class="<?php echo implode(' ', $classes); ?>">
    <?php if ($avatarImage): ?>
        <img src="<?php echo e($avatarImage); ?>" alt="<?php echo e($avatarAlt); ?>">
    <?php else: ?>
        <span class="avatar__fallback" aria-hidden="true"><?php echo e($initial); ?></span>
        <span class="visually-hidden"><?php echo e($avatarAlt); ?></span>
    <?php endif; ?>
</span>
