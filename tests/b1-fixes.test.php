<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * The fixes of the November 2026 bug hunt in security, support, the API and
 * the updater - one test, or a few, per finding, each named after what it
 * protects rather than after the line it touches.
 *
 * Several of these are about what a real server does - a redirect, a header,
 * a child process, a session started under a PHP that refuses runtime
 * settings - so they are driven for real: a `php -S` started here for the
 * HTTP ones, a fresh PHP process for the session ones. A test of a guess at
 * what cURL or PHP would do is how the original bugs got past.
 */

use CourseForge\Api\SettingsController;
use CourseForge\Security\Actor;
use CourseForge\Security\Auth;
use CourseForge\Security\Hardening;
use CourseForge\Security\LoginThrottle;
use CourseForge\Security\Users;
use CourseForge\Support\Audit;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\Diagnostics;
use CourseForge\Support\Http;
use CourseForge\Support\HttpException;
use CourseForge\Support\Meta;
use CourseForge\Support\Php;
use CourseForge\Support\Request;
use CourseForge\Support\SafeUrl;
use CourseForge\Support\Settings;
use CourseForge\Update\Release;
use CourseForge\Update\Updater;

/**
 * A small web server for the tests that need one, with a router written here
 * so nothing it does is hidden in another file.
 *
 *   /hop/...      301 to /plain/... - every request sent on, as an http-to-https host does
 *   /loop/...     302 to itself, for ever
 *   /plain/data/* the file of that name from the data directory, served as if no .htaccess existed
 *   /plain/config/defaults.json   the shipped defaults
 *   /encoding     the Accept-Encoding the request arrived with
 */
final class B1Server
{
    private static ?string $base = null;
    /** @var resource|null */
    private static $process = null;
    private static string $dir = '';

    public static function base(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        ok($probe !== false, 'a free port for the test server');
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);

        self::$dir = sys_get_temp_dir() . '/cf-b1-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir(self::$dir, 0770, true);
        file_put_contents(self::$dir . '/router.php', <<<'PHP'
            <?php
            $path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
            if (str_starts_with($path, '/hop/')) {
                header('Location: /plain/' . substr($path, 5), true, 301);
                return true;
            }
            if (str_starts_with($path, '/loop/')) {
                header('Location: ' . $path, true, 302);
                return true;
            }
            if ($path === '/encoding') {
                echo (string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '');
                return true;
            }
            if (str_starts_with($path, '/plain/data/')) {
                $file = getenv('B1_DATA') . '/' . basename($path);
                if (is_file($file)) {
                    readfile($file);
                    return true;
                }
            }
            if ($path === '/plain/config/defaults.json') {
                readfile(getenv('B1_ROOT') . '/config/defaults.json');
                return true;
            }
            http_response_code(404);
            return true;
            PHP);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$process = proc_open(
            [PHP_BINARY, '-S', $name, self::$dir . '/router.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['B1_DATA' => CF_DATA, 'B1_ROOT' => CF_ROOT]),
        );
        ok(is_resource(self::$process), 'the test server started');

        register_shutdown_function(static function (): void {
            if (is_resource(self::$process)) {
                proc_terminate(self::$process);
            }
            @unlink(self::$dir . '/router.php');
            @rmdir(self::$dir);
        });

        [$host, $port] = explode(':', $name);
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen($host, (int)$port, $errno, $error, 0.2);
            if ($socket !== false) {
                fclose($socket);
                return self::$base = 'http://' . $name;
            }
            usleep(50000);
        }
        throw new RuntimeException('The test server never answered on ' . $name);
    }
}

/** Runs PHP code in a fresh process against this run's data directory. */
function b1Child(string $code, array $ini = []): array
{
    $file = sys_get_temp_dir() . '/cf-b1-child-' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($file, "<?php\n" . $code);
    $command = [PHP_BINARY];
    foreach ($ini as $key => $value) {
        $command[] = '-d';
        $command[] = $key . '=' . $value;
    }
    $command[] = $file;
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, CF_ROOT, array_merge(getenv(), ['COURSEFORGE_DATA_DIR' => CF_DATA]));
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $status = proc_close($process);
    @unlink($file);
    return ['status' => $status, 'out' => (string)$out, 'err' => (string)$err];
}

