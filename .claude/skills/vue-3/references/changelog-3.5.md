# Vue 3.5.x changelog, filtered for CourseForge (checked 2026-11-30)

Source: https://github.com/vuejs/core/blob/main/CHANGELOG.md (fetched
2026-11-30, raw at https://raw.githubusercontent.com/vuejs/core/main/CHANGELOG.md).
Release dates are the CHANGELOG headings and match the npm `time` field.

**Filter applied:** lines scoped `compiler-sfc`, `compile-sfc`, `ssr`,
`server-renderer`, `compiler-ssr`, `hydration`, `types`, `devtools`, `hmr`,
`compat`, `custom-element`, `css-vars`, `vapor` are removed - CourseForge
compiles string templates in the browser, renders client-side only, has no
SFCs and no custom elements. Everything else (runtime-core, runtime-dom,
reactivity, compiler-core, compiler-dom, shared, KeepAlive, Teleport,
Suspense, Transition, v-model, watch, scheduler...) is kept verbatim, with
GitHub links reduced to `(#PR)`. Read the original for full context.

## Highlights a mid-2025 model does not know

- **No breaking changes and no new public runtime APIs in 3.5.14-3.5.46.**
  The only "Features" entries after 3.5.13 are `types: add type TemplateRef`
  (3.5.14) and a custom-element `shadowRoot` options feature (3.5.22).
- 3.5.19: adjacent `v-else` is a compiler error; `useTemplateRef` no longer
  sets a direct ref in dev.
- 3.5.21: `templateRef` - no unnecessary set on dynamic ref change/unmount;
  `watch` uses maximum depth for duplicates.
- 3.5.22: `v-once` nodes are no longer stringified; readonly respected in ref
  unwrapping.
- 3.5.25: `provide()` after mounting warns.
- 3.5.28: `useTemplateRef` - Vue no longer writes a setup ref whose key is a
  `useTemplateRef` key; `withModifiers` tolerates null handlers.
- 3.5.30: `reduce` on reactive arrays preserves reactivity.
- 3.5.31: Teleport mount/update deferred until Suspense resolves; `toRef`
  property keys normalised.
- 3.5.36: `watch` with empty sources and `immediate` triggers; `once: true`
  keeps the callback return value.
- 3.5.39: function refs are invoked with tracking paused.
- 3.5.40-3.5.45: a long series of Suspense, KeepAlive, Transition and async
  component fixes (Suspense is not used by CourseForge; KeepAlive and
  defineAsyncComponent are).
- 3.5.44: `v-html` stringification of `0`/`false` fixed (compiler-dom);
  `once` watcher stops when its callback throws; watcher callbacks run inside
  another effect no longer track deps.
- 3.5.46: `looseEqual` handles prototype-less objects; stale transition
  callbacks ignored (details in SKILL.md section 10).

## 3.5.0 features (2024-09-03) - recap

From https://blog.vuejs.org/posts/vue-3-5 and the 3.5.0 alpha/beta entries of
the CHANGELOG: reactivity refactor (-56% memory, no behaviour change);
reactive props destructure stable (SFC `<script setup>` only); lazy hydration
strategies and `useId()` and `data-allow-mismatch` (SSR); custom element
improvements (`useHost()`, `useShadowRoot()`, `this.$host`, `shadowRoot:
false`, `nonce`, `configureApp`); `useTemplateRef()`; deferred Teleport
(`defer` prop); `onWatcherCleanup()` and base `watch`/`getCurrentWatcher`
in `@vue/reactivity`; `watch` `deep` accepts a number; pause/resume on
ReactiveEffect, EffectScope and WatchHandle; `app.config.idPrefix`;
`app.config.throwUnhandledErrorInProduction`; Trusted Types compatibility in
runtime-dom; `Symbol` global allowed in template expressions.

## Filtered release entries

