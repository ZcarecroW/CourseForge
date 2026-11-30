# Shiki: v1 -> v4 changes, 4.x log, and re-vendoring (checked 2026-11-30)

## Timeline (npm publish dates)

| Version | Date | Gist |
|---|---|---|
| 1.0.0 | 2024-02-07 | shikiji merged back into shiki: `@shikijs/core`, hast output, transformers [gist from memory; date from npm] |
| 1.15.0 | 2024-08-30 | JavaScript RegExp engine introduced |
| 1.25.0 / 1.26.0 / 1.27.0 | 2025-01-02 / -03 / -14 | themes and langs split into `@shikijs/themes` / `@shikijs/langs`; precompiled langs package; `shiki-codegen` |
| 2.0.0 | 2025-01-20 | no hard breaks; deprecated APIs now warn |
| 3.0.0 | 2025-02-18 | deprecated APIs removed |
| 3.9.1 | 2025-08-01 | JS engine supports all built-in languages (shiki.style) |
| 3.23.0 | 2026-02-25 | last 3.x |
| 4.0.0 | 2026-02-27 | Node 20+, remaining deprecated APIs removed, `@shikijs/primitive`, `@shikijs/markdown-exit` |
| 4.1.0 | 2026-05-19 | twoslash fix |
| 4.2.0 | 2026-06-03 | `@shikijs/stream`, `@shikijs/magic-move` |
| 4.3.0 / 4.3.1 | 2026-06-25 / 07-03 | stream: svelte renderer |
| 4.4.0 - 4.4.3 | 2026-07-31 - 08-10 | grammars and themes updated; yaml guessed from front matter |
| 4.5.0 | 2026-10-01 | `codeToANSI` colour level; `transformerRenderLineNumber`; engine-js perf; primitive fixes (wasm memory, injection dedupe) |
| 4.6.0 | 2026-11-02 | injections loaded after their target grammar now applied; rehype cache-key fix; linear-time decorations; Oniguruma wasm gzip + async |

## v2 (2025-01-20) - deprecations (removed in v3)

From https://shiki.style/blog/v2:

- `getHighlighter` -> `createHighlighter` (rename).
- `loadWasm` from `shiki` -> from `shiki/engine/oniguruma`.
- `loadWasm` option of `createHighlighterCore` -> `engine: createOnigurumaEngine(import('shiki/wasm'))`.
- `@shikijs/core` no longer contains the engines: `createJavaScriptRegexEngine`
  from `@shikijs/engine-javascript` (= `shiki/engine/javascript`),
  `createOnigurumaEngine` from `@shikijs/engine-oniguruma`.
- `@shikijs/core/wasm-inline` -> `@shikijs/engine-oniguruma/wasm-inline`.
- `FontStyle`, `StackElementMetadata` -> from `@shikijs/vscode-textmate`.
- `@shikijs/compat` deprecated.
- `createdBundledHighlighter` takes a single object argument.
- Transformer `matchAlgorithm` default to change `v1` -> `v3`.
- `enableDeprecationWarnings(true, true)` from `shiki/core` throws on
  deprecated use; `enableDeprecationWarnings(false)` silences.

## v3 (2025-02-18)

From https://shiki.style/blog/v3: all of the above enforced - the APIs are
gone; `matchAlgorithm` default is `v3`. Code still using `getHighlighter`,
`loadWasm`, or engines from core breaks at import or call time.

## v4 (2026-02-27)

From https://shiki.style/blog/v4 and the v4.0.0 release:

- Node.js **20** or later (`engines.node >= 20` in every package).
- Removed: misspelled `createdBundledHighlighter` (use
  `createBundledHighlighter`), misspelled type `CreatedBundledHighlighterOptions`
  (use `CreateBundledHighlighterOptions`), `TwoslashFloatingVue`'s singular
  `theme` option (use `themes`), CSS class `twoslash-query-presisted` (use
  `twoslash-query-persisted`). Note: `@shikijs/types@4.6.0` still declares
  `CreatedBundledHighlighterOptions` as a `@deprecated` alias - harmless.
- New: `@shikijs/primitive` (leaner layer that `@shikijs/core` now depends on),
  `@shikijs/markdown-exit`.
- The blog states the policy: features in minors, majors only remove
  deprecated APIs.

CourseForge impact of v4: none in the preview (it never used removed APIs).
BookStackDev's `loader.js` still has a `getHighlighter` fallback branch that
can never succeed - dead code.

## What an old integration has to change (checklist)

```diff
- import { getHighlighter } from 'shiki'
+ import { createHighlighter } from 'shiki'

- import { createHighlighterCore, loadWasm } from 'shiki/core'
- await loadWasm(import('shiki/wasm'))
- const h = await createHighlighterCore({ themes, langs })
+ import { createHighlighterCore } from 'shiki/core'
+ import { createOnigurumaEngine } from 'shiki/engine/oniguruma'
+ const h = await createHighlighterCore({ themes, langs, engine: createOnigurumaEngine(import('shiki/wasm')) })

- import { createJavaScriptRegexEngine } from '@shikijs/core'
+ import { createJavaScriptRegexEngine } from '@shikijs/engine-javascript'   // or 'shiki/engine/javascript'

- import x from 'shiki/langs/javascript.mjs'
+ import x from '@shikijs/langs/javascript'   // or 'shiki/langs/javascript.mjs' via the ./* export
```

