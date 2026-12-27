<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * What a publish does when the world around it misbehaves.
 *
 * Every case here put something wrong into a wiki, or left something out of
 * it, and reported success: a page created twice because two pushes ran side
 * by side or because the answer to the first create got lost, a sign-in page
 * taken for BookStack, a course written over somebody else's book after the
 * address of an instance had been changed.
 */

use CourseForge\Api\PublishController;
use CourseForge\Domain\AutoLinker;
use CourseForge\Domain\BookStackDev;
use CourseForge\Domain\LinkIndex;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Tasks;
use CourseForge\Domain\Transfers;
use CourseForge\Mcp\Tools;
use CourseForge\Publish\BookStackClient;
use CourseForge\Publish\Publisher;
use CourseForge\Publish\PublishLease;
use CourseForge\Publish\Targets;
use CourseForge\Security\Actor;
use CourseForge\Security\Hardening;
use CourseForge\Security\Users;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Markdown;
use CourseForge\Support\Meta;
use CourseForge\Support\Request;
use CourseForge\Support\Text;
use CourseForge\Support\Typography;
use CourseForge\Tasks\Runner;

/** A BookStack that answers over the wire, so what the client makes of an answer is tested too. */
final class PaWiki extends BookStackClient
{
    /** @var array<string,array<int,array<string,mixed>>> */
    public array $has = ['books' => [], 'chapters' => [], 'pages' => [], 'shelves' => []];

    /** @var string[] "METHOD /path {payload keys}" */
    public array $sent = [];

    /** Asked before every request: null to serve it, 'lost' to serve it and lose the answer, or the answer itself. */
    public ?Closure $fault = null;

    public int $next = 100;

    public function __construct(private readonly string $address)
    {
        parent::__construct($address, 'id', 'secret');
    }

    protected function pause(int $seconds): void
    {
        throw new LogicException('a test does not sleep');
    }

    /** @return string[] */
    public function names(string $type): array
    {
        return array_values(array_column($this->has[$type], 'name'));
    }

    protected function request(string $method, string $path, mixed $payload): HttpResult
    {
        $payload = (array)$payload;
        $this->sent[] = trim($method . ' ' . $path . ' ' . implode(',', array_keys($payload)));
        $fault = $this->fault !== null ? ($this->fault)($method, $path, $payload) : null;
        if ($fault instanceof HttpResult) {
            return $fault;
        }
        [$status, $body] = $this->serve($method, $path, $payload);
        return $fault === 'lost' ? self::answer(504, '') : self::answer($status, (string)json_encode($body));
    }

    public static function answer(int $status, string $raw, array $headers = []): HttpResult
    {
        return new HttpResult($status, $raw, json_decode($raw, true), '', 0, $headers);
    }

    /** @param array<string,mixed> $payload @return array{0:int,1:array<string,mixed>} */
    private function serve(string $method, string $path, array $payload): array
    {
        $parts = explode('/', trim((string)parse_url($path, PHP_URL_PATH), '/'));
        [$type, $id] = [$parts[0], (int)($parts[1] ?? 0)];
        if ($id === 0 && $method === 'GET') {
            parse_str((string)parse_url($path, PHP_URL_QUERY), $query);
            $name = $query['filter']['name'] ?? null;
            $rows = array_values(array_filter($this->has[$type], static fn(array $row): bool => $name === null || $row['name'] === $name));
            return [200, ['data' => $rows, 'total' => count($rows)]];
        }
        if ($method === 'POST') {
            foreach (['book_id' => 'books', 'chapter_id' => 'chapters'] as $field => $parent) {
                if (isset($payload[$field]) && !isset($this->has[$parent][$payload[$field]])) {
                    return [404, ['error' => ['message' => 'Entity not found']]];
                }
            }
            $id = ++$this->next;
            $this->has[$type][$id] = ['id' => $id, 'slug' => $type . '-' . $id, 'created_at' => gmdate('c')] + $payload;
            return [200, $this->has[$type][$id]];
        }
        if (!isset($this->has[$type][$id])) {
            return [404, ['error' => ['message' => 'Entity not found']]];
        }
        if ($method === 'PUT') {
            $this->has[$type][$id] = $payload + $this->has[$type][$id];
        }
        $row = $this->has[$type][$id];
        $in = static fn(array $rows, string $field, array $extra): array => array_map(
            static fn(array $item): array => $item + $extra,
            array_values(array_filter($rows, static fn(array $item): bool => ($item[$field] ?? 0) === $id))
        );
        if ($type === 'chapters') {
            $row['pages'] = $in($this->has['pages'], 'chapter_id', []);
        } elseif ($type === 'books') {
            $row['contents'] = $in($this->has['chapters'], 'book_id', ['type' => 'chapter']);
        } elseif ($type === 'shelves') {
            $row['books'] = array_map(static fn(int $book): array => ['id' => $book], $row['books'] ?? []);
        }
        return [200, $row];
    }
}

