<?php
/**
 * A table whose alignment row was drawn with dashes is still a table.
 *
 * GitHub-flavoured Markdown recognises a table by the row under its header,
 * and only hyphen-minus makes that row: `| – | – | – |` with en dashes is text,
 * and the table above it is printed as lines of pipes - in the preview and in
 * BookStack alike. A model, a pasted text or a typographer's pass can draw the
 * row that way, because to the eye it is the same one.
 *
 * So the row is put right on the way out (Markdown::repairTables() through
 * AutoLinker::apply() for BookStack, assets/js/core/tables.js for the preview,
 * both held to tools/table-fixtures.json), the stored text stays as written,
 * and the punctuation pass no longer touches an alignment row of any shape.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use CourseForge\Domain\AutoLinker;
use CourseForge\Domain\LinkIndex;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Publish\BookStackClient;
use CourseForge\Publish\Publisher;
use CourseForge\Publish\Targets;
use CourseForge\Support\Db;
use CourseForge\Support\Markdown;
use CourseForge\Support\Typography;

/** The page as it was reported: an alignment row of en dashes. */
const TABLES_REPORTED = "Vorher ein Satz.\n\n"
    . "| Merkmal | Lifetime Access (heute kaufbar) | Agency Plan (coming soon) |\n"
    . "| \u{2013} | \u{2013} | \u{2013} |\n"
    . "| Zahlmodell | Einmalzahlung, kein Abo | jährliche Erneuerung |\n"
    . "| Anzahl Projekte | unbegrenzt | 10 |\n";

/** A wiki in memory that keeps what it is sent. */
final class TablesWiki extends BookStackClient
{
    /** @var array<string,array<int,array<string,mixed>>> */
    public array $store = ['books' => [], 'chapters' => [], 'pages' => []];
    private int $next = 700;

    public function __construct()
    {
        parent::__construct('https://tables.test', 'id', 'secret');
    }

    protected function get(string $type, int $id): ?array
    {
        return $this->store[$type][$id] ?? null;
    }

    protected function call(string $method, string $path, mixed $payload = null): array
    {
        if ($method === 'POST' && preg_match('#^/(books|chapters|pages)$#', $path, $m) === 1) {
            $id = ++$this->next;
            return $this->store[$m[1]][$id] = ['id' => $id, 'slug' => $m[1] . '-' . $id] + (array)$payload;
        }
        if ($method === 'PUT' && preg_match('#^/(books|chapters|pages)/(\d+)$#', $path, $m) === 1) {
            $id = (int)$m[2];
            return $this->store[$m[1]][$id] = array_merge($this->store[$m[1]][$id] ?? ['id' => $id], (array)$payload);
        }
        return [];
    }
}

/** A course with one written page, publishing to one TablesWiki. @return array{int,int,TablesWiki} project, page, wiki */
function tablesCourse(string $owner, string $content): array
{
    $wiki = new TablesWiki();
    Publisher::$clientFactory = static fn(array $credentials, string $instanceId): BookStackClient => $wiki;
    $profile = Profiles::create($owner, 'tables ' . bin2hex(random_bytes(3)), ['bookstack' => [
        ['id' => 'wiki', 'name' => 'Wiki', 'base_url' => 'https://tables.test', 'token_id' => 'a', 'token_secret' => 'b'],
    ]]);
    Db::run(
        'INSERT INTO projects (username, profile_id, name, topic, book_title, book_desc, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)',
        [$owner, (int)$profile['id'], 'Tabellen ' . bin2hex(random_bytes(3)), 'testing', 'Ein Buch', 'Eine Beschreibung.', time(), time()]
    );
    $projectId = Db::lastId();
    Db::run('INSERT INTO chapters (project_id, idx, title, description) VALUES (?,?,?,?)', [$projectId, 0, 'Kapitel', 'Über das Kapitel']);
    $chapterId = Db::lastId();
    Db::run(
        'INSERT INTO pages (project_id, chapter_id, idx, title, content, status, updated_at) VALUES (?,?,?,?,?,?,?)',
        [$projectId, $chapterId, 0, 'Preise', $content, 'generated', time()]
    );
    $pageId = Db::lastId();
    Targets::replaceAll($owner, $projectId, [['instance_id' => 'wiki']]);
    Projects::resyncStructure($owner, $projectId);
    return [$projectId, $pageId, $wiki];
}

/* ---------------------------------------------------------------- the rule */

test('the server repairs every case the preview is held to, and a second pass changes nothing', static function (): void {
    $fixtures = json_decode((string)file_get_contents(CF_ROOT . '/tools/table-fixtures.json'), true);
    ok(is_array($fixtures) && count($fixtures) >= 10, 'tools/table-fixtures.json holds the cases');
    foreach ($fixtures as $case) {
        $got = Markdown::repairTables($case['input']);
        same($case['expected'], $got, $case['name']);
        same($got, Markdown::repairTables($got), $case['name'] . ' - and again');
    }
});

