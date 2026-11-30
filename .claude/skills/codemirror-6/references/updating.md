# Updating the vendored CodeMirror / Lezer files

Written 2026-11-30 from the update to view 6.44.2 and friends. Commands are for
Git Bash on Windows (the project's dev machine); `$D` is a **new, empty**
scratch directory for downloads (downloads are data - never run anything from
inside it), `$P` the project root.

```bash
P=<project>
D=<new empty scratch dir>/cm-new; mkdir -p "$D"
```

## 0. The packages and their files

| npm package | vendored file | upstream path |
|---|---|---|
| @codemirror/state, view, language, streamparser, commands, search, autocomplete, lang-markdown, lang-html, lang-css, lang-javascript, lang-php | `state.js`, `view.js`, ... `lang-php.js` | `dist/index.js` |
| @lezer/common, highlight, lr, markdown, html, css, javascript, php | `lezer-<name>.js` | `dist/index.js` |
| @marijn/find-cluster-break | `find-cluster-break.js` | `src/index.js` |
| style-mod | `style-mod.js` | `src/style-mod.js` |
| w3c-keyname, crelt | `w3c-keyname.js`, `crelt.js` | `index.js` |
| @codemirror/legacy-modes | `modes/<name>.js` (all 103) | `mode/<name>.js` |

URL: `https://unpkg.com/<package>@<version>/<path>`.

## 1. What is new

```bash
for p in @codemirror/state @codemirror/view @codemirror/language @codemirror/streamparser \
  @codemirror/commands @codemirror/search @codemirror/autocomplete @codemirror/lang-markdown \
  @codemirror/lang-html @codemirror/lang-css @codemirror/lang-javascript @codemirror/lang-php \
  @lezer/common @lezer/highlight @lezer/lr @lezer/markdown @lezer/html @lezer/css \
  @lezer/javascript @lezer/php @marijn/find-cluster-break style-mod w3c-keyname crelt \
  @codemirror/legacy-modes; do echo "$p $(npm view $p version)"; done
```

Compare with the table in `assets/vendor/VENDOR.md`. Release dates:
`npm view <pkg> time --json`. Prefer a version at least a day old; a release
followed by a quick patch (6.44.0 -> 6.44.2 left logging on) is common.

## 2. Read the changelogs

- `@codemirror/*`, `@lezer/markdown`, `@lezer/javascript`, ...:
  `https://unpkg.com/<pkg>@<new>/CHANGELOG.md`.
- Not in the npm tarball (unpkg 404): `@lezer/common`, `@lezer/lr` - use
  `https://code.haverbeke.berlin/lezer/<repo>/raw/branch/main/CHANGELOG.md`.
- `style-mod` has **no changelog**: read the commits
  (`curl -s "https://code.haverbeke.berlin/api/v1/repos/marijn/style-mod/commits?limit=10"`)
  and diff the old and new `src/style-mod.js`.
- **Not GitHub**: the repos moved to code.haverbeke.berlin on 2026-04-15; the
  GitHub copies are archived and stale.
- All `@codemirror/*` in one page: https://codemirror.net/docs/changelog/
- Read every entry between the vendored and the new version. Minor bumps
  (6.x.0) carry "New features" and deprecations; for view and state read them
  line by line.

## 3. Download the candidates

```bash
dl(){ curl -sSfL -o "$D/$1" "$2" && echo "OK $1" || echo "FAIL $1"; }
dl view.js           https://unpkg.com/@codemirror/view@6.44.2/dist/index.js
dl lezer-common.js   https://unpkg.com/@lezer/common@1.5.7/dist/index.js
dl style-mod.js      https://unpkg.com/style-mod@4.1.5/src/style-mod.js
# ... one line per package that changed, named like the vendored file
```

Also fetch the old versions into a second empty directory if you want an
old/new diff (`$P/assets/vendor/codemirror` may already have been overwritten
by someone else - on 2026-11-30 it had been, mid-check).

## 4. The specifier check (the one that matters)

```bash
node "$P/.claude/skills/codemirror-6/scripts/check-codemirror.mjs" --overlay "$D"
```

Must end in `0 error(s)`. It reports, for the candidate set (overlay files in
place of vendored ones):

- any bare specifier with no import-map entry (blank editor);
- any named import the target module does not export;
- missing files, broken relative imports in `modes/`, `MODES` entries in
  `core/languages.js` pointing at missing files or exports;
- dynamic `import('...')` with a literal, as a warning to inspect.

Quick manual cross-check of the import lines:

```bash
for f in "$D"/*.js; do b=$(basename "$f"); echo "== $b"; \
  diff <(grep -E '^import ' "$P/assets/vendor/codemirror/$b") <(grep -E '^import ' "$f"); done
```

A **new specifier** means a new package to vendor: download its file, add a
line to the import map in `index.html` next to the others
(`"<spec>": "./assets/vendor/codemirror/<file>.js?v=<CF_VERSION>"` - the
stamp tool keeps vendor entries it finds and restamps them), add a row and a
note to `VENDOR.md`, rerun the check. Check what the new package imports in
turn.

## 5. Dependency ranges

```bash
npm view @codemirror/view@6.44.2 dependencies
npm view @lezer/markdown@1.8.2 dependencies
```

Check each new version's ranges against the versions that stay vendored -
especially `@codemirror/state` (view, commands), `@codemirror/view` (search,
autocomplete, language), `@lezer/common` (every `@lezer/*`, language,
lang-markdown). Caret ranges below 1.0 do not apply here; everything is >= 1.
A declared dependency that the dist never imports (lang-javascript ->
`@codemirror/lint`) needs nothing.

## 6. API changes that touch the project

```bash
curl -sSfL -o "$D/view.d.ts" https://unpkg.com/@codemirror/view@6.44.2/dist/index.d.ts
grep -n -i "deprecated" "$D"/*.d.ts
grep -rn "scrollMargins\|visualLineSide\|dispatch:" "$P/assets/js"     # names from the grep above
```

`MarkdownEditor.js` is the only importer; check every name it imports and every
method it calls on `view` (`documentTop`, `documentPadding`, `lineBlockAt`,
`lineBlockAtHeight`, `scrollDOM`, `setState`, `destroy`, `focus`) still exists.

For a view update, diff the base theme selectors (editor.css copies the
selection rule's shape):

```bash
diff <(grep -oE '"&[^"]*":' "$OLD/view.js" | sort -u) <(grep -oE '"&[^"]*":' "$D/view.js" | sort -u)
```

## 7. Install

1. Copy the files into `assets/vendor/codemirror/` (names unchanged), or the
   modes into `codemirror/modes/`.
2. Update the version table in `assets/vendor/VENDOR.md` (and the weight table
   if sizes moved noticeably).
3. For the release: bump `CF_VERSION` in `src/bootstrap.php`, run
   `php tools/assets.php`, then `php tests/run.php assets`. Without a new stamp
   returning visitors keep the year-cached old files.
4. Run the checker once more without `--overlay`.

## 8. Check in the browser

`php -S 127.0.0.1:8080 -t . tools/router-dev.php`, sign in, open a course:

- Content tab: the editor appears (not "The editor could not be loaded"), the
  console shows no module errors.
- A ```python fence is coloured (legacy mode fetched from `modes/python.js?v=`),
  a ```php fence too (lazy `@codemirror/lang-php`), a fence with no info string
  is detected and coloured, a ```text fence stays plain.
- Headings, emphasis, links, `(🔗 Title)` and `{{c1::...}}` markers styled.
- Ctrl+F opens the search panel at the top; find next scrolls the match into
  view below the panel.
- Undo/redo (Ctrl+Z, Ctrl+Y, Ctrl+Shift+Z); switch dark/light theme; Details
  tab research briefing goes read-only while saving; Prompt workbench inserts
  a placeholder chip at the cursor; Structure tab shows `{{Tag}}` markers.
- Split view: scrolling one side follows on the other.

## 9. Legacy modes

```bash
curl -sSfL "https://unpkg.com/@codemirror/legacy-modes@<ver>/mode/?meta"   # file list
```

Download every `mode/<name>.js` (not `.cjs`, not `.d.ts`) into an empty
directory, compare the list with `assets/vendor/codemirror/modes/`, replace the
directory contents, run the checker (it validates the 121 `MODES` entries and
the relative imports between modes). Since 6.5.5 the modes import nothing but
each other.

## 10. Afterwards

Update the version table, date and "what changed" rows in this skill's
`SKILL.md` and `references/changes-2025-2026.md`.

## Record: 2026-11-30

- Updated: view 6.43.15 -> 6.44.2, commands 6.11.1 -> 6.11.2, search 6.7.2 ->
  6.7.3, lang-markdown 6.5.2 -> 6.5.3, @lezer/common 1.5.5 -> 1.5.7, lr
  1.4.12 -> 1.4.13, markdown 1.8.1 -> 1.8.2, javascript 1.5.6 -> 1.5.7,
  style-mod 4.1.4 -> 4.1.5. All other 15 packages and legacy-modes 6.5.5 were
  already `latest` (verified with `npm view`).
- New bare specifiers: **none** (import lines identical old vs new; checker
  0 errors with the downloads as overlay and again on the vendored tree).
- Export lists unchanged for all nine files; all named imports resolve.
- Dependency ranges all satisfied; view 6.44 requires `@codemirror/state
  ^6.7.0` (6.7.6 vendored).
- Deprecations: `EditorView.scrollMargins` (6.44.0, use `coveredMargins`),
  `visualLineSide` (6.43.13), `dispatch` config option (old). Project uses
  none of them.
- After the maintainer vendored them, **all 24** files in
  `assets/vendor/codemirror/` were byte-identical (`cmp`) to
  `https://unpkg.com/<pkg>@<VENDOR.md version>/<path>` - a cheap integrity
  check worth repeating (loop over the table in step 0).
- Legacy modes: 103 files, identical list to `@codemirror/legacy-modes@6.5.5`;
  121 `MODES` entries all resolve.
- Base theme selectors unchanged between view 6.43.15 and 6.44.2.
