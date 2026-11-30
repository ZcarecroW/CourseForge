# Shiki 4.6.0 API reference (checked 2026-11-30)

Quoted/condensed from the unpacked packages `@shikijs/types@4.6.0`
(`dist/index.d.mts`), `@shikijs/core@4.6.0` (`dist/index.d.mts`),
`@shikijs/engine-javascript@4.6.0`, `shiki@4.6.0`, plus shiki.style guides.

## Package entry points

`shiki@4.6.0` `exports`: `.`, `./core`, `./wasm`, `./langs`, `./themes`,
`./types`, `./engine/javascript`, `./engine/oniguruma`, `./textmate`,
`./bundle/full`, `./bundle/web`, `./onig.wasm`, `./dist/*`, `./package.json`, `./*`.
Dependencies: `@shikijs/core`, `@shikijs/engine-javascript`,
`@shikijs/engine-oniguruma`, `@shikijs/langs`, `@shikijs/themes`,
`@shikijs/types` (all 4.6.0), `@shikijs/vscode-textmate ^10.1.0`,
`@types/hast ^3.0.5`. `engines.node >= 20`.

`shiki` (main entry) exports, besides everything from `@shikijs/core`:
`bundledLanguages`, `bundledLanguagesAlias`, `bundledLanguagesBase`,
`bundledLanguagesInfo`, `bundledThemes`, `bundledThemesInfo`, `codeToHast`,
`codeToHtml`, `codeToTokens`, `codeToTokensBase`, `codeToTokensWithThemes`,
`createHighlighter`, `createJavaScriptRegexEngine`, `createOnigurumaEngine`,
`defaultJavaScriptRegexConstructor`, `getLastGrammarState`,
`getSingletonHighlighter`, `loadWasm`, types `BundledLanguage`, `BundledTheme`,
`Highlighter`, `BuiltinLanguage`, `BuiltinTheme`. **No `getHighlighter`.**

`@shikijs/core@4.6.0` exports (functions): `createHighlighterCore`,
`createHighlighterCoreSync`, `makeSingletonHighlighterCore`,
`getSingletonHighlighterCore`, `createBundledHighlighter`,
`makeSingletonHighlighter`, `createSingletonShorthands`, `codeToHast`,
`codeToHtml`, `codeToTokens`, `codeToTokensBase`, `codeToTokensWithThemes`,
`tokensToHast`, `hastToHtml`, `tokenizeWithTheme`, `tokenizeAnsiWithTheme`,
`createCssVariablesTheme`, `transformerDecorations`, `addClassToHast`,
`createPositionConverter`, `guessEmbeddedLanguages`, `splitToken`,
`splitTokens`, `flatTokenVariants`, `getTokenStyleObject`,
`stringifyTokenStyle`, `applyColorReplacements`, `resolveColorReplacements`,
`normalizeTheme`, `normalizeGetter`, `isNoneTheme`, `isPlainLang`,
`isSpecialLang`, `isSpecialTheme`, `splitLines`, `toArray`,
`getLastGrammarState`, `createShikiPrimitive`, `createShikiPrimitiveAsync`,
`createShikiInternal`, `createShikiInternalSync`, `ShikiError`, and all types
from `@shikijs/types`. Dependencies: `@shikijs/primitive`, `@shikijs/types`,
`@shikijs/vscode-textmate ^10.1.0`, `@types/hast`, `hast-util-to-html ^9.0.6`.
(Note the standalone `codeToHtml(primitive, code, options)` in core takes a
primitive first; the highlighter instance method takes `(code, options)`.)

`@shikijs/engine-javascript@4.6.0` exports: `createJavaScriptRegexEngine`,
`createJavaScriptRawEngine`, `defaultJavaScriptRegexConstructor`,
`JavaScriptScanner`; deps `@shikijs/types`, `oniguruma-to-es ^4.3.6`,
`@shikijs/vscode-textmate ^10.1.0`.

## createHighlighterCore

```ts
interface HighlighterCoreOptions<Sync extends boolean = false> {
  engine: Sync extends true ? RegexEngine : Awaitable<RegexEngine>;   // required
  themes?: ThemeInput[];          // registration objects, modules, promises, or getters
  langs?: LanguageInput[];
  langAlias?: Record<string, string>;   // e.g. { 'my-lang': 'javascript' }
  warnings?: boolean;             // default true
}
createHighlighterCore(options): Promise<HighlighterCore>
createHighlighterCoreSync(options): HighlighterCore   // needs a sync engine and resolved inputs
```

