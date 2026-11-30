# DOMPurify 3.2.0 - 3.5.0: releases and advisories (checked 2026-11-30)

Sources: GitHub releases https://github.com/cure53/DOMPurify/releases
(`gh api repos/cure53/DOMPurify/releases`), repository advisories
https://github.com/cure53/DOMPurify/security/advisories
(`gh api repos/cure53/DOMPurify/security-advisories`), the global advisory
database (`gh api "/advisories?ecosystem=npm&affects=dompurify"`), and
`npm view dompurify time --json`. Contributor @-mentions removed.

## Security advisories since 2025 (newest first)

"Affects CourseForge?" judges the project's usage: string input only, no
`IN_PLACE`, no `RETURN_DOM*`, no `SAFE_FOR_TEMPLATES`, no
`CUSTOM_ELEMENT_HANDLING`, no function-form `ADD_TAGS`/`ADD_ATTR`, no
`setConfig`, one global `afterSanitizeAttributes` hook, HTML parser (not
XHTML). Upgrading is still the rule - this column only says how urgent.

| Published | ID | Severity | Vulnerable → fixed | Summary | Affects CourseForge? |
|---|---|---|---|---|---|
| 2026-11-23 | GHSA-hrxw-jjj6-2g2j | low | < 3.5.0 → 3.5.0 | SAFE_FOR_TEMPLATES bypass: nested `<form>` reassembles a template expression on reparse | no (option unused) |
| 2026-11-14 | GHSA-qm7q-q8h9-jg8q | medium | < 3.4.18 → 3.4.18 | SAFE_FOR_TEMPLATES bypass (nested `<form>`, orphaned end tags) | no |
| 2026-10-12 | GHSA-c6gr-qvv4-5v3f | low | <= 3.4.16 → 3.4.17 | SMIL `attributeName=href` guard skipped with `PARSER_MEDIA_TYPE: application/xhtml+xml` | no |
| 2026-10-12 | GHSA-mrv2-3pqr-j5jr | low | <= 3.4.16 → 3.4.17 | IN_PLACE: hook removing a parent/sibling leaves handlers armed | no |
| 2026-10-12 | GHSA-cg2g-xh64-v4q7 | medium | 3.4.4-3.4.16 → 3.4.17 | SAFE_FOR_TEMPLATES bypass in attached shadow roots on DOM output | no |
| 2026-09-23 | GHSA-p98j-92pf-mc4p | low | 3.4.13-3.4.15 → 3.4.16 | IN_PLACE: node-removing afterSanitize hook leaves detached handlers armed | no |
| 2026-09-23 | GHSA-6688-9rhm-gjv2 | low | <= 3.4.15 → 3.4.16 | IN_PLACE returns a force-removed rawtext root | no |
| 2026-08-03 | GHSA-55q2-fjhq-7xh7 | low | <= 3.4.12 → 3.4.13 | IN_PLACE hook removal leaves detached subtree executable | no |
| 2026-07-11 | GHSA-c2j3-45gr-mqc4 | low | <= 3.4.11 → 3.4.12 | CUSTOM_ELEMENT_HANDLING bypasses `afterSanitizeElements` | no |
| 2026-06-17 | GHSA-cmwh-pvxp-8882 | low | <= 3.4.10 → 3.4.11 | Permanent ALLOWED_ATTR pollution via `setConfig()` | no |
| 2026-06-10 | GHSA-vxr8-fq34-vvx9 | low | 3.0.0 → 3.4.9 | Trusted Types policy survives `clearConfig()` | no |
| 2026-05-29 | GHSA-gvmj-g25r-r7wr | low | < 3.4.7 → 3.4.8 | SAFE_FOR_TEMPLATES bypass in `<template>` content on DOM output | no |
| 2026-05-27 | GHSA-x4vx-rjvf-j5p4 | low | <= 3.4.6 → 3.4.7 | IN_PLACE trusts attacker-controlled `nodeName` | no |
| 2026-05-27 | GHSA-rp9w-3fw7-7cwq / CVE-2026-49978 | medium | < 3.4.6 → 3.4.7 | IN_PLACE bypass via shadow root inside `<template>.content` | no |
| 2026-05-26 | GHSA-76mc-f452-cxcm | medium | <= 3.4.5 → 3.4.7 | Hook mutation of `data.allowedTags`/`allowedAttributes` pollutes the defaults | no (hook does not touch them) |
| 2026-05-26 | GHSA-hpcv-96wg-7vj8 / CVE-2026-49458 | medium | <= 3.4.5 → 3.4.6 | Cross-realm IN_PLACE | no |
| 2026-05-26 | GHSA-r47g-fvhr-h676 / CVE-2026-49459 | medium | <= 3.4.5 → 3.4.6 | IN_PLACE keeps attributes of a clobbered root | no |
| 2026-05-19 | GHSA-87xg-pxx2-7hvx / CVE-2026-47423 | **high** | 3.4.4 → 3.4.5 | XSS via `selectedcontent` re-clone (3.4.4 is deprecated on npm) | would have, for 3.4.4 only |
| 2026-04-20 | GHSA-v9jr-rg53-9pgp / CVE-2026-41238 | medium | 3.0.1-3.3.3 → 3.4.0 | Prototype pollution to XSS via CUSTOM_ELEMENT_HANDLING fallback | only with a polluted prototype |
| 2026-04-15 | GHSA-39q2-94rc-95cp | medium | <= 3.3.3 → 3.4.0 | Function-form ADD_TAGS bypasses FORBID_TAGS | no |
| 2026-04-20 | GHSA-crv5-9vww-q3g8 / CVE-2026-41239 | medium | < 3.3.3 → 3.4.0 | SAFE_FOR_TEMPLATES bypass in RETURN_DOM | no |
| 2026-04-20 | GHSA-h7mw-gpvr-xq4m / CVE-2026-41240 | medium | <= 3.2.6 → 3.4.0 | FORBID_TAGS bypassed by function-based ADD_TAGS | no |
| 2026-04-01 | GHSA-4w3q-35jp-p934 | low | <= 3.3.3 → 3.4.4 | IN_PLACE fails on cross-window elements | no |
| 2026-04-01 | GHSA-9p3w-6h5p-cv75 | low | <= 3.3.3 → 3.4.0 | ADD_ATTR/ADD_TAGS function predicate state leaks across calls | no |
| 2026-04-01 | GHSA-cjmm-f4jc-qw8r | medium | <= 3.3.1 → 3.3.2 | ADD_ATTR predicate skips URI validation | no |
| 2026-04-01 | GHSA-cj63-jhhr-wcxv | medium | <= 3.3.1 → 3.3.2 | USE_PROFILES prototype pollution allows event handlers | only with a polluted prototype (diagrams.js uses USE_PROFILES) |
| 2026-03-25 | GHSA-h8r8-wccr-v5f2 | medium | 3.3.1 → 3.3.2 | mXSS via re-contextualisation | yes for 3.3.1 - fixed long ago |
| 2025-02-14 | GHSA-vhxf-7vqr-mrjg / CVE-2025-26791 | medium | < 3.2.4 → 3.2.4 | mXSS (conditional, config-dependent; regex for SAFE_FOR_TEMPLATES) | no |

