---
name: php-8
description: PHP 8.1 to 8.6 as of 2026-11-30, for CourseForge (self-hosted PHP, no Composer, SQLite via PDO, raw cURL). Covers the support timeline and latest patch of every branch (8.6.0, 8.5.13, 8.4.28, 8.3.37, 8.2.36; 8.1 end of life), the 2026 security situation (PHP2Shell CVE-2026-109618/-109619 of 21 Oct 2026, the critical fixes of 19 Nov 2026 incl. CVE-2026-129289 FPM request smuggling and CVE-2026-115560 sessions, CISA KEV, mitigations such as session.upload_progress.enabled=0 and fatal_error_backtraces=0), the CourseForge floor 8.5.13 (Diagnostics::PHP_FLOOR, Updater::assertRunsOnThisPhp), the parse-on-8.1 rule for release 5.5, how to raise the floor, and verified details of what is new, deprecated or changed in 8.2, 8.3, 8.4, 8.5 and 8.6. That includes readonly classes, DNF types, typed constants, #[\Override], json_validate, property hooks, asymmetric visibility, lazy objects, array_find, Pdo\Sqlite and PDO driver subclasses, the pipe operator, clone with, #[\NoDiscard], the URI extension, array_first/array_last, partial function application, readonly defaults, clamp, Time\Duration, the 8.6 session defaults, float-to-int cast warnings, curl_close deprecation and inTransaction on SQLite. Load it whenever writing or reviewing PHP in this project, raising the PHP floor, building the cf-php test images, touching Session/Db/Http/Updater/Diagnostics, or answering questions about PHP versions, deprecations, PHP_VERSION_ID, PHP 8.5, PHP 8.6, pipe operator, property hooks, Pdo\Sqlite or a PHP CVE.
---

# PHP 8.1 -> 8.6 for CourseForge - state of 2026-11-30

Your training data is older than PHP 8.6 and the 2026 PHP security releases. Trust this file over
memory. Re-verify with the URLs in "Re-verify" before you rely on anything that may have moved since
2026-11-30 (new patch releases, new advisories, EOL dates).

Marks: **[php.net]** official page read on 2026-11-30 · **[GHSA]** php-src security advisory ·
**[run 8.6.0]/[run 8.1.34]** executed in the project's `cf-php:8.6` / `cf-php:8.1` Docker images ·
**[3rd party]** press/vendor report · **[training]/[unverified]** not re-checked today.

Reference files (read the one you need):

| File | What is in it |
|---|---|
| `references/support-and-security-2026.md` | Branch timeline, 2026 release calendar, every 2026 advisory with CVE/GHSA, affected SAPIs, mitigations, exploitation status |
| `references/new-features.md` | 8.2 - 8.6 features with tested examples, and which syntax fails to compile on 8.1 |
| `references/deprecations.md` | Every deprecation 8.2 - 8.6 with replacement and exact 8.6 message, BC/behaviour changes, grep recipe |
| `references/pdo-sqlite.md` | PDO driver subclasses, inTransaction, SQLite versions/features, the WAL + BEGIN IMMEDIATE pattern |
| `references/curl-openssl-session.md` | cURL/OpenSSL/session changes, CURLOPT_ENCODING + Brotli, the upload-progress session trap |

---

## 1. Today at a glance

| Branch | Latest | Security support ends | Note |
|---|---|---|---|
| 8.6 | **8.6.0** (19 Nov 2026) | 31 Dec 2030 | newest; all fixes |
| 8.5 | **8.5.13** (19 Nov 2026) | 31 Dec 2029 | **CourseForge floor** |
| 8.4 | 8.4.28 (19 Nov 2026) | 31 Dec 2028 | active until 31 Dec 2026 |
| 8.3 | 8.3.37 (19 Nov 2026) | 31 Dec 2027 | security only |
| 8.2 | 8.2.36 (19 Nov 2026) | **31 Dec 2026** | EOL in a month |
| 8.1 | 8.1.34 | ended 31 Dec 2025 | EOL, no 2026 fixes |

[php.net supported-versions.php, eol.php, releases JSON]

