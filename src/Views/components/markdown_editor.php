<?php
$bodyId = $bodyId ?? 'body';
$tools = ['bold' => 'B', 'italic' => 'I', 'heading' => 'H', 'link' => '↗', 'image' => '▧',
    'quote' => '❞', 'list' => '• ≡', 'number' => '1.', 'code' => '<>', 'block' => '{ }', 'line' => '―'];
?>
<div class="form-group editor-body">
    <label for="<?= e($bodyId) ?>"><?= e($bodyLabel ?? __('posts.create.body_label')) ?></label>
    <div class="editor-tools" hidden>
        <div role="group" aria-label="<?= e(__('editor.format')) ?>">
            <?php foreach ($tools as $actionKey => $symbol): ?>
                <button type="button" data-format="<?= $actionKey ?>" aria-label="<?= e(__('editor.' . $actionKey)) ?>" title="<?= e(__('editor.' . $actionKey)) ?>"><?= e($symbol) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="editor-modes">
            <button type="button" id="toggle-write" aria-controls="<?= e($bodyId) ?>" aria-pressed="true"><?= e(__('editor.write')) ?></button>
            <button type="button" id="toggle-preview" aria-controls="body-preview" aria-pressed="false"><?= e(__('editor.preview')) ?></button>
        </div>
    </div>
    <dialog id="code-block" aria-labelledby="block-title">
        <h2 id="block-title"><?= e(__('editor.block')) ?></h2>
        <label for="code-language"><?= e(__('editor.language')) ?></label>
        <select id="code-language" data-popular="<?= e(__('editor.popular')) ?>" data-all="<?= e(__('editor.languages')) ?>">
            <option value=""><?= e(__('editor.plain')) ?></option>
        </select>
        <label for="snippet"><?= e(__('editor.snippet')) ?></label>
        <textarea id="snippet" rows="6" spellcheck="false" dir="ltr" autocapitalize="off" autocomplete="off"></textarea>
        <div id="code-sample" data-hint="<?= e(__('editor.code_hint')) ?>">
            <strong><?= e(__('editor.preview')) ?></strong>
            <pre dir="ltr"><code></code></pre>
        </div>
        <p role="alert" hidden><?= e(__('editor.too_long')) ?></p>
        <div class="editor-actions">
            <button type="button" class="button button-secondary" data-dismiss><?= e(__('common.cancel')) ?></button>
            <button type="button" class="button button-primary" data-apply data-update="<?= e(__('editor.update_code')) ?>"><?= e(__('editor.insert_code')) ?></button>
        </div>
    </dialog>
    <textarea id="<?= e($bodyId) ?>" <?= !empty($bodyDisabled) ? 'disabled' : '' ?> name="<?= e($bodyName ?? 'body') ?>" data-mentions="<?= e(__('mentions.people')) ?>" rows="<?= (int)($rows ?? 9) ?>" <?= !empty($bodyOptional) ? '' : 'required' ?> maxlength="<?= $maxBody ?>"><?= e($text) ?></textarea>
    <article id="body-preview" hidden>
        <?php if (!isset($bodyName)): ?>
            <?php
            $author = app()->auth()->user();
            $avatarName = $author['display_name'] ?: $author['username'];
            $avatarImage = $author['profile_image_path'] ?? null;
            $avatarSize = 'small';
            $avatarClass = 'post-card-avatar';
            ?>
            <header>
                <h2 id="preview-title"></h2>
                <div class="post-card-author">
                    <?php include base_path('src/Views/components/avatar.php'); ?>
                    <div class="post-card-author-info">
                        <strong><?= e($avatarName) ?></strong>
                        <small class="post-card-author-meta" id="preview-destination"><?= e($newsletter['title'] ?? '') ?></small>
                    </div>
                </div>
            </header>
        <?php endif; ?>
        <div class="post-body" data-empty="<?= e(__('editor.empty')) ?>"></div>
        <div class="preview-media"></div>
    </article>
    <div class="editor-meta"><small><?= e(__('mentions.hint')) ?></small><span id="char-count"></span></div>
    <small class="editor-warning" role="alert" hidden><?= e(__('editor.failed')) ?></small>
</div>
