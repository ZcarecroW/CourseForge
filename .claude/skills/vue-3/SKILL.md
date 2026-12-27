---
name: vue-3
description: Vue 3 as CourseForge runs it on 2026-12-27 - vue 3.5.48 (released 2026-12-18, npm `latest`), the full ESM browser build with the runtime template compiler (`assets/vendor/vue.esm-browser.prod.js`), loaded through the import map in index.html with no build step and no SFCs. Covers the Composition API inside plain option objects with `setup()` and string `template:` (props, emits, refs, computed, watch with `once`/numeric `deep`/pause-resume, onWatcherCleanup, useTemplateRef, useId, useModel, deferred Teleport, KeepAlive, defineAsyncComponent), what does NOT exist without a compiler (defineProps/defineModel macros, reactive props destructure, `<script setup>`), the 3.5.x fixes from 3.5.13 to 3.5.48, the state of Vue 3.6 / Vapor Mode (still release candidate, SFC-only, irrelevant here), security rules (v-html only after DOMPurify, never interpolate data into a template string, CSP needs unsafe-eval), and the exact procedure to update the vendored file. Load it before editing any file under assets/js/ that imports from 'vue' (App.js, main.js, components/*.js, views/**/*.js, core/store.js, core/fuzzy.js, core/theme.js, core/toast.js, core/tour.js, core/enhance.js, core/codeview.js, core/scrollsync.js), before touching the `vue` line of the import map in index.html or assets/vendor/VENDOR.md, and whenever a task mentions Vue, vue.esm-browser, setup(), ref/reactive/computed/watch, template strings, v-html, v-model, keep-alive, defineAsyncComponent, useTemplateRef, useId, Teleport, Vapor Mode, alien-signals or Vue 3.6. Training data from before late 2026 does not know 3.5.18-3.5.46 or the 3.6 RC; trust this file and re-verify with the Sources URLs.
---

# Vue 3 in CourseForge - state of 2026-11-30

Checked on **2026-11-30** against the npm registry, the vuejs/core CHANGELOG
(main and `minor` branches), GitHub releases, vuejs.org and the built file
itself. Anything marked **[unverified]** was not confirmed by a source read
that day.

Long material:

- [references/changelog-3.5.md](references/changelog-3.5.md) - every 3.5.x
  release from 3.5.0 to 3.5.46 with the items that matter for a browser,
  runtime-compiled, non-SSR app (SFC/SSR/hydration noise filtered out).
- [references/vue-3.6-and-vapor.md](references/vue-3.6-and-vapor.md) - what
  3.6 is, where it stands (rc.17 on 2026-11-27), what Vapor Mode needs and why
  it does not apply to this codebase.

---

## 1. Version facts

