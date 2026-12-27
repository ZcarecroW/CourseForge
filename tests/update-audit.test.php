<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Updates that go wrong, and what is left afterwards.
 *
 * The whole of an update is tried outside this suite, against a stand-in for
 * GitHub, on a disk that fills up, in a process that is killed, in a directory
 * PHP may not write to. What can be asked in here is what each of those showed.
 */

use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\Meta;
use CourseForge\Update\Archive;
use CourseForge\Update\GitHub;
use CourseForge\Update\Release;
use CourseForge\Update\Updater;

/** Stores a release the way a successful check does. */
function uaRelease(string $version, string $repository = '', string $channel = ''): void
{
    $release = Release::fromApi(['tag_name' => 'v' . $version, 'assets' => [], 'zipball_url' => 'https://api.github.com/repos/a/b/zipball/v' . $version]);
    Meta::set(GitHub::META_LATEST, (string)json_encode(
        ($repository !== '' ? ['repository' => $repository, 'channel' => $channel ?: GitHub::channel()] : []) + $release->toArray()
    ));
    Meta::set(GitHub::META_CHECKED, (string)time());
    Meta::set(GitHub::META_ATTEMPT, (string)time());
    Meta::set(GitHub::META_ERROR, '');
}

test('going back rewrites what is different and leaves the rest alone', static function (): void {
    $dir = sys_get_temp_dir() . '/cf-update-audit-' . bin2hex(random_bytes(4));
    Archive::ensureDirectory($dir . '/src');
    try {
        file_put_contents($dir . '/src/same.php', '<?php // same');
        file_put_contents($dir . '/src/changed.php', '<?php // old!');
        file_put_contents($dir . '/src/gone.php', '<?php // gone');
        Archive::pack($dir . '/backup.zip', $dir, ['src/same.php', 'src/changed.php', 'src/gone.php']);
        file_put_contents($dir . '/src/changed.php', '<?php // new!'); // the same length
        unlink($dir . '/src/gone.php');
        touch($dir . '/src/same.php', 1000000000);
        clearstatcache();

        $written = Archive::unpack($dir . '/backup.zip', $dir);
        sort($written);
        clearstatcache();
        same(['src/changed.php', 'src/gone.php'], $written, 'two files needed it');
        same(1000000000, filemtime($dir . '/src/same.php'), 'the third was not touched, so it cannot fail either');
        same('<?php // old!', file_get_contents($dir . '/src/changed.php'), 'and the content is the old one');
    } finally {
        Archive::remove($dir);
    }
});

test('a release found in one repository is not offered in another', static function (): void {
    uaRelease('99.1.0', GitHub::repository());
    same('99.1.0', GitHub::cached()?->version, 'from the repository that is configured');
    Config::set('updates.repository', 'somebody/a-fork');
    try {
        same(null, GitHub::cached(), 'not after moving to a fork');
        uaRelease('99.1.0');
        same('99.1.0', GitHub::cached()?->version, 'one stored by an older version is taken as it was');
    } finally {
        Config::reset('updates.repository');
    }
    uaRelease('99.1.0', GitHub::repository(), 'prerelease');
    same(null, GitHub::cached(), 'nor one from the other channel');
});

test('the scheduler installs nothing on an old answer, and nothing that was rolled back', static function (): void {
    Config::setMany(['updates.auto_install' => true, 'updates.auto_time' => '00:00', 'updates.timezone' => 'UTC']);
    try {
        uaRelease('99.1.0', GitHub::repository());
        Meta::set(GitHub::META_CHECKED, '0');
        Meta::set(GitHub::META_ERROR, 'GitHub could not be reached.');
        $report = Updater::scheduled();
        ok(!$report['installed'] && str_contains($report['note'], 'check failed'), 'the check failed: ' . $report['note']);

        uaRelease('99.1.0', GitHub::repository());
        Meta::set('updates.went_back_from', '99.1.0');
        $report = Updater::scheduled();
        ok(!$report['installed'] && str_contains($report['note'], 'rolled back on this installation'), 'it was rolled back: ' . $report['note']);
        same('99.1.0', Updater::schedule()['went_back_from'], 'and the screen can say so');
    } finally {
        foreach (['updates.auto_install', 'updates.auto_time', 'updates.timezone'] as $key) {
            Config::reset($key);
        }
        foreach (['updates.went_back_from', GitHub::META_LATEST, GitHub::META_ERROR, GitHub::META_CHECKED, GitHub::META_ATTEMPT] as $key) {
            Meta::set($key, '');
        }
    }
});

