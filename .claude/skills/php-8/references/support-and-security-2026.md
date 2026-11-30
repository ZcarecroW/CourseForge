# PHP support timeline and the 2026 security advisories

State of **2026-11-30**. Marks used in this file:

- **[php.net]** read on php.net (supported-versions, eol, archive/2026, ChangeLog-8, releases JSON) on 2026-11-30
- **[GHSA]** read on the php-src GitHub security advisory page on 2026-11-30
- **[run 8.6.0]** / **[run 8.1.34]** checked by running code in the `cf-php:8.6` / `cf-php:8.1` Docker images
- **[3rd party]** press or vendor reports, not the PHP project
- **[unverified]** / **[training]** not re-read today; treat as a hint, not a fact

---

## 1. Support timeline per branch

Policy [php.net]: 2 years of active support from the first stable release, then 2 more
years of security-only fixes ("releases as needed - there may be several or none"), then end of life.
From 8.2 on the end dates fall on 31 December.

| Branch | First release | Active support until | Security support until | Latest release (as of 2026-11-30) | Status today |
|---|---|---|---|---|---|
| 8.1 | 25 Nov 2021 [training] | 25 Nov 2023 [training] | **31 Dec 2025** [php.net eol.php] | **8.1.34** [php.net eol.php] | **End of life.** No 2026 releases. The 21 Oct advisory links backported patches for 7.4/8.0/8.1 in source branches only; no fix for the 19 Nov issues is mentioned |
| 8.2 | 8 Dec 2022 | 31 Dec 2024 | **31 Dec 2026** | **8.2.36** (19 Nov 2026) | Security only, **EOL in one month** |
| 8.3 | 23 Nov 2023 | 31 Dec 2025 | 31 Dec 2027 | **8.3.37** (19 Nov 2026) | Security only |
| 8.4 | 21 Nov 2024 | 31 Dec 2026 | 31 Dec 2028 | **8.4.28** (19 Nov 2026) | Active |
| 8.5 | 20 Nov 2025 | 31 Dec 2027 | 31 Dec 2029 | **8.5.13** (19 Nov 2026) | Active |
| 8.6 | **19 Nov 2026** | 31 Dec 2028 | 31 Dec 2030 | **8.6.0** (19 Nov 2026) | Active, newest |

Sources: <https://www.php.net/supported-versions.php>, <https://www.php.net/eol.php>,
<https://www.php.net/releases/index.php?json&version=8&max=12> (lists 8.6.0, 8.5.13, 8.4.28, 8.3.37,
8.2.36 all dated 19 Nov 2026; 8.5.12/8.4.27/8.3.36/8.2.35 dated 21 Oct 2026).

Oddity: ChangeLog-8.php dates 8.5.12 as **22 Oct 2026**, while the releases JSON and the news
archive say 21 Oct 2026. Use 21 Oct (the announcement date).

### 2026 release calendar (security releases in bold) [php.net archive/2026]

| Date | Releases |
|---|---|
| 15 Jan | 8.3.30, 8.4.17, 8.5.2 |
| 12 Feb | 8.4.18, 8.5.3 |
| 12 Mar | 8.4.19, 8.5.4 |
| 9 Apr | 8.4.20, 8.5.5 |
| **7 May** | 8.2.31, 8.3.31, 8.4.21, 8.5.6 ("security release") |
| 4 Jun | 8.4.22, 8.5.7 |
| **2 Jul** | 8.2.32, 8.3.32, 8.4.23, 8.5.8; 8.6.0 Alpha 1 |
| **30 Jul** | 8.2.33, 8.3.33, 8.4.24, 8.5.9 |
| 27 Aug | 8.4.25, 8.5.10 |
| **24 Sep** | 8.2.34, 8.3.35, 8.4.26, 8.5.11 |
| 20 Oct | Pre-announcement: "Upcoming Critical PHP Security Release" |
| **21 Oct** | **8.2.35, 8.3.36, 8.4.27, 8.5.12** + 8.6.0 RC4 - PHP2Shell fixes |
| 23 Oct | Informational advisory: session upload progress (CVE-2026-115560) |
| 26 Oct | Windows rebuilds 8.5.12-1, 8.4.27-1, 8.3.36-1, 8.2.35-1 (Brotli CVE-2026-111497) |
| 18 Nov | Pre-announcement: "highest severity is CRITICAL", requiring "non-default configuration or uncommon setups" |
| **19 Nov** | **8.2.36, 8.3.37, 8.4.28, 8.5.13, 8.6.0 (GA)** |