/** The same, for a client made again and again by the publisher. */
final class PaWikis
{
    /** @var array<string,PaWiki> instance id => wiki */
    public static array $by = [];
}

/**
 * A course with one chapter and two written pages, publishing to one or two wikis.
 *
 * @param string[] $instances
 * @return array{id:int,profile:int,pages:int[]}
 */
function paCourse(string $owner, array $instances = ['alpha'], string $outline = ''): array
{
    Db::run('DELETE FROM projects'); // every test has the wikis to itself, and their ids begin again
    foreach ($instances as $name) {
        PaWikis::$by[$name] = new PaWiki('https://' . $name . '.test');
    }
    Publisher::$clientFactory = static fn(array $profile, string $instance): BookStackClient => PaWikis::$by[$instance];
    $profile = (int)Profiles::create($owner, 'P', array_replace(Profiles::defaults(), ['bookstack' => array_map(
        static fn(string $name): array => ['id' => $name, 'name' => $name, 'base_url' => 'https://' . $name . '.test', 'token_id' => 't', 'token_secret' => 's'],
        $instances
    )]))['id'];
    $project = Projects::create($owner, 'A book', 'T', $profile);
    $id = (int)$project['id'];
    Projects::applyStructure($project, $outline !== '' ? $outline : "# A book\n\nB.\n\n1. One\n   C.\n   1. First\n      s\n   2. Second\n      s");
    $pages = [];
    foreach (Pages::outline($id) as $row) {
        Pages::update((int)$row['id'], ['content' => 'Text of ' . $row['title'] . '.', 'status' => 'generated']);
        $pages[] = (int)$row['id'];
    }
    Targets::replaceAll($owner, $id, array_map(static fn(string $name): array => ['instance_id' => $name], $instances));
    return ['id' => $id, 'profile' => $profile, 'pages' => $pages];
}

/** @return string[] the log */
function paPush(string $owner, int $id, string $scope = 'all', ?int $item = null, bool $force = false): array
{
    return Publisher::open($owner, $id)->push($scope, $item, $force)['log'];
}

/* ------------------------------------------------------- nothing twice */

test('a course is published by one push at a time', static function (): void {
    ['id' => $id] = paCourse('pa-one');
    $held = PublishLease::take($id);
    $e = raises(static fn() => paPush('pa-one', $id), 'a second push');
    ok($e instanceof HttpException && $e->status() === 409 && str_contains($e->getMessage(), 'being published right now'), 'is told so');
    same([], PaWikis::$by['alpha']->sent, 'and nothing reaches the wiki');

    $task = (int)Tasks::create('pa-one', $id, Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];
    Runner::runOne($task, microtime(true) + 10);
    $row = Tasks::require($task);
    ok($row['status'] === Tasks::QUEUED && (int)$row['attempts'] === 0 && (int)$row['next_at'] > time() + 5, 'a task waits, and it is no failed attempt');

    $held->release();
    ok(count(paPush('pa-one', $id)) > 3, 'then the course is free');
    ok(PublishLease::take($id) !== null, 'and free again after the push');
});

