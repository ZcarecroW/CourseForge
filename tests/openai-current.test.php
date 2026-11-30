<?php
declare(strict_types=1);

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Provider\OpenAiProvider;
use CourseForge\Ai\Provider\PresetSpec;
use CourseForge\Support\HttpResult;

/**
 * OpenAI as its platform documentation describes it on 2026-11-30.
 *
 * Each test here pins one fact checked against developers.openai.com that the
 * code had wrong or did not know: the regional data-residency hosts, the
 * deprecated `max_tokens`, the models that answer only on the Responses API,
 * the models the batch queue refuses, and the GPT-6.2 family. The skill in
 * .claude/skills/openai-api carries the sources.
 *
 * Every class and function in this file has a name of its own, because the
 * runner includes every test file into one process.
 */

/** Records what would have been sent, and answers from a script. */
final class CurrentOpenAiRecorder extends OpenAiProvider
{
    /** @var array<int,array{0:string,1:array<string,mixed>|null}> */
    public array $calls = [];

    /** @param array<int,array{0:int,1:array<string,mixed>}> $replies */
    public function __construct(private array $replies, string $baseUrl = 'https://api.openai.com/v1')
    {
        parent::__construct(['base_url' => $baseUrl, 'api_key' => 'test-key']);
    }

    /** @param array<string,mixed>|null $payload */
    protected function send(string $method, string $path, ?array $payload, int $timeout): HttpResult
    {
        $this->calls[] = [$path, $payload];
        [$status, $body] = array_shift($this->replies) ?? [500, ['error' => ['message' => 'no reply scripted']]];
        return new HttpResult($status, (string)json_encode($body), $body, '', 0);
    }

    /** @return array<string,mixed> */
    public function body(AiRequest $request): array
    {
        return $this->payload($request);
    }
}

/** The model list a key sees today, handed over rather than fetched. */
final class CurrentOpenAiCatalogue extends OpenAiProvider
{
    /** @return array<int,mixed> */
    protected function fetchModelRows(): array
    {
        return [
            ['id' => 'gpt-6.2-astra'],
            ['id' => 'gpt-6.2-sol'],
            ['id' => 'gpt-6.1-terra'],
            ['id' => 'gpt-6-luna'],
            ['id' => 'gpt-5.6-sol'],
            ['id' => 'gpt-5.5-pro'],
            ['id' => 'gpt-5.5-pro-2026-04-23'],
            ['id' => 'gpt-5.4-pro'],
            ['id' => 'o3-pro', 'shutdown_date' => '2026-12-11'],
            ['id' => 'gpt-5.3-codex'],
            ['id' => 'gpt-5.6-cyber'],
            ['id' => 'gpt-5-search-api'],
            ['id' => 'chat-latest'],
            ['id' => 'gpt-image-2.6-sunburst'],
            ['id' => 'gpt-realtime-2.1'],
            ['id' => 'gpt-transcribe'],
            ['id' => 'gpt-live-1.1'],
        ];
    }
}

/** @return array<string,mixed> */
function currentResponse(string $text): array
{
    return ['status' => 'completed', 'error' => null, 'output' => [
        ['type' => 'reasoning', 'summary' => []],
        ['type' => 'message', 'phase' => 'final_answer', 'content' => [
            ['type' => 'output_text', 'text' => $text, 'annotations' => []],
        ]],
    ]];
}

/** @return array<string,mixed> */
function currentChat(string $text): array
{
    return ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => $text]]]];
}

/* ------------------------------------------------------- regional hosts */

test('openai: a data-residency host is OpenAI, not an unknown gateway', static function (): void {
    foreach (['https://eu.api.openai.com/v1', 'https://us.api.openai.com/v1', 'https://jp.api.openai.com/v1'] as $url) {
        $provider = new OpenAiProvider(['base_url' => $url, 'api_key' => 'k']);
        same('OpenAI', $provider->label(), $url . ' is labelled as OpenAI');
        same(true, $provider->spec()->batchDeclared(), $url . ' has the documented queue');
    }

    $eu = new CurrentOpenAiCatalogue(['base_url' => 'https://eu.api.openai.com/v1', 'api_key' => 'k']);
    ok(!in_array('gpt-image-2.6-sunburst', $eu->models(), true), 'and its model picker is curated');

    $shared = ['the course map', 'the chapter goal'];
    $body = (new CurrentOpenAiRecorder([], 'https://eu.api.openai.com/v1'))
        ->body(new AiRequest('gpt-6.2-sol', 'rules', 'brief', 0.7, 4000, false, 0, $shared));
    ok(isset($body['prompt_cache_key']), 'its pages get the prompt cache key');
    same(['mode' => 'explicit'], $body['prompt_cache_options'] ?? null, 'and the explicit cache points');

    $research = new CurrentOpenAiRecorder([[200, currentResponse('# Page')]], 'https://eu.api.openai.com/v1');
    $research->chat(new AiRequest('gpt-6.2-sol', 'rules', 'brief', 0.7, 0, true, 3));
    same('/responses', $research->calls[0][0], 'and a researching page searches through the Responses API');
});