test('an update that was killed does not run for ever', static function (): void {
    Db::run("INSERT INTO update_history (started_at, from_version, to_version, channel, status, \"trigger\", actor) VALUES (?, '1', '2', 'stable', 'running', 'manual', 'x')", [time()]);
    $row = Updater::history(1)[0];
    same('failed', $row['status'], 'nobody holds the lease, so nobody is running it');
    ok(str_contains((string)$row['error'], 'Cut off'), 'and it says what happened: ' . $row['error']);

    $begin = new ReflectionMethod(Updater::class, 'begin');
    $begin->invoke(null, '2', '3', 'stable', 'manual', 'x');
    same(1, (int)Db::row("SELECT COUNT(*) AS n FROM update_history WHERE status = 'running'")['n'], 'the next one writes it down');
    Db::run('DELETE FROM update_history');
});

test('asking about a path the host fences off is no error', static function (): void {
    // What api/index.php does with a warning, under the open_basedir a hosting
    // panel gives every site: PHP's own binary is outside it.
    $code = 'set_error_handler(static function (int $s, string $m): bool { if (!(error_reporting() & $s)) { return false; } throw new ErrorException($m); });'
        . ' require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' (new ReflectionMethod(CourseForge\\Update\\Updater::class, "phpBinary"))->invoke(null);'
        . ' unlink((new ReflectionMethod(CourseForge\\Update\\Updater::class, "spool"))->invoke(null, "<?php")); echo "fine";';
    $fence = dirname(__DIR__) . PATH_SEPARATOR . CF_DATA;
    @mkdir(CF_DATA . '/updates', 0770, true);
    $command = 'COURSEFORGE_DATA_DIR=' . escapeshellarg(CF_DATA) . ' ' . escapeshellarg(PHP_BINARY)
        . ' -d open_basedir=' . escapeshellarg($fence) . ' -r ' . escapeshellarg($code);
    if (DIRECTORY_SEPARATOR === '/') {
        $said = trim((string)shell_exec($command . ' 2>&1'));
        same('fine', $said, 'the update goes on without the deep check');
    }
});

test('a host that switched a function off gets an answer and not an Error', static function (): void {
    $code = 'require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' CourseForge\\Support\\Runtime::beginLongRequest(); echo count(CourseForge\\Support\\Php::inspect()["settings"]) > 5 ? "a" : "b";'
        . ' echo @disk_free_space("/") === false ? "c" : "d"; echo getenv("COURSEFORGE_DATA_DIR") === false ? "e" : "f";';
    $off = 'set_time_limit,ignore_user_abort,ini_get_all,ini_set,disk_free_space,getenv,chmod,error_log';
    $command = 'COURSEFORGE_DATA_DIR=' . escapeshellarg(CF_DATA) . ' ' . escapeshellarg(PHP_BINARY)
        . ' -d variables_order=EGPCS -d disable_functions=' . $off . ' -r ' . escapeshellarg($code);
    if (DIRECTORY_SEPARATOR === '/') {
        same('acf', trim((string)shell_exec($command . ' 2>&1')), 'each says no in the way the real one would');

        $command = escapeshellarg(PHP_BINARY) . ' -d disable_functions=mb_strlen,ctype_digit ' . escapeshellarg(dirname(__DIR__) . '/tools/diagnose.php');
        $said = trim((string)shell_exec($command . ' 2>&1'));
        ok(str_contains($said, 'missing mbstring, ctype'), 'a missing extension is named: ' . mb_substr($said, 0, 200));
    }
});
