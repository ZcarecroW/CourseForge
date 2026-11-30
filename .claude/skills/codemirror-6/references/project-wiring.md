# How CourseForge wires CodeMirror 6 (checked 2026-11-30)

Line numbers are as of 2026-11-30; re-grep before relying on them.

## Files

| File | Role |
|---|---|
| `index.html` (import map, lines 46-69) | 24 entries `"<specifier>": "./assets/vendor/codemirror/<file>.js?v=<CF_VERSION>"`. `tools/assets.php` restamps them; it keeps whatever vendor specifiers exist, so a new one is added by hand once and is stamped from then on. |
| `assets/vendor/codemirror/*.js` | the 24 upstream builds, renamed after their specifier (table in `assets/vendor/VENDOR.md`). |
| `assets/vendor/codemirror/modes/*.js` | all 103 files of `@codemirror/legacy-modes@6.5.5/mode/`. Only relative imports between them (`simple-mode.js` for dockerfile, factor, nsis, rust, wast; `javascript.js` for pug and pegjs; `css.js` for sass). No bare specifiers - they are loaded by URL. |
| `assets/vendor/VENDOR.md` | versions, sources, the streamparser lesson, why `language-data` is absent. |
| `assets/js/components/MarkdownEditor.js` | the only importer of `@codemirror/*` and `@lezer/*`. |
| `assets/js/core/languages.js` | `MODES` (id -> `'file'` or `'file#export'`), `editorMode(id)`, `editorLanguages()`, plus the Shiki tables shared with the preview. Imports nothing, on purpose. |
| `assets/js/core/detect.js` | `chooseLanguage(code, resolvedId, {plain})` - guesses a language for empty or wrong fences; used inside the parse wrapper. |
| `assets/js/core/assets.js` | `stamped(url)` adds `?v=` to URLs built at runtime (the modes). |
| `assets/js/core/theme.js` | `resolvedTheme` ref (`'dark'` / `'light'`) watched by the editor. |
| `assets/js/core/scrollsync.js` | split-view scroll link; calls the editor's exposed `topLine()` / `scrollToLine()`. |
| `assets/css/editor.css` | every colour: structural rules (lines ~15-170) and the `cm-md-*`, `cm-tk-*`, `cm-cf-*` classes (~175-240). |
| `assets/js/views/project/ContentTab.js`, `DetailsTab.js`, `StructureTab.js`, `assets/js/components/PromptWorkbench.js` | load the editor with `defineAsyncComponent({loader: () => import('@/components/MarkdownEditor.js'), loadingComponent, errorComponent})`. The error stand-in ("The editor could not be loaded...") is what an unmapped specifier produces. |
| `tools/assets.php`, `tests/assets.test.php`, `src/bootstrap.php` (`CF_VERSION`), `assets/vendor/.htaccess` | the cache-busting contract: year-long `immutable` caching, so a changed file must get a new `?v=`. |

## MarkdownEditor.js, piece by piece

- **Imports** (lines 25-44): state (`EditorState`, `Compartment`), view
  (`EditorView`, `keymap`, `lineNumbers`, `highlightActiveLine`,
  `highlightActiveLineGutter`, `drawSelection`, `dropCursor`,
  `rectangularSelection`, `crosshairCursor`, `highlightSpecialChars`,
  `placeholder`, `ViewPlugin`, `Decoration`, `MatchDecorator`), commands
  (`history`, `defaultKeymap`, `historyKeymap`, `indentWithTab`, `redo`),
  language (`indentOnInput`, `bracketMatching`, `syntaxHighlighting`,
  `HighlightStyle`, `LanguageSupport`, `StreamLanguage`, `ParseContext`), search
  (`search`, `searchKeymap`, `highlightSelectionMatches`), autocomplete
  (`closeBrackets`, `closeBracketsKeymap`), lang-markdown (`markdown`,
  `markdownLanguage`), lang-javascript / html / css, `parseMixed` from
  `@lezer/common`, `tags` from `@lezer/highlight`. All present in the 2026-11-30
  versions; none deprecated.
