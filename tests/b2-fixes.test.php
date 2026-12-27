<?php
/**
 * The findings of the November 2026 review of runs, outlines and publishing,
 * each held down by the smallest test that fails if its fix is undone.
 *
 * Every one of them was reproduced against an in-memory wiki or a scripted
 * provider before it was fixed. They are grouped by where the damage landed:
 * text a background run would have overwritten, outlines that deleted a page
 * on the next apply, publishes that said "in sync" about a wiki that was not,
 * tasks that looped or stalled, and answers that were simply wrong.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\CourseContext;
use CourseForge\Ai\Provider\OpenAiCompatibleProvider;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Ai\Run\BatchDriver;
use CourseForge\Ai\Run\LiveDriver;
use CourseForge\Ai\Run\RunManager;
use CourseForge\Domain\AutoLinker;
use CourseForge\Domain\Details;
use CourseForge\Domain\LinkIndex;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Runs;
use CourseForge\Domain\Structure;
use CourseForge\Domain\Tasks;
use CourseForge\Domain\Transfers;
use CourseForge\Publish\BookStackClient;
use CourseForge\Publish\PublishBudget;
use CourseForge\Publish\Publisher;
use CourseForge\Publish\TargetPublisher;
use CourseForge\Publish\Targets;
use CourseForge\Security\Users;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Lock;
use CourseForge\Support\Runtime;
use CourseForge\Tasks\PublishJob;
use CourseForge\Tasks\Runner;

/* ----------------------------------------------------------------- fixtures */

/**
 * A wiki in memory: what it stores, what it was asked, and a hook that can
 * make any request fail or stall on cue.
 */
final class B2Wiki extends BookStackClient
{
    /** @var array<string,array<int,array<string,mixed>>> */
    public array $store = ['books' => [], 'chapters' => [], 'pages' => []];
    public int $writes = 0;
    /** @var string[] */
    public array $calls = [];
    /** @var null|callable(string,string):void method, path */
    public $hook = null;
    private int $next = 100;

    public function __construct(string $label = 'wiki')
    {
        parent::__construct('https://' . $label . '.test', 'id', 'secret');
    }

    protected function get(string $type, int $id): ?array
    {
        $this->calls[] = 'GET /' . $type . '/' . $id;
        if ($this->hook !== null) {
            ($this->hook)('GET', '/' . $type . '/' . $id);
        }
        return $this->store[$type][$id] ?? null;
    }

    protected function call(string $method, string $path, mixed $payload = null): array
    {
        $this->calls[] = $method . ' ' . $path;
        if ($this->hook !== null) {
            ($this->hook)($method, $path);
        }
        $this->writes++;
        if ($method === 'POST' && preg_match('#^/(books|chapters|pages)$#', $path, $m) === 1) {
            $id = ++$this->next;
            $row = ['id' => $id, 'slug' => $m[1] . '-' . $id] + (array)$payload;
            return $this->store[$m[1]][$id] = $row;
        }
        if ($method === 'PUT' && preg_match('#^/(books|chapters|pages)/(\d+)$#', $path, $m) === 1) {
            $id = (int)$m[2];
            $row = array_merge($this->store[$m[1]][$id] ?? ['id' => $id, 'slug' => $m[1] . '-' . $id], (array)$payload);
            // A book renamed in BookStack gets a slug from its new name, which
            // is what moves every page URL inside it.
            if ($m[1] === 'books' && isset($payload['name'])) {
                $row['slug'] = 'book-' . strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', (string)$payload['name']));
            }
            return $this->store[$m[1]][$id] = $row;
        }
        return [];
    }
}

/** A wiki whose wire answers from a script, so the client's own retry logic runs. */
final class B2ScriptedWire extends BookStackClient
{
    /** @var HttpResult[] */
    public array $script = [];
    /** @var int[] */
    public array $pauses = [];
    public int $requests = 0;

    public function __construct()
    {
        parent::__construct('https://scripted.test', 'id', 'secret');
    }

    protected function request(string $method, string $path, mixed $payload): HttpResult
    {
        $this->requests++;
        return count($this->script) > 1 ? array_shift($this->script) : $this->script[0];
    }

    protected function pause(int $seconds): void
    {
        $this->pauses[] = $seconds;
    }
}

function b2Result(int $status, mixed $data): HttpResult
{
    return new HttpResult($status, (string)json_encode($data), $data, '', 0);
}

/** The wikis by instance id, handed to the publisher instead of real clients. */
final class B2Wikis
{
    /** @var array<string,B2Wiki> */
    public static array $by = [];
}

/**
 * A course published to the named wikis, one chapter per key and one written
 * page per title.
 *
 * @param array<string,array<int,string>> $chapters
 * @param string[] $instances
 * @return array<string,mixed> the project
 */
function b2Course(string $owner, array $chapters, array $instances = ['alpha']): array
{
    B2Wikis::$by = [];
    $bookstack = [];
    foreach ($instances as $instance) {
        $bookstack[] = ['id' => $instance, 'name' => ucfirst($instance), 'base_url' => 'https://' . $instance . '.test', 'token_id' => 'a', 'token_secret' => 'b'];
        B2Wikis::$by[$instance] = new B2Wiki($instance);
    }
    Publisher::$clientFactory = static fn(array $credentials, string $instanceId): BookStackClient =>
        B2Wikis::$by[$instanceId] ?? throw HttpException::unprocessable('No wiki called ' . $instanceId);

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
    return Projects::require($owner, $projectId);
}

