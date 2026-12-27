---
name: dompurify-3
description: DOMPurify (the HTML sanitiser) as CourseForge runs it on 2026-12-27 - DOMPurify 3.5.2 (released 2026-12-20, npm `latest`, the security floor; "there will be no further 3.4.x release"), vendored as `assets/vendor/purify.es.mjs` behind the `dompurify` import-map entry, and mandatory for every piece of AI- or user-written HTML that reaches the DOM (the Markdown preview via v-html, Shiki-highlighted code, Mermaid SVG). Covers the API (sanitize, config options, hooks, removeHook(name, fn), isValidAttribute), the project's three policies (PROSE_POLICY in core/markdown.js, the Shiki call in core/highlight.js, the SVG/foreignObject profile in core/diagrams.js) and the global link hook, the deliberate MathJax exception in core/math.js, every release and security advisory from 3.2.4 to 3.5.2 (3.3 function-form ADD_TAGS/ADD_ATTR, 3.4.0 FORBID beats ADD, the 3.4.4 selectedcontent CVE, IN_PLACE and SAFE_FOR_TEMPLATES hardening, 3.4.18 USE_PROFILES warning, 3.5.0-3.5.2 behaviour changes), verified old-vs-new output for the project's policies, pitfalls, and the exact update procedure incl. stripping sourceMappingURL. Load it before editing assets/js/core/markdown.js, core/highlight.js, core/diagrams.js, core/math.js, core/enhance.js, any component with v-html (components/MarkdownPreview.js, components/MarkdownBlock.js, components/AppIcon.js), the `dompurify` entry in index.html or assets/vendor/VENDOR.md, and whenever a task mentions DOMPurify, purify, sanitize/sanitise, XSS, v-html, innerHTML, FORBID_TAGS, ADD_TAGS, HTML_INTEGRATION_POINTS, USE_PROFILES, hooks or the preview's security. Training data from before late 2026 misses 3.2.5-3.5.0 and roughly thirty advisories; trust this file and re-verify with the Sources URLs.
---

# DOMPurify in CourseForge - state of 2026-11-30

Checked on **2026-11-30** against the npm registry, the GitHub releases and
security advisories of cure53/DOMPurify, the README at the `3.5.0` tag, a
line-by-line diff of the 3.4.17 and 3.5.0 builds, and a browser run of the
project's three policies against both builds (identical output). Anything
marked **[unverified]** was not confirmed that day.

Long material:

- [references/changelog-and-advisories.md](references/changelog-and-advisories.md) -
  every advisory since 2025 with "does it affect CourseForge", and the release
  notes 3.2.0 → 3.5.0.
- [scripts/compare-policies.html](scripts/compare-policies.html) +
  [scripts/compare-policies.mjs](scripts/compare-policies.mjs) - runs the
  project's policies through an old and a new build in a browser and prints
  SAME/DIFF per case.

---

## 1. Version facts

| Item | Value (2026-12-27) |
|---|---|
| Vendored now | **3.5.2**, published 2026-12-20 - **minimum** (3.5.2 fixes a `SAFE_FOR_TEMPLATES` bypass through table content) |
| Previously vendored | 3.5.0 (2026-11-22); 3.5.1 lies between |
| npm dist-tags | `latest` 3.5.2 |
| File | `assets/vendor/purify.es.mjs` (readable, not minified): 94,655 bytes after stripping the map comment (25.0 KB gzip -9) |
| Source | https://unpkg.com/dompurify@3.5.2/dist/purify.es.mjs (2026-12-27: taken from the npm tarball, same file) |
| package.json | `exports["."].import` → `./dist/purify.es.mjs`; `module` the same; `browser` → `./dist/purify.js` (UMD) |
| Imports inside the file | **none** - no bare specifiers |
| `//# sourceMappingURL=purify.es.mjs.map` | **present as the last line** - must be stripped (VENDOR.md) |
| Licence | MPL-2.0 OR Apache-2.0 |
| Public API (unchanged 3.4.17 → 3.5.0) | `sanitize`, `setConfig`, `clearConfig`, `isValidAttribute`, `addHook`, `removeHook`, `removeHooks`, `removeAllHooks`, `isSupported`, `removed`, `version` |
| Hooks | `beforeSanitizeElements`, `uponSanitizeElement`, `afterSanitizeElements`, `beforeSanitizeAttributes`, `uponSanitizeAttribute`, `afterSanitizeAttributes`, `beforeSanitizeShadowDOM`, `uponSanitizeShadowNode`, `afterSanitizeShadowDOM` |

