<?php
use RedeLivre\Support\Ui;
$staff = array_column($administrators, 'username', 'id');
unset($staff[$space['owner_id']]);
$others = array_filter($members, static fn ($row) => (int)$row['id'] !== (int)$space['owner_id'] && !isset($staff[$row['id']]));
?>
<section class="board">
    <header class="board-bar"><h2><?= Ui::silk('group') ?><?= e(__('manage.admins')) ?></h2></header>
    <?php foreach ($administrators as $user): ?>
        <div class="manager-person">
            <a href="/users/<?= e($user['username']) ?>"><?= e($user['display_name']) ?> <small>@<?= e($user['username']) ?></small></a>
            <?php if ((int)$user['id'] === (int)$space['owner_id']): ?>
                <strong><?= Ui::silk('star') ?> <?= e(__('chats.show.badge_owner')) ?></strong>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($allowCustomAdministrators): ?>
        <form class="form manager-form" action="<?= e($path) ?>/administrators" method="post">
            <?= csrf_field() ?>
            <label class="form-group"><?= e(__('manage.staff')) ?>
                <input name="administrators" value="<?= e(implode(', ', $staff)) ?>" autocomplete="off" autocapitalize="off" spellcheck="false">
                <small><?= e(__('manage.staff_help')) ?></small>
            </label>
            <button class="button button-primary"><?= e(__('editor.save')) ?></button>
        </form>
    <?php endif; ?>
</section>
<?php if ($isPrivateSpace): ?>
    <section class="board">
        <header class="board-bar"><h2><?= Ui::silk('user') ?><?= e(__('admin.metrics.members')) ?></h2></header>
        <form class="form manager-form" method="post" action="<?= e($path) ?>/members">
            <?= csrf_field() ?>
            <label class="form-group"><?= e(__('auth.username')) ?><input name="username" autocomplete="off" autocapitalize="off" required></label>
            <button class="button button-primary" name="action" value="add"><?= e(__('manage.add')) ?></button>
        </form>
        <?php if (!$others): ?><p class="manager-note"><?= e(__('manage.empty_members')) ?></p><?php endif; ?>
        <?php foreach ($others as $user): ?>
            <div class="manager-person">
                <a href="/users/<?= e($user['username']) ?>"><?= e($user['display_name']) ?> <small>@<?= e($user['username']) ?></small></a>
                <form method="post" action="<?= e($path) ?>/members">
                    <?= csrf_field() ?>
                    <input type="hidden" name="username" value="<?= e($user['username']) ?>">
                    <button class="button button-secondary" name="action" value="remove"><?= e(__('manage.remove')) ?></button>
                </form>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