function b2PageId(int $projectId, string $title): int
{
    return (int)(Db::row('SELECT id FROM pages WHERE project_id = ? AND title = ?', [$projectId, $title])['id'] ?? 0);
}

function b2ChapterId(int $projectId, string $title): int
{
    return (int)(Db::row('SELECT id FROM chapters WHERE project_id = ? AND title = ?', [$projectId, $title])['id'] ?? 0);
}

/** The BookStack row a course page was published as, in the first target's wiki. */
function b2BsPage(B2Wiki $wiki, int $projectId, int $pageId): array
{
    $item = Targets::item((int)Targets::all($projectId)[0]['id'], 'page', $pageId);
    return $wiki->store['pages'][(int)($item['bs_id'] ?? 0)] ?? [];
}

/** A model that counts what it is asked and answers every time. */
final class B2Model extends OpenAiCompatibleProvider
{
    public int $calls = 0;

    /** What happens while the answer is waited for. */
    public ?Closure $during = null;

    public function __construct()
    {
        parent::__construct(['base_url' => 'https://model.test/v1', 'api_key' => 'k']);
    }

    public function chat(AiRequest $request): string
    {
        $this->calls++;
        if ($this->during !== null) {
            ($this->during)();
        }
        return "## Generated\n\nMachine text number " . $this->calls . '.';
    }
}

/** A course with one pending page under a profile whose page model is B2Model. @return array{0:array,1:int,2:array} */
function b2LiveCourse(string $owner): array
{
    $profile = Profiles::create($owner, 'live ' . bin2hex(random_bytes(3)), array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'b2-live', 'name' => 'AI', 'kind' => 'oai-compat', 'base_url' => 'https://model.test/v1', 'api_key' => 'k']],
        'models' => ['page' => ['ai_id' => 'b2-live', 'model' => 'a-model'], 'overview' => ['ai_id' => 'b2-live', 'model' => 'a-model']],
    ]));
    Db::run('INSERT INTO projects (username, profile_id, name, topic, book_title, created_at, updated_at) VALUES (?,?,?,?,?,?,?)',
        [$owner, (int)$profile['id'], 'Live ' . bin2hex(random_bytes(3)), 'testing', 'Live', time(), time()]);
    $projectId = Db::lastId();
    Db::run('INSERT INTO chapters (project_id, idx, title) VALUES (?,?,?)', [$projectId, 0, 'One']);
    $chapterId = Db::lastId();
    Db::run("INSERT INTO pages (project_id, chapter_id, idx, title, status, updated_at) VALUES (?,?,?,?,'pending',?)",
        [$projectId, $chapterId, 0, 'A page', time()]);
    return [Projects::require($owner, $projectId), Db::lastId(), $profile];
}

/**
 * Claims one item of a run for a worker and writes it, exactly as a tick
 * would, without letting the worker near any other run in the database.
 */
function b2WorkItem(int $runId): ?bool
{
    $owner = bin2hex(random_bytes(8));
    Db::run("UPDATE batch_items SET status = 'working', owner = ?, attempts = attempts + 1, started_at = ? WHERE job_id = ? AND status = 'pending'",
        [$owner, time(), $runId]);
    $item = Db::row(
        'SELECT i.*, j.username, j.project_id, j.profile_id, j.slot FROM batch_items i JOIN batch_jobs j ON j.id = i.job_id WHERE i.job_id = ?',
        [$runId]
    );
    return (new ReflectionMethod(LiveDriver::class, 'writeOne'))->invoke(null, $item);
}

/** A batch queue that answers a scripted sequence of states and one set of answers. */
final class B2Queue extends OpenAiCompatibleProvider
{
    /** @param string[] $states @param array<string,string> $answers */
    public function __construct(public array $states, private readonly array $answers)
    {
        parent::__construct(['base_url' => 'https://queue.test/v1', 'api_key' => 'k']);
    }

    public function pollBatch(BatchHandle $handle): BatchStatus
    {
        $state = count($this->states) > 1 ? array_shift($this->states) : $this->states[0];
        return new BatchStatus($state, $state === BatchStatus::RUNNING ? 'in_progress' : $state, 2, 0, 0);
    }

    public function fetchBatchResults(BatchHandle $handle): iterable
    {
        foreach ($this->answers as $customId => $text) {
            yield $customId => BatchItemResult::ok($customId, $text);
        }
    }

    public function releaseBatch(BatchHandle $handle): void
    {
    }
}

/* ------------------------------------- 1: a background run keeps hand-written text */

