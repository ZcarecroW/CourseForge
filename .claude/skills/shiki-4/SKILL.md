---
name: shiki-4
description: Shiki (TextMate-grammar syntax highlighter) as CourseForge runs it on 2026-11-30 - shiki and every @shikijs/* package at 4.6.0 (released 2026-11-02, npm `latest`, nothing newer), vendored without a build step as `assets/vendor/shiki/core.js` (@shikijs/core bundled with esbuild), `engine-javascript.js` (esm.sh bundle of @shikijs/engine-javascript), the whole @shikijs/langs dist (360 grammar files) and two @shikijs/themes files (github-light-default, github-dark-default), reached through the `shiki` and `shiki/engine` import-map entries. Covers the v4 architecture (shiki vs @shikijs/core vs @shikijs/primitive vs engines, fine-grained bundles, createHighlighterCore, loadLanguage/loadTheme, codeToHtml/codeToTokens/codeToHast, transformers, dual themes with CSS variables and defaultColor false / light-dark()), the JavaScript RegExp engine vs Oniguruma (forgiving, target, no wasm), every breaking change v1 -> v2 -> v3 -> v4 (getHighlighter removed, engines moved out of core, Node 20), how assets/js/core/highlight.js, docs/build.mjs and the BookStack-side assets/bookstackdev/js/shiki/* use it, the measured gaps (bold/italic token styles are dropped by editor.css; grammar dependencies load unstamped), and the exact vendoring and verification procedure with a check script. Load it before editing assets/js/core/highlight.js, assets/js/core/languages.js, assets/js/core/detect.js, assets/js/core/enhance.js (code blocks), the `.shiki` rules in assets/css/editor.css, docs/build.mjs highlighting, assets/bookstackdev/js/shiki/**, assets/bookstackdev/css/shiki-highlight.css, assets/vendor/shiki/**, the `shiki` import-map lines in index.html or the Shiki rows of assets/vendor/VENDOR.md, and whenever a task mentions Shiki, @shikijs, syntax highlighting, TextMate grammars, createHighlighterCore, codeToHtml, --shiki-light/--shiki-dark, regex engine, Oniguruma or updating Shiki. Training data before 2026 does not know v4; re-verify with the URLs in Sources.
---

# Shiki 4 in CourseForge - state of 2026-11-30

Checked on **2026-11-30** against the npm registry, GitHub releases of
`shikijs/shiki`, shiki.style, the unpacked 4.6.0 packages (`@shikijs/core`,
`@shikijs/types`, `@shikijs/engine-javascript`, `@shikijs/langs`, `shiki`) and
by running the vendored files in Node. **[unverified]** marks the rest.

More detail:

- [references/api.md](references/api.md) - packages and entry points, every
  option of createHighlighterCore / codeToHtml / dual themes / transformers /
  engines, with types quoted from `@shikijs/types@4.6.0`.
- [references/migration-and-vendoring.md](references/migration-and-vendoring.md)
  - v1 -> v4 breaking changes in detail, 4.x release log, and the exact
  re-vendoring procedure (esbuild for core, esm.sh for the engine, langs,
  themes).
- `scripts/check-vendor.mjs` - versions, counts, non-relative imports,
  sourcemap comments, langs vs package, smoke test with the preview's options.

---

## 1. Versions (verified 2026-12-27)

| Package | Version | Released | In CourseForge |
|---|---|---|---|
| `shiki` | 4.8.2 | 2026-12-22 | not vendored (meta package); BookStackDev loads `shiki@4` from esm.sh |
| `@shikijs/core` | 4.8.2 | 2026-12-22 | `assets/vendor/shiki/core.js` (esbuild bundle, 127 449 B incl. 1-line header) |
| `@shikijs/engine-javascript` | 4.8.2 | 2026-12-22 | `assets/vendor/shiki/engine-javascript.js` (esbuild bundle since 4.8, 69 661 B - esm.sh's 4.8.2 bundle is 69 685 B, so the growth from 58.9 KB is upstream's) |
| `@shikijs/langs` | 4.8.2 | | `assets/vendor/shiki/langs/*.mjs` - 398 files (288 grammars + 110 alias stubs) = whole dist minus `index.mjs` |
| `@shikijs/themes` | 4.8.2 | | `assets/vendor/shiki/themes/github-{light,dark}-default.mjs` |
| `@shikijs/primitive` | 4.8.2 | | inside core.js (new in 4.0) |
| `oniguruma-to-es` | ^4.3.6 (4.3.6 latest) | | inside engine-javascript.js |

`check-vendor.mjs` on 2026-12-27: 398 files match the package exactly, 0
non-relative imports, 0 sourcemap comments, smoke test ok.

**4.6.0 -> 4.8.2 (2026-12-27):** no API change used here. 4.7 updated
tm-grammars to 1.33 (38 new files, none removed; 18 new top-level languages:
abnf, agda, al, baml, d2, env-spec, go-template, heex, janet, jq, macaulay2,
rescript, rhai, routeros, slim, tsrx, verse, veryl - added to `SHIKI` in
core/languages.js, now 257 entries) and can register language aliases after
creation; 4.7/4.8 added transformers (meta map, `:start`/`:end` ranges, fold,
inlay iconify, colour highlight) that CourseForge does not use.
`bundledLanguagesInfo` (package `shiki`) is the source for display names and
aliases. core/languages.js offers a few it does not list (`objcpp`, `vb.net`,
`vbnet`, `wat`, `mathematica`): there is **no stub file** for them, they resolve
through the table to the grammar's own id. `cmd.mjs` re-exports the Batch
grammar (as in 4.6; EXTRA maps `cmd` to `bat` as well). The engine is now built with esbuild like core.js (entry file
`export * from '@shikijs/engine-javascript'`), so no vendored file is a CDN's
transform.

## 2. If your training data is older, these are wrong

| You may remember | True in 4.x |
|---|---|
| `getHighlighter()` | Same function as `createHighlighter()` (pure rename); deprecated with warnings in v2, **removed in v3**. |
| `loadWasm` from `shiki`, `loadWasm` option | Removed in v3. Pass `engine: createOnigurumaEngine(import('shiki/wasm'))` or `createJavaScriptRegexEngine()`. |
| `createJavaScriptRegexEngine` from `@shikijs/core` | Removed from core in v3: import from `@shikijs/engine-javascript` (= `shiki/engine/javascript`). |
| `@shikijs/core/wasm-inline` | `@shikijs/engine-oniguruma/wasm-inline` (v3). |
| `FontStyle` from `@shikijs/core` | From `@shikijs/vscode-textmate` (v3). |
| `@shikijs/compat` | Discontinued (v3). |
| Transformer `matchAlgorithm: 'v1'` default | Default is `'v3'` since v3.0. |
| `createdBundledHighlighter` (typo) | `createBundledHighlighter`, object argument. v4 blog says the typo was removed; the 4.6.0 types still declare a deprecated `CreatedBundledHighlighterOptions` alias. |
| Node 18 | v4 requires **Node >= 20** (`engines` in package.json). |
| JS engine is experimental / partial | Since 3.9.1 "all built-in languages are supported" (shiki.style). Uses the RegExp `v` flag (ES2024) when available, falls back to `u`. |
| `@shikijs/core` is self-contained | 4.0 split a leaner `@shikijs/primitive` out of it; core re-exports what you need. |
| one theme per render | `themes: { light, dark }` + `defaultColor` (`'light'` default, `false`, `'light-dark()'`), `colorsRendering`, `cssVariablePrefix`. |

## 3. Architecture in one screen

```
shiki                      meta package: bundles + re-exports (createHighlighter, codeToHtml shorthands,
                           bundledLanguages, bundledLanguagesInfo, bundledThemes, ...)
 ├─ shiki/core             = @shikijs/core: createHighlighterCore, codeToHtml(primitive, ...), transformers API
 │    └─ @shikijs/primitive  lean tokenizer/registry layer (4.0+)
 │    └─ @shikijs/vscode-textmate, hast-util-to-html
 ├─ shiki/engine/javascript = @shikijs/engine-javascript (oniguruma-to-es -> native RegExp, no wasm)
 ├─ shiki/engine/oniguruma  = @shikijs/engine-oniguruma (+ shiki/wasm: onig.wasm inlined base64)
 ├─ shiki/langs   = @shikijs/langs    one ESM file per grammar: export default [grammar objects]
 ├─ shiki/themes  = @shikijs/themes   one ESM file per theme:   export default theme object
 ├─ shiki/bundle/full   all langs + themes (6.4 MB min, 1.2 MB gzip, async chunks incl.)
 └─ shiki/bundle/web    web langs only (3.8 MB min, 695 KB gzip)
also: @shikijs/transformers, @shikijs/rehype, @shikijs/markdown-it, @shikijs/markdown-exit (4.0),
      @shikijs/stream + @shikijs/magic-move (4.2), @shikijs/twoslash, @shikijs/langs-precompiled
```

**Fine-grained** = use `createHighlighterCore` from core, pass an explicit
engine, and pass grammar/theme *modules* (or promises of them), never names:

```js
import { createHighlighterCore } from 'shiki/core';
import { createJavaScriptRegexEngine } from 'shiki/engine/javascript';

const highlighter = await createHighlighterCore({
  themes: [import('@shikijs/themes/github-light-default'), import('@shikijs/themes/github-dark-default')],
  langs: [import('@shikijs/langs/javascript')],
  engine: createJavaScriptRegexEngine({ forgiving: true }),
});
await highlighter.loadLanguage(import('@shikijs/langs/python'));   // later, on demand
const html = highlighter.codeToHtml(code, {
  lang: 'python',
  themes: { light: 'github-light-default', dark: 'github-dark-default' },
  defaultColor: false,
});
```

A grammar module's default export is an **array** (the grammar plus the
grammars it embeds, which it imports relatively: `vue.mjs` imports `./css.mjs`,
`./javascript.mjs`, ...). `loadLanguage(module.default)` registers all of them.
Alias files are one line: `export { default } from './shellscript.mjs'`.

## 4. How CourseForge uses Shiki

### Preview - `assets/js/core/highlight.js`

```js
import { createHighlighterCore } from 'shiki';            // import map -> vendor/shiki/core.js?v=...
import { createJavaScriptRegexEngine } from 'shiki/engine'; // -> vendor/shiki/engine-javascript.js?v=...
const THEMES = { light: 'github-light-default', dark: 'github-dark-default' };
// grammars/themes by URL relative to the module, re-stamped with stamped() from core/assets.js
const langsUrl = (file) => stamped(new URL(`../../vendor/shiki/langs/${file}.mjs`, import.meta.url).href);
...
createHighlighterCore({ themes: [light.default, dark.default], langs: [],
                        engine: createJavaScriptRegexEngine({ forgiving: true }) });
shiki.loadLanguage(module.default);                        // once per grammar id, promise cached
shiki.codeToHtml(code, { lang: id, themes: THEMES, defaultColor: false, structure: 'classic' });
DOMPurify.sanitize(markup, { HTML_INTEGRATION_POINTS: { 'annotation-xml': true } });
```

- The specifier `shiki` maps to **core**, not to the `shiki` meta package -
  so `createHighlighter`, `bundledLanguages`, shorthands do **not** exist there.
- Highlighter creation failure resets the promise (retry later); a failed
  grammar import is forgotten (retry later); unknown language -> `null` ->
  caller keeps the plain block.
- Results cached per `id + code` (120 entries) because the preview re-renders
  on every keystroke and tokenising is synchronous.
- `planBlock()` decides the grammar id from the fence info
  (`core/languages.js` `resolveLanguage`, 239 languages offered) or by
  detection (`core/detect.js`), and the header label - one decision for both.
- Theme switch costs nothing: `assets/css/editor.css` lines ~350-353 pick
  `var(--shiki-dark)` by default and `var(--shiki-light)` under
  `:root[data-theme="light"]`.

### Documentation site - `docs/build.mjs`

Runs in Node with the same vendored `core.js`, `engine-javascript.js`,
themes and 15 grammars; `createJavaScriptRegexEngine()` without `forgiving`;
`defaultColor: false`; then compacts each distinct inline style into a class.

### Published pages - `assets/bookstackdev/js/shiki/*`

Shipped to BookStack; loads the **meta package** `https://esm.sh/shiki@4`
(fallbacks jsDelivr `shiki@4/+esm`, unpkg `shiki@4/dist/index.mjs`) and the
engine from `https://esm.sh/shiki@4/engine/javascript` (and fallbacks). Floating
major, so it is on 4.6.0 now. Uses `createHighlighter({ themes, langs:
['plaintext'], engine })`, `loadLanguage(name)`, `bundledLanguages` /
`bundledLanguagesInfo` for alias resolution, `createJavaScriptRegexEngine({
forgiving: true, target: 'auto' })` (`target` still valid in 4.6, default
`'auto'`), `codeToHtml` with `themes: {light: 'one-light', dark:
'one-dark-pro'}`, `defaultColor: 'light'`, `cssVariablePrefix: '--shiki-'`.
`loader.js` still probes `mod.getHighlighter` as a fallback - dead code since
v3 (harmless; may be removed).

## 5. Measured gaps (2026-11-30)

1. **Bold/italic/underline tokens lose their style in the preview.** With
   `defaultColor: false`, Shiki 4.6 writes font styles only as variables:
   `<span style="--shiki-light:#1F2328;--shiki-light-font-weight:bold;--shiki-dark:#E6EDF3;--shiki-dark-font-weight:bold">**bold**</span>`
   (output of the vendored files). `editor.css` maps only `color`. The two
   GitHub themes use `fontStyle` bold/italic/underline/strikethrough (Markdown
   emphasis, headings, some markup scopes). Fix in `assets/css/editor.css`:

   ```css
   .prose .shiki span {
     font-style: var(--shiki-dark-font-style, inherit);
     font-weight: var(--shiki-dark-font-weight, inherit);
     text-decoration: var(--shiki-dark-text-decoration, inherit);
   }
   :root[data-theme="light"] .prose .shiki span {
     font-style: var(--shiki-light-font-style, inherit);
     font-weight: var(--shiki-light-font-weight, inherit);
     text-decoration: var(--shiki-light-text-decoration, inherit);
   }
   ```

   This is exactly what `docs/theme/site.css` (lines ~384-388) already does for
   the documentation site (font-style and font-weight; it omits
   text-decoration), and `bookstackdev/css/shiki-highlight.css` does for dark.
   Only the editor preview lacks it.
2. **Grammar dependencies are fetched unstamped.** `highlight.js` stamps the
   grammar it imports (`vue.mjs?v=5.4.0`), but that file's own
   `import css from './css.mjs'` resolves without the query. Under the
   year-long `immutable` caching of `assets/vendor/`, a browser can combine a
   new top-level grammar with an older cached embedded grammar after an update,
   until the cache expires. Low impact (grammars rarely change incompatibly);
   documented so nobody is surprised. No fix without rewriting grammar files.
3. The engine is created with `forgiving: true`: a pattern the JS engine
   cannot express is skipped silently, so highlighting can differ subtly from
   VS Code. Since 3.9.1 all bundled grammars are supported, so this is a
   safety net, not a known issue.

## 6. Pitfalls

- `import { createHighlighter } from 'shiki'` in CourseForge code fails - the
  map points `shiki` at core. Use `createHighlighterCore`.
- Never pass a language *name* to `loadLanguage` with core - pass the module's
  default export (array). Names only work with the bundled `shiki` package;
  with the vendored core, `loadLanguage('python')` fails with an unhelpful
  `TypeError: Cannot read properties of undefined (reading 'split')` (measured).
- `codeToHtml` throws for a language that is not loaded
  (`ShikiError: Language \`python\` not found, you may need to load it first`)
  - load first. `text`/`plaintext`/`txt`/`plain` and `ansi` are special
  languages that need no grammar.
- `defaultColor: false` means no `color:` at all - without the CSS the block
  is uncoloured, not "light".
- `structure: 'inline'` drops `<pre>`/`<code>` and default colours; the
  preview depends on `'classic'`.
- `tabindex: 0` is on `<pre>` by default (keyboard scrolling); `docs/build.mjs`
  relies on that exact string when it compacts the `<pre>`.
- Highlighting long lines: `tokenizeTimeLimit` defaults to 500 ms per line,
  `tokenizeMaxLineLength` 0 (no limit).
- Highlighted HTML still goes through DOMPurify (`highlight.js`); keep that.
- Do not add `@shikijs/langs/index.mjs`: it imports every grammar at once.
- The JS engine needs no `.wasm`; switching to Oniguruma would need
  `onig.wasm` served with `application/wasm`, which shared PHP hosts get wrong -
  the reason the JS engine was chosen.

## 7. Updating next time (full procedure in references/migration-and-vendoring.md)

1. `npm view shiki dist-tags` and `npm view @shikijs/core time --json`.
2. Read every release since 4.6.0: `gh api repos/shikijs/shiki/releases --jq '.[] | .tag_name'`,
   then `gh api repos/shikijs/shiki/releases/tags/vX.Y.Z --jq .body`; for a
   major also `https://shiki.style/blog/vN`.
3. Build `core.js`: in a scratch dir `npm i @shikijs/core@X.Y.Z esbuild`, then
   `npx esbuild node_modules/@shikijs/core/dist/index.mjs --bundle --format=esm --minify --target=es2022 --platform=browser --outfile=core.js`,
   prepend `/* @shikijs/core@X.Y.Z, bundled with esbuild (see VENDOR.md) */`.
   (Rebuilding 4.6.0 this way on 2026-11-30 gave a file 44 bytes different
   from the vendored one: transitive `^` dependencies float. Expected.)
4. Engine: download `https://esm.sh/@shikijs/engine-javascript@X.Y.Z/es2022/engine-javascript.bundle.mjs`
   and delete its last line `//# sourceMappingURL=engine-javascript.bundle.mjs.map`
   (the vendored 4.6.0 file is that download minus exactly this line).
   Alternative: bundle it with esbuild like core.