### 3.5.46 (2026-11-20)
**Bug Fixes**
* **runtime-dom:** apply css vars to teleported content replaced without patching the teleport (#16239)
* **shared:** handle objects without a prototype in looseEqual (fix #16250) (#16251)
* **suspense:** drop async setup errors from unmounted components (#16350)
* **suspense:** run mounted hooks once when an out-in boundary resolves inside a pending ancestor (#16345)
* **transition:** ignore stale enter callbacks on a reused element
* **transition:** ignore stale leave callbacks on a reused element (#16358)
* **transition:** only skip enter for the element that is leaving (fix #16359) (#16362)

### 3.5.45 (2026-11-05)
**Bug Fixes**
* **compiler-core:** copy loc in cloneLoc instead of recomputing it (#16092)
* **compiler-dom:** preserve static boolean binding semantics (#16055)
* **KeepAlive:** cache a resolved Suspense child right away (#16119)
* **KeepAlive:** unmount a child deactivated before it was cached (#15981)
* **reactivity:** run onScopeDispose in a stopped scope (#16108)
* **runtime-core:** anchor on the async placeholder when a component root has no el (#16122)
* **runtime-core:** call directive mounted hooks with the latest binding (#16120)
* **runtime-core:** remove the placeholder of an unmounted pending async component (#15982)
* **runtime-core:** render nothing for a component whose async setup rejects (#16111)
* **runtime-core:** skip stopped error boundaries for async failures (#16061)
* **runtime-dom:** treat disablepictureinpicture and disableremoteplayback as boolean attributes (#15952)
* **suspense:** do not mount the fallback after the boundary is unmounted (#15939)
* **suspense:** drop the unmount hooks of a pending branch when the boundary is unmounted
* **suspense:** enter transitions nested in the pending branch on reveal (#16121)
* **suspense:** keep a discarded component marked unmounted
* **suspense:** keep the async root update retry across a discarded pending branch (#16107)
* **suspense:** keep the internal cleanup of a discarded component
* **suspense:** keep the timeout counting when the root is switched again while pending (#16143)
* **suspense:** patch same-root updates of nested boundaries in retained content (#16109)
* **suspense:** release parent dep on suspensible unmount (#15870)
* **suspense:** resolve async deps whose pending cycle was discarded (#15980)
* **suspense:** resolve the boundary when an async setup rejects without an error handler in dev (#16110)
* **suspense:** skip a root replacement in a retained nested boundary showing its fallback (#16125)
* **suspense:** skip the out-in afterLeave of an unmounted boundary (#16115)
* **transition:** handle leave immediately done in out-in mode (#11824)
* **transition:** switch modes around a keyed suspense boundary (#16124)
* **v-model:** respect number modifier for Set select values
**Performance Improvements**
* mark internal initializers as pure (#16012)
* **runtime-core:** copy raw attrs when setup context attrs are passed as vnode props (#16129)

### 3.5.44 (2026-10-13)
**Bug Fixes**
* **compiler-core:** parenthesise v-for key in v-memo cache guard (#15724)
* **compiler-dom:** correctly stringify `0` and `false` in `v-html` (#15571)
* **compiler-dom:** inject transition persisted for v-show in production (#15783)
* **KeepAlive:** unmount pruned current component when its vnode was cloned on mount (#15711)
* **reactivity:** avoid mutating native array iterators (#15703)
* **reactivity:** do not track deps in watcher callbacks run inside another effect (#15782)
* **reactivity:** once watcher should stop when its callback throws (#15755)
* **reactivity:** preserve shallow collection semantics (#15793)
* **runtime-core:** detect new prop keys when comparing full props (#15634)
* **runtime-core:** keep async placeholder for block patching and pending component updates (#15554)
* **runtime-core:** only flush jobs queued by the root render itself (#15757)
* **runtime-core:** render nothing for an invalid v-for range in production (#15742)
* **runtime-dom:** preserve v-show display for unchanged style strings (#15794)
* **runtime-dom:** treat playsinline as a boolean attribute (#15627)
* **suspense:** mount resolved async component with its own namespace (#15640)
* **suspense:** skip rendering async components unmounted while pending
* **teleport:** move targetStart and keep children before targetAnchor (#15818)
* **transition-group:** measure nested groups against their moving outer item (#15848)
* **transition:** handle comment-wrapped component roots (#15853)

### 3.5.43 (2026-09-17)
**Bug Fixes**
* **reactivity:** preserve readonly wrappers in array copy methods (#15469)
* **runtime-core:** unmount v-once children after parent rerenders (#15435)
* **shared:** handle circular references in looseEqual (#15499)
* **shared:** preserve comment-like text in style values (#15471)
* **suspense:** don't drop nested suspense patches during hydration (#15429)
* **suspense:** keep the boundary pending while its branch is patched (#15411)
* **suspense:** patch a hydrating boundary's pending branch in place (#15432)
* **suspense:** unmount the DOM an interrupted async component claimed (#15430)

### 3.5.42 (2026-08-27)
**Bug Fixes**
* **runtime-core:** avoid caching unmounted suspense children (#15291)
* **runtime-core:** keep .trim result when combined with .number v-model modifier (#15346)
* **runtime-core:** resolve $el for dev root comment fragment (#15313)
* **runtime-dom:** support !important on CSS custom properties in style binding (#15348)
* **shared:** correctly compare Map and Set values (#15328)
* **suspense:** don't treat the leaving branch as the fallback while its mount is pending (#15333)
* **v-model:** re-sync select when model is overridden in change handler (#15298)

### 3.5.41 (2026-08-05)
**Bug Fixes**
* **compiler-core:** preserve vnode lifecycle in stable v-for (#11682)
* **runtime-core:** avoid re-fetching resource props with unchanged values (#15105)
* **runtime-core:** restore SSR setup state when handling async setup result (#15114)
* **scheduler:** avoid stack overflow when flushing very large post cb arrays (#15143)
* **slots:** handle nullish v-bind slot props (#15177)
* **transition:** support transition to teleport component child (#11959)
* **v-model:** preserve text input before hydration (#14411)

### 3.5.40 (2026-07-16)
**Bug Fixes**
* **compiler-core:** avoid leaking slot branch keys (#15051)
* **reactivity:** handle effect removal during scope stop (#15084)
* **runtime-core:** skip lazy hydration for detached roots (#15092)
* **runtime-core:** unwind dangling blocks when slot content throws (#15071)
* **runtime-dom:** respect current select model type (#15010)
* **shared:** prevent SSR comment escaping from creating closing delimiters (#15045)

### 3.5.39 (2026-06-25)
**Bug Fixes**
* **compiler-core:** correct filter rewrite recursion (#14959)
* **reactivity:** avoid triggering effects when set fails (#14964)
* **runtime-core:** handle non-isomorphic block element update (#15002)
* **runtime-core:** normalize function children for elements and Teleport (#9108)
* **runtime-core:** pause tracking when invoking function refs (#14985)
* **runtime-core:** preserve once event listener name (#8341)
* **runtime-dom:** preserve option modifier event names (#8338)
* **teleport:** handle teleport unmount edge case (#12705)

### 3.5.38 (2026-06-11)

### 3.5.37 (2026-06-11)

### 3.5.36 (2026-06-11)
**Bug Fixes**
* **compiler-core:** avoid crash on CDATA at the document root (#14916)
* **compiler-core:** prefix dynamic keys on v-memo elements (#14922)
* **reactivity:** preserve watch callback return value when wrapped for `once: true` (#14902)
* **runtime-core:** add dev warning for silent catch in compat mode and fix test description typo (#14891)
* **runtime-core:** force model update when reverted before sync (#14897)
* **runtime-core:** skip async component callbacks after unmount (#14911)
* **transition:** avoid move transition for hidden v-show group children (#14895)
* **watch:** trigger immediate callback for empty sources (#14914)

### 3.5.35 (2026-05-27)
**Bug Fixes**
* **compiler-core:** avoid double processing v-for keys with v-memo (#14861)
* **runtime-core:** avoid repeated hydration mismatch checks (#14857)
* **runtime-core:** skip idle persisted transition hooks in keep-alive moves (#14865)
* **teleport:** skip child unmount when pending mount discarded (#14876) (#14877)
**Performance Improvements**
* **reactivity:** skip type checks for cached proxies (#14860)
* **runtime-dom:** optimize array event handler dispatch (#14828)

### 3.5.34 (2026-05-06)
**Bug Fixes**
* **reactivity:** prevent orphan effect when created in a stopped scope (#14778)
* **runtime-core:** avoid symbol coercion during props validation (#8539)
* **suspense:** avoid DOM leak with out-in transition in v-if fragment (#14762)

### 3.5.33 (2026-04-22)
**Bug Fixes**
* **reactivity:** unlink effect scopes on out-of-order off (#14734)
* **runtime-dom:** preserve textarea resize dimensions (#14747)
* **teleport:** don't move teleport children if not mounted (#14702)
* **transition:** preserve placeholder for conditional explicit default slots (#14748)

### 3.5.32 (2026-04-03)
**Bug Fixes**
* **runtime-core:** prevent currentInstance leak into sibling render during async setup re-entry (#14668)
* **teleport:** handle updates before deferred mount (#14642)
**Reverts**
* Revert "fix(server-renderer): cleanup component effect scopes after SSR render" (#14674)

### 3.5.31 (2026-03-25)
**Bug Fixes**
* **reactivity:** normalize toRef property keys before dep lookup + improve types (#14625)
* **runtime-core:** invalidate detached v-for memo vnodes after unmount (#14624)
* **runtime-core:** preserve nullish event handlers in mergeProps (#14550)
* **runtime-core:** prevent merging model listener when value is null or undefined (#14629)
* **runtime-dom:** defer teleport mount/update until suspense resolves (#8619)
* **runtime-dom:** handle activeElement check in Shadow DOM for v-model (#14196)
* **suspense:** avoid unmount activeBranch twice if wrapped in transition (#9392)
* **suspense:** update suspense vnode's el during branch self-update (#12922)
* **transition:** skip enter guard while hmr updating (#14611)

### 3.5.30 (2026-03-09)
**Bug Fixes**
* **reactivity:** avoid duplicate raw/proxy entries in Set.add (#14545)
* **reactivity:** fix reduce on reactive arrays to preserve reactivity (#12737)
* **reactivity:** handle `Set` with initial reactive values edge case (#12393)
* **runtime-core:** warn about negative number in v-for (#12308)

### 3.5.29 (2026-02-24)
**Bug Fixes**
* **runtime-core:** prevent instance leak in withAsyncContext (#14445)
* **transition:** prevent enter if leave is in progress (#14443)

### 3.5.28 (2026-02-09)
**Bug Fixes**
* **transition:** avoid unexpected `cancelled` parameter in transition `done` callback (#14391)
* **reactivity:** add `__v_skip` flag to `EffectScope` to prevent reactive conversion (#14359)
* **runtime-core:** avoid retaining el on cached text vnodes during static traversal (#14419)
* **runtime-core:** prevent child component updates when style remains unchanged (#12825)
* **runtime-core:** properly handle async component update before resolve (#11619)
* **runtime-dom:** handle null/undefined handler in withModifiers (#14362)
* **teleport:** properly handling disabled teleport target anchor (#14417)
* **transition-group:** correct move translation under scale via element rect (#14360)
* **useTemplateRef:** don't update setup ref for useTemplateRef key (#12756)

### 3.5.27 (2026-01-19)
**Bug Fixes**
* **reactivity:** collection iteration should inherit iterator instance methods (#12644)
* **runtime-core:** skip patching reserved props for custom elements (#14275)

### 3.5.26 (2025-12-18)
**Bug Fixes**
* **keep-alive:** use resolved component name for async components in cache pruning (#14212)
* **runtime-core:** ensure correct anchor el for deeper unresolved async components (#14182)
* **runtime-core:** handle patch stable fragment edge case (#12411)
* **runtime-core:** pass component instance to flushPreFlushCbs on unmount (#14221)
**Performance Improvements**
* **compiler-core:** use binary-search to get line and column (#14222)

### 3.5.25 (2025-11-24)
**Bug Fixes**
* **compiler:** share logic for comments and whitespace (#13550)
* **provide:** warn when using `provide` after mounting (#13954)
* **reactivity:** correctly wrap iterated array items to preserve their readonly status (#14120)
* **reactivity:** toRef edge cases for ref unwrapping (#12420)
* **runtime-core:** keep options API typing intact when expose is used (#14118)
* **suspense:** defer clearing fallback vnode el in case it has dirs (#14080)

### 3.5.24 (2025-11-07)
**Reverts**
* Revert "fix(compiler-core): correctly handle ts type assertions in expression…" (#14062)

### 3.5.23 (2025-11-06)
**Bug Fixes**
* **compiler-core:** correctly handle ts type assertions in expressions (#13397)
* **compiler-core:** fix v-bind shorthand handling for in-DOM templates (#13933)
* **compiler:** using guard instead of non-nullish assertion (#13982)
* **runtime-core:** pass props and children to loadingComponent (#13997)
* **runtime-dom:** ensure iframe sandbox is handled as an attribute to prevent unintended behavior (#13950)
* **suspense:** clear placeholder and fallback el after resolve to enable GC (#13928)
* **transition-group:** use offsetLeft and offsetTop instead of getBoundingClientRect  to avoid transform scale affect animation (#6108)
* **v-model:** handle number modifier on change (#13959)

### 3.5.22 (2025-09-25)
**Bug Fixes**
* **compiler-core:** identifiers in switch-case should not be inferred as references (#13923)
* **compiler-dom:** nodes with v-once shouldn't be stringified (#13878)
* **reactivity:** respect readonly during ref unwrapping (#13905)
* **reactivity:** update iterator to check for completion instead of value presence (#13761)
* **runtime-core:** simplify block-tracking disabling in `h` helper (#13841)
* **transition-group:** run `forceReflow` on the correct document (fix #13849) (#13853)
**Reverts**
* Revert "fix(hmr): prevent __VUE_HMR_RUNTIME__ from being overwritten by vue runtime in 3rd-party libraries" (#13925)

### 3.5.21 (2025-09-02)
**Bug Fixes**
* **compiler-core:** force dynamic slots when slot referencing scope vars (#9427)
* **runtime-core:** disable tracking block in h function (#8213)
* **runtime-core:** use separate emits caches for components and mixins (#11661)
* **Suspence:** handle Suspense + KeepAlive HMR updating edge case (#13076)
* **Teleport:** hydrate disabled Teleport with undefined target (#11235)
* **templateRef:** prevent unnecessary set ref on dynamic ref change or component unmount (#12642)
* **watch:** use maximum depth for duplicates (#13434)
**Performance Improvements**
* improve regexp performance with non-capturing groups (#13567)

### 3.5.20 (2025-08-25)
**Bug Fixes**
* **runtime-dom:** add name to vShow for prop mismatch check (#13806)re-fix #13744 revert #13777 

### 3.5.19 (2025-08-21)
**Bug Fixes**
* **compiler-core:** adjacent v-else should cause a compiler error (#13699)
* **compiler-core:** prevent cached array children from retaining detached dom nodes (#13691)
* **reactivity:** warn on nested readonly ref update during unwrapping (#12141)
* **runtime-core:** avoid setting direct ref of useTemplateRef in dev (#13449)
* **runtime-core:** improve consistency of `PublicInstanceProxyHandlers.has` (#13507)
* **suspense:** don't immediately resolve suspense on last dep unmount (#13456)
* **transition:** handle KeepAlive + transition leaving edge case (#13152)

### 3.5.18 (2025-07-23)
**Bug Fixes**
* **compiler-core:** avoid cached text vnodes retaining detached DOM nodes (#13662)
* **compiler-core:** avoid self updates of `v-pre` (#12556)
* **compiler-core:** identifiers in function parameters should not be inferred as references (#13548)
* **compiler-core:** recognize empty string as non-identifier (#12553)
* **compiler-core:** transform empty `v-bind` dynamic argument content correctly (#12554)
* **runtime-core:** ensure correct anchor el for unresolved async components (#13560)
* **slots:** refine internal key checking to support slot names starting with an underscore (#13612)

### 3.5.17 (2025-06-18)
**Bug Fixes**
* **compiler-core:** do not increase newlines in `InEntity` state (#13362)
* **compiler-core:** ignore whitespace when matching adjacent v-if (#12321)
* **compiler-core:** prevent comments from blocking static node hoisting  (#13345)
* **reactivity:** add `__v_skip` flag to `Dep` to prevent reactive conversion (#12804)
* **runtime-core:** unset old ref during patching when new ref is absent (#12900)
* **slots:** make cache indexes marker non-enumerable (#13469)

### 3.5.16 (2025-05-29)
**Reverts**
* Revert "fix(compiler-sfc): add scoping tag to trailing universal selector" (#13406)
* Revert "fix(compiler-sfc): add error handling for defineModel() without variable" (#13390)

### 3.5.15 (2025-05-26)
**Bug Fixes**
* **compiler-core:** ensure mapping is added only if node source is available (#13285)
* **compiler-dom:** improve HTML nesting validation to allow any child element within template tag (#13320)
* **suspense:** handle edge case in patching list nodes within Suspense (#13306)
* **teleport:** handle deferred teleport updates before and after mount (#13350)
* **watch:** update `oldValue` before running `cb` to prevent stale value (#12296)

### 3.5.14 (2025-05-15)
**Bug Fixes**
* **compiler-core:** remove slot cache from parent renderCache during unmounting (#13215)
* **compiler:** fix spelling error in domTagConfig (#13043)
* **customFormatter:** properly accessing ref value during debugger (#12948)
* **reactivity:** ensure markRaw objects are not reactive (#12824)
* **reactivity:** ensure multiple effectScope on() and off() calls maintains correct active scope
* **reactivity:** should not recompute if computed does not track reactive data (#12341)
* **runtime-core:**  stop tracking deps in setRef during unmount (#13210)
* **runtime-core:**  update __vnode of static nodes when patching along the optimized path (#13223)
* **runtime-core:** inherit comment nodes during block patch in production build  (#10748)
* **runtime-core:** prevent unmounted vnode from being inserted during transition leave (#12862)
* **runtime-core:** respect immutability for readonly reactive arrays in `v-for` (#13091)
* **runtime-dom:** always treat autocorrect as attribute (#13001)
* **slots:** properly warn if slot invoked in setup (#12195)
* **transition:** fix KeepAlive with transition out-in mode behavior in production (#12468)
* **TransitionGroup:** reset prevChildren to prevent memory leak (#13183)
* **typos:** fix comments referencing transformElement.ts (#12551)[ci-skip]

### 3.5.13 (2024-11-15)
**Bug Fixes**
* **compiler-core:** handle v-memo + v-for with functional key (#12014)
* **compiler-dom:** properly stringify template string style (#12392)
* **deps:** update dependency postcss to ^8.4.48 (#12356)
* **reactivity:** avoid unnecessary watcher effect removal from inactive scope
* **reactivity:** release nested effects/scopes on effect scope stop (#12373)
* **runtime-dom:** set css vars before user onMounted hooks
* **runtime-dom:** set css vars on update to handle child forcing reflow in onMount (#11561)
* **teleport:** handle deferred teleport update before mounted (#12168)
* **templateRef:** set ref on cached async component which wrapped in KeepAlive (#12290)
* **test:** update snapshot (#12169)
* **Transition:** fix transition memory leak edge case (#12182)
* **transition:** reflow before leave-active class after leave-from (#12288)
* **v-once:** setting hasOnce to current block only when in v-once (#12374)
**Performance Improvements**
* **reactivity:** do not track inner key `__v_skip`` (#11690)
* **runtime-core:** use feature flag for call to resolveMergedOptions (#12163)

### 3.5.12 (2024-10-11)
**Bug Fixes**
* **compiler-dom:** avoid stringify option with null value (#12096)
* **compiler:** clone loc to `ifNode` (#12131)
* **defineModel:** handle kebab-case model correctly (#12063)
* **deps:** update dependency monaco-editor to ^0.52.0 (#12119)
* **reactivity:** trigger reactivity for Map key `undefined` (#12055)
* **runtime-core:** allow symbol values for slot prop key (#12069)
* **runtime-core:** fix required prop check false positive for kebab-case edge cases  (#12034)
* **runtime-dom:** prevent unnecessary updates in v-model checkbox when value is unchanged (#12146)
* **teleport:** handle disabled teleport with updateCssVars (#12113)
* **transition/ssr:** make transition appear work with Suspense in SSR (#12047)
* **useId:** ensure useId consistency when using serverPrefetch (#12128)
* **watch:** watchEffect clean-up with SSR (#12097)
**Performance Improvements**
* **reactivity:** avoid unnecessary recursion in removeSub (#12135)

### 3.5.11 (2024-10-03)
**Bug Fixes**
* **reactivity:** prevent overwriting `next` property during batch processing (#12075)
* **scheduler:** job ordering when the post queue is flushing (#12090)

### 3.5.10 (2024-09-27)
**Bug Fixes**
* **reactivity:** fix nested batch edge case
* **reactivity:** only clear notified flags for computed in first batch iteration

### 3.5.9 (2024-09-26)
**Bug Fixes**
* **reactivity:** fix property dep removal regression
* **reactivity:** fix recursive sync watcher on computed edge case
* **runtime-core:** avoid rendering plain object as VNode (#12038)
* **runtime-core:** make useId() always return a string
* **vue:** properly cache runtime compilation (#12019)

### 3.5.8 (2024-09-22)
**Bug Fixes**
* **reactivity:** do not remove dep from depsMap when cleaning up deps of computed (#11995)

### 3.5.7 (2024-09-20)
**Bug Fixes**
* **compile-core:** fix v-model with newlines edge case (#11960)
* **reactivity:** do not remove dep from depsMap when unsubbed by computed
* **reactivity:** fix dev-only memory leak by updating dep.subsHead on sub removal
* **reactivity:** fix memory leak from dep instances of garbage collected objects
* **reactivity:** fix triggerRef call on ObjectRefImpl returned by toRef (#11986)
* **scheduler:** ensure recursive jobs can't be queued twice (#11955)
* **transition:** respect `duration` setting even when it is `0` (#11967)

### 3.5.6 (2024-09-16)
**Bug Fixes**
* **compile-dom:** should be able to stringify mathML (#11891)
* **reactivity:** avoid exponential perf cost and reduce call stack depth for deeply chained computeds (#11944)
* **reactivity:** rely on dirty check only when computed has deps (#11931)
* **watch:** `once` option should be ignored by watchEffect (#11884)
* **watch:** unwatch should be callable during SSR (#11925)

### 3.5.5 (2024-09-13)
**Bug Fixes**
* **compiler-core:** fix handling of delimiterOpen in VPre (#11915)
* **compiler-dom:** fix stringify static edge for partially eligible chunks in cached parent
* **compiler-dom:** should ignore leading newline in `<textarea>` per spec
* **reactivity:** properly clean up deps, fix memory leak
* **runtime-core:** properly update async component nested in KeepAlive (#11917)
* **TransitionGroup:** not warn unkeyed text children with whitespece preserve (#11888)

### 3.5.4 (2024-09-10)
**Bug Fixes**
* **reactivity:** fix markRaw error on already marked object (#11864)
* Revert "fix: Revert "fix(reactivity): self-referencing computed should refresh""
* **runtime-core:** handle shallow reactive arrays in renderList correctly (#11870)
**Performance Improvements**
* **reactivity:** trigger deps directly instead of storing in an array first (#11695)

### 3.5.3 (2024-09-06)
**Bug Fixes**
* Revert "fix(reactivity): self-referencing computed should refresh"
* **Transition:** handle KeepAlive child unmount in Transition out-in mode (#11833)
* **useId:** make generated IDs selector compatible

### 3.5.2 (2024-09-05)
**Bug Fixes**
* **reactivity:** make toRaw work on proxies created by proxyRef
* **reactivity:** pass oldValue to computed getter (#11813)
* **reactivity:** prevent endless recursion in computed getters (#11797)
* **reactivity:** self-referencing computed should refresh
* **scheduler:** prevent duplicate jobs being queued (#11826)
* **suspense:** avoid updating anchor if activeBranch has not been rendered to the actual container (#11818)
* **Transition:** handle KeepAlive child unmount in Transition out-in mode (#11778)
* **useTemplateRef:** properly fix readonly warning in dev and ensure prod behavior consistency
**Features**
* **compiler-core:** parse modifiers as expression to provide location data (#11819)

### 3.5.1 (2024-09-04)
**Bug Fixes**
* **reactivity:** handle non-array arguments in reactive `concat` method (#11794)
* **Transition:** avoid applying transition hooks on comment vnode (#11788)
* **useTemplateRef:** fix readonly warning when useTemplateRef has same variable name as template ref