/* ------------------------------------------------------------- the way out */

test('a table drawn with dashes goes out as a table, and the stored page keeps what was written', static function (): void {
    [$projectId, $pageId, $wiki] = tablesCourse('tables-out', TABLES_REPORTED);

    $applied = AutoLinker::apply(TABLES_REPORTED, LinkIndex::forProject($projectId), $pageId);
    ok(str_contains($applied['content'], "\n| --- | --- | --- |\n"), 'the way out has the row of hyphens, with no marker on the page at all');

    Publisher::open('tables-out', $projectId)->push('all');
    $sent = array_values($wiki->store['pages'])[0]['markdown'] ?? '';
    ok(str_contains($sent, "\n| --- | --- | --- |\n"), 'BookStack is sent a table it can read');
    ok(!str_contains($sent, "| \u{2013} |"), 'and not the row of dashes');
    same(TABLES_REPORTED, (string)Db::row('SELECT content FROM pages WHERE id = ?', [$pageId])['content'], 'the stored text is untouched');
    same(0, Projects::tree('tables-out', $projectId)['stats']['dirty'], 'and the page is in sync after the push');
});

test('a page pushed with the broken row before this release shows as out of sync, so one push mends the wiki', static function (): void {
    [$projectId, $pageId] = tablesCourse('tables-before', TABLES_REPORTED);
    Publisher::open('tables-before', $projectId)->push('all');

    // What a push before the repair recorded: the fingerprint of the page with
    // its row of dashes, as it went to the wiki then.
    $target = (int)Targets::all($projectId)[0]['id'];
    Db::run('UPDATE publish_items SET pushed_hash = ? WHERE target_id = ? AND page_id = ?',
        [Pages::pushHash('Preise', TABLES_REPORTED, []), $target, $pageId]);
    Db::run('UPDATE pages SET pushed_hash = ? WHERE id = ?', [Pages::pushHash('Preise', TABLES_REPORTED, []), $pageId]);

    $tree = Projects::tree('tables-before', $projectId);
    same(1, $tree['stats']['dirty'], 'the page the wiki has without its table is out of sync');

    Publisher::open('tables-before', $projectId)->push('all');
    same(0, Projects::tree('tables-before', $projectId)['stats']['dirty'], 'and the next push puts it right');
});

/* ------------------------------------------------------- the punctuation pass */

test('the punctuation pass leaves an alignment row of any shape alone, and still sets the prose around it', static function (): void {
    foreach ([
        '| --- | --- | --- |',
        '| - | - | - |',
        '|:---|:-:|---:|',
        '--- | --- | ---',
        '- | - | -',
        ':--- | --- | ---:',
        "| \u{2014} | \u{2014} | \u{2014} |",
        "| \u{2013} | \u{2013} | \u{2013} |",
    ] as $row) {
        $markdown = "| A | B | C |\n" . $row . "\n| x - y | \"z\" | 1990-2000 |\n\nEin Satz - mit Strich.";
        $lines = explode("\n", Typography::apply($markdown, 'de'));
        same($row, $lines[1], json_encode($row, JSON_UNESCAPED_UNICODE) . ' is not typeset');
        same("| x \u{2013} y | \u{201E}z\u{201C} | 1990\u{2013}2000 |", $lines[2], 'the cells under it still are');
        same("Ein Satz \u{2013} mit Strich.", $lines[4], 'and so is the prose');
    }
});

test('a rule drawn as - - - stays a rule', static function (): void {
    foreach (['- - -', '-  -  -', ' - - - -'] as $rule) {
        $out = Typography::apply("Oben.\n\n" . $rule . "\n\nUnten - weiter.", 'de');
        same(["Oben.", '', $rule, '', "Unten \u{2013} weiter."], explode("\n", $out), json_encode($rule) . ' is left as it is');
    }
});

test('the reported page, typeset and sent, is a table from end to end', static function (): void {
    $typeset = Typography::apply(str_replace("| \u{2013} | \u{2013} | \u{2013} |", '| --- | --- | --- |', TABLES_REPORTED), 'de');
    ok(str_contains($typeset, "\n| --- | --- | --- |\n"), 'a row written with hyphens survives the punctuation pass');
    $repaired = Markdown::repairTables(Typography::apply(TABLES_REPORTED, 'de'));
    ok(str_contains($repaired, "\n| --- | --- | --- |\n"), 'and one written with dashes comes out of both as hyphens');
});