/** An account with a cheap hash, as the throttle tests make them. */
function b1Account(string $name, string $password, string $role = 'user'): void
{
    Db::run('DELETE FROM users WHERE username = ? COLLATE NOCASE', [$name]);
    Db::run(
        'INSERT INTO users (username, display_name, password_hash, role, disabled, created_at, updated_at)
         VALUES (?,?,?,?,0,?,?)',
        [$name, $name, password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]), $role, time(), time()]
    );
}

/* ------------------------------------------------- 1. the security probe */

test('the security probe follows a redirect and judges what is at the end of it', static function (): void {
    $base = B1Server::base();
    Db::pdo(); // the database the probe asks for has to exist
    Config::set('app.public_url', $base . '/hop');
    try {
        $status = Hardening::check();
        same(Hardening::VERDICT_EXPOSED, $status['verdict'], 'a host that redirects every request is judged on where it lands: ' . $status['reason']);
        $database = array_values(array_filter($status['probes'], static fn(array $p): bool => $p['path'] === 'data/app.sqlite'))[0] ?? [];
        same('exposed', (string)($database['outcome'] ?? ''), 'and the database one hop away is found');
        ok(str_contains((string)($database['detail'] ?? ''), 'redirect'), 'the detail says it was a redirect away');
    } finally {
        Config::reset('app.public_url');
        Hardening::forget();
        Hardening::revokeAcknowledgement();
    }
});

test('a redirect that never settles is "not sure", never "secure"', static function (): void {
    $base = B1Server::base();
    Config::set('app.public_url', $base . '/loop');
    try {
        $status = Hardening::check();
        same(Hardening::VERDICT_UNVERIFIED, $status['verdict'], 'a loop of redirects proves nothing either way');
    } finally {
        Config::reset('app.public_url');
        Hardening::forget();
    }
});

test('statuses that are not about the file are inconclusive, refusals are not', static function (): void {
    foreach ([301, 302, 307, 308, 429, 502, 503, 504] as $status) {
        same(true, Hardening::inconclusive($status), 'HTTP ' . $status);
    }
    foreach ([200, 401, 403, 404, 410, 500] as $status) {
        same(false, Hardening::inconclusive($status), 'HTTP ' . $status);
    }
});

/* ------------------------------------------------ 2. the acknowledgement */

test('accepting "unverified" does not unlock secrets once the server is caught exposed', static function (): void {
    $verdict = static function (string $v): void {
        Meta::set(Hardening::META_CHECK, (string)json_encode(['at' => time(), 'verdict' => $v, 'reason' => 'b1']));
    };
    $enforce = Hardening::$enforceInCli;
    Hardening::$enforceInCli = true;
    try {
        $verdict(Hardening::VERDICT_UNVERIFIED);
        Hardening::acknowledge('root');
        same(false, Hardening::locked(), 'the risk of not knowing was accepted');

        $verdict(Hardening::VERDICT_EXPOSED);
        same(true, Hardening::locked(), 'a recheck that finds the files served locks again');
        same(null, Hardening::status()['acknowledged'], 'and the screen offers the confirmation afresh');
        raises(static fn() => Hardening::assertSecretsWritable(), 'a secret is refused');

        Hardening::acknowledge('root');
        same(false, Hardening::locked(), 'accepting "exposed" itself is still possible, deliberately');
        $verdict(Hardening::VERDICT_UNVERIFIED);
        same(false, Hardening::locked(), 'and it covers the milder verdict too');
    } finally {
        Hardening::$enforceInCli = $enforce;
        Hardening::forget();
        Hardening::revokeAcknowledgement();
    }
});

/* ------------------------------------------- 3. the cloud metadata service */