- **21 Oct 2026 - "PHP2Shell"**: CVE-2026-109618 (OOM corruption) + CVE-2026-109619 (stale global
  state), CVSS v4 9.2 each. Unauthenticated RCE while the request is still being parsed, before any
  application code runs. Worst on mod_php; FPM, php-cgi, FrankenPHP and LiteSpeed are also named.
  Fixed in 8.5.12 / 8.4.27 / 8.3.36 / 8.2.35 (and 8.6.0). CISA added both to KEV on 26 Oct 2026.
  [php.net, GHSA, CISA bulletin]
- **19 Nov 2026**: 8.5.13 / 8.4.28 / 8.3.37 / 8.2.36 + 8.6.0. Seven Critical advisories, including
  CVE-2026-129289 (FPM request smuggling via an unread body + backend keep-alive), CVE-2026-115560
  (session serializer mismatch), CVE-2026-126714 (partially written session files), and two 8.5-only
  use-after-frees around `fatal_error_backtraces`. [php.net ChangeLog, GHSA]
- So the **patch level** matters, not the branch: 8.5.0 - 8.5.12 are as exposed as 8.1. Details and
  mitigations: `references/support-and-security-2026.md`.

`PHP_VERSION_ID` cheat-sheet: 8.1.0 = 80100 · 8.2.0 = 80200 · 8.3.0 = 80300 · 8.4.0 = 80400 ·
8.5.0 = 80500 · **8.5.13 = 80513** · 8.6.0 = 80600. Formula: major*10000 + minor*100 + patch.

---

## 2. CourseForge rules

### 2.1 The floor is 8.5.13, and here is where it lives

| Place | What it does |
|---|---|
| `src/Support/Diagnostics.php` `public const PHP_FLOOR = 80513;` + `PHP_FLOOR_LABEL = '8.5.13'` | The single source. `phpFloor()` reports a **failed check** below it (with a separate message below 80500 and an EOL remark below 80200). It never refuses to run: the attack happens before CourseForge is reached, and an admin who updated from 5.4 must still be able to read the failed check |
| `src/Update/Updater.php` `assertRunsOnThisPhp()` / `stagedPhpFloor()` | Before swapping files, reads `PHP_FLOOR` **as text** from the *staged* release's Diagnostics.php with the regex `/const\s+PHP_FLOOR\s*=\s*(\d{5,6})\s*;/` and refuses the update if `PHP_VERSION_ID` is lower. No readable floor -> no check (old releases) |
| `tests/php-floor.test.php` | Asserts 80513 / '8.5.13' and the staged-floor parsing |
| Docs | `README.md` (stack table), `docs.md` (requirements ~line 2178), `docs/pages/installation.md`, `introduction.md`, `security.md` (section "the PHP floor"), `troubleshooting.md`; `docs/dist/` is generated from `docs/pages` by `docs/build.mjs` |

**Keep `PHP_FLOOR` an untyped plain integer literal.** The regex above is a contract with *future*
updaters reading *this* file: `public const int PHP_FLOOR = 80600;` (an 8.3 typed constant) or
`80_600` (numeric separator) would not match, and the floor check would be **silently skipped**.

### 2.2 Release 5.5 must still compile on PHP 8.1

An installation updated from 5.4 on an old server has to boot and show the failed PHP check. 5.4's
updater has no floor check, but it does have the post-swap "deep check": it spawns the PHP CLI, rolls
back if the new code does not start, and is skipped if no CLI binary is found. Therefore in 5.5:

- **No syntax newer than 8.1.** Fails to compile on 8.1.34 [run]: readonly classes, DNF types,
  standalone `true`/`null`/`false` types, constants in traits, enum `->value` in constant
  expressions, typed class constants, `C::{$x}`, `new readonly class`, property hooks, asymmetric
  visibility, `new X()->m()`, the pipe operator, `clone($o, [...])`, the `(void)` cast,
  closures/FCC/casts in constant expressions, attributes on global constants, `final` promoted
  properties, partial application `f(?)`, readonly defaults.
