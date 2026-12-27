<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Quality levels and what they bring: a course researched once, chapters
 * planned before they are written, pages that continue each other, a check
 * afterwards, and an account of what all of it used.
 *
 * Most of this fails without an error when it breaks. A page written without
 * its chapter plan is still a page, one written without the facts reads
 * perfectly well, and a level that quietly does nothing looks like a level.
 */

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\ChapterPlanner;
use CourseForge\Ai\Completion;
use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\PageReviewer;
use CourseForge\Ai\Provider\AnthropicProvider;
use CourseForge\Ai\Provider\GeminiProvider;
use CourseForge\Ai\Provider\OpenAiCompatibleProvider;
use CourseForge\Ai\Provider\OpenAiProvider;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Ai\Provider\SearchCapable;
use CourseForge\Ai\Run\BatchDriver;
use CourseForge\Ai\Run\LiveDriver;
use CourseForge\Ai\Run\RunManager;
use CourseForge\Ai\StructureGenerator;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Usage;
use CourseForge\Domain\ChapterPlans;
use CourseForge\Domain\Chapters;
use CourseForge\Domain\Details;
use CourseForge\Domain\Overlaps;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Research;
use CourseForge\Domain\Runs;
use CourseForge\Domain\UsageLog;
use CourseForge\Mcp\Scopes;
use CourseForge\Mcp\Tools;
use CourseForge\Security\Actor;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Lock;
use CourseForge\Support\Runtime;

/** A model that writes down what it was asked and answers by what it was asked for. */
final class QModel extends OpenAiCompatibleProvider implements SearchCapable
{
    /** @var AiRequest[] */
    public array $asked = [];

    /** @var array<string,string> */
    public array $answers = [];

    public bool $searches = true;

    /** Thrown instead of an answer, as often as there are entries. @var Throwable[] */
    public array $failures = [];

    /** What a submission does; null leaves the ordinary, unreachable queue. */
    public ?Closure $onSubmit = null;

    /** @var string[] */
    public array $withdrawn = [];

    public function __construct()
    {
        parent::__construct(['base_url' => 'https://model.test/v1', 'api_key' => 'k']);
    }

    public function chat(AiRequest $request): string
    {
        $this->asked[] = $request;
        if ($this->failures !== []) {
            throw array_shift($this->failures);
        }
        Usage::note(['usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 200,
            'prompt_tokens_details' => ['cached_tokens' => 800], 'completion_tokens_details' => ['reasoning_tokens' => 50]]]);
        $kind = self::purpose($request);
        return $this->answers[$kind] ?? match ($kind) {
            'briefing' => "## Versions\n\n- FOUND-IT: version 9 is current.",
            'plan' => "## Facts to teach from\n\n- PLAN-FACT\n\n## Page: whatever",
            'review' => 'NOTHING',
            'outline' => "# T\n\nB.\n\n1. One\n   C.\n   1. P\n      s",
            default => "## Written\n\nPage number " . count($this->asked) . '.',
        };
    }

    /** @param array<int,BatchItemRequest> $items */
    public function submitBatch(array $items): BatchHandle
    {
        return $this->onSubmit !== null ? ($this->onSubmit)($items) : parent::submitBatch($items);
    }

    public function canCancel(): bool
    {
        return true;
    }

    public function cancelBatch(BatchHandle $handle): bool
    {
        $this->withdrawn[] = $handle->remoteId;
        return true;
    }

    public static function purpose(AiRequest $request): string
    {
        return match (true) {
            str_contains($request->system, 'You research subjects') => 'briefing',
            str_contains($request->system, "you write the chapter's plan") => 'plan',
            str_contains($request->system, 'technical reviewer') => 'review',
            str_contains($request->system, 'curriculum architect') => 'outline',
            default => 'page',
        };
    }

    /** @return string[] */
    public function kinds(): array
    {
        return array_map(self::purpose(...), $this->asked);
    }

    public function supportsSearch(): bool
    {
        return $this->searches;
    }

    public function searchesInQueue(): bool
    {
        return $this->searches;
    }

    public function searchModels(): array
    {
        return [];
    }

    public function searchNote(): string
    {
        return '';
    }
}

const Q_OUTLINE = "# Vue\n\nA course.\n\n"
    . "1. Basics\n   GOAL-A\n   1. Refs\n      ref; value\n   2. Computed\n      computed; caching\n   3. Watchers\n      watch; cleanup\n"
    . "2. Beyond\n   GOAL-B\n   1. Composables\n      sharing logic\n   2. Provide\n      provide; inject\n";

/** @return array{project:array<string,mixed>,profile:array<string,mixed>,model:QModel,pages:array<int,array<string,mixed>>} */
function qCourse(string $owner, string $level = ''): array
{
    $profile = Profiles::create($owner, 'q', array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'q', 'name' => 'AI', 'kind' => 'oai-compat', 'base_url' => 'https://model.test/v1', 'api_key' => 'k']],
        'models' => ['page' => ['ai_id' => 'q', 'model' => 'm'], 'overview' => ['ai_id' => 'q', 'model' => 'm']],
    ]));
    $project = Projects::create($owner, 'Vue', 'Vue 3', (int)$profile['id']);
    Projects::applyStructure($project, Q_OUTLINE);
    if ($level !== '') {
        Projects::patchDetails($owner, (int)$project['id'], [], ['quality_level' => $level]);
    }
    $model = new QModel();
    Providers::$factory = static fn(array $account): ?QModel => ($account['id'] ?? '') === 'q' ? $model : null;

    return [
        'project' => Projects::require($owner, (int)$project['id']),
        'profile' => Profiles::data($owner, (int)$profile['id']),
        'model' => $model,
        'pages' => Pages::outline((int)$project['id']),
    ];
}

/** @param array<string,mixed> $args @return array<string,mixed> */
function qCall(string $owner, string $tool, array $args): array
{
    return (array)Tools::call(Actor::make($owner, $owner, Actor::ROLE_USER), $tool, $args)['data'];
}

/* ---------------------------------------------------------------- levels */

test('a level brings its answers, and anything decided by hand beats it', static function (): void {
    $of = static fn(string $level, array $own = ['features' => [], 'params' => []]): array => Details::resolve(
        ['features' => $own['features'], 'params' => ['quality_level' => $level] + $own['params']]
    );

    same(Details::baseline()['features'], $of('classic')['features'], 'as in 5.5 adds nothing');
    same(3000, $of('classic')['params']['min_length'], 'not even to the length');

    $lean = $of('lean');
    same([true, true, false, false], [$lean['features']['course_research'], $lean['features']['chapter_plans'],
        $lean['features']['chapter_research'], $lean['features']['previous_pages']], 'lean researches once and plans');
    $balanced = $of('balanced');
    same([true, true, false], [$balanced['features']['chapter_research'], $balanced['features']['previous_pages'],
        $balanced['features']['fact_check']], 'balanced researches the plans and continues pages');
    $thorough = $of('thorough');
    same([true, true, false], [$thorough['features']['fact_check'], $thorough['features']['fix_overlaps'],
        $thorough['features']['web_research']], 'thorough checks, and still does not search on every page');
    ok($lean['params']['max_length'] < $balanced['params']['max_length'] && $balanced['params']['max_length'] < $thorough['params']['max_length'],
        'and pages grow with the level');

    $mine = $of('thorough', ['features' => ['fact_check' => Details::OFF], 'params' => ['min_length' => 700]]);
    same([false, 700], [$mine['features']['fact_check'], $mine['params']['min_length']], 'a decision by hand wins');
});