5. Grammars: `npm pack @shikijs/langs@X.Y.Z`, copy `package/dist/*.mjs`
   except `index.mjs` into `assets/vendor/shiki/langs/` (replace the directory:
   removed grammars must go). Themes: `npm pack @shikijs/themes@X.Y.Z`, copy the
   two `github-*-default.mjs`.
6. `node .claude/skills/shiki-4/scripts/check-vendor.mjs assets/vendor/shiki <langs package dir>`.
7. Check `core/languages.js`: every id it maps to must exist as a file (a
   renamed/removed grammar shows up as "missing"); new grammars may be worth
   offering.
8. Open the preview with blocks in several languages, both themes.
9. Update VENDOR.md (versions, counts, the esbuild note), this skill.

## Sources (all checked 2026-11-30)

- npm: https://www.npmjs.com/package/shiki , https://www.npmjs.com/package/@shikijs/core (`npm view ... dist-tags`, `time`)
- Releases: https://github.com/shikijs/shiki/releases/tag/v4.6.0 , .../v4.5.0 , .../v4.4.0 , .../v4.2.0 , .../v4.0.0
- v4 blog: https://shiki.style/blog/v4 ; v3: https://shiki.style/blog/v3 ; v2: https://shiki.style/blog/v2
- Bundles / fine-grained: https://shiki.style/guide/bundles
- Regex engines: https://shiki.style/guide/regex-engines ; compat table: https://shiki.style/references/engine-js-compat
- Dual themes: https://shiki.style/guide/dual-themes
- Types quoted from the unpacked `@shikijs/types@4.6.0` (`dist/index.d.mts`) and `@shikijs/engine-javascript@4.6.0` (`dist/engine-compile-*.d.mts`)
- esm.sh engine bundle: https://esm.sh/@shikijs/engine-javascript@4.6.0/es2022/engine-javascript.bundle.mjs