- **Attributes are fine**: `#[\Override]`, `#[\SensitiveParameter]`, `#[\Deprecated]`, `#[\NoDiscard]`
  compile on 8.1 and are simply inert there [run].
- New functions/classes/constants (`array_find`, `json_validate`, `Pdo\Sqlite`, `Uri\...`,
  `CURLOPT_PROTOCOLS_STR`, `RoundingMode`...) compile on 8.1 but are fatal Errors when the line runs.
  Keep them out of 5.5, or guard them with `function_exists()`/`class_exists()`/`defined()`. Never put
  them on the boot or Diagnostics path.
- Check before every 5.5 commit:
  ```sh
  MSYS_NO_PATHCONV=1 docker run --rm -v "<project>:/app" -w /app cf-php:8.1 \
    sh -c 'for f in $(find src api tools tests -name "*.php") cron.php bs.php; do php -l "$f" | grep -v "^No syntax"; done'
  ```

### 2.3 After 5.5

The 5.5+ updater refuses a release whose `PHP_FLOOR` is above the running PHP, so from the next
release on, **everything from 8.2 - 8.5 may be used freely** (see `references/new-features.md`). 8.6-only
features (partial application, readonly defaults, `clamp()`, `Time\Duration`, `SortDirection`,
`Io\Poll`, the stream error API, `#[\Override]` on constants) need the floor at 8.6.0 first.

Caveats:
- The check compares the PHP **running the updater**. That is the web SAPI for a click or for
  `cron.php` (the HTTP scheduler), but the PHP CLI for `tools/cron.php` (crontab). On shared hosts the
  CLI can be a different version than the web SAPI. The post-swap deep check always uses the CLI
  binary.
- A manual upload of a newer release onto an old PHP still breaks with a parse error (blank 500).
  `troubleshooting.md` covers that case.

### 2.4 How errors surface here (decides what is dangerous)

`api/index.php` sets `error_reporting(E_ALL)` and a handler that **logs E_DEPRECATED /
E_USER_DEPRECATED** (`[CourseForge][deprecated] ...`) and **throws `ErrorException` for everything
else**, warnings and notices included -> HTTP 500. `api/mcp.php`, `cron.php`, `bs.php` set
`display_errors=0, log_errors=1` and install no handler.

Consequences:
- A new **deprecation** is log noise. Fix it, but it breaks nothing.
- A new **warning/notice** breaks the request. On 8.5+: `(int)` of a float outside the int range
  (`The float 1.0E+20 is not representable as an int, cast occurred`), `(int)NAN`, destructuring a
  non-array, writing a session key containing `|`. On 8.6: `hexdec()`/`bindec()`/`octdec()`/
  `base_convert()` precision-loss notices. Plus new ValueErrors for NUL bytes in path/env functions.
- Pattern for numeric input (JSON numbers arrive as floats; `1e20` is finite and `is_numeric`):
  ```php
  if (!is_numeric($value) || !is_finite((float)$value)) { /* 422 */ }
  $f = (float)$value;
  $n = (int)max((float)$min, min((float)$max, $f));   // clamp in float space, then cast
  // or reject: if ($f < $min || $f > $max) { /* 422 */ }  - and never (int) a float >= 2**63
  ```
  `Mcp\Args::isWhole()` already does this correctly (range check before the cast).

### 2.5 Sessions: the upload-progress trap (verified, can take the UI down)

The 19 Nov security fix makes PHP **throw** on any runtime session INI change while
`session.upload_progress.enabled` is on. [run 8.6.0] with it set to `1`: `session_set_cookie_params()`,
`session_name()`, `session_cache_limiter()`, `ini_set('session.*')` (even with `@`) and
`session_start([...])` all throw `Error: Session ini settings cannot be changed at runtime when
session.upload_progress.enabled is On`. The same Error, and the new default `0`, were reproduced on
8.2.36, 8.3.37 and 8.4.28 (official `php:8.x-cli` images). 8.5.13 was not run, but GHSA-658j covers
every patched branch. GHSA-658j also warns that an explicit `On` in php.ini/pool/vhost overrides the
new default. `Session::boot()` calls `session_set_cookie_params()`
first, so on such a host every browser API request answers 500. Detect it
(`filter_var(ini_get('session.upload_progress.enabled'), FILTER_VALIDATE_BOOLEAN)`), report it in
Diagnostics with the fix, and decide how `Session::boot()` degrades. Details:
`references/curl-openssl-session.md` section 3.