test('every spelling cURL accepts for the metadata address is recognised', static function (): void {
    foreach ([
        '169.254.169.254', '2852039166', '0xa9fea9fe', '0xA9FEA9FE', '0251.0376.0251.0376', '169.254.43518',
        '169.16689662', '0xa9.0xfe.0xa9.0xfe', '169.254.169.254.', '100.100.100.200', 'fd00:ec2::254',
        'fd00:ec2:0:0:0:0:0:254', '[fe80::1]', 'fe80::a9fe:a9fe', '::ffff:169.254.169.254', '::ffff:a9fe:a9fe',
        '64:ff9b::169.254.169.254', 'metadata.google.internal', 'METADATA.GOOGLE.INTERNAL.',
    ] as $host) {
        same(true, SafeUrl::isMetadataAddress($host), $host);
    }
    foreach (['127.0.0.1', '127.1', '2130706433', 'localhost', '10.0.0.5', '192.168.1.10', '::1', '1.1.1.1', 'api.openai.com', '169.255.0.1', 'deadbeef', '08.1.1.1'] as $host) {
        same(false, SafeUrl::isMetadataAddress($host), $host);
    }
    same(0xa9fea9fe, SafeUrl::ipv4('169.254.43518'), 'the last part fills the bytes the others left');
    same(null, SafeUrl::ipv4('256.1.1.1'), 'a part out of range is not an address');
    same(null, SafeUrl::ipv4('1.2.3.4.5'), 'nor are five parts');
});

test('a profile address in any of those spellings is refused, a local model server is not', static function (): void {
    foreach (['http://2852039166/latest/meta-data/', 'http://0xa9fea9fe/', 'http://0251.0376.0251.0376/', 'http://169.254.43518/', 'http://[::ffff:169.254.169.254]/'] as $url) {
        $e = raises(static fn() => SafeUrl::assertCallable($url, 'the base URL'), $url);
        ok($e instanceof HttpException && $e->status() === 422, $url . ' is a 422');
    }
    SafeUrl::assertCallable('http://localhost:11434/v1', 'the base URL');
    SafeUrl::assertCallable('http://127.0.0.1:1234/v1', 'the base URL');
});

test('a wildcard-DNS name that spells the metadata address is refused without asking DNS', static function (): void {
    foreach (['169.254.169.254.nip.io', 'app.169.254.169.254.nip.io', '169-254-169-254.sslip.io', 'app-169-254-169-254.sslip.io', 'a9fea9fe.nip.io', '100.100.100.200.nip.io'] as $host) {
        ok(SafeUrl::embeddedMetadataAddress($host) !== '', $host);
        raises(static fn() => SafeUrl::assertCallable('http://' . $host . '/', 'the base URL'), $host . ' is refused');
    }
    foreach (['api.openai.com', '10.0.0.1.nip.io', 'wiki.example', 'cafebabe.example', 'v1-2-3-4.example', '169.254.169.254'] as $host) {
        same('', SafeUrl::embeddedMetadataAddress($host), $host);
    }
});

test('a request to the metadata address is never made, whatever it is spelled as', static function (): void {
    $result = Http::request('GET', 'http://0xa9fea9fe/latest/meta-data/', [], null, 5);
    same(0, $result->status, 'nothing came back because nothing was sent');
    ok(str_contains($result->error, 'metadata'), 'and the error says why: ' . $result->error);
});

test('the request still reaches a server on loopback', static function (): void {
    $result = Http::request('GET', B1Server::base() . '/encoding', [], null, 10);
    same(200, $result->status, 'a local server is a documented setup');
});

/* --------------------------------------- C. which encodings are accepted */

test('a request offers gzip and deflate, not every decoder libcurl has', static function (): void {
    $result = Http::request('GET', B1Server::base() . '/encoding', [], null, 10);
    same('gzip, deflate', trim($result->raw), 'brotli and zstd stay switched off');
});

/* ------------------------------------------------------- 4. the audit log */

