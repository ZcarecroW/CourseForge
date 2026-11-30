# CodeMirror 6 API cookbook (verified against the 2026-11-30 typings)

Every signature below was checked against the `dist/index.d.ts` of the
vendored version (view 6.44.2, state 6.7.6, language 6.13.1, commands 6.11.2,
search 6.7.3, autocomplete 6.20.4, lang-markdown 6.5.3, @lezer/common 1.5.7,
@lezer/highlight 1.2.5). The snippets are illustrations, not project code -
in CourseForge they would live in `MarkdownEditor.js` (the only module allowed
to import CodeMirror) and colour through classes in `editor.css`.

## 1. State field with decorations driven by effects

```js
import { StateField, StateEffect } from '@codemirror/state';
import { EditorView, Decoration } from '@codemirror/view';

const addHit = StateEffect.define({
  map: ({ from, to }, change) => ({ from: change.mapPos(from), to: change.mapPos(to) }),
});
const clearHits = StateEffect.define();
const hitMark = Decoration.mark({ class: 'cm-cf-hit' });

export const hits = StateField.define({
  create: () => Decoration.none,
  update(deco, tr) {
    deco = deco.map(tr.changes);                       // keep positions in step with edits
    for (const e of tr.effects) {
      if (e.is(addHit)) deco = deco.update({ add: [hitMark.range(e.value.from, e.value.to)], sort: true });
      else if (e.is(clearHits)) deco = Decoration.none;
    }
    return deco;
  },
  provide: (f) => EditorView.decorations.from(f),
});

// Use: include `hits` in the extensions, then
view.dispatch({ effects: addHit.of({ from: 0, to: 5 }) });
// Or add it lazily: view.dispatch({ effects: [StateEffect.appendConfig.of(hits), addHit.of(r)] })
```

A field is required for block widgets and for replacements that span line
breaks (plugins throw "Block decorations may not be specified via plugins").

## 2. Viewport-only decorations from a view plugin

```js
import { RangeSetBuilder } from '@codemirror/state';
import { ViewPlugin, Decoration } from '@codemirror/view';

const tabbedLine = Decoration.line({ class: 'cm-cf-tabbed' });

export const tabbedLines = ViewPlugin.fromClass(class {
  constructor(view) { this.decorations = this.build(view); }
  update(u) { if (u.docChanged || u.viewportChanged) this.decorations = this.build(u.view); }
  build(view) {
    const b = new RangeSetBuilder();               // add() in from/startSide order only
    for (const { from, to } of view.visibleRanges) {
      for (let pos = from; pos <= to;) {
        const line = view.state.doc.lineAt(pos);
        if (line.text.startsWith('\t')) b.add(line.from, line.from, tabbedLine);
        pos = line.to + 1;
      }
    }
    return b.finish();
  }
}, { decorations: (v) => v.decorations });
```

