# Deprecations, removals and behaviour changes, PHP 8.2 -> 8.6

Checked 2026-11-30 against the php.net migration guides
(<https://www.php.net/manual/en/migration82.deprecated.php> ... `migration86.deprecated.php`, and the
`*.incompatible.php` / `*.other-changes.php` pages). Lines marked **[run 8.6.0]** show the exact message
PHP 8.6.0 printed in `cf-php:8.6`. "Compile-time" deprecations show up in `php -l`. Runtime ones only
show up when the line runs.

**Why this matters more than usual in CourseForge:** `api/index.php` logs E_DEPRECATED /
E_USER_DEPRECATED as `[CourseForge][deprecated] ...` and carries on, but turns **every other error,
including E_WARNING and E_NOTICE, into an `ErrorException`** -> HTTP 500. So a deprecation is noise in
the log, while a *new warning* (8.5 float-to-int casts, destructuring, 8.6 `hexdec()` notices...) is an
outage for that request. `api/mcp.php`, `cron.php` and `bs.php` set `log_errors=1, display_errors=0`
without a handler, so there a warning is only logged.

---

## Status in CourseForge (scan of 2026-11-30)

`php -l` of every file on 8.6.0 printed no compile-time deprecation. Autoloading all 134 classes on 8.1
and 8.6 printed nothing. The suite (464 tests) on 8.6 with `error_reporting=-1` printed no deprecation.
A grep for every pattern in this file found no hits in src/api/tools/tests/cron.php/bs.php: the
`curl_close()` calls are already gone, with `unset($ch)` and a comment in their place. The open findings
are the 8.5 float-to-int **warnings** in `Details.php` and `Settings.php` (see SKILL.md, audit status).

---

## PHP 8.2

| Deprecated | Replacement | When reported |
|---|---|---|
| Dynamic properties (creating an undeclared property) | declare it; `#[\AllowDynamicProperties]`; a `WeakMap` for data on foreign objects; `stdClass` is exempt. [run] `Creation of dynamic property Dyn::$undeclared is deprecated` | runtime |
| `"${var}"` and `"${expr}"` interpolation | `"$var"` / `"{$var}"`, `"{${expr}}"`. [run] `Using ${var} in strings is deprecated, use {$var} instead` | compile |
| Partially supported callables: `"self::m"`, `"parent::m"`, `"static::m"`, `["self","m"]`, `["parent","m"]`, `["static","m"]`, `["Foo","Bar::m"]`, `[new Foo,"Bar::m"]` | `self::m(...)` first-class callable, `[self::class, 'm']`, `[static::class, 'm']` | runtime (when used as callable) |
| `utf8_encode()`, `utf8_decode()` | `mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1')` (and back). [run] `Function utf8_encode() is deprecated since 8.2` | runtime |
| mbstring encodings `QPrint`, `Base64`, `Uuencode`, `HTML-ENTITIES` | `quoted_printable_encode()`, `base64_encode()`, `convert_uuencode()`, `htmlspecialchars()`/`mb_encode_numericentity()` | runtime |
| `SplFileInfo::_bad_state_ex()` | - | runtime |

Behaviour: `str_split('')` returns `[]` (8.2) [training].

## PHP 8.3

| Deprecated | Replacement |
|---|---|
| `++` on empty / non-numeric / non-alphanumeric strings; `--` on empty or non-numeric strings | `str_increment()` / `str_decrement()`. [run 8.6.0] `Decrement on empty string is deprecated as non-numeric` |
| `get_class()` / `get_parent_class()` without argument | `static::class`, `self::class`, `get_class($this)`, `parent::class` |
| `assert_options()`, `ASSERT_*` constants, `assert.*` INI (except `zend.assertions`) | `zend.assertions` + exceptions |
| `MT_RAND_PHP` | `Random\Randomizer` / default `mt_srand()`. [run] `Constant MT_RAND_PHP is deprecated since 8.3` |
| `ReflectionProperty::setValue()` with one argument | `setValue(null, $v)` for static properties |
| `SQLite3::enableExceptions(false)` | use exceptions |
| `mb_strimwidth()` with negative width; `NumberFormatter::TYPE_CURRENCY`; `U_MULTIPLE_DECIMAL_SEPERATORS`; `ldap_connect()` with host+port; `Phar::setStub()` with resource+length; static `FFI::cast/new/type`; `dba_fetch()` arg order; `ZipArchive::FL_RECOMPRESS` | see migration83 |

