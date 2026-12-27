---
name: mermaid-12
description: Mermaid (diagrams from text) as CourseForge runs it on 2026-12-27 - mermaid 12.4.1 (released 2026-12-01, the last 12.x; 13.0.0 of 2026-12-16 is a ground-up rewrite, assessed and deliberately not adopted yet), vendored as the ES build `assets/vendor/mermaid/mermaid.esm.min.mjs` plus its whole chunk directory `chunks/mermaid.esm.min/` (109 files), imported on the first diagram by assets/js/core/diagrams.js and loaded from the jsDelivr `mermaid@12` CDN by the BookStack-side assets/bookstackdev/js/mermaid-render.js. Covers every v11 -> v12 breaking change (ES2024 / Safari 17.4 floor, ELK bundled and default, redux-color theme and neo look as per-diagram defaults, defaultRenderer removed, layout internals removed), new diagram types and layouts up to 12.4 (usecase-beta, agentflow, swimlane-beta, venn-beta, wardley-beta, railroad-*, grid and layered layouts), the API (initialize, render, run, parse, detectType, registerLayoutLoaders), config resolution and front matter, securityLevel and sanitising, themes and dark mode, the exact chunk-vendoring and verification procedure with scripts, and the measured pitfalls (a global layout 'dagre' also re-lays out mindmaps and swimlanes; KaTeX labels are stripped by the preview's sanitiser; label `<img>` survives). Load it before editing assets/js/core/diagrams.js, assets/js/core/enhance.js (diagram slots), assets/bookstackdev/js/mermaid-render.js, the Mermaid detection regexes in assets/bookstackdev/js/shiki/languages.js or milelo.de_bookstack.js, the mermaid rows of assets/vendor/VENDOR.md, assets/vendor/mermaid/**, assets/css/editor.css `.cf-diagram`, the "Mermaid diagrams" prompt text in config/defaults.json, and whenever a task mentions Mermaid, mermaid.esm.min.mjs, flowchart, sequenceDiagram, mindmap, swimlane, ELK, dagre, cose-bilkent, layout/look/theme, securityLevel, front matter `config:`, or updating Mermaid. Training data from before late 2026 is wrong about v12; re-verify with the URLs in Sources.
---

# Mermaid 12 in CourseForge - state of 2026-11-30

Everything below was checked on **2026-11-30** against the npm registry, the
GitHub releases of `mermaid-js/mermaid`, the docs in the repository at tag
`mermaid@12.4.0`, the unpacked 12.3.0 and 12.4.0 tarballs, and by rendering
with the vendored build in a browser. Anything marked **[unverified]** was not
confirmed that day.

More detail:

- [references/release-notes-12.md](references/release-notes-12.md) - 12.0.0 to
  12.4.0 condensed, security advisories, what each means for CourseForge.
- [references/mermaid-13-assessment.md](references/mermaid-13-assessment.md) -
  Mermaid 13.0.0 read from the packages on 2026-12-27: dist layout for an
  offline vendor, API/config/theme/layout changes, plugins, security, SVG
  changes, open issues, and the exact recipe for the move. Read before any
  13.x work.
- [references/vendoring.md](references/vendoring.md) - the exact update
  procedure, the 12.3.0 -> 12.4.0 file diff, sizes, and the browser check.
- [references/config-and-api.md](references/config-and-api.md) - API
  signatures, config keys, resolution order, layouts, diagram keywords, themes.
- `scripts/check-dist.mjs` - file count, non-relative imports, sourcemap
  comments, core/per-diagram sizes, registered layouts (read-only).
- `scripts/serve.mjs` + `scripts/render-check.html` - render a fixed set of
  diagrams with the vendored build and the preview's config and sanitiser.

---

## 1. Versions (verified 2026-12-27)

| Package | Version | Released | Notes |
|---|---|---|---|
| `mermaid` | **12.4.1** | 2026-12-01 | vendored from the npm tarball; the last 12.x. Fixes a **hang** in state, flowchart, ER and class diagrams when a container is nested in itself or a class shares its namespace's name - reachable by AI-written source |
| `mermaid` 12.4.0 | previous vendored | 2026-11-27 | |
| `mermaid` 13.0.0 | npm `latest` since 2026-12-16 | 2026-12-16 | ground-up rewrite; **not vendored** - changes how published diagrams look (layout engine, curves, edge labels, font, theme names) while BookStack still loads `mermaid@12`; no 13.0.1 yet. See references/mermaid-13-assessment.md |
| `@mermaid-js/layout-elk` | 1.0.2 | 2026-11-03 | not needed: ELK is inside mermaid 12 |
| `@mermaid-js/tiny` | 12.4.0 | 2026-11-27 | IIFE without ELK/mindmap/architecture/KaTeX |
| DOMPurify bundled *inside* mermaid 12.4 | 3.4.17 | | Mermaid's own sanitiser; separate from `assets/vendor/purify.es.mjs` |

Check again with `npm view mermaid dist-tags` and `npm view mermaid time --json`.

## 2. If your training data predates v12, these are wrong

| You may remember | True for 12.x |
|---|---|
| dagre is the default layout | **ELK** is bundled and the global default (`layout: "elk"` in the default config). `dagre` still exists and is what CourseForge pins. |
| `@mermaid-js/layout-elk` must be installed and registered | Not needed; `registerLayoutLoaders(elkLayouts)` still works but is redundant. Only the tiny build needs it. |
| default theme `default`, look `classic` | Per-diagram defaults: `redux-color` theme + `neo` look for flowchart, class, state, ER, requirement, sequence, usecase, swimlane, venn, agentflow. Everything else still `default`/`classic`. |
| `flowchart: { defaultRenderer: 'elk' }` | **Removed** in 12.0 (ignored, not rejected). Use top-level `layout`. |
| Browsers back to ~2020 | Bundles target **ES2024**; supported floor **Safari 17.4**. Node 22.12+ for the package. |
| `mermaid.min.js` (IIFE) is the cheap way to self-host | It inlines ELK: 5.5-5.8 MB whatever the diagram. The ES build + chunks loads ~737 KB core and then only what the diagram needs. |
| `%%{init: ...}%%` directives | Deprecated since 10.5 (still parsed). Use YAML front matter `config:`. |
| `flowchart.htmlLabels` | Deprecated; root-level `htmlLabels` wins. |
| `flowchart.wrappingWidth` 200, no min width | 12.x defaults `wrappingWidth: 120`, `minNodeWidth: 120` (verified in the 12.4 default config). |
| `look` is global only | `theme`, `look`, `layout` can be scoped per diagram type: `initialize({ flowchart: { look: 'handDrawn' } })`. |
| Diagram types end at ~architecture-beta | 12.4 detectors also know `usecase-beta`, `agentflow` (and `agentflow-beta`), `swimlane-beta`, `venn-beta`, `wardley-beta`, `cynefin-beta`, `ishikawa`, `eventmodeling`, `treeView-beta`, `railroad-beta`, `railroad-abnf-beta`, `railroad-ebnf-beta`, `railroad-peg-beta`. |
| Layouts: dagre, elk | 12.4 registers `elk` (+ `elk.stress`, `elk.force`, `elk.mrtree`, `elk.sporeOverlap`, `elk.box`, `elk.rectpacking`), `dagre`, `swimlane`, **`grid`** (12.4), **`layered`** (beta, 12.4), `cose-bilkent`. `tidy-tree` is a separate package. |

## 3. How CourseForge uses Mermaid

**Preview (the editor):** `assets/js/core/markdown.js` turns a ```` ```mermaid ````
fence into a `div.cf-diagram` holding the source as text;
`assets/js/core/enhance.js` finds unrendered slots and calls
`renderDiagram(source, theme)` from `assets/js/core/diagrams.js`, which:

1. imports `../../vendor/mermaid/mermaid.esm.min.mjs` on the first diagram,
   URL built with `new URL(..., import.meta.url)` and stamped with `?v=` by
   `stamped()` (`core/assets.js`) - the import map cannot reach it because the
   import is dynamic by URL. The chunks are imported relatively from the entry,
   unstamped, which is safe because their names carry a content hash.
2. `mermaid.initialize()` again whenever the theme changes (`configure()`).
3. `mermaid.render('cf-diagram-N', source)` - results cached by theme+source
   (60 entries), parse failures cached too.
4. sanitises the returned SVG a second time with the vendored DOMPurify:
   `USE_PROFILES {svg, svgFilters, html}`, `ADD_TAGS ['foreignObject']`,
   `HTML_INTEGRATION_POINTS {foreignobject, annotation-xml}`.

`enhance.js` `resetDiagrams()` marks rendered diagrams for redraw on a theme
switch - only diagrams, since Shiki carries both palettes and MathJax draws in
`currentColor`.

**Published pages (BookStack):** `assets/bookstackdev/js/mermaid-render.js` is
shipped to a BookStack instance and imports Mermaid from
`https://cdn.jsdelivr.net/npm/mermaid@12/dist/mermaid.esm.min.mjs` (falling back
to esm.sh and unpkg) - a **floating major**, so it is already on 12.4.0. It uses
`mermaid.run({ nodes: [el] })` per diagram, strict security, and redraws from
`data-original-code` on `milelo-theme-change`.

