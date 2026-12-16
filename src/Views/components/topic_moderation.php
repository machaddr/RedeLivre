<details class="topic-options">
    <summary><?= e(__('board.moderate')) ?></summary>
    <?php if ($folders): ?>
        <form method="post" action="<?= e($url) ?>/moderate">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="move_post">
            <select name="target_folder" aria-label="<?= e(__('posts.create.folder_label')) ?>">
                <option value=""><?= e(__('posts.create.folder_none')) ?></option>
                <?php foreach ($folders as $option): ?>
                    <option value="<?= e($option['slug']) ?>" <?= $option['slug'] === $topic['folder_slug'] ? 'selected' : '' ?>><?= e($option['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button button-secondary"><?= e(__('board.move')) ?></button>
        </form>
    <?php endif; ?>
    <form method="post" action="<?= e($url) ?>/moderate" data-confirm="<?= e(__('posts.actions.delete_confirm')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_post">
        <button type="submit" class="button button-danger"><?= e(__('board.delete')) ?></button>
    </form>
</details>
