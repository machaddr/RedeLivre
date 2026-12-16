import {getLanguages, highlightBlocks} from './syntax.js';

export function setupCodeBlock(form, body) {
    const dialog = form.querySelector('#code-block');
    const select = dialog.querySelector('#code-language');
    const source = dialog.querySelector('#snippet');
    const sample = dialog.querySelector('#code-sample');
    const apply = dialog.querySelector('[data-apply]');
    const error = dialog.querySelector('[role=alert]');
    const insertLabel = apply.textContent;
    let start, end, timer;

    function addLanguages(label, items) {
        const group = document.createElement('optgroup');
        group.label = label;
        for (const [id, name] of items) group.append(new Option(name, id));
        select.append(group);
    }

    function update() {
        error.hidden = true;
        apply.disabled = !source.value.trim();
        clearTimeout(timer);
        const pre = sample.querySelector('pre');
        const code = pre.querySelector('code');
        const scroll = pre.scrollTop;
        const follow = pre.scrollHeight - pre.clientHeight - scroll < 3;
        code.dataset.hint = sample.dataset.hint;
        code.textContent = source.value;
        code.className = select.value ? 'language-' + select.value : '';
        pre.scrollTop = follow ? pre.scrollHeight : scroll;
        if (select.value && !apply.disabled) timer = setTimeout(() => highlightBlocks(sample), 120);
    }

    select.addEventListener('change', update);
    source.addEventListener('input', update);
    dialog.querySelector('[data-dismiss]').addEventListener('click', () => dialog.close());
    apply.addEventListener('click', () => {
        const fence = /^\s*`{3,}\s*$/m.test(source.value) ? '~~~' : '```';
        const before = start && body.value[start - 1] !== '\n' ? '\n' : '';
        const after = end < body.value.length && body.value[end] !== '\n' ? '\n' : '';
        const insert = before + fence + select.value + '\n' + source.value + '\n' + fence + after;
        if (body.value.length + insert.length - (end - start) > body.maxLength) {
            error.hidden = false;
            return;
        }
        body.setRangeText(insert, start, end, 'end');
        body.dispatchEvent(new Event('input', {bubbles: true}));
        dialog.close();
        body.focus({preventScroll: true});
    });

    return async function open() {
        start = body.selectionStart;
        end = body.selectionEnd;
        // Turning inline code into a block should consume both inline delimiters.
        const tick = String.fromCharCode(96);
        const inline = start > 0 && body.value[start - 1] === tick && body.value[end] === tick &&
            body.value[start - 2] !== tick && body.value[end + 1] !== tick;
        const pattern = /^(`{3}|~{3})([^\s]*)\n([\s\S]*?)\n\1[ \t]*$/gm;
        const block = Array.from(body.value.matchAll(pattern)).find(
            match => match.index <= start && end <= match.index + match[0].length
        );
        source.value = block ? block[3] : body.value.slice(start, end);
        if (block) {
            start = block.index;
            end = start + block[0].length;
        } else if (inline) {
            start--;
            end++;
        }
        apply.textContent = block ? apply.dataset.update : insertLabel;
        select.value = '';
        update();
        dialog.showModal();
        source.focus({preventScroll: true});
        const catalog = await getLanguages().catch(() => null);
        if (!dialog.open || !catalog) return;
        if (select.options.length === 1) {
            const popular = ['javascript', 'typescript', 'python', 'php', 'java', 'kotlin', 'cpp', 'csharp', 'sql', 'bash', 'xml', 'css', 'json', 'rust', 'go'];
            addLanguages(select.dataset.popular, popular.map(key => [key, catalog.names.get(key)]));
            addLanguages(select.dataset.all, [...catalog.names].sort((a, b) => a[1].localeCompare(b[1])));
        }
        if (block) select.value = catalog.resolve(block[2].toLowerCase()) ?? '';
        update();
    };
}
