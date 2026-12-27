---
name: marked-18
description: marked (the Markdown parser) as CourseForge runs it on 2026-12-27 - marked 18.4.4 (released 2026-12-22, npm `latest`), vendored as the minified ESM build `assets/vendor/marked.esm.js` and reached through the `marked` import-map entry, used only by assets/js/core/markdown.js to render the editor preview (published pages are raw Markdown that BookStack renders itself). Covers the current API (`new Marked()` instances, `.use()` with renderer overrides that receive token objects, custom block/inline extensions with start/tokenizer/renderer, hooks incl. emStrongMask/provideLexer/provideParser, walkTokens, lexer state flags), token shapes, every breaking change a mid-2025 model does not know (v16 minified ESM and no CJS, v16.2 `def` tokens, v17 list/checkbox token rework, v18 trailing blank lines trimmed from block-token `raw`), the 18.2.0 -> 18.4.4 changes with their measured effect on the preview, why DOMPurify is mandatory on marked output, the line-anchor (`data-src-line`) technique, and the exact update procedure including stripping the sourceMappingURL comment. Load it before editing assets/js/core/markdown.js, the preview components (components/MarkdownPreview.js, components/MarkdownBlock.js, core/enhance.js, core/anchors.js, core/scrollsync.js), the `marked` entry in index.html or assets/vendor/VENDOR.md, and whenever a task mentions marked, Markdown rendering, the preview, renderer/tokenizer/extension, lexer tokens, data-src-line, fenced code blocks, math `$$`/`\(` extensions, mermaid fences or task lists in the preview. Training data from before late 2026 is wrong about marked 16-18; trust this file and re-verify with the Sources URLs.
---

# marked in CourseForge - state of 2026-11-30

Checked on **2026-11-30** against the npm registry, the GitHub releases of
markedjs/marked, marked.js.org, the 18.3.0 TypeScript sources at the
`v18.3.0` tag, and by running the project's own `core/markdown.js` against the
18.2.0 and 18.3.0 builds. Anything marked **[unverified]** was not confirmed
that day.

Long material:

- [references/changelog-13-18.md](references/changelog-13-18.md) - every
  release from 13.0.0 to 18.3.0 with breaking changes, features and the fixes
  that change output.
- [scripts/compare-builds.mjs](scripts/compare-builds.mjs) - renders Markdown
  through the real `core/markdown.js` with two marked builds and prints the
  differences (DOMPurify stubbed). Use it on every update.

---

## 1. Version facts

| Item | Value (2026-12-27) |
|---|---|
| Vendored now | **18.4.4**, published 2026-12-22 (same code as 18.4.3; 18.4.4 only repaired the release process) |
| Previously vendored | 18.3.0 (2026-11-24); 18.4.0 (11-30), 18.4.1 (12-08), 18.4.2 (12-15) lie between |
| npm dist-tags | `latest` 18.4.4 |
| File | `assets/vendor/marked.esm.js` - minified since v16; 66,294 bytes after stripping the map comment (21.2 KB gzip -9) - 21 % larger than 18.3.0 |
| Source | https://unpkg.com/marked@18.4.4/lib/marked.esm.js (2026-12-27: taken from the npm tarball via `npm install --ignore-scripts`, same file) |
| Imports inside the file | **none** - no bare specifiers, no dynamic `import()` |
| `//# sourceMappingURL=marked.esm.js.map` | **present as the last line** - must be stripped (VENDOR.md) |
| Exports (18) | `Hooks Lexer Marked Parser Renderer TextRenderer Tokenizer defaults getDefaults lexer marked options parse parseInline parser setOptions use walkTokens` (identical in 18.2.0 and 18.3.0) |
| Runtime support | README: browsers "Baseline Widely Available"; `engines.node` `>= 20` |
| package.json | `exports["."]` → `./lib/marked.esm.js`; `browser` → `./lib/marked.umd.js` |

### 18.3.0 -> 18.4.4 (checked 2026-12-27)

- No API change: the 18 exports are identical; 18.4.0's only feature is typing
  (renderer and parser return types are generic).
