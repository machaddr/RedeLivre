import {playbackControls} from './playback.js';
import {postForm, needsParts, stageFile} from './forms.js';

document.addEventListener('contentadded', ({target}) => {
    if (target.querySelector('pre > code')) {
        import('./syntax.js').then(({highlightBlocks}) => highlightBlocks(target)).catch(() => {});
    }
});

const form = document.querySelector('#post-editor, form[data-editor]');
const body = form.querySelector('textarea[name=body]');
const destination = form.elements.space;
const folder = form.elements.folder;
const groups = new Map(Array.from(folder?.querySelectorAll('optgroup') ?? [], group => [group.dataset.space, group]));
const preview = document.getElementById('body-preview');
const rendered = preview.querySelector('.post-body');
const toggle = document.getElementById('toggle-preview');
const write = document.getElementById('toggle-write');
const tools = form.querySelector('.editor-tools');
const submitButtons = form.querySelectorAll('button[type="submit"]');
const warning = form.querySelector('.editor-warning');
const counter = document.getElementById('char-count');
const attachment = form.elements.attachment;

function showFolders() {
    const group = groups.get(destination.value);
    const selected = group?.querySelector('option:checked');
    folder.replaceChildren(folder.options[0]);
    if (group) folder.append(group);
    folder.disabled = !group;
    document.getElementById('post-folder').hidden = !group;
    folder.value = selected?.value || '';
}
if (destination && folder) {
    showFolders();
    destination.addEventListener('change', showFolders);
}
form.querySelector('[data-remove-quote]')?.addEventListener('click', event => {
    event.preventDefault();
    form.querySelector('.quoted-post-editor').remove();
    form.elements.title.focus({preventScroll: true});
});

const marks = {
    heading: ['## '], bold: ['**', '**'], italic: ['*', '*'], code: ['`', '`'],
    block: ['```\n', '\n```'], quote: ['> '], list: ['- '], number: ['1. '],
    image: ['![', '](https://)'], link: ['[', '](https://)'], line: ['\n---\n']
};

let openBlock;
function format(action) {
    if (body.readOnly || body.matches(':disabled')) return;
    if (!preview.hidden) showPreview(false);
    const start = body.selectionStart;
    const end = body.selectionEnd;
    let [prefix, suffix = ''] = marks[action === 'plainBlock' ? 'block' : action];
    const selection = body.value.slice(start, end);
    if (action === 'block' || (action === 'code' && selection.includes('\n'))) {
        if (openBlock) return openBlock();
        import('./code-block.js').then(({setupCodeBlock}) => {
            openBlock = setupCodeBlock(form, body);
            openBlock();
        }).catch(() => format('plainBlock'));
        return;
    }
    let insert = prefix + selection + suffix;
    if (['quote', 'list', 'number', 'heading'].includes(action)) {
        insert = selection.split('\n').map((line, i) =>
            (action === 'number' ? (i + 1) + '. ' : prefix) + line
        ).join('\n');
    }
    const needsNewline = ['quote', 'list', 'number', 'heading', 'plainBlock'].includes(action);
    if (needsNewline && start && body.value[start - 1] !== '\n') {
        insert = '\n' + insert;
        prefix = '\n' + prefix;
    }
    if (body.value.length + insert.length - selection.length > body.maxLength) return;
    body.setRangeText(insert, start, end);
    body.focus({preventScroll: true});
    if (selection && ['image', 'link'].includes(action)) {
        body.setSelectionRange(start + insert.length - 9, start + insert.length - 1);
    } else {
        body.setSelectionRange(start + prefix.length, start + insert.length - suffix.length);
    }
    body.dispatchEvent(new Event('input', {bubbles: true}));
}

tools.hidden = false;
for (const button of tools.querySelectorAll('[data-format]')) {
    button.addEventListener('click', () => format(button.dataset.format));
}
body.addEventListener('keydown', event => {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return;
    const action = {b: 'bold', i: 'italic', k: 'link'}[event.key.toLowerCase()];
    if (action) {
        event.preventDefault();
        format(action);
    }
});
function updateCount() {
    counter.textContent = body.value.length + ' / ' + body.maxLength;
}
body.addEventListener('input', updateCount);
updateCount();

