<!-- Research by a subagent on 2026-12-27 for the decision "Mermaid 12.4.1 or 13.0.0"; the packages were read, nothing was rendered. Re-check every [not verified] item before migrating. -->

# Mermaid 13.0.0 for CourseForge: findings (checked 2026-12-27)

Sources, as abbreviated below:
- **[pkg]** `npm pack mermaid@13.0.0`, `@mermaid-js/mermaid-max@13.0.0`, `@mermaid-js/mermaid-base@13.0.0`, `@mermaid-js/plugin-html-labels@13.0.0`, `@mermaid-js/plugin-math@13.0.0`, `mermaid@12.4.1`, unpacked in `scratchpad/mermaid13/pkg/`. Read with my own read-only scripts (`scratchpad/mermaid13/scripts/closure.mjs`, `graph.mjs`, `unreached.mjs`). **No package code was run.**
- **[code]** the readable build inside [pkg], `dist/mermaid.esm.mjs` + `dist/chunks/esm/chunk-MY6BSTRB.mjs` (core).
- **[MIG]** `v13/docs/MIGRATION.md` at tag `mermaid@13.0.0` (4,368 lines; read the integrator sections in full, skimmed the per-diagram SVG sections).
- **[DOC]** `packages/docs/config/migration.md` and `packages/docs/community/security.md` at the tag. These are the sources of the mermaid.js.org pages; I did not fetch the website.
- **[CL]** `packages/mermaid/CHANGELOG.md` at the tag (the 13.0.0 entry, 126 bullets).
- **[GH]** `gh release list`, `gh issue list` (opened since 2026-12-16), security advisories, branches.
- **[npm]** `npm view mermaid dist-tags time`.
- **[curl]** HTTP status checks of the CDN URLs.

Not run: no render in a browser or in Node. Everything about the rendered output comes from docs and code, not from a measurement. Anything I could not confirm is marked **[not verified]**.

Where the docs disagree with the code, the code wins. [MIG] "At a glance" #6 and its Themes table still say the default theme is `redux-color`, and [CL] says line hops are "on by default". The 13.0.0 `CORE_DEFAULTS` say `theme: "default"` and `lineHops: false` [code].

---

## 0. Versions and release state

