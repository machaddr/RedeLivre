<?php
use RedeLivre\Support\Ui;
?>
<aside class="chat-sidebar" aria-labelledby="people-heading">
    <header>
        <h2 id="people-heading"><?= Ui::silk('group') ?><?= e(__('chats.show.people')) ?></h2>
        <span><?= count($participants) ?></span>
    </header>
    <ul class="chat-participant-list">
        <?php foreach ($participants as $participant): ?>
            <?php
            $id = (int)$participant['id'];
            $handle = (string)$participant['username'];
            $name = trim((string)$participant['display_name']) ?: $handle;
            $self = $id === (int)$authId;
            $blocked = isset($viewerBlocks[$id]);
            $action = $blocked ? 'unblock' : 'block';
            $owner = $id === (int)$chat['owner_id'];
            ?>
            <li>
                <?= $this->component('avatar', [
                    'avatarName' => $name, 'avatarImage' => $participant['profile_image_path'] ?? null,
                    'avatarAlt' => '', 'avatarSize' => 'small',
                ]) ?>
                <div class="chat-participant-info">
                    <a id="participant-<?= $id ?>" href="/users/<?= e(rawurlencode($handle)) ?>" dir="auto"><?= e($name) ?></a>
                    <div class="chat-participant-meta">
                        <?php if ($owner): ?><span><?= e(__('chats.show.badge_owner')) ?></span><?php endif; ?>
                        <?php if ($self): ?><span><?= e(__('chats.show.badge_you')) ?></span><?php endif; ?>
                        <?php if (!$owner && !$self): ?><span dir="ltr">@<?= e($handle) ?></span><?php endif; ?>
                        <span data-blocked-by="<?= $id ?>" <?= !isset($blocksViewer[$id]) ? 'hidden' : '' ?>><?= e(__('chats.show.badge_blocked_you')) ?></span>
                        <span data-blocked="<?= $id ?>" <?= !$blocked ? 'hidden' : '' ?>><?= e(__('chats.show.badge_blocked')) ?></span>
                    </div>
                </div>
                <?php if (!$self && $handle !== ''): ?>
                    <form method="post" action="/settings/blocks" class="chat-participant-block-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="username" value="<?= e($handle) ?>">
                        <input type="hidden" name="return_to" value="<?= e($returnToPath) ?>">
                        <input type="hidden" name="action" value="<?= $action ?>">
                        <button type="submit" class="button button-secondary" aria-describedby="participant-<?= $id ?>"
                                data-member="<?= $id ?>" data-block="<?= e(__('chats.show.block')) ?>"
                                data-unblock="<?= e(__('chats.show.unblock')) ?>"><?= e(__('chats.show.' . $action)) ?></button>
                    </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</aside>