test('a create whose answer got lost is not repeated', static function (): void {
    foreach (['books', 'chapters', 'pages'] as $type) {
        ['id' => $id] = paCourse('pa-lost-' . $type);
        $wiki = PaWikis::$by['alpha'];
        // Somebody else's page of the same name, older than the attempt.
        $lost = 1;
        $wiki->fault = static function (string $method, string $path) use ($type, &$lost): ?string {
            return $method === 'POST' && $path === '/' . $type && $lost-- > 0 ? 'lost' : null;
        };
        raises(static fn() => paPush('pa-lost-' . $type, $id), 'a lost answer');
        $wiki->fault = null;
        $log = implode("\n", paPush('pa-lost-' . $type, $id));
        ok(str_contains($log, 'its answer never arrived'), $type . ': the push finds what the first one left');
        same([['A book'], ['One'], ['First', 'Second']], [$wiki->names('books'), $wiki->names('chapters'), $wiki->names('pages')], $type . ': and nothing is there twice');
    }

    // One that stood there long before is not taken over.
    ['id' => $id, 'pages' => $pages] = paCourse('pa-older');
    $wiki = PaWikis::$by['alpha'];
    paPush('pa-older', $id);
    $chapter = array_key_first($wiki->has['chapters']);
    Projects::applyStructure(Projects::require('pa-older', $id), "# A book\n\nB.\n\n1. One\n   C.\n   1. First\n      s\n   2. Second\n      s\n   3. Third\n      s");
    $third = (int)Pages::outline($id)[2]['id'];
    Pages::update($third, ['content' => 'Mine.', 'status' => 'generated']);
    $wiki->has['pages'][7] = ['id' => 7, 'name' => 'Third', 'slug' => 'x', 'chapter_id' => $chapter, 'priority' => 9, 'markdown' => 'Theirs.', 'created_at' => gmdate('c', time() - 86400)];
    Targets::saveItem((int)Targets::all($id)[0]['id'], 'page', $third, ['creating_at' => time()]);
    paPush('pa-older', $id);
    same('Theirs.', $wiki->has['pages'][7]['markdown'], 'a page somebody else wrote stays theirs');
});

test('a log that cannot be written does not lose what was created', static function (): void {
    ['id' => $id] = paCourse('pa-log');
    $task = (int)Tasks::create('pa-log', $id, Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];
    Db::run("CREATE TEMP TRIGGER pa_log BEFORE INSERT ON task_log WHEN NEW.line LIKE 'Created%' BEGIN SELECT RAISE(ABORT, 'no log'); END");
    try {
        Runner::runOne($task, microtime(true) + 10);
    } finally {
        Db::run('DROP TRIGGER IF EXISTS temp.pa_log');
    }
    same(Tasks::DONE, (string)Tasks::require($task)['status'], 'the publish goes on');
    paPush('pa-log', $id);
    same(['First', 'Second'], PaWikis::$by['alpha']->names('pages'), 'and the next one finds everything on record');
});

/* ------------------------------------------------- answers that are none */

test('an answer that is not BookStack\'s is not a success', static function (): void {
    ['id' => $id, 'pages' => $pages] = paCourse('pa-login');
    paPush('pa-login', $id);
    Pages::update($pages[0], ['content' => 'New text.']);
    $wiki = PaWikis::$by['alpha'];
    foreach (['<html><body>Sign in</body></html>', '', 'true'] as $body) {
        $wiki->fault = static fn(string $method): ?HttpResult => $method === 'PUT' ? PaWiki::answer(200, $body) : null;
        $e = raises(static fn() => paPush('pa-login', $id), 'a 200 with "' . $body . '"');
        ok(str_contains($e->getMessage(), 'not as BookStack'), 'is named: ' . $e->getMessage());
    }
    $wiki->fault = null;
    ok(Projects::tree('pa-login', $id)['stats']['dirty'] === 1, 'the page is still out of sync');
    paPush('pa-login', $id);
    same('New text.', array_values($wiki->has['pages'])[0]['markdown'], 'and the next push sends it');
});