- Only fixes, all toward CommonMark/GFM: lazy list continuation, emphasis
  flanking, setext headings, HTML blocks (type 7, `<script>`/`<pre>` ends),
  GFM tables end before an ordered list, **tabs allowed in GFM delimiter rows**
  (18.4.3), Unicode whitespace kept in table cells and link destinations.
- Hardening: `use()` ignores `undefined` methods (18.4.0) and **rejects
  `Object.prototype` names** (`constructor`, `__proto__` ...) as renderer,
  tokenizer or hook keys (18.4.2); several quadratic parse times fixed (18.4.3) -
  relevant because AI-written Markdown is untrusted input.
- Measured with `scripts/compare-builds.mjs` on 46 documents (docs/pages,
  README, docs.md, every project SKILL.md) and the script's 13 built-in samples: **identical preview HTML**. The only
  difference is the script's built-in `blockquoteTab` case: a tab after `>`
  is no longer kept as two spaces of paragraph text.
- `scripts/compare-builds.mjs` now maps the app's `@/` import prefix
  (`core/markdown.js` imports `@/core/tables.js` since 5.5.2).

## 2. If your training data is older than late 2026, these are wrong

| You may remember | True on 2026-11-30 |
|---|---|
| Renderer methods take positional args `heading(text, level)` | Since **v13** (2024-06-12) renderers receive **one token object**; v14 (2024-08-07) removed the old renderer and the `useNewRenderer` flag. |
| Tokenizers escape HTML | Since **v15** (2024-11-09) HTML is escaped in the renderers, not the tokenizers. |
| `lib/marked.esm.js` is readable source; `marked.min.js` / `lib/marked.cjs` exist | **v16.0.0** (2025-06-27): ESM and UMD builds are minified, `marked.min.js` and `lib/marked.cjs` removed, Node 20+. |
| Link reference definitions vanish from the token list | **v16.2.0** (2025-08-18): a `def` token and a `def` renderer (returns `''`). 18.1.2 also keeps duplicate definitions as tokens. |
| Hooks are preprocess/postprocess/processAllTokens | Also `emStrongMask` (16.3.0) and `provideLexer` / `provideParser` (16.4.0, async-capable). |
| List items carry `task`/`checked` and the renderer adds the checkbox | **v17.0.0** (2025-11-07): the list tokenizer adds a `checkbox` token (with `type` and `raw`) into the item's tokens; `listitem` renderer is simply `<li>${parse(item.tokens)}</li>`; loose-list text tokens become `paragraph` tokens; consecutive text tokens in lists changed. |
| A block token's `raw` includes the blank lines after it | **v18.0.0** (2026-04-07): trailing blank lines are trimmed from block tokens (headings, defs, tables too). |
| Lexer state is `inLink`, `inRawBlock`, `top` | Also `linkParenPossible` (18.1.0), `lastToken` (18.2.0), `inBlockquote` (18.3.0). |
| marked has known ReDoS issues | 17.0.4/17.0.5 fixed ReDoS in link regexes; 18.0.6-18.3.0 removed many O(n²) paths. Still: marked never sanitises HTML. |

## 3. How this project uses marked

Only `assets/js/core/markdown.js` imports marked (`import { Marked } from 'marked'`,
line 32). Its output feeds the preview and nothing else: what gets published is
the raw Markdown, which BookStack renders with its own engine (VENDOR.md >
Notes). So a marked change can alter the preview, never a published page.

Structure of `core/markdown.js` (line numbers as of 2026-11-30):

- **lines 41-46** - a global DOMPurify `afterSanitizeAttributes` hook adding
  `target="_blank" rel="noopener noreferrer"` to links (affects every
  DOMPurify call in the app).
- **lines 71-109** - two custom extensions:
  - `mathBlock` (level `block`): `$$ ... $$` at the start of a line; `start()`
    returns the index only when a closing `$$` really follows, because marked
    cuts the paragraph at that index and re-joins it if the tokenizer declines,
    leaving a `raw` one newline longer.
  - `mathInline` (level `inline`): `\( ... \)`; `start` is
    `src.indexOf('\\(')` (returns -1 when absent, which marked ignores).
  - Both render a `.cf-math` element whose **text** carries the TeX (escaped),
    because DOMPurify drops attribute values containing `-->`-like sequences.
