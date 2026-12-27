<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * What the review before 5.6.0 found in the tools a connected client works
 * with: what they do with an argument they do not know, how much of a large
 * course fits into an answer, and what they changed without saying so.
 */

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\Provider\OpenAiCompatibleProvider;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\McpClients;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Domain\Runs;
use CourseForge\Mcp\Server;
use CourseForge\Mcp\Tools;
use CourseForge\Publish\Targets;
use CourseForge\Security\Actor;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;

/** @param array<string,mixed> $args @return array<string,mixed> */
function maCall(string $owner, string $tool, array $args): array
{
    return (array)Tools::call(Actor::make($owner, $owner, Actor::ROLE_USER), $tool, $args)['data'];
}

/** The sentence a tool refuses with. @param array<string,mixed> $args */
function maRefusal(string $owner, string $tool, array $args): string
{
    return raises(static fn() => maCall($owner, $tool, $args), $tool . ' ' . json_encode($args))->getMessage();
}

function maProfile(string $owner): int
{
    return (int)Profiles::create($owner, 'p', array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'ma', 'name' => 'A', 'kind' => 'oai-compat', 'base_url' => 'https://model.test/v1', 'api_key' => 'k']],
        'models' => ['page' => ['ai_id' => 'ma', 'model' => 'm'], 'overview' => ['ai_id' => 'ma', 'model' => 'm']],
        'bookstack' => [
            ['id' => 'live', 'name' => 'Our wiki', 'base_url' => 'https://live.test', 'token_id' => 'a', 'token_secret' => 'b'],
            ['id' => 'test', 'name' => 'Try-out', 'base_url' => 'https://test.test', 'token_id' => 'a', 'token_secret' => 'b'],
        ],
    ]))['id'];
}

/** @return array<string,mixed> */
function maCourse(string $owner, ?int $profile = null, string $chapters = "1. One\n   A.\n   1. First\n      s1\n   2. Second\n      s2\n"): array
{
    $project = Projects::create($owner, 'Book', 'Topic', $profile);
    Projects::applyStructure($project, "# Book\n\nAbout it.\n\n" . $chapters);
    Projects::patchDetails($owner, (int)$project['id'], [], [Details::LEVEL => 'classic']);
    return Projects::require($owner, (int)$project['id']);
}

/* --------------------------------------------------------------- arguments */

test('an argument a tool does not have is refused, not ignored', static function (): void {
    $id = (int)maCourse('ma-args', maProfile('ma-args'))['id'];
    $said = maRefusal('ma-args', 'start_run', ['course_id' => $id, 'page_ids' => [1]]);
    ok(str_contains($said, '"page_ids"') && str_contains($said, 'did you mean "pages"'), 'with the one that was meant: ' . $said);
    ok(str_contains($said, 'Nothing was done'), 'and that nothing happened');
    same(0, (int)Db::row("SELECT COUNT(*) AS n FROM batch_jobs WHERE username = 'ma-args'")['n'], 'which is true');

    ok(str_contains(maRefusal('ma-args', 'create_my_connection', ['name' => 'x', 'scope' => ['pages']]), '"scopes"'), 'a permission that was misspelt');
    ok(str_contains(maRefusal('ma-args', 'create_my_connection', ['name' => 'x', 'ttl_days' => '30 days']), 'whole number'), 'a number that is none');
    ok(str_contains(maRefusal('ma-args', 'fix_typography', ['course_id' => $id, 'preview' => 'only']), 'true or false'), 'a yes that is neither');
    ok(str_contains(maRefusal('ma-args', 'set_publish_targets', ['course_id' => $id, 'targets' => [['instance' => 'live', 'enable' => false]]]), 'targets[0].enabled'), 'and one inside a list');
});

