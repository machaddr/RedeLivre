<?php $pendingPeerCount = count(array_filter($peers, static fn(array $peer): bool => $peer['status'] === 'pending')); ?>
<section id="federation" class="admin-card admin-federation-card">
    <div class="admin-card-header">
        <div>
            <h2><?php echo e(__t('admin.settings.federation_title', 'Federation peers')); ?></h2>
            <p class="card-intro"><?= e(__('admin.delivery_help')) ?></p>
            <p class="card-intro"><?php echo e(__t('admin.settings.federation_help', 'Manage the nodes connected to this instance. A shared secret enables secure payload exchange.')); ?></p>
        </div>
        <?php if ($pendingPeerCount > 0): ?>
            <span class="status-chip status-chip-pending">
                <?php echo e(__t('admin.settings.federation_pending', ':count pending approval', ['count' => $pendingPeerCount])); ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="admin-federation-grid">
        <section class="admin-federation-column">
            <h3><?php echo e(__t('admin.settings.federation_add_title', 'Add node')); ?></h3>
            <p class="card-intro"><?php echo e(__t('admin.settings.federation_add_help', 'Invite a partner instance by registering their domain and shared secret.')); ?></p>
            <form method="post" action="/admin/federation/peers" class="form">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label for="domain"><?php echo e(__t('admin.settings.federation_domain', 'Domain')); ?></label>
                    <input type="text" id="domain" name="domain" required maxlength="190" placeholder="<?php echo e(__t('admin.settings.federation_domain_placeholder', 'node.example')); ?>">
                </div>
                <div class="form-group">
                    <label for="display_name"><?php echo e(__t('admin.settings.federation_display_name', 'Display name')); ?></label>
                    <input type="text" id="display_name" name="display_name" required maxlength="150">
                </div>
                <div class="form-group">
                    <label for="shared_secret"><?php echo e(__t('admin.settings.federation_shared_secret', 'Shared secret')); ?></label>
                    <input type="password" autocomplete="new-password" spellcheck="false" id="shared_secret" name="shared_secret" required minlength="32" maxlength="255" placeholder="<?php echo e(__t('admin.settings.federation_shared_secret_placeholder', 'Generate a long random secret')); ?>">
                    <small class="form-note"><?php echo e(__t('admin.settings.federation_shared_secret_help', 'Share this secret with the partner node using a secure channel.')); ?></small>
                </div>
                <button type="submit" class="button button-primary button-full"><?php echo e(__t('admin.settings.federation_add_action', 'Add node')); ?></button>
            </form>
        </section>

        <section class="admin-federation-column">
            <h3><?php echo e(__t('admin.settings.federation_existing_title', 'Existing nodes')); ?></h3>
            <?php if (empty($peers)): ?>
                <p class="empty-state"><?php echo e(__t('admin.settings.federation_empty', 'No peers registered yet.')); ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="peer-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo e(__t('admin.settings.federation_domain', 'Domain')); ?></th>
                                <th scope="col"><?= e(__('admin.delivery')) ?></th>
                                <th scope="col"><?php echo e(__t('admin.settings.federation_status', 'Status')); ?></th>
                                <th scope="col"><?php echo e(__t('admin.settings.federation_last_seen', 'Last seen')); ?></th>
                                <th scope="col"><?php echo e(__t('admin.settings.federation_actions', 'Actions')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($peers as $peer): ?>
                                <?php $status = strtolower((string)($peer['status'] ?? 'pending')); ?>
                                <tr>
                                    <td data-label="<?php echo e(__t('admin.settings.federation_domain', 'Domain')); ?>">
                                        <strong><?php echo e($peer['domain']); ?></strong><br>
                                        <small><?php echo e($peer['display_name']); ?></small>
                                    </td>
                                    <td data-label="<?= e(__('admin.delivery')) ?>">
                                        <?php if ($peer['delivery_status'] === 'failed'): ?>
                                            <strong class="admin-remove"><?= e(__('admin.delivery_failed')) ?></strong>
                                        <?php endif; ?>
                                        <?php if ($peer['last_delivery_at']): ?>
                                            <div><?= e(__('admin.delivered')) ?></div>
                                            <small><?= e($peer['last_delivery_at']) ?> UTC</small>
                                        <?php else: ?>
                                            <div><?= e(__($peer['delivery_started_at'] ? 'admin.delivery_waiting' : 'admin.delivery_off')) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="<?php echo e(__t('admin.settings.federation_status', 'Status')); ?>">
                                        <span class="status-badge status-<?php echo e($status); ?>">
                                            <?php echo e(__t('admin.settings.federation_status_' . $status, ucfirst($status))); ?>
                                        </span>
                                    </td>
                                    <td data-label="<?php echo e(__t('admin.settings.federation_last_seen', 'Last seen')); ?>">
                                        <?php echo !empty($peer['last_seen_at'])
                                            ? '<span title="' . e($peer['last_seen_at']) . ' UTC">' . timezone_time((string)$peer['last_seen_at'], 'UTC', 'Y-m-d H:i') . '</span>'
                                            : e(__t('admin.settings.federation_never', 'Never')); ?>
                                    </td>
                                    <td data-label="<?php echo e(__t('admin.settings.federation_actions', 'Actions')); ?>">
                                        <form method="post" action="/admin/federation/peers/<?php echo (int)$peer['id']; ?>/status" class="peer-actions">
                                            <?php echo csrf_field(); ?>
                                            <label class="visually-hidden" for="peer-status-<?php echo (int)$peer['id']; ?>">
                                                <?php echo e(__t('admin.settings.federation_status', 'Status')); ?>
                                            </label>
                                            <select name="status" id="peer-status-<?php echo (int)$peer['id']; ?>">
                                                <option value="active" <?php echo $peer['status'] === 'active' ? 'selected' : ''; ?>>
                                                    <?php echo e(__t('admin.settings.federation_status_active', 'Active')); ?>
                                                </option>
                                                <option value="pending" <?php echo $peer['status'] === 'pending' ? 'selected' : ''; ?>>
                                                    <?php echo e(__t('admin.settings.federation_status_pending', 'Pending')); ?>
                                                </option>
                                                <option value="suspended" <?php echo $peer['status'] === 'suspended' ? 'selected' : ''; ?>>
                                                    <?php echo e(__t('admin.settings.federation_status_suspended', 'Suspended')); ?>
                                                </option>
                                            </select>
                                            <button type="submit" class="button button-secondary button-small">
                                                <?php echo e(__t('admin.settings.federation_update', 'Update')); ?>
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
    </div>
</section>