test('the closest level wins, a default the administrator changed beats it, and a row says what it follows', static function (): void {
    $course = ['features' => [], 'params' => ['quality_level' => 'lean']];
    $chapter = ['features' => [], 'params' => ['quality_level' => 'thorough']];
    same('thorough', Details::levelOf($course, $chapter), 'the chapter decides for itself');
    same(true, Details::resolve($course, $chapter)['features']['fact_check'], 'with everything that brings');

    $view = Details::describe($course, ['features' => [], 'params' => []]);
    same(1000, $view['inherited']['params']['min_length'], 'a row nobody decided follows the level chosen here');
    same('balanced', $view['inherited']['params']['quality_level'], 'the level itself follows the installation');

    Config::set('details.params.min_length.default', 900);
    Details::flush();
    try {
        same(900, Details::resolve($course)['params']['min_length'], 'the administrator said 900');
    } finally {
        Config::reset('details.params.min_length.default');
        Details::flush();
    }
});

test('a length chosen by hand is not contradicted by the level', static function (): void {
    $length = static function (array $own, string $level): array {
        $params = Details::resolve(['features' => [], 'params' => ['quality_level' => $level] + $own])['params'];
        return [$params['min_length'], $params['max_length']];
    };
    same([3000, 6000], $length(['min_length' => 3000], 'lean'), 'the level stops at 2,000, so its bound moves');
    same([400, 800], $length(['max_length' => 800], 'thorough'), 'and the other way round');
    same([1200, 2000], $length(['min_length' => 1200], 'lean'), 'a length that fits is left alone');
    same([900, 700], $length(['min_length' => 900, 'max_length' => 700], 'lean'), 'two decisions that clash stay as decided');
});

test('a level nobody offers is refused, and one that no longer exists is no decision', static function (): void {
    $error = raises(static fn() => Details::patch(['features' => [], 'params' => []], [], ['quality_level' => 'luxury']), 'refused');
    ok(str_contains($error->getMessage(), 'classic, lean, balanced, thorough'), 'and the ones there are are named');
    same([], Details::normalise(['params' => ['quality_level' => 'luxury']])['params'], 'a stored one is dropped');
    same([], Details::normalise(['params' => ['quality_level' => ['lean']]])['params'], 'and a list is not a level');
});

test('an existing course stays as it was when the installation is updated', static function (): void {
    ['project' => $project] = qCourse('q-old');
    $id = (int)$project['id'];
    Db::run('UPDATE projects SET settings = ? WHERE id = ?', ['{"features":{"anki":1},"params":{"min_length":500}}', $id]);

    $upgrade = new ReflectionMethod(Db::class, 'upgradeToV13');
    $upgrade->invoke(null, Db::pdo());
    $settings = Projects::settings(Projects::require('q-old', $id));
    same('classic', $settings['params']['quality_level'], 'it is on the level that adds nothing');
    same([1, 500], [$settings['features']['anki'], $settings['params']['min_length']], 'and keeps what it decided');

    Projects::patchDetails('q-old', $id, [], ['quality_level' => 'lean']);
    $upgrade->invoke(null, Db::pdo());
    same('lean', Projects::settings(Projects::require('q-old', $id))['params']['quality_level'], 'a second pass changes nothing');
});

/* -------------------------------------------------------------- research */

test('the facts are not filed under what must never be repeated', static function (): void {
    ['project' => $project, 'profile' => $profile, 'pages' => $pages] = qCourse('q-facts', 'classic');
    Research::store('q-facts', (int)$project['id'], "- FACT-ONE is new.", Research::SOURCE_CLIENT);
    $project = Projects::require('q-facts', (int)$project['id']);

    $course = PageGenerator::plan($profile, $project, (int)$pages[0]['id'])['shared']['course'];
    $facts = strpos($course, 'FACT-ONE');
    $map = strpos($course, 'never summarise it');
    ok($facts !== false && $map !== false && $facts < $map, 'the facts come before the block that forbids repeating it');
    ok(!str_contains(substr($course, 0, (int)$facts), 'orientation only'), 'and nothing ahead of them plays them down');
    ok(str_contains($course, 'Teach from them'), 'they are to be taught');
});

test('a course is researched once by its own model, before the outline and without searching twice', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model] = qCourse('q-brief', 'lean');
    StructureGenerator::run($profile, $project);

    same(['briefing', 'outline'], $model->kinds(), 'researched, then designed');
    same([true, false], [$model->asked[0]->research, $model->asked[1]->research], 'only the first one searches');
    ok(str_contains($model->asked[1]->system, 'FOUND-IT') && str_contains($model->asked[1]->system, 'Give every finding'),
        'the outline is designed from what was found, and told to give it a place');
    $stored = Projects::require('q-brief', (int)$project['id']);
    same(['model', true], [(string)$stored['research_source'], Research::has($stored)], 'and it is kept');

    StructureGenerator::run($profile, $stored);
    same('outline', $model->kinds()[2], 'the second outline does not research again');
});

test('a model that cannot search designs the outline without a briefing', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model] = qCourse('q-blind', 'balanced');
    $model->searches = false;
    StructureGenerator::run($profile, $project);
    same(['outline'], $model->kinds(), 'nothing is asked of it that it cannot do');

    ChapterPlanner::run($profile, $project, (int)Pages::outline((int)$project['id'])[0]['chapter_id']);
    $plan = $model->asked[1];
    ok(!$plan->research && str_contains($plan->system, 'planning without a web search') && !str_contains($plan->system, 'Research before you plan'),
        'and a plan is asked for without the searching, not with sources it would have to invent');
});

/* --------------------------------------------------------- chapter plans */

test('a chapter is planned once, before its first page, and every page of it is written from the plan', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'pages' => $pages] = qCourse('q-plan', 'balanced');
    PageGenerator::run($profile, $project, (int)$pages[0]['id']);
    PageGenerator::run($profile, $project, (int)$pages[1]['id']);

    same(['plan', 'page', 'page'], $model->kinds(), 'one plan, two pages');
    [$plan, $first, $second] = $model->asked;
    same([true, 6], [$plan->research, $plan->maxSearches], 'the plan looks things up');
    ok(str_contains($plan->user, 'Refs') && str_contains($plan->user, 'Watchers') && !str_contains($plan->user, 'Composables'),
        'it is asked for the pages of its chapter');
    same($plan->context[0], $first->context[0], 'and opens with the same text as the pages, for the cache');
    ok(str_contains($first->context[1], 'PLAN-FACT') && str_contains($first->context[1], 'GOAL-A'), 'the pages get chapter and plan');
    same($first->context, $second->context, 'the same for both');
    ok(count($first->systemParts()) <= 3, 'three parts and the pages before: as many cache points as Claude allows');

    $chapter = Chapters::require((int)$project['id'], (int)$pages[0]['chapter_id']);
    ok(!ChapterPlans::isOutdated($chapter, array_slice($pages, 0, 3)), 'the plan fits its pages');
    Pages::update((int)$pages[1]['id'], ['scope' => 'something else']);
    ok(ChapterPlans::isOutdated($chapter, array_slice(Pages::outline((int)$project['id']), 0, 3)), 'until a page is given something else to teach');
});

