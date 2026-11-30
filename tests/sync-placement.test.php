<?php
/**
 * "Out of sync" covers where an item stands, not only what it says.
 *
 * Since 5.5 a page moved to another chapter, and anything reordered, is pushed
 * to BookStack - the publisher reads where the wiki has it and compares. The
 * badges and counters only knew the fingerprint of the text, though, so they
 * went on saying "up to date" about exactly the items the next push was going
 * to write. A push now records the chapter a page was sent to and the priority
 * every item was sent with, and an item that stands elsewhere is out of sync.
 *
 * Rows pushed before that was recorded carry NULL, which must read as "not
 * known" - an upgrade cannot be allowed to light up every published course.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Structure;
use CourseForge\Publish\BookStackClient;
use CourseForge\Publish\Publisher;
use CourseForge\Publish\Targets;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;

/* ----------------------------------------------------------------- fixtures */

/** A wiki in memory that answers a read with what it was last sent, chapter and priority included. */
final class PlacementWiki extends BookStackClient
{
    /** @var array<string,array<int,array<string,mixed>>> */
    public array $store = ['books' => [], 'chapters' => [], 'pages' => []];
    public int $writes = 0;
    private int $next = 500;

    public function __construct(string $label)
    {
        parent::__construct('https://' . $label . '.test', 'id', 'secret');
    }

    protected function get(string $type, int $id): ?array
    {
        return $this->store[$type][$id] ?? null;
    }

    protected function call(string $method, string $path, mixed $payload = null): array
    {
        $this->writes++;
        if ($method === 'POST' && preg_match('#^/(books|chapters|pages)$#', $path, $m) === 1) {
            $id = ++$this->next;
            return $this->store[$m[1]][$id] = ['id' => $id, 'slug' => $m[1] . '-' . $id] + (array)$payload;
        }
        if ($method === 'PUT' && preg_match('#^/(books|chapters|pages)/(\d+)$#', $path, $m) === 1) {
            $id = (int)$m[2];
            return $this->store[$m[1]][$id] = array_merge(
                $this->store[$m[1]][$id] ?? ['id' => $id, 'slug' => $m[1] . '-' . $id],
                (array)$payload
            );
        }
        return [];
    }
}

/** The wikis by instance id, handed to the publisher instead of real clients. */
final class PlacementWikis
{
    /** @var array<string,PlacementWiki> */
    public static array $by = [];
}

/**
 * A course with one chapter per key and one written page per title, publishing
 * to the named wikis. Chapter descriptions are "About <title>", which is what
 * placementOutline() writes back, so an outline that only moves things changes
 * no fingerprint.
 *
 * @param array<string,array<int,string>> $chapters
 * @param string[] $instances
 */
function placementCourse(string $owner, array $chapters, array $instances = ['alpha']): int
{
    PlacementWikis::$by = [];
    $bookstack = [];
    foreach ($instances as $instance) {
        $bookstack[] = ['id' => $instance, 'name' => ucfirst($instance), 'base_url' => 'https://' . $instance . '.test', 'token_id' => 'a', 'token_secret' => 'b'];
        PlacementWikis::$by[$instance] = new PlacementWiki($instance);
    }
    Publisher::$clientFactory = static fn(array $credentials, string $instanceId): BookStackClient =>
        PlacementWikis::$by[$instanceId] ?? throw HttpException::unprocessable('No wiki called ' . $instanceId);

    $profile = Profiles::create($owner, 'wikis ' . bin2hex(random_bytes(3)), ['bookstack' => $bookstack]);
    Db::run(
        'INSERT INTO projects (username, profile_id, name, topic, book_title, book_desc, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)',
        [$owner, (int)$profile['id'], 'Course ' . bin2hex(random_bytes(3)), 'testing', 'A book', 'A description.', time(), time()]
    );
    $projectId = Db::lastId();
    $ci = 0;
    foreach ($chapters as $chapterTitle => $pageTitles) {
        Db::run('INSERT INTO chapters (project_id, idx, title, description) VALUES (?,?,?,?)', [$projectId, $ci++, $chapterTitle, 'About ' . $chapterTitle]);
        $chapterId = Db::lastId();
        foreach (array_values($pageTitles) as $pi => $pageTitle) {
            Db::run(
                'INSERT INTO pages (project_id, chapter_id, idx, title, content, status, updated_at) VALUES (?,?,?,?,?,?,?)',
                [$projectId, $chapterId, $pi, $pageTitle, 'Text of ' . $pageTitle . '.', 'generated', time()]
            );
        }
    }
    Targets::replaceAll($owner, $projectId, array_map(static fn(string $i): array => ['instance_id' => $i], $instances));
    Projects::resyncStructure($owner, $projectId);
    return $projectId;
}

