# MathJax 4 configuration, package contents, vendoring (checked 2026-11-30)

## Configuration blocks (browser components)

The global `window.MathJax` object must be set **before** the component script
is loaded; the component reads it once at startup.

```js
window.MathJax = {
  loader: {
    load: ['[tex]/color'],                 // extra components to load at startup
    paths: {                               // [name] prefixes for URLs
      mathjax: '...',                      // default: AC.getRoot() = directory of the component script
      tex: '[mathjax]/input/tex/extensions',   // where [tex]/<ext> lives (default, seen in the bundle)
      fonts: 'https://cdn.jsdelivr.net/npm/@mathjax',  // 4.1: fonts and font extensions ('@mathjax' in node)
      sre: '[mathjax]/sre',                // speech worker + mathmaps (default, seen in the bundle)
    },
    source: {},                            // remap component names to URLs
  },
  startup: {
    typeset: true,                         // typeset the page at startup (CF: false)
    ready() { MathJax.startup.defaultReady(); /* then your code */ },
    pageReady() { return MathJax.startup.defaultPageReady(); },
    polyfillHasOwn: true,                  // 4.1
  },
  tex: {
    packages: { '[+]': ['color'], '[-]': ['require', 'autoload'] },
    inlineMath: [['\\(', '\\)']],          // the default; '$' must be added deliberately
    displayMath: [['$$', '$$'], ['\\[', '\\]']],   // the default (CF drops \[ \])
    processEscapes: true,                  // the default: \$ -> $ (CF: false)
    numberPattern: /.../,                  // v4 name of v3 `digits`
    tags: 'none' | 'ams' | 'all',          // equation numbering [values from v3 docs]
    macros: { R: '\\mathbb{R}' },
  },
  output: {                                // common to svg and chtml; may also be given in svg/chtml blocks
    font: 'mathjax-newcm',                 // or mathjax-stix2, mathjax-tex, ... (+ -nofont component)
    fontPath: '[fonts]/%%FONT%%-font',     // %%FONT%% -> font name, %%VERSION%% -> MathJax version
    fontExtensions: [],                    // 4.1, e.g. ['mathjax-euler']
    displayAlign: 'center', displayIndent: '0',
    displayOverflow: 'overflow',           // 'overflow' | 'scale' | 'scroll' | 'truncate' | 'linebreak' | 'elide' (not implemented)
    linebreaks: { inline: true, width: '100%', lineleading: .2 },
  },
  svg: { fontCache: 'local', useXlink: true, blacker: 3 },   // + any output option
  chtml: { /* + fontURL for woff2 when self-hosting CHTML */ },
  options: {
    enableMenu: true,
    menuOptions: { settings: { enrich, speech, braille, collapsible, assistiveMml, ... } },
    ignoreHtmlClass: 'mathjax_ignore', processHtmlClass: 'mathjax_process',
    enableExplorerHelp: true,              // 4.1
    // a11y defaults: enableEnrichment/Speech/Braille/Complexity/Explorer true
  },
};
```

CourseForge's object is in SKILL.md section 3. Notes on it:

- `svg.fontPath` is a literal URL without `%%FONT%%`. The docs say fontPath
  "must include %%FONT%%"; the 4.1.3 code only *replaces* the placeholder if
  present, so a literal path works (verified in the browser).
- `menuOptions.settings` is merged with saved settings from `localStorage`
  key **`MathJax-Menu-Settings`** every time a document is created (the Menu
  constructor runs `mergeUserSettings()`; seen in the 4.1.3 bundle). Only
  values that differ from the page's defaults are ever saved, and only by a
  user changing the menu - impossible in CF with the menu disabled. A
  same-origin page with MathJax and an enabled menu could store
  `speech: true` [theoretical; not observed]. If formulas ever hang only for
  one user, check that key.

## What `tex-mml-svg.js` (4.1.3, 1 849 738 B) contains

From its `preLoaded(...)` calls:

- `loader`, `startup`, `core`
- `input/tex` = `input/tex-base` + `[tex]/ams`, `[tex]/newcommand`,
  `[tex]/textmacros`, `[tex]/noundefined`, `[tex]/require`, `[tex]/autoload`,
  `[tex]/configmacros`
- `input/mml`
- `output/svg` with the `mathjax-newcm` SVG font data (common ranges)
- `ui/menu`
- `a11y/sre`, `a11y/semantic-enrich`, `a11y/speech`, `a11y/explorer`

Not inside, fetched on demand: dynamic font ranges (from `fontPath`), every
other TeX extension (only via autoload/require/loader.load), the speech
worker `sre/speech-worker.js` and `sre/mathmaps/*` (when speech is on), font
extensions (from `[fonts]`, e.g. `mathjax-mhchem-font-extension`).