For regex marks use `MatchDecorator` (as the project's `marker()` does):
`new MatchDecorator({regexp, decoration: Decoration.mark({class})})`, then
`createDeco(view)` in the constructor and `updateDeco(update, deco)` in
`update`. `decorate(add, from, to, match, view)` lets one match produce several
decorations.

## 3. View plugin with an argument (view 6.37+)

```js
const ruler = ViewPlugin.define((view, column) => {
  const dom = view.dom.appendChild(document.createElement('div'));
  dom.className = 'cm-cf-ruler';
  const place = () => view.requestMeasure({
    key: dom,
    read: (v) => v.defaultCharacterWidth * column,
    write: (x) => { dom.style.left = x + 'px'; },
  });
  place();
  return { update(u) { if (u.geometryChanged) place(); }, destroy() { dom.remove(); } };
});

extensions: [ruler.of(80)]          // a plugin with an argument has no `.extension`; use .of()
```

Spec options for `fromClass` / `define`: `decorations`, `eventHandlers`
(`{mousedown(e, view) {...}}`, `this` is the plugin), `eventObservers` (run
even when a handler already handled the event), `provide(plugin)` for extra
extensions. `view.plugin(ruler)` returns the instance (or null if it crashed).

## 4. Widgets

```js
import { WidgetType, Decoration } from '@codemirror/view';

class ChipWidget extends WidgetType {
  constructor(text) { super(); this.text = text; }
  eq(other) { return other.text === this.text; }           // lets the view reuse the DOM
  toDOM() { const s = document.createElement('span'); s.className = 'cm-cf-chip'; s.textContent = this.text; return s; }
  updateDOM(dom, view, from) { dom.textContent = this.text; return true; } // `from` = previous widget (6.40)
  ignoreEvent() { return false; }                           // let the editor handle clicks
}
// Inline: Decoration.widget({ widget: new ChipWidget('x'), side: 1 }).range(pos)
// Replace text: Decoration.replace({ widget: new ChipWidget('x') }).range(from, to)
// Block (field only): Decoration.widget({ widget, block: true, side: -1 }).range(lineStart)
```

Also on `WidgetType`: `estimatedHeight` (getter, for block widgets),
`lineBreaks`, `coordsAt(dom, pos, side)`, `destroy(dom)`. Make replaced ranges
atomic for the cursor with `EditorView.atomicRanges.of(view => set)`.

## 5. Facets, filters, extenders

```js
import { Facet, EditorState } from '@codemirror/state';

const maxLength = Facet.define({ combine: (vs) => (vs.length ? Math.min(...vs) : Infinity) });
// config: maxLength.of(50000); read: state.facet(maxLength)

const limit = EditorState.transactionFilter.of((tr) =>
  tr.docChanged && tr.newDoc.length > tr.startState.facet(maxLength) ? [] : tr);   // [] cancels

const protectFirstLine = EditorState.changeFilter.of((tr) =>
  [0, tr.startState.doc.line(1).to]);   // true = allow, false = drop, [from,to,...] = drop changes there

const markDirty = EditorState.transactionExtender.of((tr) =>
  tr.docChanged ? { effects: setDirty.of(true) } : null);
```

Filters do not run for transactions dispatched with `filter: false`.

## 6. History control

```js
import { Transaction } from '@codemirror/state';
import { isolateHistory, undo, redo, undoDepth } from '@codemirror/commands';

view.dispatch({ changes, annotations: Transaction.addToHistory.of(false) }); // not undoable
view.dispatch({ changes, annotations: isolateHistory.of('full') });          // own undo step
view.dispatch({ changes, userEvent: 'input.paste' });                         // groups like a paste
```

`view.setState(newState)` drops history - the project does that on
`resetKey` changes so undo cannot reach into another page.

## 7. Keymap precedence

```js
import { Prec } from '@codemirror/state';
import { keymap } from '@codemirror/view';

Prec.highest(keymap.of([{ key: 'Mod-Enter', run: submit, preventDefault: true }]));
```

`run(view)` returns `true` when it handled the key. `scope` defaults to
`"editor"`; panels use their own scopes (`"search-panel"`).

## 8. Completion source

```js
import { autocompletion } from '@codemirror/autocomplete';
import { markdownLanguage } from '@codemirror/lang-markdown';

const names = ['page_title', 'course_title', 'audience'];
function placeholderSource(ctx) {
  const m = ctx.matchBefore(/\{\{[a-z_]*/);
  if (!m) return null;
  return {
    from: m.from + 2,
    options: names.map((label) => ({ label, type: 'variable', apply: label + '}}' })),
    validFor: /^[a-z_]*$/,          // keep the result while the typed text still matches
  };
}

autocompletion({ override: [placeholderSource] });                 // replaces language sources
// or, merged with language-provided sources:
// markdownLanguage.data.of({ autocomplete: placeholderSource })
```

`Completion`: `label`, `displayLabel`, `sortText` (6.20), `detail`, `info`
(string or `(c) => Node | Promise`), `apply` (string or function), `type`,
`commitCharacters`, `boost`, `section` (`{name, header?, rank?: number |
"dynamic"}`). Keys: `completionKeymap`; Ctrl-Space starts completion (also Alt-` and Alt-i on macOS).

## 9. Search, programmatically

```js
import { SearchQuery, setSearchQuery, openSearchPanel, findNext, SearchCursor } from '@codemirror/search';

view.dispatch({ effects: setSearchQuery.of(new SearchQuery({ search: 'TODO', caseSensitive: true, wholeWord: true })) });
openSearchPanel(view);
findNext(view);

const cur = new SearchCursor(view.state.doc, 'TODO');     // (text, query, from?, to?, normalize?, test?)
for (cur.next(); !cur.done; cur.next()) console.log(cur.value.from, cur.value.to);
```

`SearchQuery` also takes `literal`, `regexp`, `replace`, `test(match, state,
from, to)` (6.6). `RegExpCursor(text, query, {ignoreCase?, test?}, from?, to?)`.

## 10. Dialog panel (view 6.37+)

```js
import { showDialog } from '@codemirror/view';

const { close, result } = showDialog(view, {
  label: 'Link target', input: { name: 'url', type: 'url', required: '' }, submitLabel: 'Insert',
});
const form = await result;                           // null when dismissed (Escape) or closed
if (form) insertLink(view, form.elements.url.value);
// close it from code: view.dispatch({ effects: close })
```

Config: `content(view, close)` (must contain a `<form>`) or `label` + `input`
(attribute map) + `submitLabel`; `class`, `focus` (selector or `true`),
`top`. `getDialog(view, className)` finds an open one.

## 11. Scrolling

```js
// Put line n at the top, exactly, after the view has measured it:
view.dispatch({ effects: EditorView.scrollIntoView(view.state.doc.line(n).from, { y: 'start', yMargin: 0 }) });

// Remember and restore a scroll position across setState:
const snap = view.scrollSnapshot();
view.setState(next);
view.dispatch({ effects: snap });   // works best with an identical document; map it otherwise

// Something covers the top of the editor (sticky toolbar inside the same scroller):
EditorView.coveredMargins.of((view) => {
  const r = toolbar.getBoundingClientRect();
  return { top: r.bottom, elt: toolbar };            // screen coordinates, not sizes (6.44)
});
EditorView.cursorScrollMargin.of({ x: 5, y: 40 });   // 6.41
```

`EditorView.scrollMargins` (sizes, deprecated in 6.44) is still honoured;
write new code against `coveredMargins`.

## 12. Measuring without layout thrash

```js
view.requestMeasure({
  key: 'cf-caret-badge',                                   // same key = only the last runs
  read: (v) => ({ caret: v.coordsAtPos(v.state.selection.main.head), box: v.scrollDOM.getBoundingClientRect() }),
  write: ({ caret, box }) => { if (caret) badge.style.transform = `translate(${caret.left - box.left}px, ${caret.top - box.top}px)`; },
});
```

Never call `getBoundingClientRect` / `coordsAtPos` inside a plugin's
`update()`; schedule a measure. `ViewUpdate.geometryChanged` and
`heightChanged` say when to re-measure.

## 13. Block wrappers (view 6.39+)

```js
import { BlockWrapper, EditorView } from '@codemirror/view';

const callout = BlockWrapper.create({ tagName: 'div', attributes: { class: 'cm-cf-callout' }, rank: 0 });
EditorView.blockWrappers.of((view) => BlockWrapper.set(ranges.map(([from, to]) => callout.range(from, to))));
```

Wraps the lines covering each range in one element (for borders/backgrounds
around a group of lines). `rank` (6.43) orders nesting for wrappers from the
same source. The facet also accepts a plain `RangeSet` instead of a function.

## 14. Languages

```js
import { LanguageSupport, LanguageDescription, StreamLanguage, ParseContext } from '@codemirror/language';

// A legacy mode, by URL (how MarkdownEditor.js does it; `stamped` adds ?v=):
const { python } = await import(stamped(new URL('../../vendor/codemirror/modes/python.js', import.meta.url).href));
const pythonSupport = new LanguageSupport(StreamLanguage.define(python));

// The standard way to give lang-markdown lazily loaded fence languages:
const descs = [LanguageDescription.of({ name: 'Python', alias: ['py'], load: async () => pythonSupport })];
markdown({ base: markdownLanguage, codeLanguages: descs });
// or a function: codeLanguages: (info) => LanguageDescription.matchLanguageName(descs, info, true)
```

The project does not use `codeLanguages` because that hook only sees the info
string; its `parseMixed` wrapper sees the code too (see project-wiring.md).

## 15. Highlighting

```js
import { HighlightStyle, syntaxHighlighting } from '@codemirror/language';
import { tags as t, Tag, styleTags, classHighlighter } from '@lezer/highlight';

const style = HighlightStyle.define([
  { tag: t.heading1, class: 'cm-md-h1' },
  { tag: [t.keyword, t.controlKeyword], class: 'cm-tk-keyword' },
  { tag: t.function(t.variableName), class: 'cm-tk-function' },
], { scope: markdownLanguage /* optional */, themeType: 'dark' /* optional: only with &dark */ });

syntaxHighlighting(style);                       // { fallback: true } = only if no other highlighter
syntaxHighlighting(classHighlighter);            // stable `tok-*` classes instead
const cloze = Tag.define();                      // custom tag; attach with styleTags({ Cloze: cloze })
```

## 16. Inspecting the tree

```js
import { syntaxTree } from '@codemirror/language';

const tree = syntaxTree(view.state);
tree.iterate({ enter: (node) => { if (node.name === 'FencedCode') console.log(node.from, node.to); } });
const inner = tree.resolveInner(pos, -1);                      // includes mounted (nested) trees
const info = inner.parent?.getChild('CodeInfo');
const lang = inner.prop(someNodeProp);                          // SyntaxNode.prop (common 1.4)
```

Markdown node names used by the project: `FencedCode`, `CodeBlock`,
`CodeInfo`, `CodeText`, `CodeMark`.