| Item | Value (2026-12-27) |
|---|---|
| Vendored now | **3.5.48**, published to npm 2026-12-18 |
| Previously vendored | 3.5.46 (2026-11-20); 3.5.47 (2026-12-03) lies between |
| npm dist-tags | `latest` 3.5.48 · `rc` 3.6.0-rc.21 (2026-12-25; 3.6 is still not stable) · `beta` 3.6.0-beta.17 · `alpha` 3.6.0-alpha.7 · `legacy` 2.7.16 |
| 3.5.0 | 2024-09-03 (blog post "Tengen Toppa Gurren Lagann", 2024-09-01) |
| Last 3.5 release a mid-2025 model knows | ~3.5.16/3.5.17 (2025-05-29 / 2025-06-18) |
| File | `assets/vendor/vue.esm-browser.prod.js`, 179,287 bytes (65.1 KB gzip -9) |
| Source | https://unpkg.com/vue@3.5.48/dist/vue.esm-browser.prod.js |
| Imports inside the file | **none** (self-contained; no bare specifiers) |
| `//# sourceMappingURL=` | **absent** in 3.5.45 to 3.5.48 (nothing to strip) |
| 3.5.47/3.5.48 for a browser build | fixes only; worth knowing: 3.5.48 stops destructuring directive tuples in the runtime because of a **Safari JIT bug** (vuejs/core#16666), v-pre keeps the colon of a directive argument, `watch` with numeric `deep` applies it to every source, once-watchers can no longer re-enter, `.left`/`.right` work on dynamic event names |
| Uses `Function(...)` | yes - the runtime template compiler (`Function("Vue", code)`) |

## 2. If your training data is older than late 2026, these are wrong

| You may remember | True on 2026-11-30 |
|---|---|
| "Latest Vue is 3.5.13 / 3.5.17" | 3.5.46. 3.5.18-3.5.46 are bug-fix releases (no breaking changes, no new public APIs except a custom-element `shadowRoot` options feature in 3.5.22). |
| "Vue 3.6 with Vapor Mode is coming / alpha" | 3.6 entered **RC** on 2026-07-18; rc.17 is out (2026-11-27). Still not `latest`. Vapor Mode is feature-complete but needs SFC compilation. |
| "3.6 reactivity is the same" | 3.6 rewrites `@vue/reactivity` on top of alien-signals (perf/memory). Not in 3.5.x. |
| "Vapor uses event delegation to document" | Was so until 3.6.0-rc.1; **3.6.0-rc.2 (2026-07-22) made delegation opt-in** via `.delegate` (breaking change inside the RC line). |
| "useTemplateRef warns when you return it from setup" | 3.5.19 / 3.5.28 fixed the interplay: Vue no longer writes into a setup ref whose key is owned by `useTemplateRef`. |
| "Adjacent `v-else` is tolerated" | Since 3.5.19 two adjacent `v-else` are a **compiler error**. |
| "`provide()` after mount is silent" | Since 3.5.25 it warns in dev. |

## 3. How this project uses Vue

- **Buildless.** `index.html` holds an import map; `"vue": "./assets/vendor/vue.esm-browser.prod.js?v=<CF_VERSION>"`.
  Application code writes `import { ref } from 'vue'` as in a bundled app.
  Every application module is also mapped as `@/...` with a `?v=` stamp
  (written by `php tools/assets.php`), because a query string is not inherited
  by relative imports - cross-module imports must use `@/` (see the header of
  `tools/assets.php`).
- **Full build, compiler included** (`VENDOR.md` > Notes). Components carry
  their templates as strings, so the runtime-only build
  (`vue.runtime.esm-browser.prod.js`, 116,725 bytes / 43.6 KB gzip) would
  render nothing. Saving: ~62 KB raw, ~21 KB gzipped - not worth a build step.
- **No router, no Pinia, no SFCs.** `assets/js/App.js` switches views with
  `<component :is="activeView" :key="...">`; shared state is a module-level
  `reactive()` in `assets/js/core/store.js` (plus small stores in
  `core/theme.js`, `core/toast.js`, `core/tour.js`, `core/codeview.js`).
- **Component shape** (every file in `assets/js/components/` and
  `assets/js/views/`): an exported plain object with `name`, `components`,
  `props`, `emits`, `setup(props, { emit })` returning bindings, and a
  `template:` template literal. Element refs are the classic pattern -
  `const body = ref(null)` returned from `setup` + `ref="body"` in the template
  (e.g. `components/MarkdownBlock.js`).
- **keep-alive**: `views/ProjectView.js` wraps the course tabs in
  `<keep-alive><component :is="activeTab"/></keep-alive>` so unsaved drafts
  survive tab switches; `views/project/PublishTab.js` starts/stops task
  polling in `onActivated`/`onDeactivated` (lines 83-85) and
  `views/project/ContentTab.js` adds/removes its window `keydown` listener the
  same way (lines 570-571). Comments in `StructureTab.js`,
  `SettingsTab.js`, `core/store.js`, `core/scrollsync.js` depend on that.
- **defineAsyncComponent** keeps CodeMirror off the critical path:
  `views/project/ContentTab.js`, `StructureTab.js`, `DetailsTab.js`
  (`loader: () => import('@/components/MarkdownEditor.js')`, `delay: 250`,
  `loadingComponent`/`errorComponent` built by a local `notice()` with
  `inheritAttrs: false`). `PromptWorkbench.js` and `App.js` use it too.
- **v-html** appears in exactly three places:
  `components/MarkdownBlock.js` and `components/MarkdownPreview.js` (HTML from
  `renderMarkdown()` in `core/markdown.js`, already sanitised by DOMPurify) and
  `components/AppIcon.js` (static SVG path strings defined in that file).
  Post-render DOM work (Shiki, Mermaid, MathJax) happens in `core/enhance.js`
  via `innerHTML` on nodes inside the v-html container, each piece sanitised
  on its own (see the `dompurify-3` skill).
- **CSP**: `.htaccess` sends `frame-ancestors 'self'; base-uri 'none';
  object-src 'none'; form-action 'self'` and deliberately **no `script-src`**:
  the import map is inline and changes every release, and the runtime
  compiler needs `'unsafe-eval'` (`docs/pages/security.md`). Adding a
  `script-src` without `'unsafe-eval'` breaks every component.
- `tools/detect-test.mjs` contains a Vue SFC snippet as **test data** for
  language detection - it is not application code.

## 4. Writing a component here (correct current API)

```js
// assets/js/components/ExampleThing.js
import { ref, computed, watch, onMounted, onBeforeUnmount, useTemplateRef, useId } from 'vue';
import AppIcon from '@/components/AppIcon.js';          // always '@/', never './'

export const ExampleThing = {
  name: 'ExampleThing',
  components: { AppIcon },
  props: {
    source: { type: String, default: '' },
    modelValue: { type: String, default: '' },
  },
  emits: ['update:modelValue', 'rendered'],
  setup(props, { emit }) {
    // props is reactive - read props.source, never destructure it (section 5)
    const id = useId();                                  // 3.5+: stable per app
    const input = useTemplateRef('field');               // 3.5+: matches ref="field"
    const value = computed({
      get: () => props.modelValue,
      set: (v) => emit('update:modelValue', v),
    });
    const words = computed(() => props.source.trim().split(/\s+/).filter(Boolean).length);

    watch(() => props.source, (now, before) => { /* ... */ });

    onMounted(() => input.value?.focus());
    onBeforeUnmount(() => { /* remove listeners, cancel timers */ });

    return { id, value, words };                         // no need to return `input`
  },
  template: `
    <label :for="id">Text</label>
    <input :id="id" ref="field" v-model="value">
    <span class="muted">{{ words }} words</span>`,
};

export default ExampleThing;
```

Then add the module to the import map by running `php tools/assets.php`
(it lists every `assets/js/**/*.js` as an `@/` entry with the `?v=` stamp);
`tests/assets.test.php` fails if that was forgotten.

Template strings: use kebab-case or PascalCase tags for registered components
(`<markdown-editor>` and `<MarkdownEditor>` both resolve from
`components: { MarkdownEditor }` in a string template); self-closing
component tags are fine in string templates (they are not in-DOM templates).
Multi-root templates are allowed (fragments); then `inheritAttrs`/`$attrs`
need an explicit `v-bind="$attrs"`.

## 5. What does NOT work without a compiler (SFC-only features)

These are compile-time features of `<script setup>` in `.vue` files. In a
string-template component they either do not exist or only warn at runtime:

| SFC feature | Use instead in this project |
|---|---|
| `defineProps()` / `withDefaults()` | `props: { ... }` option. (They are exported by the build, but calling them at runtime only logs a dev warning and returns nothing useful.) |
| `defineEmits()` | `emits: [...]` + `setup(props, { emit })` |
| `defineModel()` (3.4+) | `useModel(props, 'modelValue')` (3.4+, works in plain `setup()`; you must declare the prop and the `update:` emit yourself), or the computed get/set pattern above |
| `defineExpose()` | `setup(props, { expose })` → `expose({ focus })` |
| `defineSlots()`, `defineOptions()` | `slots` from the setup context; plain options |
| **Reactive props destructure** (3.5 stable: `const { count = 0 } = defineProps()`) | **Not available.** `const { source } = props` in `setup()` takes a one-time snapshot and loses reactivity. Use `props.source`, `toRef(props, 'source')`, `toRefs(props)`, or a getter `() => props.source` when passing to `watch`/composables. |
| `<style scoped>`, `v-bind()` in CSS, CSS modules | Plain stylesheets in `assets/css/` |
| Vapor Mode (`<script setup vapor>`, 3.6) | Not applicable (section 9) |
| Lazy hydration (`hydrate:` in defineAsyncComponent, 3.5) | Not applicable - no SSR here |
| `data-allow-mismatch` (3.5) | Not applicable - no SSR |

## 6. Reactivity and composition APIs (with versions)

```js
import {
  ref, shallowRef, reactive, shallowReactive, readonly, computed,
  watch, watchEffect, onWatcherCleanup, effectScope, onScopeDispose,
  toRef, toRefs, toValue, unref, isRef, markRaw, toRaw, nextTick,
} from 'vue';
```

- `computed(getter)` - the getter receives the previous value
  (`computed((prev) => ...)`, 3.4+). Writable form `{ get, set }`.
- `watch(source, cb, options)` - options: `immediate`, `deep`
  (**3.5+: a number = max traversal depth**), `flush: 'pre'|'post'|'sync'`,
  `once` (3.4+). Returns a **WatchHandle**: callable (= stop) with
  `.stop()`, `.pause()`, `.resume()` (pause/resume added in 3.5.0).
- `onWatcherCleanup(fn)` (3.5+) - register cleanup for the current watcher
  run; **must be called synchronously** inside the `watch` callback or
  `watchEffect` body, not after an `await`.

  ```js
  watch(() => props.pageId, (pageId) => {
    const controller = new AbortController();
    onWatcherCleanup(() => controller.abort());       // before any await
    fetch(`api.php?r=pages/${pageId}`, { signal: controller.signal });
  });
  ```
- `toValue(x)` (3.3+) normalises a value, ref or getter; `unref` does not call
  getters. `core/fuzzy.js` uses `unref` because it receives refs or plain
  values, not getters.
- `effectScope()` / `onScopeDispose()` for module-level composables;
  3.5.45 fixed `onScopeDispose` in an already stopped scope.
- `shallowRef`/`markRaw` for big non-reactive objects (a CodeMirror
  `EditorView`, a Fuse index, a Mermaid instance) - deep proxies over those are
  slow and can break identity checks. `core/fuzzy.js` builds `new Fuse(...)`
  inside a `computed`, which is fine (computed values are not deep-proxied).
- `useTemplateRef(key)` (3.5+) returns a readonly shallow ref synced with the
  element/component that has `ref="key"`; works with dynamic `:ref` keys.
  The classic "return a `ref(null)` with the same name" pattern still works
  and is what most files here use - do not mix both for the same key.
- `useId()` (3.5+) - unique per app instance, different per call and per
  component instance. Do not call it inside `computed()`. Set
  `app.config.idPrefix` if more than one app shares a page (not the case:
  `main.js` mounts one app).
- `useModel()` (3.4+), `useAttrs()`, `useSlots()` work in plain `setup()`.
- `provide()`/`inject()` - provide during setup only (3.5.25 warns when
  called after mount).

## 7. Built-in components and app config

- `<KeepAlive>` / `<keep-alive>` with `include`/`exclude`/`max`; hooks
  `onActivated`/`onDeactivated`. Many KeepAlive fixes landed in 3.5.21-3.5.45
  (pruning of async components, children deactivated before being cached,
  Suspense children) - see the changelog reference.
- `<Teleport to="body">`; **`defer` prop (3.5+)** mounts after the current
  render so the target can be an element rendered later by the same app:
  `<Teleport defer to="#later">`. 3.5.46 changed how CSS-var owners are
  tracked for teleported content (only matters with SFC `v-bind()` in CSS).
- `<Transition>` / `<TransitionGroup>` - not used by this project today;
  3.5.46 fixed stale enter/leave callbacks on reused elements.
- `<Suspense>` is still marked experimental in the docs **[unverified for
  2026-11-30]**; not used here.
- `defineAsyncComponent({ loader, loadingComponent, errorComponent, delay,
  timeout, suspensible, onError })` - 3.5.23 passes props and children to the
  `loadingComponent`; 3.5.45 renders nothing for a component whose async setup
  rejects and removes the placeholder of an unmounted pending async component.
- App config: `app.config.errorHandler`, `warnHandler` (dev only),
  `idPrefix` (3.5), `throwUnhandledErrorInProduction` (3.5),
  `compilerOptions` (`isCustomElement`, `whitespace`, `delimiters`,
  `comments`) - honoured only because this is the full build. None are set
  today (`main.js` is `createApp(App).mount('#app')`).

## 8. Pitfalls (each one has bitten or would bite this codebase)

1. **Never put data into a `template:` string.** A template string is
   compiled into JavaScript with `Function(...)`; anything interpolated with
   `${...}` becomes template code. Vue's docs: "never use non-trusted
   content as your component template". The `notice(text)` helpers in
   `ContentTab.js`/`StructureTab.js` interpolate fixed literals only - keep it
   that way; pass dynamic text as props or setup bindings and render it with
   `{{ }}` (escaped).
2. **v-html only with sanitised HTML.** Vue does not sanitise v-html. Every
   v-html of AI or user text must be the output of `renderMarkdown()` (DOMPurify
   inside). Do not add a v-html bound to anything else; for plain text use
   `{{ }}` or `textContent`.
3. **Production build = no warnings.** In `vue.esm-browser.prod.js` the
   compiler is called with `onError: undefined, onWarn: NOOP` (read from the
   3.5.46 build): a template *syntax error* throws (the component fails to
   render, the exception reaches the console without a code frame), while
   compiler warnings, unresolved components and prop-type failures are
   silent. To debug, temporarily point the import map's
   `vue` entry at `vue.esm-browser.js` from the same version
   (https://unpkg.com/vue@3.5.46/dist/vue.esm-browser.js, ~579 KB, full
   warnings) - never commit that.
4. **Wrong build = blank app.** `vue.runtime.*` has no compiler;
   `vue.esm-bundler.js` (the npm default `import` target) imports
   `@vue/runtime-dom`, `@vue/compiler-dom`, `@vue/shared` by bare specifier
   and references `process.env` - neither resolves here. Only
   `dist/vue.esm-browser.prod.js` is correct.
5. **Destructuring props or reactive objects** loses reactivity (section 5).
   Same for `const { tags } = state` from `core/store.js` - use
   `toRefs(state)` or read `state.tags` where it is used.
6. **keep-alive keeps setup alive.** `onMounted` runs once per tab instance;
   per-visit work belongs in `onActivated`. Timers, polling and window
   listeners must be stopped in `onDeactivated` as well as in
   `onBeforeUnmount` (see `PublishTab.js`, `ContentTab.js`).
7. **Reactive proxies vs identity.** `reactive(obj) !== obj`; libraries that
   keep identity maps (CodeMirror, Mermaid) must get raw objects (`toRaw`,
   `markRaw`, or keep them outside reactive state).
8. **`nextTick` before measuring DOM** after a state change - the preview and
   scroll-sync code (`MarkdownPreview.js`, `OutlinePreview.js`,
   `core/anchors.js`) do this deliberately.
9. **Cache-busting**: a new `vue.esm-browser.prod.js` with the old `?v=` is
   never fetched by browsers that cached the old one (`assets/vendor/.htaccess`
   sends `immutable`). Bump `CF_VERSION` and run `php tools/assets.php`.

## 9. Vue 3.6 / Vapor Mode - do not adopt yet

- 3.6.0-alpha.1 2025-07-12, beta.1 2025-12-23, rc.1 2026-07-18, **rc.17
  2026-11-27**; `latest` is still 3.5.46. Release notes: "Vapor Mode is
  feature-complete in Vue 3.6 RC".
- Vapor Mode is opt-in per **SFC** (`<script setup vapor>`, `<script vapor>`,
  `<template vapor>`); it requires the SFC compiler. **It cannot be used with
  string templates compiled at runtime**, so it is irrelevant to CourseForge
  unless the project adopts a build step.
- What 3.6 would change for this project even without Vapor: the alien-signals
  reactivity rewrite (all apps). Wait for 3.6.0 stable and its migration notes;
  re-check this skill's references before upgrading.
- Details: [references/vue-3.6-and-vapor.md](references/vue-3.6-and-vapor.md).

## 10. What changed 3.5.45 → 3.5.46 (the current update)

All bug fixes; **no project code needs to change**. Runtime items present in
the browser build (verified by diffing `dist/vue.esm-browser.js` 3.5.45 vs
3.5.46):

- `shared`: `looseEqual` handles objects without a prototype
  (`Object.create(null)`) - affects `v-model` on checkbox/select with such
  values (#16251).
- transition: stale enter/leave callbacks on a reused element are ignored;
  only the element that is leaving skips enter (#16358, #16362).
- suspense: async setup errors from unmounted components are dropped; mounted
  hooks run once when an out-in boundary resolves inside a pending ancestor.
- runtime-dom: CSS vars applied to teleported content replaced without
  patching the Teleport (MutationObserver-based owner tracking, #16239).
- Not in the changelog but in the build diff: the internal string caches used
  by `camelize`/`hyphenate`/`capitalize` (`cacheStringFunction`) are now
  bounded at 10,000 entries.
- compiler-core / compiler-dom: **no changes** - every string template
  compiles exactly as under 3.5.45.
- The rest of 3.5.46 is compiler-sfc / compiler-ssr / ssr / hydration, which
  this project does not run.

Export list unchanged (171 names, compared between the two prod builds); no
bare imports; no source-map comment.

## 11. Updating the vendored file next time

1. Check the version: `npm view vue dist-tags --json` (use `latest`, never
   `rc`/`beta`) and `npm view vue time --json`.
2. Read the CHANGELOG entries since the vendored version:
   https://github.com/vuejs/core/blob/main/CHANGELOG.md (3.6 pre-releases:
   https://github.com/vuejs/core/blob/minor/CHANGELOG.md). Focus on
   runtime-core, runtime-dom, reactivity, compiler-core, compiler-dom, shared.
3. Download the same build from the same source:
   `curl -sSL -o vue.esm-browser.prod.js https://unpkg.com/vue@X.Y.Z/dist/vue.esm-browser.prod.js`
   (check the header comment says `vue vX.Y.Z`).
4. Check for bare imports - there must be none:
   `grep -oE "\bfrom\s*[\"'][^\"']+[\"']|\bimport\s*\(" vue.esm-browser.prod.js`.
   If a future build has some, each needs an import-map entry (VENDOR.md rule).
5. Check the tail for `//# sourceMappingURL=` and strip it if present (the
   `.map` is not vendored; a dangling comment 404s with devtools open). Vue's
   browser build has had none through 3.5.46.
6. Replace `assets/vendor/vue.esm-browser.prod.js`, update the version and URL
   in the table in `assets/vendor/VENDOR.md`.
7. Bump `CF_VERSION` in `src/bootstrap.php` if this is a release, then
   `php tools/assets.php` (and `php tools/assets.php --check`) so every `?v=`
   changes; run `php tests/run.php`.
8. Smoke-test in a browser: sign-in, project list, a course's Content tab
   (async CodeMirror), the preview (v-html), tag picker (Fuse + Vue).
   For a major/minor bump (3.6) also test keep-alive tab switching.

## Sources (all checked 2026-11-30)

- npm registry: `npm view vue time --json`, `npm view vue dist-tags --json`, `npm view vue@3.5.46 exports --json`
- Vue core CHANGELOG (3.5.x): https://github.com/vuejs/core/blob/main/CHANGELOG.md
- Vue core CHANGELOG (3.6 pre-releases): https://github.com/vuejs/core/blob/minor/CHANGELOG.md
- Release v3.6.0-rc.1: https://github.com/vuejs/core/releases/tag/v3.6.0-rc.1
- Release v3.6.0-beta.1: https://github.com/vuejs/core/releases/tag/v3.6.0-beta.1
- Release v3.6.0-alpha.1: https://github.com/vuejs/core/releases/tag/v3.6.0-alpha.1
- Announcing Vue 3.5: https://blog.vuejs.org/posts/vue-3-5
- Reactivity core API (watch, onWatcherCleanup, computed): https://vuejs.org/api/reactivity-core.html
- Composition API helpers (useTemplateRef, useId, useModel): https://vuejs.org/api/composition-api-helpers.html
- Security guide: https://vuejs.org/guide/best-practices/security.html
- Builds: https://unpkg.com/vue@3.5.46/dist/vue.esm-browser.prod.js, https://unpkg.com/vue@3.5.46/dist/vue.esm-browser.js, https://unpkg.com/vue@3.5.46/dist/vue.runtime.esm-browser.prod.js, https://unpkg.com/vue@3.5.46/dist/vue.esm-bundler.js (inspected: bare `@vue/*` imports)
- Project files: index.html (import map), assets/vendor/VENDOR.md, tools/assets.php, .htaccess, docs/pages/security.md