test('a course as in 5.5 is written as in 5.5', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'pages' => $pages] = qCourse('q-classic', 'classic');
    PageGenerator::run($profile, $project, (int)$pages[0]['id']);
    PageGenerator::run($profile, $project, (int)$pages[1]['id']);
    same(['page', 'page'], $model->kinds(), 'no plan, no check');
    same([[], '', false], [$model->asked[1]->earlier, $model->asked[1]->effort, $model->asked[1]->research], 'and nothing else either');
    ok(str_contains($model->asked[1]->user, '- 1.1 "Refs": Written'), 'it sees the headings of its neighbour, as before');
});

test('a plan is cut at a line, never inside a code block, and an empty one clears it', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-cut');
    $id = (int)$project['id'];
    $chapterId = (int)$pages[0]['chapter_id'];
    $result = ChapterPlans::store($id, $chapterId, "## Facts\n\n```js\n" . str_repeat("const a = 1;\n", 2000) . "```\n", 'client');
    ok($result['truncated'], 'it was too long');
    $plan = ChapterPlans::of(Chapters::require($id, $chapterId));
    ok(str_ends_with($plan, "const a = 1;\n```"), 'cut after a whole line, and the block is closed');
    ChapterPlans::store($id, $chapterId, '  ', 'client');
    ok(!ChapterPlans::has(Chapters::require($id, $chapterId)), 'cleared');
});

/* --------------------------------------------------- pages in sequence */

test('a page reads the pages before it in its chapter, in full and in a form the cache can use', static function (): void {
    ['project' => $project, 'profile' => $profile, 'pages' => $pages] = qCourse('q-earlier', 'balanced');
    foreach ([0 => 'TEXT-REFS', 1 => 'TEXT-COMPUTED', 3 => 'TEXT-OTHER-CHAPTER'] as $i => $text) {
        Pages::update((int)$pages[$i]['id'], ['content' => "## H$i\n\n$text", 'status' => 'generated']);
    }
    $second = PageGenerator::plan($profile, $project, (int)$pages[1]['id']);
    $third = PageGenerator::plan($profile, $project, (int)$pages[2]['id']);

    same(3, count($third['earlier']), 'an introduction and two pages');
    ok(str_contains($third['earlier'][1], 'TEXT-REFS') && str_contains($third['earlier'][2], 'TEXT-COMPUTED'), 'in reading order, in full');
    ok(!str_contains(implode($third['earlier']), 'TEXT-OTHER-CHAPTER'), 'its own chapter only');
    same(array_slice($third['earlier'], 0, 2), $second['earlier'], 'what one page is sent begins what the next is sent');
    ok(!str_contains($third['user'], 'Already written in this chapter'), 'and the headings are not listed on top');
    same([], PageGenerator::plan($profile, $project, (int)$pages[0]['id'])['earlier'], 'the first page has none before it');
});

test('each provider sends the pages before a page, and an effort only where there is one', static function (): void {
    $request = new AiRequest('MODEL', 'RULES', 'BRIEF', context: ['COURSE', 'CHAPTER'], earlier: ['INTRO', 'PAGE-1'], effort: 'low');
    $body = static function (object $provider, string $model) use ($request): array {
        $method = new ReflectionMethod($provider, 'payload');
        return json_decode((string)json_encode($method->invoke($provider, $request->withModel($model))), true);
    };

    $claude = $body(new AnthropicProvider(['api_key' => 'k', 'base_url' => '']), 'claude-opus-5-6');
    $blocks = $claude['messages'][0]['content'];
    same(['INTRO', 'PAGE-1', 'BRIEF'], array_column($blocks, 'text'), 'Claude gets one block per page, then the brief');
    same([false, true, false], array_map(static fn(array $b): bool => isset($b['cache_control']), $blocks), 'cached up to the last page');
    ok(!isset($claude['output_config']), 'an effort the listing does not confirm is not sent');

    $openai = $body(new OpenAiProvider(['api_key' => 'k', 'base_url' => 'https://api.openai.com/v1']), 'gpt-6.3-astra');
    same('low', $openai['reasoning_effort'], 'OpenAI has a field for it');
    ok(isset($openai['messages'][1]['content'][1]['prompt_cache_breakpoint']) && !isset($openai['messages'][1]['content'][2]['prompt_cache_breakpoint']),
        'with its cache point behind the last page');
    $old = $body(new OpenAiProvider(['api_key' => 'k', 'base_url' => 'https://api.openai.com/v1']), 'gpt-4.1');
    ok(!isset($old['reasoning_effort']), 'a model that does not think is not asked how much');
    same("INTRO\n\nPAGE-1\n\nBRIEF", $old['messages'][1]['content'], 'and gets one text');

    $gemini = $body(new GeminiProvider(['api_key' => 'k', 'base_url' => '']), 'gemini-helium');
    same(['INTRO', 'PAGE-1', 'BRIEF'], array_column($gemini['contents'][0]['parts'], 'text'), 'Gemini gets parts');
    same('low', $gemini['generationConfig']['thinkingConfig']['thinkingLevel'], 'and a level');
    ok(!isset($body(new GeminiProvider(['api_key' => 'k', 'base_url' => '']), 'gemini-2.5-pro')['generationConfig']['thinkingConfig']),
        'which 2.5 would refuse');

    same('', Completion::request(['models' => ['page' => ['ai_id' => 'a', 'model' => 'm']]], 'page', 's', 'u', effort: 'default')->effort,
        '"as the model decides" sends nothing');
});

test('a worker writes the pages of a chapter in order, and another chapter meanwhile', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-order', 'balanced');
    Config::set('app.cron_token', 'q-token');
    try {
        // Ticked back to front: the order of a course is not the order of a click.
        $ids = array_reverse(array_map(static fn(array $page): int => (int)$page['id'], $pages));
        $run = (int)RunManager::start('q-order', Profiles::data('q-order', (int)$project['profile_id']), $project, $ids, Runs::MODE_LIVE)['id'];
        $title = static fn(?array $item): string => $item === null ? '-' : (string)$item['title'];

        $first = Runs::claimNextItem();
        $other = Runs::claimNextItem();
        same(['Refs', 'Composables'], [$title($first), $title($other)], 'two workers, two chapters');
        same('-', $title(Runs::claimNextItem()), 'a third has nothing it may write yet');
        Runs::settleItem($run, (string)$first['custom_id'], Runs::ITEM_DONE, '', Runs::ITEM_WORKING, (string)$first['owner']);
        same('Computed', $title(Runs::claimNextItem()), 'the next page once the one before it is there');
        RunManager::cancel('q-order', $run);

        ['project' => $free, 'pages' => $pages] = qCourse('q-free', 'classic');
        $run = (int)RunManager::start('q-free', Profiles::data('q-free', (int)$free['profile_id']), $free, [(int)$pages[0]['id'], (int)$pages[1]['id']], Runs::MODE_LIVE)['id'];
        same(['Refs', 'Computed'], [$title(Runs::claimNextItem()), $title(Runs::claimNextItem())], 'without a plan nothing has to wait');
        RunManager::cancel('q-free', $run);
    } finally {
        Config::reset('app.cron_token');
    }
});

/* ------------------------------------------------------------------ MCP */

