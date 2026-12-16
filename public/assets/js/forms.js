// Queue writes so each request sees the session token rotated by the last one.
let pending = Promise.resolve();
function enqueue(operation) {
    const result = pending.then(operation);
    pending = result.catch(() => {});
    return result;
}

async function submit(url, fields) {
    const response = await fetch(url, {
        method: 'POST', body: fields, headers: {Accept: 'application/json'},
        redirect: 'error', signal: AbortSignal.timeout(60000)
    });
    const result = await response.json();
    if (result.token && result.field) {
        for (const field of document.getElementsByName(result.field)) {
            if (field.type === 'hidden') field.value = result.token;
        }
    }
    if (!response.ok) {
        const error = new Error('Form rejected');
        if (typeof result.error === 'string') error.feedback = result.error;
        throw error;
    }
    return result;
}

export function needsParts(file) {
    const picker = document.getElementById('attachment');
    return file instanceof File && picker && file.size > Number(picker.dataset.requestLimit);
}

// The server issues a receipt bound to this session. It can only be used once.
async function sendParts(file) {
    const progress = document.getElementById('attachment-progress');
    const size = Math.min(1048576, Number(document.getElementById('attachment').dataset.requestLimit));
    if (size < 65536) throw new Error('Server request limit too low');
    progress.max = file.size;
    progress.value = 0;
    progress.hidden = false;
    let receipt = '';
    try {
        for (let offset = 0; offset < file.size; offset += size) {
            const fields = new FormData(document.getElementById('document-request'));
            const end = Math.min(file.size, offset + size);
            fields.set('filename', file.name);
            fields.set('offset', offset);
            fields.set('total', file.size);
            fields.set('receipt', receipt);
            fields.set('part', file.slice(offset, end), 'part.bin');
            const result = await submit('/attachments/parts', fields);
            if (!result.receipt || result.offset !== end) throw new Error('Unconfirmed upload');
            progress.value = end;
            receipt = result.receipt;
        }
        return receipt;
    } finally {
        progress.hidden = true;
    }
}

export function stageFile(file) {
    return enqueue(() => sendParts(file));
}

export function postForm(form, extra = {}) {
    // Capture the draft now, even when a previous request is still in the queue.
    const fields = new FormData(form);
    for (const [key, value] of Object.entries(extra)) fields.set(key, value);
    return enqueue(async () => {
        const file = fields.get('attachment');
        if (needsParts(file)) {
            fields.delete('attachment');
            fields.set('upload_receipt', await sendParts(file));
        }
        const csrf = form.querySelector('input[type=hidden][name][data-token]');
        if (csrf) fields.set(csrf.name, csrf.value);
        return submit(form.getAttribute('action'), fields);
    });
}
