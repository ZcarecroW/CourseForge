# Mermaid 12.4 - config, API, layouts, diagram keywords (checked 2026-11-30)

Sources: `dist/mermaid.d.ts`, `dist/config.type.d.ts`, the default config
object inside `chunks/mermaid.esm.min/chunk-OI4SXON4.mjs` (12.4.0), the
detector regexes in `dist/mermaid.esm.min.mjs`, and docs at tag
`mermaid@12.4.0` (https://github.com/mermaid-js/mermaid/tree/mermaid%4012.4.0/docs).

## API

```js
import mermaidModule from './mermaid.esm.min.mjs';   // or: (await import(url)).default
const mermaid = mermaidModule;

mermaid.initialize({ startOnLoad: false, securityLevel: 'strict' });

// Render one diagram to an SVG string (the CourseForge preview's way)
const { svg, diagramType, bindFunctions } = await mermaid.render('diagram-1', source);
container.innerHTML = DOMPurify.sanitize(svg, /* see core/diagrams.js */);
bindFunctions?.(container);           // only does something with securityLevel 'loose'

// Render elements in place (the BookStackDev way): element text = source,
// replaced by the SVG; sets data-processed="true" on the element.
await mermaid.run({ nodes: [el] });                 // or { querySelector: '.mermaid' }
await mermaid.run({ nodes: els, suppressErrors: true, postRenderCallback: (id) => {} });

// Validate without rendering
const result = await mermaid.parse(source, { suppressErrors: true });  // false if invalid
// result: { diagramType: 'flowchart-v2', config: { ...front matter config } }

mermaid.detectType(source);    // 'flowchart-v2' | 'sequence' | 'classDiagram' | 'stateDiagram' | 'mindmap' | 'swimlane' | 'agentflow' | ...
mermaid.getRegisteredDiagramsMetadata();   // [{ id }]

// Custom layout (rarely needed; ELK is built in since 12.0)
mermaid.registerLayoutLoaders([{ name: 'my-layout', loader: async () => import('./my-layout.mjs'), algorithm: 'x' }]);
```

Details that bite:

- `render()` throws on invalid text. Message is on `error.str` for parser
  errors (Jison-style), on `error.message` otherwise.
- With `suppressErrorRendering: false` (default) Mermaid inserts an error SVG
  into the document on failure; CourseForge sets it to `true`.
- `run()` re-renders an element only if `data-processed` is absent - remove it
  (and restore the source text) before re-running, as `mermaid-render.js`
  `retheme()` does.
- `initialize()` replaces the site config; calling it again later (theme
  switch) works even though the docs say it "is applied only once".
- `mermaid.init()` is deprecated; `mermaid.startOnLoad = true` style
  setters are deprecated.

## Config keys CourseForge touches (12.4 defaults in brackets)

| Key | Default | CourseForge |
|---|---|---|
| `startOnLoad` | `true` | `false` |
| `securityLevel` | `'strict'` | `'strict'` (secure key - front matter cannot change it) |
| `suppressErrorRendering` | `false` | `true` (secure key) |
| `layout` | `'elk'` | `'dagre'` |
| `look` | `'classic'` global; `'neo'` per-diagram for flowchart, class, state, er, requirement, sequence, usecase, swimlane, venn, agentflow | `'classic'` |
| `theme` | `'default'` global; `'redux-color'` per-diagram for the same list | `'default'` / `'dark'` |
| `themeVariables` | - | `background`, `primaryTextColor`, `lineColor` from tokens.css |
| `fontFamily` | `'"trebuchet ms", verdana, arial, sans-serif'` [unverified exact string] | `var(--font)` resolved |
| `flowchart.wrappingWidth` | `120` | `200` |
| `flowchart.minNodeWidth` | `120` | `0` |
| `htmlLabels` (root) | [not checked] | BookStackDev sets the deprecated `flowchart.htmlLabels: true` |
| `maxTextSize` | `50000` | default (secure key) |
| `maxEdges` | `500` | default (secure key) |
| `secure` | `['secure','securityLevel','startOnLoad','maxTextSize','suppressErrorRendering','maxEdges']` | default |
| `mindmap.layout` | none - cose-bilkent used only when no layout is user-defined | **recommended:** `'cose-bilkent'` |
| `swimlane.layout` | `'swimlane'` (type default) | **recommended:** `'swimlane'` |
| `state.layout` | `'elk'` (type default) | overridden to dagre by the global pin (intended) |

New in 12.x and available to authors via front matter:
`layered: { edgeRouting: 'rounded'|'curved'|'stepped'|'straight', lineHops: 'arc'|'gap'|false }`,
`grid: { columnGap, placements: {...}, ... }` (GridLayoutConfig),
`elk: { orientFeedbackEdges, ... }`, `flowchart: { stepDuration, stepNumbers }`,
`mindmap: { colorBy: 'depth' }`, `packet: { bitOrder }`, `usecase: { colorScheme: 'rotate' }`.

### Resolution order (highest first)

1. Front matter `config:` or `%%{init}%%` directive (directives deprecated since 10.5)
2. `mermaid.initialize()`
3. Diagram type's default
4. Global default

A value scoped to a diagram type (`flowchart: { look: 'neo' }`) beats a global
one (`look: 'classic'`) set in the same layer. Consequence measured in 12.4: a
global `layout` in `initialize()` beats swimlane's and mindmap's own layout,
so scope those back explicitly.

### Front matter examples an author may write

```mermaid
---
config:
  layout: grid
---
flowchart TB
  A@{ row: 1, column: 1 } --> B@{ row: 1, column: 2 }
  B --> C@{ row: 2, column: 2 }
```

```mermaid
---
config:
  layout: layered
  layered:
    edgeRouting: stepped
---
flowchart LR
  A --> B --> C
```

```mermaid
---
config:
  layout: elk.mrtree
---
flowchart TD
  root --> a & b
```

## Layout names registered in 12.4.0

| Name | Chunk | Notes |
|---|---|---|
| `elk` (algorithm `elk.layered`) | `elk-*.mjs` 1.64 MB | global default since 12.0 |
| `elk.stress`, `elk.force`, `elk.mrtree`, `elk.sporeOverlap`, `elk.box`, `elk.rectpacking` | same chunk | `elk.box`/`elk.rectpacking` place nodes but do not route edges |
| `dagre` | `dagre-*.mjs` | the 11.x default; CourseForge pin |
| `swimlane` | `swimlanes-*.mjs` | type default for `swimlane-beta` |
| `grid` | `grid-*.mjs` | **12.4.0** |
| `layered` | `render-*.mjs` | **12.4.0**, beta |
| `cose-bilkent` | `cose-bilkent-*.mjs` | mindmap default when no layout is user-defined |
| `tidy-tree` | not bundled | `@mermaid-js/layout-tidy-tree`, register yourself |

An unregistered name falls back to dagre with a console warning.

## Diagram keywords known to 12.4.0 (detector regexes in the entry)

```
/^\s*(graph|flowchart)/          /^\s*flowchart-elk/          /^\s*sequenceDiagram/
/^\s*classDiagram/               /^\s*stateDiagram/           /^\s*erDiagram/
/^\s*gantt/                      /^\s*journey/                /^\s*pie/
/^\s*gitGraph/                   /^\s*mindmap/                /^\s*timeline/
/^\s*kanban/                     /^\s*quadrantChart/          /^\s*requirement(Diagram)?/
/^\s*C4Context|C4Container|C4Component|C4Dynamic|C4Deployment/
/^\s*architecture/               /^\s*block(-beta)?/          /^\s*packet(-beta)?/
/^\s*sankey(-beta)?/             /^\s*xychart(-beta)?/        /^\s*radar-beta/
/^\s*treemap/                    /^\s*treeView-beta/          /^\s*info/
/^\s*usecase-beta(?:\s|$)/       /^\s*agentflow(?:-beta)?(?=\s|;|$)/   (12.4: plain keyword)
/^\s*swimlane-beta\b/            /^\s*venn-beta/              /^\s*wardley-beta/i
/^\s*cynefin-beta(?:[\s:]|$)/    /^\s*ishikawa(-beta)?\b/i    /^\s*eventmodeling/
/^\s*railroad-beta/i  /^\s*railroad-abnf-beta/i  /^\s*railroad-ebnf-beta/i  /^\s*railroad-peg-beta/i
```

(`zenuml` is an external diagram package, not in the core build.) The only
detector change from 12.3.0 to 12.4.0 is `agentflow`.

Suggested replacement for the BookStackDev fallback regex (`MERMAID_START` in
`assets/bookstackdev/js/shiki/languages.js`, `MERMAID_RE` in
`assets/bookstackdev/js/milelo.de_bookstack.js`) - it only has to recognise an
*unlabelled* block, so it keeps the "graph/flowchart needs a direction"
strictness that avoids false positives, accepts an optional front-matter block,
and adds the 12.x keywords [suggestion, not tested against real BookStack pages]:

```js
const MERMAID_START = /^\s*(?:---\r?\n[\s\S]*?\r?\n---\s*)?(?:%%\{[\s\S]*?\}%%\s*)?(?:graph\s+(?:TB|TD|BT|RL|LR)\b|flowchart(?:-elk)?\s+(?:TB|TD|BT|RL|LR)\b|sequenceDiagram|classDiagram(?:-v2)?|stateDiagram(?:-v2)?|erDiagram|journey|gantt|pie\b|requirementDiagram|gitGraph|mindmap|timeline|quadrantChart|zenuml|kanban|C4(?:Context|Container|Component|Dynamic|Deployment)|(?:sankey|xychart|block|packet|treemap)(?:-beta)?\b|architecture(?:-beta)?\b|radar-beta|treeView-beta|usecase-beta|swimlane-beta|venn-beta|wardley-beta|cynefin-beta|ishikawa(?:-beta)?|eventmodeling|agentflow(?:-beta)?|railroad(?:-(?:abnf|ebnf|peg))?-beta)\b/;
```

## Themes

`default`, `base`, `dark`, `forest`, `neutral`, `neo`, `neo-dark`, `redux`,
`redux-dark`, `redux-color`, `redux-dark-color`, `null` (disables predefined
themes). Looks: `classic`, `handDrawn` (+`handDrawnSeed`), `neo`.
`base` is the theme meant for `themeVariables` customisation; `neo` paints
gradient strokes when the theme sets `useGradient` (`base` does; setting
`nodeBorder` on `base` turns it off).

## Browser support

Bundles target ES2024. Committed floor: Safari 17.4. Linted for Chromium 121
and Firefox 123 but "we don't commit to supporting these outdated versions"
(usage docs).