Older, for context: CVE-2024-47875 (nesting-based mXSS, critical, fixed
3.1.3), CVE-2024-45801 / CVE-2024-48910 (prototype pollution, fixed 3.1.3 /
2.4.2).

## Release notes, newest first

### 3.5.0 (2026-11-22)
This release contains security fixes and a few behavior changes, see below. There will be no further 3.4.x release.
**Changelog**
- Fixed a further `SAFE_FOR_TEMPLATES` bypass where nested tags could reassemble expressions on reparse
- Fixed several ways for DOM-built input to get a template expression past `SAFE_FOR_TEMPLATES`: entity-encoded text in a `style` element nested in a `textarea` or `title`, text hidden in the children of a void element, NUL characters splitting a marker, and comments that end early on reparse
- Fixed several gaps in the `IN_PLACE` fail-closed handling: a rejected root is now neutralized inside its open shadow roots, a failed call no longer leaves text or comments in the root, and a removed node that a hook or custom element puts back is sanitized again
- Fixed a case where `IN_PLACE` never returned because a custom element or hook kept re-inserting a removed node, the call now fails closed
- Fixed custom elements kept via `CUSTOM_ELEMENT_HANDLING` skipping the namespace check
- Fixed a crash in the attribute loop when an `uponSanitizeAttribute` hook removed several attributes of the current node
- Fixed a `sanitize()` call made from inside a hook or config callback replacing the config of the outer call
- Fixed the types for `RETURN_DOM`, see #1728
- Added in-depth hardening against clobbering for `IN_PLACE`
- Added regression tests for all of the above
- Reworked the CI setup: one always-on workflow with a single required check, a read-only build job for the SLSA provenance, and a check that the tagged `dist/` matches a clean build
- Extended the Sigstore signatures to all four bundles covered by the provenance
- Updated the README, SECURITY.md and wiki
- Updated several dependencies
**Behavioral changes**
- `SAFE_FOR_TEMPLATES` is guaranteed for string input. For DOM node input and `IN_PLACE` it is best effort, because a tree the HTML parser did not build can change shape when it is parsed again
- A name passing `CUSTOM_ELEMENT_HANDLING.tagNameCheck` is only kept in HTML. Inside SVG or MathML it is not a custom element and is now removed
- When a DOM node is passed in, a `textarea` or `title` holding an element child and a void element holding children are removed. The HTML parser never produces these, so string input is not affected
- A `sanitize()` call made from a hook no longer changes how the rest of the outer call behaves. Code that relied on the old side effect needs to pass the config explicitly
- `IN_PLACE` now throws when a hook or custom element keeps putting a removed node back, instead of returning the node or running indefinitely

