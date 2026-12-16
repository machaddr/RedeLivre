<section class="admin-card admin-ban-card">
    <div class="admin-card-header">
        <div>
            <h2><?php echo e(__t('admin.bans.title', 'Instance bans')); ?></h2>
            <p class="card-intro"><?php echo e(__t('admin.bans.help', 'Block abusive accounts or IP addresses from this node.')); ?></p>
        </div>
    </div>
    <div class="admin-ban-grid">
        <details <?= $targetType === 'user' ? 'open' : '' ?> class="admin-ban-column">
            <summary><?php echo e(__t('admin.bans.user_title', 'Ban user')); ?></summary>
            <form method="post" action="/admin/instance-bans" class="form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="ban_type" value="user">
                <div class="form-group">
                    <label for="user_identifier"><?php echo e(__t('admin.bans.user_label', 'Username or email')); ?></label>
                    <input type="text" value="<?= $targetType === 'user' ? e($prefill) : '' ?>" id="user_identifier" name="user_identifier" required>
                </div>
                <div class="form-group">
                    <label for="user_ban_reason"><?php echo e(__t('admin.bans.reason', 'Reason (optional)')); ?></label>
                    <input type="text" id="user_ban_reason" name="reason" maxlength="255">
                </div>
                <div class="form-group">
                    <label for="user_ban_expires"><?php echo e(__t('admin.bans.expires', 'Expires (optional)')); ?></label>
                    <input type="datetime-local" id="user_ban_expires" name="expires_at">
                </div>
                <button type="submit" class="button button-secondary button-full"><?php echo e(__t('admin.bans.add_user', 'Ban user')); ?></button>
            </form>
        </details>
        <details class="admin-ban-column">
            <summary><?php echo e(__t('admin.bans.ip_title', 'Ban IP address')); ?></summary>
            <form method="post" action="/admin/instance-bans" class="form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="ban_type" value="ip">
                <div class="form-group">
                    <label for="ip_address"><?php echo e(__t('admin.bans.ip_label', 'IP address')); ?></label>
                    <input type="text" id="ip_address" name="ip_address" required>
                </div>
                <div class="form-group">
                    <label for="ip_ban_reason"><?php echo e(__t('admin.bans.reason', 'Reason (optional)')); ?></label>
                    <input type="text" id="ip_ban_reason" name="reason" maxlength="255">
                </div>
                <div class="form-group">
                    <label for="ip_ban_expires"><?php echo e(__t('admin.bans.expires', 'Expires (optional)')); ?></label>
                    <input type="datetime-local" id="ip_ban_expires" name="expires_at">
                </div>
                <button type="submit" class="button button-secondary button-full"><?php echo e(__t('admin.bans.add_ip', 'Ban IP address')); ?></button>
            </form>
        </details>
        <details <?= $targetType === 'space' ? 'open' : '' ?> class="admin-ban-column">
            <summary><?php echo e(__t('admin.bans.space_title', 'Ban space')); ?></summary>
            <form method="post" action="/admin/instance-bans" class="form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="ban_type" value="space">
                <div class="form-group">
                    <label for="space_slug"><?php echo e(__t('admin.bans.space_label', 'Space slug')); ?></label>
                    <input type="text" value="<?= $targetType === 'space' ? e($prefill) : '' ?>" id="space_slug" name="space_slug" required>
                </div>
                <div class="form-group">
                    <label for="space_ban_reason"><?php echo e(__t('admin.bans.reason', 'Reason (optional)')); ?></label>
                    <input type="text" id="space_ban_reason" name="reason" maxlength="255">
                </div>
                <div class="form-group">
                    <label for="space_ban_expires"><?php echo e(__t('admin.bans.expires', 'Expires (optional)')); ?></label>
                    <input type="datetime-local" id="space_ban_expires" name="expires_at">
                </div>
                <button type="submit" class="button button-secondary button-full"><?php echo e(__t('admin.bans.add_space', 'Ban space')); ?></button>
            </form>
        </details>
    </div>
    <section class="admin-ban-list">
        <h3><?php echo e(__t('admin.bans.list_title', 'Active bans')); ?></h3>
        <?php if (empty($instanceBans)): ?>
            <p class="empty-state"><?php echo e(__t('admin.bans.empty', 'No bans currently active.')); ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="ban-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo e(__t('admin.bans.target', 'Target')); ?></th>
                            <th scope="col"><?php echo e(__t('admin.bans.reason_heading', 'Reason')); ?></th>
                            <th scope="col"><?php echo e(__t('admin.bans.expires_heading', 'Expires')); ?></th>
                            <th scope="col"><?php echo e(__t('admin.bans.added_heading', 'Added by')); ?></th>
                            <th scope="col"><?php echo e(__t('admin.bans.actions', 'Actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($instanceBans as $ban): ?>
                            <tr>
                                <td data-label="<?php echo e(__t('admin.bans.target', 'Target')); ?>">
                                    <?php $targetType = strtolower((string)($ban['target_type'] ?? '')); ?>
                                    <?php if ($targetType === 'user'): ?>
                                        <strong>@<?php echo e($ban['target_username'] ?? 'unknown'); ?></strong>
                                        <?php if (!empty($ban['target_display_name'])): ?>
                                            <br><small><?php echo e($ban['target_display_name']); ?></small>
                                        <?php endif; ?>
                                    <?php elseif ($targetType === 'ip'): ?>
                                        <strong><?php echo e($ban['ip_address']); ?></strong>
                                        <br><small><?php echo e(__t('admin.bans.ip_label', 'IP address')); ?></small>
                                    <?php else: ?>
                                        <strong><?php echo e($ban['space_slug'] ?? ''); ?></strong>
                                        <?php if (!empty($ban['space_name'])): ?>
                                            <br><small><?php echo e($ban['space_name']); ?></small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php echo e(__t('admin.bans.reason_heading', 'Reason')); ?>"><?php echo $ban['reason'] ? e($ban['reason']) : '—'; ?></td>
                                <td data-label="<?php echo e(__t('admin.bans.expires_heading', 'Expires')); ?>">
                                    <?php if (empty($ban['expires_at'])): ?>
                                        <?php echo e(__t('admin.bans.expires_never', 'Never')); ?>
                                    <?php else: ?>
                                        <?php echo timezone_time((string)$ban['expires_at'], 'UTC', 'Y-m-d H:i'); ?>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php echo e(__t('admin.bans.added_heading', 'Added by')); ?>">
                                    <strong><?php echo e($ban['admin_display_name'] ?? $ban['admin_username'] ?? ''); ?></strong>
                                    <?php if (!empty($ban['created_at'])): ?>
                                        <br><small><?php echo timezone_time((string)$ban['created_at'], 'UTC', 'Y-m-d H:i'); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php echo e(__t('admin.bans.actions', 'Actions')); ?>">
                                    <form method="post" action="/admin/instance-bans/<?php echo (int)$ban['id']; ?>/delete">
                                        <?php echo csrf_field(); ?>
                                        <button type="submit" class="button button-secondary button-small">
                                            <?php echo e(__t('admin.bans.remove', 'Remove ban')); ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</section>