- **lines 113-160** - renderer overrides (`code`, `heading`, `paragraph`,
  `blockquote`, `hr`, `list`, `table`) that add `data-src-line` to top-level
  blocks. `code` turns a ```` ```mermaid ```` fence into
  `<div class="cf-diagram">` and every other fence into
  `<pre class="cf-code" data-info="..."><code><span class="line">...` - the
  same line structure Shiki emits, so `core/enhance.js` can swap them later.
- **lines 162-163** - one shared instance:
  `new Marked({ gfm: true, breaks: false }).use({ extensions: [mathBlock, mathInline], renderer })`.
- **lines 176-191** - `withLines()` assigns `token.cfLine` to each top-level
  token by finding its `raw` in the normalised source (robust against marked
  changing what `raw` contains - it did in v16.2 and v18.0).
- **lines 213-227** - `renderMarkdown()` = `md.lexer(source)` → `withLines` →
  `md.parser(tokens)` → `DOMPurify.sanitize(html, PROSE_POLICY)`.
- `excerpt()` (line 230) does not use marked.

Consumers: `components/MarkdownPreview.js` (editor split view, debounced,
v-html), `components/MarkdownBlock.js` (read-only rendering, v-html),
`core/enhance.js` (Shiki/Mermaid/MathJax finishing pass),
`core/anchors.js` + `core/scrollsync.js` (read `data-src-line`).

## 4. The current API (18.x)

```js
import { Marked } from 'marked';

// An instance keeps extensions isolated. Never call the global marked.use()
// from code that runs more than once: extensions stack up on every call.
const md = new Marked({ gfm: true, breaks: false /* async: false, pedantic: false, silent: false */ });

md.use({
  renderer: {
    // `this` is the Renderer; `this.parser` renders child tokens.
    heading(token) {                              // { type, raw, depth, text, tokens }
      return `<h${token.depth}>${this.parser.parseInline(token.tokens)}</h${token.depth}>\n`;
    },
    link(token) {
      if (!token.href.startsWith('http')) return false;   // false = fall back to the previous/default renderer
      return `<a href="${token.href}">${this.parser.parseInline(token.tokens)}</a>`;
    },
  },
  extensions: [{
    name: 'callout',                              // token.type must equal name
    level: 'block',                               // 'block' | 'inline'
    start(src) { return src.match(/^:::/m)?.index; },   // index of a possible start, or undefined
    tokenizer(src) {
      const m = /^:::(\w+)\n([\s\S]*?)\n:::(?:\n|$)/.exec(src);   // anchored with ^
      if (!m) return undefined;
      const token = { type: 'callout', raw: m[0], kind: m[1], tokens: [] };
      this.lexer.blockTokens(m[2], token.tokens);  // or this.lexer.inline(text, tokens) for inline content
      return token;
    },
    renderer(token) { return `<aside class="${token.kind}">${this.parser.parse(token.tokens)}</aside>\n`; },
    childTokens: ['tokens'],                      // optional: which props walkTokens descends into
  }],
  hooks: {
    preprocess(markdown) { return markdown; },
    postprocess(html) { return html; },
    processAllTokens(tokens) { return tokens; },  // before walkTokens
    // emStrongMask(src), provideLexer(), provideParser() also exist
  },
  walkTokens(token) { /* mutate tokens in place; children before siblings */ },
});