test('a background run leaves alone a page written by hand after it was queued, and pays nothing for it', static function (): void {
    [$project, $pageId, $profile] = b2LiveCourse('b2-live');
    $model = new B2Model();
    Providers::$factory = static fn(array $account): ?B2Model => ($account['id'] ?? '') === 'b2-live' ? $model : null;

    try {
        $runId = Runs::reserve('b2-live', (int)$project['id'], (int)$profile['id'], 'page',
            ['mode' => Runs::MODE_LIVE, 'provider' => 'oai-compat', 'ai_id' => 'b2-live', 'model' => 'a-model'],
            [['page_id' => $pageId, 'custom_id' => RunManager::customId($pageId), 'title' => 'A page']]);
        Pages::update($pageId, ['status' => 'queued']);
        Runs::start($runId);
        // What PageController::update does when the author writes the page.
        Pages::update($pageId, ['content' => 'Written by the author.', 'status' => 'generated', 'error' => '']);

        same(null, b2WorkItem($runId), 'the worker reports the page as neither written nor failed');
        same(0, $model->calls, 'and the provider was never asked');
        same('Written by the author.', (string)Db::row('SELECT content FROM pages WHERE id = ?', [$pageId])['content'],
            'the author\'s text is still there');
        same('superseded', (string)Db::row('SELECT status FROM batch_items WHERE job_id = ?', [$runId])['status'],
            'the item is settled the way the batch path settles it');
        same(Runs::COMPLETED, (string)Runs::require('b2-live', $runId)['status'], 'and the run closes');
    } finally {
        Providers::$factory = null;
    }
});

test('a page started through RunManager is queued before a worker can reach it, and is written', static function (): void {
    [$project, $pageId, $profile] = b2LiveCourse('b2-start');
    // The level a course from before 5.6 is on.
    Projects::patchDetails('b2-start', (int)$project['id'], [], ['quality_level' => 'classic']);
    $project = Projects::require('b2-start', (int)$project['id']);
    $model = new B2Model();
    Providers::$factory = static fn(array $account): ?B2Model => ($account['id'] ?? '') === 'b2-live' ? $model : null;
    Config::set('app.cron_token', 'b2-token');

    try {
        $summary = RunManager::start('b2-start', Profiles::data('b2-start', (int)$profile['id']), $project, [$pageId], Runs::MODE_LIVE);
        same('queued', (string)Pages::require((int)$project['id'], $pageId)['status'], 'the page is queued');
        same(true, b2WorkItem((int)$summary['id']), 'the worker writes it');
        same(1, $model->calls, 'once');
        $page = Db::row('SELECT status, content FROM pages WHERE id = ?', [$pageId]);
        ok(str_contains((string)$page['content'], 'Machine text'), 'the answer is stored');
        ok((string)$page['status'] !== 'queued', 'and the page no longer claims to be waiting');
    } finally {
        Providers::$factory = null;
        Config::reset('app.cron_token');
    }
});

/* ------------------------------------------- 6: the worker slot outlasts a page */

test('a worker slot is kept for as long as a page takes, and is free soon after a worker that died', static function (): void {
    Db::run("DELETE FROM batch_jobs WHERE status NOT IN ('completed', 'failed', 'canceled')"); // what other tests left open
    [$project, $pageId, $profile] = b2LiveCourse('b2-slot');
    Projects::patchDetails('b2-slot', (int)$project['id'], [], ['quality_level' => 'classic']);
    $project = Projects::require('b2-slot', (int)$project['id']);
    $held = [];
    $model = new B2Model();
    $model->during = static function () use (&$held): void {
        // The lease has all but run out while the provider is still thinking.
        Db::run("UPDATE locks SET until = ? WHERE name = 'cron.worker.1'", [time() + 1]);
        Runtime::pulse(true);
        $held[] = Lock::heldFor('cron.worker.1');
    };
    Providers::$factory = static fn(array $account): ?B2Model => ($account['id'] ?? '') === 'b2-live' ? $model : null;
    Config::set('app.cron_token', 'b2-token');
    try {
        RunManager::start('b2-slot', Profiles::data('b2-slot', (int)$profile['id']), $project, [$pageId], Runs::MODE_LIVE);
        same(1, LiveDriver::work(microtime(true) + 30)['written'], 'the page is written');
    } finally {
        Providers::$factory = null;
        Config::reset('app.cron_token');
    }
    ok(($held[0] ?? 0) > 60, 'the slot was renewed in the middle of it: ' . json_encode($held));
    ok(($held[0] ?? 0) < 600, 'and not for half an hour, which is how long a killed worker would keep it');
    same(0, Lock::heldFor('cron.worker.1'), 'afterwards it is free');
});

/* --------------------------------- 2: a title that reads like a sentence survives */

test('a page or chapter title shaped like a sentence survives the outline round trip', static function (): void {
    $page = 'Was ist der Unterschied zwischen computed und watch und wann nutzt man welches?';
    $chapter = 'Warum ist Reaktivität in modernen Frontend Frameworks so wichtig und wie funktioniert sie?';
    same($page, Structure::canonicalTitle($page), 'the rename paths keep such a title whole');

    $md = Structure::toMarkdown('Vue', 'A course.', [
        ['title' => 'Basics', 'description' => 'The start.', 'pages' => [['title' => 'Refs'], ['title' => $page, 'tags' => ['Vue', 'Watch']]]],
        ['title' => $chapter, 'description' => 'Why.', 'pages' => [['title' => 'Signals']]],
    ]);
    $parsed = Structure::parse($md);
    same(['Basics', $chapter], array_column($parsed['chapters'], 'title'), 'the chapter is not folded into the one above');
    same(['Refs', $page], array_column($parsed['chapters'][0]['pages'], 'title'), 'the page is not read as description');
    same(['Vue', 'Watch'], $parsed['chapters'][0]['pages'][1]['tags'], 'and its tags come back with it');
    same('The start.', $parsed['chapters'][0]['description'], 'the description is untouched');

    // What the reviewer reproduced: a rename, a resync, and the stored
    // outline applied unchanged - which used to delete the page.
    $course = b2Course('b2-prose', ['Reaktivität' => ['ref und reactive', 'Computed']]);
    $projectId = (int)$course['id'];
    $pageId = b2PageId($projectId, 'Computed');
    Pages::update($pageId, ['title' => Structure::canonicalTitle($page)]);
    Projects::resyncStructure('b2-prose', $projectId);
    $result = Projects::applyStructure(Projects::require('b2-prose', $projectId), (string)Projects::require('b2-prose', $projectId)['structure_md']);
    same(0, $result['removed_pages'], 'applying the stored outline removes nothing');
    ok(Db::row('SELECT id FROM pages WHERE id = ?', [$pageId]) !== null, 'and the page and its text are still there');
});

