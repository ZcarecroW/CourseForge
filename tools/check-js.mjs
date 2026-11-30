/**
 * Names the browser would fail on, found before a browser does.
 *
 *   node tools/check-js.mjs
 *
 * The front end is buildless: what is in assets/js is what the browser runs,
 * and nothing compiles it first. That is a strength until a name is used that
 * does not exist where it is used - a declaration that landed one block too
 * deep, an import that was never added, a template that names something setup
 * never handed it. None of those is a syntax error, so the module loads and
 * every test passes; the first sign is a view that renders nothing. 5.5.0
 * shipped exactly that: one `const` inside an `if` emptied the Publish tab.
 *
 * Two things are checked, with the JavaScript parser the editor already ships
 * (assets/vendor/codemirror/lezer-javascript.js), so this needs Node and
 * nothing else - no install, no build, like tools/detect-test.mjs:
 *
 *   1. every name a script reads is declared in a scope that encloses the
 *      read - block scoped, as modules are - or is a browser global;
 *   2. every name a component's template reads is something the component
 *      gives it: what setup() returns, a prop, an alias the template itself
 *      introduces (v-for, slot props), or one of the few globals Vue lets a
 *      template see.
 *
 * A file the parser cannot read cleanly is a failure too, because a scope
 * analysis of a broken tree proves nothing.
 *
 * Exit 0 when clean, 1 with a list of findings otherwise.
 */
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { registerHooks } from 'node:module';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const vendor = join(root, 'assets/vendor/codemirror');

// The vendored Lezer modules import each other by bare name, the way the
// browser's import map resolves them. Node is told the same thing.
registerHooks({
  resolve(specifier, context, next) {
    const m = specifier.match(/^@lezer\/(common|lr|highlight|javascript)$/);
    return m ? { url: pathToFileURL(join(vendor, `lezer-${m[1]}.js`)).href, shortCircuit: true, format: 'module' }
      : next(specifier, context);
  },
});
const { parser } = await import('@lezer/javascript');

/* ------------------------------------------------------------------ globals */

/** What a module may read without declaring it. */
const BROWSER_GLOBALS = new Set(`
  window self globalThis document navigator location history screen visualViewport devicePixelRatio
  innerWidth innerHeight scrollX scrollY localStorage sessionStorage indexedDB caches crypto performance
  console alert confirm prompt open close print getSelection getComputedStyle matchMedia scrollTo
  setTimeout clearTimeout setInterval clearInterval requestAnimationFrame cancelAnimationFrame
  requestIdleCallback cancelIdleCallback queueMicrotask structuredClone reportError fetch
  atob btoa encodeURIComponent decodeURIComponent encodeURI decodeURI isNaN isFinite parseInt parseFloat
  Infinity NaN undefined arguments eval
  Object Function Array Number String Boolean Symbol BigInt Math JSON Date RegExp Promise Reflect Proxy
  Map Set WeakMap WeakSet WeakRef FinalizationRegistry Intl Iterator
  Error TypeError RangeError SyntaxError ReferenceError AggregateError DOMException
  ArrayBuffer SharedArrayBuffer DataView Uint8Array Uint8ClampedArray Uint16Array Uint32Array
  Int8Array Int16Array Int32Array Float32Array Float64Array BigInt64Array BigUint64Array
  URL URLSearchParams Blob File FileReader FormData Headers Request Response AbortController AbortSignal
  TextEncoder TextDecoder ReadableStream WritableStream TransformStream TextDecoderStream CompressionStream
  DecompressionStream EventSource WebSocket Worker BroadcastChannel MessageChannel Notification
  Event CustomEvent EventTarget KeyboardEvent MouseEvent PointerEvent FocusEvent InputEvent WheelEvent
  ClipboardEvent DragEvent TouchEvent ClipboardItem
  Node Element HTMLElement HTMLInputElement HTMLTextAreaElement HTMLSelectElement HTMLImageElement
  HTMLAnchorElement HTMLCanvasElement HTMLIFrameElement HTMLTemplateElement SVGElement Text Comment
  DocumentFragment ShadowRoot Range Selection NodeFilter DOMParser XMLSerializer Image Audio CSS
  CSSStyleSheet FontFace MutationObserver ResizeObserver IntersectionObserver
  OffscreenCanvas ImageData Path2D createImageBitmap
`.trim().split(/\s+/));