test('a chapter brief is the plan first and then everything its pages need', static function (): void {
    ['project' => $project, 'pages' => $pages, 'model' => $model] = qCourse('q-mcp', 'balanced');
    $id = (int)$project['id'];
    Research::store('q-mcp', $id, '- FACT-ONE', Research::SOURCE_CLIENT);

    $plan = qCall('q-mcp', 'get_chapter_brief', ['course_id' => $id]);
    same(['plan', 'store_chapter_plan', true], [$plan['stage'], $plan['next_tool'], $plan['web_research']], 'planning comes first, and is researched');
    ok(str_contains($plan['course_context'], 'FACT-ONE') && str_contains($plan['request'], 'Refs'), 'with what is known and what to plan');

    $stored = qCall('q-mcp', 'store_chapter_plan', ['course_id' => $id, 'chapter_id' => $plan['chapter_id'],
        'plan' => "## Facts to teach from\n\n- PLANNED\n\n## Page: Refs\n\n## Page: Computed\n"]);
    same(['Watchers'], $stored['missing_pages'], 'a page the plan forgot is named');

    Pages::update((int)$pages[0]['id'], ['content' => "## Done\n\nText.", 'status' => 'generated']);
    $write = qCall('q-mcp', 'get_chapter_brief', ['course_id' => $id]);
    same('write', $write['stage'], 'then the pages');
    same(['Computed', 'Watchers'], array_column($write['pages'], 'title'), 'those without text, in order');
    same(['Refs'], array_column($write['already_written'], 'title'), 'and the one to read first');
    ok(str_contains($write['course_context'], 'FACT-ONE') && str_contains($write['chapter_context'], 'PLANNED'), 'facts and plan are in it');
    same([], $model->asked, 'and no model was called');

    foreach (array_slice($pages, 1, 2) as $page) {
        qCall('q-mcp', 'write_page', ['course_id' => $id, 'page_id' => (int)$page['id'], 'content' => "## X\n\nText."]);
    }
    same('2. Beyond', qCall('q-mcp', 'get_chapter_brief', ['course_id' => $id])['chapter'], 'the next one is the next chapter');
    ok(str_contains((string)json_encode(qCall('q-mcp', 'get_next_step', ['course_id' => $id])), '"get_chapter_brief"'),
        'which is also where a lost client is sent');
});

test('a page brief sends the facts again even to a client that says it has the rest', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-leak', 'classic');
    $id = (int)$project['id'];
    Research::store('q-leak', $id, '- FACT-ONE', Research::SOURCE_CLIENT);
    $first = qCall('q-leak', 'get_page_brief', ['course_id' => $id, 'page_id' => (int)$pages[0]['id']]);
    $second = qCall('q-leak', 'get_page_brief', ['course_id' => $id, 'page_id' => (int)$pages[1]['id'], 'known_context' => $first['shared_context_id']]);
    ok(str_contains($first['shared_context'], 'FACT-ONE') && $first['researched_facts'] === '', 'once in the first brief');
    ok(!str_contains($second['shared_context'], 'FACT-ONE') && str_contains($second['researched_facts'], 'FACT-ONE'), 'and still there in the second');
    ok(str_contains($second['shared_context'], 'without known_context'), 'which says what to do when the rest is gone');
});

test('create_course takes a level, and research apart from it', static function (): void {
    $course = qCall('q-new', 'create_course', ['name' => 'A', 'quality_level' => 'thorough']);
    same(['thorough', true], [$course['quality_level'], $course['web_research']], 'the level decides');
    $course = qCall('q-new', 'create_course', ['name' => 'B', 'quality_level' => 'thorough', 'web_research' => false]);
    same(false, $course['web_research'], 'unless research is ruled out');
    $course = qCall('q-new', 'create_course', ['name' => 'C', 'quality_level' => 'classic', 'web_research' => true]);
    $features = Details::resolve(...Projects::chain(Projects::require('q-new', $course['course_id'])))['features'];
    same([true, true, true, false], [$features['course_research'], $features['chapter_plans'], $features['chapter_research'], $features['web_research']],
        'or asked for: once per course and chapter, not once per page');
});

/* ---------------------------------------------------- repeated passages */

test('two pages that explain the same thing are found, and two that only touch it are not', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-same');
    $text = [
        "## What a ref is\n\nA ref is a small object with a single property called value. Vue notices whenever that property is read or written, and everything that read it is updated afterwards. In a template the property is opened for you, so you write the name of the ref and nothing else. In JavaScript you always write the property, and forgetting it is the most common beginner mistake.",
        "## Values that follow from others\n\nA computed property is worked out from other reactive values. Vue remembers the result and works it out again only after one of the values it was made from has changed. That is what makes it different from calling a function in the template, which runs again on every render.",
        "## Skipping levels\n\nPassing a prop through five components that do not need it is tedious. With provide an ancestor offers a value under a key, and any descendant, however deep, takes it with inject. Use a symbol as the key in larger applications, and provide a function for changing the value along with a readonly version of it.",
        "## Sharing logic\n\nA composable is a function whose name starts with use and that packs state together with the functions that work on it. Several components can call it and each gets its own copy. Put the state outside of the function if all of them are to share one, which is how a small store is made.",
        "## Offering the theme\n\nThe theme is needed by buttons deep down in the tree, and handing it through every level as a prop would be tedious. The root component therefore offers it with provide under a symbol as key, and each button takes it with inject, however deep it is. Along with a readonly version of the value it provides a function for changing it.",
    ];
    foreach ($pages as $i => $page) {
        Pages::update((int)$page['id'], ['content' => $text[$i], 'status' => 'generated']);
    }
    $found = Overlaps::find((int)$project['id']);
    same(1, count($found), 'one repetition');
    same(['Watchers', 'Provide'], [$found[0]['earlier']['title'], $found[0]['page']['title']], 'across two chapters, the later page named as the one that repeats');
    ok(in_array('provide', array_map('strtolower', $found[0]['shared']), true), 'with the words that gave it away');
    same([], Overlaps::find((int)$project['id'], (int)$pages[2]['id']), 'the earlier page repeats nothing');
    same(1, count(Overlaps::find((int)$project['id'], (int)$pages[4]['id'])), 'the later one does');

    Pages::update((int)$pages[1]['id'], ['content' => "Other words here.\n\n" . $text[0], 'status' => 'generated']);
    $copy = Overlaps::find((int)$project['id'], (int)$pages[1]['id'])[0];
    ok($copy['copied'] && $copy['score'] >= 0.9, 'a copied passage is called one');
});

test('code, tables and headings alone are not passages', static function (): void {
    same([], Overlaps::passages("## Only a heading\n\n```js\n" . str_repeat("let word = 1;\n", 60) . "```\n\n| a | b |\n|---|---|\n" . str_repeat("| one | two |\n", 40)), 'nothing to compare');
    $two = Overlaps::passages("## A\n\n" . str_repeat('word ', 200) . "\n\n## B\n\n" . str_repeat('other ', 50));
    same(['A', 'B'], array_column($two, 'heading'), 'a passage stands under its heading');
});

/* ---------------------------------------------------------------- checks */

