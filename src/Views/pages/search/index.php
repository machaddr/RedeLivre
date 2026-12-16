<?php
use RedeLivre\Support\Markdown;
use RedeLivre\Support\Ui;

$sections = [
    'all' => __('search.all'), 'users' => __('search.people'), 'spaces' => __('nav.spaces'),
    'newsletters' => __('nav.newsletters'), 'posts' => __('search.posts'),
];
$icons = ['users' => 'group', 'spaces' => 'folder', 'newsletters' => 'email', 'posts' => 'comments'];
$searchUrl = static fn(string $category) => '/search?' . http_build_query(['q' => $query, 'type' => $category]);
$groups = array_filter($results);
?>
<section class="finder">
    <form method="get" action="/search" role="search" class="finder-form">
        <h1><label for="search-q"><?= e(__('nav.search_label')) ?></label></h1>
        <?php if ($type !== 'all'): ?>
            <input type="hidden" name="type" value="<?= e($type) ?>">
        <?php endif; ?>
        <input type="search" id="search-q" name="q" value="<?= e($query) ?>" maxlength="120"
               placeholder="<?= e(__('search.placeholder')) ?>" dir="auto" required>
        <button type="submit" class="button button-primary">
            <?= Ui::icon('magnifying-glass') ?><span><?= e(__('nav.search_submit')) ?></span>
        </button>
    </form>
    <nav class="finder-tabs" aria-label="<?= e(__('nav.search_label')) ?>">
        <?php foreach ($sections as $key => $label): ?>
            <a href="<?= e($searchUrl($key)) ?>" <?= $type === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$groups): ?>
        <div class="finder-empty">
            <?php if ($query !== ''): ?>
                <h2><?= e(__('search.none', ['query' => $query])) ?></h2>
            <?php endif; ?>
            <p><?= e(__('search.hint')) ?></p>
            <?php if ($type !== 'all' && $query !== ''): ?>
                <a href="<?= e($searchUrl('all')) ?>"><?= e(__('search.broaden')) ?> <?= Ui::icon('arrow-right') ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($groups as $kind => $rows): ?>
        <?php $more = $type === 'all' && count($rows) > 5; ?>
        <section class="finder-group">
            <header>
                <h2><?= Ui::silk($icons[$kind]) ?><?= e($sections[$kind]) ?></h2>
                <?php if ($more): ?>
                    <a href="<?= e($searchUrl($kind)) ?>"><?= e(__('search.more')) ?> <?= Ui::icon('arrow-right') ?></a>
                <?php endif; ?>
            </header>
            <ul>
            <?php foreach ($more ? array_slice($rows, 0, 5) : $rows as $item): ?>
                <?php
                [$ref, $name, $meta, $summary, $picture] = match ($kind) {
                    'users' => [
                        $item['username'], $item['display_name'], '@' . $item['username'] . ' · ' . $item['federation_node_id'],
                        $item['bio'], $item['profile_image_path'],
                    ],
                    'spaces' => [
                        $item['slug'], $item['name'], '/' . $item['slug'] . ' · ' . __('search.followers') . ' ' . (int)$item['followers_count'],
                        $item['description'], $item['image_path'],
                    ],
                    'newsletters' => [
                        $item['slug'], $item['title'], '@' . $item['owner_username'] . ' · ' . __('search.issues') . ' ' . (int)$item['issues_count'],
                        $item['description'], $item['cover_image_path'] ?? null,
                    ],
                    'posts' => [
                        $item['public_id'], $item['title'], implode(' · ', array_filter([
                            '@' . $item['username'], $item['space_name'], __('search.replies') . ' ' . (int)$item['comments_count'],
                        ])), $item['body'], $item['profile_image_path'],
                    ],
                };
                $intro = Markdown::summary((string)$summary, 180);
                ?>
                <li>
                    <a href="/<?= e($kind) ?>/<?= rawurlencode((string)$ref) ?>" class="finder-row">
                        <?= $this->component('avatar', ['avatarName' => $kind === 'posts' ? $item['display_name'] : $name,
                            'avatarImage' => $picture, 'avatarAlt' => '', 'avatarSize' => 'medium']) ?>
                        <span class="finder-copy">
                            <strong dir="auto"><?= e($name) ?></strong>
                            <small><?= e($meta) ?><?php if ($kind === 'posts'): ?> · <?= Ui::relativeTime($item['published_at']) ?><?php endif; ?></small>
                            <?php if ($intro !== ''): ?><span dir="auto"><?= e($intro) ?></span><?php endif; ?>
                        </span>
                        <?= Ui::icon('arrow-right') ?>
                    </a>
                </li>
            <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</section>
