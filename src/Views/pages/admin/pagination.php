<?php if ($directory['hasNext'] || $directory['page'] > 1): ?>
    <nav class="directory-pages" aria-label="<?= e($tabs[$section]) ?>">
        <?php foreach ([-1 => 'previous', 1 => 'next'] as $delta => $label): ?>
            <?php
            $number = $directory['page'] + $delta;
            if ($number < 1 || ($delta > 0 && !$directory['hasNext'])) continue;
            $query = http_build_query(['section' => $section, 'group' => $directory['group'],
                'q' => $directory['filter'], 'p' => $number]);
            ?>
            <a class="button button-secondary" href="/admin/settings?<?= e($query) ?>"><?= e(__('admin.' . $label)) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
