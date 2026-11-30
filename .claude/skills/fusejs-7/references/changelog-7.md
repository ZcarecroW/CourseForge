# Fuse.js 7.x release history (checked 2026-11-30)

Source: GitHub releases of krisk/Fuse, https://github.com/krisk/Fuse/releases
(fetched with `gh api repos/krisk/Fuse/releases`); npm dates from
`npm view fuse.js time --json`. The 7.4.0-beta.1 … beta.8 notes are folded into
the 7.4.0 entry (which aggregates them); per-beta detail is in
https://github.com/krisk/Fuse/blob/main/CHANGELOG.md. Contributor mentions
removed, links reduced.

## Timeline

| Version | npm date | Headline |
|---|---|---|
| 7.0.0 | 2023-10-25 (GitHub release text dated 2024-02-19) | "Extension changed" (`.mjs`/`.cjs` builds, proper ESM exports) |
| 7.1.0 | 2025-02-03 | `ignoreDiacritics` |
| 7.2.0 | 2026-04-02 | `Fuse.use()` plugins; heap top-k under `limit`; searcher cache; faster `removeAll` |
| 7.3.0 | 2026-04-04 | token search, `Fuse.match()`, BigInt, `removeAt()` returns item, empty query returns all; TypeScript rewrite; UMD dropped; frozen default config |
| 7.4.0 | 2026-05-30 | `FuseWorker`; `tokenMatch`; custom `tokenize`; `match.key` dotted string; highlight window fix; `FuseIndex.add(doc, docIndex)` |
| 7.4.1 | 2026-06-02 | types for `fuse.js/worker` and `fuse.js/worker-script` |
| 7.4.2 | 2026-06-05 | CommonJS `.d.cts` declarations |
| 7.5.0 | 2026-07-13 | **scoring/ranking fixes** - scores and order change for some queries; API unchanged |
| 7.6.0-beta.0 | 2026-08-09 | MongoDB-style object query syntax |
| 7.6.0-beta.1 … beta.6 | 2026-11-22 … 2026-11-24 | bug fixes; Bitap best-score fix (order changes); **Myers algorithm by default** (`matchAlgorithm`); columnar index (memory); `FuseIndex.records` deprecated; compact `serialize()` |

## What 7.6.0 will mean for CourseForge (when it goes stable)

- Default fuzzy matcher becomes Myers; `matchAlgorithm: 'bitap'` restores the
  7.5 behaviour. Release notes say results/scores/indices are the same "at
  normal settings" and can differ only when `distance` is smaller than the
  query length or `location` is not an integer - `fuzzy.js` uses
  `ignoreLocation: true` and the default `distance`.
- Reported scores describe the best match (beta.3): scores can only go down,
  the set of matches is unchanged with default options, but **order can
  change** (full-word matches move up). The pickers will reorder slightly.
- `FuseIndex.records` deprecated, removed in v8 - `fuzzy.js` does not touch it.
- Object queries need no `useExtendedSearch`; string syntax still works.

## Release notes (newest first)

### v7.6.0-beta.6 (GitHub 2026-11-24) - pre-release
**Features**
* **index:** add a compact saved index format
**Performance Improvements**
* **index:** count words once per text and cache norm ids by word count
### Saved indexes load about 3x faster
`index.serialize()` saves an index in a new compact format, and `Fuse.parseIndex()` reads it as well as the existing `toJSON()` format, which is unchanged:
```js
// Ahead of time
const saved = JSON.stringify(Fuse.createIndex(keys, list).serialize())
// At startup
const fuse = new Fuse(list, options, Fuse.parseIndex(JSON.parse(saved)))
```
At 100k objects with 3 keys, loading a saved index takes 30 ms instead of 87 ms, and the file is 32 MB instead of 39 MB. Before this, loading a saved object index was slower than rebuilding it (54 ms); now it's about twice as fast. For plain string lists, loading saves little (6.5 ms against an 8 ms rebuild). Load the index with the same list, in the same order, as when it was saved. See [saved indexes](https://www.fusejs.io/performance.html#saved-indexes).
### Faster index builds
Building an index is faster: 1.2x to 1.7x for string lists and 1.1x to 1.2x for objects, measured against 7.6.0-beta.5. Search speed and results are unchanged.

