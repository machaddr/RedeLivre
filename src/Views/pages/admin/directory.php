<?php $members = $directory['group'] === 'members'; ?>
<section class="admin-card admin-directory">
    <h2><?= e($tabs['directory']) ?></h2>
    <?php require __DIR__ . '/search.php'; ?>
    <?php if (!$directory['entries']): ?><p><?= e(__('admin.no_results')) ?></p><?php endif; ?>
    <ul class="directory-list">
        <?php foreach ($directory['entries'] as $entry): ?>
            <?php
            $name = $members ? $entry['username'] : $entry['slug'];
            $path = $members ? '/users/' : '/spaces/';
            $type = $members ? 'user' : 'space';
            ?>
            <li>
                <div>
                    <a href="<?= $path . rawurlencode($name) ?>"><strong dir="auto"><?= e($members ? $entry['display_name'] : $entry['name']) ?></strong></a>
                    <span dir="auto"><?= $members ? '@' : '/' ?><?= e($name) ?></span>
                    <small>
                        <?php if ($members): ?>
                            <?= e($entry['federation_node_id']) ?>
                            <?php if ($entry['is_admin']): ?> · <?= e(__('admin.role')) ?><?php endif; ?>
                            <?php if (!$entry['is_active']): ?> · <?= e(__('admin.inactive')) ?><?php endif; ?>
                        <?php else: ?>
                            @<?= e($entry['owner']) ?> · <?= e(ucfirst($entry['visibility'])) ?>
                            <?php if ($entry['archived']): ?> · <?= e(__('admin.archived')) ?><?php endif; ?>
                        <?php endif; ?>
                        · <?= e(substr($entry['created_at'], 0, 10)) ?>
                    </small>
                </div>
                <div class="directory-tools">
                    <?php if ($members && $entry['can_manage_role']): ?>
                        <?php $change = $entry['is_admin'] ? 'revoke' : 'grant'; ?>
                        <details class="role-change" name="role-change">
                            <summary><?= e(__('admin.' . $change)) ?></summary>
                            <form method="post" action="/admin/members/<?= (int)$entry['id'] ?>/role">
                                <?= csrf_field() ?>
                                <input name="action" type="hidden" value="<?= $change ?>">
                                <strong dir="auto">@<?= e($name) ?></strong>
                                <p><?= e(__('admin.role_help')) ?></p>
                                <label><?= e(__('admin.role_confirm', ['username' => $name])) ?>
                                    <input type="text" name="confirm" required maxlength="50" autocomplete="off" autocapitalize="none" spellcheck="false" dir="ltr">
                                </label>
                                <label><?= e(__('admin.role_password')) ?>
                                    <input type="password" name="password" required autocomplete="current-password">
                                </label>
                                <button type="submit" class="button button-primary"><?= e(__('admin.' . $change)) ?></button>
                            </form>
                        </details>
                    <?php elseif (!$members): ?>
                        <?php $action = $entry['archived'] ? 'restore' : 'archive'; ?>
                        <details>
                            <summary><?= e(__('admin.' . $action)) ?></summary>
                            <form method="post" action="/admin/spaces/<?= rawurlencode($name) ?>/archive">
                                <?= csrf_field() ?>
                                <input name="action" type="hidden" value="<?= $action ?>">
                                <label><input type="checkbox" name="confirm" value="<?= e($name) ?>" required>
                                    <?= e(__('admin.' . $action . '_help', ['slug' => $name])) ?>
                                </label>
                                <button class="button button-primary" type="submit"><?= e(__('admin.' . $action)) ?></button>
                            </form>
                        </details>
                    <?php endif; ?>
                    <?php if ($entry['ban_id']): ?>
                        <a href="/admin/settings?section=moderation"><?= e(__('admin.review_ban')) ?></a>
                    <?php elseif (!$members || !$entry['is_admin']): ?>
                        <a href="/admin/settings?section=moderation&amp;type=<?= $type ?>&amp;target=<?= rawurlencode($name) ?>"><?= e($tabs['moderation']) ?></a>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php require __DIR__ . '/pagination.php'; ?>
</section>