test('a rate limit leaves its wiki alone and the others not', static function (): void {
    ['id' => $id] = paCourse('pa-limit', ['alpha', 'beta']);
    PaWikis::$by['alpha']->fault = static fn(): HttpResult => PaWiki::answer(429, '{}', ['retry-after' => '40']);
    $task = (int)Tasks::create('pa-limit', $id, Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];
    Runner::work(microtime(true) + 6);
    $row = Tasks::require($task);
    same(2, count(PaWikis::$by['beta']->has['pages']), 'the healthy wiki has everything');
    same(1, count(PaWikis::$by['alpha']->sent), 'the other was asked once');
    ok((int)$row['next_at'] >= time() + 35 && (int)$row['attempts'] === 0, 'and is left alone for as long as it asked');
});

test('the book deleted in the wiki between two slices is put back', static function (): void {
    ['id' => $id] = paCourse('pa-gone');
    $wiki = PaWikis::$by['alpha'];
    $once = 1;
    $wiki->fault = static function (string $method, string $path) use (&$once): ?HttpResult {
        return $method === 'POST' && $path === '/pages' && $once-- > 0 ? PaWiki::answer(500, '{}') : null;
    };
    $task = (int)Tasks::create('pa-gone', $id, Tasks::KIND_PUBLISH, ['scope' => 'all'])['id'];
    for ($i = 0; $i < 4; $i++) {
        Runner::runOne($task, microtime(true) + 10);
        Db::run('UPDATE tasks SET next_at = 0 WHERE id = ?', [$task]);
        if ($i === 0) {
            $wiki->has['books'] = $wiki->has['chapters'] = [];
        }
    }
    same([Tasks::DONE, ['First', 'Second']], [(string)Tasks::require($task)['status'], $wiki->names('pages')], 'from the book down');
});

/* ----------------------------------------------- the wiki it belongs to */

test('an instance that now points at another wiki does not overwrite what is there', static function (): void {
    ['id' => $id] = paCourse('pa-moved');
    paPush('pa-moved', $id);
    $live = new PaWiki('https://live.test');
    $live->next = 500;
    foreach ([101 => 'books', 102 => 'chapters', 103 => 'pages', 104 => 'pages'] as $number => $type) {
        $live->has[$type][$number] = ['id' => $number, 'name' => 'HR ' . $number, 'slug' => 'hr-' . $number, 'markdown' => 'Theirs.', 'book_id' => 101, 'chapter_id' => 102, 'created_at' => '2020-01-01'];
    }
    PaWikis::$by['alpha'] = $live;
    $e = raises(static fn() => Publisher::open('pa-moved', $id)->resolveLinks(true), 'links are not resolved into it');
    ok(str_contains($e->getMessage(), 'now points at'), $e->getMessage());
    $log = implode("\n", paPush('pa-moved', $id));
    ok(str_contains($log, 'not been published yet'), 'the push says what it found');
    same(['HR 101', 'HR 102', 'HR 103', 'Theirs.'], [$live->has['books'][101]['name'], $live->has['chapters'][102]['name'], $live->has['pages'][103]['name'], $live->has['pages'][104]['markdown']], 'their book is untouched');
    ok(in_array('A book', $live->names('books'), true), 'and the course has one of its own');

    // The same wiki under a new address is the same wiki.
    ['id' => $id] = paCourse('pa-domain');
    paPush('pa-domain', $id);
    $old = PaWikis::$by['alpha'];
    PaWikis::$by['alpha'] = new PaWiki('https://wiki.new-domain.test');
    PaWikis::$by['alpha']->has = $old->has;
    paPush('pa-domain', $id);
    same([1, 2], [count(PaWikis::$by['alpha']->has['books']), count(PaWikis::$by['alpha']->has['pages'])], 'no second book');
    ok(str_starts_with((string)Projects::tree('pa-domain', $id)['book_url'], 'https://wiki.new-domain.test/'), 'and the links follow');
});