## PHP 8.4

| Deprecated | Replacement | When |
|---|---|---|
| **Implicitly nullable parameter** `T $x = null` | `?T $x = null` or `T\|null $x = null`. [run] `f(): Implicitly marking parameter $s as nullable is deprecated, the explicit nullable type must be used instead` | compile |
| `0 ** -n`, `pow(0, -n)` | `fpow()` for IEEE 754 results | runtime |
| A class named `_` | rename | compile |
| `trigger_error(..., E_USER_ERROR)` | throw an exception, or `exit()` | runtime |
| `E_STRICT` constant (the level itself is gone) | drop it from masks | runtime |
| `lcg_value()` | `(new Random\Randomizer())->getFloat()`. [run] `Function lcg_value() is deprecated since 8.4` | runtime |
| `CURLOPT_BINARYTRANSFER` | nothing, it did nothing since 5.5 | runtime |
| Session INI: `session.sid_length`, `session.sid_bits_per_character`, `session.use_only_cookies`, `session.use_trans_sid`, `session.trans_sid_tags`, `session.trans_sid_hosts`, `session.referer_check`, and the `SID` constant | stop setting them (32-char hex ids); cookies only | INI / runtime |
| `session_set_save_handler()` with > 2 arguments | pass a `SessionHandlerInterface` object | runtime |
| `stream_context_set_option()` with 2 args | `stream_context_set_options()` | runtime |
| Default `escape` of `fputcsv()`, `fgetcsv()`, `str_getcsv()`, `SplFileObject::*csv*` | pass `escape:` explicitly (`''` for RFC 4180) | runtime |
| `unserialize()` with uppercase `S` tag | - | runtime |
| `DatePeriod::__construct(string $iso)` | `DatePeriod::createFromISO8601String()` | runtime |
| `SUNFUNCS_RET_*` constants | - | runtime |
| `mysqli_ping()`, `mysqli_kill()`, `mysqli_refresh()`, `mysqli_store_result($mode)` | SQL `KILL` / `FLUSH` | runtime |
| `ReflectionMethod::__construct('A::b')` (one argument) | `ReflectionMethod::createFromMethodName('A::b')` | runtime |
| `SplFixedArray::__wakeup()` | `__serialize()` / `__unserialize()` | runtime |
| `xml_set_object()`; non-callable strings for `xml_set_*_handler()` | real callables | runtime |
| DOM: `DOM_PHP_ERR`, `DOMDocument::$actualEncoding`, `$config`, `DOMEntity::$actualEncoding/$encoding/$version` | - | runtime |
| Hash: invalid options; Intl: `IntlCalendar::set()` > 2 args, `IntlGregorianCalendar::__construct()` > 2 args; LDAP: `ldap_connect()` > 2 args, `ldap_exop()` > 4 args; pgsql 2-arg `pg_fetch_result()` etc.; `SoapServer::addFunction(int)`, `SOAP_FUNCTIONS_ALL`; `dba_key_split(null/false)` | see migration84 | runtime |

Behaviour/BC (8.4): `exit()`/`die()` are functions, so they are affected by `strict_types` and a bad type is a
TypeError. Comparison recursion throws `Error`. `round()` with an invalid mode throws ValueError.
DOM methods throw `DOMException` instead of returning false. PDO_MYSQL `ATTR_AUTOCOMMIT`,
`ATTR_EMULATE_PREPARES` and `MYSQL_ATTR_DIRECT_QUERY` are bool attributes. The bcrypt default cost is 12.
IMAP, OCI8, PDO_OCI and pspell moved out of core to PECL [training].

## PHP 8.5

Core:

| Deprecated | Replacement / note |
|---|---|
| Non-canonical casts `(boolean)`, `(integer)`, `(double)`, `(binary)` | `(bool)`, `(int)`, `(float)`, `(string)`. [run] `Non-canonical cast (integer) is deprecated, use the (int) cast instead` (compile) |
| Backtick operator `` `cmd` `` | `shell_exec()`. [run] `The backtick (\`) operator is deprecated, use shell_exec() instead` (compile) |
| `case X;` (semicolon) | `case X:`. [run] `Case statements followed by a semicolon (;) are deprecated, use a colon (:) instead` (compile) |
| `null` as an array offset, and `array_key_exists(null, ...)` | `''`. [run] `Using null as an array offset is deprecated, use an empty string instead` |
| Incrementing any non-numeric string (8.3 soft -> 8.5 hard) | `str_increment()`. [run] `Increment on non-numeric string is deprecated, use str_increment() instead` (also for `'a9'++`) |
| `__sleep()` / `__wakeup()` | **soft** deprecation: docs only, no E_DEPRECATED [run 8.6.0 printed nothing]. Use `__serialize()` / `__unserialize()` |
| `__debugInfo()` returning `null` | return `[]`. [run] `Returning null from DI::__debugInfo() is deprecated, return an empty array instead` |
| Output (echo) inside a user output handler | - |
| Constant redeclaration (was a warning) | - |
| Closure binding misuse (static closure + instance, unbinding `$this`, internal class scope ...) | - |
| INI `report_memleaks` | - |
| `register_argc_argv` deriving `$_SERVER['argv']` from the query string in non-CLI SAPIs | `register_argc_argv=0`; `$_GET` / `$_SERVER['QUERY_STRING']` |

Extensions:

| Deprecated | Replacement |
|---|---|
| `curl_close()`, `curl_share_close()` | nothing; handles are objects freed automatically (no effect since 8.0). [run] `Function curl_close() is deprecated since 8.5, as it has no effect since PHP 8.0`. Use `unset($ch)` or let it go out of scope |
| `finfo_close()`; the `context` param of `finfo_buffer()` | nothing (objects since 8.1) |
| `imagedestroy()` | nothing (`GdImage` objects since 8.0) |
| `xml_parser_free()` | nothing (`XMLParser` objects since 8.0) |
| `DATE_RFC7231`, `DateTimeInterface::RFC7231` | format explicitly with GMT. [run] `Constant DATE_RFC7231 is deprecated since 8.5` |
| `MHASH_*` constants | `hash()` |
| `intl.error_level` INI | `intl.use_exceptions` |
| `mysqli_execute()` | `mysqli_stmt_execute()` |
| `openssl_pkey_derive()` `key_length` param | - (it truncates keys) |
| PDO `uri:` DSN scheme | - |
| **Driver-specific PDO constants/methods on `PDO`**: `PDO::SQLITE_*`, `PDO::MYSQL_ATTR_*`, `PDO::PGSQL_*`, `PDO::sqliteCreateFunction()` ... | the `Pdo\Sqlite::DETERMINISTIC`, `Pdo\Sqlite::ATTR_OPEN_FLAGS`, `Pdo\Mysql::ATTR_INIT_COMMAND` ... constants and `Pdo\Sqlite::createFunction()` / `createAggregate()` / `createCollation()` (full table in migration85.deprecated) |
| `PDO::PGSQL_TRANSACTION_*` | - |
| `ReflectionX::setAccessible()` | delete the call (no effect since 8.1). [run] `Method ReflectionProperty::setAccessible() is deprecated since 8.5` |
| `ReflectionClass::getConstant()` for missing constants; `ReflectionProperty::getDefaultValue()` without a default | `hasConstant()` / `hasDefaultValue()` first |
| `spl_autoload_unregister('spl_autoload_call')` | loop over `spl_autoload_functions()` |
| `SplObjectStorage::contains()/attach()/detach()` | `offsetExists()/offsetSet()/offsetUnset()`. [run] `Method SplObjectStorage::attach() is deprecated since 8.5` |
| `ArrayObject` / `ArrayIterator` wrapping an object | use an array. [run] `Using an object as a backing array for ArrayObject is deprecated` |
| `socket_set_timeout()` | `stream_set_timeout()` |
| `readdir()`/`rewinddir()`/`closedir()` with `null` | pass the handle |
| `chr()` outside 0-255; `ord()` of a string that is not one byte | `chr($n % 256)`; `ord($s[0])`. [run] both print deprecations |
| `$http_response_header` | `http_get_last_response_headers()` |

BC / behaviour (8.5) - **these are warnings, so a 500 in `api/index.php`**:

- **Casting a float (or NAN/INF) that does not fit into an int now warns.** [run 8.6.0]
  `(int)1e20` -> `Warning: The float 1.0E+20 is not representable as an int, cast occurred`. A *numeric
  string* that overflows (`(int)"99999999999999999999"`, `(int)"1e20"`) still saturates to PHP_INT_MAX
  silently. Note `(int)9.2233720368547758E+18` (= `(float)PHP_INT_MAX`) also warns and yields
  PHP_INT_MIN, so clamp a float against `PHP_INT_MAX` *before* casting, and compare with `>=`.
- Destructuring a non-array (other than null) warns: `[$a] = 5;` -> `Cannot use int as array` [run].
- Writing a session whose `$_SESSION` has a key containing `|` warns instead of silently failing.
- `disable_classes` INI removed. `"array"`/`"callable"` are not allowed as `class_alias()` names. Traits
  are bound before the parent class. Errors during compilation/linking are delayed.
- `PDO::FETCH_GROUP/UNIQUE/CLASSTYPE/PROPS_LATE/SERIALIZE` changed **values** (never hard-code the
  numbers). `FETCH_CLASS` constructor args follow `call_user_func_array()` semantics (string keys =
  named args).
- PDO_SQLITE: `quote()` of a string with a NUL byte throws/warns; minimum SQLite 3.7.17.
- `SplFileObject::fwrite()` length default is `null`; `ArrayObject` rejects enums.
- printf without precision now means precision 0.

## PHP 8.6

Compile-time (all reproduced with `php -l` [run 8.6.0]):

| Deprecated | Replacement |
|---|---|
| `return` inside `finally` | move it out. [run] `Returning from a finally block is deprecated` |
| Returning a value from `__construct()`/`__destruct()`; `yield` in them | `return;`. [run] `Returning a value from a constructor is deprecated` |
| Class constant named `namespace` | rename. [run] `Declaring class constant called 'namespace' is deprecated` |
| `?array` return type on `__debugInfo()` | `array` |
| Function named `readonly`; `let`/`is` as class/function/constant/alias names; constant named `_` | rename (`_()` the gettext alias is fine) |

Runtime:

| Deprecated | Replacement |
|---|---|
| `is_integer()`, `is_long()`, `is_double()`, `doubleval()` | `is_int()`, `is_float()`, `floatval()`. [run] `Function is_integer() is deprecated since 8.6, use is_int() instead` |
| `spl_object_hash()` | `spl_object_id()` |
| `spl_classes()` | `ReflectionExtension::getClassNames()` |
| `strcoll()`, `SORT_LOCALE_STRING` | `Collator::compare()` / `Collator::sort()` (intl) |
| `metaphone()` | userland library |
| mbregex: `mb_ereg*()`, `mb_eregi*()`, `mb_split()`, `mb_regex_encoding()`, `mb_regex_set_options()`, `MB_ONIGURUMA_VERSION`, `mbstring.regex_*` INI | `preg_*()` with the `u` modifier. [run] `Function mb_ereg() is deprecated since 8.6, because the underlying library is no longer maintained` |
| An object passed where an array is expected: `array_walk()`, `array_walk_recursive()`, `http_build_query()` (also nested objects), `mb_convert_variables()`, `deflate_init()`/`inflate_init()` options, zlib/bzip2 filter params | `get_object_vars($obj)` first. [run] `http_build_query(): Passing an object ... is deprecated, call get_object_vars() first instead` |
| `define()` 3rd argument | omit it |
| `is_a()` / `is_subclass_of()` with a class-name string and `allow_string=false` | `class_exists()` first, then `allow_string: true` |
| More than 16 filters in one `php://filter` URL | `stream_filter_append()`, or set `filter.max_filter_count` |
| Custom session handlers without `create_sid()` + `validateId()` (warning for `SessionHandlerInterface` classes) | implement both (`session.use_strict_mode` is now on by default) |
| `ArrayIterator::getFlags/setFlags/asort/ksort/uasort/uksort/natsort/natcasesort/serialize/unserialize` | (the `ArrayObject` ones are not deprecated) |
| `SplFileObject::fgetcsv/fputcsv/setCsvControl/getCsvControl` | `fgetcsv()`/`fputcsv()` on a stream |
| `ReflectionProperty::setValue()/setRawValue()` with an object of another class; `ReflectionMethod::invoke()` with an object for a **static** method | pass `null` for static methods |
| `mysqli_get_charset()`, `mysqli_stmt_init()`, `mysqli_stmt::__construct()` without query | `mysqli_character_set_name()`, `mysqli_prepare()` |
| GMP shifts/`**` with a lossy float operand | ints |

