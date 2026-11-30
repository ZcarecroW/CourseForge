<?php
declare(strict_types=1);

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Provider\AnthropicProvider;

/**
 * The Claude API as it stood on 30 November 2026, and the fixes that review
 * produced: refusals that say what to do about them, a retired model named as
 * one, an alias read against its dated snapshot, and an optional extra that an
 * account or model refused not being offered to it again on every page.
 *
 * Driven over a real socket against tests/support/fake-provider.php, like
 * provider-wire.test.php - but with a harness of its own, because that file
 * sorts after this one and the runner includes every file exactly once.
 */
final class AcWire
{
    private static ?string $base = null;
    private static string $dir = '';
    /** @var resource|null */
    private static $process = null;

    public static function base(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        ok($probe !== false, 'a free port for the fake provider');
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);

        self::$dir = sys_get_temp_dir() . '/cf-ac-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir(self::$dir, 0770, true);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$process = proc_open(
            [PHP_BINARY, '-S', $name, __DIR__ . '/support/fake-provider.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['FAKE_PROVIDER_DIR' => self::$dir]),
        );
        ok(is_resource(self::$process), 'the fake provider started');

        register_shutdown_function(static function (): void {
            if (is_resource(self::$process)) {
                proc_terminate(self::$process);
            }
            array_map(static fn(string $f): bool => @unlink($f), glob(self::$dir . '/*') ?: []);
            @rmdir(self::$dir);
        });

        [$host, $port] = explode(':', $name);
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen($host, (int)$port, $errno, $error, 0.2);
            if ($socket !== false) {
                fclose($socket);
                return self::$base = 'http://' . $name;
            }
            usleep(50000);
        }
        throw new RuntimeException('The fake provider never answered on ' . $name);
    }

    /**
     * @param array<int,array<string,mixed>> $replies
     * @param array<int,array<string,mixed>> $models
     */
    public static function script(array $replies, array $models = []): void
    {
        self::base();
        array_map(static fn(string $f): bool => unlink($f), glob(self::$dir . '/request-*.json') ?: []);
        file_put_contents(self::$dir . '/script.json', (string)json_encode($replies));
        file_put_contents(self::$dir . '/models.json', (string)json_encode(['data' => $models, 'has_more' => false]));
    }

    /** @return array<int,array{path:string,headers:array<string,string>,raw:string,body:array<string,mixed>}> */
    public static function requests(): array
    {
        $files = glob(self::$dir . '/request-*.json') ?: [];
        sort($files);
        return array_map(static function (string $file): array {
            $row = json_decode((string)file_get_contents($file), true);
            $row['body'] = json_decode((string)$row['raw'], true);
            return $row;
        }, $files);
    }
}

/** A provider; pass the same key twice for two instances of one account. */
function acClaude(string $key = ''): AnthropicProvider
{
    return new AnthropicProvider([
        'base_url' => AcWire::base(),
        'api_key' => $key !== '' ? $key : 'k' . bin2hex(random_bytes(6)),
    ]);
}

/** @return array<string,mixed> one model row, shaped as /v1/models sends it in November 2026 */
function acRow(string $id, int $maxTokens = 128000, bool $filter = true): array
{
    return [
        'type' => 'model',
        'id' => $id,
        'display_name' => $id,
        'lifecycle' => 'active',
        'line' => null,
        'max_input_tokens' => 1000000,
        'max_tokens' => $maxTokens,
        'capabilities' => [
            'batch' => ['supported' => true],
            'code_execution' => ['supported' => $filter],
            'server_tools' => [
                'supported' => true,
                'web_search' => ['supported' => true],
                'code_execution' => ['supported' => true],
            ],
            'thinking' => ['supported' => true, 'types' => [
                'adaptive' => ['supported' => true],
                'enabled' => ['supported' => false],
                'disabled' => ['supported' => false],
                'between_tools' => ['supported' => false],
            ]],
        ],
    ];
}

/** @return array<string,mixed> */
function acPage(string $text): array
{
    return ['body' => [
        'id' => 'msg_1',
        'type' => 'message',
        'model' => 'claude-opus-5-5',
        'stop_reason' => 'end_turn',
        'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], ['type' => 'text', 'text' => $text]],
    ]];
}

/** @return array<string,mixed> */
function acBadRequest(string $message): array
{
    return ['status' => 400, 'body' => ['type' => 'error', 'error' => [
        'type' => 'invalid_request_error',
        'message' => $message,
    ], 'request_id' => 'req_1']];
}

function acRequest(string $model = 'claude-opus-5-5', bool $research = false, int $maxTokens = 4000): AiRequest
{
    return new AiRequest($model, 'Write well.', 'Write the page.', 0.7, $maxTokens, $research, $research ? 3 : 0);
}

/* ------------------------------------------------- what a refusal tells you */

