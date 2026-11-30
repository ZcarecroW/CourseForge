# Vue 3.6 and Vapor Mode - status on 2026-11-30

Sources (checked 2026-11-30): GitHub releases
https://github.com/vuejs/core/releases/tag/v3.6.0-alpha.1,
https://github.com/vuejs/core/releases/tag/v3.6.0-beta.1,
https://github.com/vuejs/core/releases/tag/v3.6.0-rc.1, the `minor`-branch
changelog https://github.com/vuejs/core/blob/minor/CHANGELOG.md, and
`npm view vue time --json` / `npm view vue dist-tags --json`.

## Timeline (npm publish dates)

| Version | Date | Note |
|---|---|---|
| 3.6.0-alpha.1 | 2025-07-12 | Vapor Mode (#12359) and the alien-signals reactivity port (#12349) land |
| 3.6.0-alpha.7 | 2025-12-12 | still `alpha` dist-tag |
| 3.6.0-beta.1 | 2025-12-23 | "feature parity with all stable features in Virtual DOM mode"; Suspense not supported in Vapor-only mode |
| 3.6.0-beta.17 | 2026-06-24 | last beta |
| 3.6.0-rc.1 | 2026-07-18 | "Vapor Mode is feature-complete in Vue 3.6 RC" |
| 3.6.0-rc.2 | 2026-07-22 | **breaking (inside the RC line):** Vapor event delegation is opt-in (`@click.delegate`); `compilerOptions.eventDelegation` removed |
| 3.6.0-rc.17 | 2026-11-27 | current `rc` dist-tag; e.g. "build: retain SSR branches in esm-browser builds" |
| 3.5.46 | 2026-11-20 | still `latest` |

No 3.6.0 stable exists on 2026-11-30. A third-party Chinese article claimed
3.6 was "released" in July 2026; npm and GitHub show only RCs, so that claim is
wrong (it refers to the RC announcement).

## What 3.6 contains

1. **`@vue/reactivity` rewritten on alien-signals** (https://github.com/stackblitz/alien-signals).
   Applies to every 3.6 app, Vapor or not. The release notes claim better
   performance and memory use; specific percentages seen in blogs were not
   verified.
2. **Vapor Mode** - a new compilation mode for **Single-File Components**
   that renders without a virtual DOM.
   - Opt in per SFC: `<script setup vapor>`, `<script vapor>` (shorthand), or
     `<template vapor>`.
   - Pure Vapor app: `createVaporApp(App).mount('#app')` (drops the VDOM runtime).
   - Mixed app: `createApp(App).use(vaporInteropPlugin)`.
   - Not supported in Vapor components: Options API,
     `app.config.globalProperties`, `getCurrentInstance()` (returns `null`),
     `@vue:xxx` element lifecycle events, `v-memo`; component template refs do
     not expose `$el`, `$props`, `$attrs`, `$slots`, `$refs`.
   - Custom directives have a different signature in Vapor
     (`(node, valueGetter, argument, modifiers) => cleanup | void`).
   - Recommended use per the RC notes: partial use for performance-sensitive
     pages, or small new apps entirely in Vapor.

## Why none of it applies to CourseForge today

- Vapor Mode is produced by the **SFC compiler**. CourseForge has no build
  step and compiles string templates in the browser with the full
  `vue.esm-browser.prod.js`; there is no way to opt a string-template
  component into Vapor. The Options-API-style objects used here (`name`,
  `components`, `props`, `setup`, `template`) would stay VDOM components.
- The reactivity rewrite would apply on upgrade. Wait for 3.6.0 stable, read
  its release notes/migration notes, then test keep-alive tabs, the preview
  (watchers + nextTick), the store and `core/fuzzy.js` (computed over
  reactive arrays).
- Before upgrading to 3.6, also confirm that `dist/vue.esm-browser.prod.js`
  still exists in the 3.6 package, still contains the runtime compiler and
  still has no bare imports (it existed for 3.6.0-rc.17 on unpkg; contents
  not inspected **[unverified]**).