test('a check replaces what it quotes exactly, and nothing it does not', static function (): void {
    $page = "## One\n\nVersion 8 is current.\n\n```js\nold();\n```\n\nSame.\n\nSame.\n";
    $answer = "<<<<<<< FIND\nVersion 8 is current.\n=======\nVersion 9 is current.\n>>>>>>> REPLACE\nWHY: Version 9 came out in May.\n\n"
        . "<<<<<<< FIND\nold();\n=======\nnew();\n>>>>>>> REPLACE\n\n"
        . "<<<<<<< FIND\nSame.\n=======\nOther.\n>>>>>>> REPLACE\nWHY: twice in the page\n\n"
        . "<<<<<<< FIND\nNot on this page.\n=======\nX\n>>>>>>> REPLACE\nWHY: invented\n\n"
        . "<<<<<<< FIND\n```js\nnew();\n=======\nnew();\n>>>>>>> REPLACE\nWHY: would leave a block open\n";
    $edits = PageReviewer::parse($answer);
    same(5, count($edits), 'five blocks');
    $result = PageReviewer::apply($page, $edits);
    ok(str_contains($result['content'], 'Version 9 is current.') && str_contains($result['content'], "```js\nnew();\n```"), 'the two good ones are applied');
    same([2, 3], [count($result['changes']), $result['dropped']], 'the ambiguous, the invented and the damaging one are dropped');
    same('Version 9 came out in May.', $result['changes'][0]['why'], 'with the reason');
    same([], PageReviewer::parse('NOTHING'), 'an answer without blocks changes nothing');

    $gutted = PageReviewer::apply(str_repeat("A line of text.\n", 5) . str_repeat('x', 400), [['find' => str_repeat('x', 400), 'replace' => '', 'why' => '']]);
    same([], $gutted['changes'], 'a check that takes most of the page away is not believed');
});

test('a thorough course checks each page after writing it, and only asks when there is something to ask', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'pages' => $pages] = qCourse('q-check', 'thorough');
    $id = (int)$project['id'];
    $model->answers['page'] = "## Refs\n\nVersion 8 is current.";
    $model->answers['review'] = "<<<<<<< FIND\nVersion 8 is current.\n=======\nVersion 9 is current.\n>>>>>>> REPLACE\nWHY: The facts say 9.";
    $page = PageGenerator::run($profile, $project, (int)$pages[0]['id']);

    same(['plan', 'page', 'review'], $model->kinds(), 'planned, written, checked');
    ok(str_contains($page['content'], 'Version 9 is current.'), 'and corrected');
    same(['The facts say 9.'], array_column($page['review']['changes'], 'why'), 'which the page remembers');
    ok(str_contains($model->asked[2]->context[1], 'PLAN-FACT'), 'the check had the facts in front of it');

    $asked = count($model->asked);
    $result = PageReviewer::run($profile, $project, (int)$pages[0]['id'], false, true);
    same([false, $asked], [$result['asked'], count($model->asked)], 'a page that repeats nothing is not sent anywhere');

    PageGenerator::store($project, Pages::require($id, (int)$pages[0]['id']), "## New\n\nText.");
    same(null, Pages::detail($id, (int)$pages[0]['id'])['review'], 'a page written again has not been checked');
});

test('a failed check costs the check, not the page', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'pages' => $pages] = qCourse('q-fail', 'thorough');
    ChapterPlans::store((int)$project['id'], (int)$pages[0]['chapter_id'], '## Facts', 'client');
    $broken = new class ($model) extends OpenAiCompatibleProvider {
        public function __construct(private readonly QModel $inner)
        {
            parent::__construct(['base_url' => 'https://model.test/v1', 'api_key' => 'k']);
        }

        public function chat(AiRequest $request): string
        {
            return QModel::purpose($request) === 'review' ? throw new RuntimeException('no') : $this->inner->chat($request);
        }
    };
    Providers::$factory = static fn(): OpenAiCompatibleProvider => $broken;
    $page = PageGenerator::run($profile, $project, (int)$pages[0]['id']);
    same(['generated', null], [$page['status'], $page['review']], 'the page stands, unchecked');
});

/* ----------------------------------------------------------------- usage */

test('every provider\'s count is read into the same six numbers', static function (): void {
    same(['input' => 100, 'cache_read' => 900, 'cache_write' => 50, 'output' => 70, 'reasoning' => 30, 'searches' => 2],
        Usage::read(['usage' => ['input_tokens' => 100, 'cache_read_input_tokens' => 900, 'cache_creation_input_tokens' => 50,
            'output_tokens' => 70, 'output_tokens_details' => ['thinking_tokens' => 30], 'server_tool_use' => ['web_search_requests' => 2]]]), 'Claude');
    same(['input' => 150, 'cache_read' => 800, 'cache_write' => 50, 'output' => 70, 'reasoning' => 30, 'searches' => 0],
        Usage::read(['usage' => ['prompt_tokens' => 1000, 'prompt_tokens_details' => ['cached_tokens' => 800, 'cache_write_tokens' => 50],
            'completion_tokens' => 70, 'completion_tokens_details' => ['reasoning_tokens' => 30]]]), 'Chat Completions');
    same(['input' => 200, 'cache_read' => 800, 'cache_write' => 0, 'output' => 70, 'reasoning' => 30, 'searches' => 1],
        Usage::read(['output' => [['type' => 'web_search_call'], ['type' => 'message']], 'usage' => ['input_tokens' => 1000,
            'input_tokens_details' => ['cached_tokens' => 800], 'output_tokens' => 70, 'output_tokens_details' => ['reasoning_tokens' => 30]]]), 'Responses');
    same(['input' => 200, 'cache_read' => 800, 'cache_write' => 0, 'output' => 100, 'reasoning' => 30, 'searches' => 0],
        Usage::read(['usageMetadata' => ['promptTokenCount' => 1000, 'cachedContentTokenCount' => 800, 'candidatesTokenCount' => 70, 'thoughtsTokenCount' => 30]]), 'Gemini');
    same(Usage::NONE, Usage::read(['usage' => null, 'error' => 'x']), 'and an answer without a count is a zero, not an error');
});

test('what a course used is added up by what it was for', static function (): void {
    ['project' => $project, 'profile' => $profile, 'pages' => $pages] = qCourse('q-usage', 'balanced');
    PageGenerator::run($profile, $project, (int)$pages[0]['id']);
    PageGenerator::run($profile, $project, (int)$pages[1]['id']);
    PageGenerator::run($profile, $project, (int)$pages[1]['id'], 'again');

    $usage = UsageLog::summary((int)$project['id']);
    same(['plan' => 1, 'page' => 3], array_column($usage['kinds'], 'requests', 'kind'), 'one plan, three pages');
    same([800, 3200, 800, 200], [$usage['total']['input'], $usage['total']['cache_read'], $usage['total']['output'], $usage['total']['reasoning']], 'four requests in all');
    same(400, $usage['per_page']['output'], 'and a page written twice is one page that cost twice');
    same($usage['total'], qCall('q-usage', 'get_usage', ['course_id' => (int)$project['id']])['total'], 'a client sees the same');
});

/* ----------------------------------------------------------------- batch */