**Never infer "has the fix" from `PHP_VERSION_ID`.** Distributions backport it: GitHub Actions'
`setup-php` 8.1.34 (a packaged build, 21 Nov 2026) refuses exactly like 8.5.13, while php.net's
8.1.34 (`cf-php:8.1`) does not - same version number, opposite behaviour. Ask PHP instead:
rewriting one setting with the value it already has,
`ini_set('session.use_strict_mode', (string)ini_get('session.use_strict_mode'))`, throws the Error
on a fixed build and changes nothing either way [run 8.1.34, 8.5.13, 8.6.0]. With a session already
active PHP refuses for that reason instead, so read what `boot()` met. Both live in
`Session::refusesRuntimeSettings()`, which Diagnostics and `tests/b1-fixes.test.php` use (5.5.1 -
5.5.0's test predicted by version and failed on the CI's 8.1).

8.6 changed the session defaults to `use_strict_mode=1`, `cookie_httponly=1`, `cookie_samesite=Lax`.
CourseForge sets all three explicitly, so it is unaffected. Keep setting them: 8.5 still defaults to
the insecure values.

### 2.6 SQLite / PDO

WAL + `busy_timeout=15000` + `foreign_keys=ON`. Every write transaction is `exec('BEGIN IMMEDIATE')`,
never a bare/deferred BEGIN for writes. `Db::inTransaction()` keeps **its own flag**, because up to 8.3
`PDO::inTransaction()` is false after `exec('BEGIN IMMEDIATE')` [run: 8.1.34, 8.2.36, 8.3.37 false;
8.4.28, 8.6.0 true; the fix is php-src PR #14268]. After 5.5, `Pdo\Sqlite` + `ATTR_TRANSACTION_MODE =
TRANSACTION_MODE_IMMEDIATE` (8.5) makes `beginTransaction()` issue BEGIN IMMEDIATE. UPSERT
(`ON CONFLICT ... DO UPDATE`) is used, so the SQLite library must be >= 3.24.0. PHP links the
**system** libsqlite3; both images have 3.46.1. See `references/pdo-sqlite.md`.

### 2.7 HTTP

cURL only, no URL stream wrappers. No `curl_close()` (deprecated 8.5; use `unset($ch)`). Four call
sites use `CURLOPT_ENCODING => ''`, which enables **br/zstd** decoding on the Docker libcurl. Prefer
`'gzip, deflate'` (Brotli CVE-2026-111497 is reachable through cURL auto-decompression). Keep the
`CURLOPT_PROTOCOLS` bitmasks in 5.5; `CURLOPT_PROTOCOLS_STR` is PHP 8.3+.

### 2.8 `.user.ini` and `max_memory_limit` (8.5+)

`Support\Php` writes a managed block into `.user.ini` (CGI/FPM only, never `php_value` under mod_php -
good, because invalid/deprecated per-request INI lines are exactly the PHP2Shell "consumer"). Its
`memory_limit` floor is 256M. **8.5 added `max_memory_limit`** (PHP_INI_SYSTEM, default -1). Above that
cap, PHP clamps and warns at startup on every request [run 8.6.0: `Warning: Failed to set memory_limit to
268435456 bytes. Setting to max_memory_limit instead (currently: 134217728 bytes) in Unknown on line 0`].
`Php::inspect()` does not read `max_memory_limit`, so such a row stays "unsatisfied" forever. Cap the
target at `max_memory_limit` when it is not -1.

### 2.9 Raising the floor next time - checklist

1. Confirm the target on php.net: newest patch of each branch (releases JSON), advisories (archive
   page + GHSA), EOL dates. Pick the first patch release that carries every fix you require.
2. `src/Support/Diagnostics.php`: `PHP_FLOOR` (untyped int literal!), `PHP_FLOOR_LABEL`, the
   `phpFloor()` docblock and hint text, and the hard-coded branch boundary (`PHP_VERSION_ID < 80500`)
   and EOL boundary (`< 80200`).
3. `tests/php-floor.test.php`: the expected numbers. Add a staged-release case if the format changes.
4. Docs: README.md, docs.md, docs/pages/{installation,introduction,security,troubleshooting}.md, then
   rebuild docs/dist with `node docs/build.mjs` (`node docs/publish.mjs` builds and pushes gh-pages).
5. **CI**: `.github/workflows/docs.yml` runs `tools/docs-data.php`, which loads `src/`, on whatever
   `php` the runner has (`command -v php || apt-get install php-cli`). On an Ubuntu runner that is the
   distro PHP, likely older than the floor [unverified which version]. Before `src/` uses 8.4/8.5
   syntax, make the workflow install PHP >= the floor, or the docs build breaks.
6. Do not touch the `stagedPhpFloor()` regex contract. Older updaters will read the new file.
7. Build a Docker image for the new floor and for the newest release, and run the suite on both
   with `-d error_reporting=-1`. `php -l` everything on the newest one and look for compile-time
   deprecations.
8. Update this skill: the tables, the audit status and the sources date.

### 2.10 Tests and Docker images

```sh
# the suite (Git Bash on Windows; MSYS_NO_PATHCONV stops path mangling)
MSYS_NO_PATHCONV=1 docker run --rm -v "<project>:/app" -w /app cf-php:8.6 \
  php -d memory_limit=2G -d error_reporting=-1 tests/run.php            # add a word to filter files
# lint every file (repeat with cf-php:8.1 for the 5.5 rule)
MSYS_NO_PATHCONV=1 docker run --rm -v "<project>:/app" -w /app cf-php:8.6 \
  sh -c 'for f in $(find src api tools tests -name "*.php") cron.php bs.php; do php -d error_reporting=-1 -l "$f" | grep -v "^No syntax"; done'
```

Images on this machine (2026-11-30): `cf-php:8.6` (PHP 8.6.0, reports ZTS) and `cf-php:8.1` (8.1.34),
plus the plain official `php:8.2-cli` (8.2.36), `php:8.3-cli` (8.3.37), `php:8.4-cli` (8.4.28) and
`php:cli` (8.6.0). The plain ones have **no mbstring/zip**, so they are fine for probes but not for the
suite. There is no `cf-php:8.5` / `php:8.5-cli` yet. The cf images were built like this (recipe from
`docker image history`):

```dockerfile
# Dockerfile (e.g. in the scratchpad, not in the repo)
ARG PHP=8.5
FROM php:${PHP}-cli
RUN apt-get update -qq \
 && apt-get install -y -qq libonig-dev libzip-dev >/dev/null \
 && docker-php-ext-install -j4 mbstring zip >/dev/null \
 && rm -rf /var/lib/apt/lists/*
```
```sh
docker build --build-arg PHP=8.5 -t cf-php:8.5 .     # php:8.5-cli = newest 8.5.x
docker build --build-arg PHP=8.5.13 -t cf-php:8.5.13 . # exact-patch tags exist on Docker Hub [training] - tests the floor itself
```

The official images ship curl, pdo_sqlite, sqlite3, sodium, openssl, json and session. mbstring and zip
are the only additions; intl and bcmath are not installed. There is **no php.ini** in these images, so
`ini_get()` shows built-in defaults (e.g. 8.6.0: `session.upload_progress.enabled=0`,
`fatal_error_backtraces=1`, `zend.exception_ignore_args=0`, `max_memory_limit=-1`,
`opcache.jit=disable`). To test like a host, add
`-d session.upload_progress.enabled=1`, `-d max_memory_limit=128M`, or similar.

---

## 3. Writing PHP in this project

- `declare(strict_types=1);` everywhere. PSR-4-ish autoloader for `CourseForge\` in
  `src/bootstrap.php`. No Composer, no polyfills: guard anything newer than the floor.
- No dynamic properties (the scan found none). Declare everything; promoted properties are fine.
- Explicit nullable types: `?Foo $x = null`, never `Foo $x = null` (deprecated 8.4).
- Use canonical casts `(int) (float) (bool) (string)`, never `(integer) (double) (boolean) (binary)`.
- No backticks for shell; no `case X;`; no `${var}` in strings; no `null` array keys
  (`$a[$k ?? '']`); no `++` on non-numeric strings (`str_increment()`).
- Reflection: `new ReflectionMethod($obj, 'name')` (2 args), no `setAccessible()`, `invoke(null, ...)`
  for static methods.
- `__serialize()`/`__unserialize()` instead of `__sleep()`/`__wakeup()` (soft-deprecated in 8.5).
- Any int cast of external numbers: range-check in float space first (2.4).
- Sessions: never change `session.serialize_handler`; never use upload progress.
- From the release after 5.5, prefer: `readonly` classes for value objects, `#[\Override]`, typed
  constants, `array_find`/`array_any`/`array_all`, `array_first`/`array_last`, `json_validate()` before
  decoding untrusted large bodies, `mb_trim()`, the pipe operator for short pure chains, `clone($o, [...])`
  for withers, `Uri\WhatWg\Url::parse()` for URL validation (instead of `parse_url()`), and
  `Pdo\Sqlite::ATTR_TRANSACTION_MODE`.
- Avoid in shared/library code even when allowed: `#[\NoDiscard]` on functions whose callers may
  legitimately ignore the result (it emits a warning -> 500 here); lazy objects (surprising in a
  request-scoped app).

---

## 4. Deprecations - the short list (full list: references/deprecations.md)

| Since | Deprecated | Use instead |
|---|---|---|
| 8.2 | dynamic properties; `"${x}"`; `utf8_encode/decode`; `"self::m"` callables | declare; `"{$x}"`; `mb_convert_encoding`; `self::m(...)` |
| 8.3 | `++`/`--` on odd strings; `get_class()` w/o arg; `assert_options()`; `MT_RAND_PHP` | `str_increment()`; `static::class` |
| 8.4 | implicit nullable params; `E_STRICT`; `trigger_error(E_USER_ERROR)`; `lcg_value()`; CSV funcs without `escape`; session `sid_length`/`sid_bits_per_character`/`use_only_cookies`/`use_trans_sid`/`SID`; `CURLOPT_BINARYTRANSFER` | `?T`; exceptions; `Randomizer::getFloat()`; `escape: ''` |
| 8.5 | `curl_close`, `curl_share_close`, `finfo_close`, `xml_parser_free`, `imagedestroy`; `(integer)` etc.; backticks; `case X;`; `null` offsets; `setAccessible()`; `__sleep/__wakeup` (soft); `PDO::SQLITE_*` + `sqliteCreate*`; `$http_response_header`; `DATE_RFC7231`; `SplObjectStorage::attach/detach/contains`; `chr()` > 255, `ord()` of multi-byte | nothing/`unset()`; canonical casts; `shell_exec()`; `:`; `''`; delete; `__serialize`; `Pdo\Sqlite::*`; `http_get_last_response_headers()` |
| 8.6 | `return` in `finally`; value returned from ctor; `is_integer/is_long/is_double/doubleval`; `spl_object_hash`; `strcoll`/`SORT_LOCALE_STRING`; mbregex (`mb_ereg*`, `mb_split`); objects to `array_walk`/`http_build_query`; `define()` 3rd arg; `metaphone()`; session handlers without `validateId()`/`create_sid()` | move it; `is_int/is_float/floatval`; `spl_object_id`; `Collator`; `preg_* /u`; `get_object_vars()` |

---

## 5. Audit status (scan of 2026-11-30)

Method: `php -l` on 8.1.34 and 8.6.0 for every file (no errors, no compile-time deprecations); all
134 src classes autoloaded on both (nothing printed); the full suite on 8.6.0 with
`error_reporting=-1` (464 passed, no deprecations); the grep recipe in `references/deprecations.md`
(no hits); a reflection scan for undeclared `$this->x =` assignments (none).

Open findings at that date (may have been fixed since - re-check):

| Where | Issue | Fix |
|---|---|---|
| `src/Domain/Details.php:251` (`patch()`), same pattern `:173` (`normalise()`) | `(int)$value` on a finite float outside the int range (JSON `1e20`) -> 8.5+ E_WARNING -> `ErrorException` -> **500** instead of a clamp [run 8.6.0; 8.1 clamps silently] | clamp in float space: `(int)max((float)$spec['min'], min((float)$spec['max'], (float)$value))` |
| `src/Support/Settings.php:553` (`coerceInt()`) | same: `$n = (int)$value` before the range check -> 500 instead of 422 on 8.5+ [run] | compare `(float)$value` with min/max first, then cast |
| `src/Mcp/Handlers/DetailTools.php:747` | same cast after `is_numeric()`; MCP has no throwing handler, so only a logged warning, and the garbage int is then refused | range-check as float first |
| `src/Security/Session.php:28-39` | throws on hosts with `session.upload_progress.enabled=On` explicitly (patched PHP) -> UI 500 | see 2.5 |
| `src/Support/Http.php:52`, `Ai/Provider/OpenAiCompatibleProvider.php:529`, `Ai/Batch/Driver/AnthropicInlineBatch.php:424`, `Update/GitHub.php:485` | `CURLOPT_ENCODING => ''` enables Brotli/zstd decoding (CVE-2026-111497 exposure on unpatched libs) | `'gzip, deflate'` |
| `src/Support/Php.php` (`inspect()`/`wanted()`) | ignores 8.5 `max_memory_limit` -> per-request startup warning + permanently unsatisfied row | cap the memory target at `max_memory_limit` |
| `src/Support/Diagnostics.php` | no row for SQLite library version (UPSERT needs >= 3.24.0) and none for `session.upload_progress.enabled` | add report-only rows |
| `.github/workflows/docs.yml` | builds with the runner's distro `php` (loads `src/` via `tools/docs-data.php`) | pin a PHP >= floor before `src/` uses 8.2+ syntax |
| `src/Support/Request.php:52` | reads at most 16 MB + 1 of `php://input`; an oversized chunked body (no Content-Length) is left partly unread, which was the CVE-2026-129289 precondition on unpatched FPM with backend keep-alive | covered by the floor; optional: reject without opening the stream, or drain |

---

## 6. Re-verify next time (exact places)

1. Versions: <https://www.php.net/releases/index.php?json&version=8&max=12> (machine-readable latest
   releases), <https://www.php.net/supported-versions.php>, <https://www.php.net/eol.php>.
2. Security: <https://www.php.net/archive/2026.php> (or the current year), the `ChangeLog-8.php`
   section of the newest patch (<https://www.php.net/ChangeLog-8.php>; lines with GHSA/CVE),
   <https://github.com/php/php-src/security/advisories?state=published> (open each Critical one for
   SAPIs/conditions), the CISA KEV catalog <https://www.cisa.gov/known-exploited-vulnerabilities-catalog>.
3. Language: <https://www.php.net/manual/en/migration86.php> and its sub-pages
   (`migration86.new-features.php`, `.deprecated.php`, `.incompatible.php`, `.other-changes.php`,
   `.new-functions.php`; the same pattern for 85/84/83/82). For 8.7/9.0: `migration87.php` once it
   exists, <https://wiki.php.net/rfc>, php-src `UPGRADING`/`NEWS` on the branch
   (<https://raw.githubusercontent.com/php/php-src/PHP-8.6/UPGRADING>, `.../PHP-8.6/NEWS`).
4. Constants per version: <https://www.php.net/manual/en/curl.constants.php> ("Available as of PHP x").
5. SQLite: <https://www.sqlite.org/changes.html>.
6. Ground truth beats prose: run it. Build the image (2.10), then e.g.
   `docker run --rm cf-php:8.6 php -r 'var_dump(PHP_VERSION, ini_get("session.upload_progress.enabled"), function_exists("array_first"));'`
   and `php -d error_reporting=-1 -l probe.php` for compile-time deprecations.
7. Never put a CVE, date or version in code or docs that you have not read on php.net/GHSA. Mark
   third-party claims as such.

---

## 7. Sources (all checked 2026-11-30)

- php.net supported versions - <https://www.php.net/supported-versions.php>
- php.net unsupported branches - <https://www.php.net/eol.php>
- php.net releases JSON - <https://www.php.net/releases/index.php?json&version=8&max=12>
- php.net news archive 2026 (advisories of 20/21/23/26 Oct, 18/19 Nov) - <https://www.php.net/archive/2026.php>
- php.net ChangeLog 8 (8.5.10 - 8.6.0) - <https://www.php.net/ChangeLog-8.php>
- PHP 8.6 release page - <https://www.php.net/releases/8.6/en.php>
- Migration 8.6 - <https://www.php.net/manual/en/migration86.php> (+ `.new-features`, `.deprecated`, `.incompatible`, `.other-changes`, `.new-functions`)
- Migration 8.5 - <https://www.php.net/manual/en/migration85.new-features.php>, `migration85.deprecated.php`, `migration85.incompatible.php`, `migration85.other-changes.php`, `migration85.new-functions.php`
- Migration 8.4 - <https://www.php.net/manual/en/migration84.new-features.php>, `migration84.deprecated.php`, `migration84.incompatible.php`
- Migration 8.3 / 8.2 deprecations - <https://www.php.net/manual/en/migration83.deprecated.php>, <https://www.php.net/manual/en/migration82.deprecated.php>
- cURL constants - <https://www.php.net/manual/en/curl.constants.php>
- php-src UPGRADING 8.4 (library minimums, bcrypt cost) - <https://raw.githubusercontent.com/php/php-src/PHP-8.4/UPGRADING>
- php-src UPGRADING / NEWS 8.5 - <https://raw.githubusercontent.com/php/php-src/PHP-8.5/UPGRADING>, <https://raw.githubusercontent.com/php/php-src/PHP-8.5/NEWS>
- GHSA-w8hw-w9fx-j79w (CVE-2026-109618) - <https://github.com/php/php-src/security/advisories/GHSA-w8hw-w9fx-j79w>
- GHSA-6wmf-4rv5-p3rp (CVE-2026-109619) - <https://github.com/php/php-src/security/advisories/GHSA-6wmf-4rv5-p3rp>
- GHSA-qc49-hpvq-g2w6 (CVE-2026-129289) - <https://github.com/php/php-src/security/advisories/GHSA-qc49-hpvq-g2w6>
- GHSA-658j-r8rw-q6mx (CVE-2026-115560) - <https://github.com/php/php-src/security/advisories/GHSA-658j-r8rw-q6mx>
- GHSA-fm2m-fjf5-v3cp (CVE-2026-126714) - <https://github.com/php/php-src/security/advisories/GHSA-fm2m-fjf5-v3cp>
- GHSA-2fjv-p558-g82m (CVE-2026-129182) - <https://github.com/php/php-src/security/advisories/GHSA-2fjv-p558-g82m>
- GHSA-8mjj-2r7p-4hg2 (CVE-2026-129474) - <https://github.com/php/php-src/security/advisories/GHSA-8mjj-2r7p-4hg2>
- php-src advisory list, pages 1-9 - <https://github.com/php/php-src/security/advisories?state=published>
- php-src PR #14268 (SQLite inTransaction) - <https://github.com/php/php-src/pull/14268>
- SQLite release history - <https://www.sqlite.org/changes.html>
- CISA KEV bulletin, 26 Oct 2026 - <https://content.govdelivery.com/accounts/USDHSCISA/bulletins/4309083>
- [3rd party] Recorded Future on PHP2Shell - <https://www.recordedfuture.com/blog/php2shell-vulnerability-exploitation>
- [3rd party] BleepingComputer, 26 Oct 2026 - <https://bleepingcomputer.com/news/security/php2shell-security-flaws-now-sucessfully-exploited-in-the-wild>
- [3rd party] Wiz Research - <https://wiz.io/blog/php2shell-php-rce> (not read in full)
- Empirical checks: `cf-php:8.6` (PHP 8.6.0, built 24 Nov 2026) and `cf-php:8.1` (PHP 8.1.34), 2026-11-30.
