// Only send the handle prefix, never the draft.
for (const field of document.querySelectorAll('textarea[data-mentions]')) {
    const list = document.createElement('div');
    list.className = 'mention-results';
    list.id = field.id + '-matches';
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', field.dataset.mentions);
    field.setAttribute('aria-autocomplete', 'list');
    field.setAttribute('aria-controls', list.id);
    field.after(list);

    let active = -1;
    let timer, request;
    let start, end;

    function clear() {
        clearTimeout(timer);
        request?.abort();
        active = -1;
        list.hidden = true;
        list.replaceChildren();
        field.removeAttribute('aria-activedescendant');
    }
    function highlight(index) {
        const choices = list.children;
        if (!choices.length) return;
        choices[active]?.setAttribute('aria-selected', 'false');
        active = (index + choices.length) % choices.length;
        const item = choices[active];
        item.setAttribute('aria-selected', 'true');
        field.setAttribute('aria-activedescendant', item.id);
        item.scrollIntoView({block: 'nearest'});
    }
    function choose(username) {
        const gap = /^\s|^[.,!?;:]/.test(field.value.slice(end)) ? '' : ' ';
        field.setRangeText('@' + username + gap, start, end, 'end');
        clear();
        field.focus({preventScroll: true});
        field.dispatchEvent(new Event('input', {bubbles: true}));
        clear();
    }
    function option(profile, index) {
        const row = document.createElement('div');
        row.setAttribute('role', 'option');
        row.id = list.id + '-' + index;
        row.dataset.username = profile.username;
        row.setAttribute('aria-selected', 'false');
        const avatar = document.createElement('span');
        avatar.className = 'avatar avatar--small';
        avatar.setAttribute('aria-hidden', 'true');
        if (/^(uploads|assets)\/[a-zA-Z0-9._/-]+$/.test(profile.profile_image_path)) {
            const img = document.createElement('img');
            img.src = '/' + profile.profile_image_path;
            img.alt = '';
            avatar.append(img);
        } else {
            avatar.textContent = profile.username[0];
        }
        const label = document.createElement('strong');
        label.textContent = profile.display_name || profile.username;
        const handle = document.createElement('span');
        handle.textContent = '@' + profile.username;
        row.append(avatar, label, handle);
        row.addEventListener('mousedown', event => event.preventDefault());
        row.addEventListener('click', () => choose(profile.username));
        return row;
    }
    function suggest(event) {
        clear();
        if (event.isComposing || field.selectionStart !== field.selectionEnd) return;
        end = field.selectionStart;
        const before = field.value.slice(0, end);
        const match = /(?:^|[\s([{'"])@([a-z0-9_]{1,30})$/i.exec(before);
        if (!match || /^[a-z0-9_@]/i.test(field.value.slice(end))) return;
        const prefix = match[1];
        start = end - prefix.length - 1;
        timer = setTimeout(async () => {
            const controller = new AbortController();
            request = controller;
            try {
                const response = await fetch('/search/mentions?q=' + encodeURIComponent(prefix), {
                    signal: controller.signal, cache: 'no-store', redirect: 'error'
                });
                if (!response.ok) return;
                const {profiles} = await response.json();
                if (controller.signal.aborted || document.activeElement !== field || !profiles.length) return;
                list.replaceChildren(...profiles.map(option));
                list.hidden = false;
                highlight(0);
            } catch {
                // A failed lookup must leave the ordinary text field usable.
            }
        }, 190);
    }

    field.addEventListener('input', suggest);
    field.addEventListener('click', suggest);
    field.addEventListener('blur', () => setTimeout(() => {
        if (document.activeElement !== field) clear();
    }, 140));
    field.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (['Escape', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'Tab'].includes(event.key)) return clear();
        if (list.hidden || !['ArrowUp', 'ArrowDown', 'Enter'].includes(event.key)) return;
        event.preventDefault();
        if (event.key === 'Enter') choose(list.children[active].dataset.username);
        else highlight(active + (event.key === 'ArrowDown' ? 1 : -1));
    });
}
