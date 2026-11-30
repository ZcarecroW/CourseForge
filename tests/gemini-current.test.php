<?php
declare(strict_types=1);

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\Driver\GeminiLroBatch;
use CourseForge\Ai\Provider\GeminiProvider;
use CourseForge\Support\HttpResult;

/**
 * The Gemini adapter against the API as Google documented it on 2026-11-30.
 *
 * Three things changed underneath it since it was written. Gemini 4 caps a
 * single request and continues a longer generation over several - "long
 * decode", signalled by finishReason CONTINUATION and a continuation token -
 * which a raw REST client has to follow itself. Gemini 4 Neon and Hydrogen
 * joined the batch queue. And a finished batch has been seen to come back with
 * its answers missing, which must not be read as "no answers".
 *
 * The live path is driven over a real socket against
 * tests/support/fake-provider.php, because GeminiProvider and GeminiLroBatch
 * are final and talk to Support\Http directly. The harness is this file's own
 * rather than provider-wire's FakeWire: the files are loaded in name order, so
 * that class does not exist yet when this one runs, and not at all under a
 * "gemini" filter.
 */
final class GeminiWire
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
        ok($probe !== false, 'a free port for the fake Gemini');
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);

        self::$dir = sys_get_temp_dir() . '/cf-gemini-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir(self::$dir, 0770, true);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$process = proc_open(
            [PHP_BINARY, '-S', $name, __DIR__ . '/support/fake-provider.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['FAKE_PROVIDER_DIR' => self::$dir]),
        );
        ok(is_resource(self::$process), 'the fake Gemini started');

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
        throw new RuntimeException('The fake Gemini never answered on ' . $name);
    }

    /** @param array<int,array<string,mixed>> $replies */
    public static function script(array $replies): void
    {
        self::base();
        array_map(static fn(string $f): bool => unlink($f), glob(self::$dir . '/request-*.json') ?: []);
        file_put_contents(self::$dir . '/script.json', (string)json_encode($replies));
    }

    /** @return array<int,array{path:string,headers:array<string,string>,raw:string,body:mixed}> */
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

function wireGemini(): GeminiProvider
{
    return new GeminiProvider(['base_url' => GeminiWire::base(), 'api_key' => 'AQ.test-' . bin2hex(random_bytes(6))]);
}

/** @return array<string,mixed> one GenerateContentResponse hop */
function geminiHop(string $text, string $finish, string $token = '', bool $thought = false): array
{
    $candidate = [
        'content' => ['role' => 'model', 'parts' => [$thought ? ['text' => $text, 'thought' => true] : ['text' => $text]]],
        'finishReason' => $finish,
    ];
    if ($token !== '') {
        $candidate['continuationToken'] = $token;
    }
    return ['body' => [
        'candidates' => [$candidate],
        'usageMetadata' => ['promptTokenCount' => 142, 'thoughtsTokenCount' => 10, 'totalTokenCount' => 160],
        'modelVersion' => 'gemini-4-carbon',
    ]];
}

function longPage(): AiRequest
{
    return new AiRequest('gemini-4-carbon', 'Write well.', 'Write the page.', 0.7, 131072, false, 0, ['the course map']);
}

/* ------------------------------------------------------------- long decode */

test('Gemini: a long-decode answer is followed hop by hop and joined without losing a space', static function (): void {
    GeminiWire::script([
        geminiHop('The first half ends here and ', 'CONTINUATION', 'TOKEN-1'),
        geminiHop('the second half finishes it.', 'STOP'),
    ]);

    same('The first half ends here and the second half finishes it.', wireGemini()->chat(longPage()),
        'both hops make one page');

    $sent = GeminiWire::requests();
    same(2, count($sent), 'two requests, one per hop');
    same('/v1beta/models/gemini-4-carbon:generateContent', $sent[1]['path'], 'the same endpoint both times');
    same('TOKEN-1', $sent[1]['body']['continuationToken'] ?? null, 'the second carries the token, top level');
    same(false, isset($sent[0]['body']['continuationToken']), 'the first carries none');

    $first = $sent[0]['body'];
    $second = $sent[1]['body'];
    unset($second['continuationToken']);
    same($first, $second, 'and is otherwise byte for byte the request that started it - no partial text appended');
    same(131072, $first['generationConfig']['maxOutputTokens'] ?? null, 'with the same total budget');
    same(false, isset($sent[1]['headers']['authorization']), 'and never an Authorization header');
});

