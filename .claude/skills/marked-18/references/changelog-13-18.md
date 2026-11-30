# marked 13.0.0 - 18.3.0 release history (checked 2026-11-30)

Source: GitHub releases of markedjs/marked,
https://github.com/markedjs/marked/releases (fetched with
`gh api repos/markedjs/marked/releases`). Dates are the GitHub publish dates
and match `npm view marked time`. Commit links removed, issue links reduced to
`(#N)`. Entries tagged **cli** do not affect the browser build.

## Majors at a glance

| Version | Date | Breaking change | Effect on CourseForge |
|---|---|---|---|
| 13.0.0 | 2024-06-12 | Renderers receive token objects (opt-in `useNewRenderer`); space token after blockquote/hr with multiple newlines; new `space` renderer, `TableRow` and `Checkbox` tokens, `header`/`align` on `TableCell` | `core/markdown.js` renderers are written in the token style |
| 14.0.0 | 2024-08-07 | Old positional renderer removed; `useNewRenderer` removed; error if `async: false` is set while an extension sets `async: true` | none |
| 15.0.0 | 2024-11-09 | HTML is escaped in renderers instead of tokenizers for all tokens | custom renderers must escape what they interpolate (they do: `escapeHtml`) |
| 16.0.0 | 2025-06-27 | `lib/marked.esm.js` and `lib/marked.umd.js` minified; `marked.min.js` and `lib/marked.cjs` removed; Node >= 20 | vendored file is minified, map not vendored (VENDOR.md) |
| 17.0.0 | 2025-11-07 | Lists: consecutive text tokens changed; `listitem` renderer simplified; checkbox token added by the list tokenizer, with `type` and `raw`; loose-list text tokens become `paragraph` | the `list` override calls the default `this.listitem(item)`, so checkboxes still render (then DOMPurify removes `<input>`) |
| 18.0.0 | 2026-04-07 | Trailing blank lines trimmed from block tokens; TypeScript 6 | `withLines()` finds `raw` in the source instead of summing lengths, so line anchors survive |

v13 example from the release notes (old vs new renderer):

```js
// v12
marked.use({ renderer: { heading(text, level) { return `<h${level + 1}>${text}</h${level + 1}>`; } } });
// v13+ (v14+: no flag needed)
marked.use({ renderer: { heading(token) {
  const text = this.parser.parseInline(token.tokens);
  return `<h${token.depth + 1}>${text}</h${token.depth + 1}>`;
} } });
```

## Feature additions after 15.0

- 16.1.0 (2025-07-17): generic types for parser and renderer output.
- 16.2.0 (2025-08-18): `def` token in tokens and renderer.
- 16.3.0 (2025-09-14): `emStrongMask` hook.
- 16.4.0 (2025-10-07): async `provideParser` / `provideLexer` hooks.
- 18.1.0 (2026-10-05): `linkParenPossible` in lexer state.
- 18.2.0 (2026-11-09): `lastToken` in lexer state.
- 18.3.0 (2026-11-24): `inBlockquote` in lexer state.

## Security-relevant fixes (ReDoS / quadratic time)

17.0.4 (ReDoS in inline link title), 17.0.5 (ReDoS in link/reflink label,
quadratic emStrongLDelim), 18.0.6 (O(n²) inline link href), 18.0.7 (O(n²)
HTML block close, masked source rebuild), 18.0.13 (reflinkSearch), 18.1.0
(cubic backtracking on unicode whitespace in link destinations), 18.1.3
(unmatched emphasis delimiters, pedantic html backtracking, extension names
isolated from `Object.prototype`), 18.2.1 (residual emphasis O(n²)), 18.3.0
(adjacent inline links, long e-mail local part, own-property check on
`extensions.renderers`). marked has never sanitised HTML; none of these
changes that.

## Releases 16.0.0 - 18.3.0 (newest first)

