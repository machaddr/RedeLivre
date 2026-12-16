import { postForm } from './forms.js';

const discussion = document.getElementById('discussion');
const form = discussion.querySelector('#comment-form');
const drafts = new Map();
const failed = form?.querySelector('.comment-error').textContent;

function updateBranch(item) {
    const branch = item.querySelector(':scope > .comment-branch');
    const toggle = item.querySelector('.comment-toggle');
    if (!branch?.children.length) return;
    toggle.hidden = false;
    toggle.setAttribute('aria-expanded', String(!branch.hidden));
    toggle.querySelector('span').textContent = toggle.dataset.label + ' (' + branch.children.length + ')';
}
for (const item of discussion.querySelectorAll('.comment-item')) updateBranch(item);

function expandToHash() {
    const target = document.getElementById(location.hash.slice(1));
    if (!target?.matches('.comment-item')) return;
    let branch = target.parentElement;
    while (branch?.matches('.comment-branch')) {
        if (branch.hidden) {
            branch.hidden = false;
            updateBranch(branch.parentElement);
        }
        branch = branch.parentElement.parentElement;
    }
    target.querySelector('.comment-card').scrollIntoView({block: 'nearest'});
}
window.addEventListener('hashchange', expandToHash);

function moveForm(parent, focus = true) {
    if (!form || form.hasAttribute('aria-busy')) return;
    const field = form.elements.body;
    const target = form.elements.parent_id;
    const attachment = form.elements.attachment;
    drafts.set(target.value, {body: field.value, file: attachment.files[0]});
    const id = parent?.dataset.commentId || '';
    target.value = id;
    const draft = drafts.get(id);
    field.value = draft?.body || '';
    attachment.value = '';
    if (draft?.file) {
        const transfer = new DataTransfer();
        transfer.items.add(draft.file);
        attachment.files = transfer.files;
    }
    field.dispatchEvent(new Event('input'));
    form.dispatchEvent(new Event('draftchange'));
    const context = form.querySelector('.reply-context');
    const submit = form.querySelector('[type=submit]');
    form.querySelector('.comment-error').hidden = true;
    discussion.querySelector('.is-target')?.classList.remove('is-target');
    context.hidden = !parent;
    submit.textContent = parent ? submit.dataset.reply : submit.dataset.comment;
    if (parent) {
        const author = parent.querySelector('.comment-author');
        context.querySelector('.reply-author').href = '#' + parent.id;
        context.querySelector('.reply-author').textContent = author.textContent;
        parent.classList.add('is-target');
        parent.querySelector('.comment-card').after(form);
    } else {
        discussion.querySelector('.comment-composer').append(form);
    }
    if (focus) {
        field.focus({preventScroll: true});
        form.scrollIntoView({block: 'nearest'});
    }
}

discussion.addEventListener('click', event => {
    const toggle = event.target.closest('.comment-toggle');
    if (toggle) {
        const item = toggle.closest('.comment-item');
        const branch = item.querySelector(':scope > .comment-branch');
        branch.hidden = !branch.hidden;
        updateBranch(item);
        return;
    }
    if (!form || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const reply = event.target.closest('.comment-reply-button');
    if (reply || event.target.closest('.reply-cancel')) {
        event.preventDefault();
        const previous = form.closest('.comment-item');
        moveForm(reply?.closest('.comment-item') || null, Boolean(reply));
        if (!reply && previous) previous.querySelector('.comment-reply-button').focus();
    }
});

if (form?.elements.parent_id.value) {
    moveForm(document.getElementById('comment-' + form.elements.parent_id.value));
}
form?.addEventListener('submit', async event => {
    event.preventDefault();
    const field = form.elements.body;
    if (form.hasAttribute('aria-busy')) return;
    const parent = form.closest('.comment-item');
    const error = form.querySelector('.comment-error');
    if (!field.value.trim() && !form.elements.attachment.files.length) {
        error.hidden = false;
        error.textContent = form.dataset.required;
        return;
    }
    error.hidden = true;
    form.setAttribute('aria-busy', 'true');
    field.readOnly = true;
    try {
        const result = await postForm(form);
        const parsed = new DOMParser().parseFromString(result.html, 'text/html');
        const item = parsed.querySelector('li.comment-item');
        if (!item || item.dataset.commentId !== result.id) throw new Error('Unconfirmed comment');
        const container = parent || discussion;
        const branch = container.querySelector(':scope > .comment-branch');
        if (branch) {
            branch.hidden = false;
            branch.append(item);
        } else {
            container.append(item.parentElement);
        }
        if (parent) updateBranch(parent);
        item.dispatchEvent(new Event('contentadded', {bubbles: true}));
        discussion.querySelector(':scope > .empty-state')?.remove();
        for (const count of document.querySelectorAll('[data-comment-count]')) {
            count.textContent = Number(count.textContent) + 1;
        }
        field.value = '';
        form.elements.attachment.value = '';
        form.removeAttribute('aria-busy');
        moveForm(null, false);
        const card = item.querySelector('.comment-card');
        card.focus({preventScroll: true});
        card.scrollIntoView({block: 'nearest'});
    } catch (reason) {
        error.textContent = reason.feedback || failed;
        error.hidden = false;
    } finally {
        form.removeAttribute('aria-busy');
        field.readOnly = false;
    }
});