test('Claude: a reasoning_extraction refusal says which instruction to remove', static function (): void {
    $read = AnthropicProvider::readMessage([
        'stop_reason' => 'refusal',
        'stop_details' => [
            'type' => 'refusal',
            'category' => 'reasoning_extraction',
            'explanation' => 'This request asks for the model\'s internal reasoning.',
        ],
        'content' => [],
    ]);

    same('', $read['text'], 'no text');
    ok(str_contains($read['problem'], 'category reasoning_extraction'), 'the category is named');
    ok(str_contains($read['problem'], 'Remove that instruction'), 'and the fix is the prompt, not the brief');
    ok(!str_contains($read['problem'], 'Rewording the page brief'), 'rewording the brief is not offered, since it does nothing');
    ok(!str_contains($read['problem'], '..'), 'the explanation\'s own full stop is not doubled');
});

test('Claude: a refusal the fallback could not run names the model Anthropic suggests', static function (): void {
    $read = AnthropicProvider::readMessage([
        'stop_reason' => 'refusal',
        'stop_details' => ['type' => 'refusal', 'category' => 'cyber', 'explanation' => null, 'recommended_model' => 'claude-opus-4-8'],
        'content' => [],
    ]);
    ok(str_contains($read['problem'], 'claude-opus-4-8'), 'the suggested model is named');
    ok(str_contains($read['problem'], 'again later'), 'and trying again later is the advice');
});

test('Claude: a refusal with no category at all is still a refusal', static function (): void {
    $read = AnthropicProvider::readMessage([
        'stop_reason' => 'refusal',
        'stop_details' => ['type' => 'refusal', 'category' => null, 'explanation' => null, 'recommended_model' => null],
        'content' => [],
    ]);
    ok(str_contains($read['problem'], 'stop_reason=refusal)'), 'reported without inventing a category');
    ok(str_contains($read['problem'], 'Rewording'), 'with the general advice');
});

/* ------------------------------------------------------- a retired model */

test('Claude: a 404 naming the model says the model is the problem', static function (): void {
    AcWire::script([['status' => 404, 'body' => ['type' => 'error', 'error' => [
        'type' => 'not_found_error',
        'message' => 'model: claude-sonnet-4-5-20250929',
    ], 'request_id' => 'req_1']]], [acRow('claude-opus-5-5')]);

    $e = raises(static fn(): string => acClaude()->chat(acRequest('claude-sonnet-4-5-20250929')), 'it raises');
    ok(str_contains($e->getMessage(), 'cannot use the model "claude-sonnet-4-5-20250929"'), 'naming the model');
    ok(str_contains($e->getMessage(), 'retired'), 'and the likeliest reason');
});

test('Claude: a 404 about something else keeps the ordinary message', static function (): void {
    AcWire::script([['status' => 404, 'body' => ['type' => 'error', 'error' => [
        'type' => 'not_found_error',
        'message' => 'Not Found',
    ]]]], [acRow('claude-opus-5-5')]);

    $e = raises(static fn(): string => acClaude()->chat(acRequest()), 'it raises');
    ok(str_contains($e->getMessage(), 'HTTP 404'), 'with the status');
    ok(!str_contains($e->getMessage(), 'cannot use the model'), 'and without blaming the model');
});

/* ---------------------------------------------- aliases and dated snapshots */

test('Claude: an alias is read against its dated snapshot in the listing', static function (): void {
    AcWire::script([acPage('# Page')], [acRow('claude-haiku-4-5-20251001', 64000, false), acRow('claude-opus-4-5-20251101', 64000)]);

    $provider = acClaude();
    $payload = new ReflectionMethod($provider, 'payload');

    $body = $payload->invoke($provider, acRequest('claude-haiku-4-5', true, 100000), false);
    same(64000, $body['max_tokens'] ?? null, 'the alias is held to the snapshot\'s output cap');
    same('web_search_20250305', $body['tools'][0]['type'] ?? '', 'and gets the basic search the snapshot says it needs');

    $body = $payload->invoke($provider, acRequest('claude-opus-4', false, 100000), false);
    same(100000, $body['max_tokens'] ?? null, 'a shorter id is never read as a different model\'s snapshot');
});

/* ------------------------------------------- an extra refused once, not twice */

test('Claude: a model that refused the fallback field is not offered it again this process', static function (): void {
    $key = 'k' . bin2hex(random_bytes(6));
    AcWire::script([
        acBadRequest('fallbacks: not supported for this model'),
        acPage('# First'),
        acPage('# Second'),
    ], [acRow('claude-opus-4-8')]);

    same('# First', acClaude($key)->chat(acRequest('claude-opus-4-8')), 'the first page comes back after one retry');
    same('# Second', acClaude($key)->chat(acRequest('claude-opus-4-8')), 'and so does the second');

    $sent = AcWire::requests();
    same(3, count($sent), 'two pages, one refusal between them');
    same(false, isset($sent[2]['body']['fallbacks']), 'the second page is asked without the field from the start');
    same(false, isset($sent[2]['headers']['anthropic-beta']), 'and without the beta');
});