/** What a template may read without the component giving it - Vue's own allowlist. */
const TEMPLATE_GLOBALS = new Set(`
  Infinity undefined NaN isFinite isNaN parseFloat parseInt decodeURI decodeURIComponent encodeURI
  encodeURIComponent Math Number Date Array Object Boolean String RegExp Map Set JSON Intl BigInt console
  Error Symbol
  $event $emit $slots $attrs $refs $props $el $data $options $parent $root $nextTick $forceUpdate $watch
`.trim().split(/\s+/));

/* ------------------------------------------------------------ scope analysis */

const SCOPES = new Set(['Script', 'Block', 'FunctionDeclaration', 'FunctionExpression', 'ArrowFunction',
  'MethodDeclaration', 'ClassDeclaration', 'ClassExpression', 'ClassBody', 'ForStatement', 'CatchClause',
  'SwitchBody', 'StaticBlock']);
const FUNCTIONS = new Set(['FunctionDeclaration', 'FunctionExpression', 'ArrowFunction', 'MethodDeclaration']);

const scopeOf = (node) => {
  for (let p = node; p; p = p.parent) if (SCOPES.has(p.name)) return p;
  return null;
};
const id = (node) => `${node.from}:${node.to}:${node.name}`;

/**
 * Lezer keeps an object of shorthand properties ambiguous with a destructuring
 * pattern until it ends, and drops the object reading past about forty of them
 * - exactly the shape of a large setup() return. A method in front settles it
 * at once. It is added on the same line, so line numbers stay true.
 */