test('what used to work goes on working', static function (): void {
    $id = (int)maCourse('ma-old', maProfile('ma-old'))['id'];
    same(2, maCall('ma-old', 'list_pages', ['course_id' => (string)$id, 'only' => null])['count'], 'an id written as text, and a null');
    same(['live'], array_column(Targets::replaceAll('ma-old', $id, [['instance_id' => 'live']]), 'instance_id'), 'a destination');
    maCall('ma-old', 'set_publish_targets', ['course_id' => $id, 'targets' => [['instance_id' => 'test', 'enabled' => 'false']]]);
    same([['test', 0]], array_map(static fn(array $row): array => [$row['instance_id'], (int)$row['enabled']], Targets::all($id)), 'named as it once was');
});

test('every tool named in what a client reads is a tool', static function (): void {
    $names = array_keys(Tools::registry());
    $verbs = 'get|set|list|create|update|delete|add|apply|preview|generate|store|start|estimate|poll|cancel|write|fix|publish|resolve|attach|detach|issue|revoke|install|rollback|reset|rotate|transfer|change|rename';
    $known = ['fix_overlaps', 'publish_targets', 'publish_items', 'update_history', 'apply_structure_removals'];
    foreach (Tools::registry() as $tool) {
        array_push($known, ...array_keys($tool->properties));
    }
    $wrong = [];
    foreach ([...glob(CF_ROOT . '/src/Mcp/*.php') ?: [], ...glob(CF_ROOT . '/src/Mcp/Handlers/*.php') ?: []] as $file) {
        foreach (PhpToken::tokenize((string)file_get_contents($file)) as $token) {
            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])
                && preg_match_all('/(?<![\w.$>-])((?:' . $verbs . ')_[a-z_]+[a-z])(?![\w(])/', $token->text, $found) > 0) {
                foreach (array_diff($found[1], $names, $known) as $name) {
                    $wrong[] = basename($file) . ':' . $token->line . ' ' . $name;
                }
            }
        }
    }
    same([], $wrong, 'a name nothing answers to');
});

/* ------------------------------------------------------------- connections */

test('what a connection issues ends with it at the latest', static function (): void {
    $now = time();
    $parent = McpClients::create('ma-conn', 'week', [], 7)['client'];
    $ends = static fn(int $days): int => (int)McpClients::create('ma-conn', 'child', [], $days, '', (int)$parent['id'])['client']['expires_at'];
    same((int)$parent['expires_at'], $ends(0), 'one that was to last for ever');
    same((int)$parent['expires_at'], $ends(30), 'or longer');
    ok($ends(2) <= $now + 2 * 86400 + 5, 'a shorter one keeps its own end');
    same(0, (int)McpClients::create('ma-conn', 'mine', [], 0)['client']['expires_at'], 'and one a person makes may last');
});

/* ----------------------------------------------------------------- details */

test('a quality level can be chosen over MCP, and a reset leaves it alone', static function (): void {
    $id = (int)maCourse('ma-level', maProfile('ma-level'))['id'];
    $values = static fn(array $answer): array => array_column($answer['values'], null, 'key');
    $set = $values(maCall('ma-level', 'set_details', ['course_id' => $id, 'values' => ['quality_level' => 'thorough', 'page_effort' => 'high', 'min_length' => 900]]));
    same(['thorough', 'high', 900], [$set['quality_level']['effective'], $set['page_effort']['effective'], $set['min_length']['effective']], 'all three are set');
    same('quality level', $set['max_length']['from'], 'a value the level brings says where it comes from');
    ok(str_contains(maRefusal('ma-level', 'set_details', ['course_id' => $id, 'values' => ['quality_level' => 'best']]), 'balanced'), 'a level that does not exist is refused with those that do');

    $reset = $values(maCall('ma-level', 'reset_details', ['course_id' => $id]));
    same(['thorough', null, null], [$reset['quality_level']['own'], $reset['page_effort']['own'], $reset['min_length']['own']], 'the level stays, the rest goes');
    same(false, maCall('ma-level', 'reset_details', ['course_id' => $id])['cleared'], 'and there is nothing more to clear');
});