test('a flood of failed sign-ins cannot push the administrators\' entries out of the log', static function (): void {
    Db::run('DELETE FROM audit_log');
    Audit::record('root', 'user.delete', 'mallory', 'content deleted');
    Audit::record('root', 'settings.update', 'updates.repository');
    Db::transaction(static function (): void {
        for ($i = 0; $i < 5200; $i++) {
            Db::run("INSERT INTO audit_log (ts, actor, action, subject) VALUES (?, ?, 'session.login_failed', ?)", [time(), 'x' . $i, 'x' . $i]);
        }
    });
    Audit::trim(true);
    Audit::trim(false);

    same(2, (int)Db::row("SELECT COUNT(*) AS n FROM audit_log WHERE action IN ('user.delete','settings.update')")['n'], 'both administrative entries survive');
    same(5000, (int)Db::row("SELECT COUNT(*) AS n FROM audit_log WHERE action LIKE 'session.login%'")['n'], 'the sign-in lines are trimmed among themselves');
    Db::run('DELETE FROM audit_log');
});

test('a sign-in the lockout refused is marked, so it is not audited', static function (): void {
    $_SERVER['REMOTE_ADDR'] = '203.0.113.77';
    Db::run('DELETE FROM login_attempts');
    b1Account('b1-locked', 'the-real-password');
    for ($i = 1; $i <= 5; $i++) {
        $guess = @Auth::login('b1-locked', 'wrong-' . $i);
        same(false, (bool)($guess['throttled'] ?? false), 'guess ' . $i . ' was checked, and is audited');
    }
    $refused = @Auth::login('b1-locked', 'wrong-6');
    same(true, $refused['throttled'] ?? null, 'the sixth never reached a password');
    Db::run('DELETE FROM login_attempts');
});

/* --------------------------------------------- 5. the throttle under load */

test('an attempt is judged only by the attempts that arrived before it', static function (): void {
    $ip = '203.0.113.78';
    Db::run('DELETE FROM login_attempts');
    b1Account('b1-burst', 'the-real-password');
    for ($i = 0; $i < 4; $i++) {
        LoginThrottle::record($ip, 'b1-burst', false);
    }
    // Two requests landing together: both have written their row before
    // either counts. The first has four failures ahead of it, the second five.
    $first = LoginThrottle::record($ip, 'b1-burst', false);
    $second = LoginThrottle::record($ip, 'b1-burst', false);
    same(0, LoginThrottle::lockoutRemaining($ip, 'b1-burst', $first), 'the fifth attempt still gets its guess');
    ok(LoginThrottle::lockoutRemaining($ip, 'b1-burst', $second) > 0, 'the sixth does not, however close behind it came');

    Db::run('DELETE FROM login_attempts WHERE id IN (?, ?)', [$first, $second]);
    $claim = LoginThrottle::claim($ip, 'b1-burst');
    same(0, $claim['locked_for'], 'with four ahead, a claim is granted');
    $refused = LoginThrottle::claim($ip, 'b1-burst');
    ok($refused['locked_for'] > 0, 'with five ahead, it is refused');
    same(null, Db::row('SELECT id FROM login_attempts WHERE id = ?', [$refused['id']]), 'and a refused claim leaves no row, so knocking does not extend the lock');
    Db::run('DELETE FROM login_attempts');
});

/* ------------------------------------------------ 6, 7. deleting accounts */

