<?php use RedeLivre\Support\Ui; ?>
<section class="board">
    <header class="board-bar"><h2><?= Ui::silk('folder') ?><?= e(__('board.folders')) ?> · <?= count($folders) ?></h2></header>
    <p class="manager-note"><?= e(__('manage.folder_help')) ?></p>
    <?php foreach ([...$folders, []] as $entry): ?>
        <?php
        $id = (int)($entry['id'] ?? 0);
        $url = $path . '/folders' . ($id ? '/' . $id : '');
        ?>
        <details class="manager-row" <?= $id ? '' : 'open' ?>>
            <summary>
                <?= e($id ? $entry['name'] : __('manage.folder_add')) ?>
                <?php if ($id): ?>
                    <small><?= e(__('board.threads')) ?> · <?= (int)($folderCounts[$id]['topics'] ?? 0) ?></small>
                <?php endif; ?>
            </summary>
            <form class="form manager-form" method="post" action="<?= e($url . ($id ? '/update' : '')) ?>">
                <?= csrf_field() ?>
                <div class="manager-fields">
                    <label class="form-group"><?= e(__('manage.folder_name')) ?>
                        <input type="text" name="name" maxlength="150" value="<?= e($entry['name'] ?? '') ?>" required>
                    </label>
                    <label class="form-group"><?= e(__('manage.folder_rank')) ?>
                        <input type="number" name="sort_order" min="0" max="2147483647" value="<?= e((string)($entry['sort_order'] ?? '')) ?>" placeholder="10">
                    </label>
                </div>
                <label class="form-group"><?= e(__('manage.folder_about')) ?>
                    <input type="text" name="description" maxlength="255" value="<?= e($entry['description'] ?? '') ?>">
                </label>
                <button class="button button-primary"><?= e(__($id ? 'editor.save' : 'manage.folder_create')) ?></button>
            </form>
            <?php if ($id): ?>
                <details class="manager-danger">
                    <summary><?= e(__('manage.folder_delete')) ?></summary>
                    <form class="form manager-form" method="post" action="<?= e($url) ?>/delete">
                        <?= csrf_field() ?>
                        <p><?= e(__('manage.folder_hint')) ?></p>
                        <label class="form-group"><?= e(__('manage.confirm', ['slug' => $entry['slug']])) ?>
                            <input name="confirm_folder" autocomplete="off" required>
                        </label>
                        <button class="button button-danger"><?= e(__('manage.folder_delete')) ?></button>
                    </form>
                </details>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
</section>
