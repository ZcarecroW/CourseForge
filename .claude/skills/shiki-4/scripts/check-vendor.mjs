#!/usr/bin/env node
/**
 * Checks the vendored Shiki in CourseForge (or a freshly assembled copy).
 *
 *   node check-vendor.mjs <shiki-dir> [<unpacked @shikijs/langs package dir>]
 *
 * <shiki-dir> holds core.js, engine-javascript.js, langs/, themes/ - normally
 * assets/vendor/shiki. The optional second argument is the `package` directory
 * of `npm pack @shikijs/langs@<v>` unpacked; the grammar file names are then
 * compared with its dist/*.mjs (minus index.mjs).
 *
 * Reports: header comments (versions), file counts, any import in a grammar or
 * theme that is not relative, any sourceMappingURL comment, and a smoke test
 * that highlights several languages with exactly the options
 * assets/js/core/highlight.js uses. Read-only.
 */
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const dir = process.argv[2];
const langsPkg = process.argv[3];
if (!dir) {
  console.error('usage: node check-vendor.mjs <shiki-dir> [<@shikijs/langs package dir>]');
  process.exit(2);
}
const read = (p) => fs.readFileSync(path.join(dir, p), 'utf8');
const firstLine = (p) => read(p).split('\n', 1)[0].slice(0, 120);

console.log(`core.js header:              ${firstLine('core.js')}`);
console.log(`engine-javascript.js header: ${firstLine('engine-javascript.js')}`);

const langs = fs.readdirSync(path.join(dir, 'langs')).filter((n) => n.endsWith('.mjs')).sort();
const themes = fs.readdirSync(path.join(dir, 'themes')).filter((n) => n.endsWith('.mjs')).sort();
const aliases = langs.filter((n) => /^export \{ default \} from '\.\/[^']+'\s*$/m.test(read(`langs/${n}`)) && read(`langs/${n}`).length < 200);
console.log(`langs: ${langs.length} files (${aliases.length} pure aliases), index.mjs present: ${langs.includes('index.mjs')}`);
console.log(`themes: ${themes.join(', ')}`);

let bad = 0;
for (const sub of ['langs', 'themes']) {
  for (const n of fs.readdirSync(path.join(dir, sub)).filter((x) => x.endsWith('.mjs'))) {
    for (const m of read(`${sub}/${n}`).matchAll(/(?:^|\n)\s*(?:import|export)[^'"\n]*?from\s*['"]([^'"]+)['"]/g)) {
      if (!/^\.\.?\//.test(m[1])) { bad += 1; console.log(`NON-RELATIVE import in ${sub}/${n}: ${m[1]}`); }
    }
  }
}
console.log(`non-relative imports in langs/themes: ${bad}`);

const withMap = ['core.js', 'engine-javascript.js', ...langs.map((n) => `langs/${n}`), ...themes.map((n) => `themes/${n}`)]
  .filter((p) => /sourceMappingURL=/.test(read(p)));
console.log(`files with a sourceMappingURL comment: ${withMap.length}${withMap.length ? ' -> ' + withMap.slice(0, 5).join(', ') : ''}`);
const proc = (read('core.js').match(/process\.env/g) || []).length;
console.log(`process.env references in core.js: ${proc} (expected: 1, guarded by typeof process)`);

if (langsPkg) {
  const want = fs.readdirSync(path.join(langsPkg, 'dist')).filter((n) => n.endsWith('.mjs') && n !== 'index.mjs').sort();
  const missing = want.filter((n) => !langs.includes(n));
  const extra = langs.filter((n) => !want.includes(n));
  console.log(`vs package: ${want.length} expected, missing ${missing.length} [${missing.slice(0, 10).join(' ')}], extra ${extra.length} [${extra.slice(0, 10).join(' ')}]`);
}

// Smoke test with the options core/highlight.js uses.
const url = (p) => pathToFileURL(path.join(dir, p)).href;
const { createHighlighterCore } = await import(url('core.js'));
const { createJavaScriptRegexEngine } = await import(url('engine-javascript.js'));
const [light, dark] = themes.includes('github-light-default.mjs')
  ? ['github-light-default', 'github-dark-default'] : themes.map((t) => t.replace(/\.mjs$/, ''));
const hl = await createHighlighterCore({
  themes: [import(url(`themes/${light}.mjs`)), import(url(`themes/${dark}.mjs`))],
  langs: [],
  engine: createJavaScriptRegexEngine({ forgiving: true }),
});
const samples = {
  javascript: 'const a = 1; // hi',
  python: 'def f(x):\n    return x * 2',
  vue: '<template><p>{{ msg }}</p></template>\n<script setup>const msg = "x"</script>',
  markdown: '# Title\n**bold** and *it*',
  php: '<?php echo "hi"; ?>',
  shellscript: 'echo "$HOME" | grep x',
};
for (const [id, code] of Object.entries(samples)) {
  if (!langs.includes(`${id}.mjs`)) { console.log(`${id}: grammar file missing`); continue; }
  const t0 = performance.now();
  await hl.loadLanguage((await import(url(`langs/${id}.mjs`))).default);
  const html = hl.codeToHtml(code, { lang: id, themes: { light, dark }, defaultColor: false, structure: 'classic' });
  const ok = html.startsWith('<pre class="shiki') && html.includes('--shiki-light:') && html.includes('--shiki-dark:');
  console.log(`${id}: ${ok ? 'ok' : 'UNEXPECTED OUTPUT'} ${Math.round(performance.now() - t0)} ms, ${html.length} chars`);
}
console.log(`loaded languages after smoke test: ${hl.getLoadedLanguages().length}`);
hl.dispose();