test('a deleted account\'s BookStackDev looks and tasks go with it, or to its heir', static function (): void {
    $now = time();
    b1Account('b1-root', 'rootpassword1', 'admin');
    b1Account('b1-alice', 'alicepassword');
    b1Account('b1-bob', 'bobpassword12');
    Db::run("INSERT INTO bookstackdev_profiles (username, name, key, created_at, updated_at) VALUES ('b1-alice','Alice look','B1-KEY-ALICE',?,?)", [$now, $now]);
    Db::run("INSERT INTO bookstackdev_profiles (username, name, key, created_at, updated_at) VALUES ('b1-bob','Bob look','B1-KEY-BOB',?,?)", [$now, $now]);
    Db::run("INSERT INTO projects (username, name, created_at, updated_at) VALUES ('b1-bob','Bob course',?,?)", [$now, $now]);
    $project = Db::lastId();
    Db::run("INSERT INTO tasks (username, project_id, kind, status, created_at, updated_at) VALUES ('b1-bob',?,'publish','queued',?,?)", [$project, $now, $now]);
    $task = Db::lastId();

    Users::delete('b1-alice', 'delete');
    same(0, (int)Db::row("SELECT COUNT(*) AS n FROM bookstackdev_profiles WHERE username = 'b1-alice'")['n'], 'deleted with the account, so a new "b1-alice" inherits nothing');

    Users::delete('b1-bob', 'transfer', 'b1-root');
    same('b1-root', (string)Db::row("SELECT username FROM bookstackdev_profiles WHERE key = 'B1-KEY-BOB'")['username'], 'a look goes to the heir');
    same('b1-root', (string)Db::row('SELECT username FROM tasks WHERE id = ?', [$task])['username'], 'and so does queued work, which runs as the course owner');

    Db::run('DELETE FROM tasks WHERE id = ?', [$task]);
    Db::run('DELETE FROM projects WHERE id = ?', [$project]);
    Db::run("DELETE FROM bookstackdev_profiles WHERE key LIKE 'B1-KEY-%'");
    Db::run("DELETE FROM users WHERE username LIKE 'b1-%'");
});

/* ------------------------------------------------- 8. user enumeration */

test('a missing account is checked against a hash that costs what a real one does', static function (): void {
    $real = password_get_info(Users::hash('anything at all'));
    $dummy = password_get_info(Users::dummyHash());
    same($real['algo'], $dummy['algo'], 'the same algorithm');
    same($real['options'], $dummy['options'], 'and the same cost');
    same(Users::dummyHash(), Meta::get(Users::META_DUMMY_HASH), 'made once and kept, so no request pays to make it twice');

    // An installation whose default has moved on since the stand-in was made.
    Meta::set(Users::META_DUMMY_HASH, password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]));
    (new ReflectionProperty(Users::class, 'dummyHash'))->setValue(null, null);
    same($real['options'], password_get_info(Users::dummyHash())['options'], 'a stale stand-in is replaced');
    same(null, Users::verify('b1-nobody-' . bin2hex(random_bytes(3)), 'whatever'), 'and verifying against it finds nothing');
});

/* --------------------------------------- 9 and A. starting the session */

test('a session lives as long as the setting says, in a directory of its own', static function (): void {
    $child = b1Child(<<<'PHP'
        ob_start();
        require 'src/bootstrap.php';
        $_SERVER['SCRIPT_NAME'] = '/cf/api/index.php';
        CourseForge\Security\Session::boot();
        $out = json_encode([
            'gc' => (int)ini_get('session.gc_maxlifetime'),
            'path' => session_save_path(),
            'name' => session_name(),
            'degraded' => CourseForge\Security\Session::degraded(),
        ]);
        ob_end_clean();
        echo $out;
        PHP, ['session.upload_progress.enabled' => '0', 'session.gc_maxlifetime' => '1440']);
    $state = json_decode($child['out'], true);
    ok(is_array($state), 'the child booted a session: ' . $child['out'] . $child['err']);
    ok($state['gc'] >= 480 * 60, 'the collector waits at least the configured lifetime, not 24 minutes');
    same(str_replace('\\', '/', CF_DATA . '/sessions'), str_replace('\\', '/', (string)$state['path']), 'in the private directory');
    same('courseforge', $state['name'], 'under its own cookie name');
    same(false, $state['degraded'], 'with everything it asked for');
    ok(str_contains((string)file_get_contents(CF_DATA . '/sessions/.htaccess'), 'Require all denied'), 'and the directory carries the deny file');

    // The runner sweeps files from its scratch directory, not directories.
    array_map('unlink', array_merge(glob(CF_DATA . '/sessions/sess_*') ?: [], [CF_DATA . '/sessions/.htaccess']));
    @rmdir(CF_DATA . '/sessions');
});