const html = md.parse(markdownText);              // string (Promise when async: true)
const tokens = md.lexer(markdownText);            // token list (has .links)
const html2 = md.parser(tokens);                  // render a token list
```

Rules worth remembering (marked.js.org/using_pro):

- Renderer return value `false` → fall back; anything else (including
  `undefined`) is final. Multiple `.use()` calls: last-assigned runs first.
- A renderer **named like a built-in** in `extensions` replaces it; a method in
  `renderer` overrides it with fallback support.
- `start()` matters for inline extensions: without it marked's `inlineText`
  swallows the text before your token. Return `undefined` (or any negative
  number) for "no match here".
- `this.lexer.inlineTokens(text, tokens)` tokenises inline content now;
  `this.lexer.inline(text, tokens)` queues it until all blocks exist.
- `md.lexer()`/`md.parser()` on an instance use the instance's options;
  the bare functions `marked.lexer(src, options)` take full option objects that
  are **not** merged with defaults.
- `async: true` makes `parse` return a Promise and awaits async `walkTokens`.

### Token shapes the project's renderers touch (src/Tokens.ts @ v18.3.0)

```ts
Code      { type: 'code', raw, codeBlockStyle?: 'indented', lang?: string, text, escaped? }
Heading   { type: 'heading', raw, depth, text, tokens }
Paragraph { type: 'paragraph', raw, pre?, text, tokens }
List      { type: 'list', raw, ordered, start: number | '', loose, items: ListItem[] }
ListItem  { type: 'list_item', raw, task, checked?, loose, text, tokens }   // tokens may start with a Checkbox
Checkbox  { type: 'checkbox', raw, checked }
Table     { type: 'table', raw, align, header: TableCell[], rows: TableCell[][] }
Def       { type: 'def', raw, tag, href, title }
Space     { type: 'space', raw }
Generic   { type: string, raw, tokens?, [key]: any }                       // extensions
```

## 5. 18.2.0 → 18.3.0 (the current update)

No API or export changes. Releases in between:

- **18.2.1 (2026-11-16)**: CommonMark fixes (lazy lines in block quotes and
  lists, tabs after `>`, html blocks with a tab after the tag name, link
  destinations in `<>` with unescaped `<`/`>`, setext headings from autolink
  lines, task checkbox marker removed from its own text, rejected table
  candidates stay in the paragraph), **"preserve trailing blank lines in
  fenced code" (#4200)**, emphasis O(n²) fixes.
- **18.3.0 (2026-11-24)**: feature `inBlockquote` in lexer state (#4222);
  fixes: trailing tabs allowed after a closing fence (#4241), quadratic scans
  on adjacent inline links (#4274) and long e-mail local parts (#4225), own-
  property check on `extensions.renderers` (#4271), indented code after a list
  item paragraph (#4198), literal entities in image alt (#4232), walkTokens
  skips missing optional `childTokens` (#4262), CLI fixes; perf for tables
  and quoted code.

**Measured effect on CourseForge** (scripts/compare-builds.mjs, real
`core/markdown.js`, DOMPurify stubbed; 13 targeted samples + `docs.md`,
`README.md`, all `docs/pages/*.md` = 44 inputs, plus a separate run over all
64 `.md` files in the repository):

1. A fenced block ending in blank lines now shows **all** of them as empty
   numbered lines (18.2.0 dropped all but one). Matches CommonMark; no fix
   needed. If ever unwanted, change `token.text.replace(/\n$/, '')` in the
   `code` renderer to `/\n+$/` - a deliberate deviation from CommonMark and
   from what BookStack will show.
2. A closing fence followed by a tab (```` ```\t ````) now closes the block;
   18.2.0 swallowed the rest of the document into the code block. Pure fix.
3. Every repository document rendered byte-identically. `data-src-line`
   values unchanged. Inline/display math, Mermaid fences, tables, link
   reference definitions and task lists unchanged.

**No project code must change for 18.3.0.**

## 6. Pitfalls

1. **marked does not sanitise.** README: "Marked does not sanitize the output
   HTML." Raw HTML in Markdown passes straight through. Every marked output
   must go through `DOMPurify.sanitize` before `v-html` - in this project
   only `renderMarkdown()` may produce preview HTML.
2. **The task-list checkbox disappears in the preview** - marked emits
   `<input disabled type="checkbox">`, and `PROSE_POLICY` forbids `input`
   (verified with DOMPurify 3.4.17 and 3.5.0: `<li> todo</li>`). That is the
   policy working as written, not a marked bug. If checkboxes are wanted, add
   a `checkbox` renderer that emits e.g. `<span class="cf-task" data-checked>`
   rather than allowing `input` in the sanitiser.
3. **`raw` is not stable across majors** (v16.2 def tokens, v18.0 trimmed
   blank lines, 18.2.1 fenced trailing blanks). Never compute positions by
   summing `raw.length`; `withLines()` searches each `raw` in the source for
   that reason - keep that approach.
4. **Line endings**: the lexer normalises `\r\n`/`\r`; `renderMarkdown`
   normalises the source first so line counts agree. Keep both in sync.
5. **Escaping in custom renderers is yours.** Built-in renderers escape; a
   renderer override that interpolates `token.text`/`token.lang` must escape
   it (`escapeHtml` in `core/markdown.js`). Mermaid/TeX source goes into
   element text, never into attributes.
6. **Extension `start()` side effects**: marked cuts the source at the index
   `start()` returns; returning an index where the tokenizer then declines
   splits and re-joins a paragraph and changes its `raw` (documented at
   `mathBlock.start`).
7. **Minified build**: stack traces from inside marked are unreadable and the
   `.map` is not vendored. To debug, temporarily load
   https://unpkg.com/marked@18.3.0/lib/marked.esm.js.map next to it, or read
   the TypeScript at https://github.com/markedjs/marked/tree/v18.3.0/src.
8. **Global options leak**: `marked.setOptions()`/`marked.use()` mutate the
   module-level default instance. This project only uses its own `Marked`
   instance - keep it that way.
9. **`breaks: false`** is intentional (CommonMark soft breaks); BookStack's
   rendering is the reference for what authors expect.

## 7. Updating the vendored file next time

1. `npm view marked dist-tags --json`, `npm view marked time --json`; read every
   release since the vendored one:
   https://github.com/markedjs/marked/releases (or
   `gh api "repos/markedjs/marked/releases?per_page=30"`). Look for
   "BREAKING CHANGES", renderer/token shape changes and `raw` changes.
2. Download into a fresh scratch directory (outside the project):
   `curl -sSL -o marked.esm.js https://unpkg.com/marked@X.Y.Z/lib/marked.esm.js`
   and the old version alongside for comparison.
3. Check imports - there must be none:
   `grep -oE "\bfrom\s*[\"'][^\"']+[\"']|\bimport\s*\(" marked.esm.js`.
   Any bare specifier would need an import-map entry in `index.html`.
4. **Strip the last line** `//# sourceMappingURL=marked.esm.js.map`
   (e.g. `sed -i '/^\/\/# sourceMappingURL=/d' marked.esm.js`) - the map is
   not vendored and the comment 404s with devtools open.
5. Run `node .claude/skills/marked-18/scripts/compare-builds.mjs assets/js/core/markdown.js <old> <new> <scratch> docs.md README.md docs/pages/*.md`
   and explain every difference.
6. Compare the export list (`grep -oE "export\{[^}]*\}" marked.esm.js`) with
   the names imported by the project (`Marked`).
7. Replace `assets/vendor/marked.esm.js`, update version and URL in
   `assets/vendor/VENDOR.md`; bump `CF_VERSION` and run `php tools/assets.php`
   so the `?v=` stamp changes (the vendor directory is served `immutable`).
8. Smoke-test the preview: headings/lists/tables, a fenced block (Shiki
   swap), a mermaid fence, `$$` and `\(` math, scroll sync.

## Sources (all checked 2026-11-30)

- npm: `npm view marked time --json`, `npm view marked dist-tags --json`, `npm view marked@18.3.0 exports module browser main engines --json`
- Releases: https://github.com/markedjs/marked/releases (v18.3.0, v18.2.1, v18.2.0, v18.0.0, v17.0.0, v16.0.0-v16.4.2, v15.0.0, v14.0.0, v13.0.0 read individually)
- Compare: https://github.com/markedjs/marked/compare/v18.2.0...v18.3.0
- Extensibility docs: https://marked.js.org/using_pro
- README (sanitise warning, browser support): https://unpkg.com/marked@18.3.0/README.md
- Sources at the tag: https://github.com/markedjs/marked/tree/v18.3.0/src (Renderer.ts, Lexer.ts, Tokens.ts, MarkedOptions.ts, Hooks.ts, defaults.ts)
- Builds: https://unpkg.com/marked@18.3.0/lib/marked.esm.js, https://unpkg.com/marked@18.2.0/lib/marked.esm.js
- Project files: assets/js/core/markdown.js, assets/vendor/VENDOR.md, index.html, tools/assets.php
