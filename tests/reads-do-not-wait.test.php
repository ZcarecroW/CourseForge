<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Looking at something must not wait for somebody who is writing.
 *
 * SQLite has one writer at a time, and an UPDATE asks to be that writer whether
 * or not it finds a row. Two of them ran on plain reads - one on every request,
 * one whenever a course was opened - so a page of the application took as long
 * to open as the longest write that was going on, up to the fifteen seconds a
 * connection is willing to wait.
 */

use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Support\Db;
use CourseForge\Support\Request;

test('opening a course does not ask for the write lock', static function (): void {
    $project = Projects::create('reader', 'R', 'T', null);
    $id = (int)$project['id'];
    Projects::applyStructure($project, "# R\n\nB.\n\n1. One\n   C.\n   1. First\n      s");

    $file = (string)Db::pdo()->query('PRAGMA database_list')->fetch()['file'];
    $writer = new PDO('sqlite:' . $file);
    $writer->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $writer->exec('BEGIN IMMEDIATE');
    Db::pdo()->exec('PRAGMA busy_timeout = 1'); // whoever asks for the lock is told no at once
    try {
        (new ReflectionMethod(Db::class, 'migrate'))->invoke(null, Db::pdo());
        same('R', (string)Projects::tree('reader', $id)['name'], 'the course opens');
        ok(count(Projects::all('reader')) === 1, 'and so does the list');
        Profiles::all('reader');
    } finally {
        $writer->exec('ROLLBACK');
        Db::pdo()->exec('PRAGMA busy_timeout = 15000');
    }

    // What the two statements are there for still happens.
    $page = (int)Pages::outline($id)[0]['id'];
    Db::run("UPDATE pages SET status = 'generating', updated_at = 1 WHERE id = ?", [$page]);
    same('error', Projects::tree('reader', $id)['chapters'][0]['pages'][0]['status'], 'a page whose writing was cut off is still found');
    Db::run(
        "INSERT INTO invites (code_hash, role, issued_by, created_at, expires_at, used_by, used_at, uses, max_uses) VALUES ('reads-1', 'user', 'x', 1, 0, 'someone', 5, 0, 1)"
    );
    (new ReflectionMethod(Db::class, 'migrate'))->invoke(null, Db::pdo());
    same(1, (int)Db::row("SELECT uses FROM invites WHERE code_hash = 'reads-1'")['uses'], 'and so is an invite of an older version');
    Db::run("DELETE FROM invites WHERE code_hash = 'reads-1'");
});

test('an address with a list where a route belongs is no route, and no error', static function (): void {
    $was = [$_GET, $_SERVER];
    try {
        $_GET = ['r' => ['projects']];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/index.php?r[]=projects', 'SCRIPT_NAME' => '/api/index.php'] + $_SERVER;
        same('', Request::capture()->path, 'nothing is asked for');
    } finally {
        [$_GET, $_SERVER] = $was;
    }
});