**The prompt library** (`config/defaults.json`, "Mermaid diagrams" detail) tells
the AI to use a ```` ```mermaid ```` fence and types such as flowchart,
sequenceDiagram, stateDiagram-v2, erDiagram, classDiagram, mindmap or gantt.

### The configuration both integrations pin (as of 2026-11-30)

`core/diagrams.js` lines ~70-92:

```js
mermaid.initialize({
  startOnLoad: false,
  securityLevel: 'strict',           // labels sanitised, no click handlers
  suppressErrorRendering: true,      // a failed parse must not inject its own SVG
  layout: 'dagre',                   // 11.x default, not ELK
  look: 'classic',                   // 11.x default, not neo
  flowchart: { minNodeWidth: 0, wrappingWidth: 200 },  // 11.x geometry
  theme: theme === 'light' ? 'default' : 'dark',
  fontFamily: token('--font'),
  themeVariables: { background: 'transparent', primaryTextColor: token('--text'), lineColor: token('--text-dim') },
});
```

`mermaid-render.js` `BASE_CONFIG` sets the same `layout`/`look`/`flowchart`
values plus `useMaxWidth: false`, `htmlLabels: true` (deprecated location),
`nodeSpacing: 30`, `rankSpacing: 50`.

### Measured problem with that pin (fix recommended)

Rendering the vendored 12.4.0 with exactly this config (browser, 2026-11-30):

| Diagram | Layout actually used | Before the v12 pin (11.x, no `layout` set) |
|---|---|---|
| flowchart, state, class, ER | dagre (intended) | dagre |
| **mindmap** | **dagre** - `cose-bilkent` chunk never fetched | cose-bilkent |
| **swimlane-beta** | **dagre** - lanes drawn as plain subgraph boxes, `swimlanes-*` chunk never fetched | swimlane |

Why: a value passed to `initialize()` outranks a diagram type's own default
(resolution order in section 5). The mindmap DB uses cose-bilkent only when
*no* layout is user-defined; swimlane's default `layout: 'swimlane'` lives in
its config section. Scoping fixes both, verified by the chunks fetched:

```js
mermaid.initialize({
  // ...everything above, plus:
  mindmap: { layout: 'cose-bilkent' },   // fetched cose-bilkent-*.mjs again
  swimlane: { layout: 'swimlane' },      // fetched swimlanes-*.mjs, lanes drawn as lanes
});
```

Add the same two keys to `BASE_CONFIG` in `mermaid-render.js`. Mermaid 11
ignores unknown sections [unverified for 11.x specifically, but unknown keys
are not validated against a schema at initialize].

## 4. API (12.4, from `dist/mermaid.d.ts`)

```ts
mermaid.initialize(config: MermaidConfig): void
mermaid.render(id: string, text: string, container?: Element)
  : Promise<{ svg: string; diagramType: string; bindFunctions?: (el: Element) => void }>