test('a batch whose chapters have no plan is prepared by the worker before it is sent', static function (): void {
    ['project' => $project, 'profile' => $profile, 'pages' => $pages, 'model' => $model] = qCourse('q-batch', 'lean');
    $id = (int)$project['id'];
    same(2, count(RunManager::unplannedChapters($project, array_column($pages, 'id'))), 'two chapters to plan');

    $run = Runs::reserve('q-batch', $id, (int)$project['profile_id'], 'page',
        ['mode' => Runs::MODE_BATCH, 'provider' => 'oai-compat', 'ai_id' => 'q', 'model' => 'm', 'options' => ['prepare' => true, 'plans' => 2]],
        array_map(static fn(array $page): array => ['page_id' => (int)$page['id'], 'custom_id' => 'cf-page-' . $page['id'], 'title' => $page['title']], $pages));
    foreach ($pages as $page) {
        Pages::update((int)$page['id'], ['status' => 'queued']);
    }

    ok(BatchDriver::prepareNext(), 'one step');
    same(1, count(RunManager::unplannedChapters($project, array_column($pages, 'id'))), 'is one chapter');
    same(['plans' => 2, 'planned' => 1], Runs::summary(Runs::require('q-batch', $run))['counts'], 'and the run says how far it is');
    BatchDriver::prepareNext();
    same(0, count(RunManager::unplannedChapters($project, array_column($pages, 'id'))), 'then the other');

    // The provider refuses it - three times, and is given up.
    $refusals = 0;
    $model->onSubmit = static function () use (&$refusals): never {
        $refusals++;
        throw HttpException::badRequest('refused (HTTP 400)');
    };
    ok(BatchDriver::prepareNext(), 'sending fails');
    ok(!BatchDriver::prepareNext(), 'and is not tried again in the same breath');
    for ($i = 0; $i < 2; $i++) {
        $later = ['retry_at' => 0] + Runs::options(Runs::require('q-batch', $run));
        Runs::update($run, ['options' => (string)json_encode($later)]);
        BatchDriver::prepareNext();
    }
    same(3, $refusals, 'three attempts');
    same(Runs::FAILED, Runs::summary(Runs::require('q-batch', $run))['status'], 'a batch that cannot be sent ends');
    same(['pending'], array_values(array_unique(array_column(Pages::outline($id), 'status'))), 'and gives its pages back');
    ok(!BatchDriver::prepareNext(), 'nothing is left to prepare');
});

test('the pages of a batch are checked afterwards, and a check never touches a page\'s status', static function (): void {
    ['project' => $project, 'model' => $model, 'pages' => $pages] = qCourse('q-after', 'thorough');
    $id = (int)$project['id'];
    $ids = [];
    foreach (array_slice($pages, 0, 2) as $page) {
        ChapterPlans::store($id, (int)$page['chapter_id'], '## Facts', 'client');
        Pages::update((int)$page['id'], ['content' => "## A\n\nVersion 8 is current.", 'status' => 'generated']);
        $ids[] = (int)$page['id'];
    }
    same(null, RunManager::startReview('q-after', $project, $ids), 'without a scheduler nobody would do it');

    Config::set('app.cron_token', 'q-token');
    try {
        $model->answers['review'] = "<<<<<<< FIND\nVersion 8 is current.\n=======\nVersion 9 is current.\n>>>>>>> REPLACE\nWHY: 9";
        $run = RunManager::startReview('q-after', $project, $ids);
        $work = new ReflectionMethod(LiveDriver::class, 'writeOne');
        same(true, $work->invoke(null, Runs::claimNextItem()), 'one page');
        same(['generated', true], [Pages::require($id, $ids[0])['status'], str_contains(Pages::require($id, $ids[0])['content'], 'Version 9')], 'corrected and still written');

        Providers::$factory = static fn() => throw new RuntimeException('down');
        same(false, $work->invoke(null, Runs::claimNextItem()), 'a check that fails');
        same(['generated', ''], [Pages::require($id, $ids[1])['status'], Pages::require($id, $ids[1])['error']], 'is not a page that failed');
        same(1, count(Runs::pendingItems((int)$run)), 'and is tried again');
        RunManager::cancel('q-after', (int)$run);
        same('generated', Pages::require($id, $ids[1])['status'], 'stopping it changes nothing either');
    } finally {
        Config::reset('app.cron_token');
    }

    ['project' => $lean, 'pages' => $pages] = qCourse('q-after-lean', 'lean');
    Config::set('app.cron_token', 'q-token');
    same(null, RunManager::startReview('q-after-lean', $lean, [(int)$pages[0]['id']]), 'a course that asks for no check gets none');
    Config::reset('app.cron_token');
});

/* -------------------------------------------------- a provider that is busy */

test('a failure says whether trying again makes sense, and whether it may have been carried out', static function (): void {
    $of = static fn(int $status, int $errno = 0, string $raw = '{}', array $headers = []): array =>
        (new HttpResult($status, $raw, json_decode($raw, true), $errno === 0 ? '' : 'broken', $errno, $headers))->trouble();

    same(['retry_after' => 30], $of(429, 0, '{}', ['retry-after' => '30']), 'a rate limit, with the time it asks for');
    same(['retry_after' => 0], $of(529), 'an overload without one');
    same([], $of(429, 0, '{"error":{"code":"insufficient_quota"}}'), 'an empty account is not busy');
    same([[], [], [], []], [$of(400), $of(401), $of(404), $of(501)], 'an answer is an answer');
    same([], $of(200, 0, '{"choices":[{"message":{"content":"x"}}]}'), 'a page is not a failure');
    same(['retry_after' => 0], $of(200, 0, '{"error":{"code":503,"message":"upstream"}}'), 'a gateway that puts it in the body');
    same(['retry_after' => 0], $of(0, CURLE_COULDNT_CONNECT), 'nobody was reached, so nothing was carried out');
    same(['retry_after' => 0, 'uncertain' => true], $of(0, CURLE_OPERATION_TIMEOUTED), 'sent, and no answer');
    same(['retry_after' => 0, 'uncertain' => true], $of(200, CURLE_RECV_ERROR), 'half an answer');
    same(['retry_after' => 0, 'uncertain' => true], $of(504), 'a gateway that stopped waiting');
});

/** Queues the pages of a course for the worker. @param array<int,array<string,mixed>> $pages */
function qRun(string $owner, array $project, array $pages): int
{
    Config::set('app.cron_token', 'q-token');
    try {
        return (int)RunManager::start($owner, Profiles::data($owner, (int)$project['profile_id']), $project, array_column($pages, 'id'), Runs::MODE_LIVE)['id'];
    } finally {
        Config::reset('app.cron_token');
    }
}

test('a busy provider costs a page no attempt it needs, and holds back its own run only', static function (): void {
    ['project' => $project, 'model' => $model, 'pages' => $pages] = qCourse('q-busy', 'classic');
    $id = (int)$project['id'];
    $run = qRun('q-busy', $project, $pages);
    $other = qCourse('q-calm', 'classic');
    $calm = qRun('q-calm', $other['project'], $other['pages']);
    Providers::$factory = static fn(array $account): QModel => $model;

    $model->failures = [HttpException::badRequest('rate limited (HTTP 429)', ['retry_after' => 7])];
    $write = new ReflectionMethod(LiveDriver::class, 'writeOne');
    $first = Runs::claimNextItem();
    same('q-busy', $first['username'], 'the run that was started first');
    same(false, $write->invoke(null, $first), 'does not get its page');

    same('queued', Pages::require($id, (int)$first['page_id'])['status'], 'which goes on waiting');
    $waits = array_column(Db::rows('SELECT retry_at - ? AS wait FROM batch_items WHERE job_id = ? ORDER BY id', [time(), $run]), 'wait');
    ok(min($waits) >= 58 && max($waits) <= 60, 'as does every page behind it, for a minute');
    ok(str_contains((string)Runs::require('q-busy', $run)['error'], 'trying again by itself'), 'and the run says so');

    $next = Runs::claimNextItem();
    same('q-calm', $next['username'] ?? '', 'somebody else\'s run goes on');
    Runs::settleItem($calm, (string)$next['custom_id'], Runs::ITEM_DONE);
    RunManager::cancel('q-calm', $calm);
    same(null, Runs::claimNextItem(), 'and nothing of this one is handed out before the minute is over');

    // Far more attempts than a page that is at fault gets.
    Db::run('UPDATE batch_items SET retry_at = 0, attempts = 9 WHERE job_id = ? AND page_id = ?', [$run, (int)$first['page_id']]);
    $model->failures = [HttpException::badRequest('overloaded', ['retry_after' => 0])];
    $write->invoke(null, Runs::claimNextItem());
    same('queued', Pages::require($id, (int)$first['page_id'])['status'], 'the tenth attempt is not the last');

    Db::run('UPDATE batch_items SET retry_at = 0 WHERE job_id = ?', [$run]);
    same(true, $write->invoke(null, Runs::claimNextItem()), 'then the provider answers');
    same('', (string)Runs::require('q-busy', $run)['error'], 'and the run stops saying it waits');

    // A failure that is the page's, or CourseForge's own refusal, is treated as before.
    $model->failures = [HttpException::unprocessable('No model is selected for this request.')];
    $second = Runs::claimNextItem();
    $write->invoke(null, $second);
    same('error', Pages::require($id, (int)$second['page_id'])['status'], 'a request CourseForge itself turns down is not repeated');
    RunManager::cancel('q-busy', $run);
});

