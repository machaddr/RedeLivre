import { openConversation } from './chat.js';

const bell = document.querySelector('.nav-alerts');
const messages = document.querySelector('#messages[data-stream]');
const conversation = messages && openConversation(messages, () => queue('chat'));
const title = document.title;
let socket, heartbeat, reconcile, pending, nextConnect = 0, backoff = 1000;
let ready = false, paused = false, stopped = false, nextPoll = 0;
const dirty = new Set();
const health = document.querySelector('[data-health-live]');
function showTransport(key) {
    if (health) health.textContent = health.dataset[key];
}

function queue(event) {
    dirty.add(event);
    queueMicrotask(flush);
}

function connect(url, ticket) {
    if (!ticket || !window.WebSocket || paused || document.hidden || stopped) return;
    const channel = new WebSocket(new URL(url, location.href.replace(/^http/, 'ws')));
    socket = channel;
    const watchdog = delay => {
        clearTimeout(heartbeat);
        heartbeat = setTimeout(() => channel.close(), delay);
    };
    watchdog(8000);
    channel.onopen = () => channel.send(ticket);
    channel.onmessage = ({data}) => {
        if (channel !== socket) return;
        watchdog(55000);
        if (data === 'ready') {
            ready = true;
            showTransport('connected');
            backoff = 1000;
            // Cover the gap between the initial HTTP snapshot and the live subscription.
            // A real signal still refreshes immediately, including while this timer is pending.
            clearTimeout(reconcile);
            reconcile = setTimeout(() => {
                if (channel !== socket) return;
                queue('chat');
                queue('notifications');
            }, 400);
        } else if (data === 'chat' || data === 'notifications') {
            queue(data);
        }
    };
    channel.onclose = () => {
        if (channel !== socket) return;
        disconnect();
        nextConnect = Date.now() + backoff;
        nextPoll = nextConnect;
        backoff = Math.min(30000, backoff * 2);
    };
}

function disconnect() {
    clearTimeout(heartbeat);
    clearTimeout(reconcile);
    ready = false;
    showTransport('unverified');
    socket?.close();
    socket = null;
}

async function refreshPanel(path, selector, signal) {
    const panel = document.querySelector(selector);
    if (!panel) return;
    const response = await fetch(path + '?fragment=1', {
        cache: 'no-store', redirect: 'error', signal
    });
    if (!response.ok) throw new Error('Panel unavailable');
    const view = new DOMParser().parseFromString(await response.text(), 'text/html');
    const updated = view.querySelector(selector);
    if (signal.aborted || !updated || panel.isEqualNode(updated)) return;
    if (selector === '.chat-index') {
        const { updateChatIndex } = await import('./chat-index.js');
        if (!signal.aborted) updateChatIndex(panel, updated);
        return;
    }
    // Leave focused controls in place while someone is using the keyboard.
    if (panel.contains(document.activeElement)) {
        panel.addEventListener('focusout', () => queue('notifications'), {once: true});
        return;
    }
    panel.replaceWith(updated);
}

async function counts(offer, signal) {
    const response = await fetch('/notifications/counts' + (offer ? '?connect=1' : ''), {
        cache: 'no-store', signal, redirect: 'error'
    });
    if ([401, 403].includes(response.status)) {
        stopped = true;
        disconnect();
        return;
    }
    if (!response.ok) throw new Error('Counts unavailable');
    const payload = await response.json();
    if (signal.aborted) return;
    if (!ready) showTransport('fallback');
    const total = payload.counts.total;
    if (Number(bell.dataset.count) !== total) {
        bell.dataset.count = total;
        bell.setAttribute('aria-label', bell.dataset.label + ' (' + total + ')');
        bell.querySelector('b').hidden = !total;
        bell.querySelector('b').textContent = total > 99 ? '99+' : total;
    }
    document.title = total ? title + ' (' + total + ')' : title;
    if (offer) {
        nextConnect = Date.now() + 60000;
        connect(payload.url, payload.ticket);
    }
    await refreshPanel('/notifications', '.notifications', signal);
}

// Serialize refreshes. A signal received during a request schedules one more pass.
async function flush() {
    if (pending || paused || document.hidden || stopped || !navigator.onLine || !dirty.size) return;
    const batch = new AbortController();
    pending = batch;
    const timer = setTimeout(() => batch.abort(), 12000);
    const chat = dirty.delete('chat');
    const notifications = dirty.delete('notifications');
    try {
        if (chat) {
            if (conversation) await conversation(batch.signal);
            else await refreshPanel('/chats', '.chat-index', batch.signal);
        }
        if (notifications && !batch.signal.aborted) await counts(!socket && Date.now() >= nextConnect, batch.signal);
    } catch {
        if (paused || batch.signal.aborted && dirty.size) return;
        nextPoll = Date.now() + backoff;
        backoff = Math.min(30000, backoff * 2);
        disconnect();
    } finally {
        clearTimeout(timer);
        pending = null;
        if (dirty.size) queueMicrotask(flush);
    }
}

// Cancel only background reads on navigation. Sending a draft has its own lifecycle.
function pause() {
    paused = true;
    pending?.abort();
    disconnect();
}
function resume() {
    if (document.hidden || !navigator.onLine) return pause();
    paused = false;
    nextConnect = 0;
    nextPoll = 0;
    poll();
}
function poll() {
    if (paused || document.hidden || stopped || !navigator.onLine || Date.now() < nextPoll) return;
    nextPoll = Date.now() + (ready ? 45000 : conversation ? 1300 : 3000);
    queue('chat');
    queue('notifications');
}
document.addEventListener('visibilitychange', resume);
window.addEventListener('offline', pause);
window.addEventListener('online', resume);
window.addEventListener('pagehide', pause);
window.addEventListener('pageshow', event => { if (event.persisted) resume(); });
setInterval(poll, 500);
poll();