---

## 2. Before October: nothing rated Critical

All nine pages of <https://github.com/php/php-src/security/advisories?state=published> were read.
No php-src advisory published in 2026 before 21 October is rated Critical. The High ones, by
publication date (each date is also a security release date above):

| Published | GHSA | Title (short) | Severity |
|---|---|---|---|
| 7 May | GHSA-85c2-q967-79q5 | SOAP Apache map use-after-free, RCE | High |
| 7 May | GHSA-4jhr-8w89-j733 | DoS via `DOMNode::C14N()` | High |
| 7 May | GHSA-w476-322c-wpvm | SQL injection in pdo_firebird via NUL bytes | High |
| 2 Jul | GHSA-mhmq-mmqj-2v39 | Failed TLS setup with a remote server -> remote DoS | High |
| 30 Jul | GHSA-7qpv-r5mr-78m4 | SQL injection in ext-pgsql via `E'...'` backslash breakout | High |
| 30 Jul | GHSA-x692-q9x7-8c3f | Out-of-bounds write in `bccomp()` | High |
| 24 Sep | GHSA-rgrp-mwpx-f6rm | SOAP unbounded recursion in `cleanup_xml_node()` | High |

24 Sep (8.5.11 etc.) also fixed Moderate issues worth knowing for an HTTP client app [php.net ChangeLog]:
GHSA-vvx9-73fr-5jjx / CVE-2026-91769 (TLS hostname verification fell back to CN after a SAN
mismatch), GHSA-xr7j-rvgx-xq5p / CVE-2026-91767 (wildcard-CN heap overflow), GHSA-fpwc-w8rq-cr92 /
CVE-2026-91766 (credential leak on cross-origin redirects in the **HTTP stream wrapper**),
GHSA-7875-c8px-7q5f / CVE-2026-93682, GHSA-62xp-839h-2637 / CVE-2026-91768 (FPM
`listen.allowed_clients` IPv6 ACL bypass). These concern PHP's own stream/OpenSSL layer
(`file_get_contents('https://...')`, `ssl://`), **not** ext/curl, which verifies certificates through
libcurl. CourseForge does all HTTP through cURL.

---

## 3. 21 October 2026 - "PHP2Shell": CVE-2026-109618 and CVE-2026-109619

**Fixed in 8.5.12, 8.4.27, 8.3.36, 8.2.35** (and 8.6.0 RC4, hence 8.6.0). PHP 8.1 and older get
nothing from the PHP project. Both CVSS v4.0 **9.2 Critical**
(`AV:N/AC:H/AT:P/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N`). [php.net, GHSA]

php.net advisory text (21 Oct): the risk covers "all PHP installations serving web requests,
including PHP-FPM, Apache with mod_php, php-cgi, FrankenPHP and LiteSpeed". It calls the risk
highest for mod_php, where "an unauthenticated request can trigger the attack before any application
code runs". It also says "there are no complete mitigations, updating is the only safe choice".

### CVE-2026-109618 - GHSA-w8hw-w9fx-j79w "RCE via OOM corruption" [GHSA]

- Cause: PHP aborts an out-of-memory request with `longjmp()`. Some request memory is reachable
  before it is fully initialised, and request shutdown then reads that invalid state.
- Triggers include multipart bodies with no usable declared length (they pass the first
  `post_max_size` check), parts with unlimited headers, and empty file controls (they don't count
  toward `max_file_uploads` but still build arrays). Nested field names multiply the effect.
- SAPIs: **mod_php is confirmed exploitable** with default limits, because it runs request shutdown
  even when startup fails. FPM exits the child on a startup failure, which limits exposure; no full FPM
  exploit was shown. FrankenPHP is "probably susceptible". LSAPI is likely affected, unvalidated.
- Fix: removes `longjmp()` for OOM. Instead there is a delayed "soft OOM" at the next VM safe point,
  plus an immediate "hard OOM" via `_exit()` at a higher threshold. In 8.6 a hard OOM calls
  `abort()`, so the exit code is 134 and a core dump may be written [php.net migration86.other-changes].
