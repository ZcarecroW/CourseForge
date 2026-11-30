# cURL, OpenSSL and sessions across PHP 8.1 -> 8.6

Checked 2026-11-30. Sources: php.net migration guides, <https://www.php.net/manual/en/curl.constants.php>,
php-src UPGRADING (PHP-8.4 branch), the GHSA pages. **[run 8.6.0]/[run 8.1.34]** = executed in
`cf-php`. Both images use Debian libcurl **8.14.1**. OpenSSL is **3.5.4** in the 8.1 image and
**3.5.9** in the 8.6 image.

---

## 1. cURL

### How CourseForge calls it

All outbound HTTP goes through ext/curl. There are no `http://` stream wrappers
(`file_get_contents('https://...')`). The call sites are `src/Support/Http.php`,
`src/Ai/Provider/OpenAiCompatibleProvider.php`, `src/Ai/Batch/Driver/AnthropicInlineBatch.php`,
`src/Update/GitHub.php`, `src/Update/Archive.php` and `src/Security/Hardening.php`. Common options:
`CURLOPT_PROTOCOLS`/`CURLOPT_REDIR_PROTOCOLS` limited to HTTP(S) (HTTPS for updates),
`SSL_VERIFYPEER=true`, `SSL_VERIFYHOST=2`, `NOSIGNAL`, bounded `MAXREDIRS`, and `WRITEFUNCTION`
streaming with a size limit. Handles are released with `unset($ch)` and the comment
"curl_close() is deprecated in 8.5".

### Changes by version

| Version | Change |
|---|---|
| 8.0 | Handles are `CurlHandle` / `CurlMultiHandle` / `CurlShareHandle` objects. `curl_close()` does nothing; check `curl_init() === false`, not `is_resource()` |
| 8.2 | `CURLOPT_XFERINFOFUNCTION` (libcurl 7.32), `curl_upkeep()` |
| 8.3 | `CURLOPT_PROTOCOLS_STR`, `CURLOPT_REDIR_PROTOCOLS_STR` (libcurl 7.85). libcurl deprecated the bitmask `CURLOPT_PROTOCOLS`/`REDIR_PROTOCOLS` in 7.85; PHP does not warn about that. [run] the `_STR` constants are undefined on 8.1.34 and defined on 8.6.0 |
| 8.4 | Requires **libcurl >= 7.61.0**. `CURLOPT_DEBUGFUNCTION`, `CURLOPT_PREREQFUNCTION`, `CURL_HTTP_VERSION_3`/`3ONLY`, `CURLOPT_SERVER_RESPONSE_TIMEOUT`, `curl_version()['feature_list']`, `CURLINFO_POSTTRANSFER_TIME_T`. **Deprecated** `CURLOPT_BINARYTRANSFER`. `curl_multi_select()` timeout validation |
| 8.5 | **Deprecated `curl_close()` and `curl_share_close()`** (message: "deprecated since 8.5, as it has no effect since PHP 8.0"). `CURLOPT_FOLLOWLOCATION` takes an int: `CURLFOLLOW_ALL` (= true), `CURLFOLLOW_OBEYCODE`, `CURLFOLLOW_FIRSTONLY` (libcurl 8.13). `curl_multi_get_handles()`. Persistent shares across requests: `curl_share_init_persistent()` -> `CurlSharePersistentHandle`. `CURLINFO_USED_PROXY`, `HTTPAUTH_USED`, `PROXYAUTH_USED`, `CONN_ID`, `QUEUE_TIME_T`, `CURLOPT_INFILESIZE_LARGE`, `CURLOPT_SSL_SIGNATURE_ALGORITHMS` |
| 8.6 | `CURLOPT_SEEKFUNCTION` (rewindable streamed upload bodies), `CURLINFO_SIZE_DELIVERED` / `"size_delivered"` (libcurl 8.20). A `CURLOPT_READFUNCTION` returning an invalid int throws ValueError |