### 3.5.0 -> 3.5.2 (checked 2026-12-27)

- 3.5.1: `body`/`html` DOM node input with a forbidden root returns the
  sanitised content instead of throwing; a non-HTML-namespace `BODY`/`HTML`
  node is removed, not used as walk root; `RETURN_DOM`/`RETURN_DOM_FRAGMENT`
  are typed `| null`; `IN_PLACE` hardened for `<selectedcontent>`.
- 3.5.2: the `SAFE_FOR_TEMPLATES` bypass fix (no policy here sets that option,
  so CourseForge was not exposed); `FORCE_BODY` fixes; nested
  shadow roots sanitised once each; a clobbered `document.currentScript` can
  no longer pick the Trusted Types policy name. **Behaviour change:** an
  `ADD_TAGS`/`ADD_ATTR` *function* is now called only for names not already
  allowed - CourseForge passes arrays (`ADD_TAGS: ['foreignObject']` in
  core/diagrams.js), so it is unaffected.
- Measured with `scripts/compare-policies.html` in a real browser (built-in
  browser pane, 2026-12-27): all five cases with CourseForge's three policies
  (prose x3, Shiki output, Mermaid SVG) **SAME** between 3.5.0 and 3.5.2.

## 2. If your training data is older than late 2026, these are wrong

| You may remember | True on 2026-11-30 |
|---|---|
| Latest is 3.2.x | 3.5.0. 3.2.4 (2025-01-30) fixed CVE-2025-26791; 3.3.0 (2025-10-13), 3.4.0 (2026-04-14), 3.5.0 (2026-11-22). |
| `ADD_TAGS` / `ADD_ATTR` are arrays | Since **3.3.0** they also accept functions: `ADD_TAGS: (tagName) => boolean`, `ADD_ATTR: (attributeName, tagName) => boolean`. Function-form predicates had several bypasses fixed in 3.3.2/3.4.0. |
| `ADD_FORBID_CONTENTS` replaces the list | Since **3.3.1** it extends the default `FORBID_CONTENTS`. |
| `ADD_TAGS` beats `FORBID_TAGS` | Since **3.4.0** `FORBID_TAGS` wins over `ADD_TAGS`. |
| `removeHook(name)` pops the last hook | Since **3.2.4** `removeHook(name, fn)` removes that specific function (returns it); without `fn` it still pops the last one. |
| Mixing `USE_PROFILES` with `ALLOWED_TAGS` silently merges | `USE_PROFILES` overrides `ALLOWED_TAGS`/`ALLOWED_ATTR`; since **3.4.18** DOMPurify logs a console warning when both are given. `ADD_TAGS`/`ADD_ATTR` still extend a profile. |
| 3.4.4 is fine | **3.4.4 is deprecated** on npm - it added `selectedcontent` and with it a high-severity XSS (CVE-2026-47423), fixed in 3.4.5. Never pin 3.4.4. |
| Config options persist between calls | Per-call options are re-resolved on every `sanitize(dirty, cfg)`; 3.4.x/3.5.0 closed several leaks (hooks via `setConfig`, function predicates, a `sanitize()` called from inside a hook replacing the outer config - 3.5.0). |
| `IN_PLACE` is a cheap optimisation | Nine of the 2026 advisories concern `IN_PLACE`; 3.5.0 makes it throw when hooks/custom elements keep re-inserting nodes. Use string input. |

### 3.5.0 behaviour changes (verbatim summary of the release notes)