Instance (`HighlighterGeneric`) members used in practice:

```ts
codeToHtml(code, options: CodeToHastOptions): string
codeToHast(code, options): Root
codeToTokens(code, options): TokensResult          // { tokens, fg, bg, themeName, rootStyle, grammarState }
codeToTokensBase(code, options): ThemedToken[][]
codeToTokensWithThemes(code, options): ThemedTokenWithVariants[][]
getLastGrammarState(code, options) / (element)
loadLanguage(...langs: LanguageInput[]): Promise<void>
loadLanguageSync(...langs): void
loadTheme(...themes): Promise<void>
loadThemeSync(...themes): void
getLoadedLanguages(): string[]
getLoadedThemes(): string[]
getTheme(name): ThemeRegistrationResolved
getLanguage(name): Grammar
setTheme(name): { theme, colorMap }
dispose(): void; [Symbol.dispose]()
```

## codeToHtml / codeToHast options

```ts
{
  lang: string;                      // loaded grammar id/alias, or 'text' | 'plaintext' | 'txt' | 'plain' | 'ansi'
  // EITHER
  theme: string | ThemeRegistration; // single theme -> inline color/background
  // OR
  themes: { light: ..., dark: ..., [name]: ... };
  defaultColor?: 'light' | 'dark' | string | 'light-dark()' | false;   // default 'light'
  colorsRendering?: 'css-vars' | 'none';                               // default 'css-vars'
  cssVariablePrefix?: string;                                          // default '--shiki-'

  structure?: 'classic' | 'inline';  // default 'classic': <pre class="shiki ..."><code><span class="line">...
  tabindex?: number | string | false;// default 0 on <pre>
  rootStyle?: string | false;
  mergeWhitespaces?: boolean | 'never';   // default true
  mergeSameStyleTokens?: boolean;         // default false
  transformers?: ShikiTransformer[];
  decorations?: DecorationItem[];
  meta?: { __raw?: string; [k: string]: unknown };   // keys serialised as <pre> attributes, '_'-prefixed ignored
  data?: Record<string, unknown>;
  colorReplacements?: Record<string, string | Record<string, string>>;
  tokenizeMaxLineLength?: number;    // default 0 = no limit
  tokenizeTimeLimit?: number;        // default 500 ms per line
  grammarState?: GrammarState;
  grammarContextCode?: string;
  includeExplanation?: boolean | 'scopeName' | 'tokenType';
}
```

### Dual themes - what the markup looks like (vendored 4.6.0, measured)

`defaultColor: false` (CourseForge preview and docs):

```html
<pre class="shiki shiki-themes github-light-default github-dark-default"
     style="--shiki-light:#1f2328;--shiki-dark:#e6edf3;--shiki-light-bg:#ffffff;--shiki-dark-bg:#0d1117" tabindex="0">
<code><span class="line"><span style="--shiki-light:#1F2328;--shiki-light-font-weight:bold;--shiki-dark:#E6EDF3;--shiki-dark-font-weight:bold">**bold**</span>…
```

`defaultColor: 'light-dark()'`:

```html
<span style="color:light-dark(#1F2328, #E6EDF3);--shiki-light:#1F2328;--shiki-light-font-weight:bold;--shiki-dark:#E6EDF3;--shiki-dark-font-weight:bold">
```

(`light-dark()` follows the CSS `color-scheme` of the element - CourseForge
would have to set `color-scheme: light|dark` from `data-theme`. Not used.)

`defaultColor: 'light'` (BookStackDev): light colours inline (`color:`,
`font-style:`), the dark ones as `--shiki-dark*` variables.

Variable names: `--shiki-<name>`, `--shiki-<name>-bg`,
`--shiki-<name>-font-style`, `--shiki-<name>-font-weight`,
`--shiki-<name>-text-decoration`, where `<name>` is the key in `themes`.

CSS from shiki.style (class-based switch):

