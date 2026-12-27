<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Work that takes longer than whoever stands in between is willing to wait: an
 * answer is kept for a browser that was cut off, and what is held by a lease
 * stays held for as long as somebody is at it, and no longer.
 */

use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\Provider\OpenAiCompatibleProvider;
use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Support\Db;
use CourseForge\Support\Http;
use CourseForge\Support\HttpException;
use CourseForge\Support\LateAnswer;
use CourseForge\Support\Runtime;

/** What is called to say "still here" during something, however long ago the last time was. */
function laPulses(callable $body): int
{
    $beats = 0;
    (new ReflectionProperty(Runtime::class, 'pulsed'))->setValue(null, 0);
    Runtime::keepAlive(static function () use (&$beats): void {
        $beats++;
    }, $body);
    return $beats;
}

test('an answer nobody was there to take is kept for whoever asked', static function (): void {
    $name = str_repeat('ab', 16);
    same(null, LateAnswer::find('la-anna', $name), 'a request nobody made');

    LateAnswer::expect('la-anna', $name);
    same(null, LateAnswer::find('la-anna', $name), 'nor is a short one written down');
    LateAnswer::open();
    same(['pending' => true], LateAnswer::find('la-anna', $name), 'a long one is, while it is at work');

    LateAnswer::store(422, '{"ok":false,"error":"No."}');
    same(['answer' => ['status' => 422, 'body' => ['ok' => false, 'error' => 'No.']]], LateAnswer::find('la-anna', $name), 'then its answer, as it was');
    same(null, LateAnswer::find('la-ben', $name), 'and for nobody else');
});

test('a request the browser sent twice is carried out once', static function (): void {
    $name = str_repeat('cd', 16);
    LateAnswer::expect('la-anna', $name);
    LateAnswer::open();
    LateAnswer::expect('la-anna', $name); // the same request, arriving in another process
    $e = raises(static fn() => LateAnswer::open(), 'the second time');
    ok($e instanceof HttpException && $e->status() === 409 && $e->extra() === ['late' => true], 'the browser is told to wait for the first');
});

test('a request whose process was ended says so, and does not keep anybody waiting', static function (): void {
    $name = str_repeat('ef', 16);
    LateAnswer::expect('la-anna', $name);
    LateAnswer::open();
    foreach (glob(CF_DATA . '/answers/*') ?: [] as $file) {
        filesize($file) === 0 && touch($file, time() - 300);
    }
    $found = LateAnswer::find('la-anna', $name);
    same(500, $found['answer']['status'] ?? null, 'it is over');
    ok(str_contains((string)$found['answer']['body']['error'], 'in the background'), 'with something to do about it');
});

test('a name from outside is a name and not a path', static function (): void {
    foreach (['', '../../config', str_repeat('A', 32), str_repeat('a', 33), "ab\n"] as $name) {
        LateAnswer::expect('la-anna', $name);
        LateAnswer::open();
        same(null, LateAnswer::find('la-anna', $name), json_encode($name));
    }
});

test('whoever holds something says so while a request is waited for', static function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $address = (string)stream_socket_get_name($server, false);
    // Nobody ever answers on it: the request runs into its time limit.
    $beats = laPulses(static function () use ($address): void {
        Http::request('GET', 'http://' . $address . '/', [], null, 2);
    });
    fclose($server);
    same(1, $beats, 'once, although the request ran for two seconds');
    same(0, laPulses(static fn() => null), 'and nothing is said where nothing is waited for');
});

test('one that cannot be renewed does not stop the work', static function (): void {
    $order = [];
    $result = Runtime::keepAlive(static function () use (&$order): void {
        $order[] = 'outer';
    }, static fn(): string => Runtime::keepAlive(static function (): void {
        throw new RuntimeException('the database is busy');
    }, static function (): string {
        Runtime::pulse(true);
        return 'done';
    }));
    same(['done', ['outer']], [$result, $order], 'and the others are renewed all the same');
});

test('a page nobody has been writing for some minutes can be written again', static function (): void {
    $profile = Profiles::create('la-lost', 'p', array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'la', 'name' => 'A', 'kind' => 'oai-compat', 'base_url' => 'https://model.test/v1', 'api_key' => 'k']],
        'models' => ['page' => ['ai_id' => 'la', 'model' => 'm'], 'overview' => ['ai_id' => 'la', 'model' => 'm']],
    ]));
    $project = Projects::create('la-lost', 'T', 'Topic', (int)$profile['id']);
    Projects::applyStructure($project, "# T\n\nB.\n\n1. One\n   A goal.\n   1. Page\n      scope\n");
    Projects::patchDetails('la-lost', (int)$project['id'], [], ['quality_level' => 'classic']);
    $id = (int)Pages::outline((int)$project['id'])[0]['id'];
    $seen = new ArrayObject();
    Providers::$factory = static fn(): OpenAiCompatibleProvider => new class ($seen, $id) extends OpenAiCompatibleProvider {
        public function __construct(private readonly ArrayObject $seen, private readonly int $page)
        {
            parent::__construct(['base_url' => 'https://model.test/v1', 'api_key' => 'k']);
        }

        public function chat(AiRequest $request): string
        {
            // Four minutes into the answer, and still at it.
            Db::run('UPDATE pages SET updated_at = updated_at - 240 WHERE id = ?', [$this->page]);
            Runtime::pulse(true);
            $this->seen[] = Pages::take((int)Db::row('SELECT project_id FROM pages WHERE id = ?', [$this->page])['project_id'], $this->page);
            return '## Text';
        }
    };
    try {
        PageGenerator::run(Profiles::data('la-lost', (int)$profile['id']), Projects::require('la-lost', (int)$project['id']), $id);
    } finally {
        Providers::$factory = null;
    }
    same([false], $seen->getArrayCopy(), 'not while somebody is at it, however long it takes');

    Pages::update($id, ['status' => 'generating']);
    ok(!Pages::take((int)$project['id'], $id), 'nor right after');
    Db::run('UPDATE pages SET updated_at = ? WHERE id = ?', [time() - 200, $id]);
    ok(Pages::take((int)$project['id'], $id), 'but once nothing has been heard for three minutes');
});
