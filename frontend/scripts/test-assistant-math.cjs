const fs = require('node:fs');
const path = require('node:path');
const Module = require('node:module');
const assert = require('node:assert/strict');
const ts = require('typescript');
const React = require('react');
const { renderToStaticMarkup } = require('react-dom/server');

const filename = path.resolve('src/components/ai/AssistantMarkdown.tsx');
const compiled = ts.transpileModule(fs.readFileSync(filename, 'utf8'), {
  compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.CommonJS, esModuleInterop: true },
}).outputText;
require.extensions['.css'] = (module) => { module.exports = { formula: 'formula', equation: 'equation', sources: 'sources' }; };
const component = new Module(filename, module);
component.filename = filename;
component.paths = Module._nodeModulePaths(path.dirname(filename));
component._compile(compiled, filename);
const render = (content) => renderToStaticMarkup(React.createElement(component.exports.default, {
  content, citations: [{ number: 1, filename: 'paper.pdf', excerpt: 'Equation 17' }],
}));

const html = render(String.raw`Công thức:
\[
\hat{G}_t = \widehat{\Delta x}_t + x_{t-1}
\]
[1]
Biến \(x_{t-1}\) là giá trị trước đó.`);
assert.match(html, /katex-display/);
assert.match(html, /class="sources"><span class="citationAnchor"/);
assert.match(html, /Equation 17/);
assert.match(html, /Nguồn 1: paper.pdf/);
assert.equal((html.match(/class="katex"/g) || []).length, 2);
assert.match(render('$$x^2$$ [1]'), /katex-display/);
assert.match(render(String.raw`\[\frac{\]`), /katex-error/);
assert.doesNotMatch(render('```\n\\[x\\]\n```'), /class="katex"/);
assert.doesNotMatch(render(String.raw`\[\href{javascript:alert(1)}{click}\]`), /href="javascript:/);
assert.doesNotMatch(render('<img src=x onerror=alert(1)>'), /<img/);
assert.match(render(String.raw`\[unfinished`), /unfinished/);
assert.match(render('1. Formula\n\\[x\\]\n[1]\n2. Data\n3. Limits'), /<ol start="2">/);
if (process.argv[2]) fs.writeFileSync(process.argv[2], html);
console.log('Math rendering, citations, malformed input, code fences and untrusted input: PASS');
