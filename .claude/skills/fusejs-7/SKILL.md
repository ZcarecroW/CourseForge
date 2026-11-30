---
name: fusejs-7
description: Fuse.js (fuzzy search) as CourseForge runs it on 2026-11-30 - fuse.js 7.5.0 (released 2026-07-13, still npm `latest`; 7.6.0 exists only as beta.0-beta.6), vendored as the full ESM build `assets/vendor/fuse.mjs` behind the `fuse` import-map entry and wrapped by assets/js/core/fuzzy.js (`useFuzzy()` reactive search and one-shot `search()`), which is the only file allowed to import it. Covers the 7.5.0 API (constructor options and their defaults, search with limit, result shape, extended search syntax, logical $and/$or queries, token search, createIndex/parseIndex, add/remove/removeAt, Fuse.match, Fuse.use), scoring (threshold, location/distance window, ignoreLocation, field-length norm, key weights), everything that changed 7.1-7.5 (ignoreDiacritics, plugins, heap top-k, token search, FuseWorker, frozen config, 7.5.0 scoring/ranking fixes) and what the 7.6 betas will change (Myers algorithm default, score/order changes, object query syntax, FuseIndex.records deprecated), how to use Fuse inside Vue computed state, pitfalls, and the update procedure. Load it before editing assets/js/core/fuzzy.js or any caller of useFuzzy/search (components/ComboBox.js, components/TagPicker.js, components/PromptWorkbench.js, views/ProjectsView.js, views/TagsView.js, views/ProfilesView.js, views/BookStackDevView.js, views/admin/UsersView.js, views/admin/SettingsView.js, views/project/ContentTab.js), the `fuse` entry in index.html or assets/vendor/VENDOR.md, and whenever a task mentions Fuse, fuse.js, fuzzy search, the model picker, tag picker, course or tag search, threshold, extended search or search ranking. Training data from before 2026 knows only 7.0/7.1; trust this file and re-verify with the Sources URLs.
---

# Fuse.js in CourseForge - state of 2026-11-30

Checked on **2026-11-30** against the npm registry, the GitHub releases of
krisk/Fuse, fusejs.io, and the 7.5.0 build itself. Anything marked
**[unverified]** was not confirmed that day.

Long material:

- [references/changelog-7.md](references/changelog-7.md) - every 7.x release
  (7.0.0 → 7.5.0) and the 7.6.0 betas with their behaviour changes.

---

## 1. Version facts

| Item | Value (2026-11-30) |
|---|---|
| Vendored | **7.5.0**, published to npm 2026-07-13 - unchanged by the 2026-11 update (already `latest`) |
| npm dist-tags | `latest` 7.5.0 · `beta` 7.6.0-beta.6 (2026-11-24) · `alpha` 6.1.0-alpha.2 (stale) |
| File | `assets/vendor/fuse.mjs`, 50,392 bytes from unpkg (12.9 KB gzip -9); the vendored copy is byte-identical except one trailing newline |
| Source | https://unpkg.com/fuse.js@7.5.0/dist/fuse.mjs |
| Imports inside the file | **none** |
| `//# sourceMappingURL=` | **absent** - nothing to strip |
| Exports | `default` only (the `Fuse` class) |
| Statics | `Fuse.version`, `Fuse.createIndex`, `Fuse.parseIndex`, `Fuse.config` (frozen defaults), `Fuse.match`, `Fuse.parseQuery`, `Fuse.use` |
| Build flavour | full: registers `ExtendedSearch` and `TokenSearch`. `dist/fuse.basic.mjs` (38,801 bytes) lacks extended/logical/token search - do not swap it in without checking callers. |
| package exports | `.` → `dist/fuse.mjs`; also `./min`, `./basic`, `./min-basic`, `./worker` (FuseWorker), `./worker-script` |

## 2. If your training data is older than 2026, these are wrong

