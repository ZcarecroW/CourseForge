// Renders Markdown through CourseForge's real assets/js/core/markdown.js with two
// different marked builds and prints every difference. DOMPurify is replaced by
// a pass-through stub, so this compares marked's output only.
//
//   node compare-builds.mjs <core/markdown.js> <old marked.esm.js> <new marked.esm.js> <scratch dir> [file.md ...]
//
// Keep the downloaded marked files in their own directory and the scratch dir
// outside the project; nothing is written anywhere else.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const [, , projectFile, oldMarked, newMarked, scratch, ...files] = process.argv;
if (!projectFile || !oldMarked || !newMarked || !scratch) {
  console.error('usage: node compare-builds.mjs <core/markdown.js> <old marked> <new marked> <scratch dir> [file.md ...]');
  process.exit(2);
}
mkdirSync(scratch, { recursive: true });
const stub = resolve(scratch, 'purify-stub.mjs');
writeFileSync(stub, 'export default { addHook() {}, sanitize: (html) => html };\n');

const source = readFileSync(projectFile, 'utf8');
async function load(markedPath, tag) {
  const code = source
    .replace("from 'marked'", `from '${pathToFileURL(resolve(markedPath)).href}'`)
    .replace("from 'dompurify'", `from '${pathToFileURL(stub).href}'`)
    // The app's own modules use the `@/` import-map prefix (assets/js/), e.g.
    // `@/core/tables.js` since 5.5.2; point them at the real files.
    .replace(/from '@\/([^']+)'/g, (_, path) =>
      `from '${pathToFileURL(resolve(projectFile, '../..', path)).href}'`);
  const file = resolve(scratch, `markdown-${tag}.mjs`);
  writeFileSync(file, code);
  return import(pathToFileURL(file).href);
}
const a = await load(oldMarked, 'old');
const b = await load(newMarked, 'new');

// String.raw keeps the backslashes of \( ... \) intact.
const samples = {
  fenceTrailingBlankLines: '```js\nconst a = 1;\n\n\n```\n\nafter',
  fenceClosedWithTrailingTab: '```js\ncode\n```\t\n\nafter',
  listThenIndentedCode: '- item para\n\n      indented code\n\nnext',
  taskList: '- [ ] todo\n- [x] done',
  blockquoteTab: '>\tcode-ish tab\n> line',
  mathBlock: 'Text\n$$\nx_i < y\n$$\nMore $5 and $6',
  mathInline: String.raw`Inline \(a_b < c\) end`,
  mermaid: '```mermaid\ngraph TD; A-->B\n```',
  imageAltEntities: '![a &amp; b &copy;](x.png)',
  table: '| a | b |\n|---|---|\n| 1 | 2 |\n\npara',
  linkReferenceDefinition: '[x]: http://example.com\n\n[x]\n',
  htmlBlockWithTab: '<div\tclass="x">\nhi\n</div>',
  lineAnchors: '# H1\n\npara one\nline two\n\n\n## H2\n\n- a\n- b\n\n> quote\n\n---\n',
};
for (const f of files) samples[f] = readFileSync(f, 'utf8');

let differing = 0;
for (const [name, md] of Object.entries(samples)) {
  const before = a.renderMarkdown(md);
  const after = b.renderMarkdown(md);
  if (before === after) continue;
  differing += 1;
  let i = 0;
  while (i < before.length && before[i] === after[i]) i += 1;
  const from = Math.max(0, i - 120);
  console.log(`DIFF ${name} at ${i}`);
  console.log(`  old: ${JSON.stringify(before.slice(from, i + 200))}`);
  console.log(`  new: ${JSON.stringify(after.slice(from, i + 200))}`);
}
console.log(`${Object.keys(samples).length} inputs, ${differing} differ`);