- `SAFE_FOR_TEMPLATES` is guaranteed for **string** input; for DOM-node input
  and `IN_PLACE` it is best effort.
- A name passing `CUSTOM_ELEMENT_HANDLING.tagNameCheck` is only kept in HTML;
  inside SVG/MathML it is removed.
- DOM-node input: `textarea`/`title` with an element child, and void elements
  with children, are removed (string input unaffected - the parser never
  produces them).
- A `sanitize()` call made from a hook no longer changes the rest of the outer
  call; pass config explicitly if you relied on that.
- `IN_PLACE` throws when a hook or custom element keeps putting a removed node
  back.

3.4.18 (in between): another `SAFE_FOR_TEMPLATES` bypass fixed; direct property
read in the clobbering check fixed; `enterkeyhint`, `exportparts`,
`inputmode`, `part` removed from the **SVG tag** allow-list (they are
attributes and remain allowed as HTML attributes); USE_PROFILES warning added;
a hook-widened allow-list no longer carries over when the hook's config object
is passed back to `sanitize()`.

## 3. How this project uses DOMPurify

VENDOR.md: "DOMPurify is not optional. Everything an AI writes is untrusted
text and the Markdown preview renders it with `v-html`". The text is written
by a language model; prompts tell it not to emit raw HTML, and the sanitiser is
what makes that true.

One shared instance (`import DOMPurify from 'dompurify'`) is used in three
modules:

1. **`assets/js/core/markdown.js`**
   - **from line 42**: `DOMPurify.addHook('afterSanitizeAttributes', ...)` adds
     `target="_blank" rel="noopener noreferrer"` to every `<a href>`. Hooks are
     global on the instance, so this also applies to the Shiki and Mermaid
     calls below (intended, see the comment). Hook changes are not re-checked
     by DOMPurify - keep this hook to setting fixed safe values.
   - **from line 62**: `addHook('uponSanitizeAttribute', ...)` keeps only the
     classes the renderer itself gives (`OWN_CLASSES`), and only where the policy
     says `OWN_CLASSES_ONLY` - a key of ours, which DOMPurify hands to the hook
     with the rest of the config (third argument). Since 5.6: with the app's own
     class names a page could draw its dialogs, `<div class="modal-scrim">`. A
     class added to the renderer has to be added to `OWN_CLASSES` too.
   - **line 244** `PROSE_POLICY`: `FORBID_TAGS: ['style','form','input','button',
     'select','option','textarea','dialog']`, `FORBID_ATTR: ['style','popover',
     'popovertarget','popovertargetaction']`, `OWN_CLASSES_ONLY: true`,
     `HTML_INTEGRATION_POINTS: { 'annotation-xml': true }`.
     Reason (the comment above it): the HTML lands in the app's own origin via
     v-html, so inline `style` could overlay the viewport and a `<form action>`
     would be a real form. `HTML_INTEGRATION_POINTS` is pinned to the default
     on purpose because `diagrams.js` widens it.
   - **line 260**: `return DOMPurify.sanitize(md.parser(tokens), PROSE_POLICY);`
     - the only producer of preview HTML (`components/MarkdownPreview.js`,
     `components/MarkdownBlock.js` bind it with `v-html`).
2. **`assets/js/core/highlight.js` line 149**: Shiki output sanitised with
   `{ HTML_INTEGRATION_POINTS: { 'annotation-xml': true } }`. Inline `style`
   is allowed here - Shiki's dual theme writes `--shiki-light`/`--shiki-dark`
   custom properties in `style` attributes.
3. **`assets/js/core/diagrams.js` lines 137-143**: Mermaid SVG sanitised with
   `USE_PROFILES: { svg: true, svgFilters: true, html: true }`,
   `ADD_TAGS: ['foreignObject']`,
   `HTML_INTEGRATION_POINTS: { foreignobject: true, 'annotation-xml': true }`
   - Mermaid writes node labels as HTML inside `<foreignObject>`; naming it as
   an integration point lets that HTML through while it is still sanitised as
   HTML (no `onerror`, no `javascript:` hrefs, no `<script>`). The SVG
   profile allows the `<style>` element Mermaid embeds.

