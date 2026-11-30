---
name: mathjax-4
description: MathJax (TeX/MathML typesetting) as CourseForge runs it on 2026-11-30 - mathjax 4.1.3 and @mathjax/mathjax-newcm-font 4.1.3 (both released 2026-07-03, npm `latest`, nothing newer), vendored as the combined component `assets/vendor/mathjax/tex-mml-svg.js` plus all 40 dynamic SVG glyph-range files in `assets/vendor/mathjax/newcm-4.1.3/svg/dynamic/`, loaded by a script tag from assets/js/core/math.js on the first formula and converted one formula at a time with tex2svgPromise; the BookStack side (assets/bookstackdev/js/milelo.de_bookstack.js) loads `mathjax@4/tex-mml-chtml.js` from jsDelivr and typesets the page. Covers every v3 -> v4 change (new default font mathjax-newcm with dynamic font ranges and fontPath / %%FONT%% / %%VERSION%%, no /es5 path, -full components and all-packages removed, @mathjax/src replaces mathjax-full, speech generation in a web worker, accessibility on by default and why `options.menuOptions.settings` must switch it off, line breaking incl. inline breaks into several SVGs, ESM builds, textmacros everywhere), 4.1.x changes (fontExtensions, loader.paths.fonts, polyfillHasOwn, enableExplorerHelp, ui/no-dark-mode, corrected \large/\small sizes and fontsizev3), the loader/startup/options configuration, typesetPromise/typesetClear/tex2svgPromise/svgStylesheet, TeX packages and what the combined file preloads, SVG vs CHTML, the measured behaviour of CourseForge's config, and the exact update procedure (the font folder name contains the version and math.js must change with it). Load it before editing assets/js/core/math.js, the math parts of assets/js/core/markdown.js or enhance.js, the `mjx-container` rules in assets/css/editor.css, the MathJax block in assets/bookstackdev/js/milelo.de_bookstack.js, assets/vendor/mathjax/**, the MathJax rows of assets/vendor/VENDOR.md, or when a task mentions MathJax, LaTeX/TeX formulas, \( \) or $$ delimiters, tex2svg, mjx-container, mathjax-newcm, fontPath, speech worker, SRE, menuOptions or updating MathJax. Training data before mid-2025 knows only v3; re-verify with the URLs in Sources.
---

# MathJax 4 in CourseForge - state of 2026-11-30

Checked on **2026-11-30** against the npm registry, GitHub releases of
`mathjax/MathJax` and `mathjax/MathJax-src`, docs.mathjax.org, the unpacked
`mathjax@4.1.3` and `@mathjax/mathjax-newcm-font@4.1.3` packages, and by
running the vendored files in a browser with CourseForge's exact
configuration. **[unverified]** marks the rest.

More detail:

- [references/v3-to-v4.md](references/v3-to-v4.md) - every v3 -> v4 and 4.1.x
  change, with what it means here.
- [references/config-and-vendoring.md](references/config-and-vendoring.md) -
  configuration blocks and API, what `tex-mml-svg.js` contains, font package
  layout, the update procedure.
- `scripts/serve.mjs` + `scripts/render-check.html` - render a fixed formula
  set with the vendored files and CourseForge's config, list every fetched
  file, flag hangs.

---

## 1. Versions (verified 2026-11-30)

| Package | Version | Released | In CourseForge |
|---|---|---|---|
| `mathjax` (components) | **4.1.3** | 2026-07-03 | `assets/vendor/mathjax/tex-mml-svg.js` (1 849 738 B, byte-identical to the package) |
| `@mathjax/mathjax-newcm-font` | **4.1.3** | 2026-07-03 | `assets/vendor/mathjax/newcm-4.1.3/svg/dynamic/*.js` - all 40 files, 9 968 318 B, byte-identical |
| `@mathjax/src` (TypeScript/ESM source; was `mathjax-full`) | 4.1.3 | 2026-07-03 | not used |

`npm view mathjax dist-tags` -> `latest: 4.1.3` (`beta`/`alpha` tags are old
4.0 pre-releases). Release history: 4.0.0 2025-08-04, 4.1.0 2025-12-16,
4.1.1 2026-02-19, 4.1.2 2026-05-03, 4.1.3 2026-07-03. **MathJax is current;
nothing to update.**

## 2. If your training data knows only v3, these are wrong