### v7.6.0-beta.5 (GitHub 2026-11-23) - pre-release
**Performance Improvements**
* **index:** store index records in columns
* **token:** store the inverted index's removal ledger compactly
* normalize text once in TokenSearch and hole-sift MaxHeap, closes #868
**Performance**
The index now stores records in typed-array columns instead of one object per record and per field value, and token search keeps its per-document bookkeeping in packed integers. Measured against 7.6.0-beta.4 on the repository benchmarks (seeded data, alternating runs, medians), index memory at 100k items:
| Index | 7.6.0-beta.4 | 7.6.0-beta.5 | Change |
|---|---|---|---|
| Objects | 69.6 MB | 12.0 MB | 5.8x smaller |
| Objects with token search | 225 MB | 23.8 MB | 9.5x smaller |
| Strings | 7.2 MB | 3.4 MB | 2.1x smaller |
| Strings with token search | 52.8 MB | 8.3 MB | 6.4x smaller |
Building a token-search index is 13-18% faster. Search speed is unchanged, and results, scores and `toJSON()` output are identical.
Two paths got slower: loading a saved index with `Fuse.parseIndex` (about 14 ms more per 100k objects, since records are converted into columns) and building an index over plain strings (about 0.7 ms more at 100k). The saved index format didn't change, so indexes saved by any 7.x version still load.
**Behavior changes**
* **`FuseIndex.records` is deprecated** and will be removed in v8. It now returns a fresh, detached copy of the records on each access, so writing to it no longer affects search. Development builds warn once. Use `toJSON()` to serialize an index.
* `toJSON()` and `add()` return new objects instead of the index's own records, and records passed to `setIndexRecords()` or assigned to `records` are copied in. Mutating them afterwards doesn't change the index.
* `Fuse.parseIndex()` and `setIndexRecords()` reject records whose document indexes, field keys or array positions aren't integers from 0 to 2^31 - 1, instead of storing corrupted values.