- [run 8.6.0] A plain OOM is still `Fatal error: Allowed memory size ... exhausted` (E_ERROR). Shutdown
  functions still run with `error_get_last()` type 1, the same as 8.1.34. On 8.5+ it now carries a
  stack trace (`fatal_error_backtraces`).
- Partial mitigations, in the advisory's words reduced: set `memory_limit=-1` **administratively**
  (`php_admin_value` in the pool or vhost) so no level can lower it again; keep `post_max_size`
  conservative (8M without uploads, 32M with) and `upload_max_filesize` below it. Enforce decoded
  body size, field count, part count, header count and nesting depth at the proxy. Block multipart
  if you don't use it. Use container/cgroup `memory.max`, **not** `RLIMIT_AS`/`RLIMIT_DATA` (those
  make `mmap()` fail and hit the vulnerable path).

### CVE-2026-109619 - GHSA-6wmf-4rv5-p3rp "RCE via stale global state" [GHSA]

- Cause: persistent workers keep global state (error, session, object, extension) that points into
  a finished request's freed heap. Fatal errors, OOM and timeouts skip the reset. A later request on
  the same worker that touches it **before request initialisation** gets a use-after-free.
- Confirmed "consumers": **INI diagnostics before request startup** (warnings/deprecations from
  invalid or deprecated INI values). `@`, `error_reporting` and `display_errors=0` do not help. The
  other is **session upload progress**, enabled by default and active without `session_start()`.
- Confirmed "producers": PHP 8.5 **`fatal_error_backtraces`** (the reset of backtrace state is missed),
  and OOM during input processing that leaves session-upload-progress state published.
- SAPIs: mod_php confirmed (`.htaccess` `php_value`/`php_flag` and `php_admin_*` apply before request
  startup). FPM is exposed when a frontend sends `PHP_VALUE`/`PHP_ADMIN_VALUE` params that trigger
  early diagnostics; pool settings and `.user.ini` do not give the same consumer. The
  session-upload path was validated against FPM. LSAPI is a candidate. FrankenPHP has no
  established early consumer, but the advisory does not call it immune.
- Mitigations: upgrade (the only reliable one). `session.upload_progress.enabled=0` + restart every
  worker; keep it off even after patching if unused. On 8.5: `fatal_error_backtraces=0` + restart.
  Remove invalid/deprecated per-request INI settings. Fix attacker-reachable fatal errors and timeouts.
  Optionally `pm.max_requests=1`. php.net adds: set these in `php.ini`, the FPM pool or server config -
  "Do not rely on `ini_set()` or FPM `.user.ini`".

### Exploitation status

php.net / GHSA facts: working exploits were demonstrated in testing (mod_php RCE via the
fatal-backtrace path; session-lifecycle RCE against mod_php and FPM). The advisories themselves do not
say whether exploitation was seen in the wild. php.net's pre-announcement reserved the right to
release early "should evidence of active exploitation appear".

**CISA (primary source, not php.net):** CISA added both CVEs to the Known Exploited
Vulnerabilities catalog on **26 Oct 2026** ("PHP Memory Corruption Vulnerability",
"PHP Stale Internal Request-State Vulnerability"). Source: CISA bulletin
<https://content.govdelivery.com/accounts/USDHSCISA/bulletins/4309083>. The bulletin names no due date.
Secondary reports say 29 Oct [3rd party, unverified].

[3rd party] reports, not checked against PHP project statements:
- The name "PHP2Shell" comes from **Wiz Research**, which reported the bugs (with Calif and OpenAI) on
  24 Aug 2026. Timeline per Recorded Future: leaked details reached VirusTotal 21 Oct 02:29 UTC;
  Patchstack reported exploitation incidents from hosting partners at 07:34 UTC, before the fix; PHP
  released at 13:52 UTC. <https://www.recordedfuture.com/blog/php2shell-vulnerability-exploitation>,
  <https://wiz.io/blog/php2shell-php-rce>
- BleepingComputer, 26 Oct 2026: honeypot evidence (Adel Karimi, Perplexity; confirmed by Marcus
  Hutchins, Expel) of **confirmed RCE against Apache mod_php on PHP 8.4.26**. Amazon Threat
  Intelligence saw targeting four days before the patch. Others (Cloudflare, watchTowr, Patchstack...)
  saw unsuccessful pre-disclosure attempts.
  <https://bleepingcomputer.com/news/security/php2shell-security-flaws-now-sucessfully-exploited-in-the-wild>