| You may remember | True on 2026-11-30 |
|---|---|
| Latest is 7.0.0 (npm 2023-10-25) or 7.1.0 | 7.5.0. 7.1.0 2025-02-03, 7.2.0 2026-04-02, 7.3.0 2026-04-04, 7.4.0 2026-05-30, 7.4.1/7.4.2 June 2026, 7.5.0 2026-07-13. |
| No diacritics option | `ignoreDiacritics` (7.1.0). |
| Fuse has no plugins | `Fuse.use(...plugins)` (7.2.0). |
| `limit` just slices | Since 7.2.0 a heap selects the top-k when `limit` is set (and `shouldSort`); 7.5.0 fixed wrong items being kept when scores tie at the cutoff. |
| Only Bitap fuzzy matching | 7.3.0 added **token search** (`useTokenSearch`, per-term fuzzy with IDF), `Fuse.match(pattern, text, options)`, BigInt indexing, `removeAt()` returning the item, empty query returning all docs; the source is TypeScript; **UMD builds dropped**; default config frozen. |
| Web workers are DIY | `FuseWorker` from `fuse.js/worker` (7.4.0), plus `tokenMatch: 'all'|'any'` and a custom `tokenize` for token search. |
| `match.key` can be an array | Since 7.4.0 array-path keys are reported as dotted strings (`'author.firstName'`). Highlight indices are restricted to the matched window (7.4.0-beta.6). |
| Scores are stable across minors | 7.5.0 changed scores/ranking on purpose: words split on tabs/newlines in the field norm, key weights normalised in object and logical search, tie handling under `limit`, `minMatchCharLength` honoured in the exact-match shortcut. 7.6 betas change scores again. |
| fusejs.io documents the vendored version | **No** - on 2026-11-30 fusejs.io already documents **7.6.0-beta.6** (e.g. `matchAlgorithm`, object query syntax). Check every option against `Fuse.config` in the vendored file. |

## 3. How this project uses Fuse