BC / behaviour (8.6) that can matter here:

- `trim()`, `ltrim()`, `rtrim()` also strip form feed `\f` by default [run: `strlen(trim("\f a \f")) === 1`].
- `fclose()`, `file_put_contents()`, `copy()` return `false` when flushing/closing fails (they used to
  report success).
- **Session defaults**: `session.use_strict_mode=1`, `session.cookie_httponly=1`,
  `session.cookie_samesite=Lax` [run 8.6.0, no php.ini]. Also `session.upload_progress.enabled=0` (from
  the security fix, see support-and-security-2026.md).
- `??` and `empty()` no longer call `__get()` after `__isset()` has materialised the property.
- By-reference `foreach` may visit previously skipped elements after array compaction.
- `array_intersect()` converts values while scanning (warnings/`__toString` order can change).
- New ValueErrors: NUL bytes in `getenv()`/`putenv()`, `parse_str()`, `proc_open()` cwd, `setlocale()`,
  and every `file_exists()`/`is_file()`/`stat()`-family filename. Also out-of-range values in
  `number_format()` decimals, `sleep()`, `usleep()`, and invalid flags/modes in `array_filter()`,
  `array_change_key_case()`, `pathinfo()`, `scandir()`.
- `base_convert()`, `bindec()`, `hexdec()`, `octdec()` raise an **E_NOTICE** when precision is lost [run:
  `Input number is larger than PHP_INT_MAX, precision has been lost in conversion`]. That is a 500
  under CourseForge's API handler.
- `unpack('s<value', ...)` returns key `value` (was `<value`); `"C>name"` throws ValueError.
- cURL: a `CURLOPT_READFUNCTION` callback returning an int other than 0 / `CURL_READFUNC_ABORT` /
  `CURL_READFUNC_PAUSE` throws ValueError.
- Zip: `ZipArchive::extractTo()` throws TypeError for non-string `files` entries; (un)serializing a
  `ZipArchive` throws.
- `preg_grep()` returns `false` (not a partial array) on PCRE errors.
- Hard OOM calls `abort()` -> exit code 134, possibly a core dump.
- JSON error messages include the error location.
- Fileinfo detects TrueType as `font/ttf`.

## Older deprecations still worth grepping for (8.1, for code that was written for 7.x)

Passing `null` to non-nullable internal parameters; `FILTER_SANITIZE_STRING`/`FILTER_SANITIZE_STRIPPED`;
`strftime()`/`gmstrftime()` (use `IntlDateFormatter` or `date()`); `date_sunrise()`/`date_sunset()`;
`mhash*()`; `Serializable` without `__serialize()`; return types missing on overrides of internal methods
(add the type, or `#[\ReturnTypeWillChange]`); `$GLOBALS` write restrictions; `key()`/`current()` on
objects. [training - 8.1 is not re-read today]

## Grep recipe used for the audit

```sh
F="src api tools tests cron.php bs.php"
grep -rnE "\b(curl_close|curl_share_close|finfo_close|xml_parser_free|imagedestroy)\s*\(" $F
grep -rnEi "\((boolean|integer|double|binary|real)\)" $F
grep -rn '\${' --include=*.php $F
grep -rnE "setAccessible|__sleep|__wakeup|utf8_(en|de)code|strftime|mhash|FILTER_SANITIZE_STRING|SplObjectStorage|ArrayIterator|socket_set_timeout|http_response_header|DATE_RFC7231" $F
grep -rnE "\b(is_integer|is_long|is_double|doubleval|spl_object_hash|spl_classes|strcoll|metaphone|mb_ereg\w*|mb_split|array_walk|http_build_query)\s*\(" $F
grep -rnE "\b(str_getcsv|fgetcsv|fputcsv)\s*\(|E_STRICT|E_USER_ERROR|lcg_value|MT_RAND_PHP|get_(parent_)?class\(\s*\)" $F
grep -rnF -e '$argv' -e "['argv']" $F          # must be CLI-only (8.5 register_argc_argv)
grep -rnE "\(int\)\s*\\\$" src                   # then check each for float input (8.5 warning)
# compile-time deprecations: php -l every file on the newest PHP
find src api tools tests -name '*.php' -exec php -d error_reporting=-1 -l {} \; | grep -v '^No syntax'
```
