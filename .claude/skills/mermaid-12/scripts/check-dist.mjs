#!/usr/bin/env node
/**
 * Checks a Mermaid ES build before (or after) it is vendored into CourseForge.
 *
 *   node check-dist.mjs <dir> [diagramPrefix ...]
 *
 * <dir> is either an unpacked npm tarball's `package/dist` directory or the
 * vendored `assets/vendor/mermaid` directory - both hold `mermaid.esm.min.mjs`
 * next to `chunks/mermaid.esm.min/`. Prefixes are chunk name prefixes such as
 * flowDiagram, sequenceDiagram, elk, dagre (default: a useful set).
 *
 * Reports: file count, total size, every import specifier that is not relative
 * (a bare specifier or a CDN URL would break the vendored build), files that
 * still carry a `sourceMappingURL` comment, the size of the core (entry plus its
 * static import closure) and what each named chunk adds on top of the core,
 * raw and gzipped. Read-only: it never writes anything.
 */
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const dir = process.argv[2];
if (!dir) {
  console.error('usage: node check-dist.mjs <dist-or-vendor-dir> [chunkPrefix ...]');
  process.exit(2);
}
const entry = path.join(dir, 'mermaid.esm.min.mjs');
const chunksDir = path.join(dir, 'chunks', 'mermaid.esm.min');
const prefixes = process.argv.length > 3
  ? process.argv.slice(3)
  : ['flowDiagram', 'sequenceDiagram', 'classDiagram-v2', 'stateDiagram-v2', 'erDiagram', 'mindmap-definition', 'dagre', 'elk', 'cose-bilkent', 'swimlanes', 'grid', 'render', 'katex'];

const mjs = fs.readdirSync(chunksDir).filter((n) => n.endsWith('.mjs')).sort();
const others = fs.readdirSync(chunksDir).filter((n) => !n.endsWith('.mjs'));
const files = [entry, ...mjs.map((n) => path.join(chunksDir, n))];

// static: import{..}from"./x.mjs" / import"./x.mjs"   dynamic: import("./x.mjs")
const STATIC = /(?:\}from|(?:^|[;\s])import)\s?"([^"]+)"/g;
const DYNAMIC = /import\(\s?"([^"]+)"\s?\)/g;
const specs = (file, re) => [...fs.readFileSync(file, 'utf8').matchAll(re)].map((m) => m[1]);
const resolve = (file, spec) => path.resolve(path.dirname(file), spec);

let nonRelative = 0;
for (const f of files) {
  for (const s of [...specs(f, STATIC), ...specs(f, DYNAMIC)]) {
    if (!/^\.\.?\//.test(s)) {
      nonRelative += 1;
      console.log(`NON-RELATIVE import in ${path.basename(f)}: ${s}`);
    }
  }
}
const withMaps = files.filter((f) => /sourceMappingURL=/.test(fs.readFileSync(f, 'utf8')));

const closure = (starts, exclude = new Set()) => {
  const seen = new Set();
  const stack = [...starts];
  while (stack.length) {
    const f = stack.pop();
    if (seen.has(f) || exclude.has(f)) continue;
    seen.add(f);
    for (const s of specs(f, STATIC)) if (/^\.\.?\//.test(s)) stack.push(resolve(f, s));
  }
  return seen;
};
const measure = (set) => {
  let raw = 0;
  let gz = 0;
  for (const f of set) {
    const b = fs.readFileSync(f);
    raw += b.length;
    gz += zlib.gzipSync(b, { level: 9 }).length;
  }
  return `${set.size} files, ${Math.round(raw / 1024)} KB raw, ${Math.round(gz / 1024)} KB gzip`;
};

const total = files.reduce((n, f) => n + fs.statSync(f).size, 0);
console.log(`entry + ${mjs.length} chunk files = ${files.length} files, ${total} bytes (${(total / 1048576).toFixed(2)} MB)`);
if (others.length) console.log(`also in the chunk dir (do NOT vendor): ${others.length} non-.mjs files, e.g. ${others[0]}`);
console.log(`non-relative import specifiers: ${nonRelative}`);
console.log(`files with a sourceMappingURL comment: ${withMaps.length}${withMaps.length ? ' -> strip them' : ''}`);

const version = mjs.filter((n) => n.startsWith('infoDiagram-'))
  .map((n) => (fs.readFileSync(path.join(chunksDir, n), 'utf8').match(/version:"(\d+\.\d+\.\d+)"/) || [])[1])[0];
console.log(`version string in infoDiagram chunk: ${version ?? 'not found'}`);

const core = closure([entry]);
console.log(`core (entry + static closure): ${measure(core)}`);
for (const prefix of prefixes) {
  const start = mjs.filter((n) => n.startsWith(prefix + '-')).map((n) => path.join(chunksDir, n));
  if (!start.length) { console.log(`${prefix}: no chunk`); continue; }
  console.log(`${prefix} adds: ${measure(closure(start, core))}  [${start.map((s) => path.basename(s)).join(', ')}]`);
}

// Which layout names are registered, and by which chunk they are loaded.
for (const f of files) {
  const src = fs.readFileSync(f, 'utf8');
  const names = [...src.matchAll(/\{name:"([a-z.-]+)",loader:/g)].map((m) => m[1]);
  if (names.length) console.log(`layout loaders registered in ${path.basename(f)}: ${names.join(', ')}`);
}
