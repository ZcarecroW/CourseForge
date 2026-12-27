<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Settings, profiles, the security check and the scheduler: what a review of
 * the administration found.
 */

use CourseForge\Api\ConnectController;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Runs;
use CourseForge\Security\Actor;
use CourseForge\Security\Hardening;
use CourseForge\Security\Session;
use CourseForge\Security\Users;
use CourseForge\Support\Config;
use CourseForge\Support\DataDirectory;
use CourseForge\Support\Db;
use CourseForge\Support\Diagnostics;
use CourseForge\Support\HttpException;
use CourseForge\Support\Lock;
use CourseForge\Support\Meta;
use CourseForge\Support\Request;
use CourseForge\Support\SafeUrl;
use CourseForge\Support\Settings;

/** @param array<string,mixed> $body */
function admRequest(array $body): Request
{
    $class = new ReflectionClass(Request::class);
    $request = $class->newInstanceWithoutConstructor();
    foreach (['method' => 'POST', 'path' => 'x', 'body' => $body, 'params' => []] as $key => $value) {
        $class->getProperty($key)->setValue($request, $value);
    }
    return $request;
}

/* ------------------------------------------------------ the security check */

test('every probe can recognise what it asks for in what it fetches', static function (): void {
    foreach (Hardening::probeList(true) as $probe) {
        $file = CF_ROOT . '/' . $probe['path'];
        if ($probe['marker'] === 'probe' || !is_file($file)) {
            continue;
        }
        // Only the first 8 KB of an answer are read. One marker stood at byte
        // 15,000 of its file, so that probe passed on every server there is.
        ok(stripos((string)file_get_contents($file, false, null, 0, 8192), $probe['marker']) !== false || !$probe['critical'], $probe['path'] . ' begins with something the probe knows');
    }
    ok(!str_contains(Hardening::PROBE_FILE, '.'), 'the probe file is refused by its directory or not at all');
});

test('the data directory is looked for where it is', static function (): void {
    $was = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $path = static fn(array $last = []): ?string => (new ReflectionMethod(Hardening::class, 'dataPath'))->invoke(null, $last);
    try {
        // CF_DATA is in the temporary directory here: another folder of the
        // same web space, if that is what the server serves.
        $_SERVER['DOCUMENT_ROOT'] = dirname(CF_DATA);
        same('/' . basename(CF_DATA), $path(), 'from the top of the site');
        ok(DataDirectory::isUnderDocumentRoot(), 'and the screen says it is inside the web root');
        $paths = array_column(Hardening::probeList(true, $path()), 'path');
        foreach (['/' . basename(CF_DATA) . '/' . Hardening::PROBE_FILE, '/' . basename(CF_DATA) . '/app.sqlite', 'data/app.sqlite'] as $asked) {
            ok(in_array($asked, $paths, true), 'asked for: ' . $asked);
        }

        $_SERVER['DOCUMENT_ROOT'] = CF_ROOT;
        same(null, $path(), 'nowhere, when the server serves something else');
        ok(!DataDirectory::isUnderDocumentRoot(), 'which is outside');
        unset($_SERVER['DOCUMENT_ROOT']);
        same('/private', $path(['data_path' => '/private']), 'a shell that has no document root goes by the last check');
        same(null, DataDirectory::under('/'), 'the top of the file system is not a web space');
    } finally {
        if ($was === null) {
            unset($_SERVER['DOCUMENT_ROOT']);
        } else {
            $_SERVER['DOCUMENT_ROOT'] = $was;
        }
    }
});

