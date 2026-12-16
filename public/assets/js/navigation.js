// Native disclosure menus still open without JavaScript.
const menus = document.querySelectorAll('.site-header details, .post-manage-actions');

const copyProfile = document.querySelector('[data-copy-profile], [data-copy-url]');
if (copyProfile && navigator.clipboard?.writeText) {
    const label = copyProfile.querySelector('span');
    const original = label.textContent;
    let reset;
    copyProfile.hidden = false;
    copyProfile.addEventListener('click', async () => {
        const url = copyProfile.dataset.copyUrl
            ? new URL(copyProfile.dataset.copyUrl, location.origin).href
            : document.querySelector('.profile-identity-link').href;
        try {
            await navigator.clipboard.writeText(url);
            label.textContent = copyProfile.dataset.success;
            clearTimeout(reset);
            reset = setTimeout(() => { label.textContent = original; }, 2500);
        } catch {
            window.prompt(original, url);
        }
    });
}

for (const menu of menus) {
    menu.addEventListener('toggle', () => {
        if (!menu.open) return;
        for (const other of menus) {
            if (other !== menu) other.open = false;
        }
        menu.querySelector('input[type="search"]')?.focus();
    });
}

document.addEventListener('click', event => {
    for (const menu of menus) {
        if (!menu.contains(event.target)) menu.open = false;
    }
});

document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    for (const menu of menus) {
        if (!menu.open) continue;
        menu.open = false;
        menu.querySelector('summary').focus();
    }
});

// Keep confirmations outside the markup for strict script policies.
document.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});