test('openai: a host that only resembles OpenAI\'s is still somebody else', static function (): void {
    foreach (['https://api.openai.com.example.test/v1', 'https://notapi.openai.com/v1', 'https://openai.example/v1'] as $url) {
        $provider = new OpenAiProvider(['base_url' => $url, 'api_key' => 'k']);
        same('OpenAI-compatible endpoint', $provider->label(), $url . ' keeps the generic label');
        same(PresetSpec::PROBE, $provider->spec()->toArray()['batch'] ?? null, $url . ' has its queue probed, not assumed');
    }
});

/* ------------------------------------------------------- the output cap */

test('openai: the output cap goes out as max_completion_tokens on OpenAI, and as max_tokens on a gateway', static function (): void {
    $openai = (new CurrentOpenAiRecorder([]))->body(new AiRequest('gpt-4.1', 'sys', 'usr', 0.4, 2000));
    same(2000, $openai['max_completion_tokens'] ?? null, 'max_tokens is deprecated on OpenAI, even for gpt-4.1');
    same(false, isset($openai['max_tokens']), 'so the old name is not sent beside it');
    same(0.4, $openai['temperature'] ?? null, 'and a non-reasoning model keeps its temperature');

    $chat = (new CurrentOpenAiRecorder([]))->body(new AiRequest('chat-latest', 'sys', 'usr', 0.4, 2000));
    same(2000, $chat['max_completion_tokens'] ?? null, 'the bare chat-latest alias too');

    $gateway = (new CurrentOpenAiRecorder([], 'https://gateway.example/v1'))
        ->body(new AiRequest('llama-4', 'sys', 'usr', 0.4, 2000));
    same(2000, $gateway['max_tokens'] ?? null, 'a gateway configured before presets keeps the name it always had');
    same(false, isset($gateway['max_completion_tokens']), 'and is not sent the new one');

    $reasoningGateway = (new CurrentOpenAiRecorder([], 'https://gateway.example/v1'))
        ->body(new AiRequest('gpt-6.2-sol', 'sys', 'usr', 0.4, 2000));
    same(2000, $reasoningGateway['max_completion_tokens'] ?? null, 'though a reasoning model is still renamed there');
});

/* ----------------------------------------- models with no Chat Completions */

test('openai: a model that answers only on the Responses API is written there', static function (): void {
    $provider = new CurrentOpenAiRecorder([[200, currentResponse('# Page')]]);
    $request = new AiRequest('gpt-5.5-pro', 'Rules.', 'The brief.', 0.7, 30000, false, 0, ['The course map.']);

    same('# Page', $provider->chat($request), 'the page comes back');
    [$path, $body] = $provider->calls[0];
    same('/responses', $path, 'from the Responses endpoint, the only one gpt-5.5-pro has');
    same(false, isset($body['tools']), 'with no search tool, because the page did not ask to research');
    same(false, isset($body['max_tool_calls']), 'and no search cap');
    same(30000, $body['max_output_tokens'] ?? null, 'the cap under its Responses name');
    same(false, isset($body['temperature']), 'no temperature on a reasoning model');
    same(false, $body['store'] ?? null, 'and nothing stored on OpenAI\'s side');
    ok(isset($body['prompt_cache_key']), 'the course still keeps its cache key');

    foreach (['gpt-5-pro-2025-10-06', 'o3-pro', 'gpt-5.3-codex', 'gpt-5.6-cyber'] as $model) {
        $other = new CurrentOpenAiRecorder([[200, currentResponse('# Page')]]);
        $other->chat(new AiRequest($model, 'Rules.', 'The brief.'));
        same('/responses', $other->calls[0][0], $model . ' goes to the Responses API');
    }

    foreach (['gpt-6.2-sol', 'gpt-5.4-mini', 'chat-latest', 'gpt-4.1'] as $model) {
        $plain = new CurrentOpenAiRecorder([[200, currentChat('# Page')]]);
        $plain->chat(new AiRequest($model, 'Rules.', 'The brief.'));
        same('/chat/completions', $plain->calls[0][0], $model . ' stays on chat/completions');
    }
});

