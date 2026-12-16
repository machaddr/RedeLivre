<form action="/admin/settings" method="get" class="directory-search" role="search">
    <input type="hidden" name="section" value="<?= e($section) ?>">
    <?php if ($section === 'directory'): ?>
        <select name="group" aria-label="<?= e(__('admin.tab.directory')) ?>">
            <?php foreach (['members', 'spaces'] as $kind): ?>
                <option value="<?= $kind ?>" <?= $directory['group'] === $kind ? 'selected' : '' ?>><?= e(__('admin.metrics.' . $kind)) ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
    <input type="search" name="q" value="<?= e($directory['filter']) ?>" maxlength="80"
           aria-label="<?= e(__('admin.search')) ?>" placeholder="<?= e(__('admin.find.' . $section)) ?>">
    <button class="button button-secondary" type="submit"><?= e(__('admin.search')) ?></button>
</form>
