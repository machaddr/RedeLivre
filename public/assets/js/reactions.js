import { postForm } from './forms.js';

async function updateBoost(form) {
    const error = form.closest('.boost-bar').querySelector('.boost-error');
    const button = form.querySelector('button');
    if (button.hasAttribute('aria-busy')) return;
    button.setAttribute('aria-busy', 'true');
    error.hidden = true;
    try {
        const {count, boosted} = await postForm(form);
        if (typeof boosted !== 'boolean' || !Number.isInteger(count)) throw new Error('Unconfirmed boost');
        for (const copy of document.querySelectorAll('form[data-boost]')) {
            if (copy.getAttribute('action') !== form.getAttribute('action')) continue;
            const toggle = copy.querySelector('button');
            copy.elements.namedItem('action').value = boosted ? 'remove' : 'boost';
            toggle.setAttribute('aria-pressed', String(boosted));
            toggle.querySelector('span').textContent = boosted ? toggle.dataset.undoLabel : toggle.dataset.boostLabel;
            toggle.querySelector('b').textContent = count;
            toggle.querySelector('b').hidden = !count;
        }
    } catch {
        error.hidden = false;
    } finally {
        button.removeAttribute('aria-busy');
    }
}

function render(group, {counts, selected}) {
    for (const form of group.querySelectorAll('form')) {
        const key = form.elements.reaction.value;
        const active = selected === key;
        const count = counts[key] || 0;
        const button = form.querySelector('button');
        const label = button.dataset.label;
        const value = button.querySelector('span');
        form.elements.namedItem('action').value = active ? 'remove' : 'set';
        button.setAttribute('aria-pressed', String(active));
        button.setAttribute('aria-label', label + ' (' + count + ')');
        button.title = active ? group.dataset.remove + ' · ' + label : label;
        value.hidden = !count;
        value.textContent = count || '';
    }
}

document.addEventListener('submit', async event => {
    const form = event.target;
    if (window.fetch && form.matches('form[data-boost]')) {
        event.preventDefault();
        return updateBoost(form);
    }
    const group = form.closest('.reaction-buttons');
    if (!group || !window.fetch) return;
    event.preventDefault();
    if (group.hasAttribute('aria-busy')) return;
    const error = group.parentElement.querySelector('.reaction-error');
    error.hidden = true;
    group.setAttribute('aria-busy', 'true');
    try {
        const result = await postForm(form);
        // Keep the original controls, keyboard focus and the reader's scroll position.
        for (const buttons of document.querySelectorAll('.reaction-buttons')) {
            if (buttons.querySelector('form')?.getAttribute('action') === form.getAttribute('action')) {
                render(buttons, result);
            }
        }
    } catch {
        error.hidden = false;
    } finally {
        group.removeAttribute('aria-busy');
    }
});
