<section class="admin-card admin-newsletters-card">
    <div class="admin-card-header">
        <div>
            <h2><?php echo e(__t('admin.newsletters.title', 'Newsletters')); ?></h2>
            <p class="card-intro">
                <?php echo e(__t('admin.newsletters.help', 'Review newsletters on this instance and remove any that violate your policies.')); ?>
            </p>
        </div>
    </div>
    <?php require __DIR__ . '/search.php'; $newsletters = $directory['entries']; ?>
    <div class="admin-card-body">
        <?php if (empty($newsletters)): ?>
            <p class="empty-state">
                <?= e(__('admin.no_results')) ?>
            </p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="ban-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo e(__t('newsletters', 'Newsletters')); ?></th>
                            <th scope="col"><?php echo e(__t('home.sidebar.by_label', 'Owner')); ?></th>
                            <th scope="col"><?php echo e(__t('admin.newsletters.stats', 'Stats')); ?></th>
                            <th scope="col"><?php echo e(__t('admin.bans.actions', 'Actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($newsletters as $newsletter): ?>
                            <tr>
                                <td data-label="<?php echo e(__t('newsletters', 'Newsletters')); ?>">
                                    <strong><a href="/newsletters/<?= rawurlencode($newsletter['slug']) ?>"><?= e($newsletter['title']) ?></a></strong>
                                    <br><small><?php echo e($newsletter['slug']); ?></small>
                                </td>
                                <td data-label="<?php echo e(__t('home.sidebar.by_label', 'Owner')); ?>">
                                    <?php echo e($newsletter['owner_display_name'] ?? $newsletter['owner_username'] ?? ''); ?>
                                    <?php if (!empty($newsletter['owner_username'])): ?>
                                        <br><small>@<?php echo e($newsletter['owner_username']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php echo e(__t('admin.newsletters.stats', 'Stats')); ?>">
                                    <?php
                                    $subscribers = (int)($newsletter['subscribers_count'] ?? 0);
                                    $issues = (int)($newsletter['issues_count'] ?? 0);
                                    ?>
                                    <?php echo number_format($subscribers); ?> <?php echo e(__t('admin.newsletters.subscribers', 'subscribers')); ?>
                                    <br><?php echo number_format($issues); ?> <?php echo e(__t('admin.newsletters.issues', 'issues')); ?>
                                    <br><?php echo e(ucfirst((string)($newsletter['visibility'] ?? 'public'))); ?>
                                </td>
                                <td data-label="<?php echo e(__t('admin.bans.actions', 'Actions')); ?>">
                                    <details class="admin-remove">
                                        <summary><?= e(__t('newsletters_delete', 'Delete newsletter')) ?></summary>
                                        <form method="post" action="/admin/newsletters/<?= rawurlencode($newsletter['slug']) ?>/delete">
                                            <?= csrf_field() ?>
                                            <p><?= e(__t('newsletters_delete_confirm', 'Delete this newsletter? All issues and subscribers will be removed.')) ?></p>
                                            <label>
                                                <?= e(__('admin.confirm_slug', ['slug' => $newsletter['slug']])) ?>
                                                <input type="text" name="confirm_slug" autocomplete="off" autocapitalize="none" spellcheck="false" required>
                                            </label>
                                            <button type="submit" class="button button-danger button-small"><?= e(__t('newsletters_delete', 'Delete newsletter')) ?></button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php require __DIR__ . '/pagination.php'; ?>
</section>
