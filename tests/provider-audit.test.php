<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * What the review before 5.6.0 found in the providers, the queues and the
 * runs. Nearly all of it is about money and text: an answer paid for twice, one
 * thrown away, one stored that was not finished, one that overwrote a person.
 */

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchLimits;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\Batch\JsonlChunker;
use CourseForge\Ai\Batch\ResultLines;
use CourseForge\Ai\Completion;
use CourseForge\Ai\PageGenerator;
use CourseForge\Ai\Provider\AnthropicProvider;
use CourseForge\Ai\Provider\OpenAiCompatibleProvider;
use CourseForge\Ai\Provider\OpenAiProvider;
use CourseForge\Ai\Provider\OpenRouterProvider;
use CourseForge\Ai\Provider\Providers;
use CourseForge\Ai\Run\LiveDriver;
use CourseForge\Ai\Run\RunExtras;
use CourseForge\Ai\Run\RunManager;
use CourseForge\Ai\Usage;
use CourseForge\Domain\Details;
use CourseForge\Domain\Pages;
use CourseForge\Domain\Profiles;
use CourseForge\Domain\Projects;
use CourseForge\Domain\Runs;
use CourseForge\Mcp\Tools;
use CourseForge\Security\Actor;
use CourseForge\Support\Config;
use CourseForge\Support\Db;
use CourseForge\Support\Http;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\SafeUrl;

require_once __DIR__ . '/support/fake-wire.php';

/** A gateway whose answers, and whose batch, a test decides. */
final class PvModel extends OpenAiCompatibleProvider
{
    public int $asked = 0;

    /** @var (Closure(AiRequest):string)|null */
    public ?Closure $answer = null;

    public ?BatchStatus $status = null;

    /** @var BatchItemResult[] */
    public array $results = [];

    /** @var BatchItemRequest[] */
    public array $sent = [];

    public function __construct()
    {
        parent::__construct(['base_url' => 'https://model.test/v1', 'api_key' => 'k']);
    }

    public function chat(AiRequest $request): string
    {
        $this->asked++;
        return $this->answer !== null ? ($this->answer)($request) : "## Written\n\nBy the model.";
    }

    public function supportsBatch(): bool
    {
        return true;
    }

    /** @param array<int,BatchItemRequest> $items */
    public function submitBatch(array $items): BatchHandle
    {
        $this->sent = $items;
        return new BatchHandle('b1', 'validating', [], time() + 86400, time() + 30 * 86400);
    }

    public function pollBatch(BatchHandle $handle): BatchStatus
    {
        return $this->status ?? BatchStatus::fromCounts(BatchStatus::RUNNING, 'in_progress', [], []);
    }

    public function fetchBatchResults(BatchHandle $handle): iterable
    {
        yield from $this->results;
    }

    public function releaseBatch(BatchHandle $handle): void
    {
    }
}

/** @return array{project:array<string,mixed>,profile:array<string,mixed>,model:PvModel,ids:int[]} */
function pvCourse(string $owner, int $pages = 2): array
{
    $profile = Profiles::create($owner, 'p', array_replace(Profiles::defaults(), [
        'ai' => [['id' => 'a', 'name' => 'First account', 'kind' => 'oai-compat', 'base_url' => 'https://model.test/v1', 'api_key' => 'k']],
        'models' => ['page' => ['ai_id' => 'a', 'model' => 'm'], 'overview' => ['ai_id' => 'a', 'model' => 'm']],
    ]));
    $outline = "# T\n\nB.\n\n1. One\n   A goal.\n";
    for ($i = 1; $i <= $pages; $i++) {
        $outline .= "   $i. Page $i\n      scope $i\n";
    }
    $project = Projects::create($owner, 'T', 'Topic', (int)$profile['id']);
    Projects::applyStructure($project, $outline);
    Projects::patchDetails($owner, (int)$project['id'], [], ['quality_level' => 'classic']);
    $model = new PvModel();
    Providers::$factory = static fn(array $account): ?PvModel => ($account['id'] ?? '') === 'a' ? $model : null;

    return [
        'project' => Projects::require($owner, (int)$project['id']),
        'profile' => Profiles::data($owner, (int)$profile['id']),
        'model' => $model,
        'ids' => array_map('intval', array_column(Pages::outline((int)$project['id']), 'id')),
    ];
}