test('the waits grow, and never undercut what the provider asked for', static function (): void {
    same([60, 300, 900, 900], [LiveDriver::retryIn(1, null), LiveDriver::retryIn(2, null), LiveDriver::retryIn(3, 0), LiveDriver::retryIn(12, 0)], 'one minute, five, a quarter of an hour');
    same([1200, 3600], [LiveDriver::retryIn(1, 1200), LiveDriver::retryIn(1, 999999)], 'longer if asked, an hour at most');
});

test('a page whose check was cut off is not written again', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-cut', 'classic');
    $id = (int)$project['id'];
    $run = qRun('q-cut', $project, array_slice($pages, 0, 2));
    [$a, $b] = [Runs::claimNextItem(), Runs::claimNextItem()];
    Pages::update((int)$a['page_id'], ['content' => 'Written.', 'status' => 'generated']);
    Pages::update((int)$b['page_id'], ['status' => 'generating']);
    Db::run('UPDATE batch_items SET started_at = started_at - 9000 WHERE job_id = ?', [$run]);

    // The heartbeat between two requests is what keeps a page from getting here.
    Runs::touchItem($run, (string)$b['custom_id'], 'somebody else');
    same(2, count(Runs::staleItems(1800)), 'only the holder of a page can vouch for it');
    Runs::touchItem($run, (string)$b['custom_id'], (string)$b['owner']);
    same(1, count(Runs::staleItems(1800)), 'which it does');

    LiveDriver::recover();
    $kept = Pages::require($id, (int)$a['page_id']);
    same(['generated', 'Written.'], [$kept['status'], $kept['content']], 'the page keeps its text');
    same(1, Runs::summary(Runs::require('q-cut', $run))['pages']['written'], 'and counts as written');
    RunManager::cancel('q-cut', $run);
});

test('the worker is told between the requests of a page', static function (): void {
    ['project' => $project, 'profile' => $profile, 'pages' => $pages] = qCourse('q-alive', 'thorough');
    $beats = 0;
    Runtime::keepAlive(static function () use (&$beats): void {
        $beats++;
    }, static fn(): array => PageGenerator::run($profile, $project, (int)$pages[0]['id']));
    ok($beats >= 2, 'after the plan and after the page');
});

test('a batch that is on its way cannot be dropped, and one that lost its run is taken back', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'pages' => $pages] = qCourse('q-way', 'classic');
    $reserve = static function (array $options) use ($project, $pages): int {
        return Runs::reserve('q-way', (int)$project['id'], (int)$project['profile_id'], 'page',
            ['mode' => Runs::MODE_BATCH, 'provider' => 'oai-compat', 'ai_id' => 'q', 'model' => 'm', 'options' => $options],
            [['page_id' => (int)$pages[0]['id'], 'custom_id' => 'cf-page-' . $pages[0]['id'], 'title' => 'P']]);
    };

    $run = $reserve(['prepare' => true, 'sending' => true]);
    $answer = BatchDriver::cancel('q-way', $run);
    same([false, false], [$answer['canceled'], $answer['terminal']], 'not while it is being sent');
    ok(Runs::find('q-way', $run) !== null, 'the run is still there to collect it');
    Runs::discard($run);

    $run = $reserve(['prepare' => true]);
    $answer = BatchDriver::cancel('q-way', $run);
    same([true, Runs::CANCELED], [$answer['terminal'], $answer['status']], 'one that has not left is over at once');

    // Stopped in another tab while the request is in flight.
    $run = $reserve([]);
    $model->onSubmit = static function () use ($run): BatchHandle {
        Runs::discard($run);
        return new BatchHandle('remote-1');
    };
    $e = raises(static fn() => BatchDriver::submit($run, $model, $profile, $project, [(int)$pages[0]['id']], 'm'), 'a batch without a run');
    ok(str_contains($e->getMessage(), 'cancelled at the provider'), 'says so: ' . $e->getMessage());
    same(['remote-1'], $model->withdrawn, 'the batch does not run on for nobody');
});

test('a batch that may have arrived is never sent a second time by itself', static function (): void {
    ['project' => $project, 'model' => $model, 'pages' => $pages] = qCourse('q-once', 'classic');
    $run = Runs::reserve('q-once', (int)$project['id'], (int)$project['profile_id'], 'page',
        ['mode' => Runs::MODE_BATCH, 'provider' => 'oai-compat', 'ai_id' => 'q', 'model' => 'm', 'options' => ['prepare' => true]],
        [['page_id' => (int)$pages[0]['id'], 'custom_id' => 'cf-page-' . $pages[0]['id'], 'title' => 'P']]);
    Pages::update((int)$pages[0]['id'], ['status' => 'queued']);
    $model->onSubmit = static function (): never {
        throw HttpException::badRequest('timed out', ['retry_after' => 0, 'uncertain' => true]);
    };
    BatchDriver::prepareNext();
    $after = Runs::require('q-once', $run);
    same(Runs::FAILED, $after['status'], 'the run ends');
    ok(str_contains((string)$after['error'], 'look at its console'), 'and says why it does not try again');
});

test('the pages that arrived before a download broke off are checked as well', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-broke', 'thorough');
    $id = (int)$project['id'];
    $rows = [];
    foreach (array_slice($pages, 0, 2) as $page) {
        ChapterPlans::store($id, (int)$page['chapter_id'], '## Facts', 'client');
        Pages::update((int)$page['id'], ['status' => 'queued']);
        $rows[] = ['page_id' => (int)$page['id'], 'custom_id' => 'cf-page-' . $page['id'], 'title' => 'P'];
    }
    $run = Runs::reserve('q-broke', $id, (int)$project['profile_id'], 'page',
        ['mode' => Runs::MODE_BATCH, 'provider' => 'oai-compat', 'ai_id' => 'q', 'model' => 'm'], $rows);
    $stream = static function () use ($rows): Generator {
        yield BatchItemResult::ok($rows[0]['custom_id'], "## A\n\nText.");
        throw new RuntimeException('the connection dropped');
    };
    Config::set('app.cron_token', 'q-token');
    try {
        raises(static fn() => (new ReflectionMethod(BatchDriver::class, 'apply'))->invoke(null, 'q-broke', Runs::require('q-broke', $run), $stream()), 'a broken download');
    } finally {
        Config::reset('app.cron_token');
    }
    $checks = Db::rows("SELECT i.page_id FROM batch_items i JOIN batch_jobs j ON j.id = i.job_id WHERE j.username = 'q-broke' AND j.slot = 'review'");
    same([$rows[0]['page_id']], array_map('intval', array_column($checks, 'page_id')), 'the one that is there');
    Db::run("DELETE FROM batch_jobs WHERE username = 'q-broke'");
});