## Re-vendoring procedure (for CourseForge, no build step at runtime)

Do the work in the session scratchpad; never run anything from inside an
unpacked package. Example for version `X.Y.Z`:

```bash
V=X.Y.Z
W=<scratchpad>/shiki-$V && mkdir -p "$W/build" && cd "$W"
npm view shiki dist-tags                     # confirm $V is latest

# 1. core.js - @shikijs/core and its deps bundled into one ES module
cd "$W/build" && npm init -y >/dev/null
npm i --no-audit --no-fund @shikijs/core@$V esbuild
npx esbuild node_modules/@shikijs/core/dist/index.mjs --bundle --format=esm \
  --minify --target=es2022 --platform=browser --outfile=core.raw.js
{ echo "/* @shikijs/core@$V, bundled with esbuild (see VENDOR.md) */"; cat core.raw.js; } > core.js
grep -c 'process.env' core.js    # expect 1 (vscode-textmate's guarded debug flag)
grep -c 'sourceMappingURL' core.js   # expect 0 (esbuild writes none without --sourcemap)

# 2. engine-javascript.js - esm.sh's browser bundle, minus its sourcemap line
curl -sfo engine.raw.js "https://esm.sh/@shikijs/engine-javascript@$V/es2022/engine-javascript.bundle.mjs"
head -c 60 engine.raw.js         # "/* esm.sh - @shikijs/engine-javascript@X.Y.Z */"
grep -v '^//# sourceMappingURL=' engine.raw.js > engine-javascript.js
#    alternative if esm.sh changes: npm i @shikijs/engine-javascript@$V and bundle it like core

# 3. grammars and themes - the published files, untransformed
cd "$W" && npm pack @shikijs/langs@$V @shikijs/themes@$V
mkdir -p langs themes && tar xzf shikijs-langs-$V.tgz -C langs && tar xzf shikijs-themes-$V.tgz -C themes
```

Then copy into the project (replace, do not merge):

```bash
P=<project>/assets/vendor/shiki
cp "$W/build/core.js" "$W/build/engine-javascript.js" "$P/"
rm -rf "$P/langs" && mkdir "$P/langs"
for f in "$W"/langs/package/dist/*.mjs; do [ "$(basename "$f")" = index.mjs ] || cp "$f" "$P/langs/"; done
cp "$W"/themes/package/dist/github-light-default.mjs "$W"/themes/package/dist/github-dark-default.mjs "$P/themes/"
node <project>/.claude/skills/shiki-4/scripts/check-vendor.mjs "$P" "$W/langs/package"
```

Expected output on 4.6.0 (2026-11-30):

```
core.js header:              /* @shikijs/core@4.6.0, bundled with esbuild (see VENDOR.md) */
engine-javascript.js header: /* esm.sh - @shikijs/engine-javascript@4.6.0 */
langs: 360 files (100 pure aliases), index.mjs present: false
themes: github-dark-default.mjs, github-light-default.mjs
non-relative imports in langs/themes: 0
files with a sourceMappingURL comment: 0
process.env references in core.js: 1 (expected: 1, guarded by typeof process)
vs package: 360 expected, missing 0 [], extra 0 []
javascript/python/vue/markdown/php/shellscript: ok
```

Why core is built with esbuild and not taken from esm.sh: VENDOR.md records
that from 4.6 esm.sh inlined a Node `process` shim into the core bundle (21 KB
a browser never runs). Why the engine still comes from esm.sh: it was fine
there; either source is acceptable as long as the result is one
dependency-free ES module exporting `createJavaScriptRegexEngine`.

Rebuilding 4.6.0 with esbuild 0.28.2 on 2026-11-30 produced a file that
differs from the vendored one by 44 bytes (different patch versions of
transitive `^` dependencies such as `hast-util-to-html` / property tables).
Byte-identical rebuilds are not expected; behaviour is.

After copying:

1. `assets/js/core/languages.js` - every grammar id it maps must exist in
   `langs/`. A grammar renamed or dropped upstream shows up as a block that
   stays plain (`[CourseForge] no highlighting for "<id>"` in the console).
   New upstream grammars can be added to the table.
2. `docs/build.mjs` uses 15 grammars by name - same check.
3. Open the preview with fenced blocks in several languages; toggle the
   theme; check bold/italic in a Markdown block.
4. VENDOR.md: version column (4 rows), langs count, anything said about
   esbuild/esm.sh; the weight table if sizes moved.
5. `php tools/assets.php` restamps `index.html` (the import-map entries for
   `shiki` and `shiki/engine` carry `?v=`).
6. Update this skill (versions table, timeline, sources dates).

## BookStackDev side

`assets/bookstackdev/js/shiki/config.js` pins the CDN to the major (`shiki@4`).
When a v5 appears: read its blog post, test with an explicit
`https://esm.sh/shiki@5` in a BookStack sandbox, then bump `config.js` (three
URL lists) and the `shikiUrl` default in `milelo.de_bookstack.js`. The comment
at the top of `config.js` records the date the majors were last checked
(2026-09-02 at the time of writing - update it).
