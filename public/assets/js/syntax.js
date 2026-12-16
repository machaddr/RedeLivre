import languages from '../highlight/11.13.0/languages.js';

// The module graph loads the language index before this script executes.
// Navigation can cancel the whole page without leaving a late fetch behind.
let catalog;
export async function getLanguages() {
    if (catalog) return catalog;
    const names = new Map(), aliases = new Map();
    for (const [id, [label, ...shortcuts]] of Object.entries(languages)) {
        names.set(id, label);
        for (const alias of shortcuts) aliases.set(alias.toLowerCase(), id);
    }
    catalog = {names, resolve: key => names.has(key) ? key : aliases.get(key)};
    return catalog;
}

// One worker per page. Bound work for long snippets or an unusually expensive grammar.
let worker, deadline, running = false, suspended = false;
const pending = new Map();
function processNext() {
    if (suspended || running || !pending.size) return;
    const [element, job] = pending.entries().next().value;
    pending.delete(element);
    if (!element.isConnected || element.textContent !== job.text) return processNext();
    running = true;
    function done(markup) {
        clearTimeout(deadline);
        if (!markup) {
            worker?.terminate();
            worker = null;
        } else if (element.textContent === job.text && element.className === job.className && !pending.has(element)) {
            // Highlight.js returns escaped source with span elements for tokens.
            element.innerHTML = markup;
        }
        running = false;
        processNext();
    }
    deadline = setTimeout(() => done(null), 3000);
    try {
        worker ??= new Worker(new URL('./syntax-worker.js', import.meta.url), {type: 'module'});
        worker.onmessage = event => done(event.data);
        worker.onerror = () => {
            pending.clear();
            done(null);
        };
        worker.postMessage(job);
    } catch { done(null); }
}

export function highlightBlocks(container) {
    return highlight(container.querySelectorAll('pre > code[class*="language-"]'));
}

async function highlight(blocks) {
    if (!blocks.length) return;
    const languages = await getLanguages().catch(() => null);
    if (!languages) return;
    for (const block of blocks) {
        const key = block.className.match(/\blanguage-([^\s]+)/)?.[1]?.toLowerCase();
        if (!key || !block.isConnected) continue;
        const id = languages.resolve(key);
        if (!id || !block.textContent || block.textContent.length > 50000) continue;
        block.parentElement.dataset.language = languages.names.get(id);
        pending.set(block, {id, text: block.textContent, className: block.className});
    }
    processNext();
}

// Listen for lifecycle changes even on pages that only use the live editor.
window.addEventListener('pagehide', () => {
    suspended = true;
    clearTimeout(deadline);
    pending.clear();
    worker?.terminate();
    worker = null;
    running = false;
});
window.addEventListener('pageshow', () => { suspended = false; });

// Highlight server-rendered snippets near the viewport. The browser manages
// visibility, so no delayed network work fires on the page being left.
if (Array.from(document.scripts).some(script => script.src === import.meta.url)) {
    const observer = new IntersectionObserver(entries => {
        if (suspended) return;
        const blocks = [];
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            observer.unobserve(entry.target);
            blocks.push(entry.target);
        }
        if (blocks.length) highlight(blocks);
    }, {rootMargin: '240px 0px'});
    const watch = () => {
        for (const block of document.querySelectorAll('main pre > code[class*="language-"]')) {
            if (!block.querySelector('span')) observer.observe(block);
        }
    };
    window.addEventListener('pagehide', () => observer.disconnect());
    window.addEventListener('pageshow', event => { if (event.persisted) watch(); });
    watch();
}
