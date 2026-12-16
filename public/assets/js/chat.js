import { postForm } from './forms.js';

/** Enhance the server-rendered conversation without replacing the composer. */
export function openConversation(root, invalidate) {
    const log = root.querySelector('[role="log"]');
    const status = root.querySelector('[role="status"]');
    const jump = root.querySelector('.chat-jump');
    const form = document.querySelector('.chat-message-form');
    const input = form.elements.body;
    const submit = form.querySelector('[type="submit"]');
    const error = form.querySelector('.chat-send-error');
    const failed = error.textContent;
    const attachment = form.elements.attachment;
    let after = root.dataset.after;
    let ended = false;
    let follow = false;
    let sending = false;
    let previousBlocks;

    function syncPermissions(snapshot) {
        if (!snapshot) return;
        const {blocks, blockedBy} = snapshot.dataset;
        const key = blocks + '/' + blockedBy;
        if (previousBlocks === key) return;
        previousBlocks = key;
        const outgoing = new Set(blocks.split(','));
        const incoming = new Set(blockedBy.split(','));
        const sidebar = document.querySelector('.chat-sidebar');
        for (const badge of sidebar.querySelectorAll('[data-blocked]')) badge.hidden = !outgoing.has(badge.dataset.blocked);
        for (const badge of sidebar.querySelectorAll('[data-blocked-by]')) badge.hidden = !incoming.has(badge.dataset.blockedBy);
        for (const button of sidebar.querySelectorAll('[data-member]')) {
            const action = outgoing.has(button.dataset.member) ? 'unblock' : 'block';
            button.form.elements.namedItem('action').value = action;
            button.textContent = button.dataset[action];
        }
        form.querySelector('.chat-permissions').replaceChildren(snapshot.content.cloneNode(true));
        input.disabled = form.querySelector('fieldset').disabled = Boolean(blocks || blockedBy);
        submit.disabled = ended || sending || input.disabled;
        const start = log.querySelector('.chat-start a');
        if (start) start.hidden = input.disabled;
        if (input.disabled) error.hidden = true;
    }

    const nearBottom = () => log.scrollHeight - log.clientHeight - log.scrollTop < 50;
    function scrollDown() {
        log.scrollTop = log.scrollHeight;
        jump.hidden = true;
    }
    function indicate(state) {
        status.dataset.state = state;
        status.textContent = status.dataset[state];
    }
    log.addEventListener('scroll', () => { if (nearBottom()) jump.hidden = true; });
    jump.addEventListener('click', scrollDown);
    log.querySelector('.chat-start a')?.addEventListener('click', event => {
        event.preventDefault();
        input.focus();
    });
    const anchor = /^#message-[0-9]+$/.test(location.hash)
        ? document.getElementById(location.hash.slice(1)) : null;
    if (anchor && log.contains(anchor)) {
        log.scrollTop += anchor.getBoundingClientRect().top - log.getBoundingClientRect().top;
        jump.hidden = nearBottom();
    } else {
        scrollDown();
    }

    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && !event.defaultPrevented &&
            form.querySelector('.mention-results:not([hidden])') === null && !matchMedia('(pointer: coarse)').matches) {
            event.preventDefault();
            if (!submit.disabled) form.requestSubmit();
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const draft = input.value;
        if (ended || submit.disabled || sending) return;
        const file = attachment.files[0];
        if (!draft.trim() && !file) {
            error.textContent = form.dataset.required;
            error.hidden = false;
            return;
        }
        sending = true;
        submit.disabled = true;
        error.hidden = true;
        try {
            const result = await postForm(form);
            if (!result.id) throw new Error('Unconfirmed delivery');
            if (input.value === draft) input.value = '';
            if (attachment.files[0] === file) attachment.value = '';
            form.dispatchEvent(new Event('draftchange'));
            // Only received batches advance the cursor. A concurrent reply may precede our own.
            follow = true;
            invalidate();
        } catch (reason) {
            error.textContent = reason.feedback || failed;
            error.hidden = input.disabled;
            invalidate();
        } finally {
            sending = false;
            submit.disabled = ended || input.disabled;
        }
    });

    return async function refresh(signal) {
        if (ended) return;
        try {
            const response = await fetch(root.dataset.stream + '?after=' + after, {
                cache: 'no-store', signal, redirect: 'error'
            });
            if ([401, 403, 404].includes(response.status)) {
                ended = true;
                submit.disabled = true;
                indicate('ended');
                return;
            }
            if (!response.ok) throw new Error('Chat unavailable');
            const view = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (signal.aborted) return;
            if (!view.querySelector('.chat-messages-stream')) throw new Error('Unexpected response');
            syncPermissions(view.querySelector('template[data-blocks]'));
            const messages = view.querySelectorAll('article.chat-message');
            const scroll = follow || nearBottom();
            if (messages.length) log.querySelector('.empty-state')?.remove();
            for (const message of messages) {
                log.append(message);
                message.dispatchEvent(new Event('contentadded', {bubbles: true}));
                after = message.id.slice('message-'.length);
            }
            if (scroll) scrollDown();
            else if (messages.length) jump.hidden = false;
            follow = false;
            if (messages.length === 200) invalidate();
            if (status.dataset.state !== 'live') indicate('live');
        } catch (reason) {
            if (!signal.aborted) indicate('retry');
            throw reason;
        }
    };
}