/** @param int[] $ids */
function pvRun(string $owner, array $project, array $ids, string $mode): int
{
    Config::set('app.cron_token', 'pa-token');
    try {
        return (int)RunManager::start($owner, Profiles::data($owner, (int)$project['profile_id']), $project, $ids, $mode)['id'];
    } finally {
        Config::reset('app.cron_token');
    }
}

/** Lets the worker take the pages that wait, as if every wait were over. */
function pvWork(int $times = 1): void
{
    for ($i = 0; $i < $times; $i++) {
        Db::run('UPDATE batch_items SET retry_at = 0');
        $item = Runs::claimNextItem();
        if ($item === null) {
            return;
        }
        (new ReflectionMethod(LiveDriver::class, 'writeOne'))->invoke(null, $item);
    }
}

function pvAnswer(mixed $message, mixed $finish = 'stop'): array
{
    return ['choices' => [['message' => ['role' => 'assistant', 'content' => $message], 'finish_reason' => $finish]]];
}

/* ------------------------------------------------------- what is an answer */

test('an answer that was interrupted is no page, in whatever word the gateway says so', static function (): void {
    $gateway = new PvModel();
    foreach (['abort', 'aborted', 'insufficient_system_resource', 'time_limit', 'cancelled', 'error'] as $word) {
        $failure = $gateway->batchFailure(pvAnswer('Half a page', $word));
        ok($failure !== null, $word . ' is a failure');
        ok(($failure['final'] ?? false) !== true, $word . ' is worth asking again');
    }
    foreach (['length', 'max_tokens', 'model_length', 'content_filter', 'sensitive'] as $word) {
        same(true, $gateway->batchFailure(pvAnswer('Half a page', $word))['final'] ?? null, $word . ' would only be bought twice');
    }
    foreach (['stop', 'eos', 'end_turn', 'STOP', '', null, ['odd' => true]] as $word) {
        same(null, $gateway->batchFailure(pvAnswer('A page', $word)), json_encode($word) . ' is a finished answer');
    }
});

test('the thinking an open model leaves in front of its answer does not become part of the page', static function (): void {
    $gateway = new PvModel();
    $read = static fn(string $text): string => $gateway->batchText(pvAnswer($text));
    same("## A\n\nText.", $read("<think>\nFirst I plan.\n</think>\n\n## A\n\nText."), 'between its tags');
    same('## A', $read("First I plan.\n</think>\n\n## A"), 'or with the opening tag left in the prompt');
    same('', $read("<think>\nI never got any further"), 'and thinking alone is no page');
    $about = "## Reasoning models\n\nThey write `<think>` and `</think>` around it.";
    same($about, $read($about), 'a page about the tags keeps them');
});

test('Claude and OpenAI say whether asking again could help', static function (): void {
    $claude = static fn(string $stop, array $more = []): array => AnthropicProvider::readMessage(
        ['stop_reason' => $stop, 'content' => [['type' => 'text', 'text' => 'Half a page']]] + $more
    );
    same([true, true, false], [$claude('max_tokens')['final'], $claude('refusal')['final'], $claude('end_turn')['final']], 'by the reason it stopped');
    same(false, $claude('refusal', ['stop_details' => ['recommended_model' => 'claude-x']])['final'], 'a stand-in that was busy is asked again');
    ok($claude('something_new')['problem'] !== '', 'and a reason nobody knows is no proof of a page');

    $openai = static fn(string $why): array => OpenAiProvider::readResponse(['status' => 'incomplete', 'incomplete_details' => ['reason' => $why]]);
    same([true, true, false], [$openai('max_output_tokens')['final'], $openai('content_filter')['final'], $openai('other')['final']], 'OpenAI likewise');
});

test('a number no counter could have reached is not counted, and does not stop the page', static function (): void {
    same(0, Usage::read(['usage' => ['prompt_tokens' => 1e300, 'completion_tokens' => 5]])['input'], 'out of range');
    same(5, Usage::read(['usage' => ['prompt_tokens' => 1e300, 'completion_tokens' => 5]])['output'], 'the rest is read');
    same(2, Usage::read(['usage' => ['prompt_tokens' => 9, 'server_tool_use_details' => ['web_search_requests' => 2]]])['searches'], 'OpenRouter\'s searches count');
});

/* --------------------------------------------------- what a failure means */