test('outlines written before bold titles existed read exactly as they did', static function (): void {
    $parsed = Structure::parse(
        "# Book\n\n1. **Getting started**\n   The start.\n   3. Install the toolchain before you start, because every example assumes it is present.\n   1. First page\n"
    );
    same('Getting started', $parsed['chapters'][0]['title'], 'a bold chapter title is still a title');
    same(['First page'], array_column($parsed['chapters'][0]['pages'], 'title'), 'a numbered sentence is still not a page');
    ok(str_contains($parsed['chapters'][0]['description'], 'Install the toolchain'), 'it is description, as before');
});

/* ------------------------------------------- 11: template braces are not tags */

test('a scope or description holding {{ msg }} keeps its text and grows no tag', static function (): void {
    $parsed = Structure::parse("# Vue\n\n1. Templates\n   1. Text interpolation\n      Text interpolation with {{ msg }}\n");
    same('Text interpolation with {{ msg }}', $parsed['chapters'][0]['pages'][0]['scope'], 'the scope is whole');
    same([], $parsed['chapters'][0]['pages'][0]['tags'], 'and nothing became a tag');

    $md = Structure::toMarkdown('Vue', 'Uses {{name}}', [
        ['title' => 'Templates', 'description' => "Binding with {{msg}}\n\n{{ raw }}", 'pages' => [
            ['title' => 'Interpolation', 'tags' => ['Syntax'], 'scope' => 'mustache syntax {{msg}}'],
        ]],
    ]);
    $back = Structure::parse($md);
    same('Uses {{name}}', $back['description'], 'the book description round-trips');
    same("Binding with {{msg}}\n\n{{ raw }}", $back['chapters'][0]['description'], 'so does the chapter description');
    same('mustache syntax {{msg}}', $back['chapters'][0]['pages'][0]['scope'], 'and an unpadded pair in a scope');
    same(['Syntax'], $back['chapters'][0]['pages'][0]['tags'], 'while the real tag marker behind the title still works');
    same([], $back['tags'], 'and no book tag was invented');

    $legacy = Structure::parse("# Book\n\n1. Chapter\n   About the chapter. {{Basics}}\n   1. Page\n");
    same(['Basics'], $legacy['chapters'][0]['tags'], 'a tag marker written behind a description line is still read');
});

/* ------------------------------- 3: moves and reorders reach the wiki */

test('a page moved to another chapter is moved in BookStack too', static function (): void {
    $course = b2Course('b2-move', ['Kapitel A' => ['Seite 1', 'Seite 2'], 'Kapitel B' => ['Seite 3']]);
    $projectId = (int)$course['id'];
    Publisher::open('b2-move', $projectId)->push('all');
    $wiki = B2Wikis::$by['alpha'];

    $md = Structure::toMarkdown('A book', 'A description.', [
        ['title' => 'Kapitel A', 'description' => 'About Kapitel A', 'pages' => [['title' => 'Seite 1']]],
        ['title' => 'Kapitel B', 'description' => 'About Kapitel B', 'pages' => [['title' => 'Seite 3'], ['title' => 'Seite 2']]],
    ]);
    Projects::applyStructure(Projects::require('b2-move', $projectId), $md);
    Publisher::open('b2-move', $projectId)->push('all');

    $chapterB = Targets::item((int)Targets::all($projectId)[0]['id'], 'chapter', b2ChapterId($projectId, 'Kapitel B'));
    same((int)$chapterB['bs_id'], (int)b2BsPage($wiki, $projectId, b2PageId($projectId, 'Seite 2'))['chapter_id'],
        'the page lives in its new chapter');
    same(2, (int)b2BsPage($wiki, $projectId, b2PageId($projectId, 'Seite 2'))['priority'], 'at its new place');
});