### 3.4.18 (2026-11-14)
- Fixed a `SAFE_FOR_TEMPLATES` bypass where the final scrub cut through tags and let a template expression form on reparse
- Fixed a direct property read in the clobbering check
- Removed several entries from the SVG tag allow-list that are attributes and not elements
- Added a console warning when `USE_PROFILES` is combined with `ALLOWED_TAGS` or `ALLOWED_ATTR`
- Refactored the code base: removed dead code and redundant helpers, shortened comments
- Fixed a hook-widened allow-list carrying over when the config object received by a hook was passed back to `sanitize()`
- Documented that the content of closed shadow roots cannot be sanitized (README and wiki)
- Updated the README, the wiki and the list of contributors
- Updated several dependencies

### 3.4.17 (2026-10-12)
* Fixed an issue with `IN_PLACE`, `SAFE_FOR_TEMPLATES` and shadow roots
* Fixed `IN_PLACE` handling of nodes that hooks or custom elements tough during sanitization
* Fixed the SMIL `attributeName` guard in XHTML mode
* Hardened several smaller edge cases (namespaces, literal-text elements, `isValidAttribute()`)
* Added a purify-edge test runner as a compatibility check
* Clarified the `IN_PLACE` documentation in the README about possible risks
* Updated several dependencies

### 3.4.16 (2026-09-23)
* Fixed a problem with `IN_PLACE` node removal when working with hooks
* Fixed a problem with `IN_PLACE` sanitization and raw-text roots
* Fixed a problem with ESM default exports landing in CommonJS declarations 
* Migrated from `rollup` to `rolldown` because performance 
* Bumped several dependencies where possible

### 3.4.15 (2026-09-06)
* Added better clobbering hardening when XML content is involved
* Added several smaller hardening and edge-case improvements 
* Bumped several dependencies where possible

### 3.4.14 (2026-08-19)
- Fixed an issue with possible bypasses when risky tags are allow-listed
- Fixed a couple of edge cases with mixed document contexts 
- Added the SVG `pointer-events` and `vector-effect` presentation attributes to the allow-list
- Conducted another refactoring run, removed dead branches and duplicated logic, flattened attribute validation
- Updated the documentation in several spots, README, wiki, etc.
- Updated several development dependencies and CI workflow actions

### 3.4.13 (2026-08-03)
* Fixed an issue with hook removal during `IN_PLACE` sanitization
* Fixed an issue with hooks potentially bypassing the clone guard
* Fixed an issue with DOM clobbering via `ownerDocument` during `IN_PLACE`
* Bumped several dependencies where possible

### 3.4.12 (2026-07-11)
* Fixed an issue where a hook would not get called for custom elements
* Hardened the handling of hooks removing elements
* Added support for a few new SVG attributes 
* Hardened the handling of declarative partial updates
* Updated the documentation is several spots, README, wiki, etc.
* Bumped several dependencies where possible

### 3.4.11 (2026-06-17)
* Fixed an issue with a leaky config for hooks via `setConfig`
* Bumped vulnerable development dependencies to arrive at plain 0 with `npm audit`
* Updated the `osv-scanner` suppression list as no vulnerable dependencies are left for now
* Updated up the linting tool-chain and removed now-redundant lint directives
* Updated the documentation is several spots, README, wiki, etc.
* Bumped several dependencies where possible