test('of two lengths that contradict each other the closer one counts', static function (): void {
    $course = ['features' => [], 'params' => ['quality_level' => 'classic', 'min_length' => 2000, 'max_length' => 4000]];
    $of = static fn(array $params): array => array_intersect_key(
        Details::resolve($course, ['features' => [], 'params' => $params])['params'], ['min_length' => 1, 'max_length' => 1]
    );
    same(['min_length' => 400, 'max_length' => 800], $of(['max_length' => 800]), 'a chapter with short pages in a course of long ones');
    same(['min_length' => 6000, 'max_length' => 12000], $of(['min_length' => 6000]), 'and the other way round');
    same(['min_length' => 900, 'max_length' => 100], $of(['min_length' => 900, 'max_length' => 100]), 'two made in one place are for a person to sort out');
});

test('a page is not asked for "between 800 and 0 words"', static function (): void {
    $profile = maProfile('ma-length');
    $project = maCourse('ma-length', $profile);
    $id = (int)$project['id'];
    $said = static function (array $params) use ($id, $profile): string {
        Projects::patchDetails('ma-length', $id, [], $params);
        $system = PageGenerator::plan(Profiles::data('ma-length', $profile), Projects::require('ma-length', $id), (int)Pages::outline($id)[0]['id'])['system'];
        return preg_match('/^- The body of this page.*$/m', $system, $m) === 1 ? $m[0] : '';
    };
    ok(str_contains($said(['min_length' => 800, 'max_length' => 0]), 'at least 800 words'), 'only the lower bound');
    ok(str_contains($said(['min_length' => 0, 'max_length' => 700]), 'at most 700 words'), 'only the upper one');
    ok(str_contains($said(['min_length' => 300, 'max_length' => 700]), 'between 300 and 700 words'), 'both, in the words of the library');
    same('', $said(['min_length' => 0, 'max_length' => 0]), 'or none');
});

/* ------------------------------------------------------------- update_course */

test('a mistyped destination changes nothing, and another one forgets no book', static function (): void {
    $id = (int)maCourse('ma-dest', maProfile('ma-dest'))['id'];
    Targets::replaceAll('ma-dest', $id, [['instance_id' => 'live']]);
    Targets::update((int)Targets::primary($id)['id'], ['book_id' => 7]);

    $said = maRefusal('ma-dest', 'update_course', ['course_id' => $id, 'name' => 'New', 'bookstack_instance' => 'lvie']);
    ok(str_contains($said, '"live" (Our wiki)'), 'the ones there are: ' . $said);
    maRefusal('ma-dest', 'update_course', ['course_id' => $id, 'name' => 'New', 'shelf_id' => 'abc']);
    same(['Book', 7], [Projects::require('ma-dest', $id)['name'], (int)Targets::primary($id)['book_id']], 'neither half of the call was carried out');

    $answer = maCall('ma-dest', 'update_course', ['course_id' => $id, 'bookstack_instance' => 'Try-out']);
    ok(str_contains((string)$answer['note'], 'switched off'), 'going elsewhere says what becomes of the book');
    same([['test', 1, null], ['live', 0, 7]], array_map(
        static fn(array $row): array => [$row['instance_id'], (int)$row['enabled'], $row['book_id'] === null ? null : (int)$row['book_id']], Targets::all($id)
    ), 'which is remembered');
});

test('a book title set over MCP is in the outline too', static function (): void {
    $id = (int)maCourse('ma-title')['id'];
    maCall('ma-title', 'update_course', ['course_id' => $id, 'book_title' => 'A better title', 'book_description' => 'And what it is about.']);
    $read = maCall('ma-title', 'get_structure', ['course_id' => $id]);
    ok(str_starts_with($read['structure'], "# A better title\n\nAnd what it is about."), 'where the next apply reads it');
    maCall('ma-title', 'apply_structure', ['course_id' => $id, 'structure' => $read['structure']]);
    same('A better title', Projects::require('ma-title', $id)['book_title'], 'and leaves it');
});