test('a renamed chapter takes its pages with it, and a reorder alone reaches BookStack', static function (): void {
    $course = b2Course('b2-order', ['Erstes' => ['P1', 'P2'], 'Zweites' => ['P3']]);
    $projectId = (int)$course['id'];
    Publisher::open('b2-order', $projectId)->push('all');
    $wiki = B2Wikis::$by['alpha'];

    $md = Structure::toMarkdown('A book', 'A description.', [
        ['title' => 'Zweites', 'description' => 'About Zweites', 'pages' => [['title' => 'P3']]],
        ['title' => 'Erstes neu', 'description' => 'About Erstes', 'pages' => [['title' => 'P2'], ['title' => 'P1']]],
    ]);
    Projects::applyStructure(Projects::require('b2-order', $projectId), $md);
    $result = Publisher::open('b2-order', $projectId)->push('all');

    $target = (int)Targets::all($projectId)[0]['id'];
    $renamed = (int)Targets::item($target, 'chapter', b2ChapterId($projectId, 'Erstes neu'))['bs_id'];
    same($renamed, (int)b2BsPage($wiki, $projectId, b2PageId($projectId, 'P1'))['chapter_id'], 'P1 moved into the renamed chapter');
    same($renamed, (int)b2BsPage($wiki, $projectId, b2PageId($projectId, 'P2'))['chapter_id'], 'and so did P2');
    same(1, (int)b2BsPage($wiki, $projectId, b2PageId($projectId, 'P2'))['priority'], 'P2 is first now');
    same(2, (int)b2BsPage($wiki, $projectId, b2PageId($projectId, 'P1'))['priority'], 'P1 second');
    $zweites = (int)Targets::item($target, 'chapter', b2ChapterId($projectId, 'Zweites'))['bs_id'];
    same(1, (int)$wiki->store['chapters'][$zweites]['priority'], 'the chapter that moved up was reordered');
    ok(in_array('Moved chapter "Zweites" to its place in the outline.', $result['log'], true), 'and the log says so');

    $wiki->writes = 0;
    Publisher::open('b2-order', $projectId)->push('all');
    same(0, $wiki->writes, 'a push with nothing changed still writes nothing at all');
});

/* ------------------------------------------ 13: a renamed book fixes its URLs */

test('after a book is renamed, an up-to-date page gets its new address', static function (): void {
    $course = b2Course('b2-rename', ['One' => ['Page one']]);
    $projectId = (int)$course['id'];
    Publisher::open('b2-rename', $projectId)->push('all');

    Projects::update('b2-rename', $projectId, ['book_title' => 'A renamed book']);
    Publisher::open('b2-rename', $projectId)->push('all');

    $item = Targets::item((int)Targets::all($projectId)[0]['id'], 'page', b2PageId($projectId, 'Page one'));
    ok(str_contains((string)$item['bs_url'], '/books/book-a-renamed-book/'), 'the page URL follows the book: ' . $item['bs_url']);
});

/* ------------------------------- 5: a resume whose cursor page was removed */

test('a push resumed after its cursor page was removed still publishes the rest of that chapter', static function (): void {
    $course = b2Course('b2-cursor', ['Eins' => ['A', 'B', 'C', 'D'], 'Zwei' => ['E']]);
    $projectId = (int)$course['id'];
    $wiki = B2Wikis::$by['alpha'];

    // Out of budget at the fourth question: after chapter Eins, A and B.
    $asked = 0;
    $budget = new PublishBudget(null, static function () use (&$asked): bool {
        return ++$asked < 4;
    }, 0.0);
    $first = (new TargetPublisher($course, Targets::all($projectId)[0], $wiki))->push('all', null, false, [], $budget);
    same(false, $first['done'], 'the first slice stops part way');
    same(b2PageId($projectId, 'B'), (int)$first['state']['page_id'], 'having finished page B');

    $md = (string)Projects::require('b2-cursor', $projectId)['structure_md'];
    Projects::applyStructure(Projects::require('b2-cursor', $projectId), str_replace("   2. B\n", '', $md), true);

    $second = (new TargetPublisher(Projects::require('b2-cursor', $projectId), Targets::all($projectId)[0], $wiki))
        ->push('all', null, false, $first['state'], PublishBudget::unlimited());
    same(true, $second['done'], 'the second slice finishes');
    $names = array_map(static fn(array $p): string => (string)$p['name'], $wiki->store['pages']);
    ok(in_array('C', $names, true) && in_array('D', $names, true), 'C and D were published: ' . implode(',', $names));
});

/* ------------------------------------- 14: an emptied page is not out of sync */

test('a published page whose text was emptied is not reported out of sync for ever', static function (): void {
    $course = b2Course('b2-empty', ['One' => ['Kept', 'Emptied']]);
    $projectId = (int)$course['id'];
    Publisher::open('b2-empty', $projectId)->push('all');

    Pages::update(b2PageId($projectId, 'Emptied'), ['content' => '', 'status' => 'pending']);
    $tree = Projects::tree('b2-empty', $projectId);
    $pages = [];
    foreach ($tree['chapters'][0]['pages'] as $page) {
        $pages[$page['title']] = $page;
    }
    same(false, $pages['Emptied']['dirty'], 'the emptied page is not dirty - no push would ever send it');
    same(0, $tree['stats']['dirty'], 'and the course counts nothing out of sync');
    same(false, $tree['targets'][0]['outstanding'], 'nor does the wiki claim work is waiting');
});

/* ------------------------- 4: a slow failing wiki cannot starve the next one */

