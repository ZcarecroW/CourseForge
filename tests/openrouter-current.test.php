<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * OpenRouter and the gateway presets as their own documentation described them
 * on 2026-11-30.
 *
 * Each test here pins a fact that changed after the code was first written and
 * that nothing else in the suite would notice changing back: the batch queue
 * moving from an undocumented beta path to /api/v1/batches, the queue refusing
 * OpenRouter's own web search, `max_tokens` giving way to
 * `max_completion_tokens`, the one-hour cache a batch needs, rolling `~`
 * aliases, batch-only catalogue entries, the queue's 400 for a model without a
 * batch variant, provider windows of up to 96 hours, and the preset rows that
 * were wrong about a queue. The .claude/skills/openrouter-api and
 * openai-compatible-gateways skills carry the evidence for every one of them,
 * with the addresses to check it again.
 *
 * Nothing here opens a socket. The private pieces are reached by reflection,
 * and the one public read that would - fetch() - is handed the batch a poll
 * would have left behind, which is exactly the path the driver takes.
 */

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\Driver\OpenRouterInlineBatch;
use CourseForge\Ai\Provider\OpenAiCompatibleProvider;
use CourseForge\Ai\Provider\OpenRouterProvider;
use CourseForge\Ai\Provider\PresetSpec;
use CourseForge\Ai\Provider\Presets;
use CourseForge\Ai\Provider\Probe;

/** @param array<string,mixed> $account */
function openRouterCurrent(array $account = []): OpenRouterProvider
{
    return new OpenRouterProvider($account + ['api_key' => 'k']);
}

/** @return array<string,mixed> the body chat() would send */
function openRouterCurrentPayload(OpenRouterProvider $provider, AiRequest $request): array
{
    return (new ReflectionMethod($provider, 'payload'))->invoke($provider, $request);
}

/** A private or protected method, called. */
function openRouterCurrentCall(object|string $target, string $method, mixed ...$args): mixed
{
    $m = new ReflectionMethod($target, $method);
    return $m->invoke(is_object($target) ? $target : null, ...$args);
}

/** @return array<int,array<string,mixed>> a small catalogue in the shape GET /api/v1/models answers */
function openRouterCurrentRows(): array
{
    $chat = ['/api/v1/chat/completions', '/api/v1/messages', '/api/v1/responses'];

    return [
        ['id' => 'anthropic/claude-opus-5.5', 'endpoints' => $chat, 'context_length' => 1000000,
            'pricing' => ['prompt' => '0.000005', 'completion' => '0.000025']],
        ['id' => 'anthropic/claude-opus-5.5:batch', 'endpoints' => ['/api/v1/batches'], 'context_length' => 1000000,
            'pricing' => ['prompt' => '0.0000025', 'completion' => '0.0000125']],
        // A twin whose live model has already left the list - three of these
        // were in the catalogue on 2026-11-30.
        ['id' => 'openai/o4-mini:batch', 'endpoints' => ['/api/v1/batches'],
            'pricing' => ['prompt' => '0.00000055', 'completion' => '0.0000022']],
        ['id' => 'vendor/responses-only', 'endpoints' => ['/api/v1/responses'],
            'pricing' => ['prompt' => '0.000001', 'completion' => '0.000002']],
        ['id' => 'legacy/no-endpoints-field', 'pricing' => ['prompt' => '0.000001', 'completion' => '0.000002']],
        ['id' => 'poolside/laguna-s-2.1:free', 'endpoints' => $chat, 'pricing' => ['prompt' => '0', 'completion' => '0']],
        ['id' => 'openrouter/auto', 'endpoints' => $chat, 'pricing' => ['prompt' => '-1', 'completion' => '-1']],
    ];
}

/* ------------------------------------------------------------- the queue */

test('OpenRouter batches live under the v1 base URL, not the old beta path', static function (): void {
    same('https://openrouter.ai/api/v1/batches', openRouterCurrent()->queueUrl('/batches'),
        'the documented create address');
    same('https://openrouter.ai/api/v1/batches/batch-1794949632-x', openRouterCurrent()->queueUrl('/batches/batch-1794949632-x'),
        'and a batch under it');
    same('https://router.example.test/api/v1/batches',
        openRouterCurrent(['base_url' => 'https://router.example.test/api/v1/'])->queueUrl('/batches'),
        'a mirror keeps its own address');

    $reason = (string)(openRouterCurrent()->probe()['reason'] ?? '');
    ok(str_contains($reason, '/api/v1/batches') && !str_contains($reason, '/api/beta'),
        'the stored capability reason names the address in use, got: ' . $reason);
});