test('a reorder moves pages and keeps what was corrected in the wiki', static function (): void {
    ['id' => $id] = paCourse('pa-order');
    paPush('pa-order', $id);
    $wiki = PaWikis::$by['alpha'];
    $second = array_keys($wiki->has['pages'])[1];
    $wiki->has['pages'][$second]['markdown'] = 'Corrected in the wiki.';
    Projects::applyStructure(Projects::require('pa-order', $id), "# A book\n\nB.\n\n1. One\n   C.\n   1. Second\n      s\n   2. First\n      s");
    $wiki->sent = [];
    paPush('pa-order', $id);
    same([1, 'Corrected in the wiki.'], [$wiki->has['pages'][$second]['priority'], $wiki->has['pages'][$second]['markdown']], 'first now, with the correction');
    same(['PUT /pages/' . ($second - 1) . ' priority', 'PUT /pages/' . $second . ' priority'], (static function (array $sent): array {
        $puts = array_values(array_filter($sent, static fn(string $line): bool => str_starts_with($line, 'PUT')));
        sort($puts);
        return $puts;
    })($wiki->sent), 'only the place was sent');
});

test('another shelf takes the book off the old one', static function (): void {
    ['id' => $id] = paCourse('pa-shelf');
    $wiki = PaWikis::$by['alpha'];
    $wiki->has['shelves'] = [5 => ['id' => 5, 'name' => 'Drafts', 'books' => [77]], 6 => ['id' => 6, 'name' => 'Live', 'books' => []]];
    Targets::replaceAll('pa-shelf', $id, [['instance_id' => 'alpha', 'shelf_id' => 5]]);
    paPush('pa-shelf', $id);
    same([77, 101], $wiki->has['shelves'][5]['books'], 'on the shelf it was given');
    Targets::replaceAll('pa-shelf', $id, [['instance_id' => 'alpha', 'shelf_id' => 6]]);
    ok(Projects::tree('pa-shelf', $id)['targets'][0]['outstanding'], 'a new shelf is something to publish');
    paPush('pa-shelf', $id);
    same([[77], [101]], [$wiki->has['shelves'][5]['books'], $wiki->has['shelves'][6]['books']], 'moved, and the other book stays');
    ok(!Projects::tree('pa-shelf', $id)['targets'][0]['outstanding'], 'then it is in sync');

    // Only a shelf was named, so a paused destination stays paused.
    Targets::replaceAll('pa-shelf', $id, [['instance_id' => 'alpha', 'shelf_id' => 6, 'enabled' => false]]);
    Tools::call(Actor::make('pa-shelf', 'x', Actor::ROLE_USER), 'update_course', ['course_id' => $id, 'shelf_id' => 5]);
    same([0, 5], [(int)Targets::all($id)[0]['enabled'], (int)Targets::all($id)[0]['shelf_id']], 'off, with another shelf');
});

test('a page deleted in the wiki does not stop the links of the others', static function (): void {
    ['id' => $id, 'pages' => $pages] = paCourse('pa-links');
    foreach ($pages as $i => $page) {
        Pages::update($page, ['content' => 'See (🔗 ' . ($i === 0 ? 'Second' : 'First') . ').']);
    }
    paPush('pa-links', $id);
    $wiki = PaWikis::$by['alpha'];
    unset($wiki->has['pages'][array_key_first($wiki->has['pages'])]);
    $log = implode("\n", Publisher::open('pa-links', $id)->resolveLinks(true)['log']);
    ok(str_contains($log, '"First" no longer exist'), 'the missing one is named: ' . $log);
    ok(str_contains(array_values($wiki->has['pages'])[0]['markdown'], '](https://alpha.test/'), 'the other has its link');
});