Other combined components in the package root (sizes in bytes, 4.1.3):
`tex-mml-svg.js` 1 849 738, `tex-svg.js` 1 849 625, `mml-svg.js` 1 702 534,
`tex-mml-chtml.js` 997 558, `tex-chtml.js` 997 445, `mml-chtml.js` 850 354,
`*-nofont.js` variants 727-889 KB, `core.js` 141 170, `startup.js` 17 116,
`loader.js` 11 379. The package also holds `a11y/`, `input/`, `output/`,
`ui/` (`lazy.js`, `menu.js`, `no-dark-mode.js`, `safe.js`), `sre/`,
`node-main.*`, `require.mjs`.

`input/tex/extensions/` in the package (41 files): action, ams, amscd,
autoload, bbm, bboldx, bbox, begingroup, boldsymbol, braket, bussproofs,
cancel, cases, centernot, color, colortbl, colorv2, configmacros, dsfont,
empheq, enclose, extpfeil, fontsizev3, gensymb, html, mathtools, mhchem,
newcommand, noerrors, noundefined, physics, require, setoptions, tagformat,
texhtml, textcomp, textmacros, unicode, units, upgreek, verb.

## Font package `@mathjax/mathjax-newcm-font@4.1.3`

1 124 files, 49 MB unpacked. Relevant directories:

- `svg/dynamic/` - **40 files, 9 968 318 B** - vendored as
  `assets/vendor/mathjax/newcm-4.1.3/svg/dynamic/`:
  PUA, accents-b-i, accents, arabic, arrows, braille-d, braille, calligraphic,
  cherokee, cyrillic-ss, cyrillic, devanagari, double-struck, fraktur,
  greek-ss, greek, hebrew, latin-b, latin-bi, latin-i, latin, marrows, math,
  monospace-ex, monospace-l, monospace, mshapes, phonetics-ss, phonetics,
  sans-serif-b, sans-serif-bi, sans-serif-ex, sans-serif-i, sans-serif-r,
  sans-serif, script, shapes, symbols-b-i, symbols, variants (`.js` each).
- `chtml/woff2/` (105 files) and `chtml/dynamic/` - only for CHTML output.
- `svg.js`, `chtml.js` - the font data (already inside the combined component).
- `tex-mml-svg-mathjax-newcm.js`, `tex-mml-chtml-mathjax-newcm.js`, `mjs/`, `cjs/`.

URL MathJax builds for a range: `<fontPath>/svg/dynamic/<range>.js`
(`dynamicPrefix = <fontPath>/svg/dynamic`, seen in the bundle).

## Update procedure

In the session scratchpad (never run anything from inside an unpacked package):

```bash
V=4.1.4          # example: the new mathjax version
F=4.1.4          # the new @mathjax/mathjax-newcm-font version (has matched so far)
W=<scratchpad>/mathjax-$V && mkdir -p "$W" && cd "$W"
npm view mathjax dist-tags; npm view @mathjax/mathjax-newcm-font dist-tags
npm view mathjax@$V dependencies        # names the font version range it expects
npm pack mathjax@$V @mathjax/mathjax-newcm-font@$F
mkdir mj font && tar xzf mathjax-$V.tgz -C mj && tar xzf mathjax-mathjax-newcm-font-$F.tgz -C font
grep -c sourceMappingURL mj/package/tex-mml-svg.js font/package/svg/dynamic/*.js | grep -v ':0$'   # expect nothing
ls font/package/svg/dynamic | wc -l     # 40 for 4.1.3 - a change means new/renamed ranges
```

Into the project:

```bash
P=<project>/assets/vendor/mathjax
cp "$W/mj/package/tex-mml-svg.js" "$P/tex-mml-svg.js"
mkdir -p "$P/newcm-$F/svg/dynamic"
cp "$W"/font/package/svg/dynamic/*.js "$P/newcm-$F/svg/dynamic/"
rm -rf "$P/newcm-4.1.3"                 # the old folder, once nothing points at it
# assets/js/core/math.js:  new URL('../../vendor/mathjax/newcm-<F>', import.meta.url)
```

Checks:

1. `cmp` each copied file against the package (or count/size).
2. Browser: `node .claude/skills/mathjax-4/scripts/serve.mjs <project>/assets/vendor <scratch-test-dir>`
   with `render-check.html` copied into the test dir, open
   `http://127.0.0.1:8765/render-check.html?font=newcm-<F>`. Expect every case
   `ok` in well under a second, the dynamic files fetched from the new folder,
   `requests to other hosts: none`, all `enable*` false. A `timeout after 8 s`
   means MathJax is waiting for something (speech worker, wrong font path).
3. In the app's preview: inline and display formulas, `\mathcal{A}`,
   `\text{Жизнь}`, a long inline sum, both themes.
4. Release notes for changed TeX output (like 4.1.2's font sizes) - mention
   them in the CourseForge changelog if authors will notice.
5. VENDOR.md: the two MathJax rows (version, folder name, file count) and the
   prose ("holds all 40 of them, 9.5 MB"; "change the path in core/math.js").
6. This skill: versions, measured table, sources date.

If core and font versions ever diverge, name the folder after the **font**
version (it is the font's files) and keep the literal path in `math.js`;
`%%VERSION%%` would then point at the wrong folder.
