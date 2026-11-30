#!/usr/bin/env node
// Checks the vendored CodeMirror 6 / Lezer set of a buildless project against
// its import map. Read-only: it never writes a file.
//
//   node .claude/skills/codemirror-6/scripts/check-codemirror.mjs
//   node .claude/skills/codemirror-6/scripts/check-codemirror.mjs --overlay <dir>
//   node .claude/skills/codemirror-6/scripts/check-codemirror.mjs --root <project root>
//
// --overlay <dir>  a directory of NEW candidate files, named like the vendored
//                  ones (view.js, lezer-common.js, ...). Each one found there is
//                  checked in place of the vendored file, so a download can be
//                  verified BEFORE it is copied into assets/vendor/codemirror/.
//
// What it checks (exit code 1 if any ERROR):
//  1. every import-map entry pointing into assets/vendor/codemirror/ exists;
//  2. every bare specifier imported by those files (static import, export-from,
//     side-effect import, dynamic import with a string literal) has an entry in
//     the import map - a missing one leaves the editor blank;
//  3. every named import resolves to an export of the module it names;
//  4. every relative import inside codemirror/ (and codemirror/modes/) exists;
//  5. every MODES entry in assets/js/core/languages.js names an existing mode
//     file and export.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const args = process.argv.slice(2);
const opt = (name) => { const i = args.indexOf(name); return i >= 0 ? args[i + 1] : null; };
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(opt('--root') ?? path.join(here, '..', '..', '..', '..'));
const overlay = opt('--overlay') ? path.resolve(opt('--overlay')) : null;

let errors = 0, warnings = 0;
const err = (m) => { errors++; console.log('ERROR  ' + m); };
const warn = (m) => { warnings++; console.log('WARN   ' + m); };
const ok = (m) => console.log('ok     ' + m);

/* -- the import map ------------------------------------------------------ */
const html = fs.readFileSync(path.join(root, 'index.html'), 'utf8');
const mapMatch = html.match(/<script type="importmap">\s*(\{[\s\S]*?\})\s*<\/script>/);
if (!mapMatch) { err('no <script type="importmap"> in index.html'); process.exit(1); }
const imports = JSON.parse(mapMatch[1]).imports ?? {};
const cmDir = path.join(root, 'assets', 'vendor', 'codemirror');

/** specifier -> absolute file, for every map entry that lands in codemirror/ */
const files = new Map();
for (const [spec, target] of Object.entries(imports)) {
  const clean = String(target).split('?')[0];
  if (!/assets\/vendor\/codemirror\//.test(clean)) continue;
  const abs = path.join(root, clean);
  const cand = overlay && fs.existsSync(path.join(overlay, path.basename(abs))) ? path.join(overlay, path.basename(abs)) : abs;
  if (!fs.existsSync(cand)) { err(`${spec} -> ${clean} does not exist`); continue; }
  files.set(spec, cand);
}
ok(`${files.size} CodeMirror/Lezer specifiers in the import map` + (overlay ? ` (overlay: ${overlay})` : ''));
if (overlay) for (const f of fs.readdirSync(overlay).filter((f) => f.endsWith('.js'))) {
  if (![...files.values()].some((p) => path.basename(p) === f && p.startsWith(overlay))) warn(`overlay file ${f} matches no import-map entry (new package? add it to the map)`);
}

/* -- parsing helpers (line-anchored, so doc comments do not count) -------- */
const isBare = (s) => !/^(\.{1,2}\/|\/|[a-z]+:)/i.test(s);
function importsOf(code) {
  const out = [];
  for (const m of code.matchAll(/^\s*import\s+([\s\S]*?)\s+from\s+['"]([^'"]+)['"]/gm)) out.push({ clause: m[1], spec: m[2] });
  for (const m of code.matchAll(/^\s*import\s+['"]([^'"]+)['"]/gm)) out.push({ clause: '', spec: m[1] });
  for (const m of code.matchAll(/^\s*export\s+(\*|\{[^}]*\})\s+from\s+['"]([^'"]+)['"]/gm)) out.push({ clause: m[1], spec: m[2], reexport: true });
  const dyn = [...code.matchAll(/\bimport\(\s*['"]([^'"]+)['"]\s*\)/g)].map((m) => m[1]);
  return { stat: out, dyn };
}
function exportsOf(code) {
  const names = new Set();
  let star = false;
  for (const m of code.matchAll(/^\s*export\s*\{([^}]*)\}/gm))
    for (const p of m[1].split(',')) { const q = p.trim().split(/\s+as\s+/); if (q[0]) names.add((q[1] ?? q[0]).trim()); }
  for (const m of code.matchAll(/^\s*export\s+(?:default\s+)?(?:async\s+)?(?:function\*?|class|const|let|var)\s+([A-Za-z_$][\w$]*)/gm)) names.add(m[1]);
  if (/^\s*export\s+default\b/m.test(code)) names.add('default');
  if (/^\s*export\s+\*\s+from/m.test(code)) star = true;
  return { names, star };
}
function namesIn(clause) {
  const names = [];
  const def = clause.match(/^([A-Za-z_$][\w$]*)\s*(,|$)/);
  if (def) names.push('default');
  const br = clause.match(/\{([^}]*)\}/);
  if (br) for (const p of br[1].split(',')) { const n = p.trim().split(/\s+as\s+/)[0].trim(); if (n && n !== 'type' && !n.startsWith('type ')) names.push(n); }
  return names;
}