test('a night without an answer does not lock the secrets', static function (): void {
    $store = static fn(array $check) => Meta::set(Hardening::META_CHECK, (string)json_encode($check));
    try {
        $good = ['at' => 1, 'verdict' => Hardening::VERDICT_SECURE, 'reason' => 'fine', 'probes' => [], 'base_url' => 'http://127.0.0.1:9'];
        $store($good);
        for ($i = 1; $i <= 3; $i++) {
            $status = Hardening::check(unattended: true);
            same([Hardening::VERDICT_SECURE, 'http://127.0.0.1:9', false], [$status['verdict'], $status['base_url'], $status['stale']], 'round ' . $i . ' keeps the verdict and the address');
        }
        same(Hardening::VERDICT_UNVERIFIED, Hardening::check(unattended: true)['verdict'], 'a whole day of silence is another matter');

        $store($good);
        Config::set('app.public_url', 'http://127.0.0.1:9');
        same(Hardening::VERDICT_UNVERIFIED, Hardening::check()['verdict'], 'and somebody who asks is told what is so');
    } finally {
        Config::reset('app.public_url');
        Meta::set(Hardening::META_CHECK, '');
    }
});

/* ------------------------------------------------------------- settings */

test('two saves at once are both kept', static function (): void {
    $held = Lock::acquire('config-write', 2); // leases count in whole seconds, so this is held for one at least
    ok($held !== false, 'somebody is saving');
    $started = microtime(true);
    Config::set('app.name', 'Waited');
    ok(microtime(true) - $started >= 0.9, 'the second one waits its turn');
    same('Waited', Config::str('app.name', ''), 'and is saved');
    Config::reset('app.name');
    if (DIRECTORY_SEPARATOR === '/') {
        Config::set('app.name', 'X');
        same('0660', substr(sprintf('%o', fileperms(CF_DATA . '/config.json')), -4), 'nobody else on the machine can read the tokens in it');
        Config::reset('app.name');
    }
});

test('a public address is an address', static function (): void {
    foreach ([
        'https://courses.example.com/' => 'https://courses.example.com',
        'HTTPS://Courses.Example.com/forge/' => 'https://courses.example.com/forge',
        'http://127.0.0.1:8080' => 'http://127.0.0.1:8080',
        'http://[::1]:8080/x' => 'http://[::1]:8080/x',
        'https://my_host.example' => 'https://my_host.example',
    ] as $typed => $kept) {
        same($kept, SafeUrl::webAddress($typed), $typed);
    }
    ok(in_array(SafeUrl::webAddress('https://bücher.example'), ['https://xn--bcher-kva.example', 'https://bücher.example'], true), 'an umlaut');
    foreach (['javascript://x', 'ftp://example.com', 'not a url', 'https://', 'https://a b', 'https://x.example/?a=1', 'https://u:p@x.example', '//x.example'] as $typed) {
        same(null, SafeUrl::webAddress($typed), $typed);
    }
    raises(static fn() => Settings::coerce('app.public_url', 'javascript://x'), 'the setting refuses it too');
});

test('a setting that was put back is not a changed one', static function (): void {
    // Reset writes the catalogue's default, and a value equal to the shipped
    // one is dropped. Where the file ships none, the row stayed "changed".
    foreach (Settings::catalogue() as $field) {
        if ($field['type'] !== 'secret') {
            ok(Config::shipped($field['key']) !== null, $field['key'] . ' is in config/defaults.json');
        }
    }
});

test('a profile with a list where a word belongs is refused with a reason', static function (): void {
    foreach ([
        ['ai' => [['id' => 'a', 'name' => ['x'], 'base_url' => 'https://api.example/v1']]],
        ['bookstack' => [['id' => 'b', 'base_url' => ['https://x']]]],
        ['models' => ['page' => ['model' => ['x']]]],
        ['language' => ['German']],
    ] as $data) {
        $e = raises(static fn() => Profiles::create('adm', 'P', $data), (string)json_encode($data));
        ok($e instanceof HttpException && $e->status() === 422, 'is a 422: ' . $e->getMessage());
    }
    $id = (int)Profiles::create('adm', 'P', ['concurrency' => 1e300, 'models' => ['page' => ['max_tokens' => 1e300]], 'bookstack' => [['id' => 'b', 'bookstackdev_id' => 1e300]]])['id'];
    $data = Profiles::data('adm', $id);
    same([12, 10_000_000, null], [$data['concurrency'], $data['models']['page']['max_tokens'], $data['bookstack'][0]['bookstackdev_id']], 'a number beyond all numbers is the largest there is');
});