/* ------------------------------------------------------ what is asked for */

test('a list of destinations is only replaced by a list', static function (): void {
    ['id' => $id] = paCourse('pa-list');
    paPush('pa-list', $id);
    $me = Actor::make('pa-list', 'x', Actor::ROLE_USER);
    foreach ([[], ['targets' => null], ['instances' => []]] as $args) {
        raises(static fn() => Tools::call($me, 'set_publish_targets', ['course_id' => $id] + $args), 'a call without targets');
    }
    $class = new ReflectionClass(Request::class);
    $request = $class->newInstanceWithoutConstructor();
    foreach (['method' => 'PUT', 'path' => 'x', 'body' => ['targets' => null], 'params' => ['id' => (string)$id]] as $key => $value) {
        $class->getProperty($key)->setValue($request, $value);
    }
    raises(static fn() => PublishController::saveTargets($request, $me), 'a null');
    same(101, (int)Targets::all($id)[0]['book_id'], 'the book is still known');
});

test('a destination the profile no longer has is refused before anything is sent, unless it is switched off', static function (): void {
    ['id' => $id, 'profile' => $profile] = paCourse('pa-orphan', ['alpha', 'beta']);
    $data = Profiles::data('pa-orphan', $profile);
    $data['bookstack'] = [$data['bookstack'][0]];
    Profiles::update('pa-orphan', $profile, 'P', $data);
    ok(str_contains(raises(static fn() => paPush('pa-orphan', $id), 'an orphan')->getMessage(), '"beta"'), 'named');
    Targets::replaceAll('pa-orphan', $id, [['instance_id' => 'alpha'], ['instance_id' => 'beta', 'enabled' => false]]);
    ok(!str_contains((string)json_encode(Tools::call(Actor::make('pa-orphan', 'x', Actor::ROLE_USER), 'publish_course', ['course_id' => $id])['data']), '"published":false'), 'and no obstacle once it is off');
    same(2, count(PaWikis::$by['alpha']->has['pages']), 'the other one is published');
});

test('what leaves the outline and stays in the wiki is named', static function (): void {
    ['id' => $id] = paCourse('pa-left');
    paPush('pa-left', $id);
    $apply = static fn(string $chapters): array => array_map(
        static fn(array $item): array => [$item['type'], $item['title'], str_starts_with($item['url'], 'https://alpha.test/')],
        Projects::applyStructure(Projects::require('pa-left', $id), "# A book\n\nB.\n\n" . $chapters, true)['left_in_wiki']
    );
    same([['page', 'Second', true]], $apply("1. Uno\n   C.\n   1. First\n      s"), 'the page, with its address; the chapter is only renamed');
    same([], $apply("1. Uno\n   C.\n   1. First\n      s"), 'once');
    same([['chapter', 'Uno', true], ['page', 'First', true]], $apply("1. Other\n   C.\n   1. Else\n      s"), 'and a chapter that goes');
});

test('a course handed over finds its book again', static function (): void {
    Users::create('pa-from', 'Some-Passw0rd-1', 'user', 'F');
    Users::create('pa-to', 'Some-Passw0rd-1', 'user', 'T');
    ['id' => $id] = paCourse('pa-from');
    paPush('pa-from', $id);
    $notes = implode(' ', Transfers::course($id, 'pa-to')['notes']);
    ok(str_contains($notes, 'https://alpha.test/books/'), 'the note names the address: ' . $notes);
    $profile = (int)Profiles::create('pa-to', 'Theirs', array_replace(Profiles::defaults(), ['bookstack' => [
        ['id' => 'other-id', 'name' => 'W', 'base_url' => 'https://alpha.test', 'token_id' => 't', 'token_secret' => 's'],
    ]]))['id'];
    PaWikis::$by['other-id'] = PaWikis::$by['alpha'];
    Projects::updateWithProfile('pa-to', $id, ['profile_id' => $profile]);
    paPush('pa-to', $id);
    same(1, count(PaWikis::$by['other-id']->has['books']), 'and carries on with it');
});