```css
html.dark .shiki, html.dark .shiki span {
  color: var(--shiki-dark) !important;
  background-color: var(--shiki-dark-bg) !important;
  font-style: var(--shiki-dark-font-style) !important;
  font-weight: var(--shiki-dark-font-weight) !important;
  text-decoration: var(--shiki-dark-text-decoration) !important;
}
```

## Transformers

```ts
interface ShikiTransformer {
  name?: string;
  enforce?: 'pre' | 'post';
  preprocess?(code, options): string | void;             // before tokenising
  tokens?(tokens: ThemedToken[][]): ThemedToken[][] | void;
  root?(hast: Root): Root | void;
  pre?(hast: Element): Element | void;
  code?(hast: Element): Element | void;
  line?(hast: Element, line: number): Element | void;    // 1-based line
  span?(hast: Element, line: number, col: number, lineElement: Element, token: ThemedToken): Element | void;
  postprocess?(html: string, options): string | void;    // codeToHtml only
}
```

Example - add a class per line (what a line-numbers transformer does):

```js
const lineClass = {
  name: 'cf-line-class',
  line(node, line) { this.addClassToHast(node, `l${line}`); },
};
highlighter.codeToHtml(code, { lang, themes, defaultColor: false, transformers: [lineClass] });
```

`@shikijs/transformers@4.6.0` exports (from its `dist/index.d.mts`):
`transformerCompactLineOptions`, `transformerMetaHighlight`,
`transformerMetaWordHighlight`, `transformerNotationDiff`,
`transformerNotationErrorLevel`, `transformerNotationFocus`,
`transformerNotationHighlight`, `transformerNotationMap`,
`transformerNotationWordHighlight` (4.5: `classActiveCode` option),
`transformerRemoveComments`, `transformerRemoveLineBreak`,
`transformerRemoveNotationEscape`, `transformerRenderIndentGuides`,
`transformerRenderLineNumber` (new in 4.5), `transformerRenderWhitespace`,
`transformerStyleToClass` (4.6: also converts single-theme inline styles).
CourseForge uses none and does not vendor the package: its line numbers and
wrapping are CSS (`core/codeview.js`, `editor.css`). If ever needed: the
4.6.0 `dist/index.mjs` has no import statements at all (self-contained), so it
could be vendored as one file.

## Regex engines

```ts
// JavaScript RegExp engine (CourseForge)
createJavaScriptRegexEngine(options?: {
  forgiving?: boolean;            // default false: throw on unsupported/invalid patterns; true = skip them
  target?: 'auto' | 'ES2025' | 'ES2024' | 'ES2018';   // default 'auto'; ES2024+ uses the RegExp v flag
  cache?: Map<string, RegExp | Error> | null;
  regexConstructor?: (pattern: string) => RegExp;     // default: oniguruma-to-es
}): RegexEngine

// For @shikijs/langs-precompiled only (shiki.style says precompiled langs are "not yet supported", issue #918)
createJavaScriptRawEngine(): RegexEngine

// Oniguruma (wasm)
import { createOnigurumaEngine } from 'shiki/engine/oniguruma';
createOnigurumaEngine(import('shiki/wasm'))   // shiki/wasm = onig.wasm inlined as base64
```

shiki.style: "As of Shiki 3.9.1, all built-in languages are supported" by the
JS engine; the `v` flag needs Node 20+ / ES2024; older environments fall back
to `u` and support fewer grammars. 4.5.0 sped up engine-js (reuses each
regex's last search per line); 4.6.0 made the Oniguruma wasm gzip-compressed and
async-loaded.

## Themes and grammars as files

- `@shikijs/themes/dist/<name>.mjs`: `export default Object.freeze(JSON.parse("..."))`
  with a `/* Theme: <name> */` header. 135 files in the 4.6.0 package
  (including `.d.mts`) [file count from `npm view`].
- `@shikijs/langs/dist/<name>.mjs`: `import x from './dep.mjs'` lines, then
  `const lang = Object.freeze(JSON.parse("..."))` and
  `export default [...dep1, ...dep2, lang]` (python: `export default [lang]`;
  vue: ten spread dependencies then `lang`). 361 `.mjs` in 4.6.0 = 360 +
  `index.mjs`; 100 of the 360 are one-line aliases
  (`export { default } from './shellscript.mjs'`).