/* -- 2-4: specifiers, named imports, relative imports ---------------------- */
const exportCache = new Map();
const exportsFor = (abs) => { if (!exportCache.has(abs)) exportCache.set(abs, exportsOf(fs.readFileSync(abs, 'utf8'))); return exportCache.get(abs); };
const unmapped = new Map();
for (const [spec, abs] of files) {
  const code = fs.readFileSync(abs, 'utf8');
  const { stat, dyn } = importsOf(code);
  for (const d of dyn) warn(`${spec}: dynamic import('${d}') - ${isBare(d) && !imports[d] ? 'NOT in the import map, ' : ''}check it by hand`);
  for (const { clause, spec: dep } of stat) {
    if (!isBare(dep)) {
      if (!fs.existsSync(path.resolve(path.dirname(abs), dep))) err(`${spec}: relative import ${dep} does not exist`);
      continue;
    }
    if (!imports[dep]) { if (!unmapped.has(dep)) unmapped.set(dep, []); unmapped.get(dep).push(spec); continue; }
    const target = files.get(dep);
    if (!target) continue; // mapped to something outside codemirror/ (vue etc.)
    const ex = exportsFor(target);
    if (ex.star) continue;
    const missing = namesIn(clause.startsWith('*') ? '' : clause).filter((n) => !ex.names.has(n));
    if (missing.length) err(`${spec} imports { ${missing.join(', ')} } from ${dep}, which ${path.basename(target)} does not export`);
  }
}
for (const [dep, who] of unmapped) err(`bare specifier '${dep}' (imported by ${who.join(', ')}) has NO import-map entry - the editor would stay blank`);
if (!unmapped.size) ok('every bare specifier imported by the vendored files is in the import map');

/* -- modes: relative imports and the languages.js table ------------------- */
const modesDir = path.join(cmDir, 'modes');
if (fs.existsSync(modesDir)) {
  const modeFiles = fs.readdirSync(modesDir).filter((f) => f.endsWith('.js'));
  for (const f of modeFiles) {
    const { stat, dyn } = importsOf(fs.readFileSync(path.join(modesDir, f), 'utf8'));
    for (const { spec: dep } of stat) {
      if (isBare(dep)) err(`modes/${f}: bare specifier '${dep}' - modes are loaded by URL and must have none`);
      else if (!fs.existsSync(path.resolve(modesDir, dep))) err(`modes/${f}: relative import ${dep} does not exist`);
    }
    for (const d of dyn) warn(`modes/${f}: dynamic import('${d}')`);
  }
  ok(`${modeFiles.length} legacy mode files, relative imports resolve`);

  const langPath = path.join(root, 'assets', 'js', 'core', 'languages.js');
  if (fs.existsSync(langPath)) {
    const src = fs.readFileSync(langPath, 'utf8');
    const start = src.indexOf('const MODES = {');
    if (start < 0) warn('no `const MODES = {` table in core/languages.js');
    else {
      const block = src.slice(start, src.indexOf('};', start));
      const entries = [...block.matchAll(/^\s+'?([\w-]+)'?:\s*'([^']+)'/gm)];
      for (const [, id, specTxt] of entries) {
        const [file, exp = file] = specTxt.split('#');
        const p = path.join(modesDir, file + '.js');
        if (!fs.existsSync(p)) { err(`languages.js MODES.${id}: modes/${file}.js missing`); continue; }
        if (!exportsFor(p).names.has(exp)) err(`languages.js MODES.${id}: modes/${file}.js has no export '${exp}'`);
      }
      ok(`${entries.length} MODES entries in core/languages.js checked`);
    }
  }
}

console.log(`\n${errors} error(s), ${warnings} warning(s)`);
process.exit(errors ? 1 : 0);
