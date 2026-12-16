import {postForm} from './forms.js';

const template = document.getElementById('document-reader');
const assetRoot = '/assets/pdfjs/6.5.438/';

function officeImage(block, images) {
    const picture = document.createElement('img');
    picture.src = images[block.image];
    picture.alt = block.alt || '';
    picture.decoding = 'async';
    if (block.width) picture.width = block.width;
    return picture;
}

function officePage(blocks, images, hint) {
    const paper = document.createElement('article');
    for (const block of blocks) {
        if (block.image !== undefined) {
            paper.append(officeImage(block, images));
        } else if (block.table) {
            const table = document.createElement('table');
            for (const row of block.table) {
                const tr = table.insertRow();
                for (const cell of row) {
                    const td = tr.insertCell();
                    td.textContent = cell.text ?? cell;
                    for (const picture of cell.images || []) td.append(officeImage(picture, images));
                }
            }
            paper.append(table);
        } else if (block.text) {
            const line = document.createElement(block.heading ? 'h3' : 'p');
            line.textContent = block.text;
            paper.append(line);
        }
    }
    if (!paper.textContent.trim() && !paper.querySelector('img')) paper.textContent = hint;
    return paper;
}

async function pdfPage(pdf, number, width, zoom) {
    const page = await pdf.getPage(number);
    const natural = page.getViewport({scale: 1});
    const scale = Math.min(zoom * width / natural.width, 2400 / Math.max(natural.width, natural.height));
    const viewport = page.getViewport({scale});
    const ratio = Math.min(window.devicePixelRatio || 1, 2, 3000 / Math.max(viewport.width, viewport.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(viewport.width * ratio);
    canvas.height = Math.ceil(viewport.height * ratio);
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', number + ' / ' + pdf.numPages);
    await page.render({
        canvas, canvasContext: canvas.getContext('2d'), viewport,
        transform: [ratio, 0, 0, ratio, 0, 0]
    }).promise;
    page.cleanup();
    return canvas;
}

// Render one page at a time. An open PDF owns a worker until the reader closes.
function createReader(container, type, url, file) {
    const reader = template.content.firstElementChild.cloneNode(true);
    container.append(reader);
    const status = reader.querySelector('[role=status]');
    const pane = reader.querySelector('.file-window');
    const prev = reader.querySelector('[data-prev]');
    const next = reader.querySelector('[data-next]');
    const less = reader.querySelector('[data-less]');
    const more = reader.querySelector('[data-more]');
    const expand = reader.querySelector('[data-expand]');
    const size = [0.8, 1, 1.25, 1.5, 2];
    let task, pdf, pages, images, total, busy, closed, limited, position = 1, level = 1;
    const stop = new AbortController();
    const label = expand.getAttribute('aria-label');
    expand.hidden = !reader.requestFullscreen;
    expand.addEventListener('click', () => {
        if (document.fullscreenElement === reader) document.exitFullscreen();
        else reader.requestFullscreen().catch(() => { expand.hidden = true; });
    });
    reader.addEventListener('fullscreenchange', () => {
        expand.setAttribute('aria-label', document.fullscreenElement ? expand.dataset.restore : label);
    });
    function fail() {
        if (closed) return;
        status.hidden = false;
        status.textContent = reader.dataset.error;
        pane.hidden = true;
        reader.querySelector('.file-tools').hidden = true;
    }

    async function show(page, zoom) {
        if (busy || closed || !total || page < 1 || page > total || !size[zoom]) return;
        busy = true;
        reader.setAttribute('aria-busy', 'true');
        try {
            const paper = pdf ? await pdfPage(pdf, page, Math.max(900, pane.clientWidth), size[zoom])
                : officePage(pages[page - 1], images, reader.dataset.blank);
            if (closed) return;
            position = page;
            level = zoom;
            pane.dataset.level = level;
            pane.replaceChildren(paper);
            pane.scrollTo(0, 0);
            prev.disabled = page === 1;
            next.disabled = page === total;
            less.disabled = level === 0;
            more.disabled = level === size.length - 1;
            reader.querySelector('output').value = page + ' / ' + total;
            status.hidden = !limited;
            if (limited) status.textContent = reader.dataset.limited;
        } catch { fail(); }
        finally {
            busy = false;
            reader.removeAttribute('aria-busy');
        }
    }

    prev.addEventListener('click', () => show(position - 1, level));
    next.addEventListener('click', () => show(position + 1, level));
    less.addEventListener('click', () => show(position, level - 1));
    more.addEventListener('click', () => show(position, level + 1));
    async function load() {
        if (type === 'pdf') {
            const library = await import(assetRoot + 'pdf.min.js');
            if (closed) return;
            library.GlobalWorkerOptions.workerSrc = assetRoot + 'pdf.worker.min.js';
            const source = file ? {data: await file.arrayBuffer()} : {url};
            if (closed) return;
            task = library.getDocument({
                ...source, isEvalSupported: false, useWasm: false, enableXfa: false,
                cMapUrl: assetRoot + 'cmaps/', cMapPacked: true,
                standardFontDataUrl: assetRoot + 'standard_fonts/', maxImageSize: 16000000,
                disableStream: true, disableRange: true
            });
            pdf = await task.promise;
            total = pdf.numPages;
        } else {
            const result = file ? await postForm(document.getElementById('document-request'), {attachment: file})
                : await fetch(url + '?preview=1', {signal: stop.signal}).then(response => response.json());
            pages = result.pages;
            images = result.images;
            limited = result.limited;
            total = pages.length;
        }
        if (!total) throw new Error('Empty document');
        await show(1, 1);
    }
    load().catch(fail);
    return () => {
        closed = true;
        stop.abort();
        task?.destroy();
        reader.remove();
    };
}

function bindPreviews(root) {
    for (const section of root.querySelectorAll('.post-document[data-type]')) {
        const button = section.querySelector('[data-read]');
        if (!button.hidden) continue;
        const label = button.querySelector('span');
        const show = label.textContent;
        let close;
        button.hidden = false;
        button.addEventListener('click', () => {
            if (close) { close(); close = null; }
            else close = createReader(section, section.dataset.type, section.querySelector('a').href);
            label.textContent = close ? button.dataset.hide : show;
            button.setAttribute('aria-expanded', String(Boolean(close)));
        });
    }
}
bindPreviews(document);
document.addEventListener('contentadded', event => bindPreviews(event.target));

const editor = document.querySelector('#post-editor, form[data-editor]');
const attachment = editor?.elements.attachment;
if (attachment) {
    let current, close;
    const container = document.createElement('div');
    const types = attachment.dataset.formats.split(',');
    editor.addEventListener('attachmentpreview', event => {
        const file = attachment.files[0];
        if (current !== file) {
            close?.();
            current = file;
            const type = file?.name.split('.').pop().toLowerCase();
            if (!types.includes(type) || !attachment.validity.valid) return;
            document.getElementById('attachment-document').append(container);
            close = createReader(container, type, null, file);
        }
        if (file) document.getElementById(event.detail.preview ? 'preview-document' : 'attachment-document').append(container);
    });
}