test('a PHP that refuses runtime session settings degrades the session instead of failing every request', static function (): void {
    $child = b1Child(<<<'PHP'
        ob_start();
        require 'src/bootstrap.php';
        // Whether this PHP refuses, asked before boot() and without it: one
        // setting rewritten with the value it already has.
        try {
            ini_set('session.use_strict_mode', (string)ini_get('session.use_strict_mode'));
            $refuses = false;
        } catch (Error) {
            $refuses = true;
        }
        try {
            $probed = CourseForge\Security\Session::refusesRuntimeSettings();
            CourseForge\Security\Session::boot();
            $out = json_encode(['active' => session_status() === PHP_SESSION_ACTIVE, 'degraded' => CourseForge\Security\Session::degraded(),
                'csrf' => CourseForge\Security\Session::csrf() !== '', 'refuses' => $refuses, 'probed' => $probed,
                'after' => CourseForge\Security\Session::refusesRuntimeSettings()]);
        } catch (Throwable $e) {
            $out = json_encode(['error' => get_class($e) . ': ' . $e->getMessage()]);
        }
        ob_end_clean();
        echo $out;
        PHP, ['session.upload_progress.enabled' => '1']);
    $state = json_decode($child['out'], true);
    ok(is_array($state) && !isset($state['error']), 'no exception escaped boot(): ' . $child['out'] . $child['err']);
    same(true, $state['active'], 'a session is running');
    same(true, $state['csrf'], 'with a CSRF token');

    // Decided by what this PHP does, not by its version: distributions
    // backport the fix, and GitHub's PHP 8.1.34 refuses where php.net's does
    // not. The releases that carry the fix upstream must refuse, though.
    $fixedUpstream = PHP_VERSION_ID >= 80513 || (PHP_VERSION_ID >= 80428 && PHP_VERSION_ID < 80500)
        || (PHP_VERSION_ID >= 80337 && PHP_VERSION_ID < 80400) || (PHP_VERSION_ID >= 80236 && PHP_VERSION_ID < 80300);
    if ($fixedUpstream) {
        same(true, $state['refuses'], PHP_VERSION . ' carries the November 2026 fix, so it refuses');
    }
    same($state['refuses'], $state['degraded'], 'degraded exactly where PHP refuses the settings');
    same($state['refuses'], $state['probed'], 'Session::refusesRuntimeSettings() gives the same answer before boot()');
    same($state['refuses'], $state['after'], 'and after it, from what boot() met');
});

test('a PHP with upload-progress tracking off is never taken for one that refuses', static function (): void {
    $child = b1Child(<<<'PHP'
        require 'src/bootstrap.php';
        echo json_encode(['probed' => CourseForge\Security\Session::refusesRuntimeSettings(), 'strict' => ini_get('session.use_strict_mode')]);
        PHP, ['session.upload_progress.enabled' => '0', 'session.use_strict_mode' => '0']);
    $state = json_decode($child['out'], true);
    same(false, $state['probed'] ?? null, 'nothing is refused with tracking off: ' . $child['out'] . $child['err']);
    same('0', $state['strict'] ?? null, 'and asking changed no setting');
});

test('Diagnostics names the upload-progress setting and the SQLite library', static function (): void {
    $runtime = Diagnostics::run()['sections'][0];
    $keys = array_column($runtime['checks'], 'status', 'key');
    same('ok', $keys['sqlite_library'] ?? null, 'this SQLite is new enough for UPSERT');

    // Set explicitly in a fresh process both ways: PHP before the November
    // 2026 release ships with it on, the releases since with it off.
    $statusWith = static function (string $value): array {
        $child = b1Child(<<<'PHP'
            require 'src/bootstrap.php';
            try {
                ini_set('session.use_strict_mode', (string)ini_get('session.use_strict_mode'));
                $refuses = false;
            } catch (Error) {
                $refuses = true;
            }
            $runtime = CourseForge\Support\Diagnostics::run()['sections'][0];
            echo json_encode(['refuses' => $refuses, 'statuses' => array_column($runtime['checks'], 'status', 'key')]);
            PHP, ['session.upload_progress.enabled' => $value]);
        $answer = json_decode($child['out'], true);
        return [$answer['statuses']['session_upload_progress'] ?? null, $answer['refuses'] ?? null];
    };
    same('ok', $statusWith('0')[0], 'switched off, the row passes');
    // On: a failure where this PHP refuses CourseForge's session settings,
    // because sessions then run on the host's; a warning where it does not.
    [$status, $refuses] = $statusWith('1');
    same($refuses ? 'fail' : 'warn', $status, 'switched on, it is reported as what it does on this PHP');
});

