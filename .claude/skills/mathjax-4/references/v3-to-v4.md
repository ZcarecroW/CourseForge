# MathJax v3 -> v4, and the 4.1.x releases (checked 2026-11-30)

Sources: https://github.com/mathjax/MathJax/releases (short notes),
https://github.com/mathjax/MathJax-src/releases (detailed notes),
https://docs.mathjax.org/en/latest/upgrading/whats-new-4.0.html and
.../whats-new-4.0/breaking.html, the fonts / output / menu / accessibility
option pages. "CF" = consequence for CourseForge.

## 4.0.0 (2025-08-04) - what is new

From the release notes:

- 11 new fonts and a new default, **`mathjax-newcm`**, with much greater
  character coverage.
- **Line breaking** for in-line and displayed equations.
- Expression explorer updated and **on by default**.
- **Speech generation moved into a web worker** thread.
- HTML embedded in TeX and MathML (`texhtml` extension, opt-in, `allowTexHTML`).
- Available as **ES6 modules** as well as CommonJS (in `@mathjax/src`).
- New TeX extensions incl. `begingroup` (from v2, extended) and font-related
  ones; **`textmacros` in all combined components**; `mathtools` updated to the
  2022/2024 LaTeX package.
- Better CHTML baseline alignment in WebKit, better stretchy delimiters.
- More promise-based conversion and typesetting calls.
- "For many sites, the only change ... is to change the URL ... to version 4 ...
  and to remove the /es5 directory from the URL." Most v3 configurations still
  work; `startup.ready()` overrides that modify MathJax or define TeX
  extensions may need adjusting.
- The `all-packages` extension and the **`-full` components were removed**.

## 4.0.0 - breaking changes (docs "Breaking Changes" page)

1. npm: `mathjax-full` -> **`@mathjax/src`** (scoped packages; fonts are
   `@mathjax/mathjax-<name>-font`).
2. More use of promises required (dynamic fonts, speech).
3. Directory structure changed for ES modules; `/es5` removed from CDN URLs.
4. TeX: `textmacros` always included; `mathtools` updated; option `digits`
   replaced by **`numberPattern`**.
5. `AllPackages.ts` / `all-packages` removed (node: use
   `source` from `@mathjax/src/components/js/source.js`; web: import map +
   `window.MathJax` config).
6. Speech in a worker: `Sre.toSpeech()` gone; `ts/a11y/sre.ts` only does
   semantic enrichment; speech-producing calls must be promise-based; speech
   attributes are put on the DOM output, not on the internal MathML (serialised
   MathML has no speech).
7. `Loader.preLoad()` -> `Loader.preLoaded()`.
8. `CssStyles` -> `StyleJsonSheet` (`ts/util/StyleJson.js`), `StyleList` ->
   `StyleJson`, `StyleData` -> `StyleJsonData`.
9. TeX `Symbol` class -> `Token` (`Token.ts`, `TokenMap.ts`) - custom
   extensions only.
10. Some internal names PascalCase (`CHTMLmath` -> `ChtmlMath`).
11. `latest.js` removed.

Also (option pages): SVG `internalSpeechTitles` removed; menu `settings`
override the `options.a11y` block "when the menu extension is loaded".