/**
 * Applies an outline that has the same chapters and pages, in a new order.
 *
 * @param array<string,array<int,string>> $chapters
 */
function placementOutline(string $owner, int $projectId, array $chapters): void
{
    $outline = [];
    foreach ($chapters as $title => $pages) {
        $outline[] = [
            'title' => $title,
            'description' => 'About ' . $title,
            'pages' => array_map(static fn(string $page): array => ['title' => $page], $pages),
        ];
    }
    Projects::applyStructure(Projects::require($owner, $projectId), Structure::toMarkdown('A book', 'A description.', $outline));
}

function placementPush(string $owner, int $projectId, ?array $targetIds = null): void
{
    Publisher::open($owner, $projectId, $targetIds)->push('all');
}

function placementPageId(int $projectId, string $title): int
{
    return (int)(Db::row('SELECT id FROM pages WHERE project_id = ? AND title = ?', [$projectId, $title])['id'] ?? 0);
}

function placementChapterId(int $projectId, string $title): int
{
    return (int)(Db::row('SELECT id FROM chapters WHERE project_id = ? AND title = ?', [$projectId, $title])['id'] ?? 0);
}

/** @return array<string,array<string,mixed>> every page of the tree, by title */
function placementPages(array $tree): array
{
    $out = [];
    foreach ($tree['chapters'] as $chapter) {
        foreach ($chapter['pages'] as $page) {
            $out[(string)$page['title']] = $page;
        }
    }
    return $out;
}

/** @return array<string,array<string,mixed>> every chapter of the tree, by title */
function placementChapters(array $tree): array
{
    $out = [];
    foreach ($tree['chapters'] as $chapter) {
        $out[(string)$chapter['title']] = $chapter;
    }
    return $out;
}

/** @return array<int,array<string,mixed>> what one destination has on record, in a stable order */
function placementRecord(int $targetId): array
{
    return Db::rows('SELECT * FROM publish_items WHERE target_id = ? ORDER BY id', [$targetId]);
}

/* -------------------------------------------------------------------- moves */

test('a page moved to another chapter is out of sync until the next push, and in sync after it', static function (): void {
    $projectId = placementCourse('place-move', ['Kapitel A' => ['Seite 1', 'Seite 2'], 'Kapitel B' => ['Seite 3']]);
    $wiki = PlacementWikis::$by['alpha'];
    $target = (int)Targets::all($projectId)[0]['id'];
    $moved = placementPageId($projectId, 'Seite 2');

    try {
        placementPush('place-move', $projectId);
        same(0, Projects::tree('place-move', $projectId)['stats']['dirty'], 'a first push leaves nothing out of sync');
        $item = Targets::item($target, 'page', $moved);
        same(placementChapterId($projectId, 'Kapitel A'), (int)$item['pushed_chapter_id'], 'the push records the chapter the page went to');
        same(2, (int)$item['pushed_priority'], 'and its place in it');

        placementOutline('place-move', $projectId, ['Kapitel A' => ['Seite 1'], 'Kapitel B' => ['Seite 3', 'Seite 2']]);
        $tree = Projects::tree('place-move', $projectId);
        $pages = placementPages($tree);
        same(true, $pages['Seite 2']['dirty'], 'the moved page is out of sync before anything is pushed');
        same(false, $pages['Seite 1']['dirty'], 'the page that stayed first in its chapter is not');
        same(false, $pages['Seite 3']['dirty'], 'nor the page it was put behind');
        same(1, $tree['stats']['dirty'], 'the course counts one page to push');
        same(1, $tree['targets'][0]['stats']['pages_dirty'], 'and so does the destination');
        same(true, $tree['targets'][0]['outstanding'], 'which has work waiting');
        same(true, Pages::detail($projectId, $moved)['dirty'], 'the editor says so too, from the mirrored columns');

        $wiki->writes = 0;
        placementPush('place-move', $projectId);
        same(1, $wiki->writes, 'the push writes the move and nothing else');
        $tree = Projects::tree('place-move', $projectId);
        same(false, placementPages($tree)['Seite 2']['dirty'], 'after the push the page is in sync');
        same(0, $tree['stats']['dirty'], 'the course counts nothing to push');
        same(0, $tree['targets'][0]['stats']['pages_dirty'], 'nor does the destination');
        same(false, $tree['targets'][0]['outstanding'], 'which has no work waiting');
        same(false, Pages::detail($projectId, $moved)['dirty'], 'and the editor agrees');

        $before = placementRecord($target);
        $wiki->writes = 0;
        placementPush('place-move', $projectId);
        same(0, $wiki->writes, 'a push with nothing changed writes nothing to the wiki');
        same($before, placementRecord($target), 'and changes nothing on record');
        same(0, Projects::tree('place-move', $projectId)['stats']['dirty'], 'and leaves nothing out of sync');
    } finally {
        Publisher::$clientFactory = null;
    }
});

