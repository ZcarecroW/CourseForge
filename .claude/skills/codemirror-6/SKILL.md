---
name: codemirror-6
description: CodeMirror 6 and Lezer as vendored in CourseForge on 2026-12-27 - @codemirror/view 6.44.5, state 6.7.6, language 6.13.1, streamparser 6.0.0, commands 6.11.2, search 6.7.3, autocomplete 6.20.4, lang-markdown 6.5.3, lang-html 6.4.12, lang-css 6.3.1, lang-javascript 6.2.5, lang-php 6.0.2, @lezer/common 1.5.7, highlight 1.2.5, lr 1.4.14, markdown 1.8.3, html 1.3.14, css 1.3.9, javascript 1.5.8, php 1.0.6, style-mod 4.1.5, w3c-keyname 2.2.8, crelt 1.0.7, @marijn/find-cluster-break 1.0.4, legacy-modes 6.5.5 (all npm `latest` that day). Covers the architecture (state, view, transactions, effects, facets, compartments, precedence), decorations, view plugins, state fields, keymaps, theming and style-mod, languages (LanguageSupport, StreamLanguage with the 103 legacy modes, lang-markdown and nested fenced-code parsing, HighlightStyle and tags), autocomplete, search, scrolling and requestMeasure, everything that changed from 6.37 (mid-2025) to 6.44 (EditorView.coveredMargins replacing scrollMargins, block wrappers, showDialog, ViewPlugin arguments, undirectional selections, the @codemirror/streamparser split, EditContext now Android-only, repositories moved to code.haverbeke.berlin) and the pitfalls (an unmapped bare specifier leaves the editor blank, duplicate @codemirror/state instances, IME/composition). Load it for any editor work - assets/js/components/MarkdownEditor.js, assets/js/core/languages.js (MODES table), assets/css/editor.css cm- classes, scroll sync with the preview - for any change to the import map in index.html or to assets/vendor/codemirror/, whenever a task names an @codemirror/* or @lezer/* specifier, style-mod, w3c-keyname or crelt, and before updating the vendored CodeMirror files. Training data from before late 2026 is stale on these versions; re-verify with the Sources section.
---

# CodeMirror 6 + Lezer in CourseForge - state of 2026-11-30

Everything here was checked on **2026-11-30** against the npm registry, the
packages' published `dist/index.js` / `dist/index.d.ts` and `CHANGELOG.md`
(via unpkg and code.haverbeke.berlin) and codemirror.net. Anything marked
**[unverified]** was not confirmed from a primary source that day.

Long material lives in `references/`:

- [references/project-wiring.md](references/project-wiring.md) - every file,
  the import map, `MarkdownEditor.js` piece by piece, the CSS class contract,
  the 28 grammar-backed ids and the **121 legacy-mode languages** table.
- [references/api-cookbook.md](references/api-cookbook.md) - longer, verified
  code for decorations, widgets, fields, plugins with arguments, facets,
  filters, completion sources, search, dialogs, measuring, covered margins,
  block wrappers.
- [references/changes-2025-2026.md](references/changes-2025-2026.md) - every
  feature and behaviour change per package from mid-2025 to 2026-11-30, and the
  2026-11 update in detail.
- [references/updating.md](references/updating.md) - the update procedure,
  step by step, with the commands and the record of the 2026-11-30 run.
- `scripts/check-codemirror.mjs` - read-only checker: import map vs. bare
  specifiers vs. named exports vs. modes vs. `languages.js`.

## The rules that matter most here

1. **Every bare specifier a vendored file imports must be in the import map of
   `index.html`.** An unmapped one ("Failed to resolve module specifier") makes
   the lazy `import('@/components/MarkdownEditor.js')` reject, and the user sees
   "The editor could not be loaded" instead of an editor. This happened with
   `@codemirror/streamparser` (new dependency of `@codemirror/language` 6.13).
   Run `node .claude/skills/codemirror-6/scripts/check-codemirror.mjs` after
   any vendor or import-map change.
2. **One URL per module.** A file reached by two URLs (a relative path and
   the mapped specifier, or two different `?v=` stamps) is two module
   instances. Two `@codemirror/state` instances break `instanceof` and throw
   "Unrecognized extension value in extension set ... multiple instances of
   @codemirror/state are loaded". Application code imports CodeMirror **only**
   by specifier.
3. **`@codemirror/language-data` stays absent.** It loads languages with dynamic
   `import('@codemirror/lang-…')` of packages that are not vendored. Languages
   are wired explicitly: grammar packages in `MarkdownEditor.js` (`PACKAGES`),
   stream modes in `core/languages.js` (`MODES`).
4. **No colours in JS.** `HighlightStyle` maps tags to `cm-md-*` / `cm-tk-*`
   classes and markers to `cm-cf-*`; `assets/css/editor.css` paints them from the
   design tokens. Do not add `EditorView.theme` colour specs.
5. **Vendored files are untransformed upstream `dist/index.js`** (style-mod:
   `src/style-mod.js`; find-cluster-break: `src/index.js`; w3c-keyname, crelt:
   `index.js`), renamed after their specifier. Never edit them.
6. **A changed vendor file needs a new URL stamp to reach users**: every map
   target carries `?v=<CF_VERSION>` and `assets/vendor/.htaccess` caches for a
   year as `immutable`. Bump `CF_VERSION` (src/bootstrap.php) and run
   `php tools/assets.php` when releasing; `tests/assets.test.php` checks it.
7. **Check what a file imports, not what its package.json declares.**
   `@codemirror/lang-javascript` 6.2.5 declares `@codemirror/lint` but its dist
   never imports it (types only) - so it is correctly not vendored.

## Versions vendored (= npm `latest`, checked 2026-12-27)

| Specifier | File | Version | Released |
|---|---|---|---|
| `@codemirror/state` | `state.js` | 6.7.6 | 2026-09-22 |
| `@codemirror/view` | `view.js` | **6.44.5** | 2026-12-24 |
| `@codemirror/language` | `language.js` | 6.13.1 | 2026-10-07 |
| `@codemirror/streamparser` | `streamparser.js` | 6.0.0 | 2026-10-07 |
| `@codemirror/commands` | `commands.js` | **6.11.2** | 2026-11-25 |
| `@codemirror/search` | `search.js` | **6.7.3** | 2026-11-25 |
| `@codemirror/autocomplete` | `autocomplete.js` | 6.20.4 | 2026-10-19 |
| `@codemirror/lang-markdown` | `lang-markdown.js` | **6.5.3** | 2026-11-28 |
| `@codemirror/lang-html` / `-css` / `-javascript` / `-php` | `lang-*.js` | 6.4.12 / 6.3.1 / 6.2.5 / 6.0.2 | |
| `@lezer/common` | `lezer-common.js` | **1.5.7** | 2026-11-25 |
| `@lezer/highlight` | `lezer-highlight.js` | 1.2.5 | 2026-09-28 |
| `@lezer/lr` | `lezer-lr.js` | **1.4.14** | 2026-12-14 |
| `@lezer/markdown` | `lezer-markdown.js` | **1.8.3** | 2026-11-30 |
| `@lezer/html` / `css` / `javascript` / `php` | `lezer-*.js` | **1.3.14** / 1.3.9 / **1.5.8** / 1.0.6 | |
| `style-mod` | `style-mod.js` | **4.1.5** | 2026-11-17 |
| `w3c-keyname`, `crelt`, `@marijn/find-cluster-break` | | 2.2.8, 1.0.7, 1.0.4 | |
| `@codemirror/legacy-modes` (by URL, `modes/`) | 103 files | 6.5.5 | |

Bold = updated on 2026-12-27 from view 6.44.2, lr 1.4.13, markdown 1.8.2,
html 1.3.13, javascript 1.5.7 (Part 0 of references/changes-2025-2026.md).
The 2026-11-30 update before it moved view 6.43.15, commands 6.11.1, search
6.7.2, lang-markdown 6.5.2, @lezer/common 1.5.5, lr 1.4.12, markdown 1.8.1,
javascript 1.5.6, style-mod 4.1.4. None of them added a bare specifier or
removed an export; all dependency ranges are satisfied (view 6.44 needs
`@codemirror/state ^6.7.0`). Details: references/changes-2025-2026.md.

## Architecture in one page

- **`EditorState`** (`@codemirror/state`) is immutable: `doc` (a `Text`),
  `selection` (`EditorSelection` of `SelectionRange`s, `main`), and the values
  of all **facets** and **state fields** produced by its configuration.
- **Transactions**: `state.update(spec)` -> `Transaction`; its `.state` is the
  new state. A `TransactionSpec` holds `changes` (`{from, to?, insert?}`, array,
  or `ChangeSet`), `selection`, `effects`, `annotations`, `scrollIntoView`,
  `userEvent` (`"input.type"`, `"delete"`, `"undo"`, `"select.pointer"` ...),
  `filter`, `sequential`. All positions in one spec (including every entry
  of a `changes` array) refer to the document *before* the transaction; when
  several specs are passed together, a spec with `sequential: true` refers to
  the document produced by the specs before it.
- **`EditorView`** (`@codemirror/view`) owns the DOM (`dom` > `scrollDOM`
  `.cm-scroller` > `contentDOM` `.cm-content`), and is updated only through
  `view.dispatch(...specs | transactions)`. Never mutate the DOM inside it;
  never dispatch from inside an update ("Calls to EditorView.update are not
  allowed while an update is in progress").
- **Effects** (`StateEffect.define<T>({map?})`) are typed messages in a
  transaction, read by fields (`tr.effects`, `e.is(type)`).
  **Annotations** (`Annotation.define<T>()`) are metadata (`Transaction.userEvent`,
  `.addToHistory`, `.remote`, `.time`).
- **Facets** (`Facet.define({combine, compare?, static?, enables?})`) collect
  inputs from the configuration into one output: `facet.of(v)`,
  `facet.compute(deps, s => v)`, `facet.from(field)`. Most configuration is a
  facet (`EditorState.tabSize`, `EditorView.editable`, `EditorView.decorations`).
- **State fields** (`StateField.define({create, update, compare?, provide?})`)
  hold derived state updated per transaction; `provide: f =>
  EditorView.decorations.from(f)` feeds a facet.
- **Extensions** are nested arrays of facet inputs, fields, view plugins,
  `Prec.*()` wrappers and `Compartment` instances - flattened and deduplicated
  (the same object twice counts once).
- **Precedence**: `Prec.highest | high | default | low | lowest`; inside one
  level, earlier in the tree wins. Keymaps and DOM handlers are tried in
  precedence order.
- **Compartments** make part of a configuration replaceable:
  `const c = new Compartment()`, put `c.of(ext)` in the config, later
  `view.dispatch({effects: c.reconfigure(newExt)})`. `StateEffect.reconfigure`
  replaces everything, `StateEffect.appendConfig` adds at the top level.
- **View plugins** (`ViewPlugin.fromClass` / `define`) live with the view:
  `update(u: ViewUpdate)`, `destroy()`, optional `docViewUpdate(view)`, spec
  `{decorations, eventHandlers, eventObservers, provide}`. Since **6.37** a
  plugin may take an argument and must then be added with `plugin.of(arg)`.
- **`ViewUpdate`** gives `state`, `startState`, `transactions`, `changes`,
  `docChanged`, `selectionSet`, `viewportChanged`, `viewportMoved`,
  `heightChanged`, `geometryChanged`, `focusChanged`.
- **DOM read/write cycle**: the view batches layout reads and DOM writes per
  animation frame; join it with `view.requestMeasure({read, write?, key?})`.

## Creating an editor and changing it

```js
import { EditorState, EditorSelection, Compartment } from '@codemirror/state';
import { EditorView, keymap, lineNumbers } from '@codemirror/view';
import { history, defaultKeymap, historyKeymap } from '@codemirror/commands';

const lock = new Compartment();
const view = new EditorView({
  parent: host,                       // or call host.append(view.dom) yourself
  state: EditorState.create({
    doc: 'Hello',
    extensions: [lineNumbers(), history(), keymap.of([...defaultKeymap, ...historyKeymap]),
                 lock.of(EditorView.editable.of(true))],
  }),
  // dispatchTransactions(trs, view) { view.update(trs) }   // optional hook
});

view.dispatch({ changes: { from: 0, insert: '> ' } });                 // insert
view.dispatch(view.state.replaceSelection('text'));                     // replace every selection range
view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: next } }); // whole doc
view.dispatch({ selection: { anchor: 5 }, scrollIntoView: true });
view.dispatch(view.state.changeByRange((r) => ({ changes: { from: r.from, insert: '*' },
                                                 range: EditorSelection.range(r.from + 1, r.to + 1) })));
view.dispatch({ effects: lock.reconfigure(EditorView.editable.of(false)) });
view.setState(EditorState.create({ doc, extensions }));  // new document, history reset
view.destroy();
```

- `EditorViewConfig`: `state`, `parent`, `root` (Document/ShadowRoot),
  `scrollTo` (an effect, e.g. from `view.scrollSnapshot()`),
  `dispatchTransactions`; the single-transaction `dispatch` option is
  **deprecated**.
- Read-only needs both halves: `EditorView.editable.of(false)` (contenteditable)
  **and** `EditorState.readOnly.of(true)` (what commands check). Neither blocks
  programmatic dispatch.
- Listening: `EditorView.updateListener.of((u) => { if (u.docChanged) ... })`.
- Do not echo an external value back into the editor when the editor produced
  it (compare strings first, as `MarkdownEditor.js` does with `echoing`).

## Decorations (summary - full code in references/api-cookbook.md)

- `Decoration.mark({class, attributes, inclusive})`, `Decoration.widget({widget,
  side, block})`, `Decoration.replace({widget?, block?, inclusive?})`,
  `Decoration.line({class, attributes})` (at line start).
- Build a `DecorationSet` with `RangeSetBuilder` (in order: "Ranges must be
  added sorted by `from` position and `startSide`") or `Decoration.set(ranges,
  true)` to sort.
- Provide them from a **view plugin** (`decorations: v => v.decorations`, only
  for the visible viewport - `view.visibleRanges`) or a **state field**
  (`EditorView.decorations.from(field)`). Block decorations and replacements
  that cross line breaks **must** come from a field or a direct facet value:
  plugins throw "Block decorations may not be specified via plugins".
- Map existing sets with `deco.map(tr.changes)` instead of rebuilding.
- `MatchDecorator({regexp, decoration | decorate})` + `createDeco(view)` /
  `updateDeco(update, deco)` handles regex-based marks (used here for the
  cross-reference, cloze and token markers).
- `WidgetType`: `toDOM(view)`, `eq(other)` (important for reuse),
  `updateDOM(dom, view, from)` (third argument, the previous widget, since
  **6.40**), `ignoreEvent`, `estimatedHeight`, `destroy`.
- `EditorView.atomicRanges` makes ranges cursor-atomic;
  `EditorView.outerDecorations` sits at the bottom of the precedence stack.
- New in **6.39**: **block wrappers** (`BlockWrapper.create({tagName,
  attributes})`, `EditorView.blockWrappers` facet) put DOM elements around
  groups of lines; `rank` for nesting since 6.43.

## Keymaps

```js
keymap.of([
  { key: 'Mod-s', run: save, preventDefault: true },   // Mod = Cmd on macOS, Ctrl elsewhere
  { key: 'Mod-Shift-z', run: redo, preventDefault: true },
  { key: 'Tab', run: indentMore, shift: indentLess },
  { key: 'Alt-ArrowUp', mac: 'Ctrl-ArrowUp', run: moveLineUp },
  { key: 'Escape', run: close, scope: 'editor search-panel', stopPropagation: true },
]);
```

- Fields: `key`, `mac`, `win`, `linux`, `run`, `shift`, `any`, `scope`,
  `preventDefault`, `stopPropagation`. A `run` returning `true` stops the
  search. Earlier bindings and higher `Prec` win.
- `indentWithTab` captures Tab; keyboard users get out with Escape then Tab
  (Escape enables tab-focus mode for 2 s) or Ctrl-m / Shift-Alt-m on macOS
  (`toggleTabFocusMode`, in `defaultKeymap`); code can call
  `view.setTabFocusMode(on | ms)`.
- `@codemirror/commands` additions since mid-2025: `addCursorAbove` /
  `addCursorBelow` (Mod-Alt-ArrowUp/Down, 6.9), `deleteGroupForwardWin`
  (6.10), `canUndoSelection` / `canRedoSelection` (6.11, fixed in 6.11.2).
- The project adds `Mod-Shift-z` -> `redo` because `historyKeymap` gives
  Windows only Ctrl-Y.

## Theming and style-mod

- `EditorView.theme(spec, {dark?})` - scoped to editors that include it;
  `EditorView.baseTheme(spec)` - lowest-precedence defaults, may use `&light`
  / `&dark` selectors; `&` is the editor root (`.cm-editor`).
  `EditorView.darkTheme.of(bool)` tells base themes which variant to use - the
  project toggles it through a compartment when the app theme changes.
- Specs are compiled by **style-mod** into generated class names (`ͼ1`, ...) and
  mounted per document (a `<style>` element in documents, adopted stylesheets
  in shadow roots). `EditorView.cspNonce` supplies a nonce if a `style-src`
  CSP is ever added (the current CSP sends none).
- style-mod **4.1.5** (2026-11-17): selectors are split on top-level commas
  only (commas inside `:is(...)`, `[attr="a,b"]` no longer break them), and
  properties starting with `--` (custom properties) are no longer mangled
  (`_suffix` stripping and camelCase-to-dash conversion used to apply).
- The base theme's selection rule is
  `&dark.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground`
  (unchanged in 6.44.2); `editor.css` mirrors that shape to win. If a future
  view release changes base-theme selectors, recheck `editor.css` lines ~95-120.

## Language support

- **`Language`** wraps a Lezer `Parser` plus a language-data facet;
  `LRLanguage.define({name, parser: parser.configure({props: [...]}),
  languageData})`. **`LanguageSupport(language, support?)`** bundles it with
  extra extensions (completion, folding ...).
- **`StreamLanguage.define(streamParser)`** turns a CodeMirror-5-style mode into
  a `Language`. Since language 6.13 the base `StreamParser` type and
  `StringStream` live in **`@codemirror/streamparser`** (re-exported by
  `@codemirror/language`, which imports it by specifier - hence its map
  entry). `@codemirror/legacy-modes/mode/<name>.js` exports such parsers
  (`python`, `clike`'s `java`/`cpp`/`csharp`..., `sql`'s `standardSQL`...).
  The stream parser re-parses in chunks 4x smaller since 6.11.3.
- **`LanguageDescription.of({name, alias, extensions, load})`** describes a
  lazily loaded language; `ParseContext.getSkippingParser(promise)` gives a
  placeholder parser that skips the range and re-parses when the promise
  resolves - the project's fenced-code loader is built on it.
- **Mixed parsing**: `parseMixed((node, input) => ({parser, overlay?,
  bracketed?}) | null)` from `@lezer/common` mounts inner parses; `bracketed`
  (common 1.5) marks the inner tree so `IterMode.EnterBracketed` and
  language-at-position work. Since common **1.5.6** `parseMixed` spreads its
  search over several `advance` calls, so long documents with many nested
  regions respect the parse time budget.
- **`markdown(config)`** (`@codemirror/lang-markdown`): `base`
  (`markdownLanguage` = CommonMark + GFM + subscript/superscript/emoji;
  `commonmarkLanguage`), `codeLanguages` (array of `LanguageDescription` or
  `(info) => Language | LanguageDescription | null`), `defaultCodeLanguage`,
  `extensions` (Lezer `MarkdownExtension`s - may include `{wrap: parseMixed(...)}`),
  `addKeymap` (Enter continues markup, Backspace deletes markup),
  `completeHTMLTags`, `htmlTagLanguage`, **`pasteURLAsLink`** (on by default
  since 6.4.0; 6.5.3 also wraps selections containing inline markup).
- **Highlighting**: Lezer grammars attach `@lezer/highlight` **tags**
  (`tags.keyword`, `tags.heading1`, modifiers `tags.definition(tags.variableName)`,
  `tags.special(...)`, `tags.function(...)`) via `styleTags`.
  `HighlightStyle.define([{tag, class | color | ...}], {scope?, all?,
  themeType?})` + `syntaxHighlighting(style, {fallback?})`;
  `classHighlighter` emits fixed `tok-*` classes; `defaultHighlightStyle` is
  the stock palette. More specific tags win over parents
  (`heading1` before `heading`).
- Tree access: `syntaxTree(state)`, `ensureSyntaxTree(state, upto, timeout)`,
  `forceParsing(view, upto)`, `tree.resolveInner(pos, side)`,
  `node.getChild(name)`, `tree.iterate({enter})`.

## Autocomplete and search (short)

- `autocompletion({override?, activateOnTyping, closeOnBlur, maxRenderedOptions,
  icons, addToOptions, compareCompletions, filterStrict, ...})`; sources
  `(ctx) => CompletionResult | null` using `ctx.matchBefore(/\w*/)`,
  `ctx.explicit`, returning `{from, options, validFor}`. Completions have
  `label`, `displayLabel`, `detail`, `info`, `apply`, `type`, `boost`,
  `section`, `commitCharacters`, **`sortText`** (6.20); sections may use
  `rank: "dynamic"` (6.19). Per-language sources go through
  `language.data.of({autocomplete})`. The project uses only `closeBrackets()`.
- `search({top, caseSensitive, literal, wholeWord, regexp, createPanel,
  scrollToMatch})`, `searchKeymap`, `openSearchPanel`, `SearchQuery` (plus a
  custom **`test`** predicate since 6.6), `setSearchQuery`, `SearchCursor` /
  `RegExpCursor` (results carry **`precise`** since 6.7),
  `highlightSelectionMatches()`. 6.7.3 fixed whole-word matches at the end of
  a search range and missed results in cross-line regexp cursors with filters.

## Scrolling and measuring

- Scroll a position: `view.dispatch({effects: EditorView.scrollIntoView(pos,
  {y: 'nearest' | 'start' | 'end' | 'center', x, yMargin, xMargin})})`
  (margins default 5 px). The view corrects for estimated line heights after
  measuring - prefer this over writing `scrollDOM.scrollTop` when exactness
  far from the viewport matters.
- `EditorView.cursorScrollMargin` (6.41) sets the margin used when scrolling
  the cursor into view; `view.scrollSnapshot()` + `EditorViewConfig.scrollTo`
  restore a scroll position; `EditorView.scrollHandler` intercepts scrolling.
- **`EditorView.coveredMargins`** (6.44) - elements covering part of the
  editor (sticky headers, fixed gutters, panels) report screen coordinates
  up to which they cover each side: `(view) => ({top?, bottom?, left?, right?,
  elt}) | null`. **`EditorView.scrollMargins` is deprecated** (still works,
  converted internally). The project uses neither.
- Geometry: `lineBlockAt(pos)`, `lineBlockAtHeight(h)` (heights relative to
  `documentTop`), `documentTop`, `documentPadding`, `coordsAtPos(pos, side)`,
  `posAtCoords({x, y}, precise?)`, `posAndSideAtCoords` (6.39), `viewport`,
  `visibleRanges`, `defaultLineHeight`, `scaleX/scaleY`. Heights outside the
  rendered viewport are **estimates**.
- Join the measure cycle instead of reading layout in an update:

```js
view.requestMeasure({
  key: 'my-overlay',                          // dedupes repeated requests
  read: (v) => v.coordsAtPos(v.state.selection.main.head),
  write: (rect, v) => { if (rect) overlay.style.top = rect.top + 'px'; },
});
```

## What changed since mid-2025 (a 2025 model will not know)

| Since | Package | Change |
|---|---|---|
| 2026-04-15 | all | Repos moved from GitHub to **code.haverbeke.berlin** (Forgejo); GitHub archived, npm unchanged. GitHub tags stop at view 6.41.0 / common 1.5.2. |
| view 6.37 | view | `ViewPlugin` arguments + `.of(arg)`; `showDialog` / `getDialog` panel dialogs |
| view 6.38 | view | gutters `side: "after"`; **EditContext only on Android Chrome ≥126** (commit 6ea9dd61, not in changelog) |
| view 6.39 | view | content drawing rewritten ("tile tree"); block wrappers; `posAndSideAtCoords` |
| view 6.40-6.43 | view | `WidgetType.updateDOM(dom, view, from)`; `cursorScrollMargin`; `activateHover`, `closeHoverTooltip(tooltip)`; block-wrapper `rank`; `visualLineSide` deprecated (6.43.13) |
| view 6.44 | view | **`coveredMargins` replaces deprecated `scrollMargins`**; many composition, iOS/Android, height-estimate and panel-scroll fixes |
| state 6.6-6.7 | state | `EditorSelection.range(..., assoc)`, `extend(.., .., assoc)`; **undirectional** selection ranges (`EditorSelection.undirectionalRange`, `range.undirectional`), used for double/triple-click selections (view 6.43.2) |
| language 6.13 | language | `@codemirror/streamparser` split out (**new bare specifier**) |
| lezer/common 1.3-1.5 | common | prop `merge`; `SyntaxNode.prop()`; bracketed nested trees + `IterMode.EnterBracketed` |
| lezer/markdown 1.5-1.8 | markdown | `getDelimiterAt`; exported link/image/emphasis delimiters; public `Line.markers` |
| lang-markdown 6.4-6.5 | lang-markdown | `pasteURLAsLink` (default on); configurable `insertNewlineContinueMarkupCommand` |
| autocomplete 6.19-6.20 | autocomplete | `rank: "dynamic"` sections; `sortText` |
| search 6.6-6.7 | search | `SearchQuery.test`; `precise` on cursor matches |

## Pitfalls

- **Blank editor** = module resolution error in the console. Check the import
  map first (rule 1), then a `?v=` stamp mismatch, then a missing file.
- **Duplicate module instances** (rule 2). Also arises if someone adds a second
  copy of a package (e.g. an esm.sh bundle that inlines `@codemirror/state`).
- **Mixing versions across cache**: a returning visitor with old files cached
  under the same `?v=` gets old and new modules mixed - always restamp.
- **IME / composition**: avoid replacing the document or decorations wholesale
  while `view.composing` is true; the view protects the composition DOM, but
  a full-document replace from outside (the `modelValue` watcher) during
  composition can interrupt it **[inferred, not tested]** - the watcher skips
  the replace when the strings are equal, which covers the normal echo.
  view 6.44.0 no longer gets stuck "composing" when `compositionend` is
  never fired. Android Chrome (126+) uses `EditContext` (input arrives
  through it, not DOM mutation); other browsers use contenteditable +
  MutationObserver. `EditorView.EDIT_CONTEXT = false` before creating views
  turns it off (the switch exists in source, not in the public typings -
  **[unverified as supported API]**).
- **Reading layout in `update()`** forces synchronous reflow and can loop -
  use `requestMeasure`.
- **Block decorations from plugins** throw - use a state field.
- **Unsorted RangeSetBuilder input** throws.
- **Mutable extension values** (a new object each time, e.g.
  `EditorView.theme({...})` created per render) defeat dedupe and cause
  reconfiguration churn - hoist them to module level.
- **Heights far from the viewport are estimates**, so line-to-pixel mapping
  (scroll sync) is approximate until those lines have been rendered once.
- **`lang-markdown` keymap**: Enter/Backspace behave markup-aware; it returns
  false inside fenced code since 6.3.2.
- **`StreamLanguage` modes are not Lezer grammars**: no `foldNodeProp`,
  coarse trees; fine for colouring fenced blocks.

## How THIS project wires it (details: references/project-wiring.md)

- `index.html` lines 46-69: 24 map entries, each
  `"./assets/vendor/codemirror/<file>.js?v=<CF_VERSION>"`.
- `assets/js/components/MarkdownEditor.js` is the **only** module that imports
  `@codemirror/*` / `@lezer/*`. It is lazy-loaded with `defineAsyncComponent`
  by ContentTab, DetailsTab, StructureTab and PromptWorkbench (with a loading
  and an error stand-in).
- Props: `modelValue`, `placeholder`, `resetKey` (new value = new
  `EditorState`, history reset), `gutter`, `markers`, `tokens`, `outline`,
  `label`, `readonly`. Emits `update:modelValue`, `scroll`. Exposes
  `topLine()`, `scrollToLine(n)`, `insertAtCursor(text)`, `focus()`.
- Two compartments: `darkness` (`EditorView.darkTheme`) and `editing`
  (`EditorView.editable` + `EditorState.readOnly`).
- Fenced code: not `codeLanguages`, but its own `parseMixed` wrapper passed as
  `markdown({extensions: [{wrap}]})`, which reads the block's text so
  `core/detect.js` can pick a language for empty or wrong info strings. A
  language resolves to a grammar package (`PACKAGES`, 28 ids over lang-js /
  html / css / php, lang-php itself lazily imported) or a legacy mode
  (`editorMode(id)` from `core/languages.js`, 121 ids, imported by URL
  `../../vendor/codemirror/modes/<file>.js` with `stamped()`), with
  `ParseContext.getSkippingParser(pending)` until it arrives.
- Markers: three `MatchDecorator` view plugins - `cm-cf-xref`
  (`(🔗 Title)`), `cm-cf-cloze` (`{{c1::…}}`), `cm-cf-token` (`{{name}}` in
  prompts, `{{Tag, Tag}}` in outlines).
- Scroll sync (`core/scrollsync.js`) calls `topLine()` / `scrollToLine()`,
  which use `lineBlockAtHeight`, `documentTop`, `documentPadding` and write
  `scrollDOM.scrollTop` directly.
- Status 2026-11-30: no project code uses a deprecated or changed API
  (`scrollMargins`, `dispatch` config, `visualLineSide`: none). Nothing must
  change for the update.

## Updating next time (details and commands: references/updating.md)

1. `npm view <pkg> version` for all 24 packages + `@codemirror/legacy-modes`;
   compare with VENDOR.md.
2. Read each package's CHANGELOG between the vendored and new version
   (code.haverbeke.berlin `/<org>/<repo>/raw/branch/main/CHANGELOG.md`; unpkg
   has it for `@codemirror/*` but not for `@lezer/common`, `@lezer/lr`,
   `style-mod`). A minor bump of view or state needs a careful read.
3. Download each new file into its own empty scratch directory with the
   VENDOR.md URL pattern, named like the vendored file.
4. `node .claude/skills/codemirror-6/scripts/check-codemirror.mjs --overlay <dir>`
   - must report 0 errors. Any new bare specifier => vendor that package too,
   add its map entry, add a VENDOR.md row.
5. Check dependency ranges: `npm view <pkg>@<new> dependencies` against the
   vendored versions (especially `@codemirror/state` for view, and
   `@lezer/common` for every `@lezer/*`).
6. Grep the project for anything deprecated/changed in the new typings
   (`dist/index.d.ts`: search "Deprecated").
7. Copy files, update VENDOR.md, bump `CF_VERSION` and run
   `php tools/assets.php`, then `php tests/run.php assets`.
8. Browser check: Content tab loads, no console errors, a ```python block is
   coloured (legacy mode), a ```php block too (lazy lang-php), an empty fence
   is detected, Ctrl+F panel, dark/light switch, readonly in Details.
9. Update this skill: versions, date, changes table.

## Sources (checked 2026-11-30)

- npm registry: `npm view <pkg> version|time|dependencies` for every package above.
- Combined changelog: https://codemirror.net/docs/changelog/
- Reference manual: https://codemirror.net/docs/ref/ ; System guide:
  https://codemirror.net/docs/guide/ ; Examples: https://codemirror.net/examples/
- Repositories: https://code.haverbeke.berlin/codemirror ,
  https://code.haverbeke.berlin/lezer , https://code.haverbeke.berlin/marijn/style-mod
- Changelogs: https://code.haverbeke.berlin/codemirror/view/raw/branch/main/CHANGELOG.md ,
  https://code.haverbeke.berlin/lezer/common/raw/branch/main/CHANGELOG.md ,
  https://code.haverbeke.berlin/lezer/lr/raw/branch/main/CHANGELOG.md ,
  https://unpkg.com/@codemirror/view@6.44.2/CHANGELOG.md (same pattern for
  commands, search, lang-markdown, state, language, autocomplete,
  @lezer/markdown, @lezer/javascript)
- style-mod 4.1.5 commits: https://code.haverbeke.berlin/marijn/style-mod/commits/branch/main
  (no CHANGELOG file; verified by diffing 4.1.4 and 4.1.5 `src/style-mod.js`)
- Typings used to verify APIs: https://unpkg.com/@codemirror/view@6.44.2/dist/index.d.ts
  (and the same for each package/version above)
- Forge migration: https://discuss.codemirror.net/t/codemirrors-migration-to-forgejo/9706
- EditContext Android-only: https://code.haverbeke.berlin/codemirror/view/commit/6ea9dd610bec3a366eb8946f4c9fb1c1a61f208e
- Tile-tree rewrite start: https://code.haverbeke.berlin/codemirror/view/commit/56466f154c09174bec4f1048973c5c48fad3af48
  (first commit touching `src/tile.ts`, 2025-11-14; 6.39.0 tagged 2025-12-08)