/* ------------------------------------------------------------ text */

test('typography stays out of code, however the code is written', static function (): void {
    foreach ([
        "````markdown\n```js\nconst a = \"b\";\n```\nconst c = \"d\";\n````",
        'Use ``a "b" `c` "d"`` here.',
        "    const a = \"b\";\n    const c = \"d\";",
        "Written `with \"a\nbreak\"` in it.",
        '[docs]: https://example.com "A title"',
        'The slope $f\'(x)$ at $x = 1$.',
    ] as $code) {
        same($text = "Before.\n\n" . $code . "\n\nAfter.", Typography::apply($text, 'German'), 'untouched');
    }
    same("Mit ``` beginnt ein Block.\n\n„Text“\n\n```\n\"code\"\n```", Typography::apply("Mit ``` beginnt ein Block.\n\n\"Text\"\n\n```\n\"code\"\n```", 'German'), 'a fence mentioned in a sentence opens nothing');
    same("1. Schritt\n\n    Mehr „Text“ dazu.", Typography::apply("1. Schritt\n\n    Mehr \"Text\" dazu.", 'German'), 'the second paragraph of a list item is prose');
    same("Text[^1]\n\n[^1]: Eine „Fußnote“.", Typography::apply("Text[^1]\n\n[^1]: Eine \"Fußnote\".", 'German'), 'and so is a footnote');
    same('Fish &amp; chips', Typography::apply('Fish &amp; chips', 'French'), 'an entity is not punctuation');
});

test('an apostrophe at the end of a word closes nothing', static function (): void {
    foreach ([
        ['English', 'The "developers\' guide" explains it.', 'The “developers’ guide” explains it.'],
        ['English', '"Rock \'n\' roll" and \'single\' marks.', '“Rock ’n’ roll” and ‘single’ marks.'],
        ['Italian', 'Disse: "un po\' di zucchero" e basta.', 'Disse: «un po’ di zucchero» e basta.'],
        ['German', 'Er sagte: "Das ist Hans\' Auto."', 'Er sagte: „Das ist Hans’ Auto.“'],
        ['German', 'So \'ne Sache, wie geht\'s?', 'So ’ne Sache, wie geht’s?'],
    ] as [$language, $typed, $set]) {
        same($set, Typography::apply($typed, $language), $language);
        same($set, Typography::apply($set, $language), $language . ', a second time');
    }
});

test('a page is never emptied by a text the rules give up on', static function (): void {
    $page = 'Text (🔗 ' . str_repeat('word ', 40000);
    ok(strlen(Typography::apply($page, 'German')) >= strlen($page) - 1, 'a marker nobody closed');
});

test('a reference finds the page it means', static function (): void {
    $entry = static fn(int $id, string $title, int $chapter): array => ['type' => 'page', 'id' => $id, 'title' => $title, 'url' => 'https://w/' . $id, 'chapter' => $chapter];
    $index = LinkIndex::fromEntries([$entry(1, 'The `ref()` function', 1), $entry(2, 'Learning C++', 1), $entry(3, 'Learning C#', 1), $entry(4, 'Exercises', 1), $entry(5, 'Exercises', 2), $entry(6, 'Arrays, part 2', 2), $entry(7, 'Other', 1)]);
    $to = static fn(string $title, int $from = 0): string => preg_match('#\(https://w/(\d+)\)#', AutoLinker::render('(🔗 ' . $title . ')', $index, $from), $m) === 1 ? $m[1] : 'none';
    same(['1', '2', '3'], [$to('The `ref()` function'), $to('Learning C++'), $to('Learning C#')], 'code in a title, and C++ is not C#');
    same(['4', '5', '5'], [$to('Exercises', 7), $to('Exercises', 6), $to('Exercises')], 'the exercises of its own chapter');
    same('none', $to('Arrays, part 1'), 'part 1 is not a misspelt part 2');
    same(['`(🔗 Other)`', 1], [AutoLinker::render('`(🔗 Other)`', $index), AutoLinker::countMarkers('`(🔗 Other)` and (🔗 The `ref()` function)')], 'a marker inside code is code');
});