/* ---------------------------------------------------------------- outlines */

test('the brief for an outline asks for scopes, and losing them is said', static function (): void {
    $id = (int)maCourse('ma-scope')['id'];
    $brief = maCall('ma-scope', 'get_structure_brief', ['course_id' => $id]);
    ok(str_contains($brief['required_format'], 'scope of this page') && str_contains(implode(' ', $brief['format_rules']), 'six spaces'), 'the format shows them');

    $bare = "# Book\n\nAbout it.\n\n1. One\n   A.\n   1. First\n   2. Second\n";
    ok(str_contains(implode(' ', maCall('ma-scope', 'preview_structure', ['structure' => $bare])['problems']), '2 of 2 pages have no scope'), 'the preview says when they are missing');
    same(['First', 'Second'], maCall('ma-scope', 'apply_structure', ['course_id' => $id, 'structure' => $bare])['lost_scopes'], 'and so does the apply');
});

test('an outline designed while somebody changed the old one is handed back', static function (): void {
    $profile = maProfile('ma-race');
    $project = maCourse('ma-race', $profile);
    $id = (int)$project['id'];
    $answer = "# Book\n\nAbout it.\n\n1. One\n   A.\n   1. First\n      s1\n   2. Third\n      s3\n";
    $changed = true;
    Providers::$factory = static fn(): OpenAiCompatibleProvider => new class ($answer, $id, $changed) extends OpenAiCompatibleProvider {
        public function __construct(private readonly string $answer, private readonly int $id, private readonly bool $changed)
        {
            parent::__construct(['base_url' => 'https://model.test/v1', 'api_key' => 'k']);
        }

        public function chat(AiRequest $request): string
        {
            if ($this->changed) {
                Chapters::update((int)Chapters::ordered($this->id)[0]['id'], ['title' => 'Renamed meanwhile']);
                Projects::resyncStructure('ma-race', $this->id);
            }
            return $this->answer;
        }
    };
    try {
        $given = maCall('ma-race', 'generate_structure', ['course_id' => $id, 'feedback' => 'Something']);
        same([false, trim($answer)], [$given['applied'], $given['structure']], 'with what was paid for');
        ok(str_contains($given['reason'], 'while the model was working'), 'and why');
        same('Renamed meanwhile', Chapters::ordered($id)[0]['title'], 'the change stands');
        $changed = false;
        same(true, maCall('ma-race', 'generate_structure', ['course_id' => $id, 'feedback' => 'Something'])['applied'], 'without one it is applied');
    } finally {
        Providers::$factory = null;
    }
});

/* ------------------------------------------------------------------- sizes */

/** Forty chapters of ten pages, with descriptions as long as the prompt asks for, in German. */
function maBigCourse(): int
{
    static $id = 0;
    if ($id !== 0) {
        return $id;
    }
    $prose = trim(str_repeat('Dieses Kapitel führt durch die Grundlagen, ordnet sie ein und zeigt an Beispielen, worauf es später ankommt. ', 38));
    $outline = "# Großer Kurs\n\n" . $prose . "\n\n";
    for ($c = 1; $c <= 40; $c++) {
        $outline .= "$c. Kapitel $c: Überblick und Einordnung {{Grundlagen, Praxis}}\n   $prose\n";
        for ($p = 1; $p <= 10; $p++) {
            $outline .= "   $p. Seite $c.$p über Schlüsselbegriffe und ihre Anwendung {{Übung}}\n      Begriffe $c.$p; Anwendung $c.$p; typische Fehler; was die nächste Seite voraussetzt\n";
        }
    }
    $project = Projects::create('ma-big', 'Großer Kurs', 'Alles', null);
    Projects::applyStructure($project, $outline);
    $id = (int)$project['id'];
    Research::store('ma-big', $id, str_repeat("- Ein Befund mit Quelle: https://example.test/quelle\n", 250), Research::SOURCE_CLIENT);
    $pages = Pages::outline($id);
    foreach (array_slice($pages, 0, 300) as $page) {
        Pages::update((int)$page['id'], ['content' => str_repeat("Ein Absatz über das Thema.\n\n", 200), 'status' => 'generated']);
    }
    foreach (array_slice(Chapters::ordered($id), 0, 35) as $chapter) {
        ChapterPlans::store($id, (int)$chapter['id'], str_repeat("- Eine Tatsache für die Seiten.\n", 200), 'client');
    }
    return $id;
}

