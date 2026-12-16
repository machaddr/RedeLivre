// Use the upstream grammars' own language names and aliases to build the picker.
import fs from 'node:fs';
import {pathToFileURL} from 'node:url';
import path from 'node:path';

const load = name => import(pathToFileURL(path.resolve(name)));
const {default: core} = await load('core.min.js');
const languages = {};
for (const file of fs.readdirSync('languages').sort()) {
    const id = file.replace('.min.js', '');
    core.registerLanguage(id, (await load('languages/' + file)).default);
    const {name, aliases = []} = core.getLanguage(id);
    languages[id] = [name || id, ...aliases];
}
for (const id of Object.keys(languages)) {
    if (!core.highlight('a = 1', {language: id}).value) throw new Error(id);
}
fs.writeFileSync('languages.json', JSON.stringify(languages, null, 2) + '\n');
fs.writeFileSync('languages.js', 'export default ' + JSON.stringify(languages) + ';\n');
console.log(Object.keys(languages).length + ' grammars verified.');
