# Mermaid 12.0.0 - 12.4.0, condensed (checked 2026-11-30)

Source: `gh api repos/mermaid-js/mermaid/releases/tags/mermaid@<v> --jq .body`
(https://github.com/mermaid-js/mermaid/releases). Only what matters to an
integrator is kept; PR numbers in parentheses. "CF" = what it means for
CourseForge.

| Version | npm publish date |
|---|---|
| 11.17.2 | 2026-08-25 (last 11.x) |
| 12.0.0 | 2026-09-10 |
| 12.1.0 | 2026-10-02 |
| 12.2.0 | 2026-10-13 |
| 12.3.0 | 2026-11-03 |
| 12.4.0 | 2026-11-27 (latest stable on 2026-11-30) |
| 13.0.0-alpha.0 ... alpha.4 | 2026-11-04 ... 2026-11-26 (dist-tags `alpha`, `v13-alpha`) |

## 12.0.0 - breaking

- **ES2024, Safari 17.4+, Node 22.12+** (#8213). Older browsers need transpiling.
  CF: VENDOR.md already states the Safari 17.4 floor.
- **ELK bundled and the default layout** (#8155) for flowchart, state, class,
  ER, requirement, use case (docs add agentflow). Variants `elk.stress`,
  `elk.force`, `elk.mrtree`, `elk.sporeOverlap`, `elk.box`, `elk.rectpacking`
  work without setup. ESM builds load ELK as a separate chunk; the IIFE
  `mermaid.min.js` inlines it (+~500 kB gzip). `@mermaid-js/layout-elk` no
  longer needed (existing `registerLayoutLoaders(elkLayouts)` calls keep
  working). The tiny build omits ELK and falls back to dagre. Mindmap keeps
  cose-bilkent "unless a layout is explicitly requested".
  `dist/mermaid.esm.min.mjs` now contains syntax `es-module-lexer` (Vite)
  rejects. Unknown `theme` names resolve to `default`.
  CF: pinned `layout: 'dagre'`; see SKILL.md section 3 for the side effect on
  mindmap and swimlane.
- **`defaultRenderer` removed** from `flowchart`, `class`, `state` (#8211):
  ignored if set. Legacy diagram ids `flowchart`, `class`, `state` gone;
  `detectType` returns `flowchart-v2`, `classDiagram`, `stateDiagram`.
  `flowchart-elk` keyword still works.
- **Layout internals removed from the public API** (#8223):
  `clearLayoutRenderState`, `createCommonLayoutRenderer`,
  `defaultMeasureLayout`, `paintLayoutData`, `CommonLayout*` types.
- **New defaults for appearance**: `redux-color` theme + `neo` look for
  flowchart, class, state, ER, requirement, sequence, use case, swimlane, Venn,
  agentflow. To keep the old look: `initialize({ layout: 'dagre', theme:
  'default', look: 'classic' })` (the release notes' own recipe).
- Flowchart default geometry: `wrappingWidth: 120`, `minNodeWidth: 120`
  (values verified in the 12.4 default config). CF pins `minNodeWidth: 0`,
  `wrappingWidth: 200` to keep 11.x geometry.

## 12.0.0 - features

- UML **use case diagrams** (`usecase-beta`) (#8048), role colours (#8178).
- `theme`, `look`, `layout` **settable per diagram type** (#8193):
  `initialize({ look: 'classic', flowchart: { look: 'handDrawn' } })`.
  Resolution: front matter/directive > `initialize()` > diagram type default >
  global default; a scoped value beats a global one in the same layer.
  Swimlanes take `layout: swimlane` from their schema default (previously
  forced by an init hook). An unregistered layout falls back to dagre with a
  warning.
- Containers can pick their own ELK algorithm: `subgraph X @{ algorithm: elk.box }`
  (#8073); ELK cluster labels measured unwrapped (changes ELK layouts).
- Palette colouring per class box / subgraph / composite state / swimlane lane
  under `redux-color` / `redux-dark-color` (#8147, #8191, #8176).
- Many fixes to themes (`redux-dark*`, `neo-dark` `secondBkg` was the string
  `calculated`), ER/requirement stylesheets validate `look` before putting it
  into a CSS selector (#8148).

## 12.1.0

- `elk.orientFeedbackEdges` (default on) changes ELK routing of feedback edges (#8303).
- Packet diagrams: `bitOrder` (#8250).
- **Security/deps:** chevrotain 13 / langium 4.4 so bundles no longer include
  vulnerable `lodash-es@4.17.23` (#8330, #8333).
- **Perf:** front matter regex was polynomial on whitespace-heavy input; now a
  linear scanner (#8203). Relevant: AI-written diagrams are untrusted input.
- Error diagram now draws the real error message (#8276). CF uses
  `suppressErrorRendering: true`, so not visible.
- Sequence: whitespace before `@{...}`, hyphenated names with config,
  `Link`/`Links`/`Properties`/`Details` as participant ids (#8259, #8249, #8285, #8282).
- Partial override of object-valued theme variables (`xyChart`, `radar`,
  `cynefin`) keeps the generated defaults for unspecified keys (#8300).

## 12.2.0

- Mindmap: opt-in `mindmap.colorBy: depth` (#8394).
- Circle nodes sized from label, not `minNodeWidth` (#8409).
- Swimlane DOM id scoped like other clusters - two diagrams on one page no
  longer collide (#8161).
- An edge is clipped for the layout engine that drew it, so a diagram pinning
  its own engine (bpmn, swimlanes) renders when the configured default is
  another one (#8270).

## 12.3.0

- New edge markers: open-arrow, hollow-circle (#8164).
- **BPMN element shapes** (events, gateways, activities, data objects/stores,
  annotations) (#8165).
- Flowchart **step animation**: `e1@{ step: 1 }`, `flowchart.stepDuration`,
  `flowchart.stepNumbers`, highlighted active edge; hidden under
  `prefers-reduced-motion` (#8470, #8478, #8479, #8480).
- **Security:** bundled DOMPurify -> 3.4.17 (GHSA-55q2-fjhq-7xh7,
  GHSA-6688-9rhm-gjv2) (#8661).
- **Licence:** bundled elkjs 0.9.3 -> 0.12.0, licensed
  `EPL-2.0 OR GPL-3.0-or-later` (#8532). (Mermaid itself stays MIT.)
- `uuid` dependency and the unused legacy ER renderer removed (#8633).
- Flowchart edge IDs may no longer contain `[ ] ( ) { } |` (#8459).
- Use case include/extend labels with guillemets (#8402); agentflow
  `a[/…/]` short form renders as input (#8443); many swimlane fixes.

## 12.4.0 (vendored)

Minor:
- **`agentflow` keyword**; `agentflow-beta` stays an alias (#8834). Detector:
  `/^\s*agentflow(?:-beta)?(?=\s|;|$)/` (was `/^\s*agentflow-beta\b/`).
- **Grid layout** `layout: grid` with row/column placement
  (`A@{ row: 1, column: 2 }` or `grid.placements`), recursive subgraphs,
  alignment, orthogonal edge routing (#8745). New chunk `grid-*.mjs`.
  **Behaviour change for custom layouts:** flowchart subgraph metadata
  forwarded to layout engines is now limited to `row`, `column`,
  `horizontalAlign`, `verticalAlign`, `algorithm`; layouts registered through
  `registerLayoutLoaders` no longer receive other authored subgraph fields.
- **Layered layout (beta)** `layout: layered` for flowchart, class, state, ER,
  requirement and mindmap, with `layered.edgeRouting`
  (`rounded` default | `curved` | `stepped` | `straight`) (#8676) and
  `layered.lineHops` (`arc` default | `gap` | `false`) (#8851). New chunk
  `render-*.mjs`, registered under the name `layered`. (The `layouts.md` page
  says "v12.3.0+"; the 12.3.0 tarball has no `layered` loader - it is 12.4.0.)

Patch (no security fixes): `braces` node label centring in neo; ELK label and
arrowhead overlap fixes (#8581, #8621); **diagram id escaped in scoped styles**
so ids starting with a digit keep their styling (#8659); whitespace allowed
between node id and `@{...}` (#8591); several layered and swimlane routing
fixes.

CF impact of 12.3 -> 12.4: none required by the release itself (no option CF
uses was removed or renamed; `layout: 'dagre'`, `look: 'classic'`,
`flowchart.minNodeWidth`/`wrappingWidth`, `securityLevel: 'strict'`,
`suppressErrorRendering` all still valid - checked in `dist/config.type.d.ts`
and by rendering). Authors gain `layout: grid` / `layout: layered` and the
`agentflow` keyword; the BookStackDev fallback regexes do not know `agentflow`.

## Security advisories (GitHub, as of 2026-11-30)

`gh api repos/mermaid-js/mermaid/security-advisories` - newest first:

| GHSA | Published | Severity | Summary | Patched |
|---|---|---|---|---|
| GHSA-3rrr-jr9j-h3q3 | 2026-08-04 | medium | Architecture diagrams prototype pollution | 11.16.1 |
| GHSA-rhh3-jpg6-66xh | 2026-08-04 | medium | Radar diagrams DoS | 11.16.1 |
| GHSA-2v8p-3f2j-5mp7 | 2026-08-04 | medium | XY chart infinite loop DoS | 10.9.8 (backport) |
| GHSA-c4c3-pg64-4m4v | 2026-08-04 | low | Config APIs prototype pollution | 11.16.1 |
| GHSA-6x64-9x62-f2gx | 2026-08-04 | medium | CSS injection applying to sibling elements | 11.16.1 |
| GHSA-87f9-hvmw-gh4p | 2026-05-11 | medium | Config sanitisation -> CSS injection | 11.15.0 |
| GHSA-ghcm-xqfw-q4vr | 2026-05-11 | medium | `classDef` in state diagrams -> HTML injection | 11.15.0 |
| GHSA-6m6c-36f7-fhxh | 2026-05-11 | medium | Gantt infinite loop DoS | 11.15.0 |
| GHSA-xcj9-5m2h-648r | 2026-05-11 | medium | `classDefs` -> CSS injection | 11.15.0 |
| GHSA-8gwm-58g9-j8pw | 2025-08-19 | critical | architecture `iconText` XSS | 11.10.0 |

All are fixed in every 12.x release. Several are DoS via a diagram - the
preview renders AI text on every keystroke, so staying current matters even
without XSS.
