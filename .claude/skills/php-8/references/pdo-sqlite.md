# PDO and SQLite across PHP 8.1 -> 8.6

Checked 2026-11-30. **[run 8.1.34]/[run 8.6.0]** = executed in the `cf-php` images (both link the
Debian system **SQLite 3.46.1**). Sources: php.net migration guides 8.4/8.5, php-src UPGRADING,
<https://www.sqlite.org/changes.html>, php-src PR #14268.

## 1. How CourseForge uses SQLite (src/Support/Db.php)

```php
$pdo = new PDO('sqlite:' . self::file(), null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec('PRAGMA journal_mode = WAL');
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('PRAGMA busy_timeout = 15000');
```

- **Write transactions start with `BEGIN IMMEDIATE`**, issued through `exec()`, not
  `PDO::beginTransaction()`. A bare `BEGIN` is DEFERRED: it takes a read snapshot, and its later
  upgrade to a write lock may not wait. If anything committed in between, SQLite returns
  `SQLITE_BUSY` at once without asking the busy handler, so `busy_timeout` is silently skipped.
  `BEGIN IMMEDIATE` takes the write lock up front, where waiting is allowed. The cron worker and web
  requests write at the same time, so this matters.
- `Db::transaction()` accepts the kinds `immediate` and `deferred` and refuses anything else.
  Nested calls join the open transaction.
- **`Db::inTransaction()` = own flag `self::$open` || `PDO::inTransaction()`**, because:

| PHP | `PDO::inTransaction()` after `exec('BEGIN IMMEDIATE')` |
|---|---|
| 8.1 - 8.3 | **false** - the SQLite driver answers from a flag only `beginTransaction()` sets [run 8.1.34, 8.2.36, 8.3.37] |
| 8.4+ | **true** - asks SQLite (`sqlite3_get_autocommit()`) [run 8.4.28, 8.6.0]. Change: php-src PR #14268 (fixes bug #81227), merged to master on 20 May 2024 (that is 8.4.0) |

After `beginTransaction()` both report true. Keep the own flag as long as 5.5 must run on 8.1. Once the
floor is 8.5.13, `PDO::inTransaction()` alone is reliable. The flag still costs nothing, so remove it
only together with a test.

### Simpler on 8.5+ (usable after 5.5)

```php
$db = new Pdo\Sqlite('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->setAttribute(Pdo\Sqlite::ATTR_TRANSACTION_MODE, Pdo\Sqlite::TRANSACTION_MODE_IMMEDIATE);
$db->beginTransaction();   // now issues BEGIN IMMEDIATE; inTransaction() === true [run 8.6.0]
$db->commit();
```

`Pdo\Sqlite::ATTR_TRANSACTION_MODE` is **PHP 8.5** (migration85.new-features), not 8.4.

## 2. PDO changes by version

| Version | Change |
|---|---|
| 8.1 | pdo_sqlite returns native `int`/`float` for INTEGER/REAL columns (not strings) [training; [run 8.1.34] `fetchColumn()` of an INTEGER is `integer`] |
| 8.4 | **Driver subclasses**: `Pdo\Sqlite`, `Pdo\Mysql`, `Pdo\Pgsql`, `Pdo\Firebird`, `Pdo\Odbc`, `Pdo\Dblib`. `PDO::connect($dsn)` returns the right subclass; `new Pdo\Sqlite(...)` works directly. `new PDO('sqlite:...')` still returns a plain `PDO` [run 8.6.0: `get_class` = `PDO`] |
| 8.4 | Driver-specific SQL parsers (pdo_sqlite understands `'...'`, `"..."`, `` `...` ``, `[...]`, `--` and `/* */`, so a `?` inside them is not a placeholder) |
| 8.4 | `inTransaction()` asks SQLite (above) |
| 8.4 | `Pdo\Sqlite` methods (all present on 8.6.0 [run]): `createFunction()`, `createAggregate()`, `createCollation()`, `loadExtension()`, `openBlob()` |
| 8.5 | `Pdo\Sqlite::setAuthorizer()`; constants `ATTR_TRANSACTION_MODE`, `TRANSACTION_MODE_DEFERRED/IMMEDIATE/EXCLUSIVE`, `ATTR_BUSY_STATEMENT`, `ATTR_EXPLAIN_STATEMENT` + `EXPLAIN_MODE_PREPARED/EXPLAIN/EXPLAIN_QUERY_PLAN`, authorizer results `OK`, `DENY`, `IGNORE` |
| 8.5 | **Deprecated**: `PDO::SQLITE_*` constants and `PDO::sqliteCreateFunction()` / `sqliteCreateAggregate()` / `sqliteCreateCollation()` -> `Pdo\Sqlite::DETERMINISTIC`, `Pdo\Sqlite::OPEN_READONLY`, `Pdo\Sqlite::ATTR_OPEN_FLAGS`, ..., `Pdo\Sqlite::createFunction()`. The same for MySQL/PgSQL/ODBC/DBLIB/Firebird constants. `uri:` DSNs are deprecated |
| 8.5 | `PDO::FETCH_GROUP`, `FETCH_UNIQUE`, `FETCH_CLASSTYPE`, `FETCH_PROPS_LATE`, `FETCH_SERIALIZE` changed value. `FETCH_CLASS` ctor args use CUFA semantics. `setFetchMode()` during a fetch throws. `FETCH_PROPS_LATE` without `FETCH_CLASS` and `FETCH_INTO` in `fetchAll()` throw ValueError |
| 8.5 | pdo_sqlite: `quote()` with a NUL byte throws/warns. Minimum SQLite raised from 3.7.7 to **3.7.17** |
| 8.6 | pdo_pgsql `Pdo\Pgsql::ATTR_CHUNK_SIZE`; persistent pgsql connections reset session state. Nothing SQLite-specific |