### v7.6.0-beta.4 (GitHub 2026-11-23) - pre-release
**Features**
* **search:** match with a single-pass Myers algorithm by default
**Performance**
Fuzzy search now uses Myers' bit-vector algorithm, which finds the best match in a single pass over each text instead of Bitap's one scan per allowed typo. Measured against 7.6.0-beta.3 on the repository benchmarks (seeded data, alternating runs, medians):
| Workload | Speedup |
|---|---|
| Fuzzy search | 2.1–5.7x |
| Fuzzy search with `includeMatches` | 2.1–4.9x |
| Token search | 3.1–7.7x |
| Logical `$and` / `$or` queries | 1.4–1.6x |
| First search after building the index | 5.1x |
No benchmark got slower. The bundle grows by about 1 KB gzipped, since Bitap stays available.
### New option: `matchAlgorithm`
`matchAlgorithm: 'myers' | 'bitap'` (default `'myers'`). Set `'bitap'` to keep the previous algorithm. Results, scores and match indices are the same at normal settings; Myers can differ only when `distance` is smaller than the query length (per 32-character chunk) or `location` is not an integer. See the [fuzzy search docs](https://www.fusejs.io/fuzzy-search.html#match-algorithm).

### v7.6.0-beta.3 (GitHub 2026-11-23) - pre-release
**Bug Fixes**
* **bitap:** report the score of the best match
### Behavior change
Fuzzy match scores now always describe the best match found. Previously, a later and worse candidate could overwrite the reported score, so many results scored worse than their actual match (for example, `Fuse.match('optimization', 'Apple they optimization')` returned 0.183 for an exact hit that scores 0.11). Scores can only go down, and with default options the set of matching results is unchanged, but **result order can change** where the best match was under-reported, typically moving full-word matches above partial ones. If you snapshot exact scores or result order in tests, expect updates.

### v7.6.0-beta.2 (GitHub 2026-11-22) - pre-release
**Performance Improvements**
* **bitap:** reuse bit arrays and look up the alphabet by char code, 1.5–2x faster fuzzy search and up to 2.4x faster token search (0d691dc, 830626a), closes #865
**Bug Fixes**
* **index:** stop Fuse instances from sharing a mutable index

### v7.6.0-beta.1 (GitHub 2026-11-22) - pre-release
**Bug Fixes**
* **diacritics:** compose Hangul back after stripping, so Korean search keeps working, closes #861
* **extended-search:** keep query terms that contain a line break, closes #862 #863
* **index:** collect terminal nested array values individually, closes #856
* preserve in-flight worker search indices, closes #843
* **search:** exclude inverse matches across array elements, closes #854
* **search:** preserve fractional limit behavior, closes #849
* **search:** preserve keyless inverse exclusions, closes #857
* **search:** support token search in logical queries, closes #853
* validate FuseWorker count, closes #841
* **worker:** detach handlers from discarded workers
* **worker:** recover after failed worker initialization, closes #842
* **worker:** release pending handlers after errors, closes #838
* **workers:** ignore nullish document additions, closes #855

### v7.6.0-beta.0 (GitHub 2026-08-09) - pre-release
Beta preview of the **MongoDB-style object query syntax**. Install with `npm install fuse.js@beta`.
**Features**
* **search:** add MongoDB-style object query syntax (#08459a9)
Express match types structurally instead of encoding them in magic characters:
```js
const fuse = new Fuse(books, { keys: ['title', 'author'] })
fuse.search({ title: { $startsWith: 'old' }, author: { $eq: 'Kay' } })
```
Five operators (`$fuzzy`, `$eq`, `$contains`, `$startsWith`, `$endsWith`), plus `$not` for negation and field-local `$and` / `$or`.
| Object | String equivalent |
| --- | --- |
| `$fuzzy` | `term` |
| `$eq` | `=term` |
| `$contains` | `'term` |
| `$startsWith` | `^term` |
| `$endsWith` | `term$` |
| `$not: { $contains }` | `!term` |
| `$not: { $startsWith }` | `!^term` |
| `$not: { $endsWith }` | `!term$` |
Highlights:
* **No `useExtendedSearch` flag.** Object operators are unambiguous, so the flag that exists to parse magic characters in strings is not needed.
* **Exact parity with string syntax.** An object query compiles to the same matchers as its string equivalent, so `score` and `matches` indices are identical.
* **Strict validation.** Unknown operators, empty or non-string values, and illegal nesting throw immediately instead of silently degrading to a fuzzy search. The published types enforce the same grammar at compile time.
* **Composable.** Field-local `$and` / `$or` for a field, and object leaves work anywhere a string leaf does inside logical `$and` / `$or`.
* **Works with `FuseWorker`**, and basic builds stay lean (the compiler is behind the extended-search build flag).
`$not` wraps exactly one of `$contains` / `$startsWith` / `$endsWith`. `$fuzzy` and `$eq` have no inverse matcher, so negating them throws; `$ne` is reserved for a future whole-string inequality.
Docs: https://fusejs.io/extended-search#object-syntax
This is a prerelease. Feedback welcome before 7.6.0 goes stable.

### v7.5.0 (GitHub 2026-07-13)
**⚠️ Behavior changes**
Every change in this release is a bug fix, but each one corrects a **scoring or ranking** bug. Scores and result ordering will shift for some queries. That is why this ships as a minor rather than a patch: the public API is unchanged and upgrading is a drop-in, but the results you get back can differ, and that should not arrive silently in a patch bump.
If you assert on exact `score` values or on a specific result order, expect those assertions to need updating. Re-baseline them against 7.5.0 rather than pinning to 7.4.x, since the 7.4.x behavior was wrong in the cases below.
* **Field-length normalisation now counts words correctly.** Tabs and newlines were not treated as word separators, so a multi-line or tab-delimited field was scored as though it were one long word, making it look far shorter than it is. Fields containing `\t`, `\n`, or `\r` now score differently (#830).
* **Key weights are now normalised in object and keyless-logical search.** Weights that did not sum to `1` were applied unnormalised, skewing the relative influence of each key. If your `keys` weights do not already sum to `1`, your relative ranking changes (#833).
* **`limit` now returns the correct top-N when scores tie.** A tie at the cutoff boundary could evict a result that should have been kept, so `limit` could return the *wrong* items, not merely the right items in a different order (#835).
* **Bitap respects `minMatchCharLength` in the exact-match shortcut.** Matches shorter than `minMatchCharLength` were still reported via the exact-match fast path, so the `matches` array could contain entries it was configured to exclude (#831).
**Bug Fixes**
* **bitap:** respect minMatchCharLength in exact-match shortcut (dbb98b6), closes #831
* **fieldNorm:** count tabs and newlines as word separators (6fe85b0), closes #830
* **fieldNorm:** count word-starts instead of space transitions (2946f97)
* **scoring:** normalise key weights in object and keyless-logical search (e164b61), closes #833
* **search:** keep the correct top-N under limit when scores tie (437f8f3), closes #835
**Full Changelog**: https://github.com/krisk/Fuse/compare/v7.4.2...v7.5.0

### v7.4.2 (GitHub 2026-06-05)
**Bug Fixes**
- **types:** ship CommonJS type declarations (`.d.cts`) so consumers on `moduleResolution: node16`/`nodenext` no longer hit `TS1479` ("masquerading as ESM") when importing the package from a CommonJS project. The lib entries now resolve to a runtime-accurate `export =` declaration and the worker to its named declaration, via the `require` exports condition. (#780)
**Full Changelog**: https://github.com/krisk/Fuse/compare/v7.4.1...v7.4.2

### v7.4.1 (GitHub 2026-06-02)
**Bug Fixes**
* **types:** ship TypeScript declarations for `fuse.js/worker`, closes #828
* **types:** add TypeScript declarations for `fuse.js/worker-script`, closes #828
Both worker subpaths now resolve types under node16/nodenext and bundler module resolution.

### v7.4.0 (GitHub 2026-05-30)
First stable on the 7.4 line. Aggregates everything from the `7.4.0-beta.1` → `7.4.0-beta.8` cycle. See [CHANGELOG.md](https://github.com/krisk/Fuse/blob/main/CHANGELOG.md) for the per-beta breakdown.
**Features**
- **FuseWorker** — parallel search via Web Workers. New `FuseWorker` class shards the collection across workers, runs searches in parallel, and preserves the same result ordering as `Fuse`. See the [Web Workers guide](https://fusejs.io/api/workers).
- **token-search:** `tokenMatch: 'all' | 'any'` option for AND/OR semantics (#827, 9f979d0). Default `'any'` preserves existing behavior; `'all'` requires every query word to match somewhere in a record (term-centric AND), useful for filter-style queries.
- **token-search:** customizable tokenizer with unicode-aware default (#821, 8e55cae). New `tokenize?: RegExp | (text: string) => string[]` option; the default regex now segments CJK, Cyrillic, Greek, Arabic, etc. out of the box.
**Bug Fixes**
- **matches:** report array-path keys as dotted strings. Previously `match.key` leaked a raw `string[]` for keys declared as path arrays (e.g. `keys: [['author', 'firstName']]`), contradicting the documented `FuseResultMatch.key: string` type. Now emits the canonical dotted string (`'author.firstName'`). **Behavior change:** consumers relying on the array shape need to update.
- **bitap:** restrict highlight indices to matched window (#792, 622f105). Closes #505, #611, #691, #793.
- **index:** correct doc-index alignment for `Fuse<string>` with blank docs.
- **core:** invalidate searcher cache on collection mutation.
- **token-search:** renumber inverted index after doc removal.
- **workers:** preserve global `refIndex` across shards, match Fuse ordering and reject non-cloneable options, reject `useTokenSearch` in `FuseWorker`.
- **match:** explicitly reject `useTokenSearch` in `Fuse.match`.
- correct `fieldCount` accounting and add reverse lookup in inverted index.
- guard against empty-string crash in `fieldNorm`; skip consecutive spaces in `fieldNorm` word counting.
- **types:** resolve typecheck errors and align `KeyStore` types.
- **docs:** reflect data edits in playground demo (#825, 6eff909).
**Performance**
- reuse bit arrays in Bitap search instead of allocating per error level
- replace `forEach` with `for` loops in search hot paths
- fast-path `Math.pow` when exponent is 1 in `computeScore`
- pre-allocate records array and use `for` loops in `FuseIndex.create`
- replace regex with loop for word counting in `fieldNorm`
- use `filter` instead of reverse-splice in `removeAll` / `remove` (c74823b, 8372b0a)
- **token-search:** drop unused postings from inverted index
**Internal**
- refactor: replace extended-search matcher classes with plain functions
- bench: consolidate `benchmark/` into `bench/` and add npm scripts
- ci: update Node matrix to 20, 22, 24
- chore(deps): pin secure versions via npm overrides
**Docs**
- Migrated the site from VuePress to VitePress
- New articles: "Using Fuse.js with React", "Fuse.js vs Semantic Search"
- New interactive demos in the fuzzy search article (edit distance, Bitap, threshold, search window)
- Web Workers documentation and demo
- Fuse Cloud landing page with waitlist
**Behavior changes worth noting**
- `FuseResultMatch.key` now returns a dotted string for array-path keys (was a raw `string[]` in violation of the documented type). If you were doing `match.key.join('.')` to recover the dotted form, drop the `.join`.

### v7.3.0 (GitHub 2026-04-04)
**Features**
* **Token search** — per-term fuzzy matching with IDF scoring
* **`Fuse.match()`** — static method for single string matching
* **BigInt support** for indexing and search
* **`removeAt()`** now returns the removed item
* Support keyless string entries in logical queries
* `getFn` null return, escaped pipe in extended search, empty query returns all
**Bug Fixes**
* Merge overlapping match indices in extended search
* Inverse patterns now work correctly across multiple keys
* Handle quoted tokens with inner spaces and quotes in extended search
* Handle non-decomposable diacritics in `stripDiacritics`
* Coerce non-string array values to strings during indexing
* Strip `getFn` from keys in `toJSON()` for safe serialization
**Internal**
* Full TypeScript rewrite of source code
* Dropped UMD builds and babel preset-env
* Upgraded to Rollup 4, Vitest 2, TypeScript 6, ESLint 9
* Frozen default config to prevent mutation across instances
* Rewrote documentation as standalone markdown files

### v7.2.0 (GitHub 2026-04-02)
**Features**
* Add `Fuse.use()` for runtime plugin registration
**Performance**
* Inline Bitap score computation to reduce object allocation in hot loops
* Batch `removeAll` for O(n) bulk removes instead of O(n*k)
* Heap-based top-k selection when `limit` is set
* Cache compiled searcher for repeated queries
Benchmarked on 10k records: **9-14% faster core search, 49x faster bulk remove**.
**Bug Fixes**
* **search:** Deduplicate and merge overlapping match indices (#735)
* **search:** Preserve original array indices in nested path traversal (#786)
* **types:** Correct `key` type in `FuseSortFunctionMatch` (#811)
* **types:** Correct `keys` type in `parseIndex` parameter (#794)
**Full Changelog**: https://github.com/krisk/Fuse/compare/v7.1.0...v7.2.0

### v7.1.0 (GitHub 2025-02-03)
**What's Changed**
* feat: add option to ignore diacritics in https://github.com/krisk/Fuse/pull/773
* Clarify input to Fuse.parseIndex in https://github.com/krisk/Fuse/pull/782
* Update CHANGELOG.md, fix typos in https://github.com/krisk/Fuse/pull/783
**New Contributors**



**Full Changelog**: https://github.com/krisk/Fuse/compare/v7.0.0...v7.1.0

### v7.0.0 (GitHub 2024-02-19)
**⚠ BREAKING CHANGES**
* Extension changed
**Features**
* finish all but state handling of live demo
* implementing reacting to option changes
* improve fuse keys
* proper ESM exports
* properly configure monaco editors
**Bug Fixes**
* add favicon on public root
* add proper ESM exports in package.json
* build fixes
* double totalWeight
* fixed browserconfig xml file
* fixed config, packages, and twitter social button
* fixed navbar
* fixed version display and active search plugin
* imports
* re-implement sidebar advertisements
* support -> donate for clarity of what it is
* vite SSR build fixes
