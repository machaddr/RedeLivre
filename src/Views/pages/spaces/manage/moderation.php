<?php use RedeLivre\Support\Ui; ?>
<section class="board">
    <header class="board-bar"><h2><?= Ui::silk('user') ?><?= e(__('manage.ban_user')) ?></h2></header>
    <form method="post" action="<?= e($path) ?>/bans" class="form manager-form">
        <?= csrf_field() ?>
        <label class="form-group"><?= e(__('auth.username')) ?>
            <input name="username" autocomplete="off" required autocapitalize="off">
        </label>
        <label class="form-group"><?= e(__('manage.reason')) ?>
            <input name="reason" maxlength="255">
        </label>
        <button class="button button-danger" name="action" value="ban"><?= e(__('manage.ban')) ?></button>
    </form>
</section>
<section class="board">
    <header class="board-bar"><h2><?= Ui::silk('group') ?><?= e(__('manage.bans')) ?> · <?= count($bannedUsers) ?></h2></header>
    <?php if (!$bannedUsers): ?><p class="manager-note"><?= e(__('manage.empty_bans')) ?></p><?php endif; ?>
    <?php foreach ($bannedUsers as $ban): ?>
        <div class="manager-person">
            <div>
                <a href="/users/<?= e($ban['username']) ?>">@<?= e($ban['username']) ?></a>
                <small><?= timezone_time($ban['created_at'], $viewerTimezone, 'Y-m-d') ?></small>
                <?php if ($ban['reason']): ?><p><?= e($ban['reason']) ?></p><?php endif; ?>
            </div>
            <form method="post" action="<?= e($path) ?>/bans">
                <?= csrf_field() ?>
                <input type="hidden" name="username" value="<?= e($ban['username']) ?>">
                <button class="button button-secondary" name="action" value="unban"><?= e(__('admin.bans.remove')) ?></button>
            </form>
        </div>
    <?php endforeach; ?>
</section>