const disambiguate = (src) => src.replace(/\breturn \{(?=[ \t]*\r?\n)/g, 'return { __cf() {},');

/**
 * Declarations per scope, every read, and every parse error in a tree.
 *
 * @returns {{ declared: Map<string, Set<string>>, reads: Array<object>, errors: number[] }}
 */
function analyse(tree, src) {
  const declared = new Map();
  const reads = [];
  const errors = [];
  const declare = (scope, name) => {
    const k = id(scope);
    if (!declared.has(k)) declared.set(k, new Set());
    declared.get(k).add(name);
  };

  tree.iterate({
    enter(ref) {
      const node = ref.node;
      if (node.type.isError) errors.push(node.from);
      if (node.name === 'VariableDefinition') {
        const parent = node.parent;
        // A declared function or class is named in the scope around it.
        let owner = parent && (parent.name === 'FunctionDeclaration' || parent.name === 'ClassDeclaration')
          ? scopeOf(parent.parent) : scopeOf(parent);
        // `var` belongs to the function, not the block.
        if (parent?.name === 'VariableDeclaration' && src.startsWith('var', parent.from)) {
          while (owner?.name === 'Block' && !FUNCTIONS.has(owner.parent?.name)) owner = scopeOf(owner.parent);
        }
        declare(owner, src.slice(node.from, node.to));
      } else if (node.name === 'VariableName') {
        // `import { a as b }` and `export { a as b }`: the name after `as` is
        // no read, and an imported name before it is none either.
        const group = node.parent?.name;
        const before = src.slice(Math.max(0, node.from - 4), node.from);
        const after = src.slice(node.to, node.to + 4);
        if ((group === 'ImportGroup' && /^\s*as\b/.test(after)) || (group === 'ExportGroup' && /\bas\s*$/.test(before))) return;
        reads.push(node);
      } else if (node.name === 'PropertyDefinition' && node.parent?.name === 'Property'
        && node.parent.parent?.name === 'ObjectExpression' && !node.nextSibling && !node.prevSibling) {
        // `{ name }` reads `name`.
        reads.push(node);
      }
    },
  });
  return { declared, reads, errors };
}

/** The reads in a tree that no enclosing scope declares. */
function unresolved(tree, src, known) {
  const { declared, reads, errors } = analyse(tree, src);
  const out = [];
  for (const read of reads) {
    const name = src.slice(read.from, read.to);
    if (known(name)) continue;
    let found = false;
    for (let s = scopeOf(read); s; s = scopeOf(s.parent)) {
      if (declared.get(id(s))?.has(name)) { found = true; break; }
      if (!s.parent) break;
    }
    if (!found) out.push({ name, at: read.from });
  }
  return { out, errors };
}

/* -------------------------------------------------------------- components */

const childrenOf = (node) => {
  const out = [];
  for (let c = node.firstChild; c; c = c.nextSibling) out.push(c);
  return out;
};

/** The properties of an object literal, as [key, node] pairs; a spread gives [null, node]. */
function propertiesOf(objectNode, src) {
  const out = [];
  for (const c of childrenOf(objectNode)) {
    if (c.name === 'Property') {
      const kids = childrenOf(c);
      if (kids[0]?.name === 'Spread') { out.push([null, c]); continue; }
      const keyNode = kids.find((k) => k.name === 'PropertyDefinition' || k.name === 'String');
      if (keyNode) out.push([src.slice(keyNode.from, keyNode.to).replace(/^['"]|['"]$/g, ''), c]);
    }
  }
  return out;
}

/** The value node of a `key: value` property, or the method itself. */
const valueOf = (property) => {
  const kids = childrenOf(property);
  const colon = kids.findIndex((k) => k.name === ':');
  return colon >= 0 ? kids[colon + 1] : property;
};

/** Every object literal in a file that is a Vue component: one with a template string. */
function components(tree, src) {
  const out = [];
  tree.iterate({
    enter(ref) {
      if (ref.name !== 'ObjectExpression') return;
      const props = propertiesOf(ref.node, src);
      const template = props.find(([k]) => k === 'template');
      if (!template) return;
      const value = valueOf(template[1]);
      if (value?.name !== 'TemplateString') return;
      out.push({ node: ref.node, props, template: value });
    },
  });
  return out;
}

/**
 * What a component hands its template: setup()'s returned keys, its props,
 * and any options-API members. `null` when that cannot be known statically
 * (a spread in the return), in which case its template is not checked.
 */
function providedBy(component, src) {
  const names = new Set();
  for (const [key, property] of component.props) {
    if (key === 'props') {
      const v = valueOf(property);
      if (v?.name === 'ArrayExpression') {
        for (const c of childrenOf(v)) if (c.name === 'String') names.add(src.slice(c.from + 1, c.to - 1));
      } else if (v?.name === 'ObjectExpression') {
        for (const [k] of propertiesOf(v, src)) if (k) names.add(k);
      }
    } else if (key === 'computed' || key === 'methods') {
      const v = valueOf(property);
      if (v?.name === 'ObjectExpression') for (const [k] of propertiesOf(v, src)) if (k) names.add(k);
    } else if (key === 'setup' || key === 'data') {
      // `setup() { ... }`, `setup: function () { ... }` or `setup: () => ({ ... })`.
      const fn = valueOf(property);
      const kids = childrenOf(fn);
      const body = kids.find((c) => c.name === 'Block');
      let obj;
      if (body) {
        const returns = childrenOf(body).filter((c) => c.name === 'ReturnStatement');
        if (!returns.length) continue;
        obj = childrenOf(returns[returns.length - 1]).find((c) => c.name === 'ObjectExpression');
      } else if (fn.name === 'ArrowFunction') {
        let expr = kids[kids.length - 1];
        while (expr?.name === 'ParenthesizedExpression') expr = childrenOf(expr).find((c) => c.name !== '(' && c.name !== ')');
        obj = expr?.name === 'ObjectExpression' ? expr : null;
      }
      if (!obj) return null;
      for (const [k] of propertiesOf(obj, src)) {
        if (k === null) return null;
        if (k !== '__cf') names.add(k);
      }
    }
  }
  return names;
}

/** The raw text of a template literal, without its backticks. */
const templateText = (node, src) => src.slice(node.from + 1, node.to - 1)
  .replace(/\\`/g, '`').replace(/\\\$/g, '$').replace(/\\\\/g, '\\');

const VOID = new Set('area base br col embed hr img input link meta source track wbr'.split(' '));
const TAG = /<!--[\s\S]*?-->|<\/([a-zA-Z][\w-]*)\s*>|<([a-zA-Z][\w-]*)((?:\s+[^\s"'>\/=]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>/g;
const ATTR = /([^\s"'>\/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;

/** Free names of a template expression, given the names the template introduced around it. */
function templateReads(code, asStatements) {
  const src = asStatements ? code : `(${code});`;
  const tree = parser.parse(src);
  const { out, errors } = unresolved(tree, src, () => false);
  return { names: out.map((r) => r.name), broken: errors.length > 0 };
}

/** The names a v-for alias list or slot props declare: `(item, i)`, `{ row }`. */
function aliasNames(code) {
  const src = `(${code}) => 0;`;
  const names = [];
  parser.parse(src).iterate({ enter(n) { if (n.name === 'VariableDefinition') names.push(src.slice(n.from, n.to)); } });
  return names;
}

/** Findings for one component's template. */
function checkTemplate(component, src, provided) {
  const html = templateText(component.template, src);
  const base = src.slice(0, component.template.from + 1).split('\n').length - 1;
  const lineAt = (offset) => base + html.slice(0, offset).split('\n').length;
  const findings = [];
  const stack = [{ tag: '#root', locals: [] }];
  const visible = (name) => TEMPLATE_GLOBALS.has(name) || provided.has(name) || stack.some((f) => f.locals.includes(name));

  const expr = (code, offset, where, asStatements = false) => {
    if (!code.trim()) return;
    const { names, broken } = templateReads(code, asStatements);
    if (broken) findings.push(`${lineAt(offset)}: ${where} does not parse: ${code.trim().slice(0, 60)}`);
    for (const name of names) if (!visible(name)) findings.push(`${lineAt(offset)}: template reads "${name}" (${where}), which the component does not provide`);
  };
  const text = (chunk, offset) => {
    for (const m of chunk.matchAll(/\{\{([\s\S]*?)\}\}/g)) expr(m[1], offset + m.index, 'interpolation');
  };

  let last = 0;
  for (const m of html.matchAll(TAG)) {
    text(html.slice(last, m.index), last);
    last = m.index + m[0].length;
    if (m[0].startsWith('<!--')) continue;
    if (m[1]) { // closing tag
      const at = stack.map((f) => f.tag).lastIndexOf(m[1]);
      if (at > 0) stack.length = at;
      continue;
    }
    const frame = { tag: m[2], locals: [] };
    const attrs = [...(m[3] ?? '').matchAll(ATTR)].map((a) => ({ name: a[1], value: a[2] ?? a[3] ?? a[4] ?? null }));
    // Aliases first: they are visible on the element's other attributes.
    for (const { name, value } of attrs) {
      if (value === null) continue;
      if (name === 'v-for') {
        const f = value.match(/^\s*(?:\(([\s\S]*)\)|([^\s]+))\s+(?:in|of)\s+([\s\S]+)$/);
        if (!f) { findings.push(`${lineAt(m.index)}: v-for not understood: ${value}`); continue; }
        frame.locals.push(...aliasNames(f[1] ?? f[2]));
      } else if (name.startsWith('#') || name.startsWith('v-slot')) {
        frame.locals.push(...aliasNames(value));
      }
    }
    stack.push(frame);
    for (const { name, value } of attrs) {
      if (value === null) continue;
      if (name === 'v-for') {
        expr(value.replace(/^\s*(?:\([\s\S]*\)|[^\s]+)\s+(?:in|of)\s+/, ''), m.index, 'v-for');
      } else if (name.startsWith('@') || name.startsWith('v-on:')) {
        expr(value, m.index, name, true);
      } else if (name.startsWith(':') || name.startsWith('v-bind') || (name.startsWith('v-') && !name.startsWith('v-slot'))) {
        expr(value, m.index, name);
      }
    }
    if (m[4] === '/' || VOID.has(m[2].toLowerCase())) stack.pop();
  }
  text(html.slice(last), last);
  return findings;
}

/* ------------------------------------------------------------------ imports */

/**
 * The import map in index.html, specifier -> file. It is the only resolver the
 * browser has, so a specifier missing from it, or a name the module it points
 * to does not export, stops every module that depends on it from loading.
 */
const importMap = (() => {
  const html = readFileSync(join(root, 'index.html'), 'utf8');
  const json = html.match(/<script type="importmap">([\s\S]*?)<\/script>/);
  const map = new Map();
  for (const [k, v] of Object.entries(JSON.parse(json[1]).imports)) map.set(k, join(root, v.replace(/\?.*$/, '')));
  return map;
})();

/** The file a specifier names from `fromFile`, or null when nothing resolves it. */
function resolveSpecifier(spec, fromFile, onNode) {
  if (spec.startsWith('./') || spec.startsWith('../')) return join(dirname(fromFile), spec.replace(/\?.*$/, ''));
  if (onNode) return undefined; // a Node built-in or package; not ours to check
  return importMap.get(spec) ?? null;
}

const exportCache = new Map();

/** Every name a module exports, following `export * from`. */
function exportsOf(file, seen = new Set()) {
  if (exportCache.has(file)) return exportCache.get(file);
  if (seen.has(file)) return new Set();
  seen.add(file);
  const names = new Set();
  let src;
  try { src = readFileSync(file, 'utf8'); } catch { return null; }
  const tree = parser.parse(src);
  for (const node of childrenOf(tree.topNode)) {
    if (node.name !== 'ExportDeclaration') continue;
    const text = src.slice(node.from, node.to);
    if (/^export\s+default\b/.test(text)) { names.add('default'); continue; }
    let m = text.match(/^export\s*\*\s*as\s+([\w$]+)/);
    if (m) { names.add(m[1]); continue; }
    m = text.match(/^export\s*\*\s*from\s*['"]([^'"]+)['"]/);
    if (m) {
      const target = resolveSpecifier(m[1], file, false);
      for (const n of (target && exportsOf(target, seen)) || []) if (n !== 'default') names.add(n);
      continue;
    }
    for (const c of childrenOf(node)) {
      if (c.name === 'VariableDeclaration') {
        for (const d of childrenOf(c)) if (d.name === 'VariableDefinition') names.add(src.slice(d.from, d.to));
      } else if (c.name === 'FunctionDeclaration' || c.name === 'ClassDeclaration') {
        const d = childrenOf(c).find((k) => k.name === 'VariableDefinition');
        if (d) names.add(src.slice(d.from, d.to));
      } else if (c.name === 'ExportGroup') {
        for (const part of src.slice(c.from + 1, c.to - 1).split(',')) {
          const name = part.trim().split(/\s+as\s+/).pop().trim().replace(/^['"]|['"]$/g, '');
          if (name) names.add(name);
        }
      }
    }
  }
  exportCache.set(file, names);
  return names;
}

/** Findings for every static and literal dynamic import in a file. */
function checkImports(tree, src, file, onNode, line) {
  const findings = [];
  const check = (spec, at, wanted) => {
    const target = resolveSpecifier(spec, file, onNode);
    if (target === undefined) return;
    if (target === null) { findings.push(`${line(at)}: "${spec}" is not in the import map in index.html`); return; }
    const names = exportsOf(target);
    if (names === null) { findings.push(`${line(at)}: "${spec}" points to ${relative(root, target)}, which does not exist`); return; }
    for (const w of wanted) if (!names.has(w)) findings.push(`${line(at)}: "${spec}" does not export "${w}"`);
  };
  tree.iterate({
    enter(ref) {
      const node = ref.node;
      if (node.name === 'ImportDeclaration' || (node.name === 'ExportDeclaration' && /\bfrom\s*['"]/.test(src.slice(node.from, node.to)))) {
        const text = src.slice(node.from, node.to);
        const spec = text.match(/['"]([^'"]+)['"]\s*;?\s*$/)?.[1];
        if (!spec) return;
        const wanted = [];
        const head = text.slice(0, text.lastIndexOf(spec) - 1);
        const group = head.match(/\{([^}]*)\}/);
        if (group) {
          for (const part of group[1].split(',')) {
            const n = part.trim().split(/\s+as\s+/)[0].trim().replace(/^type\s+/, '');
            if (n) wanted.push(n);
          }
        }
        if (node.name === 'ImportDeclaration' && /^import\s+[\w$]+\s*(,|from)/.test(text)) wanted.push('default');
        check(spec, node.from, wanted);
        return false;
      }
      if (node.name === 'CallExpression' && src.startsWith('import(', node.from)) {
        const m = src.slice(node.from, node.to).match(/^import\(\s*['"]([^'"]+)['"]\s*\)$/);
        if (m) check(m[1], node.from, []);
      }
      return undefined;
    },
  });
  return findings;
}

/* --------------------------------------------------------------------- run */

const DIRS = ['assets/js', 'assets/bookstackdev/js', 'tools', 'docs'];
const SKIP = new Set(['vendor', 'shiki', 'node_modules', 'site', 'dist']);
const files = [];
const walk = (p) => {
  const st = statSync(p);
  if (st.isDirectory()) { for (const e of readdirSync(p)) if (!SKIP.has(e)) walk(join(p, e)); }
  else if (/\.m?js$/.test(p)) files.push(p);
};
// Files or directories on the command line narrow the run to them.
const asked = process.argv.slice(2);
for (const d of asked.length ? asked : DIRS.map((d) => join(root, d))) {
  try { walk(d); } catch { if (asked.length) { console.log(`${d}: not found`); process.exit(1); } }
}

/** Node's own globals, for the scripts under tools/ and docs/ that run there. */
const NODE_GLOBALS = new Set('process Buffer global __dirname __filename require module exports setImmediate clearImmediate'.split(' '));

let failed = 0;
let checkedTemplates = 0;
const skipped = [];
for (const file of files) {
  const rel = relative(root, file).replace(/\\/g, '/');
  const src = disambiguate(readFileSync(file, 'utf8'));
  const tree = parser.parse(src);
  const onNode = rel.startsWith('tools/') || rel.startsWith('docs/');
  const known = (name) => BROWSER_GLOBALS.has(name) || (onNode && NODE_GLOBALS.has(name));
  const { out, errors } = unresolved(tree, src, known);
  const findings = [];
  const line = (offset) => src.slice(0, offset).split('\n').length;
  if (errors.length) findings.push(`${line(errors[0])}: the parser cannot read this file here, so nothing else in it can be trusted`);
  for (const r of out) findings.push(`${line(r.at)}: "${r.name}" is not declared anywhere this line can see`);
  if (!errors.length) {
    findings.push(...checkImports(tree, src, file, onNode, line));
    for (const component of components(tree, src)) {
      const provided = providedBy(component, src);
      if (provided === null) { skipped.push(`${rel}:${line(component.node.from)}`); continue; }
      checkedTemplates++;
      findings.push(...checkTemplate(component, src, provided));
    }
  }
  if (findings.length) {
    failed++;
    console.log(rel);
    for (const f of findings) console.log('  ' + f);
  }
}

// The vendored libraries are not ours to lint, but they import one another -
// CodeMirror module from module, Mermaid and Shiki chunk from chunk - and one
// updated without the other breaks the link just as surely.
let vendorFiles = 0;
if (!asked.length) {
  const vendorRoot = join(root, 'assets/vendor');
  const list = [];
  const walkVendor = (p) => {
    if (statSync(p).isDirectory()) { for (const e of readdirSync(p)) walkVendor(join(p, e)); }
    else if (/\.m?js$/.test(p)) list.push(p);
  };
  walkVendor(vendorRoot);
  for (const file of list) {
    const src = readFileSync(file, 'utf8');
    if (!/\b(import|export)\b/.test(src)) continue;
    vendorFiles++;
    const tree = parser.parse(src);
    const line = (offset) => src.slice(0, offset).split('\n').length;
    const findings = checkImports(tree, src, file, false, line);
    if (findings.length) {
      failed++;
      console.log(relative(root, file).replace(/\\/g, '/'));
      for (const f of findings) console.log('  ' + f);
    }
  }
}

// A template this could not check is said out loud, never passed over quietly.
if (skipped.length) console.log(`\nNot checked, because what setup() returns is not known until it runs: ${skipped.join(', ')}`);
console.log(`\n${files.length} files, ${checkedTemplates} component templates, ${vendorFiles} vendored modules: ${failed ? failed + ' with findings' : 'clean'}`);
process.exit(failed ? 1 : 0);