test('a failure says whether waiting helps, and whether the request may have been carried out', static function (): void {
    $of = static fn(int $status, string $raw = '', int $errno = 0, bool $sent = true): array
        => (new HttpResult($status, $raw, json_decode($raw, true), $errno !== 0 ? 'x' : '', $errno, [], $sent))->trouble();

    same(['retry_after' => 0], $of(429), 'a rate limit');
    same([], $of(429, '{"error":{"code":"insufficient_quota"}}'), 'an empty account is not waited for');
    same([], $of(400), 'a refused prompt is an answer');
    same(true, $of(524)['uncertain'] ?? null, 'a proxy that gave up says nothing about what is behind it');
    same(true, $of(0, '', CURLE_OPERATION_TIMEDOUT)['uncertain'] ?? null, 'nor does a timeout');
    same(null, $of(0, '', CURLE_OPERATION_TIMEDOUT, false)['uncertain'] ?? null, 'unless not a byte was sent');
    same(null, $of(0, '', CURLE_COULDNT_CONNECT)['uncertain'] ?? null, 'or nobody picked up');
});

test('a header value cannot bring headers of its own, and an address cannot carry a question', static function (): void {
    ok(!str_contains(Http::headerLine('Authorization', "Bearer k\r\nX-Evil: 1"), "\n"), 'line breaks are taken out');
    raises(static fn() => SafeUrl::assertCallable('https://gw.test/v1?key=1', 'the base URL'), 'a question mark in a base URL');
});

test('a stranger\'s answer is described, never quoted', static function (): void {
    FakeWire::script([['status' => 200, 'raw' => '{"secret":"intranet-only"}']]);
    $gateway = new OpenAiCompatibleProvider(['base_url' => FakeWire::base() . '/v1', 'api_key' => 'k']);
    $e = raises(static fn() => $gateway->chat(new AiRequest('m', 's', 'u', 0.7, 100)), 'JSON that is no completion');
    ok(!str_contains($e->getMessage(), 'intranet-only'), 'the body stays out of the message');
    ok(str_contains($e->getMessage(), 'base URL'), 'which says where to look');
});

/* -------------------------------------------------------------- searching */

test('a page is told to look things up only where its model can', static function (): void {
    ['project' => $project, 'profile' => $profile, 'ids' => $ids] = pvCourse('pa-search');
    Projects::patchDetails('pa-search', (int)$project['id'], ['web_research' => Details::ON], []);
    $project = Projects::require('pa-search', (int)$project['id']);
    $sources = static fn(array $plan): bool => str_contains($plan['system'], '## Sources');

    same(false, Completion::searches($profile, 'page'), 'a gateway has no search');
    ok($sources(PageGenerator::plan($profile, $project, $ids[0])), 'a connected client is told, and searches itself');
    $plan = PageGenerator::plan($profile, $project, $ids[0], canSearch: false);
    ok(!$sources($plan) && $plan['research'] === false, 'a model without the tool is not');
    ok(str_contains(implode(' ', RunExtras::of($profile, $project, $ids, true)['lines']), 'has no web search'), 'and the estimate says so');

    Providers::$factory = null;
    $with = static fn(string $kind, string $url): array => ['models' => ['page' => ['ai_id' => 'x', 'model' => 'm']],
        'ai' => [['id' => 'x', 'kind' => $kind, 'base_url' => $url, 'api_key' => 'k']]];
    $openai = $with('openai', 'https://api.openai.com/v1');
    same([true, false], [Completion::searches($openai, 'page'), Completion::searches($openai, 'page', true)], 'OpenAI: live, not queued');
    $router = $with('openrouter', 'https://openrouter.ai/api/v1');
    same([true, false], [Completion::searches($router, 'page'), Completion::searches($router, 'page', true)], 'OpenRouter the same');
    $claude = $with('anthropic', 'https://api.anthropic.com');
    same([true, true], [Completion::searches($claude, 'page'), Completion::searches($claude, 'page', true)], 'Claude both ways');
    same(false, Completion::searches($with('openai', 'https://proxy.test/v1'), 'page'), 'a gateway reached as "OpenAI" has none');
});

/* ------------------------------------------------------------- one writer */

test('a page is written by one at a time', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'ids' => $ids] = pvCourse('pa-one');
    $second = null;
    $model->answer = static function () use (&$second, $profile, $project, $ids): string {
        $second ??= raises(static fn() => PageGenerator::run($profile, $project, $ids[0]), 'the second request for the page');
        return '## Mine';
    };
    PageGenerator::run($profile, $project, $ids[0]);
    same(409, $second?->status(), 'it is told that somebody is at it');
    same(1, $model->asked, 'and nothing is paid for twice');
    same('## Mine', Pages::require((int)$project['id'], $ids[0])['content'], 'the first answer is the page');
});