mermaid.run(options?: { querySelector?: string; nodes?: ArrayLike<HTMLElement>;
                        postRenderCallback?: (id: string) => unknown; suppressErrors?: boolean }): Promise<void>
mermaid.parse(text: string, options?: { suppressErrors?: boolean })
  : Promise<{ diagramType: string; config: MermaidConfig } | false>   // false only with suppressErrors
mermaid.detectType(text: string, config?): string     // 'flowchart-v2', 'sequence', 'mindmap', ...
mermaid.registerLayoutLoaders(loaders: { name: string; loader: () => Promise<...>; algorithm?: string }[]): void
mermaid.registerIconPacks(packs): void
mermaid.registerExternalDiagrams(diagrams, opts?): Promise<void>
mermaid.getRegisteredDiagramsMetadata(): { id: string }[]
mermaid.setParseErrorHandler(fn); mermaid.contentLoaded(); mermaid.init()   // init is deprecated
```

- The module's **default export** is the API object (`(await import(url)).default`).
  There is no `mermaid.version` on it (checked: `undefined`); read the version
  from the `infoDiagram-*.mjs` chunk (`version:"12.4.0"`) or render `info`.
- `render()` rejects on a parse error; the error object carries the message in
  `.str` (CourseForge's `reason()` reads `error.str ?? error.message`).
- `render()` ids must be unique per call; CourseForge uses a counter.
- `bindFunctions` only matters with `securityLevel: 'loose'` (click handlers).
- With `suppressErrorRendering: true` no "Syntax error" SVG is inserted into
  the page; 12.1 made that error SVG show the real message, which CourseForge
  does not use (it shows the thrown message itself).

## 5. Config, front matter, resolution order

Highest priority first (docs, `config/theming.md` "Per-diagram defaults"):

1. the diagram's own front matter `config:` (or a deprecated `%%{init}%%` directive)
2. `mermaid.initialize()`
3. the diagram type's default (e.g. `flowchart: { theme: 'redux-color', look: 'neo' }`, `swimlane: { layout: 'swimlane' }`, `state: { layout: 'elk' }`)
4. the global default (`theme: 'default'`, `look: 'classic'`, `layout: 'elk'`)

Within layers 1 and 2 a value scoped to a diagram type beats the global one set
alongside it. The docs page contradicts itself about the global default layout
(it says `dagre` in one place); the 12.4 default config object says
`layout:"elk"`, and `layouts.md` says ELK - trust the code.

Front matter, written by the author (here: the AI) at the top of the block:

```mermaid
---
title: Order flow
config:
  layout: elk          # or dagre | grid | layered | elk.mrtree ...
  look: neo
  theme: neutral
  flowchart:
    curve: linear