### `CURLOPT_ENCODING => ''` (four call sites) and Brotli CVE-2026-111497

`''` means "every encoding this libcurl supports". [run 8.6.0] that includes **br** and **zstd**
(`CURL_VERSION_BROTLI`/`ZSTD` features set). php.net (26 Oct 2026) says the Brotli bug "can be reached
through the cURL extension when automatic HTTP response decompression is enabled". CourseForge enables
it in `src/Support/Http.php:52` (comment: "accept gzip/deflate"),
`src/Ai/Provider/OpenAiCompatibleProvider.php:529`, `src/Ai/Batch/Driver/AnthropicInlineBatch.php:424`
and `src/Update/GitHub.php:485`. The servers on the other end include **admin- or user-configured base
URLs** (OpenAI-compatible presets).

- Fix at the host: Windows PHP builds with Brotli 1.2.1 (the 8.5.12-1-style rebuilds; 8.5.13+
  presumably); on Linux a patched distro libbrotli.
- Hardening in code (works on 8.1 too): `CURLOPT_ENCODING => 'gzip, deflate'`. That is what the
  comment in Http.php already claims. `CURLOPT_ACCEPT_ENCODING` is the same constant on 8.1 [run].

### Using `_STR` protocols after 5.5

```php
// Only from the release after 5.5 (PHP >= 8.3 and libcurl >= 7.85; 8.5.13 builds have a newer libcurl in practice)
curl_setopt_array($ch, [
    CURLOPT_PROTOCOLS_STR       => 'http,https',
    CURLOPT_REDIR_PROTOCOLS_STR => 'https',
]);
```

In 5.5 keep the bitmask constants: `CURLOPT_PROTOCOLS_STR` is an *undefined constant* (an Error) on 8.1
and 8.2. A libcurl older than 7.85 would reject the option at runtime.

---

## 2. OpenSSL

| Version | Change |
|---|---|
| 8.4 | Requires **OpenSSL >= 1.1.1**. Curve25519/Curve448 keys (x25519, ed25519, x448, ed448) in `openssl_pkey_new()`, `openssl_sign()`/`verify()`. `openssl_csr_sign()` `serial_hex`. Argon2 password hashing via OpenSSL needs OpenSSL 3.2 + an NTS build |
| 8.5 | INI `openssl.libctx`. `openssl_public_encrypt()`/`openssl_private_decrypt()` `digest_algo` (OAEP). `openssl_sign()`/`verify()` `padding` (RSA-PSS). `openssl_cms_encrypt()` accepts cipher names (AES-GCM). **Deprecated** `openssl_pkey_derive()` `key_length` |
| 8.6 | Stream TLS: session resumption (`session_data`, `session_new_cb`, `session_cache`, ...), external PSK (`psk_client_cb`, `psk_server_cb`), TLS 1.3 early data (`early_data`, `max_early_data`, `early_data_cb`). `openssl_sign()`/`verify()` `salt_length` + `OPENSSL_RSA_PSS_SALTLEN_*`. `openssl_x509_parse()` adds `criticalExtensions`. `stream_socket_get_crypto_status()` |

2026 ext/openssl advisories (24 Sep: CN fallback after a SAN mismatch, CVE-2026-91769; wildcard-CN heap
overflow, CVE-2026-91767; 2 Jul: TLS setup DoS, AES-WRAP-PAD heap corruption) hit **PHP streams**
(`ssl://`, `https://` wrapper, `stream_socket_client`), not libcurl. CourseForge uses no PHP TLS
streams. `random_bytes()` / `random_int()` / `password_hash()` do not depend on ext/openssl.

---

## 3. Sessions

### How CourseForge uses them (src/Security/Session.php)