test('text a person writes while the model is at it is the newer text', static function (): void {
    ['project' => $project, 'profile' => $profile, 'model' => $model, 'ids' => $ids] = pvCourse('pa-mine');
    $model->answer = static function () use ($ids): string {
        Pages::update($ids[0], ['content' => 'WRITTEN BY HAND', 'status' => 'generated']);
        return '## From the model';
    };
    $e = raises(static fn() => PageGenerator::run($profile, $project, $ids[0]), 'the answer that came too late');
    ok(str_contains($e->getMessage(), 'your text was kept'), 'and says what became of it');
    $page = Pages::require((int)$project['id'], $ids[0]);
    same(['WRITTEN BY HAND', 'generated', ''], [$page['content'], $page['status'], $page['error']], 'the page is theirs, and not in error');
});

test('a page that is being written is left out of a run, and not taken into one by name', static function (): void {
    ['project' => $project, 'ids' => $ids] = pvCourse('pa-busy', 3);
    $id = (int)$project['id'];
    Pages::update($ids[0], ['status' => 'generating']);
    raises(static fn() => pvRun('pa-busy', $project, [$ids[0]], Runs::MODE_LIVE), 'the page by name');

    $brief = Tools::call(Actor::make('pa-busy', 'pa-busy', Actor::ROLE_USER), 'get_page_brief', ['course_id' => $id])['data'];
    same($ids[1], $brief['page_id'], 'the next one to write is the one after it');

    Db::run('UPDATE pages SET updated_at = ? WHERE id = ?', [time() - 8000, $ids[0]]);
    Pages::releaseLost($id);
    same('error', Pages::require($id, $ids[0])['status'], 'left behind by a process that died, it is free again');
    ok(Pages::take($id, $ids[0]), 'and can be written');
});

/* --------------------------------------------------------- the live worker */

test('an answer that would only be bought again is not asked for again', static function (): void {
    ['project' => $project, 'model' => $model, 'ids' => $ids] = pvCourse('pa-final', 1);
    $model->answer = static function (): never {
        throw HttpException::badRequest('cut off', ['final' => true]);
    };
    $run = pvRun('pa-final', $project, $ids, Runs::MODE_LIVE);
    pvWork(5);
    same(1, $model->asked, 'one request');
    same('error', Pages::require((int)$project['id'], $ids[0])['status'], 'and the page says so');
    same(Runs::COMPLETED, Runs::require('pa-final', $run)['status'], 'the run is over');
});

test('waiting for a busy provider costs a page none of its attempts, a lost answer does', static function (): void {
    ['project' => $project, 'model' => $model, 'ids' => $ids] = pvCourse('pa-wait', 1);
    $model->answer = static function (): never {
        throw HttpException::badRequest('rate limited', ['retry_after' => 0]);
    };
    pvRun('pa-wait', $project, $ids, Runs::MODE_LIVE);
    pvWork(6);
    same(6, $model->asked, 'asked again and again');
    same('queued', Pages::require((int)$project['id'], $ids[0])['status'], 'and still waiting');

    $model->answer = static function (): never {
        throw HttpException::badRequest('timed out', ['retry_after' => 0, 'uncertain' => true]);
    };
    pvWork(20);
    same(9, $model->asked, 'three more, which is what a page gets');
    same('error', Pages::require((int)$project['id'], $ids[0])['status'], 'then it is given up');
});

/* -------------------------------------------------------------- the queues */

test('what cannot be read as results is not read as "no answer"', static function (): void {
    $lines = static function (string $body): array {
        $spool = fopen('php://temp', 'r+b');
        fwrite($spool, $body);
        rewind($spool);
        return iterator_to_array(ResultLines::read($spool, 'Gateway'), false);
    };
    same([['a' => 1], ['b' => 2]], $lines("\xEF\xBB\xBF{\"a\":1}\n\n{\"b\":2}"), 'a byte order mark and blank lines are nothing');
    $e = raises(static fn() => $lines("<html><body>Back soon</body></html>"), 'a maintenance page behind a 200');
    ok(str_contains($e->getMessage(), 'HTML page'), 'is called what it is');
});