test('Gemini: a hop spent entirely on thinking is progress, not an empty page', static function (): void {
    GeminiWire::script([
        ['body' => ['candidates' => [[
            'content' => ['role' => 'model', 'parts' => [['text' => '']]],
            'finishReason' => 'CONTINUATION',
            'continuationToken' => 'CiQ4ZmQ3',
        ]], 'usageMetadata' => ['promptTokenCount' => 142, 'candidatesTokenCount' => 0, 'thoughtsTokenCount' => 32768]]],
        geminiHop('A private thought.', 'STOP', '', true),
    ]);
    // The second hop's only part is a thought, so this page has no text and
    // must fail - but as an empty page, after both hops, not at the first.
    $e = raises(static fn() => wireGemini()->chat(longPage()), 'a page with no answer text');
    ok(str_contains($e->getMessage(), 'no text'), 'it is refused as empty: ' . $e->getMessage());
    same(2, count(GeminiWire::requests()), 'only after the thinking hop was continued');

    GeminiWire::script([
        ['body' => ['candidates' => [[
            'content' => ['role' => 'model', 'parts' => [['text' => '']]],
            'finishReason' => 'CONTINUATION',
            'continuationToken' => 'CiQ4ZmQ3',
        ]]]],
        geminiHop('The answer.', 'STOP'),
    ]);
    same('The answer.', wireGemini()->chat(longPage()), 'and the answer from the next hop is the page');
});

test('Gemini: a long decode that ends at MAX_TOKENS is still a page cut off', static function (): void {
    GeminiWire::script([
        geminiHop('Plenty of text, ', 'CONTINUATION', 'TOKEN-1'),
        geminiHop('and then it stops mid', 'MAX_TOKENS', 'TOKEN-2'),
    ]);
    $e = raises(static fn() => wireGemini()->chat(longPage()), 'a truncated long page');
    ok(str_contains($e->getMessage(), 'MAX_TOKENS'), 'it names the reason: ' . $e->getMessage());
    same(2, count(GeminiWire::requests()), 'and a MAX_TOKENS token is not followed - that is a decision about money');
});

test('Gemini: CONTINUATION without a token, and on the queue, is refused with a way out', static function (): void {
    $why = GeminiProvider::rejection([
        'candidates' => [['content' => ['parts' => [['text' => 'Half a page']]], 'finishReason' => 'CONTINUATION']],
    ]);
    ok(str_contains($why, 'CONTINUATION'), 'it names the reason');
    ok(str_contains($why, '32,768'), 'and the per-request cap that keeps a queued page in one request');
});

/* --------------------------------------------------------- reading failures */

test('Gemini: the last hop may be short when earlier hops carried the text', static function (): void {
    $last = ['candidates' => [['content' => ['parts' => [['text' => '']]], 'finishReason' => 'STOP']]];
    same('', GeminiProvider::rejection($last, 'Everything was said earlier.'), 'prior text counts');
    ok(GeminiProvider::rejection($last) !== '', 'without it, an empty STOP is still refused');
});

test('Gemini: Google\'s own finishMessage is passed on, and LANGUAGE is explained', static function (): void {
    $odd = GeminiProvider::rejection(['candidates' => [[
        'content' => ['parts' => [['text' => 'x']]],
        'finishReason' => 'MALFORMED_RESPONSE',
        'finishMessage' => 'The response could not be parsed.',
    ]]]);
    ok(str_contains($odd, 'The response could not be parsed.'), 'finishMessage is quoted: ' . $odd);

    $language = GeminiProvider::rejection(['candidates' => [['finishReason' => 'LANGUAGE']]]);
    ok(str_contains($language, 'language'), 'LANGUAGE says what it means');

    $capped = GeminiProvider::rejection(['candidates' => [['content' => ['parts' => [['text' => 'cut']]], 'finishReason' => 'MAX_TOKENS']]]);
    ok(str_contains($capped, '32,768'), 'MAX_TOKENS no longer promises 65,536 to Carbon and Argon');
});

test('Gemini: a failure shows Google\'s envelope, and never the body of whatever else answered', static function (): void {
    $key = 'AIzaSyTESTKEY1234567890';
    $envelope = new HttpResult(400, '', ['error' => [
        'code' => 400,
        'message' => 'API key not valid. Please pass a valid API key.',
        'status' => 'INVALID_ARGUMENT',
        'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => 'API_KEY_INVALID']],
    ], 'echo' => 'https://x/v1beta/models?key=' . $key], '', 0);
    $said = GeminiProvider::describeFailure($envelope, 'the completion', 'https://x/v1beta/models?key=' . $key, $key);
    ok(str_contains($said, 'INVALID_ARGUMENT') && str_contains($said, 'API_KEY_INVALID'), 'status and reason: ' . $said);
    ok(str_contains($said, 'word for word') && str_contains($said, 'google.rpc.ErrorInfo'), 'the envelope itself');
    ok(!str_contains($said, $key), 'the key is removed everywhere');
    ok(!str_contains($said, '"echo"'), 'and only the error object is quoted, not its neighbours');

    $html = new HttpResult(404, '<html><body>internal admin console, secret=hunter2</body></html>', null, '', 0);
    $said = GeminiProvider::describeFailure($html, 'the completion', 'http://10.0.0.5/v1beta/x', 'k');
    ok(!str_contains($said, 'hunter2') && !str_contains($said, 'admin console'), 'a page from elsewhere is not quoted: ' . $said);
    ok(str_contains($said, 'HTML page'), 'it is described instead');
});

