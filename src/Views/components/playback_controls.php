<div class="audio-controls" dir="ltr" hidden role="group" aria-label="<?= e(__('media.' . $kind)) ?>">
    <button class="audio-play" type="button" data-on="<?= e(__('media.pause')) ?>" data-off="<?= e(__('media.play')) ?>">
        <svg aria-hidden="true" viewBox="0 0 24 24">
            <path class="audio-off" d="M6 3l15 9L6 21z"/>
            <path class="audio-on" d="M5 4h5v16H5zm9 0h5v16h-5z"/>
        </svg>
    </button>
    <div class="audio-time"><span data-current>0:00</span><span class="audio-divider"> / </span><span data-duration>–:––</span></div>
    <div class="audio-rail audio-seek">
        <progress value="0" max="1" aria-hidden="true"></progress>
        <input aria-label="<?= e(__('media.seek')) ?>" type="range" min="0" max="1" step="0.1" value="0" disabled>
    </div>
    <button class="audio-mute" type="button" data-on="<?= e(__('media.unmute')) ?>" data-off="<?= e(__('media.mute')) ?>">
        <svg aria-hidden="true" viewBox="0 0 24 24">
            <path d="M2 9h4l6-5v16l-6-5H2z"/>
            <g stroke="currentColor" fill="none" stroke-linecap="round" stroke-width="1.8">
                <path class="audio-off" d="M15.5 8a6 6 0 010 8M18 5a10 10 0 010 14"/>
                <path class="audio-on" d="M16 9l6 6m0-6l-6 6"/>
            </g>
        </svg>
    </button>
    <div class="audio-rail audio-volume">
        <progress value="1" max="1" aria-hidden="true"></progress>
        <input aria-label="<?= e(__('media.volume')) ?>" type="range" value="100" min="0" max="100">
    </div>
    <select aria-label="<?= e(__('media.speed')) ?>" title="<?= e(__('media.speed')) ?>">
        <?php foreach (['0.5', '0.75', '1', '1.25', '1.5', '1.75', '2'] as $rate): ?>
            <option value="<?= $rate ?>" <?= $rate === '1' ? 'selected' : '' ?>><?= $rate ?>×</option>
        <?php endforeach; ?>
    </select>
    <?php if ($kind === 'video'): ?>
        <button class="video-fullscreen" type="button" data-on="<?= e(__('media.exit_fullscreen')) ?>" data-off="<?= e(__('media.fullscreen')) ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <g stroke="currentColor" fill="none" stroke-width="2">
                    <path class="audio-off" d="M4 10V4h6m4 0h6v6M4 14v6h6m4 0h6v-6"/>
                    <path class="audio-on" d="M10 4v6H4m10-6v6h6M4 14h6v6m4 0v-6h6"/>
                </g>
            </svg>
        </button>
    <?php endif; ?>
</div>