test('a wiki that fails slowly is tried last, its failure counts, and the next wiki is published', static function (): void {
    $course = b2Course('b2-starve', ['One' => ['A', 'B']], ['alpha', 'beta']);
    $projectId = (int)$course['id'];
    B2Wikis::$by['alpha']->hook = static function (): void {
        usleep(400_000);
        throw HttpException::badRequest('Could not verify books #1 in BookStack (HTTP 0, Connection timed out)');
    };
    $task = Tasks::summary(Tasks::require((int)Tasks::create('b2-starve', $projectId, Tasks::KIND_PUBLISH, ['scope' => 'all'])['id']));
    $log = static function (): void {
    };

    $first = PublishJob::slice($task, new PublishBudget(microtime(true) + 0.3), $log);
    same('retry', $first['status'], 'a slice in which a wiki failed is an attempt, not a pause');
    same(0, B2Wikis::$by['beta']->writes, 'beta had no time left in this slice');

    // Time for both this time: what is asked is the order, not how fast this machine is.
    $second = PublishJob::slice(array_replace($task, ['progress' => $first['progress']]), new PublishBudget(microtime(true) + 10), $log);
    ok(B2Wikis::$by['beta']->writes > 0, 'next time beta goes first and is published');
    $targets = $second['progress']['targets'];
    same('done', $targets[(int)Targets::all($projectId)[1]['id']]['status'] ?? null, 'all of it');
    same('retry', $second['status'], 'while alpha, tried last, is still counted as failing');
});

/* --------------------------------------------- 9: BookStack's rate limit */

test('a 429 or 503 from BookStack is waited out and asked again', static function (): void {
    $wire = new B2ScriptedWire();
    $wire->script = [b2Result(429, ['error' => ['message' => 'Too Many Attempts.']]), b2Result(503, []), b2Result(200, ['id' => 7, 'name' => 'Book'])];
    same(7, (int)($wire->getBook(7)['id'] ?? 0), 'the third answer is the book');
    same([3, 7], $wire->pauses, 'after two waits');

    $wire = new B2ScriptedWire();
    $wire->script = [b2Result(429, ['error' => ['message' => 'Too Many Attempts.']])];
    $e = raises(static fn() => $wire->updatePage(5, 'Name', 'Text', 1, []), 'a limit that never lifts is reported');
    ok($e instanceof HttpException && $e->status() === 429, 'as a 429, so a task can tell it from a failure');
    ok(array_sum($wire->pauses) <= BookStackClient::RETRY_SECONDS, 'having waited no longer than allowed');

    $wire = new B2ScriptedWire();
    $wire->script = [b2Result(429, [])];
    $wire->within(new PublishBudget(microtime(true) + 1.0));
    raises(static fn() => $wire->getPage(3), 'with a deadline closer than the wait');
    same([], $wire->pauses, 'nothing is waited for past the slice');
    same(1, $wire->requests, 'and the request is not repeated');
});

test('a 422 from BookStack says which field it refused', static function (): void {
    $wire = new B2ScriptedWire();
    $wire->script = [b2Result(422, ['error' => ['code' => 422, 'message' => 'The given data was invalid.',
        'validation' => ['name' => ['The name may not be greater than 255 characters.'], 'tags.0.value' => ['Too long.']]]])];
    $e = raises(static fn() => $wire->createPage(1, str_repeat('x', 300), 'Text', 1, []), 'the write is refused');
    ok(str_contains($e->getMessage(), 'The given data was invalid.'), 'with BookStack\'s sentence');
    ok(str_contains($e->getMessage(), 'name: The name may not be greater than 255 characters.'), 'and the reason: ' . $e->getMessage());
    ok(str_contains($e->getMessage(), 'tags.0.value: Too long.'), 'every reason');
});

test('a rate-limited wiki pauses the task instead of counting a failed attempt', static function (): void {
    $course = b2Course('b2-limit', ['One' => ['A', 'B']]);
    $projectId = (int)$course['id'];
    $limited = true;
    B2Wikis::$by['alpha']->hook = static function (string $method, string $path) use (&$limited): void {
        if ($limited && $method === 'POST' && $path === '/pages') {
            throw new HttpException('BookStack is rate limiting CourseForge (HTTP 429 on POST /pages).', 429);
        }
    };
    $task = Tasks::summary(Tasks::require((int)Tasks::create('b2-limit', $projectId, Tasks::KIND_PUBLISH, ['scope' => 'all'])['id']));
    $log = static function (): void {
    };

    $first = PublishJob::slice($task, PublishBudget::unlimited(), $log);
    same('paused', $first['status'], 'the slice is paused, not retried');
    $state = $first['progress']['targets'][(int)Targets::all($projectId)[0]['id']];
    same('partial', $state['status'], 'the wiki keeps its place');
    same(0, (int)$state['failures'], 'and no failure is counted');

    $limited = false;
    $second = PublishJob::slice(array_replace($task, ['progress' => $first['progress']]), PublishBudget::unlimited(), $log);
    same('done', $second['status'], 'the next slice carries on and finishes');
    same(2, count(B2Wikis::$by['alpha']->store['pages']), 'with each page created once');
});

/* ------------------------------------- 7: the task lease covers a slow wiki */