---
flowchart LR
  A --> B
```

**Secure keys** cannot be overridden by front matter or directives (12.4 default
`secure` list): `secure`, `securityLevel`, `startOnLoad`, `maxTextSize`,
`suppressErrorRendering`, `maxEdges`. So an AI-written diagram cannot loosen
`securityLevel: 'strict'` - but it **can** change theme, look, layout (including
`layout: elk`, which fetches the 1.6 MB ELK chunk), fonts and `themeCSS`.

`maxTextSize` default 50000 characters, `maxEdges` 500.

The docs say "the initialize call is applied only once"; in practice calling it
again replaces the site config and both CourseForge integrations rely on that
for the theme switch (works on 12.4 - the render check above re-initialises).

## 6. Security

- `securityLevel` values: `strict` (default: label HTML is sanitised by
  Mermaid's own DOMPurify, click/`call` disabled), `antiscript`, `loose`,
  `sandbox` (renders into an iframe; returns different markup - do not use with
  the CourseForge DOMPurify pass). Keep `strict`.
- `strict` does **not** mean "no HTML": Mermaid 12.4 still emits sanitised HTML
  inside `<foreignObject>`. Measured: a label `<img src=x onerror=alert(1)>`
  comes out as `<img src="x">` (handler gone), survives the preview's second
  pass, and the browser **requests `x`**. Not script execution, but an
  AI-written diagram can make the preview (and a published page) fetch any
  URL. If that matters, add `FORBID_TAGS: ['img']` (or a hook that allows only
  `data:`/same-origin) in `diagrams.js` - check icon/image node shapes first.
- `click A "javascript:..."` is dropped under strict (verified).
- KaTeX in labels (`"$$x^2$$"`) renders as MathML inside the SVG (fetches the
  `katex-*.mjs` chunk); the preview's DOMPurify pass has no `mathMl` profile, so
  the `<math>` element is **removed** (measured raw 1 / clean 0). BookStack
  shows it, the preview does not. Adding `mathMl: true` to `USE_PROFILES` is the
  likely fix [untested].
- Security advisories (GitHub, checked 2026-11-30): the newest were published
  2026-08-04 and are patched in 11.16.1 / 10.9.8; none affect 12.x. 12.3.0
  bumped the bundled DOMPurify to 3.4.17 (GHSA-55q2-fjhq-7xh7,
  GHSA-6688-9rhm-gjv2); 12.1.0 removed vulnerable `lodash-es@4.17.23`; 12.4.0 has
  no security fixes. List: `gh api repos/mermaid-js/mermaid/security-advisories`.
- Treat every diagram source as untrusted: it is AI-written. Never switch to
  `loose` to make clicks work.

## 7. Themes and dark mode

Themes in 12.4: `default`, `base`, `dark`, `forest`, `neutral`, `neo`,
`neo-dark`, `redux`, `redux-dark`, `redux-color`, `redux-dark-color`, `null`.
Unknown names now resolve to `default` (12.0). Looks: `classic`, `handDrawn`,
`neo`.

- **Mermaid sets a font size and measures in the same task.** Any CSS that turns
  that change into a transition makes it read the old size: the usual
  `transition-duration: 0.01ms` for people who prefer less motion did (every
  property is in `transition-property` by default), and diagrams came out at a
  tenth of their size. `base.css` says `transition: none` there since 5.6.
- Mermaid resolves the palette at initialise time: a theme change means
  `initialize()` again and re-rendering. CourseForge caches by theme+source, so
  both palettes stay cached.
- The docs say only `base` is meant to be customised through
  `themeVariables`; CourseForge overrides three variables
  (`background`, `primaryTextColor`, `lineColor`) on `default`/`dark`, read from
  `tokens.css` via `getComputedStyle`. Re-check visually after an update.
- `mermaid-render.js` accepts only `default|dark|neutral|forest|base` from its
  config; `neo`/`redux*` would fall back - extend `THEMES` there if wanted.
- `darkMode: true` adjusts derived colours for dark backgrounds; CourseForge uses
  the `dark` theme instead.
- Because the theme is set in `initialize()` (layer 2) it beats the
  `redux-color` per-diagram defaults (layer 3) - verified: flowchart and swimlane
  render in the `default` palette.

## 8. Vendoring - short version (full: references/vendoring.md)

1. `npm view mermaid dist-tags` - take `latest`, never `next`/`alpha`/`v13-alpha`.
2. Read the release notes for every version since the vendored one:
   `gh api repos/mermaid-js/mermaid/releases/tags/mermaid@X.Y.Z --jq .body`.
3. In a scratch dir: `npm pack mermaid@X.Y.Z`, `tar xzf mermaid-X.Y.Z.tgz`.
4. `node .claude/skills/mermaid-12/scripts/check-dist.mjs <scratch>/package/dist`
   - expect `non-relative import specifiers: 0` and
   `files with a sourceMappingURL comment: 0` (true for 12.3.0 and 12.4.0: the
   `.map` files are published but no comment points at them).
5. Replace **the whole** `assets/vendor/mermaid/chunks/mermaid.esm.min/` with the
   `.mjs` files only (no `.map`), and `mermaid.esm.min.mjs`. Delete the old
   chunks: hashes change, and stale files are dead weight (12.3 -> 12.4 removed
   58 names and added 61).
6. Run `check-dist.mjs` on `assets/vendor/mermaid` - same output as step 4.
7. Browser check with `scripts/serve.mjs` + `scripts/render-check.html`.
8. Update `assets/vendor/VENDOR.md` (version, file count, sizes if they moved),
   the comments in `diagrams.js` if sizes are quoted, and this skill.
9. `php tools/assets.php` restamps `index.html` at release time; the chunk names
   need no stamp.

## 9. Pitfalls

- **Never vendor only the entry.** It statically imports ~18 chunks and
  dynamically imports one chunk per diagram type and per layout; a missing file
  is a failed dynamic import, reported by `diagrams.js` as "Mermaid could not be
  loaded" or a per-diagram error.
- **Never mix chunk directories of two versions.** Names are content hashes;
  the entry only knows its own.
- The ES build is **not** importable through a bare specifier here - there is no
  `mermaid` entry in the import map; `diagrams.js` imports it by URL.
- Vite's `es-module-lexer` rejects `dist/mermaid.esm.min.mjs` since 12.0
  (release notes); irrelevant to CourseForge (no bundler), relevant if a
  tool ever parses it.
- `layout: elk` in front matter is honoured despite the pin - by design: the
  author asked for it. It costs a 1.64 MB (518 KB gzip) chunk.
- The `MERMAID_START` regex in `assets/bookstackdev/js/shiki/languages.js` and
  `MERMAID_RE` in `assets/bookstackdev/js/milelo.de_bookstack.js` (fallback
  detection for unlabelled blocks) predate 12.x: they require `-beta` on
  `sankey|xychart|block|packet|architecture|radar|treemap` (12.4 accepts most
  without it), lack `usecase-beta`, `agentflow`, `swimlane-beta`, `venn-beta`,
  `wardley-beta`, `cynefin-beta`, `ishikawa`, `eventmodeling`, `treeView-beta`,
  `railroad*-beta`, and do not allow a leading `---` front-matter block. See
  references/config-and-api.md for the 12.4 detector list.
- `flowchart.htmlLabels` (mermaid-render.js) is deprecated - use root `htmlLabels`.
- Re-initialising does not redraw anything by itself; both integrations redraw
  explicitly.
- Rendering measures text in the live DOM: a diagram rendered while its
  container is `display:none` can get wrong label sizes [long-standing
  behaviour; not re-tested on 12.4].
- Cross-check DOMPurify changes with the `dompurify-3` skill: the second pass in
  `diagrams.js` depends on `USE_PROFILES` + `ADD_TAGS` + `HTML_INTEGRATION_POINTS`.

## 10. Updating next time - checklist

- [ ] `npm view mermaid dist-tags time --json` - newest stable, date
- [ ] release notes of every version since 12.4.0 (look for: defaults, removed
      options, new layouts/diagram keywords, ES target, security)
- [ ] `gh api repos/mermaid-js/mermaid/security-advisories`
- [ ] `npm pack`, `check-dist.mjs` (0 non-relative, 0 sourcemap comments)
- [ ] `layout`/`look`/`theme` values still in `dist/config.type.d.ts`;
      `minNodeWidth`/`wrappingWidth` still in the flowchart section
- [ ] still `{name:"dagre"...}` and `{name:"cose-bilkent"...}` among the
      registered layout loaders (check-dist prints them)
- [ ] replace the whole chunk dir; re-run check-dist on the vendored copy
- [ ] render-check in the browser, both `?pin=` modes
- [ ] VENDOR.md row + prose (file count, sizes); diagrams.js header comment sizes
- [ ] update this skill (versions table, sections 2, 3, 9) and the Sources dates

## Sources (all checked 2026-11-30)

- npm: `npm view mermaid dist-tags` / `time` - https://www.npmjs.com/package/mermaid
- Releases: https://github.com/mermaid-js/mermaid/releases/tag/mermaid%4012.4.0 ,
  .../mermaid%4012.3.0 , .../mermaid%4012.2.0 , .../mermaid%4012.1.0 , .../mermaid%4012.0.0
- Security advisories: https://github.com/mermaid-js/mermaid/security/advisories
- Layouts: https://mermaid.ai/open-source/config/layouts.html (also https://mermaid.js.org/config/layouts.html)
- Per-diagram defaults / resolution order: https://mermaid.ai/open-source/config/theming.html#per-diagram-defaults
- Usage, securityLevel, run, parse, tiny build: https://mermaid.ai/open-source/config/usage.html
- Front matter config, secure keys: https://mermaid.ai/open-source/config/configuration.html
- Directives (deprecated): https://mermaid.ai/open-source/config/directives.html
- Layered layout: https://mermaid.ai/open-source/config/layered.html ; Grid: https://mermaid.ai/open-source/syntax/grid-layout.html
- Swimlanes: https://mermaid.ai/open-source/syntax/swimlanes.html ; Agentflow: https://mermaid.ai/open-source/syntax/agentflow.html
- KaTeX in labels: https://mermaid.ai/open-source/config/math.html
- Docs source at the tag: https://github.com/mermaid-js/mermaid/tree/mermaid%4012.4.0/docs
- Tarball facts: `npm pack mermaid@12.4.0` / `@12.3.0`, inspected with scripts/check-dist.mjs
