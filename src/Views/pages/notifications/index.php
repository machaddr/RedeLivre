<?php
use RedeLivre\Support\Ui;

$total = (int)$counts['total'];
$canMarkRead = $total > (int)$counts['follow_requests'];
$markForm = static function (string $type, array $fields, string $label): void { ?>
    <form method="post" action="/notifications/mark-item" class="inbox-action">
        <?= csrf_field() ?>
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <?php foreach ($fields as $key => $value): ?>
            <input type="hidden" name="<?= e($key) ?>" value="<?= (int)$value ?>">
        <?php endforeach; ?>
        <button class="button button-secondary" type="submit"><?= e(__($label)) ?></button>
    </form>
<?php }; ?>
<section class="notifications">
    <header class="inbox-header">
        <h1><?= e(__('notifications.title')) ?><?php if ($total): ?> <span class="inbox-count"><?= $total ?></span><?php endif; ?></h1>
        <a href="/settings/profile?section=notifications"><?= Ui::silk('cog') ?> <?= e(__('inbox.settings')) ?></a>
        <?php if ($canMarkRead): ?>
            <form method="post" action="/notifications/mark-all-read">
                <?= csrf_field() ?>
                <button class="button button-primary" type="submit"><?= e(__('notifications.actions.mark_all_read')) ?></button>
            </form>
        <?php endif; ?>
    </header>
    <?php if (!$groups): ?>
        <div class="inbox-empty">
            <span><?= Ui::silk('email_open') ?></span>
            <h2><?= e(__('notifications.summary.caught_up')) ?></h2>
            <p><?= e(__('inbox.quiet')) ?></p>
            <a href="/" class="button button-secondary"><?= e(__('inbox.back')) ?></a>
        </div>
    <?php endif; ?>
    <?php foreach ($groups as $group): ?>
        <section class="inbox-group">
            <header>
                <h2><?= Ui::silk($group['icon']) ?><?= e($group['title']) ?></h2>
                <?php if ($group['fields']) $markForm($group['type'], $group['fields'], 'inbox.all'); ?>
            </header>
            <ul>
                <?php foreach ($group['rows'] as $row): ?>
                    <li>
                        <a class="inbox-entry" <?= $row['url'] ? 'href="' . e($row['url']) . '"' : '' ?>>
                            <strong>
                                <?php if ($row['reaction']): ?><?= Ui::reaction($row['reaction']) ?><?php endif; ?>
                                <?= e($row['title'] ?: __('inbox.missing')) ?>
                                <?php if ($row['count'] > 1): ?><span class="inbox-count"><?= $row['count'] ?></span><?php endif; ?>
                            </strong>
                            <?php if ($row['detail']): ?><span><?= e($row['detail']) ?></span><?php endif; ?>
                            <?php if ($row['snippet']): ?><span>“<?= e($row['snippet']) ?>”</span><?php endif; ?>
                            <?php if ($row['when']): ?><?= Ui::relativeTime($row['when']) ?><?php endif; ?>
                        </a>
                        <?php if ($group['type'] === 'request'): ?>
                            <div class="inbox-action">
                                <?php foreach (['accept' => 'approve', 'decline' => 'decline'] as $action => $label): ?>
                                    <form method="post" action="/follow-requests/<?= $row['id'] ?>/<?= $action ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="return_to" value="/notifications">
                                        <button class="button <?= $action === 'accept' ? 'button-primary' : 'button-secondary' ?>" type="submit"><?= e(__('notifications.actions.' . $label)) ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($row['fields']): ?>
                            <?php $markForm($group['type'], $row['fields'], 'notifications.actions.mark_read'); ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    <?php if ($canMarkRead && !empty($authUser['keep_notifications'])): ?><small><?= e(__('inbox.manual')) ?></small><?php endif; ?>
</section>