test('a task lease outlasts one request to a slow wiki, and is renewed before every request', static function (): void {
    $lease = (new ReflectionMethod(Runner::class, 'leaseFor'))->invoke(null, microtime(true) + 50);
    ok($lease >= BookStackClient::requestSeconds() + BookStackClient::RETRY_SECONDS, 'the lease covers a request and its retries: ' . $lease);

    $renewals = 0;
    $budget = new PublishBudget(null, static function () use (&$renewals): bool {
        $renewals++;
        return true;
    }, 0.0);
    $wire = new B2ScriptedWire();
    $wire->script = [b2Result(200, ['id' => 1])];
    $wire->within($budget);
    $wire->getBook(1);
    $wire->getChapter(1);
    same(2, $renewals, 'every request renewed the claim first');

    $lost = new PublishBudget(null, static fn(): bool => false, 0.0);
    $lost->keepAlive();
    same(true, $lost->exhausted(), 'a claim found gone mid-step stops the walk at the next item');
});

/* ---------------------------------- 15: a broken job is given up on in the end */

test('a task whose job keeps breaking is failed at max_attempts rather than retried for ever', static function (): void {
    $course = b2Course('b2-broken', ['One' => ['A']]);
    $id = (int)Tasks::create('b2-broken', (int)$course['id'], Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];
    Db::run('UPDATE tasks SET max_attempts = 1 WHERE id = ?', [$id]);

    // The job breaks outside any one wiki: the list of them cannot be read.
    Db::run('CREATE TEMP VIEW publish_targets AS SELECT * FROM the_database_went_away');
    try {
        Runner::runOne($id, microtime(true) + 10);
    } finally {
        Db::run('DROP VIEW IF EXISTS temp.publish_targets');
    }
    $row = Tasks::require($id);
    same(Tasks::FAILED, (string)$row['status'], 'the task is failed, not put back in the queue');
    ok(str_contains((string)$row['error'], 'the_database_went_away'), 'with the reason');
});

/* ----------------------------- 16: no scheduler, and a slice that died */

test('the browser door gives back a task whose last slice died, and works it', static function (): void {
    $course = b2Course('b2-dead', ['One' => ['A']]);
    $id = (int)Tasks::create('b2-dead', (int)$course['id'], Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];
    Db::run("UPDATE tasks SET status = 'running', owner = 'a-dead-request', lease_until = ? WHERE id = ?", [time() - 10, $id]);

    $result = Runner::runOne($id, microtime(true) + 10);
    same(true, $result['ran'], 'the task was recovered and worked rather than reported busy for ever');
    same(Tasks::DONE, (string)Tasks::require($id)['status'], 'to the end');
});

/* ----------------------------------- 8: late results of an overdue batch */

test('a batch still running past its deadline keeps its run open until the provider says it ended', static function (): void {
    $profile = Profiles::create('b2-late', 'queue', array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'b2-queue', 'name' => 'Queue', 'kind' => 'oai-compat', 'base_url' => 'https://queue.test/v1', 'api_key' => 'k']],
    ]));
    [$project, $pageId] = b2LiveCourse('b2-late');
    Db::run('UPDATE projects SET profile_id = ? WHERE id = ?', [(int)$profile['id'], (int)$project['id']]);
    Db::run("INSERT INTO pages (project_id, chapter_id, idx, title, status, updated_at) VALUES (?, (SELECT chapter_id FROM pages WHERE id = ?), 1, 'Second', 'pending', ?)",
        [(int)$project['id'], $pageId, time()]);
    $second = Db::lastId();
    $pages = [$pageId, $second];

    $runId = Runs::reserve('b2-late', (int)$project['id'], (int)$profile['id'], 'page',
        ['mode' => Runs::MODE_BATCH, 'provider' => 'oai-compat', 'ai_id' => 'b2-queue', 'model' => 'm'],
        array_map(static fn(int $p): array => ['page_id' => $p, 'custom_id' => RunManager::customId($p), 'title' => 'p'], $pages));
    // The window closed an hour ago, well past the grace; the answers stay
    // downloadable for weeks.
    Runs::activate($runId, 'batch_late', 'in_progress', '', time() - 3600, time() + 20 * 86400);
    Db::run("UPDATE pages SET status = 'queued' WHERE id IN (?, ?)", $pages);

    $queue = new B2Queue([BatchStatus::RUNNING, BatchStatus::EXPIRED], [RunManager::customId($pageId) => 'Answered just in time.']);
    Providers::$factory = static fn(array $account): ?B2Queue => ($account['id'] ?? '') === 'b2-queue' ? $queue : null;

    try {
        $summary = BatchDriver::poll('b2-late', $runId);
        same(false, $summary['terminal'], 'the run is not closed while the provider still calls it running');
        same(2, $summary['pages']['pending'], 'and no page has been written off');
        ok(str_contains((string)$summary['error'], 'still reports'), 'the reason is on the run: ' . $summary['error']);

        $summary = BatchDriver::poll('b2-late', $runId);
        same(true, $summary['terminal'], 'once the provider reports the end, the run is settled');
        same('Answered just in time.', (string)Db::row('SELECT content FROM pages WHERE id = ?', [$pageId])['content'],
            'and the late answer is collected');
        same(1, $summary['pages']['failed'], 'only the page it never answered is written off');
    } finally {
        Providers::$factory = null;
    }
});

/* -------------------------------------- 12: an empty "success" is a failure */