**Deliberate exception - `assets/js/core/math.js` (lines 104-131):** MathJax
output is *not* passed through DOMPurify (it would strip MathJax's custom
elements). Instead TeX `autoload` is off (removes `\href`) and every `href`/
`xlink:href` is removed unless it is a bare `#fragment` naming an id inside the
same fragment (MathJax glyph `<use>` references). Keep that filter intact when
touching math rendering.

`components/AppIcon.js` uses `v-html` for SVG path strings defined in that file
(static, not user data) - no sanitiser needed, and none should be added for
data from elsewhere: route such data through DOMPurify instead.

### Verified output for the project's policies (3.4.17 vs 3.5.0)

Run with `scripts/compare-policies.html` on 2026-11-30 - **all five cases
identical** between 3.4.17 and 3.5.0:

- prose: `<a href="https://...">` gains `target`/`rel`; `javascript:` href
  removed (anchor kept); **task-list `<input type="checkbox">` removed**
  (`<li> todo</li>`); `kbd`, `sub`, `details/summary`, `abbr title` kept.
- prose hostile: `onerror` stripped, `<script>` inside SVG removed, `<form>`/
  `<button>` removed (text kept), `style` attribute and `<style>` removed,
  the `math > mi > style > img` mXSS pattern emptied.
- prose placeholders: `.cf-code` with `data-info`, `.cf-diagram` and
  `.cf-math` text (`A--&gt;B`, `x_i &lt; y`) and `<th align>` survive.