`Session::boot()` makes **runtime** session changes, in this order:
`session_set_cookie_params(['lifetime'=>0,'path'=>...,'httponly'=>true,'samesite'=>'Lax','secure'=>isHttps()])`,
then `@ini_set('session.use_strict_mode','1')`, then `session_name('courseforge')`, then `session_start()`.
It uses the default `files` handler and the `php` serializer, and never touches
`session.serialize_handler`. The API front controller wraps `Session::boot()` in try/catch and answers
500 "The server is not configured correctly" on any Throwable. MCP (`api/mcp.php`) uses bearer tokens.

### Changes by version

| Version | Change |
|---|---|
| 8.4 | **Deprecated INI**: `session.sid_length`, `session.sid_bits_per_character`, `session.use_only_cookies`, `session.use_trans_sid`, `session.trans_sid_tags`, `session.trans_sid_hosts`, `session.referer_check`; the `SID` constant; `session_set_save_handler()` with > 2 args. Warning for a non-positive `gc_divisor` / negative `gc_probability` |
| 8.5 | `"partitioned"` cookie key (`session_set_cookie_params()`, `session_get_cookie_params()`, `session_start()`, `setcookie()`). `\|` in a `$_SESSION` key warns on write. `session_start()` option validation (ValueError/TypeError) |
| 8.5.13 / 8.4.28 / 8.3.37 / 8.2.36 (security fix GHSA-658j) | `session.upload_progress.enabled` **default off**; **runtime session INI changes are rejected while upload progress is on** |
| 8.6 | Defaults: `session.use_strict_mode=1`, `session.cookie_httponly=1`, `session.cookie_samesite=Lax` [run 8.6.0]. Custom handlers must implement `create_sid()` + `validateId()` (deprecation; warning for `SessionHandlerInterface` classes). `SessionHandler::validateId()` added. `session_encode()` returns `""` for an empty session. NUL bytes in cookie path/domain/cache_limiter warn. Lazy-write + `updateTimestamp()` change |

### The upload-progress trap (verified 2026-11-30)

[run 8.6.0] with `session.upload_progress.enabled=1` set by the host (php.ini/pool/vhost), each of
these **throws `Error: Session ini settings cannot be changed at runtime when
session.upload_progress.enabled is On`**:

```
session_set_cookie_params([...])      -> Error
session_name('courseforge')           -> Error
session_cache_limiter('nocache')      -> Error
ini_set('session.use_strict_mode','1') -> Error   (the @ in front does not catch a thrown Error)
session_start(['cookie_httponly'=>1])  -> Error
session_start()                        -> works
```

With the default (`0`) all of them work [run 8.6.0]. The same `Error` for `session_set_cookie_params()`,
and the same default `0`, were reproduced on the official `php:8.2-cli` (8.2.36), `php:8.3-cli`
(8.3.37) and `php:8.4-cli` (8.4.28) images. 8.5.13 was not run (no local image), but GHSA-658j-r8rw-q6mx
says every patched branch behaves this way. The advisory also warns that an **explicit**
`session.upload_progress.enabled = On` in php.ini, an FPM pool, a vhost or a control panel overrides
the new default. On such a host `Session::boot()` throws at its first line, and the browser UI answers
500 on every request.

What to do in code (a design choice for the maintainers - pick one):

1. Detect it and say so: `filter_var(ini_get('session.upload_progress.enabled'), FILTER_VALIDATE_BOOLEAN)`
   -> a failed Diagnostics row with the fix ("set `session.upload_progress.enabled = 0` in php.ini or the
   FPM pool, then restart PHP"). That is also the official security mitigation for CVE-2026-109619 /
   CVE-2026-115560 / CVE-2026-126714.
2. In `Session::boot()`, skip every runtime session change when it is on (and catch `\Error` around
   them). The session then runs on the host's cookie settings: PHPSESSID, and on 8.5 *no* httponly or
   samesite by default. Weigh that against a hard failure with a clear message.

Admin advice is the same either way: upload progress off at server level (CourseForge never uses
upload progress).