test('the handle deadline is the longest documented window, or a later one reported', static function (): void {
    $created = 1_800_000_000;

    same($created + 96 * 3600, openRouterCurrentCall(OpenRouterInlineBatch::class, 'deadline', null, $created),
        'with nothing reported, the 96 hours a Vertex batch may take');
    same($created + 96 * 3600, openRouterCurrentCall(OpenRouterInlineBatch::class, 'deadline', $created + 86400, $created),
        'a 24 hour provider at submit does not bring it forward - the batch can still be moved');
    same($created + 120 * 3600, openRouterCurrentCall(OpenRouterInlineBatch::class, 'deadline', $created + 120 * 3600, $created),
        'and a later deadline from the queue is believed');

    same(9, openRouterCurrentCall(OpenRouterInlineBatch::class, 'latestExpiry', [['expires_at' => 5], ['expires_at' => 9]]),
        'the latest of several parts');
    same(null, openRouterCurrentCall(OpenRouterInlineBatch::class, 'latestExpiry', [['expires_at' => 5], ['expires_at' => null]]),
        'a part with no hard expiry outranks every number');
    same(null, openRouterCurrentCall(OpenRouterInlineBatch::class, 'latestExpiry', [['id' => 'batch_1']]),
        'and a batch object without the field says nothing');
});