let mediaUrl;
function previewMedia() {
    form.dispatchEvent(new CustomEvent('attachmentpreview', {detail: {preview: !preview.hidden}}));
    form.querySelectorAll('.preview-media audio, .preview-media video').forEach(player => player.pause());
    if (mediaUrl) URL.revokeObjectURL(mediaUrl);
    const review = form.querySelector('.attachment-review');
    if (!review) return;
    const clear = form.querySelector('[data-clear-media]');
    const target = preview.querySelector('.preview-media');
    review.replaceChildren();
    target.replaceChildren();
    const file = attachment?.files[0];
    review.hidden = true;
    clear.hidden = !file;
    if (!file || !attachment.validity.valid) return;
    if (attachment.dataset.formats.split(',').includes(file.name.split('.').pop().toLowerCase())) return;
    const container = preview.hidden ? review : target;
    container.hidden = false;
    const kind = {image: 'img', audio: 'audio', video: 'video'}[file.type.split('/')[0]];
    if (!kind || file.type === 'image/svg+xml') return;
    const template = form.querySelector('template[data-player="' + kind + '"]');
    const frame = template?.content.firstElementChild.cloneNode(true);
    const media = frame?.querySelector(kind) || document.createElement(kind);
    mediaUrl = URL.createObjectURL(file);
    media.src = mediaUrl;
    media.alt = file.name;
    media.controls = true;
    media.playsInline = true;
    media.setAttribute('aria-label', file.name);
    container.append(frame || media);
    if (frame) playbackControls(media);
}
function previewHeader() {
    const title = document.getElementById('preview-title');
    if (title) title.textContent = form.elements.namedItem('title').value.trim();
    if (destination) {
        const fields = [destination, folder?.value ? folder : null, form.elements.visibility];
        document.getElementById('preview-destination').textContent =
            fields.map(field => field?.selectedOptions[0]?.textContent).filter(Boolean).join(' · ');
    }
}
form.addEventListener('input', () => { if (!preview.hidden) previewHeader(); });
function showPreview(show) {
    preview.hidden = !show;
    body.hidden = show;
    toggle.setAttribute('aria-pressed', String(show));
    write.setAttribute('aria-pressed', String(!show));
    if (show) previewHeader();
    previewMedia();
    if (!show) body.focus({preventScroll: true});
}
write.addEventListener('click', () => showPreview(false));
toggle.addEventListener('click', async () => {
    if (!preview.hidden) return;
    const request = document.getElementById('preview-request');
    request.elements.body.value = body.value;
    toggle.disabled = true;
    for (const submit of submitButtons) submit.disabled = true;
    warning.hidden = true;
    try {
        const {html} = await postForm(request);
        // Use the same safe Markdown renderer as the published post.
        if (body.value !== request.elements.body.value) return;
        if (html) rendered.innerHTML = html;
        else rendered.textContent = rendered.dataset.empty;
        rendered.classList.toggle('is-empty', !html);
        if (preview.querySelector('pre > code')) {
            import('./syntax.js').then(({highlightBlocks}) => highlightBlocks(preview)).catch(() => {});
        }
        showPreview(true);
    } catch {
        warning.hidden = false;
    } finally {
        toggle.disabled = false;
        for (const submit of submitButtons) submit.disabled = body.matches(':disabled');
    }
});
body.addEventListener('invalid', () => showPreview(false));
for (const field of [body, form.elements.namedItem('title')].filter(Boolean)) {
    field.addEventListener('input', () => {
        field.setCustomValidity(field.value && !field.value.trim() ? form.dataset.required : '');
    });
}
attachment?.addEventListener('change', () => {
    const file = attachment.files[0];
    const image = file?.type.startsWith('image/') || /\.(?:png|jpe?g|gif|webp)$/i.test(file?.name || '');
    const data = attachment.dataset;
    const doc = data.formats.split(',').includes(file?.name.split('.').pop().toLowerCase());
    const limit = Number(image ? data.imageLimit : doc ? data.documentLimit : data.limit);
    const warning = image ? data.imageOversize : doc ? data.documentOversize : data.oversize;
    attachment.setCustomValidity(file?.size > limit ? warning : '');
    attachment.reportValidity();
    previewMedia();
});
attachment?.addEventListener('invalid', () => { document.getElementById('media').open = true; });
form.querySelector('[data-clear-media]')?.addEventListener('click', () => {
    attachment.value = '';
    attachment.dispatchEvent(new Event('change'));
    attachment.focus({preventScroll: true});
});

// Reply drafts carry their own attachment. Reset only the preview on a target change.
form.addEventListener('draftchange', () => {
    if (!preview.hidden) showPreview(false);
    updateCount();
    attachment?.dispatchEvent(new Event('change'));
    if (attachment) document.getElementById('media').open = Boolean(attachment.files.length);
    warning.hidden = true;
});

// New posts still use their native form submission and redirect after staging.
if (attachment && form.id === 'post-editor') {
    let uploading = false;
    form.addEventListener('submit', async event => {
        if (attachment.disabled || !needsParts(attachment.files[0])) return;
        event.preventDefault();
        if (uploading) return;
        uploading = true;
        const file = attachment.files[0];
        const receipt = document.createElement('input');
        receipt.type = 'hidden';
        receipt.name = 'upload_receipt';
        attachment.disabled = true;
        for (const button of submitButtons) button.disabled = true;
        try {
            receipt.value = await stageFile(file);
            if (attachment.files[0] !== file) return;
            form.append(receipt);
            form.requestSubmit();
        } catch {
            warning.hidden = false;
            warning.textContent = attachment.dataset.failed;
        } finally {
            receipt.remove();
            attachment.disabled = false;
            for (const button of submitButtons) button.disabled = false;
            uploading = false;
        }
    });
}