`assets/js/core/fuzzy.js` is the only importer (VENDOR.md: "behind
`core/fuzzy.js`, which is the only file that imports it"):

```js
import Fuse from 'fuse';
import { computed, unref } from 'vue';

const DEFAULTS = { threshold: 0.4, ignoreLocation: true, minMatchCharLength: 1 };

export function useFuzzy(items, query, { keys = [], limit = Infinity } = {}) {
  const index = computed(() => new Fuse(unref(items) ?? [], { ...DEFAULTS, keys }));
  return computed(() => {
    const term = String(unref(query) ?? '').trim();
    const list = unref(items) ?? [];
    if (term === '') return limit === Infinity ? [...list] : list.slice(0, limit);
    const hits = index.value.search(term).map((hit) => hit.item);
    return limit === Infinity ? hits : hits.slice(0, limit);
  });
}

export function search(items, query, keys = []) { /* same, one-shot, no limit */ }
```

- `threshold: 0.4` (default 0.6) - stricter matching.
- `ignoreLocation: true` - without it the match must start within
  `threshold × distance` characters of `location` (40 characters at 0.4), so a
  word late in a long description would never match.
- No `limit` by default: the comment in `fuzzy.js` explains that a capped
  full-page list would contradict the total it shows. Screens that want a cap
  pass one (ComboBox `limit: 80`, TagPicker `limit: 40`).
- Callers: `components/ComboBox.js` (model picker; plain strings),
  `components/TagPicker.js` (`keys: ['name', 'value']`, limit 40),
  `components/PromptWorkbench.js`, `views/ProjectsView.js`
  (`keys: ['name', 'topic']`), `views/TagsView.js`, `views/ProfilesView.js`
  (provider list), `views/BookStackDevView.js` (`keys: ['name']`),
  `views/admin/UsersView.js`, `views/admin/SettingsView.js`
  (`keys: ['label', 'description', 'key']`), `views/project/ContentTab.js`
  (`keys: ['title']`).
- The whole index is rebuilt when the source array changes (the `computed`
  tracks the reactive list deeply through `createIndex`). Lists here are small
  (hundreds of rows), so that is fine.

**Nothing in the project needs to change** - the version did not change in
this update. If `limit` performance ever matters, pass it to Fuse
(`index.value.search(term, { limit })`) instead of slicing afterwards; that
uses the heap path and, since 7.5.0, returns the correct top-N on ties.

## 4. The 7.5.0 API

```js
import Fuse from 'fuse';

const fuse = new Fuse(list, {
  keys: ['title', { name: 'author.name', weight: 2 }, ['tags', 'name']],  // weights normalised (7.5.0)
  // defaults from Fuse.config in 7.5.0:
  isCaseSensitive: false, ignoreDiacritics: false,
  includeScore: false, includeMatches: false, findAllMatches: false, minMatchCharLength: 1,
  shouldSort: true, sortFn: (a, b) => /* score, then original index */ 0,
  location: 0, threshold: 0.6, distance: 100, ignoreLocation: false,
  useExtendedSearch: false, useTokenSearch: false, tokenize: undefined, tokenMatch: 'any',
  getFn: (obj, path) => /* value at path */ undefined,
  ignoreFieldNorm: false, fieldNormWeight: 1,
});

const results = fuse.search('pattern', { limit: 10 });
// → [{ item, refIndex, score?, matches?: [{ indices: [[start, end]], value, key, refIndex }] }]

fuse.setCollection(newList);          // or new Fuse(...) - the project rebuilds
fuse.add(doc); fuse.remove((doc, i) => cond); fuse.removeAt(i);   // mutate the array Fuse holds!
const index = Fuse.createIndex(keys, list);   // precompute; JSON via index.toJSON()
new Fuse(list, options, Fuse.parseIndex(json));
Fuse.match('pattern', 'some text', { includeMatches: true });     // single string (7.3.0)
```

- **Score**: 0 = perfect, 1 = complete mismatch. `threshold` is the cutoff.
  The final score combines fuzziness, key weight and the field-length norm
  (shorter fields score better; `ignoreFieldNorm`/`fieldNormWeight` tune it).
- **Patterns longer than 32 characters** are split into 32-character chunks
  for Bitap and the score is averaged (7.5.0 source); very long queries match
  poorly - another reason `useFuzzy` trims the term.
- **Empty query**: since 7.3.0 a blank string returns every document (with
  `limit` applied); `fuzzy.js` short-circuits before calling Fuse anyway.

### Extended search (`useExtendedSearch: true`; not enabled here)

| Token | Match type |
|---|---|
| `jscript` | fuzzy |
| `=scheme` | exact |
| `'python` | include (substring) |
| `!ruby` | inverse include |
| `^java` | prefix |
| `!^earlang` | inverse prefix |
| `.js$` | suffix |
| `!.go$` | inverse suffix |

White space = AND, ` | ` = OR; quote multi-word terms. Logical queries work
without the flag: `fuse.search({ $and: [{ title: 'old' }, { $or: [{ author: 'kay' }, { author: 'ray' }] }] })`;
`{ $path: ['author', 'name'], $val: 'kay' }` addresses nested keys.

### Token search (`useTokenSearch: true`, 7.3.0+)

Splits text and query into words (default regex `/[\p{L}\p{M}\p{N}_]+/gu`,
override with `tokenize`), fuzzy-matches per term and ranks with IDF;
`tokenMatch: 'all'` requires every query word to match (7.4.0). Not usable
with `Fuse.match` or `FuseWorker`. Better for multi-word queries over long
text (e.g. settings descriptions) - a possible future improvement, not used now.

## 5. Using Fuse with Vue (this codebase)

- Build the index inside `computed()` (as `useFuzzy` does) or in a
  `shallowRef`; never put a Fuse instance into `reactive()` - every internal
  record would become a proxy.
- Fuse keeps a reference to the array you pass (`this._docs = docs`).
  `add`/`remove`/`removeAt` mutate that array; with a reactive array from
  `core/store.js` that would write into app state. The project never calls
  them - rebuild instead.
- Results contain the original items (`hit.item`), i.e. the reactive objects -
  fine for rendering and for passing back to the store.
- Pass refs or plain values to `useFuzzy` (it uses `unref`, not `toValue`, so
  a getter function is **not** unwrapped - wrap getters in `computed`).

## 5a. Recipes (7.5.0)

**Highlighting matched characters** - add `includeMatches: true` to the
options and build the markup from `matches[].indices` (inclusive ranges).
Escape every slice: the items are user/AI data.

```js
const fuse = new Fuse(tags, { keys: ['name'], includeMatches: true, threshold: 0.4, ignoreLocation: true });
const [hit] = fuse.search('cours');
const m = hit.matches.find((x) => x.key === 'name');
// m.indices e.g. [[0, 4]] → render name.slice(0,5) inside <mark>, the rest plain, all escaped
```

Since 7.4.0 stray single-character highlights outside the matched window are
gone; raise `minMatchCharLength` to hide short residual runs.

**Weighted keys** - `keys: [{ name: 'label', weight: 3 }, 'description', 'key']`.
Since 7.5.0 weights are normalised, so only their ratio matters.

**Multi-word queries over long text** (e.g. settings descriptions):

```js
new Fuse(settings, { keys: ['label', 'description'], useTokenSearch: true, tokenMatch: 'all', threshold: 0.4 });
```

Each query word is matched fuzzily on its own and must occur somewhere in the
record (`'all'`); IDF weighting favours rare words.

**Precomputed index** - for large static lists:

```js
const index = Fuse.createIndex(['name', 'topic'], list);
const fuse = new Fuse(list, { keys: ['name', 'topic'] }, index);
// persist: JSON.stringify(index.toJSON()) → Fuse.parseIndex(JSON.parse(text))
```

Load it with the same list in the same order. Not worth it for the
hundreds-of-rows lists in this app.

**FuseWorker** (`fuse.js/worker`, 7.4.0) - not used and not vendored. It
starts `new Worker(new URL('./fuse.worker.mjs', import.meta.url), { type: 'module' })`
(or `workerOptions.workerUrl`), copies the docs, rejects function options
(`sortFn`, `getFn`, function `tokenize`) and `useTokenSearch`, and returns
Promises. Vendoring it would mean `dist/fuse-worker.mjs` (7 KB) **and**
`dist/fuse.worker.mjs` (49 KB, a self-contained copy of Fuse) side by side;
neither contains imports (checked for 7.5.0), so an import-map entry is
needed only for a bare specifier, and the worker URL cannot carry the `?v=`
stamp unless passed explicitly via `workerUrl`. Only sensible for tens of
thousands of records.

## 6. Pitfalls

1. **Docs drift**: fusejs.io shows 7.6 beta options (`matchAlgorithm`,
   `{ title: { $startsWith: 'x' } }` object queries, `index.serialize()`).
   They throw or are ignored in 7.5.0. Verify against `Fuse.config` /
   `Fuse.version` in the vendored file.
2. **`Fuse.config` is frozen** (7.3.0+) - set options per instance.
3. **Scores and order change between minors** (7.5.0 did, 7.6 will). Do not
   hard-code expectations about which row comes first in tests or UI copy.
4. **The basic build** (`fuse.basic.mjs`) silently lacks extended/logical/
   token search.
5. **Threshold semantics are inverted from intuition**: lower = stricter.
   `0.4` here; `0` = exact only.
6. **Long fields** need `ignoreLocation: true` (set) or a larger `distance`.

## 7. Updating the vendored file next time

1. `npm view fuse.js dist-tags --json` and `npm view fuse.js time --json` -
   take `latest` only (betas change scoring and defaults).
2. Read the releases since 7.5.0: https://github.com/krisk/Fuse/releases
   (`gh api "repos/krisk/Fuse/releases?per_page=30"`) and
   https://github.com/krisk/Fuse/blob/main/CHANGELOG.md. For **7.6.0** expect:
   Myers bit-vector matching as default (`matchAlgorithm: 'bitap'` restores
   the old one), reported scores that "can only go down" with possible
   **result-order changes**, MongoDB-style object queries, `FuseIndex.records`
   deprecated (copy on access), compact `index.serialize()` format, large
   memory reductions.
3. `curl -sSL -o fuse.mjs https://unpkg.com/fuse.js@X.Y.Z/dist/fuse.mjs` into a
   fresh scratch directory; check the header (`Fuse.js vX.Y.Z`).
4. Check imports - there must be none:
   `grep -oE "\bfrom\s*[\"'][^\"']+[\"']|\bimport\s*\(" fuse.mjs`; check the
   tail for `//# sourceMappingURL=` and strip it if present (none through
   7.5.0).
5. Confirm the default export and the options `fuzzy.js` uses still exist
   (`grep -n "const Config" -A 30 fuse.mjs`).
6. Replace `assets/vendor/fuse.mjs`, update `assets/vendor/VENDOR.md`, bump
   `CF_VERSION`, run `php tools/assets.php`.
7. Try the pickers: model ComboBox (typo tolerance), TagPicker (name/value),
   Projects and Users search, Settings search over descriptions, page filter
   in the Content tab.

## Sources (all checked 2026-11-30)

- npm: `npm view fuse.js time --json`, `npm view fuse.js dist-tags --json`, `npm view fuse.js@7.5.0 exports --json`
- Releases: https://github.com/krisk/Fuse/releases (v7.0.0-v7.5.0 and v7.6.0-beta.0-beta.6 read)
- Release 7.5.0: https://github.com/krisk/Fuse/releases/tag/v7.5.0
- Compare 7.4.2...7.5.0: https://github.com/krisk/Fuse/compare/v7.4.2...v7.5.0
- Docs (now 7.6 beta): https://www.fusejs.io/fuzzy-search.html, https://fusejs.io/extended-search.html, https://www.fusejs.io/token-search.html
- Builds: https://unpkg.com/fuse.js@7.5.0/dist/fuse.mjs, https://unpkg.com/fuse.js@7.5.0/dist/fuse.basic.mjs
- Project files: assets/js/core/fuzzy.js, assets/vendor/VENDOR.md, index.html