- **`highlightStyle`** (57-94): `HighlightStyle.define` with `class` only.
  Markdown structure tags (`heading1..6`, `heading`, `processingInstruction`
  = markup marks, `strong`, `emphasis`, `strikethrough`, `link`, `url`,
  `monospace`, `quote`, `list`, `contentSeparator`, `labelName`, `escape`,
  `character`) -> `cm-md-*`; code tags -> `cm-tk-*`.
- **Markers** (98-128): `marker(regexp, className)` builds a `ViewPlugin`
  around a `MatchDecorator`:
  `crossReferences` `/\(\u{1F517}\s*[^()\n]+\)/gu` -> `cm-cf-xref`;
  `clozeDeletions` `/\{\{c\d+::[^{}\n]*\}\}/g` -> `cm-cf-cloze`;
  `tagMarkers` `/\{\{[^{}\n]*\}\}/g` -> `cm-cf-token` (outline only);
  `placeholderTokens` `/\{\{[a-z_][a-z0-9_]*\}\}/g` -> `cm-cf-token` (prompts only).
- **Language loading** (147-229): `modeUrl(file)` =
  `stamped(new URL('../../vendor/codemirror/modes/<file>.js', import.meta.url).href)`
  (a query string is not inherited by `new URL`, hence the explicit stamp).
  `PACKAGES` maps 28 ids to grammar packages (table below); everything else goes
  through `editorMode(id)` -> `import(modeUrl(file))` ->
  `new LanguageSupport(StreamLanguage.define(module[export]))`. `loading` and
  `ready` maps memoise; a failed import is forgotten so the next fence retries.
  `parserFor(id)` returns the real parser once ready, otherwise
  `ParseContext.getSkippingParser(pending)`.
- **`fencedCode`** (249-270): `{ wrap: parseMixed((node, input) => ...) }` for
  `FencedCode` and `CodeBlock` nodes: reads `CodeInfo` and `CodeText`, calls
  `languageOf(code, info)` (= `chooseLanguage(code, resolveLanguage(info),
  {plain: isPlain(info)}).id`), returns `{parser, overlay: child =>
  child.type.name === 'CodeText', bracketed: fenced}`. It is passed through
  `markdown({extensions: [fencedCode]})`; lang-markdown keeps its own wrapper
  for embedded HTML, and `@lezer/markdown` composes the two. Since
  `@lezer/common` 1.5.6 the nested-region search is spread over several
  `advance` calls (respects the parse time budget) - nothing to change here.
- **Extensions** (328-374), in order: optional `lineNumbers()` +
  `highlightActiveLineGutter()` (prop `gutter`), `highlightActiveLine()`,
  `highlightSpecialChars()`, `history()`, `drawSelection()`, `dropCursor()`,
  `rectangularSelection()`, `crosshairCursor()`, `indentOnInput()`,
  `bracketMatching()`, `closeBrackets()`, `search({top: true})`,
  `highlightSelectionMatches()`, `EditorState.allowMultipleSelections.of(true)`,
  `EditorState.tabSize.of(2)`, `EditorView.lineWrapping`,
  `EditorView.contentAttributes.of({spellcheck: 'false', 'aria-label': label})`,
  `editing.of(lock(readonly))`, a computed `contentAttributes` adding
  `cm-has-selection` while any range is non-empty,
  `markdown({base: markdownLanguage, extensions: [fencedCode], addKeymap: true})`
  (so `pasteURLAsLink` is on by default), `syntaxHighlighting(highlightStyle)`,
  the marker plugins per prop, `placeholder(...)`,
  `darkness.of(EditorView.darkTheme.of(dark))`, the keymap
  `[...closeBracketsKeymap, ...defaultKeymap, ...searchKeymap, ...historyKeymap,
  {key: 'Mod-Shift-z', run: redo, preventDefault: true}, indentWithTab]`, and an
  `updateListener` that emits `update:modelValue` unless `echoing`.
