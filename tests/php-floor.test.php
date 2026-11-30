<?php
/**
 * The PHP floor, and the updater that respects it.
 *
 * Since 5.5 the floor is 8.5.13: the first 8.5 with the fixes for the critical
 * PHP vulnerabilities of 21 October and 19 November 2026. Below it the
 * installation check fails, and a release that declares a floor above the
 * running PHP is refused by the updater before a single file is touched.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use CourseForge\Support\Diagnostics;
use CourseForge\Update\Updater;

/** A staged release directory whose Diagnostics.php declares $source. */
function floorStage(string $source): string
{
    $root = sys_get_temp_dir() . '/cf-floor-' . bin2hex(random_bytes(4));
    mkdir($root . '/src/Support', 0770, true);
    file_put_contents($root . '/src/Support/Diagnostics.php', $source);
    return $root;
}

function floorUnstage(string $root): void
{
    @unlink($root . '/src/Support/Diagnostics.php');
    @rmdir($root . '/src/Support');
    @rmdir($root . '/src');
    @rmdir($root);
}

/** Calls the private refusal with a log that keeps what it is told. */
function floorAssert(string $root, array &$lines): void
{
    (new ReflectionMethod(Updater::class, 'assertRunsOnThisPhp'))->invoke(
        null,
        $root,
        static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }
    );
}

test('the floor is the first 8.5 with the October and November 2026 security fixes', function () {
    same(80513, Diagnostics::PHP_FLOOR, 'the floor as PHP_VERSION_ID');
    same('8.5.13', Diagnostics::PHP_FLOOR_LABEL, 'and as people write it');
    $parts = array_map('intval', explode('.', Diagnostics::PHP_FLOOR_LABEL));
    same(Diagnostics::PHP_FLOOR, $parts[0] * 10000 + $parts[1] * 100 + $parts[2], 'the two agree');
});

test('the installation check fails below the floor and passes above it', function () {
    $report = Diagnostics::run();
    $check = null;
    foreach ($report['sections'] as $section) {
        foreach ($section['checks'] as $candidate) {
            if (($candidate['key'] ?? '') === 'php_version') {
                $check = $candidate;
            }
        }
    }
    ok($check !== null, 'there is a php_version check');
    $expected = PHP_VERSION_ID >= Diagnostics::PHP_FLOOR ? 'ok' : 'fail';
    same($expected, $check['status'] ?? null, 'and it says ' . $expected . ' on PHP ' . PHP_VERSION);
    if ($expected === 'fail') {
        ok(str_contains((string)($check['hint'] ?? ''), 'CVE-2026-109618'), 'and names the vulnerability');
    }
});

test('the updater reads the floor a staged release declares, as text', function () {
    $root = floorStage("<?php\nfinal class Diagnostics {\n    public const PHP_FLOOR = 80513;\n}\n");
    try {
        same(80513, Updater::stagedPhpFloor($root), 'the declared floor is read');
    } finally {
        floorUnstage($root);
    }

    $root = floorStage("<?php\nfinal class Diagnostics {}\n");
    try {
        same(null, Updater::stagedPhpFloor($root), 'a release that declares none gives null');
    } finally {
        floorUnstage($root);
    }

    same(null, Updater::stagedPhpFloor(sys_get_temp_dir() . '/cf-floor-missing'), 'and so does a missing file');
});

test('a release that needs a newer PHP is refused before anything is changed', function () {
    $root = floorStage("<?php\nfinal class Diagnostics {\n    public const PHP_FLOOR = 999999;\n}\n");
    $lines = [];
    try {
        $e = raises(static function () use ($root, &$lines): void {
            floorAssert($root, $lines);
        }, 'a floor of 99.99.99 is refused');
        ok(str_contains($e->getMessage(), '99.99.99'), 'the message names the floor - got: ' . $e->getMessage());
        ok(str_contains($e->getMessage(), PHP_VERSION), 'and the PHP this server runs');
        ok(str_contains($e->getMessage(), 'Nothing has been changed'), 'and that nothing was touched');
    } finally {
        floorUnstage($root);
    }
});

test('a release whose floor this PHP meets goes through, and says so', function () {
    $root = floorStage("<?php\nfinal class Diagnostics {\n    public const PHP_FLOOR = 80100;\n}\n");
    $lines = [];
    try {
        floorAssert($root, $lines);
        ok(count($lines) === 1 && str_contains($lines[0], '8.1.0'), 'one log line naming the floor');
    } finally {
        floorUnstage($root);
    }
});

test('the release itself declares the floor in the form the updater reads', function () {
    same(Diagnostics::PHP_FLOOR, Updater::stagedPhpFloor(CF_ROOT), 'this tree, staged as it is, reads back');
});
