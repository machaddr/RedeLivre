// Clip by rendered height so a link, image or fenced block is never split in the source.
let id = 0;
const observer = typeof ResizeObserver === 'function' && new ResizeObserver(entries => {
    for (const {target} of entries) measure(target);
});

function measure(body) {
    if (!body.isConnected || !body.classList.contains('is-folded')) return;
    const toggle = body.nextElementSibling;
    if (toggle?.hasAttribute('data-expand')) {
        toggle.hidden = body.scrollHeight <= body.clientHeight + 1;
    }
}

export function collapsible(container, selector) {
    const {more, less} = container.dataset;
    function install(body) {
        if (!body || body.dataset.foldReady) return;
        body.dataset.foldReady = '1';
        body.id ||= 'reading-' + (++id);
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.dataset.expand = '';
        toggle.setAttribute('aria-controls', body.id);
        body.after(toggle);

        function display(expanded) {
            body.classList.toggle('is-folded', !expanded);
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.textContent = expanded ? less : more;
            if (expanded) toggle.hidden = false;
            else measure(body);
        }
        toggle.addEventListener('click', () => {
            display(body.classList.contains('is-folded'));
            if (body.classList.contains('is-folded') && toggle.getBoundingClientRect().top < 0) {
                body.scrollIntoView({block: 'nearest'});
            }
        });
        body.addEventListener('focusin', () => { if (!toggle.hidden) display(true); });
        display(false);
        if (observer) observer.observe(body);
    }
    const refresh = () => container.querySelectorAll(selector).forEach(measure);
    container.querySelectorAll(selector).forEach(install);
    document.fonts.ready.then(refresh);
    container.addEventListener('load', refresh, true);
    if (!observer) window.addEventListener('resize', refresh);
    return {install, refresh};
}

for (const list of document.querySelectorAll('[data-posts]')) {
    collapsible(list, '.post-body-preview');
}