/* --------------------------------------------------------- smaller things */

test('a passage of nothing but numbers does not stop the search', static function (): void {
    ['project' => $project, 'pages' => $pages] = qCourse('q-numbers', 'classic');
    $numbers = implode(' ', range(10, 70));
    foreach ($pages as $i => $page) {
        Pages::update((int)$page['id'], ['content' => $i === 0 ? $numbers : "## 1\n\n" . $numbers, 'status' => 'generated']);
    }
    same([], Overlaps::find((int)$project['id']), 'nothing is found, and nothing breaks');
});

test('a check without facts asks nobody, and a corrected passage is set like the rest of the page', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'pages' => $pages] = qCourse('q-bare', 'classic');
    $id = (int)$project['id'];
    Profiles::update('q-bare', (int)$project['profile_id'], 'q', ['language' => 'German'] + $profile);
    $page = (int)$pages[0]['id'];
    Pages::update($page, ['content' => "## A\n\nVersion 8 ist aktuell.", 'status' => 'generated']);
    same([false, []], [PageReviewer::run($profile, $project, $page, true, true)['asked'], $model->asked], 'no briefing and no plan, so there is nothing to compare with');

    ChapterPlans::store($id, (int)$pages[0]['chapter_id'], '## Facts', 'client');
    $model->answers['review'] = "<<<<<<< FIND\nVersion 8 ist aktuell.\n=======\nVersion 9 heisst \"Neun\".\n>>>>>>> REPLACE\nWHY: 9";
    PageReviewer::run($profile, $project, $page, true, false);
    same("## A\n\nVersion 9 heisst „Neun“.", Pages::require($id, $page)['content'], 'with the quotation marks of its language');
});

test('a level that does not exist leaves no course behind', static function (): void {
    qCourse('q-none');
    $before = count(Projects::all('q-none'));
    raises(static fn() => qCall('q-none', 'create_course', ['name' => 'X', 'topic' => 'Y', 'quality_level' => 'superb']), 'a level nobody has heard of');
    same($before, count(Projects::all('q-none')), 'none');
});

test('a connection made for research alone still cannot spend anything', static function (): void {
    foreach (Tools::registry() as $tool) {
        ok($tool->scope !== Scopes::RESEARCH || !$tool->spends, $tool->name . ' is in the research group and spends');
    }
});

test('leases with a name of their own do not pile up', static function (): void {
    foreach (['plan:1', 'prepare:2', 'cron.worker.9'] as $name) {
        Lock::release($name, (string)Lock::acquire($name, 5));
    }
    Lock::acquire('plan:3', 500);
    Lock::prune();
    same(['cron.worker.9', 'plan:3'], array_column(Db::rows("SELECT name FROM locks WHERE name IN ('plan:1','prepare:2','cron.worker.9','plan:3') ORDER BY name"), 'name'), 'the slots stay, and what is held');
    Db::run("DELETE FROM locks WHERE name IN ('plan:3','cron.worker.9')");
});

test('the tidying up after the quality tests', static function (): void {
    Providers::$factory = null;
    ok(true, 'done');
});

test('repetition is found in languages that write no spaces, and in little memory', static function (): void {
    $texts = [
        "## 响应式基础\n\nVue 的响应式系统基于 Proxy 实现。当你用 ref 或 reactive 创建一个响应式对象时，Vue 会在读取属性时收集依赖，在修改属性时触发更新。因此，只要数据发生变化，所有使用这些数据的组件都会自动重新渲染。直接解构 reactive 对象会丢失响应性，此时应当使用 toRefs。",
        "## 路由配置\n\nVue Router 是官方的路由管理器。你需要先定义一个路由表，把每个路径映射到一个组件，然后创建路由实例，并把它安装到应用中。导航守卫可以在进入页面之前检查用户是否已经登录，如果没有登录，就把用户重定向到登录页面。",
        "## 列表渲染\n\n使用 v-for 指令可以根据数组渲染一个列表。每个列表项都应当有一个唯一的 key，这样才能在顺序变化时正确地复用元素。不要把索引当作 key，因为插入或删除元素之后索引会改变，从而导致状态混乱。",
        "## 状态共享\n\n在组件之间共享状态时，我们再次用到响应式系统。Vue 在读取属性时收集依赖，在修改属性时触发更新，它的实现基于 Proxy。用 ref 或 reactive 创建的响应式对象发生变化时，使用这些数据的组件会自动重新渲染。解构会丢失响应性，所以要用 toRefs。",
        "## 部署应用\n\n构建命令会把应用打包成静态文件，输出到 dist 目录。你可以把这些文件上传到任何静态托管服务。由于路由使用历史模式，服务器必须把所有未知路径重定向，否则刷新页面时会出现错误。环境变量应当在构建时注入。",
    ];
    $project = Projects::create('q-cjk', 'C', 'T', null);
    Projects::applyStructure($project, "# C\n\nB.\n\n1. One\n   A.\n   1. P1\n   2. P2\n   3. P3\n   4. P4\n   5. P5\n");
    $id = (int)$project['id'];
    foreach (Pages::outline($id) as $i => $page) {
        Pages::update((int)$page['id'], ['content' => $texts[$i], 'status' => 'generated']);
    }
    same([['响应式基础', '状态共享']], array_map(static fn(array $pair): array => [$pair['earlier']['heading'], $pair['page']['heading']], Overlaps::find($id)), 'the two that explain the same');

    // Two hundred pages of two thousand words, which used to be a hundred megabytes and more.
    mt_srand(5);
    $words = array_map(static fn(int $n): string => 'w' . base_convert((string)($n * 7919 + 40000), 10, 26), range(1, 3000));
    $outline = "# L\n\nB.\n\n1. One\n   A.\n" . implode('', array_map(static fn(int $n): string => "   $n. Page $n\n", range(1, 200)));
    $large = Projects::create('q-large', 'L', 'T', null);
    Projects::applyStructure($large, $outline);
    $pages = Pages::outline((int)$large['id']);
    foreach ($pages as $page) {
        $text = '';
        for ($p = 0; $p < 15; $p++) {
            $text .= implode(' ', array_map(static fn(): string => $words[mt_rand(0, 2999)], range(1, 130))) . ".\n\n";
        }
        Db::run("UPDATE pages SET content = ?, status = 'generated' WHERE id = ?", [$text, (int)$page['id']]);
    }
    if (function_exists('memory_reset_peak_usage')) { // PHP 8.2
        memory_reset_peak_usage();
        $before = memory_get_usage();
        same([], Overlaps::find((int)$large['id'], (int)$pages[199]['id']), 'nothing repeats');
        $used = (memory_get_peak_usage() - $before) / 1048576;
        ok($used < 25, 'one page against all others in ' . round($used) . ' MB');
    }
});
