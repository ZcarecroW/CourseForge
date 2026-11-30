# What is new in PHP 8.2, 8.3, 8.4, 8.5 and 8.6

Checked 2026-11-30. Every code block below was linted (`php -l`) on PHP 8.6.0, and every feature
marked **[run 8.6.0]** was executed in `cf-php:8.6` with the shown result. The "8.1?" column of the
tables says what `php -l` on PHP 8.1.34 does with the syntax: **parse/compile error** means the file
cannot even be loaded on 8.1, so it is forbidden in CourseForge 5.5 (see SKILL.md, "parse on 8.1").
New *functions/classes/constants* always parse on 8.1 but fail at runtime ("Call to undefined
function", "Class not found", "Undefined constant") when the line runs.

Official lists: <https://www.php.net/manual/en/migration82.new-features.php> ... `migration86.new-features.php`,
plus the release pages <https://www.php.net/releases/8.5/en.php>, <https://www.php.net/releases/8.6/en.php>.

---

## PHP 8.2 (8 Dec 2022)

| Feature | Example | 8.1? |
|---|---|---|
| Readonly classes | `readonly class Point { public function __construct(public int $x) {} }` | parse error |
| DNF types | `function f((A&B)\|null $v) {}` | parse error |
| `null`, `false`, `true` as standalone types | `function f(): true {}` | compile error |
| Constants in traits | `trait T { public const X = 1; }` | compile error |
| Enum `->value`/`->name` in constant expressions | `const V = self::A->value;` | compile error |
| `#[\SensitiveParameter]` | `function login(#[\SensitiveParameter] string $pw) {}` | parses (attribute is inert on 8.1) |
| `#[\AllowDynamicProperties]` | opt-out from the 8.2 dynamic-property deprecation | parses |
| Random extension | `Random\Randomizer`, engines `Random\Engine\Secure`, `Mt19937`, `PcgOneseq128XslRr64`, `Xoshiro256StarStar` | runtime only |
| New functions | `ini_parse_quantity()`, `memory_reset_peak_usage()`, `curl_upkeep()`, `mysqli_execute_query()`, `openssl_cipher_key_length()`, `libxml_get_external_entity_loader()` | runtime only |
| cURL | `CURLOPT_XFERINFOFUNCTION` (PHP 8.2, libcurl 7.32) | runtime only |

```php
<?php
readonly class Money
{
    public function __construct(public int $amount, public string $currency) {}
}

interface HasId {}
interface HasName {}
function label((HasId&HasName)|null $thing): string { return $thing === null ? '-' : 'ok'; }

enum Status: string
{
    case Open = 'open';
    const DEFAULT_VALUE = self::Open->value; // 8.2: enum property in a constant expression
}

$r = new Random\Randomizer();           // engine defaults to Random\Engine\Secure
$token = bin2hex($r->getBytes(16));
```

## PHP 8.3 (23 Nov 2023)

| Feature | Example | 8.1? |
|---|---|---|
| Typed class constants | `const string NAME = 'x';` | parse error |
| Dynamic class-constant / enum-case fetch | `C::{$name}`, `Suit::{$case}` | parse error |
| `#[\Override]` | compile error if no parent method matches | parses (inert) |
| Readonly properties re-initialisable inside `__clone()` | deep clone of readonly objects | behaviour |
| Anonymous readonly classes | `new readonly class { ... }` | parse error |
| `json_validate()` | `json_validate('{"a":1}') === true` [run 8.6.0] | runtime only |
| `mb_str_pad()` | `mb_str_pad('ä', 3, '*') === 'ä**'` [run 8.6.0] | runtime only |
| `str_increment()` / `str_decrement()` | `str_increment('Az') === 'Ba'` [run 8.6.0] | runtime only |
| `Randomizer::getBytesFromString()`, `getFloat()`, `nextFloat()` | | runtime only |
| `stream_context_set_options()` | replaces 2-arg `stream_context_set_option()` | runtime only |
| cURL | `CURLOPT_PROTOCOLS_STR`, `CURLOPT_REDIR_PROTOCOLS_STR` (PHP 8.3, libcurl 7.85) [php.net curl.constants]; [run] undefined on 8.1.34 | runtime only |
| `php -l` accepts several files | | CLI |

```php
<?php
class Base
{
    const string KIND = 'base';
    public function render(): string { return static::KIND; }
}

final class Child extends Base
{
    const string KIND = 'child';
    #[\Override]
    public function render(): string { return strtoupper(parent::render()); }
}

$which = 'KIND';
echo Child::{$which};                  // "child"
var_dump(json_validate('{"ok":true}')); // bool(true), without building the array
```

## PHP 8.4 (21 Nov 2024)

| Feature | Example | 8.1? |
|---|---|---|
| Property hooks | `public string $name { set => trim($value); }` | parse error |
| Asymmetric visibility | `public private(set) int $id;` | compile error |
| `#[\Deprecated]` (user functions/methods/class constants) | emits E_USER_DEPRECATED on use | parses (inert) |
| Lazy objects | `ReflectionClass::newLazyGhost()`, `newLazyProxy()` | runtime only |
| `new` without parentheses | `new Foo()->bar()` | parse error |
| `array_find()`, `array_find_key()`, `array_any()`, `array_all()` | [run 8.6.0] | runtime only |
| `mb_trim()`, `mb_ltrim()`, `mb_rtrim()`, `mb_ucfirst()`, `mb_lcfirst()` | [run 8.6.0] | runtime only |
| PDO driver subclasses + `PDO::connect()` | `Pdo\Sqlite`, `Pdo\Mysql`, `Pdo\Pgsql`, `Pdo\Firebird`, `Pdo\Odbc`, `Pdo\Dblib`; `PDO::connect('sqlite:...')` returns `Pdo\Sqlite` [run 8.6.0] | runtime only |
| HTML5 DOM | `Dom\HTMLDocument::createFromString()`, `querySelector()` [run 8.6.0] | runtime only |
| `RoundingMode` enum | `round(2.5, 0, RoundingMode::HalfEven) == 2` [run 8.6.0] | runtime only |
| `BcMath\Number` (object API, operator overloading) | needs ext/bcmath | runtime only |
| `request_parse_body()` | multipart/urlencoded bodies of PUT/PATCH | runtime only |
| `http_get_last_response_headers()` / `http_clear_last_response_headers()` | replaces `$http_response_header` (deprecated 8.5); exist on 8.6.0 [run], introduced in 8.4 [training] | runtime only |
| `fpow()`, `DateTime::createFromTimestamp()`, `exit()` is a real function | | runtime |
| cURL | `CURLOPT_DEBUGFUNCTION`, `CURLOPT_PREREQFUNCTION`, `CURL_HTTP_VERSION_3`, `curl_version()['feature_list']` | runtime only |
| Library floors | libcurl >= 7.61.0, OpenSSL >= 1.1.1, libxml2 >= 2.9.4, zlib >= 1.2.11 [php-src UPGRADING 8.4] | build |
| `password_hash()` bcrypt default cost 10 -> **12** | [run] 8.1.34 cost 10, 8.6.0 cost 12 | behaviour |
| JIT off by default (`opcache.jit=disable`) | [run 8.6.0] `disable`, 8.1.34 `tracing` (buffer size 0) | behaviour |

```php
<?php
final class User
{
    // A hook with a backing value: the setter normalises, the getter is implicit.
    public string $name {
        set(string $value) { $this->name = trim($value); }
    }

    // A virtual property: no storage, computed on read.
    public string $initial {
        get => mb_strtoupper(mb_substr($this->name, 0, 1));
    }

    // Readable everywhere, writable only inside the class.
    public private(set) int $id = 0;

    public function __construct(int $id) { $this->id = $id; }
}

$u = new User(7);
$u->name = '  ann ';
echo $u->name, ' ', $u->initial, ' ', $u->id;          // "ann A 7"
// $u->id = 3;  // Error: Cannot modify private(set) property User::$id from global scope

echo new ArrayObject([1, 2, 3])->count();               // 3, no extra parentheses
$firstBig = array_find([1, 5, 9], fn(int $v) => $v > 4); // 5
$db = PDO::connect('sqlite::memory:');                   // instance of Pdo\Sqlite
$db->createFunction('twice', fn($x) => $x * 2, 1, Pdo\Sqlite::DETERMINISTIC);

#[\Deprecated(message: 'use render()', since: '5.6')]
function old_render(): string { return ''; }
```

## PHP 8.5 (20 Nov 2025)

| Feature | Example | 8.1? |
|---|---|---|
| Pipe operator `\|>` | `$s \|> trim(...) \|> strtolower(...)` | parse error |
| `clone()` with properties ("clone with") | `clone($this, ['amount' => $a])`, works on readonly props | parse error |
| `#[\NoDiscard]` + `(void)` cast | warning if the result is unused; `(void)` silences it | attribute parses; `(void)` is a parse error |
| Closures and first-class callables in constant expressions | `const F = static function () {...};`, `const G = strlen(...);` | compile error |
| Casts in constant expressions | `const T = (int) 0.3;` | compile error |
| Attributes on global constants; `#[\Deprecated]` on constants | `#[\Deprecated] const OLD = 1;` | parse error |
| `#[\DelayedTargetValidation]` | defer "attribute on wrong target" errors to `newInstance()` | parses |
| `#[\Override]` on properties | | (8.4: compile error) |
| Static asymmetric visibility | `public static private(set) int $n = 0;` | compile error |
| `final` constructor-promoted properties | `__construct(final public int $v)` | parse error |
| Fatal errors carry a backtrace | INI `fatal_error_backtraces` (default **1**, [run 8.6.0]) | behaviour |
| `array_first()`, `array_last()` | `null` for an empty array [run 8.6.0] | runtime only |
| `get_error_handler()`, `get_exception_handler()`, `Closure::getCurrent()` | | runtime only |
| URI extension (always on) | `Uri\Rfc3986\Uri`, `Uri\WhatWg\Url` [run 8.6.0] | runtime only |
| cURL | `curl_multi_get_handles()`, `curl_share_init_persistent()` (`CurlSharePersistentHandle`), `CURLFOLLOW_ALL/OBEYCODE/FIRSTONLY`, `CURLINFO_USED_PROXY`, `CURLINFO_HTTPAUTH_USED`, `CURLINFO_CONN_ID`, `CURLINFO_QUEUE_TIME_T`, `CURLOPT_INFILESIZE_LARGE`, `CURLOPT_SSL_SIGNATURE_ALGORITHMS` | runtime only |
| PDO_SQLITE | `Pdo\Sqlite::ATTR_TRANSACTION_MODE` (+ `TRANSACTION_MODE_DEFERRED/IMMEDIATE/EXCLUSIVE`), `ATTR_BUSY_STATEMENT`, `ATTR_EXPLAIN_STATEMENT`, `Pdo\Sqlite::setAuthorizer()` | runtime only |
| DOM | `Dom\Element::$outerHTML`, `$children`, `getElementsByClassName()`, `insertAdjacentHTML()` | runtime only |
| Intl | `IntlListFormatter`, `Locale::isRightToLeft()`, `grapheme_levenshtein()` (need ext/intl) | runtime only |
| Filter | `FILTER_THROW_ON_FAILURE` | runtime only |
| INI | `max_memory_limit` (startup-only cap on `memory_limit`), `opcache.file_cache_read_only`, `openssl.libctx` | config |
| Cookies | `"partitioned"` key in `setcookie()`, `session_set_cookie_params()` | runtime |
| OPcache always built in and loaded (`opcache.enable[_cli]` still honoured) | | build |

```php
<?php
$slug = '  Hello World  '
    |> trim(...)
    |> strtolower(...)
    |> (fn(string $s): string => str_replace(' ', '-', $s));   // "hello-world"

final class Price
{
    public function __construct(
        public readonly int $amount,
        public readonly string $currency,
    ) {}

    public function withAmount(int $amount): static
    {
        return clone($this, ['amount' => $amount]);   // readonly re-assigned during the clone
    }
}

#[\NoDiscard('the lock must be checked')]
function acquire(): bool { return true; }

$ok = acquire();      // fine
(void) acquire();     // fine, explicitly discarded
// acquire();         // Warning: The return value of function acquire() should either be used or ...

class Rules
{
    public const Closure NORMALISE = static function (string $s): string { return trim($s); };
}

$last = array_last(['a' => 1, 'b' => 2]);                 // 2
$uri = new Uri\Rfc3986\Uri('https://Example.com/a/../b');
echo $uri->getHost(), ' ', $uri->getPath();               // "example.com /b" [run 8.6.0]
$url = Uri\WhatWg\Url::parse('HTTPS://EXAMPLE.com/a b');  // null on failure
echo $url?->toAsciiString();                              // "https://example.com/a%20b" [run 8.6.0]
```

## PHP 8.6 (19 Nov 2026)

| Feature | Example | 8.1? |
|---|---|---|
| **Partial function application** | `add(1, ?)`, `add(1, ...)`, `str_replace(' ', '', ?)` -> `Closure` | parse error |
| **Readonly property defaults** (also in readonly classes); the default counts as initialisation | `public readonly int $timeout = 30;` | compile error (also on 8.2-8.5) |
| `#[\Override]` on class constants and enum cases | | compiles on 8.1/8.2 (attribute unknown, inert) and 8.6; **fatal on 8.3.37 and 8.4.28** [run]: `Attribute "Override" cannot target class constant (allowed targets: method)`. 8.5 expected the same (targets method+property) [not run] |
| Reference assignment on `WeakMap` without an existing key | `$map[$obj] = &$count;` | behaviour |
| `__debugInfo()` on enums | | behaviour |
| Mutating objects held in constants | `CONFIG->debug = true;` | compile error before |
| Endianness modifiers in `pack()`/`unpack()` | `pack('l>', 1)` -> `00000001` [run 8.6.0] | behaviour (see BC note) |
| `clamp()` | `clamp(110, 0, 100) === 100` [run 8.6.0] | runtime only |
| `Time\Duration` | `Duration::fromSeconds(2)->add(Duration::fromMilliseconds(500))` [run 8.6.0] | runtime only |
| `SortDirection` enum | `SortDirection::Ascending`, `::Descending` [run 8.6.0] | runtime only |
| Polling API | `Io\Poll\Context`, `Io\Poll\Event`, `StreamPollHandle` | runtime only |
| Stream error API | `StreamException`, `StreamError`, `StreamErrorMode`, `StreamErrorCode`, `stream_last_errors()`, `stream_clear_errors()`, context options `error_mode`/`error_store`/`error_handler` | runtime only |
| Doc comments on parameters | `ReflectionParameter::getDocComment()` | parses |
| `ReflectionProperty::isReadable()` / `isWritable()` | | runtime only |
| INI `error_include_args` (default 0) | arguments in error messages | config |
| cURL | `CURLOPT_SEEKFUNCTION`, `curl_getinfo()['size_delivered']` / `CURLINFO_SIZE_DELIVERED` (libcurl 8.20+) | runtime only |
| OpenSSL streams | TLS session resumption (`session_data`, `session_new_cb`, ...), external PSK, TLS 1.3 early data; `stream_socket_get_crypto_status()` | runtime only |
| URI | `Uri\Rfc3986\UriBuilder`, `Uri\WhatWg\UrlBuilder`, `getUriType()`, `getHostType()`, `Uri\WhatWg\url_percent_encode()` | runtime only |
| Others | `grapheme_strrev()` (intl), `ZipArchive::openString()`/`closeString()`, `mysqli::quote_string()`, sodium ipcrypt/XOF/ML-KEM functions | runtime only |

```php
<?php
function add(int $a, int $b, int $c = 0): int { return $a + $b + $c; }

$addOne = add(1, ?);             // Closure(int $b): int
echo $addOne(5);                 // 6
echo add(1, ...)(2, 3);          // 6
$strip = str_replace(' ', '', ?);
echo $strip('a b c');            // "abc"

final class HttpConfig
{
    public readonly int $timeout = 30;   // 8.6: a default counts as initialisation
}

$t = Time\Duration::fromSeconds(2)->add(Time\Duration::fromMilliseconds(500));
printf("%d.%09d\n", $t->seconds, $t->nanoseconds);     // 2.500000000
echo clamp(-10, 0, 100);                                 // 0

$context = stream_context_create(['stream' => ['error_mode' => StreamErrorMode::Exception]]);
try {
    $json = file_get_contents('/no/such/file', context: $context);
} catch (StreamException $e) {
    foreach ($e->getErrors() as $error) {
        error_log($error->code->name . ': ' . $error->message);
    }
}
```

---

## Feature availability for CourseForge (floor 8.5.13)

| Usable in... | Features |
|---|---|
| **5.5 (must compile on 8.1)** | Only 8.1 syntax. Attributes are fine (`#[\Override]`, `#[\SensitiveParameter]`, `#[\Deprecated]`, `#[\NoDiscard]` are inert on 8.1). New functions/classes/constants only behind `function_exists()`/`class_exists()`/`defined()`, and never on the boot or diagnostics path. |
| **release after 5.5 (floor 8.5.13)** | Everything from 8.2, 8.3, 8.4, 8.5 above. |
| **only once the floor is 8.6** | Partial function application, readonly defaults, `#[\Override]` on constants, `clamp()`, `Time\Duration`, `SortDirection`, `Io\Poll`, stream error API, parameter doc comments (harmless on 8.5, but `getDocComment()` is 8.6), `pack('l>')`. |