test('a page that begins and ends with a code block keeps both', static function (): void {
    $page = "```\nClient -> Server\n```\n\nText.\n\n```js\nconst a = 1;\n```";
    same($page, Markdown::stripLeadingHeading($page), 'two blocks');
    same("## A\n\n```js\nx\n```", Markdown::stripLeadingHeading("```markdown\n## A\n\n```js\nx\n```\n```"), 'a wrapper still goes');
    same(['C#', 'F#', 'vue'], Text::splitList('C#, F#, #vue'), 'and C# is a tag');
});

/* ----------------------------------------------------- looks and secrets */

test('a look loads the libraries it is made for and nothing else', static function (): void {
    $try = static fn(string $url): bool => (static function () use ($url): bool {
        try {
            BookStackDev::assertSafeSettings(['mermaid' => ['url' => $url]]);
            return true;
        } catch (HttpException) {
            return false;
        }
    })();
    foreach (['https://cdn.jsdelivr.net/npm/mermaid@12/dist/mermaid.esm.min.mjs', 'https://esm.sh/shiki@4', 'https://esm.sh/highlight.js@11', 'https://cdn.jsdelivr.net/npm/mathjax@4/tex-mml-chtml.js', 'https://cdnjs.cloudflare.com/ajax/libs/mermaid/12.4.1/mermaid.min.js', 'https://unpkg.com/@highlightjs/cdn-assets@11/highlight.min.js'] as $url) {
        ok($try($url), $url);
    }
    foreach (['https://cdn.jsdelivr.net/gh/evil/repo@main/x.js', 'https://esm.sh/evil', 'https://esm.sh/mermaid-evil', 'https://esm.sh/shiki@4?alias=a:evil', 'https://cdn.jsdelivr.net/npm/mermaid/../evil/x.js', 'https://evil.example/mermaid'] as $url) {
        ok(!$try($url), $url . ' is refused');
    }
    foreach (BookStackDev::catalogue() as $group) {
        foreach ($group['fields'] as $field) {
            ok(!str_starts_with((string)json_encode($field['default']), '"https:') || $try((string)$field['default']), 'every shipped address passes: ' . $group['key'] . '.' . $field['key']);
        }
    }
});

test('a profile whose secrets do not change can be saved while new ones are locked', static function (): void {
    ['profile' => $profile] = paCourse('pa-locked');
    $look = (int)BookStackDev::create('pa-locked', 'L')['id'];
    $was = Meta::get('security.verdict');
    Hardening::$enforceInCli = true;
    try {
        $data = Profiles::data('pa-locked', $profile);
        Profiles::update('pa-locked', $profile, 'P', ['language' => 'German'] + $data);
        same('German', Profiles::data('pa-locked', $profile)['language'], 'another language');
        BookStackDev::assignInstances('pa-locked', $look, ['alpha']);
        same(['alpha', 's'], [BookStackDev::instancesUsing('pa-locked', $look)[0]['instance_id'] ?? '', Profiles::data('pa-locked', $profile)['bookstack'][0]['token_secret']], 'a look, and the token stays');
        $data['bookstack'][0]['token_secret'] = 'another';
        raises(static fn() => Profiles::update('pa-locked', $profile, 'P', $data), 'a new secret');
    } finally {
        Hardening::$enforceInCli = false;
    }
});

test('the tidying up after the publishing tests', static function (): void {
    Publisher::$clientFactory = null;
    ok(true, 'done');
});