test('a connection is never wider than what was asked for', static function (): void {
    Users::create('adm-conn', 'A-Passw0rd-conn', 'user', '');
    $me = Actor::make('adm-conn', 'x', Actor::ROLE_USER);
    foreach ([['admin'], ['readonly'], ['admin', 'nonsense']] as $scopes) {
        raises(static fn() => ConnectController::create(admRequest(['name' => 'c', 'scopes' => $scopes]), $me), implode(',', $scopes));
    }
    same(0, (int)Db::row("SELECT COUNT(*) AS n FROM mcp_clients WHERE username = 'adm-conn'")['n'], 'and nothing was created');
    ConnectController::create(admRequest(['name' => 'c', 'scopes' => ['tags', 'admin']]), $me);
    same('tags', (string)Db::row("SELECT scopes FROM mcp_clients WHERE username = 'adm-conn'")['scopes'], 'what it holds of it is what it gets');
});

test('the installation check does not miss prompts that were never meant to be', static function (): void {
    $report = Diagnostics::run();
    $text = (string)json_encode($report);
    ok(!str_contains($text, 'feature_course_research'), 'a switch of the process has no prompt pair');
    ok(!str_contains($text, '_on is missing') && !str_contains($text, '_off is missing'), 'and no other is missing one');
});

test('a session the host opened itself is one to sign in with', static function (): void {
    if (session_status() === PHP_SESSION_NONE && DIRECTORY_SEPARATOR === '/') {
        $code = 'require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; CourseForge\\Security\\Session::boot();'
            . ' echo strlen(CourseForge\\Security\\Session::csrf());';
        $said = (string)shell_exec('COURSEFORGE_DATA_DIR=' . escapeshellarg(CF_DATA) . ' ' . escapeshellarg(PHP_BINARY)
            . ' -d session.auto_start=1 -d session.save_path=' . escapeshellarg(sys_get_temp_dir()) . ' -r ' . escapeshellarg($code) . ' 2>&1');
        same('36', trim($said), 'it has the token every form sends back');
    }
});

test('the cookie reaches a browser that knows another address', static function (): void {
    $was = $_SERVER['SCRIPT_NAME'] ?? '';
    $path = static fn(): string => (new ReflectionMethod(Session::class, 'cookieParams'))->invoke(null)['path'];
    try {
        $_SERVER['SCRIPT_NAME'] = '/forge/api/index.php';
        same('/forge/', $path(), 'its own folder');
        Config::set('app.public_url', 'https://courses.example/forge');
        same('/forge/', $path(), 'which is what the public address says');
        Config::set('app.public_url', 'https://courses.example');
        same('/', $path(), 'the whole host, behind a proxy that hides the folder');
    } finally {
        $_SERVER['SCRIPT_NAME'] = $was;
        Config::reset('app.public_url');
    }
});

test('a course that goes takes its batch at the provider with it', static function (): void {
    $id = (int)Projects::create('adm', 'With a batch', 'T', null)['id'];
    Db::run("INSERT INTO batch_jobs (username, project_id, mode, status, model, remote_id, created_at, updated_at) VALUES ('adm', ?, 'batch', 'running', 'm:batch', 'b_1', 1, 1)", [$id]);
    $notes = Projects::delete('adm', $id);
    // No profile, so the provider cannot be asked: said, and the course goes.
    ok(count($notes) === 1 && str_contains($notes[0], 'could not be stopped at the provider'), 'what runs on is said: ' . implode(' ', $notes));
    same([], Runs::open('adm'), 'and nothing is left behind');
});
