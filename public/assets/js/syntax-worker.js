import core from '../highlight/11.13.0/core.min.js';
import {embeddedLanguages} from './syntax-grammars.js';

async function register(id) {
    if (!/^[a-z0-9_-]+$/.test(id)) throw new Error('Unsupported grammar');
    if (!core.getLanguage(id)) {
        const {default: grammar} = await import('../highlight/11.13.0/languages/' + id + '.min.js');
        core.registerLanguage(id, grammar);
    }
}

self.onmessage = async ({data: {id, text}}) => {
    try {
        for (const language of embeddedLanguages[id] || []) await register(language);
        await register(id);
        const {value} = core.highlight(text, {language: id, ignoreIllegals: true});
        self.postMessage(value);
    } catch {
        self.postMessage(null);
    }
};