test('openai: a gateway\'s -pro model is not sent to an endpoint the gateway may not have', static function (): void {
    $gateway = new CurrentOpenAiRecorder([[200, currentChat('# Page')]], 'https://gateway.example/v1');
    $gateway->chat(new AiRequest('gpt-5.5-pro', 'Rules.', 'The brief.'));
    same('/chat/completions', $gateway->calls[0][0], 'only OpenAI itself is known to serve the Responses API');
});

test('openai: a Responses-only model whose search is refused is asked again without it, on the same endpoint', static function (): void {
    $provider = new CurrentOpenAiRecorder([
        [400, ['error' => ['message' => "Hosted tool 'web_search' is not supported with gpt-5.4-pro."]]],
        [200, currentResponse('# From memory')],
    ]);

    same('# From memory', $provider->chat(new AiRequest('gpt-5.4-pro', 'Rules.', 'The brief.', 0.7, 0, true, 3)),
        'nothing is refused for wanting to search');
    same('/responses', $provider->calls[1][0], 'the retry stays on the Responses API rather than meeting a 404');
    same(false, isset($provider->calls[1][1]['tools']), 'and asks without the tool');
    same(false, isset($provider->calls[1][1]['max_tool_calls']), 'or its cap');
});

/* ------------------------------------------------------- the picker and the queue */

test('openai: the current lineup is offered, and only what the queue takes is offered to it', static function (): void {
    $provider = new CurrentOpenAiCatalogue(['base_url' => 'https://api.openai.com/v1', 'api_key' => 'k']);
    $picked = $provider->models();
    $batchable = $provider->batchModels();

    foreach (['gpt-6.2-astra', 'gpt-6.2-sol', 'gpt-6.1-terra', 'gpt-6-luna', 'gpt-5.6-sol', 'chat-latest', 'gpt-5.5-pro'] as $id) {
        ok(in_array($id, $picked, true), $id . ' is in the picker');
    }
    foreach (['gpt-image-2.6-sunburst', 'gpt-realtime-2.1', 'gpt-transcribe', 'gpt-live-1.1'] as $id) {
        ok(!in_array($id, $picked, true), $id . ' is not something to write a course with');
    }

    foreach (['gpt-6.2-astra', 'gpt-6.2-sol', 'gpt-6.1-terra', 'gpt-6-luna', 'gpt-5.6-sol'] as $id) {
        ok(in_array($id, $batchable, true), $id . ' is offered for the queue');
    }
    foreach (['chat-latest', 'gpt-5.5-pro', 'gpt-5.5-pro-2026-04-23', 'gpt-5.4-pro', 'o3-pro', 'gpt-5.3-codex',
        'gpt-5.6-cyber', 'gpt-5-search-api'] as $id) {
        ok(!in_array($id, $batchable, true), $id . ' is not offered for the queue');
    }

    same('Scheduled for shutdown on 2026-12-11.', $provider->modelNotices()['o3-pro'] ?? '',
        'the shutdown date the model list carries becomes a notice');
});

test('openai: the GPT-6.2 family is a reasoning family that bills cache writes', static function (): void {
    foreach (['gpt-6.2-astra', 'gpt-6.2-sol', 'gpt-5.5-pro'] as $model) {
        same(true, OpenAiProvider::isReasoning($model), $model . ' is a reasoning model');
    }
    same(false, OpenAiProvider::isReasoning('chat-latest'), 'the bare chat-latest alias is still a chat model');
    same(true, OpenAiProvider::cachesExplicitly('gpt-6.2-astra'), 'gpt-6.2 takes explicit cache points');
    same(false, OpenAiProvider::cachesExplicitly('gpt-5.5-pro'), 'gpt-5.5 does not');

    $body = (new CurrentOpenAiRecorder([]))->batchBody(
        new AiRequest('gpt-6.2-sol', 'rules', 'brief', 0.7, 8000, true, 2, ['the course map', 'the chapter goal'])
    );
    same(false, isset($body['temperature']) || isset($body['top_p']), 'a queued GPT-6.2 line carries no sampling parameter');
    same(8000, $body['max_completion_tokens'] ?? null, 'its cap under the only name it takes');
    $points = array_filter(
        (array)($body['messages'][0]['content'] ?? []),
        static fn(mixed $part): bool => is_array($part) && isset($part['prompt_cache_breakpoint'])
    );
    ok(count($points) >= 1 && count($points) <= 4, 'and at most the four cache points a request can write');
    same(false, isset($body['tools']) || isset($body['web_search_options']), 'and no search on a queued line');
});