| v3 habit | v4 reality |
|---|---|
| `https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.js` | No `/es5/`: `mathjax@4/tex-mml-chtml.js`. On jsDelivr `mathjax@4.1.3/es5/...` is a 404 (checked); only Node `import`/`require` map `./es5/*` to `./*` via package.json `exports`. |
| Default font: MathJax TeX | Default **`mathjax-newcm`** (New Computer Modern, far larger coverage). `mathjax-tex` is the old font; 11 fonts total. |
| Fonts are part of the component | Common glyphs are in the combined file; **rarer ranges** (calligraphic, fraktur, double-struck, script, Cyrillic, Greek variants, arrows...) are separate *dynamic* files fetched on demand from `fontPath` (default jsDelivr). |
| `MathJax.tex2svg()` is fine | Synchronous calls can fail with "retry" errors when a dynamic range is needed - use `tex2svgPromise()`, `typesetPromise()`. |
| Accessibility is opt-in | Enrichment, speech, Braille, explorer are **on by default** and speech runs in a **web worker** loaded from `<mathjax>/sre/speech-worker.js`. |
| `enableMenu: false` turns the extras off | No. The menu extension is inside every combined component and its `settings` overwrite the `enable*` options. Turn them off in `options.menuOptions.settings`. |
| No line breaking | Automatic line breaking: display (`displayOverflow: 'linebreak'`) and **inline** (`linebreaks.inline: true` by default - an inline formula becomes several `<svg>`s). |
| `tex-mml-chtml-full.js`, `[tex]/all-packages` | Removed. Use the normal component + `autoload` or explicit `loader.load`. |
| `mathjax-full` npm package | `@mathjax/src`. |
| `digits` TeX option | `numberPattern`. |
| `internalSpeechTitles` (SVG) | Removed. |
| `Loader.preLoad()` | `Loader.preLoaded()`. |
| `\large`, `\small` sizes | Corrected in 4.1.2 (`\tiny`/`\Tiny` were swapped, larger sizes off by one); `[tex]/fontsizev3` restores the old ones. |

## 3. How CourseForge uses MathJax

**Preview - `assets/js/core/math.js`** (the delimiter contract: `\( … \)`
inline, `$$ … $$` display; `core/markdown.js` lifts formulas out during
tokenising and leaves `.cf-math` placeholders; `core/enhance.js` calls
`renderMath(tex, display)` for each):

```js
const SCRIPT_URL = stamped(new URL('../../vendor/mathjax/tex-mml-svg.js', import.meta.url).href);
// MathJax builds the file names under this itself, so no stamp can reach them.
const FONT_URL = new URL('../../vendor/mathjax/newcm-4.1.3', import.meta.url).href;   // line ~33

globalThis.MathJax = {
  tex: {
    packages: { '[-]': ['require', 'autoload'] },   // nothing fetched on demand; no \href via autoload
    inlineMath: [['\\(', '\\)']],
    displayMath: [['$$', '$$']],
    processEscapes: false,
  },
  svg: { fontCache: 'local', displayAlign: 'left', displayIndent: '0', fontPath: FONT_URL },
  options: {
    enableMenu: false,
    menuOptions: { settings: { enrich: false, speech: false, braille: false, collapsible: false } },
  },
  startup: { typeset: false },                        // never scan the page
};
// <script src=SCRIPT_URL async>; onload: await MathJax.startup.promise;
// append MathJax.svgStylesheet() once (id MJX-SVG-styles, looked up in <head> only)
const node = await MathJax.tex2svgPromise(tex, { display });   // <mjx-container>
// then remove every href/xlink:href that is not '#<id defined inside this node>'
```

- One formula at a time, never `typeset()` on the container: a `$$` inside a
  code block can never be picked up.
- Output is **not** passed through DOMPurify (it would strip the custom
  elements); instead the href filter keeps only internal glyph references
  (`<use xlink:href="#MJX-...">`, `useXlink: true` is the SVG default) and
  drops everything else, which closes `\mmlToken` with an `href` attribute.
- Cache: 400 entries keyed by `b|i` + TeX.
- Failure paths reset `loading` so a later formula retries.
- `assets/css/editor.css`: `.prose mjx-container { color: currentcolor }`,
  display margin reset, `mjx-container svg { max-width: 100% }`. MathJax draws
  in `currentColor`, so theme switches need no re-render.

**Published pages - `milelo.de_bookstack.js`** (`CONFIG.math`): loads
`https://cdn.jsdelivr.net/npm/mathjax@4/tex-mml-chtml.js` (floating major ->
4.1.3), CHTML output with web fonts from jsDelivr, same delimiters,
`options.ignoreHtmlClass: 'shiki-block|mermaid|mermaid-source|cm-editor|auto-embed|tex2jax_ignore'`,
`startup.ready()` -> `defaultReady()` then `typesetPromise()` on every
`bookstack-dom-change`. Accessibility stays at v4 defaults there (online, so
the worker loads from jsDelivr).

### Measured on 2026-11-30 (vendored 4.1.3, browser)