test('Claude: the remembered refusal belongs to that account and that model only', static function (): void {
    $key = 'k' . bin2hex(random_bytes(6));
    AcWire::script([acBadRequest('fallbacks: not supported for this model'), acPage('# A'), acPage('# B'), acPage('# C')],
        [acRow('claude-opus-4-8'), acRow('claude-opus-5-5')]);

    acClaude($key)->chat(acRequest('claude-opus-4-8'));
    acClaude($key)->chat(acRequest('claude-opus-5-5'));
    acClaude()->chat(acRequest('claude-opus-4-8'));

    $sent = AcWire::requests();
    same('default', $sent[2]['body']['fallbacks'] ?? null, 'another model on the same account still asks for it');
    same('default', $sent[3]['body']['fallbacks'] ?? null, 'and so does the same model on another account');
});

test('Claude: an account that refused the filtering search gets the basic one on the next page straight away', static function (): void {
    $key = 'k' . bin2hex(random_bytes(6));
    AcWire::script([
        acBadRequest('web_search_20260318 requires allowed_callers ["direct"] for organizations with zero data retention'),
        acPage('# First'),
        acPage('# Second'),
    ], [acRow('claude-opus-5-5')]);

    acClaude($key)->chat(acRequest('claude-opus-5-5', true));
    acClaude($key)->chat(acRequest('claude-opus-5-5', true));

    $sent = AcWire::requests();
    same(3, count($sent), 'one refusal in all');
    same('web_search_20260318', $sent[0]['body']['tools'][0]['type'] ?? '', 'the filtering tool was tried first');
    same('web_search_20250305', $sent[2]['body']['tools'][0]['type'] ?? '', 'and the second page starts with the basic tool');
    same('default', $sent[2]['body']['fallbacks'] ?? null, 'without losing the fallback, which nobody refused');
});

test('Claude: a resumed turn keeps its tools even when the resume is refused', static function (): void {
    $paused = '{"id":"msg_1","model":"claude-opus-5-5","stop_reason":"pause_turn",'
        . '"content":[{"type":"server_tool_use","id":"srvtoolu_1","name":"web_search","input":{}}]}';
    AcWire::script([
        ['raw' => $paused],
        acBadRequest('web_search tool use with id srvtoolu_1 could not be resumed'),
    ], [acRow('claude-opus-5-5')]);

    $key = 'k' . bin2hex(random_bytes(6));
    raises(static fn(): string => acClaude($key)->chat(acRequest('claude-opus-5-5', true)), 'the refused resume raises');

    $sent = AcWire::requests();
    same(2, count($sent), 'the resume is not reshaped and sent a third time');
    same('web_search_20260318', $sent[1]['body']['tools'][0]['type'] ?? '', 'it went with the tool the paused half used');

    AcWire::script([acPage('# Next')], [acRow('claude-opus-5-5')]);
    acClaude($key)->chat(acRequest('claude-opus-5-5', true));
    same('web_search_20260318', AcWire::requests()[0]['body']['tools'][0]['type'] ?? '',
        'and nothing was learned from it for the next page');
});

/* ---------------------------------------- the wire as it stands, as guards */

test('Claude: the request carries no thinking, effort or sampling field, and reads past a thinking block', static function (): void {
    AcWire::script([acPage('# Page')], [acRow('claude-opus-5-5')]);
    same('# Page', acClaude()->chat(acRequest()), 'the text after an empty thinking block is the page');

    $body = AcWire::requests()[0]['body'];
    foreach (['thinking', 'output_config', 'temperature', 'top_p', 'top_k', 'tool_choice', 'speed', 'stream'] as $field) {
        same(false, array_key_exists($field, $body), $field . ' is left to the model\'s default');
    }
    same('user', $body['messages'][array_key_last($body['messages'])]['role'] ?? '', 'and the last turn is the user\'s, never a prefill');
});

test('Claude: a batch line that succeeded with a refusal is an errored page, with the advice', static function (): void {
    $result = new ReflectionMethod(\CourseForge\Ai\Batch\Driver\AnthropicInlineBatch::class, 'result');
    $item = $result->invoke(null, 'p-1', ['custom_id' => 'p-1', 'result' => ['type' => 'succeeded', 'message' => [
        'stop_reason' => 'refusal',
        'stop_details' => ['type' => 'refusal', 'category' => 'reasoning_extraction', 'explanation' => null],
        'content' => [],
    ]]]);

    same(false, $item->succeeded(), 'not a page');
    ok(str_contains($item->errorMessage(), 'Remove that instruction'), 'and the queued path gives the same advice as the live one');
});
