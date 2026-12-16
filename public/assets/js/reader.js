const panel = document.querySelector('.reader-tools');
const article = document.querySelector('.letter-paper .post-body');
const status = panel.querySelector('[role=status]');
const sizes = panel.querySelectorAll('[data-size]');
const copy = panel.querySelector('[data-copy]');
const initial = parseFloat(getComputedStyle(article).fontSize);
let step = 0;
panel.hidden = false;
for (const button of sizes) {
    button.addEventListener('click', () => {
        step = Math.min(4, Math.max(-2, step + Number(button.dataset.size)));
        article.style.fontSize = step ? (initial + 2 * step) + 'px' : '';
        sizes[0].disabled = step === -2;
        sizes[1].disabled = step === 4;
    });
}
panel.querySelector('[data-print]').addEventListener('click', () => window.print());
copy?.addEventListener('click', async () => {
    const link = location.origin + location.pathname;
    try {
        await navigator.clipboard.writeText(link);
        status.textContent = copy.dataset.done;
        setTimeout(() => { status.textContent = ''; }, 2500);
    } catch {
        // A selectable address works on instances where clipboard access is unavailable.
        const input = document.createElement('input');
        input.readOnly = true;
        input.value = link;
        input.setAttribute('aria-label', copy.textContent);
        status.replaceChildren(input);
        input.select();
    }
});