test('Gemini: a wrong address answered over the wire is described, not quoted', static function (): void {
    GeminiWire::script([['status' => 404, 'raw' => '<!doctype html><title>Router admin</title>password=letmein']]);
    $e = raises(static fn() => wireGemini()->chat(longPage()), 'a 404 from a non-Google host');
    ok(!str_contains($e->getMessage(), 'letmein'), 'the body stays on the server: ' . $e->getMessage());
});

/* ------------------------------------------------------------------- models */

test('Gemini: the queue knows Neon and Hydrogen, and no speech model sneaks in by prefix', static function (): void {
    $models = (new GeminiProvider(['api_key' => 'k']))->batchModels();
    ok(in_array('gemini-4-neon', $models, true), 'Gemini 4 Neon');
    ok(in_array('gemini-4-hydrogen', $models, true), 'Gemini 4 Hydrogen');

    $accepts = new ReflectionMethod(GeminiProvider::class, 'batchAccepts');
    same(true, $accepts->invoke(null, 'gemini-3.5-flash-lite'), 'a listed family');
    same(true, $accepts->invoke(null, 'gemini-3.1-pro-preview-customtools'), 'a variant of one');
    foreach (['gemini-3.8-flash-tts', 'gemini-3.8-flash-lite-tts', 'gemini-3.8-live', 'gemini-3.1-flash-image', 'gemini-3.5-transcribe'] as $id) {
        same(false, $accepts->invoke(null, $id), $id . ' cannot write a page');
    }
});

test('Gemini: the search note says what store: false cannot cover', static function (): void {
    $note = (new GeminiProvider(['api_key' => 'k']))->searchNote();
    ok(str_contains($note, '30 days'), 'grounded prompts are kept 30 days regardless');
    ok(str_contains($note, '$14 per 1,000'), 'and the price is still there');
});

/* -------------------------------------------------------------------- batch */

function geminiBatch(): GeminiLroBatch
{
    return new GeminiLroBatch(GeminiWire::base() . '/v1beta', 'k', 20 * 1048576, 30, 30);
}

test('Gemini batch: a finished job with answers counted and none delivered is asked again, not written off', static function (): void {
    GeminiWire::script([['body' => [
        'name' => 'batches/123',
        'done' => true,
        'metadata' => ['state' => 'BATCH_STATE_SUCCEEDED', 'batchStats' => ['requestCount' => '3', 'successfulRequestCount' => '3']],
    ]]]);
    $e = raises(static fn() => iterator_to_array(geminiBatch()->fetch(new BatchHandle('batches/123'))), 'answers missing');
    ok(str_contains($e->getMessage(), '3 answered'), 'it says what Google counted: ' . $e->getMessage());

    // A job that answered nothing is an empty set, as before.
    GeminiWire::script([['body' => [
        'name' => 'batches/124',
        'done' => true,
        'metadata' => ['state' => 'JOB_STATE_CANCELLED', 'batchStats' => ['requestCount' => '3', 'pendingRequestCount' => '3']],
    ]]]);
    same([], iterator_to_array(geminiBatch()->fetch(new BatchHandle('batches/124'))), 'a cancelled job with nothing done');
});

test('Gemini batch: answers in the batch resource\'s own output are read too', static function (): void {
    GeminiWire::script([['body' => [
        'name' => 'batches/125',
        'done' => true,
        'metadata' => [
            'state' => 'BATCH_STATE_SUCCEEDED',
            'batchStats' => ['requestCount' => '1', 'successfulRequestCount' => '1'],
            'output' => ['inlinedResponses' => ['inlinedResponses' => [[
                'metadata' => ['key' => 'page-1'],
                'response' => geminiHop('The page.', 'STOP')['body'],
            ]]]],
        ],
    ]]]);
    $results = iterator_to_array(geminiBatch()->fetch(new BatchHandle('batches/125')));
    ok(isset($results['page-1']), 'the answer is found by its key');
    same(BatchItemResult::SUCCEEDED, $results['page-1']->status, 'and read as a success');
    same('The page.', $results['page-1']->text, 'with its text');
});

test('Gemini batch: a queued line that asks to be continued is a failed page that says why', static function (): void {
    GeminiWire::script([['body' => [
        'name' => 'batches/126',
        'done' => true,
        'metadata' => ['state' => 'BATCH_STATE_SUCCEEDED', 'batchStats' => ['requestCount' => '1', 'successfulRequestCount' => '1']],
        'response' => ['inlinedResponses' => ['inlinedResponses' => [[
            'metadata' => ['key' => 'page-2'],
            'response' => geminiHop('Half of it', 'CONTINUATION', 'TOKEN')['body'],
        ]]]],
    ]]]);
    $results = iterator_to_array(geminiBatch()->fetch(new BatchHandle('batches/126')));
    same(BatchItemResult::ERRORED, $results['page-2']->status, 'not stored as a page');
    same('CONTINUATION', $results['page-2']->error['type'] ?? null, 'and typed by the reason');
});