test('what can be read about a large course arrives whole', static function (): void {
    $id = maBigCourse();
    $bounded = new ReflectionMethod(Server::class, 'bounded');
    $me = Actor::make('ma-big', 'ma-big', Actor::ROLE_USER);
    $read = 0;
    foreach (Tools::registry() as $tool) {
        if (!$tool->readOnly || $tool->admin || $tool->required !== ['course_id'] || $tool->openWorld === true) {
            continue;
        }
        $calls = [['course_id' => $id]];
        if ($tool->name === 'get_course') {
            $calls[] = ['course_id' => $id, 'include_content' => true];
        }
        if ($tool->name === 'get_structure_brief') {
            $calls[] = ['course_id' => $id, 'feedback' => 'Add a chapter.'];
        }
        foreach ($calls as $args) {
            try {
                $result = Tools::call($me, $tool->name, $args);
            } catch (HttpException) {
                continue; // needs a profile, or a wiki, which this course has not
            }
            $sent = $bounded->invoke(null, $result, $tool->name);
            same($result['text'], $sent['text'], $tool->name . ' ' . json_encode($args) . ' was cut, at ' . number_format(mb_strlen($result['text'])) . ' characters');
            ok(json_decode($sent['text'], true) !== null, $tool->name . ' is readable');
            $read++;
        }
    }
    ok($read >= 12, 'a good many tools were asked: ' . $read);
});

test('a course with long descriptions can be read to its end', static function (): void {
    $id = maBigCourse();
    $seen = 0;
    $from = null;
    for ($round = 1; $round <= 20; $round++) {
        $answer = maCall('ma-big', 'get_course', ['course_id' => $id, 'include_content' => true, 'content_from_page_id' => $from]);
        ok(mb_strlen(Tools::json($answer)) < 500000, 'it fits, outline and all');
        $seen += $answer['content']['pages_included'];
        $from = $answer['content']['next_page_id'];
        if ($from === null) {
            break;
        }
    }
    same(300, $seen, 'every page once');
    ok($round > 1, 'in more than one go: ' . $round);
    ok(array_search('content', array_keys($answer), true) < array_search('chapters', array_keys($answer), true), 'and where to go on stands in front of the text');
});

test('an answer that is too long all the same says so first, and is measured in letters', static function (): void {
    $bounded = new ReflectionMethod(Server::class, 'bounded');
    $cyrillic = str_repeat('Ж', 119000);
    same($cyrillic, $bounded->invoke(null, ['text' => $cyrillic, 'data' => []], 'whoami')['text'], '119,000 letters are fewer than 120,000');
    $cut = $bounded->invoke(null, ['text' => str_repeat('Ж', 130000), 'data' => ['x' => 1]], 'whoami');
    ok(str_starts_with($cut['text'], '[CourseForge: this result was 130,000 characters'), 'the notice comes first');
    ok(mb_check_encoding($cut['text'], 'UTF-8') && $cut['data'] === null, 'and it is still text');
});

/* ------------------------------------------------------------ what is next */