- **Geometry for scroll sync** (380-417): `viewportTop()` =
  `scrollDOM.getBoundingClientRect().top - view.documentTop`; `spanOf(block)`
  folds `documentPadding.top` into line 1; `topLine()` uses
  `lineBlockAtHeight`, `scrollToLine()` uses `lineBlockAt` and writes
  `scrollDOM.scrollTop`. Fractional line numbers are the protocol with the
  preview. Heights of lines never rendered are estimates, so far jumps are
  approximate until CodeMirror has measured them (6.44.0 fixed several
  height-estimate bugs that made this worse).
- **Lifecycle** (423-456): `new EditorView({state, parent: host})`, a passive
  `scroll` listener on `scrollDOM`, `destroy()` on unmount; one watcher on
  `[resetKey, modelValue]` - a new key means `view.setState(...)` and scroll to
  top, the same key means a whole-document replace (skipped when equal);
  watchers reconfigure the two compartments.
- **`insertAtCursor(text)`** (466-474): replaces the main selection, puts the
  cursor after the text, focuses.

## The CSS contract

`editor.css` relies on these CodeMirror class names (all still emitted by view
6.44.2): `.cm-editor`, `.cm-focused`, `.cm-scroller`, `.cm-content`
(`[contenteditable="false"]` dims while read-only), `.cm-line`, `.cm-cursor`,
`.cm-dropCursor`, `.cm-selectionLayer`, `.cm-selectionBackground`,
`.cm-activeLine`, `.cm-activeLineGutter`, `.cm-selectionMatch`,
`.cm-matchingBracket`, `.cm-nonmatchingBracket`, `.cm-specialChar`,
`.cm-placeholder`, `.cm-gutters`, `.cm-lineNumbers`, `.cm-gutterElement`,
`.cm-panels`, `.cm-panel.cm-search`, `.cm-textfield`, `.cm-button`, plus the
project's own `cm-has-selection`, `cm-md-*`, `cm-tk-*`, `cm-cf-*`.
The selection rules copy the base theme's selector shape
(`.cm-editor.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground`)
to out-rank it; diff the base theme on every view update (see updating.md).

`.cf-editor` is a flex column; `.cm-editor` is `flex: 1 1 auto; min-height: 0`
and `.cm-scroller` has `overflow: auto`, so the editor scrolls itself and is
not inside a scrolling parent (which keeps the 6.44 panel/covered-margin
changes from mattering here).

## Grammar-backed ids (`PACKAGES` in MarkdownEditor.js)

| Package | Ids |
|---|---|
| `javascript({jsx: true})` | javascript, jsx, glimmer-js |
| `javascript({jsx: true, typescript: true})` | typescript, tsx, angular-ts, glimmer-ts, ts-tags |
| `javascript()` | json, json5, jsonc, jsonl, hjson |
| `html()` | html, angular-html, astro, erb, handlebars, marko, svelte, vue, vue-vine, xsl |
| `css()` | css, postcss, qss |
| `php()` (lazy `import('@codemirror/lang-php')`, resolved by the import map) | php, blade |

28 ids. `xsl` is in both `PACKAGES` (html) and `MODES` (xml); `PACKAGES` is
consulted first, so the HTML grammar wins.

## The 121 legacy-mode languages (`MODES` in core/languages.js)

Generated from `core/languages.js` on 2026-11-30 and validated by
`scripts/check-codemirror.mjs`: every file exists in
`assets/vendor/codemirror/modes/` and exports the named parser. 60 distinct
files, 73 distinct file+export pairs. Approximations are deliberate (Solidity
and Zig -> C++, GDScript and Mojo -> Python, Racket -> Scheme, ...).