test('a reorder of pages or chapters is out of sync until the next push', static function (): void {
    $projectId = placementCourse('place-order', ['Erstes' => ['P1', 'P2'], 'Zweites' => ['P3']]);
    $wiki = PlacementWikis::$by['alpha'];

    try {
        placementPush('place-order', $projectId);
        placementOutline('place-order', $projectId, ['Zweites' => ['P3'], 'Erstes' => ['P2', 'P1']]);

        $tree = Projects::tree('place-order', $projectId);
        $pages = placementPages($tree);
        $chapters = placementChapters($tree);
        same(true, $pages['P1']['dirty'], 'P1, now second, is out of sync');
        same(true, $pages['P2']['dirty'], 'P2, now first, is out of sync');
        same(false, $pages['P3']['dirty'], 'P3 is still first in its chapter');
        same(true, $chapters['Erstes']['dirty'], 'the chapter that went down is out of sync');
        same(true, $chapters['Zweites']['dirty'], 'and the one that came up');
        same(2, $tree['targets'][0]['stats']['chapters_dirty'], 'the destination counts both chapters');
        same(2, $tree['targets'][0]['stats']['pages_dirty'], 'and both pages');
        same(2, $tree['stats']['dirty'], 'and so does the course');

        // With the destination switched off nothing is folded, and the rows'
        // own columns - the mirror of the first destination - answer alone.
        Targets::replaceAll('place-order', $projectId, [['instance_id' => 'alpha', 'enabled' => false]]);
        $tree = Projects::tree('place-order', $projectId);
        same(true, placementChapters($tree)['Erstes']['dirty'], 'the chapter\'s mirrored columns say it moved');
        same(true, placementPages($tree)['P1']['dirty'], 'and so do the page\'s');
        same(false, placementPages($tree)['P3']['dirty'], 'but not about the page that stayed');
        Targets::replaceAll('place-order', $projectId, [['instance_id' => 'alpha']]);

        placementPush('place-order', $projectId);
        $tree = Projects::tree('place-order', $projectId);
        foreach (placementChapters($tree) as $title => $chapter) {
            same(false, $chapter['dirty'], 'chapter ' . $title . ' is in sync after the push');
        }
        foreach (placementPages($tree) as $title => $page) {
            same(false, $page['dirty'], 'page ' . $title . ' is in sync after the push');
        }
        same(0, $tree['targets'][0]['stats']['chapters_dirty'], 'the destination counts no chapter to push');
        same(0, $tree['targets'][0]['stats']['pages_dirty'], 'and no page');

        $wiki->writes = 0;
        placementPush('place-order', $projectId);
        same(0, $wiki->writes, 'a push with nothing changed writes nothing');
    } finally {
        Publisher::$clientFactory = null;
    }
});

test('each destination says what it holds: a move pushed to one wiki is still out of sync in the other', static function (): void {
    $projectId = placementCourse('place-two', ['Kapitel A' => ['Seite 1', 'Seite 2'], 'Kapitel B' => ['Seite 3']], ['alpha', 'beta']);
    [$alpha, $beta] = array_map(static fn(array $t): int => (int)$t['id'], Targets::all($projectId));

    try {
        placementPush('place-two', $projectId);
        placementOutline('place-two', $projectId, ['Kapitel A' => ['Seite 1'], 'Kapitel B' => ['Seite 3', 'Seite 2']]);
        placementPush('place-two', $projectId, [$alpha]);

        $tree = Projects::tree('place-two', $projectId);
        $stats = [];
        foreach ($tree['targets'] as $described) {
            $stats[(int)$described['id']] = $described['stats'];
        }
        same(0, $stats[$alpha]['pages_dirty'], 'the wiki the move was pushed to is in sync');
        same(1, $stats[$beta]['pages_dirty'], 'the other still holds the page in its old chapter');
        $page = placementPages($tree)['Seite 2'];
        same(true, $page['dirty'], 'so the page is out of sync somewhere');
        $perTarget = [];
        foreach ($page['targets'] as $state) {
            $perTarget[(int)$state['target_id']] = $state['dirty'];
        }
        same([$alpha => false, $beta => true], $perTarget, 'and says where');

        placementPush('place-two', $projectId, [$beta]);
        same(0, Projects::tree('place-two', $projectId)['stats']['dirty'], 'once both have it, nothing is out of sync');
    } finally {
        Publisher::$clientFactory = null;
    }
});