| Check | Result |
|---|---|
| CourseForge config as is | every formula renders in 1-40 ms; only local files fetched; no request to another host |
| `\mathcal{A} + \mathfrak{B} + \mathbb{R} + \mathscr{C}` | fetched `newcm-4.1.3/svg/dynamic/{calligraphic,fraktur,double-struck,script}.js` |
| `\text{Жизнь}` | fetched `.../dynamic/cyrillic.js` |
| `a+b+...` (30 terms, inline) | one `mjx-container` holding **30 `<svg>`** elements (inline line-break points) |
| `enable*` flags after startup | `enableEnrichment/Speech/Braille/Explorer/Complexity/Collapsible = false` |
| **without** `menuOptions.settings` | first formula never resolves; worker 404 at `vendor/mathjax/sre/speech-worker.js`; console `NetworkError ... importScripts` |
| `enableSpeech:false, enableBraille:false, enableEnrichment:false, enableExplorer:false, enableComplexity:false` **instead of** menuOptions | still hangs - the menu settings win |
| `fontPath: '.../newcm-%%VERSION%%'` | MathJax substitutes its own version: fetched `newcm-4.1.3/...` |

## 4. Rules that must survive any edit or update

1. **The font folder name carries the version and `core/math.js` names it.**
   On a font update: new folder `newcm-<v>`, change `FONT_URL` in
   `assets/js/core/math.js` (~line 33), delete the old folder, update
   VENDOR.md. MathJax builds the dynamic file URLs itself
   (`<fontPath>/svg/dynamic/<range>.js`), so the `?v=` stamp cannot reach them
   and the year-long `immutable` cache would otherwise serve old glyphs.
   Option: `newcm-%%VERSION%%` lets MathJax insert its *own* version (verified
   above) - only correct while core and font are released in lockstep (true for
   every 4.x so far); the explicit name is the safer default.
2. **Keep `options.menuOptions.settings` with `enrich/speech/braille: false`.**
   `sre/` is not vendored; with speech on, every formula waits forever.
3. **Keep `require` and `autoload` removed.** Both fetch extension files
   (would 404 / reach a CDN), and autoload is what provides `\href` (`html`
   extension). Only what `tex-mml-svg.js` preloads exists: base, `ams`,
   `newcommand`, `textmacros`, `noundefined`, `configmacros`. **Measured
   2026-11-30:** in the preview `\color`, `\textcolor`, `\boldsymbol`,
   `\cancel`, `\ce`, `\bbox`, `\braket`, `\enclose`, `\class`, `\unicode`,
   `\coloneqq`, `\dv`, `\SI`, `\verb` and the `CD`/`numcases` environments
   render as red macro names (`noundefined`) or an error box - while BookStack,
   with autoload, renders them. `\mathbb`, `\mathscr`, `\operatorname`,
   `\pmb`, `\xrightarrow`, `\tag`, `pmatrix`, `cases`, `align` work.
   **Tested fix** (scratch copy, 4.1.3): vendor the wanted files from the
   mathjax package's `input/tex/extensions/` (e.g. `color.js` 6.8 KB,
   `boldsymbol.js`, `cancel.js`, `braket.js`, `mathtools.js` 22 KB,
   `enclose.js`, `verb.js`) and load them up front:

   ```js
   const EXT = ['color', 'boldsymbol', 'cancel', 'braket', 'mathtools', 'enclose', 'verb'];
   globalThis.MathJax = {
     loader: { paths: { tex: TEX_EXT_URL /* folder holding <name>.js */ }, load: EXT.map((e) => `[tex]/${e}`) },
     tex: { packages: { '[+]': EXT, '[-]': ['require', 'autoload'] }, /* delimiters as now */ },
     // svg, options, startup unchanged
   };
   ```

   All of them then render, `\href` stays undefined, nothing leaves the
   server - **except `mhchem`**: `\ce` makes the loader fetch
   `https://cdn.jsdelivr.net/npm/@mathjax/mathjax-mhchem-font-extension/svg.js`
   (the `[fonts]` path), so it also needs that package vendored and
   `loader.paths.fonts` pointed at it. `bbox` accepts a CSS string - review
   before enabling. The extension URLs are built by MathJax, so put the
   version in their folder name, exactly like the font folder.
4. **Use the promise APIs** (`tex2svgPromise`, `typesetPromise`) - dynamic
   font ranges make synchronous conversion unreliable.
5. **Never add DOMPurify on MathJax output** and never drop the href filter.
6. **Do not use `texhtml`** (`allowTexHTML`): it puts unfiltered HTML from TeX
   into the page; the docs warn against it where readers enter expressions.

## 5. API cheat sheet (v4, browser components)