/* ------------------------------------------------------- 10. the deep check */

test('the deep check recognises a command-line PHP and refuses the others', static function (): void {
    foreach (['php', 'php8.5', 'php85', 'php.exe', '/usr/bin/php8.6'] as $name) {
        same(true, Updater::looksLikeCli($name), $name);
    }
    foreach (['php-fpm', 'php-fpm8.5', 'php-cgi', 'php-cgi.exe', 'lsphp', 'httpd', 'apache2'] as $name) {
        same(false, Updater::looksLikeCli($name), $name);
    }
});

test('the deep check hands the child the data directory, wherever it came from', static function (): void {
    $before = getenv('COURSEFORGE_DATA_DIR');
    putenv('COURSEFORGE_DATA_DIR'); // as under FastCGI: a request parameter, not the worker's environment
    try {
        $spawn = new ReflectionMethod(Updater::class, 'spawn');
        $result = $spawn->invoke(null, [PHP_BINARY, '-r', 'echo getenv("COURSEFORGE_DATA_DIR");'], 20);
        same(CF_DATA, trim($result['stdout']), 'the child sees the same data directory as the parent');
    } finally {
        putenv('COURSEFORGE_DATA_DIR=' . $before);
    }
});

/* ----------------------------------------- 11. files the administrator edits */

test('an edited .htaccess or .user.ini is kept, an untouched one is replaced', static function (): void {
    $dir = sys_get_temp_dir() . '/cf-b1-keep-' . bin2hex(random_bytes(3));
    mkdir($dir);
    $shipped = "Options -Indexes\nDirectoryIndex index.html\n";
    file_put_contents($dir . '/shipped', $shipped);
    try {
        file_put_contents($dir . '/local', $shipped);
        same(false, Updater::keepsLocalCopy('.htaccess', $dir . '/shipped', $dir . '/local', []), 'identical: nothing to keep');

        file_put_contents($dir . '/local', "SetEnv COURSEFORGE_DATA_DIR /srv/cf\n" . $shipped);
        same(true, Updater::keepsLocalCopy('.htaccess', $dir . '/shipped', $dir . '/local', []), 'an added SetEnv is kept');

        file_put_contents($dir . '/local', "Options -Indexes\n");
        same(false, Updater::keepsLocalCopy('.htaccess', $dir . '/shipped', $dir . '/local', []), 'an older copy with nothing of its own is replaced');

        $pristine = "Options -Indexes\nRewriteEngine On\n";
        file_put_contents($dir . '/local', $pristine);
        $manifest = ['hashes' => ['.htaccess' => hash('sha256', $pristine)]];
        same(false, Updater::keepsLocalCopy('.htaccess', $dir . '/shipped', $dir . '/local', $manifest), 'provably the last shipped copy: replaced');
        file_put_contents($dir . '/local', "Options -Indexes\n");
        same(true, Updater::keepsLocalCopy('.htaccess', $dir . '/shipped', $dir . '/local', $manifest), 'a line deleted from it counts as an edit once there is a hash to compare with');

        file_put_contents($dir . '/local', "display_errors = Off\n; >>> CourseForge - managed block\nmemory_limit = 256M\n");
        same(true, Updater::keepsLocalCopy('.user.ini', $dir . '/shipped', $dir . '/local', []), '.user.ini is kept whenever it differs');
        same(false, Updater::keepsLocalCopy('src/bootstrap.php', $dir . '/shipped', $dir . '/local', []), 'and nothing else is ever kept');
        same(false, Updater::keepsLocalCopy('.htaccess', $dir . '/shipped', $dir . '/missing', []), 'a missing copy is simply installed');
    } finally {
        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);
    }
});