test('a finished batch read by the poll is not downloaded again by the fetch', static function (): void {
    $queue = new OpenRouterInlineBatch(openRouterCurrent());
    $finished = new ReflectionProperty($queue, 'finished');
    $finished->setValue($queue, ['batch_123' => [
        'id' => 'batch_123',
        'status' => 'completed',
        'request_counts' => ['total' => 3, 'completed' => 2, 'failed' => 1],
        'results' => [
            ['id' => 'batch_req_1', 'custom_id' => 'cf-page-1', 'error' => null, 'response' => [
                'status_code' => 200,
                'body' => [
                    'choices' => [['message' => ['content' => '## A page'], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12, 'cost' => 0.000005],
                ],
            ]],
            ['id' => 'batch_req_2', 'custom_id' => 'cf-page-2', 'response' => null, 'error' => [
                'type' => 'invalid_request_error',
                'message' => 'max_tokens is greater than the model limit',
                'param' => 'max_tokens',
                'error_type' => 'invalid_request',
            ]],
            ['id' => 'batch_req_3', 'custom_id' => 'cf-page-3', 'error' => null, 'response' => [
                'status_code' => 200,
                'body' => ['choices' => [['message' => ['content' => 'Half a pa'], 'finish_reason' => 'length']]],
            ]],
        ],
    ]]);

    $results = iterator_to_array($queue->fetch(new BatchHandle('batch_123', 'completed', [OpenRouterInlineBatch::REF_IDS => ['batch_123']])));

    same(['cf-page-1', 'cf-page-2', 'cf-page-3'], array_keys($results), 'every row, keyed by custom id');
    same('## A page', $results['cf-page-1']->text, 'the answer is read from the cached batch');
    same(0.000005, $results['cf-page-1']->usage['cost'] ?? null, 'with its cost');
    same(BatchItemResult::ERRORED, $results['cf-page-2']->status, 'a row that failed on its own');
    ok(str_contains($results['cf-page-2']->errorMessage(), 'max_tokens'), 'keeps the reason');
    same(BatchItemResult::ERRORED, $results['cf-page-3']->status, 'and a page cut off by the output cap is not a page');
    same([], $finished->getValue($queue), 'the cached batch is let go once it has been read');
});

test('a finished batch that came back without its inline rows is read page by page', static function (): void {
    $without = static fn(array $batch): bool => openRouterCurrentCall(OpenRouterInlineBatch::class, 'answeredWithoutRows', $batch);

    same(true, $without(['status' => 'completed', 'results' => null]), 'a completed batch always has rows somewhere');
    same(true, $without(['status' => 'expired', 'results' => null, 'request_counts' => ['completed' => 3, 'failed' => 0]]),
        'so does an expired one that answered part of the run');
    same(false, $without(['status' => 'expired', 'results' => null, 'request_counts' => ['completed' => 0, 'failed' => 0]]),
        'but not one that answered nothing');
    same(false, $without(['status' => 'failed', 'results' => null]), 'and never one that failed before it ran');
    same(false, $without(['status' => 'in_progress', 'results' => null]), 'nor one still running');
});

test('a batch result row is typed by the error_type beside its message', static function (): void {
    $line = OpenRouterProvider::failureText([
        'type' => 'invalid_request_error',
        'message' => 'max_tokens is greater than the model limit',
        'param' => 'max_tokens',
        'error_type' => 'invalid_request',
    ]);
    ok(str_starts_with($line, 'invalid_request: '), 'the stable typed word leads the line, got: ' . $line);
});

/* --------------------------------------------------------- request bodies */

test('a live page that researches caps the searches, not the results of one search', static function (): void {
    $body = openRouterCurrentPayload(openRouterCurrent(), new AiRequest('anthropic/claude-opus-5.5', 's', 'u', 0.7, 0, true, 3));
    same('web', (string)($body['plugins'][0]['id'] ?? ''), 'the web plugin');
    same(3, $body['plugins'][0]['max_uses'] ?? null, 'with the page cap as max_uses');
    same(false, isset($body['plugins'][0]['max_results']), 'and never as max_results, which is results per search');

    $open = openRouterCurrentPayload(openRouterCurrent(), new AiRequest('anthropic/claude-opus-5.5', 's', 'u', 0.7, 0, true, 0));
    same(['id' => 'web'], $open['plugins'][0] ?? null, 'no cap means no cap field');
});

test('a queued line carries no OpenRouter web search, which the batch queue refuses', static function (): void {
    $line = openRouterCurrent()->batchBody(new AiRequest('openai/gpt-6.2-sol', 's', 'u', 0.7, 0, true, 3));
    same(false, isset($line['plugins']), 'no web plugin in a batch line');
    same(false, isset($line['web_search_options']), 'and no search options either');

    $note = openRouterCurrent()->searchNote();
    ok(str_contains($note, 'batch queue cannot search'), 'the note beside the toggle says so before it is switched on');
});

test('a queued Claude line asks for the hour-long cache; a live one keeps the default', static function (): void {
    $shared = ['the course map, long enough to be worth caching', 'the chapter goal'];

    $claude = new AiRequest('anthropic/claude-sonnet-5.5', 'rules', 'brief', 0.7, 0, false, 0, $shared);
    $live = openRouterCurrentPayload(openRouterCurrent(), $claude);
    same(['type' => 'ephemeral'], $live['messages'][0]['content'][0]['cache_control'] ?? null, 'live: five minutes');

    $queued = openRouterCurrent()->batchBody($claude);
    foreach ($queued['messages'][0]['content'] as $i => $part) {
        same('1h', $part['cache_control']['ttl'] ?? null, 'queued part ' . $i . ' keeps its entry for the hour a batch takes');
    }

    $gemini = openRouterCurrent()->batchBody(new AiRequest('google/gemini-4-carbon', 'rules', 'brief', 0.7, 0, false, 0, $shared));
    ok(isset($gemini['messages'][0]['content'][0]['cache_control']), 'Gemini is still marked');
    same(false, isset($gemini['messages'][0]['content'][0]['cache_control']['ttl']), 'but keeps its own lifetime');
});

test('a rolling alias gets the cache markers of the vendor it points at', static function (): void {
    $body = openRouterCurrentPayload(openRouterCurrent(), new AiRequest(
        '~anthropic/claude-sonnet-latest', 'rules', 'brief', 0.7, 0, false, 0, ['the course map', 'the chapter goal']
    ));
    ok(is_array($body['messages'][0]['content'] ?? null), 'the system message is split into parts');
    ok(isset($body['messages'][0]['content'][0]['cache_control']), 'and the shared part is marked, tilde or not');
});

test('the output cap goes up as max_completion_tokens', static function (): void {
    $body = openRouterCurrentPayload(openRouterCurrent(), new AiRequest('openai/gpt-6.2-sol', 's', 'u', 0.7, 4000));
    same(4000, $body['max_completion_tokens'] ?? null, 'the current name');
    same(false, isset($body['max_tokens']), 'not the deprecated one');
});

/* ------------------------------------------------------------ the catalogue */

test('the picker offers plain models that can be asked live, and nothing else', static function (): void {
    $provider = openRouterCurrent();
    $picker = openRouterCurrentCall($provider, 'pickModels', openRouterCurrentRows());

    same(['anthropic/claude-opus-5.5', 'legacy/no-endpoints-field', 'openrouter/auto'], $picker,
        'no variants, no batch-only entries, no model served only through another route');
    same(['anthropic/claude-opus-5.5'], $provider->batchModels(), 'the queue takes the model with a twin');
    same(0.5, $provider->modelInfo('anthropic/claude-opus-5.5')['batch_ratio'] ?? null, 'priced from the twin, not assumed');
});

test('a model without a batch variant is refused before the queue refuses it', static function (): void {
    $provider = openRouterCurrent();
    openRouterCurrentCall($provider, 'pickModels', openRouterCurrentRows());

    openRouterCurrentCall($provider, 'assertQueueModel', 'anthropic/claude-opus-5.5');
    openRouterCurrentCall($provider, 'assertQueueModel', 'openai/o4-mini'); // a twin alone is enough

    $none = raises(static fn() => openRouterCurrentCall($provider, 'assertQueueModel', 'legacy/no-endpoints-field'),
        'a listed model with no twin');
    ok(str_contains($none->getMessage(), 'batch variant'), 'says why: ' . $none->getMessage());

    $unknown = raises(static fn() => openRouterCurrentCall($provider, 'assertQueueModel', 'nobody/nothing'),
        'a model nobody has heard of');
    ok(str_contains($unknown->getMessage(), 'no model called'), 'says why: ' . $unknown->getMessage());

    // A list that has lost every twin has changed shape; it is not evidence
    // that the queue has closed, so a known model goes through.
    $bare = openRouterCurrent();
    openRouterCurrentCall($bare, 'pickModels', [['id' => 'anthropic/claude-opus-5.5']]);
    openRouterCurrentCall($bare, 'assertQueueModel', 'anthropic/claude-opus-5.5');
});

/* -------------------------------------------------------------- the presets */

test('a queue the table rules out stays off whatever an older probe stored', static function (): void {
    // Together's row said 'probe' until 2026-11-30, so a verdict of yes may
    // already be stored against an account - and its native create answers
    // {job: {...}}, which the file driver cannot read, after the batch exists.
    $stored = [
        'at' => time(),
        'result' => Probe::YES,
        'codes' => ['models' => 200, 'batches' => 200, 'files' => 200, 'create' => 400],
        'window' => '24h',
        'probe_ver' => Probe::VERSION,
        'reason' => 'Recorded by a test.',
        'for' => '',
    ];
    $together = new OpenAiCompatibleProvider([
        'kind' => 'oai-compat', 'preset_key' => 'together', 'api_key' => 'k', 'batch_probe' => $stored,
    ]);
    same(true, Probe::supported($stored), 'the stored verdict on its own says yes');
    same(false, $together->supportsBatch(), 'but a row ruled out by the table is answered first');

    // Nothing else moves: a documented queue still defers to a stored verdict.
    $groq = new OpenAiCompatibleProvider([
        'kind' => 'oai-compat', 'preset_key' => 'groq', 'api_key' => 'k', 'batch_probe' => ['result' => Probe::NO] + $stored,
    ]);
    same(false, $groq->supportsBatch(), 'a measured no still outranks a table that says yes');
});

test('the preset rows say what each gateway documented on 2026-11-30', static function (): void {
    $batch = [
        'groq' => true, 'deepinfra' => true, 'moonshot' => true,
        'cerebras' => PresetSpec::PROBE, 'nebius' => PresetSpec::PROBE, 'litellm' => PresetSpec::PROBE,
        'deepseek' => false, 'together' => false, 'fireworks' => false, 'xai' => false, 'mistral' => false,
        'zai' => false,
    ];
    foreach ($batch as $key => $expected) {
        same($expected, Presets::spec($key)->batch, $key . ' batch flag');
    }

    same('https://api.deepseek.com', Presets::spec('deepseek')->baseUrl, 'DeepSeek documents no /v1');

    $kimi = Presets::spec('moonshot')->stripUnsupported([
        'model' => 'kimi-k3', 'temperature' => 0.7, 'top_p' => 0.9, 'max_completion_tokens' => 10,
    ]);
    same(false, isset($kimi['temperature']) || isset($kimi['top_p']), 'Kimi fixes its sampling and errors on any other value');
    same(10, $kimi['max_completion_tokens'] ?? null, 'and the output cap goes through');
    same(100, Presets::spec('moonshot')->maxBatchMegabytes, 'Kimi takes a 100 MB batch file');

    foreach (['groq', 'moonshot', 'xai', 'cerebras'] as $key) {
        same('max_completion_tokens', Presets::spec($key)->maxTokensField, $key . ' output cap field');
    }

    foreach (Presets::specs() as $key => $spec) {
        if ($key === Presets::CUSTOM || $key === 'zai') {
            same(false, $spec->verified, $key . ' stays unverified');
            continue;
        }
        same(true, $spec->verified, $key . ' was read against its documentation');
    }
});