- Shiki: `style="--shiki-light:...;--shiki-dark:..."` and `tabindex` survive.
- Mermaid: `<style>`, `<foreignObject>` with XHTML `<div style>`, links inside
  labels (with the hook's `target`/`rel`), `<marker>`, `<path>` survive;
  SVG `<a href="javascript:...">` loses the href; `<img onerror>` inside
  `foreignObject` loses the handler.

**No project code must change for 3.5.0.** Nothing in the project uses
`IN_PLACE`, `RETURN_DOM*`, `SAFE_FOR_TEMPLATES`, `CUSTOM_ELEMENT_HANDLING`,
function-form `ADD_*`, `setConfig`, or calls `sanitize()` inside a hook, and
`diagrams.js` combines `USE_PROFILES` with `ADD_TAGS` only (no warning).

## 4. The API (3.5.0)

```js
import DOMPurify from 'dompurify';

const clean = DOMPurify.sanitize(dirty, {
  // allow-lists (replace defaults)
  ALLOWED_TAGS: ['p', 'a'], ALLOWED_ATTR: ['href'],
  // or profiles (override ALLOWED_*; do not combine with them)
  USE_PROFILES: { html: true, svg: true, svgFilters: true, mathMl: true },
  // extend / restrict (FORBID_* wins over ADD_* since 3.4.0)
  ADD_TAGS: ['foreignObject'],             // or (tagName) => boolean (3.3.0+)
  ADD_ATTR: ['target'],                    // or (attrName, tagName) => boolean (3.3.0+)
  FORBID_TAGS: ['style'], FORBID_ATTR: ['style'],
  FORBID_CONTENTS: [...], ADD_FORBID_CONTENTS: ['x'],   // ADD_ extends the default (3.3.1+)
  ALLOW_DATA_ATTR: true,                   // default true
  ALLOW_ARIA_ATTR: true,                   // default true
  ALLOWED_URI_REGEXP: /^(?:https?|mailto):/i,           // keep it linear-time
  ADD_URI_SAFE_ATTR: [], ADD_DATA_URI_TAGS: [],
  HTML_INTEGRATION_POINTS: { 'annotation-xml': true },  // default; foreignobject must be named explicitly
  MATHML_TEXT_INTEGRATION_POINTS: { mi: true, mo: true, mn: true, ms: true, mtext: true },
  SAFE_FOR_XML: true,                      // default; drops attribute values containing -->, ]>, </style ...
  KEEP_CONTENT: true,                      // keep text of removed elements
  SANITIZE_DOM: true, SANITIZE_NAMED_PROPS: false,      // clobbering protection / user-content- prefix
  WHOLE_DOCUMENT: false, FORCE_BODY: false,
  RETURN_DOM: false, RETURN_DOM_FRAGMENT: false, RETURN_TRUSTED_TYPE: false,
  // IN_PLACE, NAMESPACE, PARSER_MEDIA_TYPE, CUSTOM_ELEMENT_HANDLING,
  // TRUSTED_TYPES_POLICY, SAFE_FOR_TEMPLATES, ALLOW_SELF_CLOSE_IN_ATTR,
  // ALLOW_UNKNOWN_PROTOCOLS also exist - none are used here.
});

// Hooks are global on the instance and apply to every later sanitize() call.
const hook = (node, data, config) => { /* data is non-null for uponSanitizeAttribute */ };
DOMPurify.addHook('uponSanitizeAttribute', hook);
DOMPurify.removeHook('uponSanitizeAttribute', hook);   // specific function (3.2.4+)
DOMPurify.removeHooks('uponSanitizeAttribute');        // all of one kind
DOMPurify.isValidAttribute('a', 'href', 'javascript:x'); // false
```

Default URI allow-list (3.5.0): `https?`, `ftps?`, `mailto`, `tel`, `callto`,
`sms`, `cid`, `xmpp`, `matrix` (added 3.2.6), plus relative/scheme-less URLs.

## 5. Pitfalls

1. **Sanitise last, insert immediately.** Anything that rewrites the HTML after
   `sanitize()` (string replace, re-parsing in another context such as an
   attribute, a `<textarea>` or SVG) voids the guarantee (README). In this
   project the output goes straight into `v-html` or `innerHTML`.
2. **Each fragment is sanitised for where it lands.** `core/enhance.js` puts
   Shiki and Mermaid markup into nodes *inside* the already-sanitised preview
   via `innerHTML`; that is safe only because each of those strings was
   sanitised by its own call. Any new `innerHTML` must follow the same rule.
3. **Hooks are process-wide.** A hook added in one module changes every
   sanitise call in the app (the link hook in `markdown.js` is registered at
   module load, before any preview renders). Prefer per-call config; if a hook
   is needed temporarily, add it, sanitise, and `removeHook(name, fn)` in a
   `finally`.
4. **Attribute values with markup are dropped.** With the default
   `SAFE_FOR_XML`, values matching `--!?>`, `]>` or `</style|script|title|
   xmp|textarea|noscript|iframe|noembed|noframes` are removed, and `/>` is
   removed unless `ALLOW_SELF_CLOSE_IN_ATTR`. That is why Mermaid source and
   TeX travel as element text, not attributes, in `core/markdown.js`. A fenced
   block whose info string contains `-->` loses its `data-info`.
5. **`input` is forbidden in prose** - task-list checkboxes from marked are
   removed. Render them differently (a `checkbox` renderer emitting a span)
   rather than allowing `input`.
6. **Do not mix `USE_PROFILES` with `ALLOWED_TAGS/ATTR`** (warning since
   3.4.18; profiles win). Extend profiles with `ADD_TAGS`/`ADD_ATTR`.
7. **`foreignObject` and `HTML_INTEGRATION_POINTS` belong to diagrams only.**
   Widening them in the prose policy would let HTML-in-SVG through where no
   one expects it - the reason both prose calls pin the default explicitly.
8. **`DOMPurify.removed` is not a security signal** (README) - do not branch
   on it.
9. **Closed shadow roots and `setHTMLUnsafe()`/`parseHTMLUnsafe()` with
   `<template shadowrootmode="closed">`** cannot be sanitised; never pre-parse
   untrusted markup that way. String input is unaffected.
10. **The config object you pass is frozen.** `sanitize(dirty, cfg)` calls
    `Object.freeze(cfg)` (3.4.17 and 3.5.0 alike; shallow). `PROSE_POLICY`
    and the other policies are constants, so this is harmless - but never
    build a policy object you intend to mutate later; spread a fresh one per
    call instead. (3.4.17 also skipped re-parsing when the same object was
    passed twice in a row; 3.5.0 re-parses every call.)
11. **Node/Vitest**: DOMPurify needs a DOM; the README recommends the latest
    jsdom and calls happy-dom unsafe. For checks, use a real browser
    (`scripts/compare-policies.html`).

## 6. Updating the vendored file next time

1. `npm view dompurify dist-tags --json`, `npm view dompurify time --json`.
   Read every release since the vendored one
   (https://github.com/cure53/DOMPurify/releases) and the advisories
   (`gh api repos/cure53/DOMPurify/security-advisories --jq '.[] | "\(.published_at[:10]) \(.ghsa_id) \(.severity) \(.summary)"'`).
   Skip any version npm marks deprecated (e.g. 3.4.4).
2. Download into a fresh scratch directory outside the project:
   `curl -sSL -o purify.es.mjs https://unpkg.com/dompurify@X.Y.Z/dist/purify.es.mjs`
   (header line: `/*! @license DOMPurify X.Y.Z ...`). Keep the old build next
   to it as `../old/purify.es.mjs`.
3. Check imports - there must be none:
   `grep -oE "\bfrom\s*[\"'][^\"']+[\"']|\bimport\s*\(" purify.es.mjs`.
4. **Strip the last line** `//# sourceMappingURL=purify.es.mjs.map`
   (`sed -i '/^\/\/# sourceMappingURL=/d' purify.es.mjs`).
5. Diff old vs new (`diff old/purify.es.mjs new/purify.es.mjs`) - the file is
   readable - and look at allow-list arrays (`html$1`, `svg$1`, `html`, `svg`,
   `mathMl`), `_parseConfig`, `_isValidAttribute`, `_isUnsafeAttributeValue`.
6. Serve the scratch directory on 127.0.0.1 (e.g.
   `python -I -m http.server 8765 --bind 127.0.0.1 --directory <scratch>`),
   copy `scripts/compare-policies.*` into `<scratch>/check/`, open
   `http://127.0.0.1:8765/check/compare-policies.html` in a browser and
   explain every DIFF. Update the policies in the script first if the project's
   policies changed.
7. Replace `assets/vendor/purify.es.mjs`, update version/URL in
   `assets/vendor/VENDOR.md`; bump `CF_VERSION`, run `php tools/assets.php`
   (the vendor directory is served `immutable`, so the `?v=` stamp must change).
8. Smoke-test the preview: links open in a new tab, a Mermaid flowchart shows
   labels, a fenced block is highlighted, raw `<script>`/`<img onerror>` in
   Markdown renders inert.

## Sources (all checked 2026-11-30)

- npm: `npm view dompurify time --json`, `npm view dompurify dist-tags --json`, `npm view dompurify@3.5.0 exports module browser main --json`
- Release 3.5.0: https://github.com/cure53/DOMPurify/releases/tag/3.5.0
- Release 3.4.18: https://github.com/cure53/DOMPurify/releases/tag/3.4.18
- All releases: https://github.com/cure53/DOMPurify/releases
- Advisories: https://github.com/cure53/DOMPurify/security/advisories
- CVE-2025-26791 / GHSA-vhxf-7vqr-mrjg: https://github.com/advisories/GHSA-vhxf-7vqr-mrjg
- README at 3.5.0: https://github.com/cure53/DOMPurify/blob/3.5.0/README.md
- Builds: https://unpkg.com/dompurify@3.5.0/dist/purify.es.mjs, https://unpkg.com/dompurify@3.4.17/dist/purify.es.mjs
- marked README (recommends DOMPurify on marked output): https://unpkg.com/marked@18.3.0/README.md
- Project files: assets/js/core/markdown.js, core/highlight.js, core/diagrams.js, core/math.js, core/enhance.js, assets/vendor/VENDOR.md