- Wiz telemetry reportedly shows a ~67% drop in exposed vulnerable machines since disclosure (search
  snippet only, page not read) [unverified].

---

## 4. 23 October - CVE-2026-115560 (informational, fixed 19 Nov)

php.net called it "an unlikely RCE vector" needing "an unusual combination of configuration and
application code". The trigger: `session.serialize_handler` set to `php_binary`/`php_serialize` in
config, switched to `php` with `ini_set()` before `session_start()`, while upload progress is on.
Interim advice: `session.upload_progress.enabled=0`. The full advisory came on 19 Nov as
GHSA-658j-r8rw-q6mx (below).

## 5. 26 October - Windows rebuilds for Brotli CVE-2026-111497

An out-of-bounds write in Brotli decompression, fixed in Brotli 1.2.1. php.net: "the vulnerable
decoder can be reached through the cURL extension when automatic HTTP response decompression is
enabled. This is disabled by default in cURL, but applications and HTTP client libraries can enable
it." Windows packages were rebuilt as 8.5.12-1, 8.4.27-1, 8.3.36-1, 8.2.35-1 (the `-1` is a dependency
rebuild; PHP itself is unchanged). On Linux the fix comes from the distro's libbrotli/libcurl, not
from PHP. Whether the 8.5.13 Windows build carries Brotli 1.2.1 is **[unverified]**; it shipped after
the rebuild, so it presumably does.

**CourseForge relevance:** `CURLOPT_ENCODING => ''` asks libcurl for *every* encoding it was built
with. [run 8.6.0] The Debian libcurl 8.14.1 in the image has BROTLI and ZSTD, so `''` means
gzip+deflate+br+zstd. See references/curl-openssl-session.md.

---

## 6. 19 November 2026 - 8.5.13 / 8.4.28 / 8.3.37 / 8.2.36 (and 8.6.0)

php.net's release notes give no CVE list; the CVEs are in ChangeLog-8.php and the GHSA pages.
"Affected" ranges in the advisories stop before 8.2.36 / 8.3.37 / 8.4.28 / 8.5.13. 8.6.0 (released the
same day) is not listed as affected.