test('a batch line called a success with no text is settled as a failure', static function (): void {
    [$project, $pageId, $profile] = b2LiveCourse('b2-blank');
    $runId = Runs::reserve('b2-blank', (int)$project['id'], (int)$profile['id'], 'page',
        ['mode' => Runs::MODE_BATCH, 'provider' => 'x', 'ai_id' => 'b2-live', 'model' => 'm'],
        [['page_id' => $pageId, 'custom_id' => RunManager::customId($pageId), 'title' => 'A page']]);
    Runs::activate($runId, 'remote-blank', 'ended', '', time() + 3600);
    Pages::update($pageId, ['status' => 'queued']);

    (new ReflectionMethod(BatchDriver::class, 'apply'))->invoke(null, 'b2-blank', Runs::require('b2-blank', $runId), [
        BatchItemResult::ok(RunManager::customId($pageId), '   '),
    ]);
    $summary = Runs::summary(Runs::require('b2-blank', $runId));
    same(0, $summary['pages']['written'], 'nothing is counted as written');
    same(1, $summary['pages']['failed'], 'the page is counted as failed');
    same('error', (string)Pages::require((int)$project['id'], $pageId)['status'], 'which is what the page says too');
});

/* ------------------------------------------------ 10 and 17: text edges */

test('a cross reference to a title with parentheses is resolved', static function (): void {
    $index = LinkIndex::fromEntries([
        ['type' => 'page', 'id' => 7, 'title' => 'Arrays (Teil 1)', 'url' => 'https://wiki.test/books/b/page/arrays-teil-1'],
        ['type' => 'page', 'id' => 8, 'title' => 'Foo', 'url' => 'https://wiki.test/books/b/page/foo'],
    ]);
    $result = AutoLinker::apply('Siehe (🔗 Arrays (Teil 1)) weiter vorne.', $index, 1);
    same(1, $result['resolved'], 'the marker is resolved');
    same('Siehe ([🔗 Arrays (Teil 1)](https://wiki.test/books/b/page/arrays-teil-1)) weiter vorne.', $result['content'], 'into a link');

    $result = AutoLinker::apply('A (🔗 Foo) and (bar).', $index, 1);
    same('A ([🔗 Foo](https://wiki.test/books/b/page/foo)) and (bar).', $result['content'], 'a marker before other parentheses stays its own');
    same(1, AutoLinker::countMarkers('A (🔗 Foo) and (bar).'), 'and counts once');
});

test('the neighbour digest keeps the hash in C# and F#', static function (): void {
    same('Einführung in C#; Generics in F#; Closing', CourseContext::digest("## Einführung in C#\n\nText\n\n### Generics in F#\n\n## Closing ##\n"),
        'only a closing run with a space before it is taken off');
});

/* ---------------------------------------------- transfers move their tasks */

test('a transferred course takes its tasks with it', static function (): void {
    Users::create('b2-giver', 'a-long-enough-password', 'user');
    Users::create('b2-taker', 'a-long-enough-password', 'user');
    $course = b2Course('b2-giver', ['One' => ['A']]);
    $id = (int)Tasks::create('b2-giver', (int)$course['id'], Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];

    Transfers::course((int)$course['id'], 'b2-taker');
    same('b2-taker', (string)Tasks::require($id)['username'], 'the open task now works as the new owner');
});

/* --------------------------------- numbers too big for an int are clamped */

test('a detail value too large for an integer is clamped rather than a 500', static function (): void {
    set_error_handler(static function (int $level, string $message): bool {
        throw new ErrorException($message, 0, $level);
    });
    try {
        $catalogue = Details::catalogue();
        $param = null;
        foreach ($catalogue['params'] as $key => $spec) {
            if ($spec['type'] === 'int') {
                $param = $key;
                break;
            }
        }
        $spec = $catalogue['params'][$param];
        $feature = (string)array_key_first($catalogue['features']);

        same((int)$spec['max'], Details::patch(['features' => [], 'params' => []], [], [$param => 1e20])['params'][$param], 'clamped to the top');
        same((int)$spec['min'], Details::patch(['features' => [], 'params' => []], [], [$param => -1e20])['params'][$param], 'and to the bottom');
        same((int)$spec['max'], Details::normalise(['params' => [$param => 1e20]])['params'][$param], 'stored values too');
        same(Details::ON, Details::patch(['features' => [], 'params' => []], [$feature => 1e20], [])['features'][$feature], 'a huge feature state is on');
        same(Details::OFF, Details::normalise(['features' => [$feature => -1e20]])['features'][$feature], 'a hugely negative one off');
        same([], Details::patch(['features' => [], 'params' => []], [$feature => 0.5], [])['features'], 'a fraction still inherits, as (int) had it');
    } finally {
        restore_error_handler();
    }
});

/* ------------------------------------------------------------------ tidy up */

// The files after this one share the database and the publisher's seams. A
// task left queued here is one their scheduler ticks would pick up and count,
// a run left open is one a tick would poll, and a client factory left set is
// a wiki they never asked for - so whatever this file opened is closed again,
// whether or not its tests passed.
Publisher::$clientFactory = null;
Providers::$factory = null;
Db::run(
    "UPDATE tasks SET status = 'canceled', owner = '', lease_until = 0, finished_at = ?
      WHERE username LIKE 'b2-%' AND status IN ('queued', 'running')",
    [time()]
);
Db::run(
    "UPDATE batch_jobs SET status = 'canceled', finished_at = ?
      WHERE username LIKE 'b2-%' AND status NOT IN ('completed', 'failed', 'canceled')",
    [time()]
);