test('a batch that is done without a single answer is asked again, not written off', static function (): void {
    ['project' => $project, 'model' => $model, 'ids' => $ids] = pvCourse('pa-empty');
    $run = pvRun('pa-empty', $project, $ids, Runs::MODE_BATCH);
    same(count($ids), count($model->sent), 'the batch is on its way');

    $model->status = BatchStatus::fromCounts(BatchStatus::DONE, 'completed', [], []);
    $after = RunManager::poll('pa-empty', $run);
    same(false, $after['terminal'], 'the run stays open');
    same(['queued', 'queued'], array_map(static fn(int $id): string => (string)Pages::require((int)$project['id'], $id)['status'], $ids), 'and its pages wait');

    $model->results = [
        BatchItemResult::ok('cf-page-' . $ids[0], "## One\n\nText."),
        BatchItemResult::failed('cf-page-' . $ids[1], BatchItemResult::ERRORED, 'cut off', null, ['prompt_tokens' => 700, 'completion_tokens' => 90]),
    ];
    Db::run('UPDATE batch_jobs SET polled_at = 0');
    same(true, RunManager::poll('pa-empty', $run)['terminal'], 'when they are there the run ends');
    same('## One' . "\n\nText.", Pages::require((int)$project['id'], $ids[0])['content'], 'with the text');
    same(700, (int)Db::row('SELECT SUM(input) AS n FROM ai_usage WHERE page_id = ?', [$ids[1]])['n'], 'and a failed line is on the bill as well');
});

test('the account a batch was sent with stays until its answers are home', static function (): void {
    ['project' => $project, 'ids' => $ids] = pvCourse('pa-account');
    $run = pvRun('pa-account', $project, $ids, Runs::MODE_BATCH);
    $profileId = (int)$project['profile_id'];
    $data = Profiles::data('pa-account', $profileId);

    $without = ['ai' => [['id' => 'other', 'name' => 'New', 'kind' => 'openai', 'base_url' => 'https://api.openai.com/v1']]] + $data;
    $e = raises(static fn() => Profiles::update('pa-account', $profileId, 'p', $without), 'taking it out of the profile');
    ok(str_contains($e->getMessage(), 'First account'), 'which names it');
    Profiles::update('pa-account', $profileId, 'renamed', ['language' => 'German'] + $data);
    same('German', Profiles::data('pa-account', $profileId)['language'], 'anything else can be changed');

    Db::run('UPDATE batch_jobs SET status = ? WHERE id = ?', [Runs::COMPLETED, $run]);
    Profiles::update('pa-account', $profileId, 'p', $without);
    same(['other'], array_column(Profiles::data('pa-account', $profileId)['ai'], 'id'), 'and afterwards that too');
});

test('an account of a kind this release does not know hides no profile', static function (): void {
    $kept = Profiles::create('pa-kind', 'newer', ['ai' => [['id' => 'z', 'name' => 'Z', 'kind' => 'openai', 'base_url' => 'https://api.openai.com/v1']]]);
    Db::run("UPDATE profiles SET data = REPLACE(data, '\"kind\":\"openai\"', '\"kind\":\"bedrock\"') WHERE id = ?", [(int)$kept['id']]);
    Profiles::create('pa-kind', 'other', []);
    same(2, count(Profiles::all('pa-kind')), 'both are listed');
    same('bedrock', Profiles::data('pa-kind', (int)$kept['id'])['ai'][0]['kind'], 'under the name it has');
    raises(static fn() => Profiles::create('pa-kind', 'typo', ['ai' => [['id' => 'y', 'kind' => 'opnai']]]), 'a new one is refused');
});

test('a batch whose sender died gives its pages back', static function (): void {
    ['project' => $project, 'ids' => $ids] = pvCourse('pa-died');
    $rows = array_map(static fn(int $id): array => ['page_id' => $id, 'custom_id' => 'cf-page-' . $id, 'title' => 'P'], $ids);
    $run = Runs::reserve('pa-died', (int)$project['id'], (int)$project['profile_id'], 'page',
        ['mode' => Runs::MODE_BATCH, 'provider' => 'oai-compat', 'ai_id' => 'a', 'model' => 'm'], $rows);
    array_map(static fn(int $id) => Pages::update($id, ['status' => 'queued']), $ids);

    same(false, RunManager::poll('pa-died', $run)['terminal'], 'not while it may still be on its way');
    Db::run('UPDATE batch_jobs SET created_at = ? WHERE id = ?', [time() - 9000, $run]);
    $after = RunManager::poll('pa-died', $run);
    same(true, $after['terminal'], 'but hours later');
    ok(str_contains((string)$after['error'], 'console'), 'with the advice to look at the provider first');
    same('pending', Pages::require((int)$project['id'], $ids[0])['status'], 'and the pages are free');
});