/* ------------------------------------------------------------- legacy rows */

test('rows pushed before places were recorded are not out of sync, and the next push records them', static function (): void {
    $projectId = placementCourse('place-legacy', ['Eins' => ['A', 'B'], 'Zwei' => ['C']]);
    $wiki = PlacementWikis::$by['alpha'];
    $target = (int)Targets::all($projectId)[0]['id'];

    try {
        placementPush('place-legacy', $projectId);
        // What an installation upgrading from 5.4 has: everything pushed, and
        // nothing on record about where any of it went.
        Db::run('UPDATE publish_items SET pushed_chapter_id = NULL, pushed_priority = NULL WHERE target_id = ?', [$target]);
        Targets::mirror('place-legacy', $projectId);

        $tree = Projects::tree('place-legacy', $projectId);
        same(0, $tree['stats']['dirty'], 'nothing turns out of sync on the day of the upgrade');
        same(0, $tree['targets'][0]['stats']['pages_dirty'], 'no page on the destination');
        same(0, $tree['targets'][0]['stats']['chapters_dirty'], 'no chapter');
        same(false, $tree['targets'][0]['outstanding'], 'and no work waiting');
        same(false, Pages::detail($projectId, placementPageId($projectId, 'B'))['dirty'], 'nor in the editor');

        $wiki->writes = 0;
        placementPush('place-legacy', $projectId);
        same(0, $wiki->writes, 'the next push, with nothing changed, writes nothing to the wiki');
        foreach (placementRecord($target) as $row) {
            ok($row['pushed_priority'] !== null, 'but it records where it found item #' . $row['id']);
            ok($row['page_id'] === null || $row['pushed_chapter_id'] !== null, 'and in which chapter, for page #' . $row['id']);
        }
        same(0, Projects::tree('place-legacy', $projectId)['stats']['dirty'], 'which leaves nothing out of sync');

        placementOutline('place-legacy', $projectId, ['Eins' => ['A'], 'Zwei' => ['C', 'B']]);
        same(true, placementPages(Projects::tree('place-legacy', $projectId))['B']['dirty'], 'and from then on a move shows before it is pushed');
    } finally {
        Publisher::$clientFactory = null;
    }
});

test('the migration adds the columns to a version 11 database and leaves its rows unknown', static function (): void {
    $file = CF_DATA . '/legacy-' . bin2hex(random_bytes(4)) . '.sqlite';
    $pdo = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    try {
        $pdo->exec("CREATE TABLE meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)");
        $pdo->exec("INSERT INTO meta (key, value) VALUES ('schema_version', '11')");
        // publish_items as 5.4 made it, holding one published page.
        $pdo->exec("CREATE TABLE publish_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT, target_id INTEGER NOT NULL, chapter_id INTEGER, page_id INTEGER,
            bs_id INTEGER, bs_slug TEXT NOT NULL DEFAULT '', bs_url TEXT NOT NULL DEFAULT '', pushed_hash TEXT NOT NULL DEFAULT '')");
        $pdo->exec("INSERT INTO publish_items (target_id, page_id, bs_id, pushed_hash) VALUES (1, 1, 42, 'h')");

        (new ReflectionMethod(Db::class, 'migrate'))->invoke(null, $pdo);

        $row = $pdo->query('SELECT * FROM publish_items')->fetch();
        ok(array_key_exists('pushed_chapter_id', $row) && array_key_exists('pushed_priority', $row), 'the columns are added');
        same(null, $row['pushed_chapter_id'], 'an existing row does not know the chapter it was pushed to');
        same(null, $row['pushed_priority'], 'nor its place');
        same(42, (int)$row['bs_id'], 'and keeps everything it had');
        foreach ([['chapters', 'pushed_priority'], ['pages', 'pushed_chapter_id'], ['pages', 'pushed_priority']] as [$table, $column]) {
            $columns = array_column($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
            ok(in_array($column, $columns, true), $table . ' mirrors ' . $column);
        }
        ok(Db::SCHEMA_VERSION >= 12, 'the schema version moved on');
        same((string)Db::SCHEMA_VERSION, (string)$pdo->query("SELECT value FROM meta WHERE key = 'schema_version'")->fetch()['value'],
            'and the database records it');
    } finally {
        $pdo = null;
        foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
            @unlink($file . $suffix);
        }
    }
});