### 3.4.10 (2026-06-12)
* Refactored codebase for clarity: extracted the public type declarations into `types.ts`
* Decomposed the three largest sanitizer functions into focused helpers
* Removed duplicated defaults and dead branches, consolidated `SAFE_FOR_TEMPLATES` scrubbing into single shared path
* Improved per-node performance by hoisting the mXSS probe regexes and testing `textContent` before `innerHTML`
* Added a deterministic micro-benchmark harness (`npm run bench`) with a `--compare` mode
* Reduced CI cost by running the full three-engine browser suite once per PR
* Refreshed the `demos/` folder so every demo runs again, and added a SVG-via-`<img>` demo
* Documented the bench and `test:happydom` scripts in the README
* Completed the Attack Classes & Bypass History wiki page
* Bumped several dependencies where possible

### 3.4.9 (2026-06-10)
* Further improved the handling of Trusted Types config options
* Further improved the handling of `IN_PLACE` sanitization 
* Added more test coverage for `IN_PLACE` and Trusted Types related usage
* Bumped several dependencies where possible
* Updated README and wiki with more accurate documentation & attack samples

### 3.4.8 (2026-06-03)
* Cleaned up the repository root, renamed some and removed unneeded files
* Fixed an issue with handling of Trusted Types policies
* Fixed the node iterator for better template scrubbing
* Included formerly missing LICENSE-MPL in published npm package 
* Bumped several dependencies where possible

### 3.4.7 (2026-05-27)
* Hardened the handling of Shadow Roots when using `IN_PLACE`
* Removed a problem leading to permanent hook pollution
* Refactored the test suite and expanded test coverage significantly

### 3.4.6 (2026-05-26)
* Fixed several issues with DOM Clobbering in `IN_PLACE` mode
* Hardened the checks for cross-realm `IN_PLACE` and Shadow DOM sanitization
* Added more test coverage for `IN_PLACE` and general DOM Clobbering attacks
* Bumped several dependencies where possible

### 3.4.5 (2026-05-18)
* Fixed a bypass caused by the new HTML element `selectedcontent` added in 3.4.4
**Note that this is a security release for an issue introduced in 3.4.4 and should be upgraded to immediately.**

### 3.4.4 (2026-05-17)
* Added the `selectedcontent` element to default allow-list 
* Added the `command` and `commandfor` attributes to default allowed-list 
* Added better template scrubbing for `IN_PLACE` operations 
* Added stronger checks for cross-realm windows
* Updated demo website and made sure it uses the latest from main
* Updated existing workflows, fuzzer, dependabot, etc., added more tests
* Bumped several dependencies where possible
🚨 **This release had been flagged as deprecated, please use DOMPurify 3.4.5 instead** 🚨

### 3.4.3 (2026-05-13)
* Fixed an issue with handling of nested Shadow DOM trees
* Fixed the template regexes to be more robust against ReDoS attacks
* Updated the node iteration code to catch more Shadow DOM related issues
* Updated Playwright and added Node 26 to test matrix
* Updated existing workflows, fuzzer, release signing, etc., added more tests
* Bumped several dependencies where possible

### 3.4.2 (2026-04-30)
* Fixed an issue with URI validation on attributes allowed via `ADD_ATTR` callback 
* Fixed an issue with source maps referring to non-existing files
* Updated existing workflows, fuzzer, release signing, etc., added more tests
* Bumped several dependencies where possible

### 3.4.1 (2026-04-21)
* Fixed an issue with on-handler stripping for HTML-spec-reserved custom element names (`font-face`, `color-profile`, `missing-glyph`, `font-face-src`, `font-face-uri`, `font-face-format`, `font-face-name`) under permissive `CUSTOM_ELEMENT_HANDLING`
* Fixed a case-sensitivity gap in the `annotation-xml` check that allowed mixed-case variants to bypass the basic-custom-element exclusion in XHTML mode
* Fixed `SANITIZE_NAMED_PROPS` repeatedly prefixing already-prefixed `id` and `name` values on subsequent sanitization
* Fixed the `IN_PLACE` root-node check to explicitly guard against non-string `nodeName` (DOM-clobbering robustness)
* Removed a duplicate `slot` entry from the default HTML attribute allow-list
* Strengthened the fast-check fuzz harness with explicit XSS invariants, an expanded seed-payload corpus, an additional idempotence property for `SANITIZE_NAMED_PROPS`, and a negative-control assertion ensuring the invariants actually fire
* Added regression and pinning tests covering the above fixes and two accepted-behavior contracts (`SAFE_FOR_TEMPLATES` greedy scrub, hook-added attribute handling)
* Extended CodeQL analysis to run on `3.x` and `2.x` maintenance branches