CF: the move from 3.2.2 to 4.x happened in commit b037a70 ("... the libraries
are current"). What CF had to add because of v4: the `newcm-<v>` font folder +
`svg.fontPath`, and `options.menuOptions.settings` to keep the speech worker
from starting. `tex2svgPromise` was already promise-based.

## Defaults that changed or are new in v4 (verified in the 4.1.3 bundle unless noted)

| Option | v4 value |
|---|---|
| `output.font` | `''` -> combined components contain `mathjax-newcm` |
| `output.fontPath` | `'[fonts]/%%FONT%%-font'`; `loader.paths.fonts` = `https://cdn.jsdelivr.net/npm/@mathjax` on the web (`@mathjax` in node); `%%FONT%%` and `%%VERSION%%` are substituted |
| `displayOverflow` | `'overflow'` in the code (`displayOverflow:"overflow"`); the docs page shows `'linebreak'` under "the default settings" - trust the code, check visually |
| `linebreaks` | `{ inline: true, width: '100%', lineleading: .2 }` |
| `svg.fontCache` | `'local'`; `svg.useXlink` `true`; `svg.blacker` `3` |
| `options.ignoreHtmlClass` / `processHtmlClass` | `'mathjax_ignore'` / `'mathjax_process'` |
| `options.enableMenu` | `true` |
| `menuOptions.settings` | `enrich: true, speech: true, braille: true, assistiveMml: false, collapsible: false, breakInline: true, renderer: 'CHTML', overflow: 'Scroll', zoom: 'NoZoom', ...` (bundle defaults; the docs page lists `assistiveMml: true` - the bundle says `false`) |
| `options.a11y` | `speech: true, braille: true`; `enableEnrichment/Speech/Braille/Complexity/Explorer: true`, `enableAssistiveMml: false` (accessibility docs) |
| speech worker | `path` set automatically to `<mathjax>/sre`, `worker: 'speech-worker.js'`, `maps: <sre>/mathmaps` |

## 4.1.0 (2025-12-16)

- Compatibility with older browsers: older CSS clip techniques, `*` selectors
  removed from CSS, `Object.hasOwn()` polyfill controlled by
  **`startup.polyfillHasOwn`** (default on).
- **Dark-mode colour scheme** for MathJax's own UI (menus, dialogs, explorer),
  automatic from the system setting.
- Dialogs use `<dialog>`, movable/resizable; explorer help icon placement;
  **`options.enableExplorerHelp`** (false hides the ⓘ icon).
- Tab to links inside expressions.
- Braille "Combine with Speech" menu item; selecting hidden MathML turns
  speech/Braille off and vice versa.
- `tagformat`: `tagformat.tag` / `.ref` may return `['(', tag, ')']`.
- TeX fixes: `mhchem` arrows were swapped in 4.0; `\operatorname` spacing;
  `CD` environment; `\set` error handling; `data-latex` attributes corrected.
- Output fixes: line breaking in tables, `\vec` accent position in Safari,
  stretchy sizes.
- **New options:** `output.fontExtensions` (e.g. `['mathjax-euler']`),
  **`loader.paths.fonts`** (one place to point every font and font extension at
  your own server), `startup.polyfillHasOwn`, `options.enableExplorerHelp`.
- Build tools work in Windows PowerShell.

## 4.1.1 (2026-02-19)

- Dialog positioning in scrolled windows.
- New **`ui/no-dark-mode`** extension to disable the 4.1 dark-mode UI colours
  on pages that have no dark mode.
- Explorer handles clicks in embedded form elements and passes events to
  parents (math inside a `<button>`).
- Speech fixes; speech on inline SVG elements when inline breaks are allowed.

## 4.1.2 (2026-05-03)

- **Font-size macros corrected**: `\tiny`/`\Tiny` were reversed, `\large` and
  larger were one size too big, `\small` too small. Existing content using
  them **renders differently**. `[tex]/fontsizev3` restores the old sizes:
  `loader: { load: ['[tex]/fontsizev3'] }, tex: { packages: { '[+]': ['fontsizev3'] } }`.
  Added `\SMALL`, `\Small`, `\footnotesize` and a non-standard `\HUGE`.
  CF: `fontsizev3` is not preloaded in `tex-mml-svg.js`; the preview uses the
  corrected sizes, and so does BookStack (CDN `mathjax@4`).

## 4.1.3 (2026-07-03) - vendored

Bug-fix release: semantic-enrichment / speech-rule-engine code that could
loop forever (empty bases of sub/superscripts, initial spaces), performance
of speech for large flat expressions. CF has speech off, so mainly relevant to
BookStack.

## BookStackDev (published pages) and v4

`milelo.de_bookstack.js` uses CHTML from `cdn.jsdelivr.net/npm/mathjax@4/tex-mml-chtml.js`:

- `options.ignoreHtmlClass` is replaced by its own list
  `'shiki-block|mermaid|mermaid-source|cm-editor|auto-embed|tex2jax_ignore'` -
  the v4 default class **`mathjax_ignore` is therefore no longer honoured** on
  published pages (`tex2jax_ignore` is the v2 name). Add `mathjax_ignore` to
  the list if authors may use it.
- Accessibility stays on (v4 default): the speech worker, mathmaps and the
  explorer load from jsDelivr on every page with math. Acceptable online; if
  the page weight matters, the same `menuOptions.settings` switch works there.
- New content: it calls `typesetPromise()` (whole document) on each
  `bookstack-dom-change`. MathJax skips already-typeset math, but replaced DOM
  should be released with `MathJax.typesetClear([oldElements])` before removal
  to avoid holding references [general MathJax guidance, not measured here].
