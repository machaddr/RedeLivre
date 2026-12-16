import { playbackControls } from './playback.js';

import { bindPhoto } from './photo.js';

function bindPreviews(root) {
    for (const section of root.querySelectorAll('[data-media]')) {
        const button = section.querySelector('[data-read]');
        if (!button.hidden) continue;
        const label = button.querySelector('span');
        const show = label.textContent;
        let element, release;
        button.hidden = false;
        button.addEventListener('click', () => {
            if (!element) {
                element = section.querySelector('template').content.firstElementChild.cloneNode(true);
                const player = element.querySelector('audio,video');
                if (player) playbackControls(player);
                section.append(element);
                if (element.matches('.inline-photo')) release = bindPhoto(element);
            } else {
                const player = element.querySelector('audio,video');
                if (player) {
                    player.pause();
                    player.removeAttribute('src');
                    player.load();
                }
                release?.();
                release = null;
                element.remove();
                element = null;
            }
            label.textContent = element ? button.dataset.hide : show;
            button.setAttribute('aria-expanded', String(Boolean(element)));
        });
    }
}
bindPreviews(document);
document.addEventListener('contentadded', event => bindPreviews(event.target));