### v18.3.0 (2026-11-24)
**Bug Fixes**
* allow trailing tabs after closing code fences (#4241)
* avoid quadratic scan on adjacent inline links (#4274)
* avoid quadratic time on long local part before @ in GFM text (#4225)
* check own properties on extensions.renderers in Parser (#4271)
* honor the CLI end-of-options marker (#4230)
* keep an indented code block after a list item paragraph (#4198)
* preserve literal entities in image alt text (#4232)
* reject CLI options missing their values (#4261)
* skip missing optional childTokens properties in walkTokens (#4262)
* wait for CLI error output before exiting (#4263)
**Features**
* add inBlockquote to lexer state (#4222)
**Performance Improvements**
* avoid scanning table bodies for header-only decisions (#4213)
* skip paragraph lookahead for initial quoted code (#4233)

### v18.2.1 (2026-11-16)
**Bug Fixes**
* allow tabs between the tag name and attributes of an html block (#4207)
* **cli:** wait for stdout before exiting (#4197)
* continue a block quote paragraph with a lazy line that starts an html tag (#4202)
* end a block quote at a lazy line after an empty list item (#4178)
* end a list item before a lazy line after an empty or non-paragraph nested block (#4183)
* Fix bracket escapes inside code spans in link text being stripped (#4205)
* keep a tab after the block quote marker's space literal (#4208)
* keep rejected table candidates in the preceding paragraph (#4218)
* keep tabs that are code content under a block quote (#4217)
* let a mid-run opener close against a delimiter that can also open (#4203)
* let an autolink or inline html line start or continue a setext heading (#4191)
* parse links generated by inline tokenizers (#4204)
* preserve trailing blank lines in fenced code (#4200)
* reject a link destination in angle brackets with an unescaped < or > (#4206)
* remove a task item's checkbox marker from its own text (#4215)
* **types:** preserve custom output types in tokenizer overrides (#4214)
**Performance Improvements**
* check the first character before inline tokenizer regexes (#4193)
* close residual O(n²) parse time on unmatched emphasis/strikethrough delimiter runs (follow-up to #4099 / #4103) (#4196)
* skip the emphasis closer scan for inline runs without a delimiter (#4195)

### v18.2.0 (2026-11-09)
**Bug Fixes**
* keep hard line breaks in image alt text (#4187)
* let emphasis open after the other delimiter character (#4169)
* let emphasis open and close in angle brackets that are not html (#4190)
* preserve zero from named extension renderers (#4199)
* text after a heading or code block in a nested list item is pulled into the outer item (#4179)
**Features**
* add lastToken to lexer state (#4160)

### v18.1.3 (2026-11-02)
**Bug Fixes**
* allow trailing tabs after a setext heading underline (#4152)
* avoid quadratic scan for unmatched emphasis delimiters (#4103)
* await promise arrays from walkTokens extensions (#4153)
* **cli:** honor defaults and config when outputting tokens (#4146)
* collapse internal whitespace when normalizing link labels (#4157)
* do not allow a blank line inside a link reference definition label (#4165)
* don't treat an escaped ) or quote as an inline link or title closer (#4151)
* end a list item before a lazy line after an html block (#4159)
* end blockquote before a lazy line after a table (#4161)
* isolate extension names from Object.prototype (#4177)
* keep a block quote open after a lazy line in a nested block quote (#4175)
* only close a code fence with the opening fence character (#4164)
* preserve zero-valued custom renderer results (#4162)
* recognize task list items when a tab follows the checkbox (#4163)
* start a GFM www autolink only at a word boundary (#4166)
**Performance Improvements**
* fix backtracking in padantic html (#4173)

### v18.1.2 (2026-10-26)
**Bug Fixes**
* allow a tab or end of input after a type 6 html block tag name (#4128)
* apply emphasis flanking and rules 9-10 to the whole delimiter run (#4145)
* **cli:** await config functions before parsing (#4138)
* **cli:** create no-clobber output files atomically (#4135)
* do not continue a block quote paragraph from a whitespace-only line (#4134)
* expand a tab after the block quote marker to the next tab stop (#4110)
* honor per-call async options when composing hooks (#4139)
* keep a line starting with # but no space in the list item (#4127)
* keep duplicate link definitions in the tokens (#4132)
* keep lazy lines after a list in a nested blockquote (#4137)
* keep lazy setext underlines in list items as text (#4126)
* render nested image alt formatting as plain text (#4131)
* stop an unclosed inline raw tag from unescaping later blocks (#4130)
**Performance Improvements**
* ~16% faster parsing by skipping em/strong masking for runs without *, _ or ~ (#4142)

### v18.1.1 (2026-10-12)
**Bug Fixes**
* **cli:** honor an explicitly empty string input (#4113)
* end blockquote before a lazy line after a heading, hr or html block (#4115)
* keep a backslash in a code span from hiding emphasis (#4117)
* keep a decoded character reference from forming a new one (#4111)
* let indented and type 3-5 html blocks interrupt a paragraph (#4124)
* make walkTokens linear by appending values in place (#4121)
* match pre, script, style and textarea as whole tag names (#4114)
* preserve enclosing link state after parsing images (#4123)
* respect tab stops in list continuation indentation (#4119)
**Performance Improvements**
* avoid repeated raw string copies in nested lists (#4082)

### v18.1.0 (2026-10-05)
**Bug Fixes**
* avoid cubic backtracking on unicode whitespace in a link destination (#4106)
* load CLI configs with top-level await (#4100)
* reject unbalanced parentheses in link destinations (#4107)
**Features**
* add linkParenPossible to lexer state to fail fast for link token generation (#4070)

### v18.0.14 (2026-09-22)
**Bug Fixes**
* allow indented lines in setext heading text (#4095)
* decode numeric character references in text (#4076)
* keep text after empty nested blockquote (#4101)
* preserve internal tabs in list item content (#4086)
* strip whitespace when normalizing link reference labels (#4091)
* support GFM protocol autolinks (#4067)

### v18.0.13 (2026-09-12)
**Bug Fixes**
* allow tabs in the thematic break that ends a list item (#4087)
* avoid O(n^2) scanning in reflinkSearch (#4090)
* case fold reference link labels (#4077)
* drop the leading whitespace after a hard line break (#4075)
* match html block start conditions when ending a list item (#4072)
* respect raw tokens when closing link labels (#4066)
* strip a tab that follows spaces in an indented code block (#4080)

### v18.0.12 (2026-09-07)
**Bug Fixes**
* allow a tab before the closing sequence of an ATX heading (#4084)
* allow one more level of nested brackets in a link label (#4064)
* do not add a newline to an empty code block (#4073)
* escape character references in autolink destinations (#4053)
* reject GFM email autolink when the domain ends in _ or - (#4063)
* reject invalid characters in HTML tag names (#4083)
* remove up to the fence indentation from each content line (#4074)

### v18.0.11 (2026-08-24)
**Bug Fixes**
* do not nest a link inside a link (#4051)
* inlineTokens rebuilds the reflink-mask preamble per call (#4040)
* keep emphasis in the text of a rejected reference link (#4059)

### v18.0.10 (2026-08-18)
**Bug Fixes**
* keep the em/strong mask the same length as the source (#4044)
* parse EOF backtick fences after paragraphs (#4039)
* place task checkboxes after list loose is finalized (#4046)

### v18.0.9 (2026-08-04)
**Bug Fixes**
* an unmatched strong run before emphasis stays literal (#4008)
* Fix spurious deeper nesting in a blockquote continuation (#4030)
* pedantic **foo:** and **"word"** emphasis parsing (#3999)

### v18.0.8 (2026-08-04)
**Bug Fixes**
* fall back to default checkbox renderer when extension returns false (#4023)

### v18.0.7 (2026-07-21)
**Bug Fixes**
* Avoid O(n^2) backtracking in HTML block close and tilde interrupt regexes (#4014)
* Avoid O(n^2) masked source rebuild in inline tokenizer (#4017)
* keep empty list after blockquote as a sibling block (#4004)
* preserve code spans adjacent to tildes (#4012)
* Recognize setext headings whose first line starts with # (#4015)
* treat a line of only tabs as a blank line between paragraphs (#4007)

### v18.0.6 (2026-07-09)
**Bug Fixes**
* Avoid O(n^2) backtracking in inline link href regex (#4013)
* Fix ordered lists after blockquotes (#4003)
* keep trailing text on HTML block close line for PI, declarations, and CDATA (#3991)

### v18.0.5 (2026-06-04)
**Bug Fixes**
* parse empty list item with trailing space (#3984)

### v18.0.4 (2026-05-19)
**Bug Fixes**
* cache list indentation regexes (#3969)
* fix cli not reading stdin (#3967)

### v18.0.3 (2026-05-01)
**Bug Fixes**
* avoid task checkbox for setext heading text (#3960)

### v18.0.2 (2026-04-18)
**Bug Fixes**
* fix infinite loop for indented code blank line (#3947)

### v18.0.1 (2026-04-17)
**Bug Fixes**
* **rules:** ensure lookbehind regex is evaluated correctly by minifiers (#3945)

### v18.0.0 (2026-04-07)
**Bug Fixes**
* Bump typescript from 5.9.3 to 6.0.2 (#3934)
* prevent GFM table tokens from greedily capturing trailing newlines (#3926)
* prevent heading and def tokens from greedily capturing multiple newlines (#3925)
* trim blank lines from block tokens (#3939)
**BREAKING CHANGES**
* trim trailing blank lines from block tokens
* update Typescript to v6

### v17.0.6 (2026-04-05)
**Bug Fixes**
* avoid race condition in async parallel parse/parseInline with hooks (#3924)
* **cli:** honor positional input file (#3922)
* **cli:** use file URL for config import (#3923)

### v17.0.5 (2026-03-20)
**Bug Fixes**
* Fix catastrophic backtracking (ReDoS) in link/reflink label regex (#3918)
* prevent quadratic complexity in emStrongLDelim regex (#3906)
* prevent single-tilde strikethrough false positives (#3910)
* re-assign tokenizer.lexer and renderer.parser at start of each parse call (#3907)
* trim trailing whitespace from lheading text (#3920)

### v17.0.4 (2026-03-04)
**Bug Fixes**
* prevent ReDoS in inline link regex title group (#3902)

### v17.0.3 (2026-02-17)
**Bug Fixes**
* escape image alt text (#3896)

### v17.0.2 (2026-02-11)
**Bug Fixes**
* fix blockquote after list (#3888)
* fix empty list item (#3890)
* fix list item wrong indent (#3889)
* fix list with tabs (#3891)
* fix strikethrough flanking rules (#3882)

### v17.0.1 (2025-11-20)
**Bug Fixes**
* fix block elements in task item (#3828)

### v17.0.0 (2025-11-07)
**Bug Fixes**
* only create tokens inside tokenizers (#3755)
**BREAKING CHANGES**
- Change how consecutive text tokens work in lists
- Simplify listItem renderer
- Checkbox token is added in list tokenizer
- Checkbox token add type and raw property
- Change loose list text tokens to paragraph type in the list tokenizer

### v16.4.2 (2025-11-06)
**Bug Fixes**
* Avoid RegExp lookbehind assertions (#3816) (#3817)

### v16.4.1 (2025-10-17)
**Bug Fixes**
* resolve even-numbered backtick precedence issue (#3776) (#3786)

### v16.4.0 (2025-10-07)
**Bug Fixes**
* Fix backtick and code rendering in links (#3783)
* fix links with square brackets in inline code break wrapping italics (#3785)
* Make `www` case-sensitive when detecting link starts (#3770)
**Features**
* Add async provideParser provideLexer (#3756)

### v16.3.0 (2025-09-14)
**Features**
* add emStrongMask hook (#3749)

### v16.2.1 (2025-08-27)
**Bug Fixes**
* allow escaped newline in link text (#3752)

### v16.2.0 (2025-08-18)
**Features**
* add def token in tokens and renderer (#3745)

### v16.1.2 (2025-08-04)
**Bug Fixes**
* fix multiline list item adds extra newline to raw (#3735)

### v16.1.1 (2025-07-18)
**Bug Fixes**
* fix stong and em tokens in angle brackets (#3731)

### v16.1.0 (2025-07-17)
**Features**
* add generic types for parser and renderer output (#3722)

### v16.0.0 (2025-06-27)
**Bug Fixes**
* remove cjs build & update min node to 20 (#3687)
**BREAKING CHANGES**
* minify ./lib/marked.esm.js and ./lib/marked.umd.js
* remove ./marked.min.js use ./lib/marked.umd.js instead
* remove ./lib/marked.cjs
* update minimum supported node version to 20 to support `require('marked.esm.js')`. see https://nodejs.org/docs/latest-v20.x/api/modules.html#loading-ecmascript-modules-using-require
* This seems to break Jest since it doesn't work with esm by default.
  You need to transform marked with:
  ```
  transformIgnorePatterns: ['/node_modules/(?!(marked)/)'],
  ```
  see [Jest docs](https://jestjs.io/docs/configuration#transformignorepatterns-arraystring) for more info