| GHSA | CVE | Title | Sev. | Branches | Conditions / notes |
|---|---|---|---|---|---|
| GHSA-qc49-hpvq-g2w6 | CVE-2026-129289 | PHP-FPM request smuggling through an unread request body | **Critical** 9.2 | all | Needs a frontend that **reuses FastCGI connections** (nginx `fastcgi_keep_conn on`, Apache `mod_proxy_fcgi enablereuse=on`, some HAProxy setups) **and** an app that opens `php://input` without reading it to the end. A forged request can set `PHP_ADMIN_VALUE` -> `auto_prepend_file=php://input` -> RCE. Workarounds: disable backend keep-alive; read `php://input` fully; never expose FPM to untrusted networks. Code dates to 5.6.0. |
| GHSA-658j-r8rw-q6mx | CVE-2026-115560 | Session serializer mismatch -> RCE | **Critical** 9.2 | all | Upload progress on + writers using `php_binary`/`php_serialize` + a reader using `php` on the same session store + a gadget chain. **The fix turns upload progress off by default and rejects runtime session INI changes while it is on.** Explicit `On` in php.ini/pool/vhost overrides the new default. |
| GHSA-fm2m-fjf5-v3cp | CVE-2026-126714 | Partially overwritten session files -> RCE | **Critical** 9.2 | all | `files` save handler (the default), attacker-influenced session data (e.g. upload progress), an interrupted write (in ZTS builds: a hard memory-limit failure in another thread), a gadget chain. Workarounds: upload progress off, little untrusted data in sessions, or an atomic session backend. |
| GHSA-g3vh-838c-65v7 | CVE-2026-129481 | Use-after-free after interrupted session shutdown | **Critical** | all | (details not read) |
| GHSA-8mjj-2r7p-4hg2 | CVE-2026-129474 | UAF in magic-method backtraces -> RCE | **Critical** 9.2 | **8.5 only** | `fatal_error_backtraces=1` (8.5 default) + `zend.exception_ignore_args=0` + a reachable `__call`/`__callStatic` that hits a fatal error (OOM/timeout). `php.ini-production` sets `zend.exception_ignore_args=1`, which blocks it. `display_errors=0` does not help. |
| GHSA-2fjv-p558-g82m | CVE-2026-129182 | UAF via `last_fatal_error_backtrace` repopulated after shutdown | **Critical** 9.2 | **8.5 only** | Shutdown-time fatal during INI restore (per-path `max_memory_limit` override, or per-path `zlib.output_compression=0` with an `output_handler`) plus an early diagnostic in a later request (Apache per-dir config, or FPM `PHP_VALUE`). Workaround: `fatal_error_backtraces=0` administratively. RCE not demonstrated. |
| GHSA-gr4f-wgx5-jpfv | CVE-2026-129496 | Timezone cache use-after-free -> RCE | **Critical** | all? | (details not read) |
| GHSA-jm4m-qfqx-967m | CVE-2026-129291 | PHP-FPM epoll UAF -> local privilege escalation | High | | |
| GHSA-f6gg-rchx-xw8j | CVE-2026-128064 | Mixed-case `HTTPS`/`FTPS` URLs may travel in plaintext | High | | stream wrappers |
| GHSA-mmf9-xm3v-hg2x | CVE-2026-127960 | DoS through folded HTTP response headers | High | | stream wrappers |
| GHSA-68fq-fh7h-f8gr | CVE-2026-128090 | PHAR OpenSSL signature bypass via algorithm downgrade | High | | |
| GHSA-3mg3-cr28-46gc | CVE-2026-129292 | FPM status page XSS | Moderate | | |
| GHSA-5j3f-64r7-f564 | CVE-2026-129538 | php-cgi OOB read/write in PATH_INFO correction | Moderate | | |
| GHSA-mg3p-mxj9-g2mm | CVE-2026-129438 | Wrong RFC 3986 URI serialisation for oversized input | Moderate | 8.5 (URI ext) | also uriparser 1.0.3 (CVE-2026-48841) |
| GHSA-x8r7-mg3g-74hg | CVE-2026-129501 | Double free in DOM XML serialisation | Moderate | | |
| GHSA-4646-p932-gw34 | CVE-2026-129506 | SOAP UAF on DTD entity references | Moderate | | |
| GHSA-q23r-hr55-xmpg | CVE-2026-15353 | SOAP info disclosure, malformed array dimensions | Moderate | | |

Sources: <https://www.php.net/ChangeLog-8.php> (8.5.13 section),
<https://github.com/php/php-src/security/advisories?state=published> (pages 1-2), and the individual GHSA pages.

### Verified effect of the session fix (important for CourseForge)

[run 8.6.0], no php.ini: `session.upload_progress.enabled` defaults to `0` (8.1.34: `1`).

[run 8.6.0] with `-d session.upload_progress.enabled=1`, **every runtime change of a session
setting throws `Error: Session ini settings cannot be changed at runtime when
session.upload_progress.enabled is On`**. That covers `session_set_cookie_params()`,
`session_name('x')`, `session_cache_limiter()`, `ini_set('session.*', ...)` (`@` does not stop a
thrown Error) and `session_start([...options])`. A plain `session_start()` works. Reproduced (default `0`, and the
Error on `session_set_cookie_params()` with upload progress on) on the official images
8.2.36, 8.3.37 and 8.4.28. 8.5.13 was not run (no local image); GHSA-658j says every patched branch
does this.

---

## 7. Mitigation checklist for an installation (what to tell an administrator)

1. Run **8.5.13+ or 8.6.x** (or 8.4.28+ / 8.3.37+ / 8.2.36+ if they must stay on a branch; 8.2 ends
   31 Dec 2026). CourseForge's floor is 8.5.13.
2. In `php.ini` / the FPM pool / the vhost (not `.user.ini`, not `ini_set`):
   `session.upload_progress.enabled = 0`; on 8.5 also consider `fatal_error_backtraces = 0`;
   `zend.exception_ignore_args = 1` (php.ini-production already has it). Restart every worker.
3. No invalid or deprecated INI lines in `.htaccess` `php_value`, the pool, or frontend `PHP_VALUE`
   params. CourseForge's shipped `.htaccess` has no `php_value` lines on purpose.
4. FPM behind nginx/Apache: until patched, no backend connection reuse
   (`fastcgi_keep_conn off`, no `enablereuse=on`).
5. Container memory limits via cgroups, not `RLIMIT_AS`.