### 3.4.0 (2026-04-14)
**Most relevant changes:**
* Fixed a problem with `FORBID_TAGS` not winning over `ADD_TAGS` 
* Fixed several minor problems and typos regarding MathML attributes 
* Fixed `ADD_ATTR`/`ADD_TAGS` function leaking into subsequent array-based calls 
* Fixed a missing `SAFE_FOR_TEMPLATES` scrub in `RETURN_DOM` path 
* Fixed a prototype pollution via `CUSTOM_ELEMENT_HANDLING`
* Fixed an issue with `ADD_TAGS` function form bypassing `FORBID_TAGS`
* Fixed an issue with `ADD_ATTR` predicates skipping URI validation
* Fixed an issue with `USE_PROFILES` prototype pollution
* Fixed an issue leading to possible mXSS via Re-Contextualization and others
* Fixed an issue with closing tags leading to possible mXSS 
* Fixed a problem with the type dentition patcher after Node version bump 
* Fixed freezing BS runs by reducing the tested browsers array
* Bumped several dependencies where possible
* Added needed files for OpenSSF scorecard checks
**Published Advisories are here:**
https://github.com/cure53/DOMPurify/security/advisories?state=published

### 3.3.3 (2026-03-11)
* Fixed an engine requirement for Node 20 which caused hiccups 

### 3.3.2 (2026-03-05)
* Fixed a possible bypass caused by jsdom's faulty raw-text tag parsing, thanks multiple reporters
* Fixed a prototype pollution issue when working with custom elements
* Fixed a lenient config parsing in `_isValidAttribute`
* Bumped and removed several dependencies 
* Fixed the test suite after bumping dependencies 

### 3.3.1 (2025-12-08)
* Updated `ADD_FORBID_CONTENTS` setting to extend default list 
* Updated the ESM import syntax to be more correct 

### 3.3.0 (2025-10-13)
* Added the SVG `mask-type` attribute to default allow-list
* Added support for `ADD_ATTR` and `ADD_TAGS` to accept functions 
* Fixed an issue with the `slot` element being in both SVG and HTML allow-list

### 3.2.7 (2025-09-17)
* Added new attributes and elements to default allow-list 
* Added `tagName` parameter to custom element `attributeNameCheck`
* Added better check for animated `href` attributes
* Updated and improved the bundled types 
* Updated several tests to better align with new browser encoding behaviors
* Improved the handling of potentially risky content inside CDATA elements
* Improved the regular expression for raw-text elements to cover textareas

### 3.2.6 (2025-05-19)
* Fixed several typos and removed clutter from our documentation 
* Added `matrix:` as an allowed URI scheme
* Added better config hardening against prototype pollution
* Added better handling of attribute removal
* Added better configuration for aggressive mXSS scrubbing behavior
* Removed the script that caused the fake entry [CVE-2025-48050](https://security.snyk.io/vuln/SNYK-JS-DOMPURIFY-10176060)

### 3.2.5 (2025-04-03)
* Added a check to the mXSS detection regex to be more strict 
* Added ESM type imports in source, removes patch function 
* Added script to verify various TypeScript configurations 
* Added more modern browsers to the Karma launchers list
* Added Node 23.x to tested runtimes, removed Node 17.x
* Fixed the generation of source maps 
* Fixed an unexpected behavior with `ALLOWED_URI_REGEXP` using the 'g' flag 
* Fixed a few typos in the README file

### 3.2.4 (2025-01-30)
* Fixed a conditional and config dependent mXSS-style [bypass](https://nsysean.github.io/posts/dompurify-323-bypass/) reported by
* Added a new feature to allow specific hook removal 
* Added _purify.js_ and _purify.min.js_ to exports 
* Added better logic in case no window object is president
* Updated some dependencies called out by dependabot
* Updated license files etc to show the correct year

### 3.2.3 (2024-12-09)
* Fixed two conditional sanitizer bypasses discovered by and [](https://x.com/slonser_)
* Updated the attribute clobbering checks to prevent future bypasses

### 3.2.2 (2024-11-29)
* Fixed a possible bypass in case a rather specific config for custom elements is set
* Fixed several minor issues with the type definitions, thanks again 
* Fixed a minor issue with the types reference for trusted types 
* Fixed a minor problem with the template detection regex on some systems 

### 3.2.1 (2024-11-20)
* Fixed several minor issues with the type definitions
* Fixed an issue with non-minified dist files and order of imports 

### 3.2.0 (2024-11-11)
* Added type declarations  and others
* Fixed a minor issue with the handling of hooks 