test('a client is not sent in circles', static function (): void {
    $id = (int)maCourse('ma-next', maProfile('ma-next'))['id'];
    $next = static fn(): array => maCall('ma-next', 'get_next_step', ['course_id' => $id]);
    same('writing', $next()['state'], 'pages to write');

    $pages = array_column(Pages::outline($id), 'id');
    $run = Runs::reserve('ma-next', $id, null, 'page', ['mode' => Runs::MODE_BATCH, 'provider' => 'x', 'ai_id' => 'ma', 'model' => 'm'],
        array_map(static fn(mixed $page): array => ['page_id' => (int)$page, 'custom_id' => 'cf-page-' . $page, 'title' => 'P'], $pages));
    array_map(static fn(mixed $page) => Pages::update((int)$page, ['status' => 'queued']), $pages);
    $step = $next();
    same(['running', 'poll_run', ['run_id' => $run]], [$step['state'], $step['next']['tool'], $step['next']['arguments']], 'all of them in a run');
    Runs::discard($run);

    foreach ($pages as $page) {
        Pages::update((int)$page, ['status' => 'generated', 'content' => '## Text']);
    }
    same('written', $next()['state'], 'nowhere to publish to');
    Targets::replaceAll('ma-next', $id, [['instance_id' => 'live']]);
    same('ready_to_publish', $next()['state'], 'then something to publish');
});

test('research that cannot be done is not demanded for ever', static function (): void {
    $project = Projects::create('ma-stuck', 'Book', 'Topic', null);
    $id = (int)$project['id'];
    $step = maCall('ma-stuck', 'get_next_step', ['course_id' => $id]);
    same('needs_research', $step['state'], 'the default level researches');
    ok(str_contains($step['then'], 'no web search') && str_contains($step['then'], 'get_structure_brief'), 'and there is a way on without: ' . $step['then']);

    $step = (array)Tools::call(Actor::make('ma-stuck', 'ma-stuck', Actor::ROLE_USER), 'get_next_step', ['course_id' => $id],
        ['courses', 'structure', 'pages'])['data'];
    same(['needs_outline', 'get_structure_brief'], [$step['state'], $step['next']['tool']], 'a connection without the research tools designs the outline');
});

test('text somebody else saved is not written over by a client that read the old one', static function (): void {
    $id = (int)maCourse('ma-hash')['id'];
    $page = (int)Pages::outline($id)[0]['id'];
    Pages::update($page, ['content' => 'First', 'status' => 'generated']);
    $hash = maCall('ma-hash', 'get_page', ['course_id' => $id, 'page_id' => $page])['page']['content_hash'];
    Pages::update($page, ['content' => 'Second, by a person']);
    $e = raises(static fn() => maCall('ma-hash', 'write_page', ['course_id' => $id, 'page_id' => $page, 'content' => 'Mine', 'content_hash' => $hash]), 'the late one');
    same(409, $e->status(), 'is told');
    same('Second, by a person', Pages::require($id, $page)['content'], 'and nothing is lost');
    maCall('ma-hash', 'write_page', ['course_id' => $id, 'page_id' => $page, 'content' => 'Mine']);
    same('Mine', Pages::require($id, $page)['content'], 'without the hash it is written, as before');
});

test('a preview says what an outline would do to a course', static function (): void {
    $id = (int)maCourse('ma-preview')['id'];
    Pages::update((int)Pages::outline($id)[1]['id'], ['content' => 'Text', 'status' => 'generated']);
    $outline = "# Book\n\nAbout it.\n\n1. Uno\n   A.\n   1. First\n      s1\n2. More\n   B.\n   1. Third\n      s3\n";
    $would = maCall('ma-preview', 'preview_structure', ['structure' => $outline, 'course_id' => $id])['in_the_course'];
    same([1, ['Third'], ['Second'], ['Second'], [['from' => 'One', 'to' => 'Uno']]],
        [$would['pages_kept'], $would['pages_added'], $would['pages_deleted'], $would['deleted_with_text'], $would['chapters_renamed']], 'kept, added, deleted, with text, renamed');
    same(null, maCall('ma-preview', 'preview_structure', ['structure' => $outline])['in_the_course'], 'and nothing about a course nobody named');
    same(2, count(Pages::outline($id)), 'nothing was changed');
});