| Id | Label | Mode file | Export |
|---|---|---|---|
| `apl` | APL | `apl.js` | `apl` |
| `apex` | Apex | `clike.js` | `java` |
| `asm` | Assembly | `gas.js` | `gas` |
| `ballerina` | Ballerina | `clike.js` | `java` |
| `bibtex` | BibTeX | `stex.js` | `stex` |
| `c` | C | `clike.js` | `c` |
| `c3` | C3 | `clike.js` | `c` |
| `cairo` | Cairo | `clike.js` | `cpp` |
| `clojure` | Clojure | `clojure.js` | `clojure` |
| `cmake` | CMake | `cmake.js` | `cmake` |
| `cobol` | COBOL | `cobol.js` | `cobol` |
| `coffee` | CoffeeScript | `coffeescript.js` | `coffeeScript` |
| `common-lisp` | Common Lisp | `commonlisp.js` | `commonLisp` |
| `cpp` | C++ | `clike.js` | `cpp` |
| `crystal` | Crystal | `crystal.js` | `crystal` |
| `csharp` | C# | `clike.js` | `csharp` |
| `cypher` | Cypher | `cypher.js` | `cypher` |
| `d` | D | `d.js` | `d` |
| `dart` | Dart | `clike.js` | `dart` |
| `desktop` | Desktop | `properties.js` | `properties` |
| `diff` | Diff | `diff.js` | `diff` |
| `docker` | Dockerfile | `dockerfile.js` | `dockerFile` |
| `dotenv` | dotEnv | `properties.js` | `properties` |
| `elm` | Elm | `elm.js` | `elm` |
| `emacs-lisp` | Emacs Lisp | `commonlisp.js` | `commonLisp` |
| `erlang` | Erlang | `erlang.js` | `erlang` |
| `fennel` | Fennel | `scheme.js` | `scheme` |
| `fish` | Fish | `shell.js` | `shell` |
| `fortran-fixed-form` | Fortran (Fixed Form) | `fortran.js` | `fortran` |
| `fortran-free-form` | Fortran (Free Form) | `fortran.js` | `fortran` |
| `fsharp` | F# | `mllike.js` | `fSharp` |
| `gdscript` | GDScript | `python.js` | `python` |
| `gdshader` | GDShader | `clike.js` | `shader` |
| `genie` | Genie | `clike.js` | `java` |
| `gherkin` | Gherkin | `gherkin.js` | `gherkin` |
| `git-commit` | Git Commit Message | `diff.js` | `diff` |
| `git-rebase` | Git Rebase Message | `diff.js` | `diff` |
| `glsl` | GLSL | `clike.js` | `shader` |
| `go` | Go | `go.js` | `go` |
| `groovy` | Groovy | `groovy.js` | `groovy` |
| `haskell` | Haskell | `haskell.js` | `haskell` |
| `haxe` | Haxe | `haxe.js` | `haxe` |
| `hlsl` | HLSL | `clike.js` | `shader` |
| `http` | HTTP | `http.js` | `http` |
| `hurl` | Hurl | `http.js` | `http` |
| `hxml` | HXML | `haxe.js` | `hxml` |
| `hy` | Hy | `scheme.js` | `scheme` |
| `ini` | INI | `properties.js` | `properties` |
| `java` | Java | `clike.js` | `java` |
| `jinja` | Jinja | `jinja2.js` | `jinja2` |
| `julia` | Julia | `julia.js` | `julia` |
| `just` | Just | `shell.js` | `shell` |
| `kotlin` | Kotlin | `clike.js` | `kotlin` |
| `latex` | LaTeX | `stex.js` | `stex` |
| `less` | Less | `css.js` | `less` |
| `liquid` | Liquid | `jinja2.js` | `jinja2` |
| `lua` | Lua | `lua.js` | `lua` |
| `luau` | Luau | `lua.js` | `lua` |
| `matlab` | MATLAB | `octave.js` | `octave` |
| `mipsasm` | MIPS Assembly | `gas.js` | `gas` |
| `mojo` | Mojo | `python.js` | `python` |
| `move` | Move | `clike.js` | `cpp` |
| `nextflow` | Nextflow | `groovy.js` | `groovy` |
| `nginx` | Nginx | `nginx.js` | `nginx` |
| `nushell` | Nushell | `shell.js` | `shell` |
| `objective-c` | Objective-C | `clike.js` | `objectiveC` |
| `objective-cpp` | Objective-C++ | `clike.js` | `objectiveCpp` |
| `ocaml` | OCaml | `mllike.js` | `oCaml` |
| `odin` | Odin | `clike.js` | `c` |
| `pascal` | Pascal | `pascal.js` | `pascal` |
| `perl` | Perl | `perl.js` | `perl` |
| `plsql` | PL/SQL | `sql.js` | `plSQL` |
| `powershell` | PowerShell | `powershell.js` | `powerShell` |
| `proto` | Protocol Buffers | `protobuf.js` | `protobuf` |
| `pug` | Pug | `pug.js` | `pug` |
| `puppet` | Puppet | `puppet.js` | `puppet` |
| `purescript` | PureScript | `haskell.js` | `haskell` |
| `python` | Python | `python.js` | `python` |
| `r` | R | `r.js` | `r` |
| `racket` | Racket | `scheme.js` | `scheme` |
| `raku` | Raku | `perl.js` | `perl` |
| `reg` | Windows Registry Script | `properties.js` | `properties` |
| `riscv` | RISC-V | `gas.js` | `gas` |
| `ron` | RON | `rust.js` | `rust` |
| `ruby` | Ruby | `ruby.js` | `ruby` |
| `rust` | Rust | `rust.js` | `rust` |
| `sas` | SAS | `sas.js` | `sas` |
| `sass` | Sass | `sass.js` | `sass` |
| `scala` | Scala | `clike.js` | `scala` |
| `scheme` | Scheme | `scheme.js` | `scheme` |
| `scss` | SCSS | `css.js` | `sCSS` |
| `shaderlab` | ShaderLab | `clike.js` | `shader` |
| `shellscript` | Shell | `shell.js` | `shell` |
| `shellsession` | Shell Session | `shell.js` | `shell` |
| `smalltalk` | Smalltalk | `smalltalk.js` | `smalltalk` |
| `solidity` | Solidity | `clike.js` | `cpp` |
| `sparql` | SPARQL | `sparql.js` | `sparql` |
| `ssh-config` | SSH Config | `properties.js` | `properties` |
| `sql` | SQL | `sql.js` | `standardSQL` |
| `stylus` | Stylus | `stylus.js` | `stylus` |
| `swift` | Swift | `swift.js` | `swift` |
| `system-verilog` | SystemVerilog | `verilog.js` | `verilog` |
| `systemd` | Systemd Units | `properties.js` | `properties` |
| `tcl` | Tcl | `tcl.js` | `tcl` |
| `tex` | TeX | `stex.js` | `stex` |
| `toml` | TOML | `toml.js` | `toml` |
| `turtle` | Turtle | `turtle.js` | `turtle` |
| `twig` | Twig | `jinja2.js` | `jinja2` |
| `v` | V | `clike.js` | `c` |
| `vala` | Vala | `clike.js` | `java` |
| `vb` | Visual Basic | `vb.js` | `vb` |
| `verilog` | Verilog | `verilog.js` | `verilog` |
| `vhdl` | VHDL | `vhdl.js` | `vhdl` |
| `vyper` | Vyper | `python.js` | `python` |
| `wasm` | WebAssembly | `wast.js` | `wast` |
| `wgsl` | WGSL | `clike.js` | `shader` |
| `wolfram` | Wolfram | `mathematica.js` | `mathematica` |
| `xml` | XML | `xml.js` | `xml` |
| `xsl` | XSL | `xml.js` | `xml` |
| `yaml` | YAML | `yaml.js` | `yaml` |
| `zig` | Zig | `clike.js` | `cpp` |

43 of the 103 mode files are not referenced by `MODES` (for example
`brainfuck`, `ebnf`, `forth`, `livescript`, `textile`, `troff`, `xquery`,
`z80`; `javascript.js`, `css.js` and `simple-mode.js` are present because other
modes import them). They cost disk only. To offer one, add a `MODES` line (the
id must be a Shiki id from the `SHIKI` table so preview and editor agree), then
run the checker.