| | |
|---|---|
| `mermaid` npm `latest` | **13.0.0** (2026-12-16 20:52 UTC). No 13.0.1 yet [npm] |
| 12.x | **12.4.1** (2026-12-01) is the last. It fixes a hang in state, flowchart, ER and class diagrams when a container is nested in itself or a class shares its namespace's name. CourseForge vendors **12.4.0**, so it lacks that fix [npm, GH release body] |
| Other dist-tags | `backport` = 10.9.8, `v13-beta` = 13.0.0-beta.8 (stale), `next` = 10.9.0-rc.2 [npm] |
| Security advisories | Newest 2026-08-04 (patched 11.16.1 / 10.9.8). None against 12.x or 13.x [GH] |
| Will 12.x keep getting fixes? | No v12 maintenance branch is visible, and no support policy is published. The 2026 advisories were backported to 11.x and 10.x, so 12.x security backports are plausible **[not verified]** |
| Develop since release | ~100 commits and 12 pending changesets. These fixes are not released yet: #9441 (black kanban columns in dark themes), #9335 (gantt `until` to an unknown id gives a 16,870 px chart), #9381 (venn label invisible in dark mode), #9382 (journey title overflow), #9453 (`shortMessage` can contain a line break) [GH] |
| npm README | Still says "`mermaid@latest` is v12, install `@v13-beta`" (#9489, open) [pkg, GH] |

## 1. Package and dist layout (what a buildless offline vendor needs)

The `mermaid` 13.0.0 npm entry (`dist/index.js`) imports bare specifiers (`@mermaid-js/mermaid-base/internal`, `@mermaid-js/diagram-*`), so it is unusable without a bundler. **The CDN files are still published and are self-contained** [pkg]:

| File (mermaid@13.0.0 `dist/`) | Size | Notes |
|---|---|---|
| `mermaid.esm.min.mjs` | 33,031 B | Lazy ES module entry. **0 bare specifiers** anywhere in its import graph |
| `chunks/*.mjs` (top level only) | **266 files, 2,942,784 B** | Chunks of the min build. 143 are content-hashed (`chunk-XXXX.mjs`). **123 have stable names** (`diagram-flowchart.mjs`, `core-theme-specs-classic.mjs`, `mermaid-base-lazy.mjs`, …) and those import the hashed ones |
| `chunks/esm/*.mjs` | 179 files, 5.0 MB | Chunks of the **unminified** `mermaid.esm.mjs`. Not needed for the min build |
| `mermaid.min.js` / `mermaid.js` | 2,661,855 / 5,901,352 B | Classic IIFE with all 34 diagram types and no plugins. **0 `import(` calls**, fully self-contained |
| `mermaid.core.mjs` | 66 B | Re-exports `./index.js` (bare specifiers) |
| `THIRD_PARTY_NOTICES` | 11,890 B | BSD-3 / ISC / MIT notices (d3-sankey, d3-array, d3-shape, d3-hierarchy, d3-format, venn.js, fmin). The CDN files have their legal comments stripped, so **vendor this file** with them |
| `fonts/*.json` | | Metric tables, only for Node or `deterministic: true` |

- **Chunk location changed.** In 12 the chunks lived in `chunks/mermaid.esm.min/`; in 13 they are in **`chunks/`**, beside the entry. Lazy chunks are loaded by `new URL("chunks/<name>.mjs", <entry import.meta.url>)` (`cdnUrl` in [code]). The `cdnBase` option was removed in 13.0.0, so "chunks always load from the folder the entry was loaded from" [CL, DOC]. The `?v=` query on the entry is dropped by that URL resolution, which is harmless.
- **Cache-busting changes.** The 123 stable chunk names break CourseForge's assumption that "chunk names carry a content hash, so immutable caching stays true". `assets/vendor/.htaccess` sets `max-age=31536000, immutable`. After a 13.0.x update, a browser would keep the old `diagram-flowchart.mjs`, which imports hashed chunks the update deleted, and diagrams would break until the cache expires. **The version must go into the folder name** (`assets/vendor/mermaid-13.0.0/`), as VENDOR.md already does for MathJax [pkg + CourseForge `.htaccess`].
- Reachability: from `mermaid.esm.min.mjs`, 231 chunks are reachable (2,634,375 B including the entry). The other 35 (341,440 B) are `diagram-*-language.mjs` language-service facets plus 2 chunks; rendering never imports them. They can be left out, but copying all of `chunks/*.mjs` is simpler and matches "same paths as the package".
- No `.map` files and no `sourceMappingURL` comments ("Stop shipping .map files", [CL]; checked for the 12.4.1 dist too).
- No absolute URL is fetched at runtime: no URLs in the build other than `example.com` in docs strings. The `mermaid-base-web-fonts.mjs` chunk only calls `document.fonts.load()` for families the page already declares (3 s timeout) [code]. **Offline works.**
- **ELK is not in `mermaid` 13.** `layout: elk` falls back to the built-in `layered` engine with an `ELK_NOT_INSTALLED` warning [MIG, DOC]. So the 12.x risk of an AI-written front matter making the preview fetch 1.6 MB of ELK is gone.

Sizes (my script walks static imports plus the `chunks/…` strings the URL helper loads; raw / gzip) [pkg]:

| | 13.0.0 | 12.4.1 (same method) / 12.4.0 (VENDOR.md) |
|---|---|---|
| core (static closure of the entry) | **3 files, 278.4 KB / 106.0 KB gz** (entry + `chunk-GP5AQV77.mjs` 220,774 B + `chunk-VTEGC7ES.mjs` 31,236 B) | 19 files, 737.1 KB / 195.1 KB gz |
| + flowchart | +21 files, 178.4 KB / 71.2 KB gz | +69 KB + 90 KB dagre |
| one flowchart in total | **≈ 457 KB / 177 KB gz** (probably + `mermaid-base-web-fonts.mjs` 48 KB and a theme chunk of ~2 KB on the first browser render **[not verified]**) | 863 KB (VENDOR.md) |
| sequence / state / class / ER / mindmap / gantt | +140 / 135 / 123 / 106 / 96 / 121 KB | |
| swimlane (`diagram-flowchart-lanes` + `core-layout-swimlane-index`) | +47 KB + 154 KB | |
| c4 / zenuml | +197 / 201 KB | |
| whole vendored set | entry + 266 chunks = **2,975,815 B** (267 files) | 109 chunks + entry, 5.65 MB on disk |

`@mermaid-js/mermaid-max@13.0.0` [pkg] has the same layout: `dist/mermaid-max.esm.min.mjs` (39,041 B) and `dist/chunks/*.mjs` (191 files, 6,092,613 B), with 0 bare specifiers. Its core is 291 KB (110 KB gz). The plugins are lazy chunks with their own dependencies bundled:

| mermaid-max chunk | raw / gz |
|---|---|
| `plugin-html-labels.mjs` | 66 KB / 27 KB, **bundles DOMPurify 3.5.0** |
| `plugin-math-engine.mjs` | 1.84 MB / 680 KB, MathJax |
| `layout-elk-adapter.mjs` | 1.45 MB / 441 KB, elkjs |
| icons / interactions / hand-drawn | 35 KB / 35 KB / 54 KB |

The standalone plugin npm packages are bundler-only: `@mermaid-js/plugin-html-labels` imports bare `dompurify` and `@mermaid-js/core/*`. For buildless use, a plugin means **mermaid-max's CDN folder**, or `globalThis.mermaidPlugins` script tags [MIG].

## 2. Public API

[DOC, MIG "Public API", pkg `index.d.ts`, mermaid-base `api-types.d.ts`, `dom.d.ts`]

- `initialize(config)`, `render(id, text)`, `run(opts)`, `parse(text, {suppressErrors})` keep their v12 call signatures. The module's **default export is still the API object**, so CourseForge's `module.default.render` check and mermaid-render.js's `lib.run` / `lib.initialize` checks pass [code: `export { cdn_default as default }`].
- `render(id, text)` returns **`{ svg, diagramType, width, height, warnings, bindFunctions? }`**. `diagramType` keeps the v12 names (`flowchart-v2`, `sequence`, …). The `container` argument is accepted and ignored, because v13 measures without the DOM. `render()` **never draws the error image into the page**; it only throws.
- `initialize()` still replaces the site config with a new frozen object, so re-initialising on a theme switch still works. Non-object input is ignored.
- **Errors:** `MermaidError { code, message, shortMessage, line, column, offset, length, expected?, diagnostics }`. `code` is one of `SYNTAX`, `SEMANTIC`, `UNSUPPORTED_DIAGRAM`, `UNSUPPORTED_FORMAT`, `NOT_LOADED`, `LIMIT`, `INTERNAL`. `message` is now a **multi-line code frame**. **There is no `.str` any more**: CourseForge's `reason()` (`error.str ?? error.message`) would show the whole frame. Use `error.shortMessage ?? error.message`; #9453 (`shortMessage` can contain a line break) is fixed on develop but not released [GH].
- **Removed:** the `mermaidAPI` object (`getConfig`, `setConfig`, `reset`, …). Config is frozen after `initialize()`; per-call config goes through `render(id, text, { config })`.
- `UnknownDiagramError` is replaced by `MermaidError` with code `UNSUPPORTED_DIAGRAM` (also from `detectType()`). `parse()` adds `warnings`, and its `config` leaves out integrator-only keys.
- **Removed: console logging.** Problems come back in `result.warnings` (each with a `code`). Exception: `run()` logs plugin-missing warnings to the console.
- `run()` still renders unprocessed `.mermaid` elements, marks them `data-processed`, puts the error image into a failing one (unless `suppressErrorRendering`), and rejects at the end unless `suppressErrors`. Diagram ids are now `mermaid-<n>`.
- `init()`, `getRegisteredDiagramsMetadata()`, `mermaid.startOnLoad = …`, `setParseErrorHandler()` and `mermaid.parseError = fn` still exist, deprecated.
- New: `prepare`, `renderSync`, `preload`, `mount(el, text, opts)`, `supportsFormat`, `createMermaid()`, `registerPlugins([...])`, ASCII output (`render(id, text, { format: 'ascii' })`).
- `registerLayoutLoaders([{ name, loader }])` keeps the call shape, but the loader now returns a layout engine `(graph, ctx) → LayoutModel`; v12 DOM renderers do not run. `registerExternalDiagrams` takes v13 plugins only (`{ id, detector, parse, layout?, render }`). `registerIconPacks` keeps its call shape, but **drawing icons needs `@mermaid-js/plugin-icons`**.
- **`startOnLoad`:** `false` from npm, **still `true` in the CDN builds** [DOC; code `setCdn(true)`]. New behaviour, read in [code] `createStartOnLoad`: when the CDN entry is imported **after** `document.readyState === 'complete'`, it queues a **microtask** that calls `run({ suppressErrors: true })` on every `.mermaid` element, and this happens before an `await import(...)` continuation can call `initialize({ startOnLoad: false })`. v12 only listened for the `load` event, so a late import never auto-ran.
  - CourseForge editor: there are no `.mermaid` elements, so this is harmless.
  - BookStack (mermaid-render.js lists `pre.mermaid` as a source): such blocks can be auto-rendered with default config before mermaid-render.js runs.
  - Mitigation: import a tiny wrapper module that statically imports the entry and sets `mermaid.startOnLoad = false` in its body. The entry has no top-level await, so the wrapper body runs before the microtask **[not verified in a browser]**.
- The CDN build also sets `globalThis.mermaid` and connects the `globalThis.mermaidPlugins` queue [code].

## 3. Config

Defaults in 13.0.0 (`CORE_DEFAULTS` in [code]): `theme: "default"`, `layout: "layered"`, `lineHops: false`, `maxTextSize: 5e4`, `maxEdges: 5e3`, `securityLevel: "strict"`, `startOnLoad: false` (`true` in CDN builds), `imageLabels: false`, `markdownAlwaysOn: false`, `suppressErrorRendering: false`, `fontFamily: 'Arimo, Arial, "Liberation Sans", Helvetica, sans-serif'`. `secure` is `["secure","securityLevel","startOnLoad","maxTextSize","suppressErrorRendering","maxEdges"]`, plus integrator-only options (`measurer`, `deterministic`, `fontTables`, `linkSchemes`, `output.*`, `limits`). The swimlane section defaults to `{ layout: "swimlane", lineHops: "arc", … }`.

| Key | v12 → v13 | Source |
|---|---|---|
| `theme` | **`default` and `dark` are NEW themes**: indigo nodes and navy text, based on redux-color. **v12's `default` / `dark` are now `classic` / `classic-dark`.** New `theme: 'auto'` follows `prefers-color-scheme`. Names: default, dark, redux-color, redux, redux-dark, redux-dark-color, classic, classic-dark, forest, neutral, base, neo, neo-dark (`THEME_NAMES`); `null` and unknown names fall back with `THEME_UNAVAILABLE` | code, DOC, MIG "Changed defaults" |
| `look` | **Ignored**, with a `LOOK_REMOVED` warning per render. The geometry now comes with the theme (classic themes give classic geometry). `handDrawn` needs the plugin | MIG, code (`look` still a known key) |
| `layout` | Default `layered`, the built-in engine. **`dagre` maps to `layered` silently.** `elk` / `elk.*` / `flowchart-elk` without the package: `layered` + `ELK_NOT_INSTALLED`. `grid` without `@mermaid-js/layout-grid`: default engine + `GRID_NOT_INSTALLED`. Unknown names: `layered` + `LAYOUT_UNKNOWN`. Node positions differ from v12's dagre | MIG "Layout" |
| mindmap layout | Built-in `tree` engine by default. **`cose-bilkent` maps to `tree` silently.** A global `layout: dagre`/`layered` draws the mindmap **top-down**, so the old pin problem remains if a global layout is kept | MIG "Mindmap" |
| swimlane layout | `swimlane-beta` / `swimlane` is built in (flowchart plugin + swimlane engine). **A global `layout: dagre` still moves swimlanes onto layered**, the same pitfall as in 12 | MIG "Swimlane diagrams" |
| `htmlLabels`, `flowchart.htmlLabels`, `class.htmlLabels` | **Removed** (`CONFIG_REMOVED_KEY`); core draws SVG text only. With the html-labels plugin registered they map to `html.labels` | MIG, code `KEY_TREE` |
| `flowchart.curve` | Default changes from `basis` to **`rounded`**. Set `curve: 'basis'` to keep v12's S-curves. There is also a new top-level `curve` | DOC, MIG |
| `flowchart.minNodeWidth` / `wrappingWidth` | Still honoured. Defaults 120 / 120; edge labels wrap at 200. Lengths must be numbers 0–10000 | MIG "Labels", "Config behaviour" |
| `lineHops` | New top-level key, default `false`. Swimlane and ELK default to hops | code, MIG |
| `maxTextSize` | Becomes `limits.maxSourceLength` (old key still works), 50,000 including front matter. **Over the limit, render rejects with `LIMIT`** instead of drawing a placeholder | MIG "Limits" |
| `maxEdges` | Default rises from 500 to **5,000**. New limits: `maxNodes` 10,000, `maxDepth` 100, `maxOutputLength` 4 M characters, `maxLayoutWork` 1.5 M steps. Only `initialize({ limits })` can set them | MIG |
| `fontFamily` | Default `Arimo, Arial, "Liberation Sans", Helvetica, sans-serif` in every theme except the redux ones (v12: `"trebuchet ms", verdana, arial` in classic). Setting it also sets `themeVariables.fontFamily` | code, MIG |
| `themeVariables` | Still supported, now **validated by kind** (colour, length, font, weight). Bad values are dropped with `THEME_VARIABLE_DROPPED`; `transparent` is accepted (`PAINT_KEYWORDS`). Output colours become `var(--_x)` aliases declared on the root `style` as `var(--mermaid-<name>, <value>)`, so a page can re-theme with `--mermaid-*` CSS. `output: { cssVariables: false }` writes literal colours instead | MIG "Themes", code |
| `themeCSS`, `dompurifyConfig` | **Removed.** `themeCSS` gives a `CONFIG_REMOVED_KEY` warning | MIG, code |
| `securityLevel` | See §6 | |
| `suppressErrorRendering` | Kept; only affects `run()` / `mount()` | MIG |
| `arrowMarkerAbsolute`, `logLevel`, `altFontFamily`, `legacyMathML`, `forceLegacyMathML` | Ignored | MIG |
| `cdnBase` | Removed in 13.0.0 (`CONFIG_UNKNOWN_KEY`) | CL |

Front matter and directives [MIG "Front matter and directives", "Config behaviour"]:

- **Front matter `config:` and `%%{init: …}%%` / `%%{initialize: …}%%` directives are still honoured**, with v12's precedence: defaults, then the diagram's own defaults, then `initialize()`, then front matter, then directives.
- What changed: diagram text is checked. Secure keys, integrator-only keys, unknown keys and removed keys are dropped with a warning (`CONFIG_SECURE_KEY`, `CONFIG_UNKNOWN_KEY`, `CONFIG_REMOVED_KEY`). Unsafe values (`<`, `>`, `url(data:`, unbalanced CSS) are dropped with `CONFIG_UNSAFE_VALUE`. YAML anchors are rejected, and `__proto__` / `constructor` / `prototype` keys are skipped.
- `initialize()` keeps unknown keys but warns.

## 4. Features moved to plugins, and what a diagram does without them

[DOC "Optional Plugins & Layouts", MIG "CDN users", code]. Plain `mermaid` has all 34 first-party diagram types and **no** extension plugins. **A diagram that uses a missing feature still renders**, and the gap shows up only as a warning:

| v12 feature | v13 package | Without the plugin |
|---|---|---|
| HTML labels (`htmlLabels`, `<span>`, `<div>`, tables in labels) | `@mermaid-js/plugin-html-labels` (DOMPurify 3.5.0 inside) | The tag is **shown as literal text**, `HTML_NOT_RENDERED`. `<b>`, `<strong>`, `<i>`, `<em>`, `<u>`, `<ins>`, `<s>`, `<del>`, `<sub>`, `<sup>`, `<br>` and `<a>` links still draw natively in SVG |
| `<img>` in labels | Integrator option `imageLabels: true` (draws an SVG `<image>`) | Shown as text. Diagram text cannot turn it on |
| KaTeX `$$…$$` | `@mermaid-js/plugin-math`, **MathJax** typesetting to SVG paths (no KaTeX) | TeX shown as written, `MATH_NOT_RENDERED` |
| `fa:fa-x`, icon shapes | `@mermaid-js/plugin-icons` + `registerIconPacks` | Shown as written (icon shapes keep their frame), `ICON_NOT_RENDERED` |
| `click A callback`, `call fn()`, actor menus | `@mermaid-js/plugin-interactions` + `securityLevel: 'loose'` | Parsed but nothing drawn, `CALLBACK_IGNORED`. `click A "url"` still gives an SVG `<a>`; tooltips become `<title>` |
| `look: handDrawn` | `@mermaid-js/plugin-hand-drawn` | Plain drawing, `LOOK_REMOVED` |
| ELK layouts | `@mermaid-js/layout-elk` | `layered` + `ELK_NOT_INSTALLED` |
| tidy-tree | `@mermaid-js/layout-tidy-tree` | `tree` (mindmap) or the default engine, `TIDY_TREE_NOT_INSTALLED` |
| grid | `@mermaid-js/layout-grid` | Default engine, `GRID_NOT_INSTALLED` |
| cose-bilkent (mindmap) | Gone; mapped to core `tree` silently | |
| swimlane, ZenUML | Built in. ZenUML is now a first-party, zero-dependency diagram | |

`@mermaid-js/mermaid-max` pre-registers all of them lazily. In mermaid-max, HTML labels are **installed but off**, and only `initialize({ htmlLabels: true })` can enable them, not diagram text.

**With HTML labels on, the SVG string holds placeholders, not HTML.** The labels appear only after `result.bindFunctions(el)` runs on the live element (or `run()` / `mount()` / `mountHtmlLabels(el)`) [plugin README, MIG]. That does not fit CourseForge's "sanitise the string, then `v-html` it" flow without extra wiring.

## 5. Diagram syntax compatibility

- [DOC]: "Top-level `initialize()`, `render()`, `run()`, `parse()`, and **v12 diagram syntax carry over**."
- [MIG]: the flowchart, sequence and mindmap parsers were differential-tested against v12 over every e2e fixture and the spec and docs examples. All v12 detectors are kept in v12 order [`generated/registry.gen.js`]: flowchart / graph, sequence, class, state, ER, gantt, pie, mindmap, timeline, journey, gitGraph, quadrant, xychart, sankey, block, packet, architecture, kanban, swimlane, C4 (anchored now), requirement, radar, treemap, treeView, venn, wardley, cynefin, ishikawa, eventmodeling, agentflow, usecase, railroad ×4, zenuml. New: `json`, `yaml`.
- No syntax removals for the common types. Differences that matter for AI-written text:
  - Raw HTML in labels other than the formatting tags in §4 now shows as text. CourseForge's prompt already forbids HTML, so this is fine.
  - A written `\n` now breaks the line in every label.
  - Markdown is read only in `` "`…`" `` strings, except in state, ER, requirement, kanban, architecture and mindmap. **Class labels are no longer Markdown** (`MARKDOWN_NOT_READ`).
  - YAML anchors in front matter and shape data are rejected.
  - Edge ids cannot contain brackets (already true since 12.3).
  - Shapes outside the documented list draw as a rectangle.
  - Unknown `curve` names draw as `rounded` (`CURVE_UNKNOWN`).
  - architecture is laid out by a grid engine (`compass`, no fcose; #9426 "No more diagonal lines").
  - block ignores `layout`.
  - `style` / `classDef` values pass an allow-list (`STYLE_VALUE_DROPPED`); `color` still sets the label colour, so the prompt's `style A fill:…,color:#000000` rule keeps working.
- Open parser bug: **#9460**, a `direction LR` inside a label, note or comment silently changes the layout direction (flowchart, class, state, ER) [GH].
- Rendering differs everywhere, which is expected:
  - node positions (new `layered` engine);
  - edge labels drawn as bordered "tags";
  - `rounded` curves;
  - Arimo metrics;
  - subgraphs a little more compact;
  - colours "close to, not byte-equal with" v12 [MIG].

## 6. Security (untrusted, AI-written diagram text)

[DOC security.md, MIG "securityLevel", "Labels", code `allowlist.ts`]

- **Core no longer uses an HTML sanitiser.** Output is "safe by construction": an SVG writer escapes every value, and `assertInert` checks the result against an allow-list:
  - **Tags:** `svg g path rect circle ellipse polygon polyline line text tspan a title desc image animate animateMotion defs linearGradient stop`, plus a restricted `<style>` only for `theme:'auto'` and step animations.
  - **Attributes:** a fixed list with keyword and number rules; `href` only on `a` and `image`.
  - **Never emitted:** `foreignObject`, `script` or event handlers.
- The docs say `render()` output can be inserted without a sanitiser. CourseForge's second DOMPurify pass is still reasonable defence in depth.
- DOMPurify is **only** inside `plugin-html-labels`, where it cannot be configured.
- **`securityLevel` values:**

  | Level | What it allows |
  |---|---|
  | `strict` (default) | http, https, mailto and relative links; http, https, relative and raster `data:image/*` images; no callbacks |
  | **`stricter` (new)** | Relative links only; absolute links and external images dropped with `URL_REFUSED`. HTML labels are not supported (`HTML_LABELS_STRICTER`) |
  | `loose` | Click callbacks, only with the interactions plugin |
  | `antiscript`, `sandbox`, unknown values | Treated as `strict`, with a `SECURITY_LEVEL` warning |

  `data:image/svg+xml` is always refused. Only `initialize()` can set the level.
- **Threat model:** under `strict`, "external requests" are **not** a vulnerability; they count as one only under `'stricter'`. In 13 an AI diagram can still make the preview fetch a URL through a flowchart image node (`A@{ img: "https://…" }` gives `<image href>`, see `drawImage` + `checkImageUrl` in [code]) or a link. DOMPurify 3.5.2 (vendored) keeps `<image>`.
  - The v12 `<img onerror>` label path is gone: `<img>` is text unless `imageLabels: true`.
  - To stop AI-supplied requests entirely, use `securityLevel: 'stricter'`. The cost: absolute `click` links are dropped too.
- **DoS:** "not a vulnerability"; the docs suggest rendering in a Web Worker with a timeout. v13 is DOM-free, so a worker render is possible.
  - Open: **#9259**, swimlane diagrams within the default limits block the tab for 7–17 s (v12.4.1 did not finish in 60 s, so this is not a regression).
  - 12.4.1 fixed hangs on self-nested containers, which 12.4.0 (vendored) still has [GH].
- The style allow-list drops `url(`, `expression(`, `javascript:` and `@import`. Front-matter values with `<`, `>` or `url(data:` are dropped.

## 7. Browser floor

- [DOC] "ES2022+ browsers"; [REQUIREMENTS R-ARCH-8] "ES2022, evergreen browsers from the last ~2 years, no polyfills".
- Scan of the min build [pkg]: `.at()` and `Object.hasOwn` are used; no ES2023/2024 APIs (`toSorted`, `groupBy`, `withResolvers`, …). `Intl.Segmenter` appears only in the ASCII-text measurer.
- The JS floor is therefore **lower than 12's ES2024 / Safari 17.4**.
- The CSS in the output, however, uses `color-mix()` and **relative colour syntax** (`color(from … srgb …)`) for derived and contrast colours. From general knowledge, relative colour syntax needs roughly Chrome 119, Safari 18 and Firefox 128 **[not verified]**. With `output: { cssVariables: false }` the output has literal colours.

## 8. SVG output vs v12 (CSS and DOMPurify)

[MIG "Flowchart SVG structure", "Styling and post-processing recipes", code]

- **Root:**
  - **v13:** `<svg id="<render id>" class="mermaid mermaid-flowchart" role="img" aria-roledescription="flowchart" data-mermaid-version="13.0.0" viewBox="0 0 w h" style="--_a:var(--mermaid-…,#…);…">`.
  - **v12:** `class="flowchart"`, `role="graphics-document document"`, `aria-roledescription="flowchart-v2"`.
  - The `<title>` / `<desc>` ids are `<id>-title` / `<id>-desc`; the only other id is `<id>-gradient` (neo themes).
- **Removed elements:** no `<style>` sheet, no `<g class="root">`, no `<defs>`/`<marker>` (arrowheads are `<path class="marker">` inside each edge group), and **no `<foreignObject>`**: labels are `<text>`/`<tspan>`.
- **Ids:** inner element ids (`flowchart-A-0`, `L_A_B_0`) are gone; use `data-id` / `data-ast` instead.
- **Class names:** `.node`, `.cluster`, `.edgePaths`, `.edgeLabels`, `.nodes`, `flowchart-link`, `edge-thickness-*` and `edge-pattern-*` are kept. `.label`, `.nodeLabel`, `.label-container` and `span.edgeLabel` are gone.
- **For the CourseForge DOMPurify pass:**
  - `ADD_TAGS: ['foreignObject']`, `HTML_INTEGRATION_POINTS` and the `html` profile become unnecessary, so the pass can be tightened to `{ USE_PROFILES: { svg: true, svgFilters: true } }`.
  - The root `style` attribute **must survive**, because every colour reads a `--_x` alias declared there. Without it fills fall back to black. Alternatively set `output: { cssVariables: false }`.
  - DOMPurify 3.5.2 removes `<animate>` (in `svgDisallowed`), so v13's edge `animate` / `step` animations do not play in the preview. That is harmless.
  - `data-*`, `role` and `aria-*` survive by default.
- **#9504 (open):** the root `svg.mermaid` now matches page CSS written for the `.mermaid` container.
  - BookStack's `assets/bookstackdev/css/mermaid.css` `.mermaid { margin:1em auto; overflow-x:auto; text-align:center }` would now also hit the drawing.
  - `.mermaid .nodeLabel` matches nothing.
  - `.mermaid .node rect { rx:5px }` still matches.

## 9. Known open problems in 13.0.0 relevant here (2026-12-27)

[GH, opened since 2026-12-16]

| Issue | Problem |
|---|---|
| #9504 | Root `svg.mermaid` class collides with container CSS. Affects mermaid-render.js and mermaid.css |
| #9460 | `direction LR` in a label silently changes the layout |
| #9259 | Swimlane renders of 7–17 s, with no limit that stops them |
| #9342 | Style recalculation of the whole host document on every render (performance) |
| #9451 | Sequence box labels unreadable in dark mode with author fills |
| #9565 | `base` theme titles unreadable with a light `primaryTextColor` |
| #9556 | Per-call `output.dataAst` resets `cssVariables:false` |
| #9364–#9367 | HTML-label layout issues (only with the plugin) |
| #9531, #9560 | YAML edge cases |
| #9258 | The inert check accepts `\f` and `\v` |
| #9489 | Stale npm README |

Fixed on develop but **not released** yet: see §0.

## 10. URLs for the BookStack consumer (mermaid-render.js)

| URL | Result |
|---|---|
| `https://cdn.jsdelivr.net/npm/mermaid@13/dist/mermaid.esm.min.mjs` | **200**, 33,031 B: exists. Chunks resolve to `…/dist/chunks/…`; `…@13.0.0/dist/chunks/diagram-flowchart.mjs` is 200 |
| `https://unpkg.com/mermaid@13.0.0/dist/mermaid.esm.min.mjs` | 200 |
| `https://esm.sh/mermaid@13` | 200, but it is **esm.sh's own rebuild of the npm entry** (imports `/@mermaid-js/mermaid-base@13.0.0/es2022/…`): a different module graph, `startOnLoad` off, diagram packages resolved by esm.sh. Whether it renders **[not verified]** |
| `https://esm.sh/mermaid@13.0.0/dist/mermaid.esm.min.mjs` | Re-exports `/mermaid@13.0.0/es2022/dist/mermaid.esm.min.mjs`. Whether its `chunks/` URL helper finds the chunks there **[not verified]** |
| `https://cdn.jsdelivr.net/npm/@mermaid-js/mermaid-max@13/dist/mermaid-max.esm.min.mjs` | 200 |

[curl]

- **Pin the exact version** (`mermaid@13.0.0`, not `@13`) when moving. 123 stable chunk names behind a floating-major URL plus browser and CDN caches can mix two releases' chunks after 13.0.1 ships.
- mermaid-render.js today loads `mermaid@12`, a floating major that now resolves to 12.4.1. **It will not jump to 13 by itself.** The fallback `https://esm.sh/mermaid@12` likewise resolves to 12.4.1.

---

## Recommendation: stay on 12.x for now, but update the vendored copy to 12.4.1; plan the move to 13 as its own step

Why not move now:

1. **Preview–publication parity is the whole point of `diagrams.js`**: catch a broken diagram before BookStack shows it. Moving the preview alone would make it lie about BookStack, which loads `mermaid@12`. Moving both together changes the look of **every already-published diagram**:
   - new layout engine and node positions;
   - `rounded` curves;
   - edge-label tags;
   - Arimo font;
   - `default` is a different palette.

   Config can bring back the colours, curves and font, but not the positions. The comment in diagrams.js says published books should not change because a library moved; that is a product decision for the user, not a library update.
2. **13.0.0 is an 11-day-old ground-up rewrite with no patch release yet.** About 100 commits and 12 changesets sit unreleased on develop. Open issues hit CourseForge's two consumers directly (#9504 container-class CSS clash on BookStack, #9460 direction bug, #9259 swimlane stalls). The docs contradict themselves on the defaults (theme, lineHops), and the npm README still calls 13 a beta.
3. **Offline vendoring of 13 needs a new scheme.** 123 chunks have stable names, so CourseForge's year-long `immutable` caching is unsafe unless the version goes into the folder name. The chunk directory also moved. None of this is hard, but it is not a drop-in update.
4. **12.4.1 has no known advisory and fixes a real hang** that AI-written text can trigger (self-nested containers). The vendored 12.4.0 lacks it.

Do now (12.4.1):

- Replace `assets/vendor/mermaid/mermaid.esm.min.mjs` + `chunks/mermaid.esm.min/` with 12.4.1. That is 109 `.mjs` chunks (12.4.0 has 108; 15 names differ) and the entry (31,088 B); there are no `sourceMappingURL` comments and no bare imports.
- Run the skill's `check-dist.mjs` and the render check, as in `.claude/skills/mermaid-12/references/vendoring.md`.
- Update the VENDOR.md row.

When 13 is adopted (preferably at 13.0.1+ after #9504 is closed, and only together with the BookStack renderer):

- **Vendor:** `dist/mermaid.esm.min.mjs` + **all of `dist/chunks/*.mjs`** (266 files, top level only, not `chunks/esm/`) + `THIRD_PARTY_NOTICES`. Total 2,975,815 B in 267 JS files (231 chunks reachable).
  - Put them in a **versioned folder**: `assets/vendor/mermaid-13.0.0/mermaid.esm.min.mjs` + `assets/vendor/mermaid-13.0.0/chunks/`. `MODULE_URL` in `core/diagrams.js` points there.
  - Do **not** vendor mermaid-max unless math or HTML labels are wanted. It is 6.1 MB, and its math engine is 1.84 MB.
- **`core/diagrams.js` `initialize()`:**
  - Remove `layout: 'dagre'`, `look: 'classic'`, `mindmap: { layout: 'cose-bilkent' }` and `swimlane: { layout: 'swimlane' }`. The default `layered` is dagre's replacement; mindmap gets `tree` and swimlane gets `swimlane` only when no global `layout` is set; `look` now only produces warnings.
  - `theme`: `theme === 'light' ? 'classic' : 'classic-dark'` (v12's default and dark). Or choose the new `default` / `dark` deliberately.
  - `flowchart: { minNodeWidth: 0, wrappingWidth: 200, curve: 'basis' }`. `basis` keeps the v12 curves; v13 defaults to `rounded`.
  - Keep `startOnLoad: false`, `securityLevel: 'strict'` (or **`'stricter'`** to block requests to AI-supplied URLs; this also drops absolute links), `suppressErrorRendering: true`, `fontFamily`, `themeVariables`.
  - Optionally `output: { cssVariables: false }`.
  - `reason()`: `error.shortMessage ?? error.message` (there is no `.str`).
  - DOMPurify pass: drop `ADD_TAGS: ['foreignObject']`, `HTML_INTEGRATION_POINTS` and `html: true`, and keep the `style` attribute.
- **`bookstackdev/js/mermaid-render.js`:**
  - URLs pinned to `mermaid@13.0.0/dist/mermaid.esm.min.mjs` on jsDelivr and unpkg. Drop esm.sh or test it.
  - `BASE_CONFIG` gets the same changes as above. Remove `htmlLabels` (root and `flowchart`), `layout`, `look` and the mindmap/swimlane keys; add `flowchart.curve: 'basis'`.
  - `THEMES`: add `classic` and `classic-dark` (and the other v13 names), and default the config to them.
  - Neutralise the CDN build's early `startOnLoad` microtask (wrapper module) or make sure there are no bare `pre.mermaid` elements at import.
  - Fix `mermaid.css`: scope `.mermaid { … }` to the container (`div.mermaid`) because of #9504, and drop `.nodeLabel`.
- **Detection regexes** (`MERMAID_START` in `shiki/languages.js`, `MERMAID_RE` in `milelo.de_bookstack.js`): add `swimlane` without `-beta`, `json`, `yaml`, `c4-beta`, and `radar` / `treeView` / `venn` / `cynefin` / `usecase` without `-beta`.
- **Lost in plain 13:** KaTeX math in labels (now MathJax via a plugin), `fa:` icons, HTML labels, ELK. They render as text with warnings, which is acceptable for CourseForge's prompt (no HTML, no ELK). Check in a browser before shipping; none of this was rendered here.
