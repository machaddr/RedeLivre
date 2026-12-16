import { highlightBlocks } from './syntax.js';
import { collapsible } from './reading.js';

const index = document.querySelector('.chat-index');
if (index) {
    const {install, refresh} = collapsible(index, '.chat-list-preview .conversation-text');
    index.addEventListener('contentadded', event => {
        const preview = event.target;
        install(preview.querySelector('.conversation-text'));
        highlightBlocks(preview).then(refresh);
    });
}

function activate(row) {
    row.querySelector('.chat-list-preview').dispatchEvent(new CustomEvent('contentadded', {bubbles: true}));
}

// Unchanged messages keep their playback position, highlights and expanded state across live refreshes.
export function updateChatIndex(panel, next) {
    const list = panel.querySelector('.chat-list');
    const incoming = next.querySelector('.chat-list');
    if (!list || !incoming) {
        panel.replaceChildren(...next.childNodes);
        panel.querySelectorAll('.chat-list-item').forEach(activate);
        return;
    }
    const current = new Map(Array.from(list.children, row => [row.dataset.chatKey, row]));
    let position = 0;
    for (const item of [...incoming.children]) {
        const key = item.dataset.chatKey;
        const row = current.get(key);
        current.delete(key);
        const before = list.children[position++] || null;
        if (!row) {
            list.insertBefore(item, before);
            activate(item);
            continue;
        }
        if (before !== row) {
            if (list.moveBefore) list.moveBefore(row, before);
            else list.insertBefore(row, before);
        }
        const link = row.querySelector('.chat-card');
        const nextLink = item.querySelector('.chat-card');
        if (!link.isEqualNode(nextLink)) link.replaceChildren(...nextLink.childNodes);
        const preview = row.querySelector('.chat-list-preview');
        const replacement = item.querySelector('.chat-list-preview');
        if (preview.dataset.messageId !== replacement.dataset.messageId) {
            preview.replaceWith(replacement);
            activate(row);
        }
    }
    for (const row of current.values()) row.remove();
}