```js
// configuration object must exist before the component script runs
window.MathJax = { loader: {...}, startup: {...}, tex: {...}, svg: {...}, options: {...} };

await MathJax.startup.promise;                 // resolves when ready (and after initial typeset)
MathJax.version                                // '4.1.3'
await MathJax.tex2svgPromise(tex, { display, em, ex, containerWidth, scale });  // -> <mjx-container>
await MathJax.tex2mmlPromise(tex, { display }); // -> MathML string
await MathJax.mathml2svgPromise(mml);          // MathML input is in tex-mml-* components
MathJax.svgStylesheet()                        // <style id="MJX-SVG-styles"> for converted output
await MathJax.typesetPromise([elements])       // typeset in place (BookStackDev); omit arg = whole document
MathJax.typesetClear([elements])               // forget typeset math before removing/replacing it
MathJax.texReset()                             // reset equation numbers and \label refs
MathJax.startup.document.outputJax.font.loadDynamicFiles()   // preload every range (offline export)
Object.keys(MathJax.startup.document.outputJax.font.constructor.dynamicFiles)  // range names
```

`startup.ready()` override: call `MathJax.startup.defaultReady()` inside it;
`startup.pageReady()` runs the initial typeset (skipped with `typeset: false`).

## 6. SVG vs CHTML (why the preview is SVG)

- SVG: glyph outlines as `<path>`s; common ones inside `tex-mml-svg.js`, rare
  ranges as JS files under `svg/dynamic/`. No web fonts, nothing to configure
  for MIME types. `fontCache: 'local'` (default) puts `<defs>` per formula and
  references them with `<use>`; `'global'` shares one cache for all paths on
  the page (each formula then depends on defs outside itself - would break
  CourseForge's href filter, which keeps only references to ids inside the
  same node); `'none'` inlines the paths without caching.
- CHTML: HTML + CSS + **woff2 web fonts** (`chtml/woff2/`, 105 files for
  newcm, plus `chtml/dynamic/`) - needs those served with the right type and
  CORS; better text selection and smaller DOM. BookStackDev uses CHTML because
  jsDelivr serves the fonts.
- Output is chosen by the component file: `tex-mml-svg.js` vs `tex-mml-chtml.js`.
  `-nofont` variants omit the default font for use with another font.

## 7. Updating next time (full procedure: references/config-and-vendoring.md)

1. `npm view mathjax dist-tags time --json` and
   `npm view @mathjax/mathjax-newcm-font dist-tags time --json`.
2. Release notes since 4.1.3:
   `gh api repos/mathjax/MathJax/releases --jq '.[].tag_name'` and the detailed
   `gh api repos/mathjax/MathJax-src/releases/tags/<v> --jq .body`. Look for:
   option renames, accessibility defaults, menu settings, font path rules,
   changed TeX output (like the 4.1.2 font sizes).
3. Scratch dir: `npm pack mathjax@<v> @mathjax/mathjax-newcm-font@<v>`, unpack.
4. Copy `package/tex-mml-svg.js` over `assets/vendor/mathjax/tex-mml-svg.js`;
   copy the font's `package/svg/dynamic/*.js` into a **new** folder
   `assets/vendor/mathjax/newcm-<fontversion>/svg/dynamic/`; delete the old
   folder; change `FONT_URL` in `assets/js/core/math.js`.
5. `grep -c sourceMappingURL` on the copied files (0 for 4.1.3).
6. Browser check: `scripts/serve.mjs` + `scripts/render-check.html?font=newcm-<v>`;
   expect all `ok`, dynamic files from the new folder, `requests to other hosts: none`,
   all `enable*` false.
7. Preview check in the app: a formula with `\mathcal`, one with Cyrillic text,
   a long inline one; both themes.
8. VENDOR.md rows (version, folder, file count, size), this skill.

## Sources (all checked 2026-11-30)

- npm: https://www.npmjs.com/package/mathjax , https://www.npmjs.com/package/@mathjax/mathjax-newcm-font
- Releases: https://github.com/mathjax/MathJax/releases/tag/4.1.3 (and 4.1.2, 4.1.1, 4.1.0, 4.0.0);
  detailed notes https://github.com/mathjax/MathJax-src/releases/tag/4.1.0 (and 4.1.1-4.1.3, 4.0.0)
- What's new in 4.0: https://docs.mathjax.org/en/latest/upgrading/whats-new-4.0.html
- Breaking changes: https://docs.mathjax.org/en/latest/upgrading/whats-new-4.0/breaking.html
- Fonts: https://docs.mathjax.org/en/latest/output/fonts.html
- Output options (fontPath, linebreaks): https://docs.mathjax.org/en/latest/options/output/index.html ;
  SVG options: https://docs.mathjax.org/en/latest/options/output/svg.html
- Line breaking: https://docs.mathjax.org/en/latest/output/linebreaks.html
- Menu options: https://docs.mathjax.org/en/latest/options/menu.html
- Accessibility / speech worker: https://docs.mathjax.org/en/latest/options/accessibility.html
- texhtml: https://docs.mathjax.org/en/latest/input/tex/extensions/texhtml.html
- Package contents: `npm pack mathjax@4.1.3`, `npm pack @mathjax/mathjax-newcm-font@4.1.3`, compared with `cmp`