test('a submission is no larger than this process can hold, and says so before it is built', static function (): void {
    $before = (string)ini_get('memory_limit');
    try {
        ini_set('memory_limit', '512M');
        same(intdiv(512 * BatchLimits::MEGABYTE, 5), BatchLimits::affordable(256 * BatchLimits::MEGABYTE), 'a fifth of the limit');
        same(20 * BatchLimits::MEGABYTE, BatchLimits::affordable(20 * BatchLimits::MEGABYTE), 'or what the provider takes');
        ini_set('memory_limit', '-1');
        same(256 * BatchLimits::MEGABYTE, BatchLimits::affordable(256 * BatchLimits::MEGABYTE), 'no limit is no limit');
    } finally {
        ini_set('memory_limit', $before);
    }

    $request = new AiRequest('m', '', str_repeat('x', 400), 0.7, 0);
    $with = new AiRequest('m', '', str_repeat('x', 400), 0.7, 0, false, 0, [], [str_repeat('y', 5000)]);
    ok(JsonlChunker::estimate(new BatchItemRequest('a', $with)) > JsonlChunker::estimate(new BatchItemRequest('a', $request)) + 5000,
        'the earlier pages a request carries are part of its size');
    $e = raises(static fn() => JsonlChunker::assertOne(new BatchLimits(100, 6000), array_map(
        static fn(int $n): BatchItemRequest => new BatchItemRequest('p' . $n, $with), range(1, 3)
    ), 'Gateway'), 'three of them in a batch for one');
    ok(str_contains($e->getMessage(), 'smaller selections'), 'with what to do about it');
});

test('OpenRouter: a part that was accepted is collected although another was refused', static function (): void {
    $slug = 'acme/writer';
    FakeWire::script([
        ['status' => 413, 'body' => ['error' => ['code' => 413, 'message' => 'too large']]],
        ['status' => 202, 'body' => ['id' => 'batch-1', 'status' => 'validating', 'created_at' => time()]],
        ['status' => 429, 'body' => ['error' => ['code' => 429, 'message' => 'too many batches']]],
    ], [['id' => $slug], ['id' => $slug . ':batch']]);
    $router = new OpenRouterProvider(['base_url' => FakeWire::base() . '/api/v1', 'api_key' => 'k' . bin2hex(random_bytes(4))]);
    $items = array_map(static fn(int $n): BatchItemRequest => new BatchItemRequest('cf-page-' . $n,
        new AiRequest($slug, 'Write.', 'Page ' . $n, 0.7, 100)), range(1, 4));

    $handle = $router->submitBatch($items);
    same('batch-1', $handle->remoteId, 'the half that is running is the run');
    ok(str_contains((string)($handle->ref['note'] ?? ''), 'was refused'), 'and it says what became of the other');
    same(2, count(FakeWire::requests()[1]['body']['requests']), 'half of the pages');
    same(['endpoint', 'model', 'requests'], array_keys(FakeWire::requests()[1]['body']), 'in the order the endpoint reads them');
});

test('Claude: a search that is resumed is not paid for twice because the provider is busy for a moment', static function (): void {
    $paused = ['body' => ['stop_reason' => 'pause_turn', 'content' => [['type' => 'text', 'text' => 'Looking.']], 'usage' => ['input_tokens' => 10]]];
    FakeWire::script([
        $paused,
        ['status' => 529, 'body' => ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]],
        ['body' => ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '# Page']], 'usage' => ['input_tokens' => 20]]],
    ], [['id' => 'claude-opus-5-5', 'capabilities' => []]]);
    $claude = new AnthropicProvider(['base_url' => FakeWire::base(), 'api_key' => 'k' . bin2hex(random_bytes(6))]);
    same('# Page', $claude->chat(new AiRequest('claude-opus-5-5', 'Write well.', 'Write the page.', 0.7, 4000)), 'the page arrives');
    $sent = FakeWire::requests();
    same(3, count($sent), 'by asking for the second half once more');
    same($sent[1]['raw'], $sent[2]['raw'], 'and only for that');
});

Providers::$factory = null;
