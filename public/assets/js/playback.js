/** Keep the native element in charge of playback, including hardware media keys. */
function clock(seconds) {
    if (!Number.isFinite(seconds)) return '–:––';
    const pad = n => String(Math.floor(n)).padStart(2, '0');
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds / 60) % 60;
    return (hours ? hours + ':' + pad(minutes) : minutes) + ':' + pad(seconds % 60);
}

function label(button, on) {
    const text = on ? button.dataset.on : button.dataset.off;
    button.classList.toggle('is-on', on);
    button.title = text;
    button.setAttribute('aria-label', text);
}

export function playbackControls(media) {
    const frame = media.closest('figure');
    const panel = frame.querySelector('.audio-controls');
    const play = panel.querySelector('.audio-play');
    const mute = panel.querySelector('.audio-mute');
    const elapsed = panel.querySelector('[data-current]');
    const total = panel.querySelector('[data-duration]');
    const speed = panel.querySelector('select');
    const seek = panel.querySelector('.audio-seek input');
    const volume = panel.querySelector('.audio-volume input');
    const error = frame.querySelector('[role=status]');

    function position() {
        const duration = media.duration;
        const known = Number.isFinite(duration) && duration > 0;
        const time = media.currentTime;
        elapsed.textContent = clock(time);
        total.textContent = clock(duration);
        seek.disabled = !known;
        if (!known) return;
        seek.max = duration;
        seek.value = time;
        seek.previousElementSibling.value = time / duration;
        seek.setAttribute('aria-valuetext', clock(time) + ' / ' + clock(duration));
    }
    function sound() {
        const level = media.muted ? 0 : media.volume;
        label(mute, level === 0);
        volume.value = Math.round(level * 100);
        volume.previousElementSibling.value = level;
        volume.setAttribute('aria-valuetext', volume.value + '%');
    }
    function playback() {
        label(play, !media.paused && !media.ended);
    }
    function fallback() {
        panel.hidden = true;
        media.controls = true;
        media.hidden = false;
    }

    play.addEventListener('click', async () => {
        if (!media.paused) return media.pause();
        try {
            await media.play();
        } catch (reason) {
            if (reason.name === 'AbortError' || !frame.isConnected) return;
            fallback();
            error.hidden = false;
        }
    });
    seek.addEventListener('input', () => {
        if (Number.isFinite(media.duration)) {
            media.currentTime = Math.min(media.duration, seek.valueAsNumber);
            position();
        }
    });
    seek.addEventListener('keydown', event => {
        const direction = {ArrowLeft: -1, ArrowRight: 1}[event.key];
        if (!direction || !Number.isFinite(media.duration)) return;
        event.preventDefault();
        const step = event.shiftKey ? 10 : 1;
        media.currentTime = Math.max(0, Math.min(media.duration, media.currentTime + step * direction));
        position();
    });
    mute.addEventListener('click', () => {
        if (!media.volume) {
            media.volume = 1;
            media.muted = false;
        } else {
            media.muted = !media.muted;
        }
    });
    volume.addEventListener('input', () => {
        const value = volume.valueAsNumber / 100;
        media.volume = value;
        media.muted = value === 0;
        // Mobile browsers may reserve volume for the device's hardware buttons.
        if (Math.abs(media.volume - value) > 0.01) volume.parentElement.hidden = true;
    });
    speed.addEventListener('change', () => { media.playbackRate = Number(speed.value); });
    media.addEventListener('ratechange', () => { speed.value = String(media.playbackRate); });
    media.addEventListener('volumechange', sound);
    for (const name of ['loadedmetadata', 'durationchange', 'timeupdate', 'seeked', 'ended']) {
        media.addEventListener(name, position);
    }
    for (const name of ['play', 'pause', 'ended']) media.addEventListener(name, playback);
    function unavailable() {
        fallback();
        error.hidden = false;
    }
    media.addEventListener('error', unavailable);
    if (media.error) return unavailable();
    media.addEventListener('play', () => {
        for (const other of document.querySelectorAll('.attachment-player :is(video, audio)')) {
            if (other !== media && !other.paused) other.pause();
        }
    });
    sound();
    position();
    playback();
    media.controls = false;
    const expand = panel.querySelector('.video-fullscreen');
    if (!expand) {
        media.hidden = true;
    } else {
        const fullscreen = Boolean(document.fullscreenEnabled && frame.requestFullscreen);
        expand.hidden = !fullscreen && !media.webkitEnterFullscreen;
        label(expand, false);
        frame.addEventListener('fullscreenchange', () => label(expand, document.fullscreenElement === frame));
        expand.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement === frame) await document.exitFullscreen();
                else if (fullscreen) await frame.requestFullscreen();
                else media.webkitEnterFullscreen();
            } catch {
                if (media.webkitEnterFullscreen && media.readyState) media.webkitEnterFullscreen();
                else expand.hidden = true;
            }
        });
        media.addEventListener('click', () => { if (!media.controls) play.click(); });
    }
    panel.hidden = false;
}
