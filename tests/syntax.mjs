// Run with Node.js 22.12+ from the project root.
import {readFileSync} from "node:fs";
import assert from "node:assert/strict";

const root = "public/assets/highlight/11.13.0/";
const languages = JSON.parse(readFileSync(root + "languages.json", "utf8"));
assert.equal(readFileSync(root + "languages.js", "utf8").trim(), "export default " + JSON.stringify(languages) + ";");

let web;
globalThis.self = {postMessage: value => { web = value; }};
await import("../public/assets/js/syntax-worker.js");

// Reconstruct ranges from the website's escaped span markup independently.
function fromHTML(html, source) {
    const stack = [], spans = [];
    let plain = "";
    for (const token of html.split(/(<span class="[^"]+">|<\/span>)/)) {
        if (token.startsWith("<span")) {
            const scope = token.split('"')[1].split(" ")[0].replace(/^hljs-/, "");
            const range = [plain.length, null, scope];
            if (!scope.startsWith("language-")) spans.push(range);
            stack.push(range);
        } else if (token === "</span>") {
            stack.pop()[1] = plain.length;
        } else {
            plain += token.replaceAll("&lt;", "<").replaceAll("&gt;", ">")
                .replaceAll("&quot;", '"').replaceAll("&#x27;", "'").replaceAll("&amp;", "&");
        }
    }
    assert.equal(plain, source);
    assert.equal(stack.length, 0);
    return spans.filter(([from, to]) => to > from);
}

const examples = {
    c: '#include <stdio.h>\nint main(void) { puts("Olá"); return 0; }',
    python: 'def square(n):\n    return n ** 2  # área',
    php: '<?php echo "Olá & <b>Porto</b>";',
    xml: '<style>body { color: red }</style><script>let n = 4;</script>',
    java: 'class Demo { public static void main(String[] args) {} }',
    markdown: '# Notes\n\n**Bold**\n\n<span>Olá</span>'
};
for (const id of Object.keys(languages)) {
    const text = examples[id] ?? "/* café */ if (n > 0) return '💚' + 1;\n<>&";
    const event = {data: {id, text}};
    web = null;
    await self.onmessage(event);
    assert.equal(typeof web, "string", id);
    const spans = fromHTML(web, text);
    if (examples[id]) assert.ok(spans.length, id);
}
console.log("Verified escaped markup and round trip for " + Object.keys(languages).length + " languages.");