CourseForge (2026-11-30 scan): no `PDO::SQLITE_*`, no `sqliteCreate*`, no `FETCH_CLASS/GROUP/...`, no
`Pdo\` usage. Only `ATTR_ERRMODE`, `ATTR_DEFAULT_FETCH_MODE` and `ATTR_EMULATE_PREPARES` with
`FETCH_ASSOC`, which are unaffected. Do **not** introduce `Pdo\Sqlite` in 5.5 (class missing on 8.1-8.3).

## 3. Which SQLite does PHP use?

- Linux/Docker/most hosts: the **system libsqlite3**, so its version depends on the distro, not on
  PHP. Check it at runtime: `$pdo->query('select sqlite_version()')->fetchColumn()` or
  `$pdo->getAttribute(PDO::ATTR_SERVER_VERSION)`.
- Official Windows builds bundle their own SQLite. The exact version per PHP release is
  **[unverified]** - check `sqlite_version()`.
- Both `cf-php` images: **3.46.1**. Newest upstream release on 2026-11-30: **SQLite 3.54.1
  (2026-10-16)** [sqlite.org/changes.html].
- PHP 8.5 pdo_sqlite needs at least 3.7.17. CourseForge needs more (UPSERT, below).

## 4. SQLite features and the version that introduced them

| Feature | SQLite | Notes / CourseForge |
|---|---|---|
| UPSERT `INSERT ... ON CONFLICT(col) DO UPDATE SET x = excluded.x` | 3.24.0 (2018-06-04) [training; sqlite.org says it was generalised in 3.35.0] | **Used**: `Db.php:822`, `Meta.php:30` -> CourseForge needs SQLite >= 3.24.0. Diagnostics does not report the SQLite version |
| Window functions | 3.25.0 (2018-09-15) [training] | |
| Generated columns | 3.31.0 (2020-01-22) [training] | |
| `RETURNING` | 3.35.0 (2021-03-12) | not used; works on 3.46.1 [run]: `INSERT ... RETURNING id` |
| `ALTER TABLE ... DROP COLUMN` | 3.35.0 | |
| `STRICT` tables | 3.37.0 (2021-11-27) | [run] inserting `'x'` into an INTEGER column of a STRICT table -> `SQLSTATE[HY000]: General error: 20 datatype mismatch` |
| JSON functions built in by default; `->` and `->>` operators; `unixepoch()` | 3.38.0 (2022-02-22) | [run] `meta ->> '$.k[1]'` works |
| JSONB (`jsonb()`, `jsonb_*`) | 3.45.0 (2024-01-15) | |

Before using any of these, check the oldest SQLite a supported host can have, and add a Diagnostics row
for `sqlite_version()` if the requirement goes up.

## 5. Patterns that hold on every version

- `PDO::ATTR_ERRMODE => ERRMODE_EXCEPTION` (the default since 8.0, but say it).
- `ATTR_EMULATE_PREPARES => false` is accepted by pdo_sqlite (CourseForge passes it on every PHP it
  runs on); SQLite statements are prepared by SQLite itself [training].
- WAL + `busy_timeout` + `BEGIN IMMEDIATE` for every write transaction. Keep transactions short. Never
  hold one across an HTTP call to a model.
- `PRAGMA foreign_keys = ON` per connection (it is not persistent).
- In WAL mode the `-wal` and `-shm` files sit next to the database. The `.htaccess` FilesMatch already
  denies `sqlite-wal|sqlite-shm|db-wal|db-shm`.
- Don't trust `rowCount()` for SELECT on SQLite.