/* ------------------------------------------------------- 14. checksums */

test('a digest that names another archive is not taken for this one', static function (): void {
    $digest = str_repeat('a', 64);
    same('', Release::checksumInText($digest . "  courseforge-5.5.0.tar.gz\n", 'courseforge-5.5.0.zip'), 'a sha256sum line for the tar.gz');
    same('', Release::checksumInText('SHA256 (courseforge-5.5.0.tar.gz) = ' . $digest, 'courseforge-5.5.0.zip'), 'the BSD spelling of the same');
    same($digest, Release::checksumInText($digest . "  courseforge-5.5.0.zip\n", 'courseforge-5.5.0.zip'), 'our own line is still ours');
    same($digest, Release::checksumInText($digest . "\n", 'courseforge-5.5.0.zip'), 'a bare digest still counts');
    same($digest, Release::checksumInText('SHA-256: ' . $digest, 'courseforge-5.5.0.zip'), 'as does one in a sentence');

    $asset = static fn(string $name): array => ['name' => $name, 'browser_download_url' => 'https://github.com/o/r/releases/download/v5.5.0/' . $name, 'size' => 10];
    $release = Release::fromApi(['tag_name' => 'v5.5.0', 'assets' => [
        $asset('courseforge-5.5.0.zip'), $asset('courseforge-5.5.0.tar.gz'), $asset('courseforge-5.5.0.tar.gz.sha256'),
    ]]);
    same('courseforge-5.5.0.zip', $release->assetName, 'the zip is the archive');
    same('', $release->checksumUrl, 'and the tar.gz\'s sidecar is not used for it');

    $release = Release::fromApi(['tag_name' => 'v5.5.0', 'assets' => [
        $asset('courseforge-5.5.0.zip'), $asset('courseforge-5.5.0.tar.gz.sha256'), $asset('SHA256SUMS'),
    ]]);
    same('SHA256SUMS', basename($release->checksumUrl), 'a general list still is');
});

/* ------------------------------------------------ 15 and B. the Settings API */

test('a secret sent as an array is a 422, not a 500', static function (): void {
    $class = new ReflectionClass(Request::class);
    $request = $class->newInstanceWithoutConstructor();
    foreach (['method' => 'POST', 'path' => 'settings', 'body' => ['values' => ['app.cron_token' => ['not', 'text']]], 'params' => []] as $key => $value) {
        $class->getProperty($key)->setValue($request, $value);
    }
    $e = raises(static fn() => SettingsController::update($request, Actor::make('b1-admin', 'b1-admin', Actor::ROLE_ADMIN)), 'an array secret');
    ok($e instanceof HttpException && $e->status() === 422, 'refused as unprocessable: ' . $e->getMessage());
});

test('a number too large for an int is a 422, not a warning', static function (): void {
    foreach ([1e20, -1e20, '1e20', 9.3e18] as $value) {
        $e = raises(static fn() => Settings::coerce('app.connect_timeout_seconds', $value), 'out of range');
        ok($e instanceof HttpException && $e->status() === 422, var_export($value, true) . ' is refused cleanly: ' . $e->getMessage());
    }
});

/* ---------------------------------------------- D. PHP's memory ceiling */

test('the memory limit asked for never exceeds the host\'s max_memory_limit', static function (): void {
    $target = new ReflectionMethod(Php::class, 'target');
    $spec = Php::wanted()['memory_limit'] + ['ceiling' => '192M'];
    same('192M', $target->invoke(null, '128M', null, $spec), 'raised to the ceiling, not past it');
    same(null, $target->invoke(null, '192M', null, $spec), 'already at the ceiling: nothing to do');
    same('192M', $target->invoke(null, '192M', '256M', $spec), 'our own line comes down to what the host allows');
    same('256M', $target->invoke(null, '128M', null, Php::wanted()['memory_limit'] + ['ceiling' => null]), 'and without a ceiling the floor stands');
});
