<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use CourseForge\Domain\McpClients;
use CourseForge\Mcp\Server;
use CourseForge\Security\Users;

/**
 * The MCP endpoint as the specification stood on 30 November 2026, on the wire.
 *
 * Server::handle() answers the socket and stops the process, which is why the
 * other MCP tests reach its private decisions by reflection. That proves each
 * decision and nothing about how they are put together - the order of the
 * checks, which status goes with which error, whether a header that is
 * required is actually required - and those are exactly the things revision
 * 2026-07-28 changed. So this file starts the real endpoint under PHP's own
 * web server, against the same scratch database the runner made, and speaks to
 * it over a socket the way a client would: once as a legacy client with an
 * `initialize`, once as a modern one with the per-request envelope.
 *
 * What is pinned here, with the page of the specification each comes from:
 *
 *   - versioning: https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning
 *   - the envelope and error codes: .../2026-07-28/basic/index
 *   - status codes and the required headers: .../2026-07-28/basic/transports/streamable-http
 *   - discovery and caching: .../2026-07-28/server/discover, .../server/utilities/caching
 *   - MRTR and elicitation modes: .../2026-07-28/basic/patterns/mrtr, .../client/elicitation
 *   - unknown tools as protocol errors: .../2026-07-28/server/tools#error-handling
 */
final class McpWire
{
    private static ?string $base = null;
    /** @var resource|null */
    private static $process = null;
    private static string $token = '';

    /** The address of the running endpoint, started on first use. */
    public static function base(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        ok($probe !== false, 'a free port for the endpoint');
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);

        // The child writes to the same database as this process: that is how
        // the token minted below is one it recognises.
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$process = proc_open(
            [PHP_BINARY, '-S', $name, '-t', CF_ROOT],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            CF_ROOT,
            array_merge(getenv(), ['COURSEFORGE_DATA_DIR' => CF_DATA]),
        );
        ok(is_resource(self::$process), 'the endpoint started');

        register_shutdown_function(static function (): void {
            if (is_resource(self::$process)) {
                proc_terminate(self::$process);
            }
        });

        [$host, $port] = explode(':', $name);
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen($host, (int)$port, $errno, $error, 0.2);
            if ($socket !== false) {
                fclose($socket);
                return self::$base = $name;
            }
            usleep(50000);
        }
        throw new RuntimeException('The endpoint never answered on ' . $name);
    }

    /** A working token for an administrator, minted once. */
    public static function token(): string
    {
        if (self::$token === '') {
            Users::create('wire-ada', 'a-long-enough-password', 'admin', 'Ada');
            self::$token = McpClients::create('wire-ada', 'wire test')['token'];
        }
        return self::$token;
    }

    /**
     * One HTTP request, written by hand.
     *
     * A raw socket rather than file_get_contents(), because reading the status
     * and headers back through the stream wrapper needs a variable PHP 8.5
     * deprecated and a function PHP 8.1 does not have. HTTP/1.0 with no
     * keep-alive keeps the answer unchunked and the socket closing after it.
     *
     * @param array<string,string> $headers
     * @return array{status:int,headers:array<string,string>,body:string,json:mixed}
     */
    public static function send(string $verb, string $body, array $headers): array
    {
        $socket = stream_socket_client('tcp://' . self::base(), $errno, $error, 10);
        ok($socket !== false, 'connected to the endpoint');
        stream_set_timeout($socket, 60);

        $lines = [$verb . ' /api/mcp.php HTTP/1.0', 'Host: ' . self::base(), 'Connection: close'];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $lines[] = 'Content-Length: ' . strlen($body);
        fwrite($socket, implode("\r\n", $lines) . "\r\n\r\n" . $body);

        $raw = (string)stream_get_contents($socket);
        fclose($socket);

        [$head, $payload] = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');
        $headLines = explode("\r\n", $head);
        preg_match('/^HTTP\/\d\.\d (\d{3})/', (string)array_shift($headLines), $m);
        $out = [];
        foreach ($headLines as $line) {
            [$k, $v] = array_pad(explode(':', $line, 2), 2, '');
            $out[strtolower(trim($k))] = trim($v);
        }

        return [
            'status' => (int)($m[1] ?? 0),
            'headers' => $out,
            'body' => $payload,
            'json' => json_decode($payload, true),
        ];
    }

    /**
     * A request as a client on a legacy revision sends it: no envelope.
     *
     * @param array<string,mixed> $params
     * @param array<string,string> $headers
     */
    public static function legacy(string $method, array $params = [], array $headers = [], int|string|null $id = 1): array
    {
        $message = ['jsonrpc' => '2.0', 'method' => $method];
        if ($id !== null) {
            $message['id'] = $id;
        }
        if ($params !== []) {
            $message['params'] = $params;
        }
        return self::send('POST', (string)json_encode($message), $headers + self::baseHeaders());
    }

    /**
     * A request as a 2026-07-28 client sends it: the `_meta` envelope and the
     * three mirrored headers. `$override` replaces or (with null) removes any
     * of the headers, and `$capabilities` is what the client says it can do.
     *
     * @param array<string,mixed> $params
     * @param array<string,mixed> $capabilities
     * @param array<string,string|null> $override
     */
    public static function modern(
        string $method,
        array $params = [],
        array $capabilities = [],
        array $override = [],
        ?array $meta = null,
    ): array {
        $params['_meta'] = $meta ?? [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientInfo' => ['name' => 'wire-test', 'version' => '1.0.0'],
            'io.modelcontextprotocol/clientCapabilities' => $capabilities === [] ? new stdClass() : $capabilities,
        ];

        $headers = ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method];
        if (in_array($method, ['tools/call', 'prompts/get', 'resources/read'], true)) {
            $headers['Mcp-Name'] = (string)($params['name'] ?? $params['uri'] ?? '');
        }
        foreach ($override as $name => $value) {
            unset($headers[$name]);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }

        $message = ['jsonrpc' => '2.0', 'id' => random_int(1, PHP_INT_MAX), 'method' => $method, 'params' => $params];
        return self::send('POST', (string)json_encode($message), $headers + self::baseHeaders());
    }

    /** @return array<string,string> */
    private static function baseHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . self::token(),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ];
    }

    /** The structured result of a successful modern tools/call. @return array<string,mixed> */
    public static function call(string $tool, array $arguments, array $capabilities = []): array
    {
        $reply = self::modern('tools/call', ['name' => $tool, 'arguments' => $arguments], $capabilities);
        same(200, $reply['status'], $tool . ' answered');
        return (array)($reply['json']['result'] ?? []);
    }
}

/* ---------------------------------------------------------------- legacy era */

test('a legacy client gets its handshake, in its own revision, with no session', static function (): void {
    $reply = McpWire::legacy('initialize', [
        'protocolVersion' => '2025-11-25',
        'capabilities' => new stdClass(),
        'clientInfo' => ['name' => 'old-client', 'version' => '1'],
    ]);
    same(200, $reply['status'], 'initialize answers 200');
    $result = $reply['json']['result'] ?? [];
    same('2025-11-25', $result['protocolVersion'] ?? null, 'the revision it asked for, because it is one we speak');
    same('courseforge', $result['serverInfo']['name'] ?? null, 'serverInfo where the legacy revisions put it');
    ok(!isset($result['resultType']), 'and no resultType, which a legacy client has never heard of');
    ok(!isset($reply['headers']['mcp-session-id']), 'no Mcp-Session-Id is minted');

    $newer = McpWire::legacy('initialize', ['protocolVersion' => '2026-07-28', 'capabilities' => new stdClass()]);
    same(
        '2025-11-25',
        $newer['json']['result']['protocolVersion'] ?? null,
        'an initialize asking for the stateless revision is offered the newest handshake revision instead'
    );
});

test('a legacy notification is accepted with an empty 202', static function (): void {
    $reply = McpWire::legacy('notifications/initialized', [], [], null);
    same(202, $reply['status'], 'notifications/initialized is 202');
    same('', $reply['body'], 'with no body at all');

    $quiet = McpWire::legacy('tools/list', [], [], null);
    same(202, $quiet['status'], 'and so is anything else sent without an id: JSON-RPC calls that a notification');
});

test('a legacy tools/list is served without any of the modern fields', static function (): void {
    $reply = McpWire::legacy('tools/list', [], ['MCP-Protocol-Version' => '2025-11-25']);
    same(200, $reply['status'], 'tools/list answers 200');
    $result = $reply['json']['result'] ?? [];
    ok(count($result['tools'] ?? []) > 10, 'with the tools');
    ok(!isset($result['resultType']) && !isset($result['ttlMs']) && !isset($result['_meta']), 'and nothing modern');

    $bare = McpWire::legacy('tools/list');
    same(200, $bare['status'], 'a request with no version anywhere is read as 2025-03-26 and served');
});

test('a legacy unknown method is a 200 carrying -32601, never a 404', static function (): void {
    $reply = McpWire::legacy('nonsense/method', [], ['MCP-Protocol-Version' => '2025-06-18']);
    same(200, $reply['status'], 'a legacy client reads a 4xx as a dead server');
    same(-32601, $reply['json']['error']['code'] ?? null, 'so the error travels inside a 200');
});

/* ---------------------------------------------------------------- modern era */

test('server/discover names the versions, the capabilities and the server', static function (): void {
    $reply = McpWire::modern('server/discover');
    same(200, $reply['status'], 'server/discover answers 200');
    $result = $reply['json']['result'] ?? [];
    same('complete', $result['resultType'] ?? null, 'with resultType');
    same('2026-07-28', $result['supportedVersions'][0] ?? null, 'the stateless revision first');
    ok(in_array('2025-11-25', $result['supportedVersions'] ?? [], true), 'and the handshake revisions after it');
    ok(isset($result['capabilities']['tools']), 'tools are a capability');
    same('courseforge', $result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? null, 'serverInfo in _meta');
    ok(is_int($result['ttlMs'] ?? null) && $result['ttlMs'] >= 0, 'a cacheable result carries ttlMs');
    same('private', $result['cacheScope'] ?? null, 'and a private scope, because it varies by account');
});

test('every modern result says it is complete and who answered it', static function (): void {
    $list = McpWire::modern('tools/list');
    $result = $list['json']['result'] ?? [];
    same('complete', $result['resultType'] ?? null, 'tools/list has a resultType');
    same('private', $result['cacheScope'] ?? null, 'and caching hints');
    same('courseforge', $result['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? null, 'and serverInfo');

    $prompts = McpWire::modern('prompts/list');
    ok(isset($prompts['json']['result']['ttlMs']), 'prompts/list is cacheable too');

    $call = McpWire::call('whoami', []);
    same('complete', $call['resultType'] ?? null, 'a tool result is a result like any other');
    same(false, $call['isError'] ?? null, 'whoami succeeds');
    ok(
        is_array($call['structuredContent'] ?? null) && !array_is_list($call['structuredContent']),
        'and its structured copy is an object'
    );
    same('courseforge', $call['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? null, 'named in _meta');
});

test('a modern request without its envelope is refused, and says which part is missing', static function (): void {
    $noVersionHeader = McpWire::modern('tools/list', [], [], ['MCP-Protocol-Version' => null]);
    same(400, $noVersionHeader['status'], 'no MCP-Protocol-Version header is a 400');
    same(-32020, $noVersionHeader['json']['error']['code'] ?? null, 'a HeaderMismatch');

    $disagree = McpWire::modern('tools/list', [], [], ['MCP-Protocol-Version' => '2025-11-25']);
    same(400, $disagree['status'], 'a header that disagrees with _meta is a 400');
    same(-32020, $disagree['json']['error']['code'] ?? null, 'and a HeaderMismatch');

    $noMethod = McpWire::modern('tools/list', [], [], ['Mcp-Method' => null]);
    same(-32020, $noMethod['json']['error']['code'] ?? null, 'Mcp-Method is required');

    $wrongMethod = McpWire::modern('tools/list', [], [], ['Mcp-Method' => 'tools/call']);
    same(-32020, $wrongMethod['json']['error']['code'] ?? null, 'and has to name the method in the body');

    $noName = McpWire::modern('tools/call', ['name' => 'whoami', 'arguments' => []], [], ['Mcp-Name' => null]);
    same(400, $noName['status'], 'a named call without Mcp-Name is a 400');
    same(-32020, $noName['json']['error']['code'] ?? null, 'and a HeaderMismatch');

    $wrongName = McpWire::modern('tools/call', ['name' => 'whoami', 'arguments' => []], [], ['Mcp-Name' => 'list_courses']);
    same(-32020, $wrongName['json']['error']['code'] ?? null, 'Mcp-Name has to name the tool in the body');

    $noCapabilities = McpWire::modern('tools/list', [], [], [], [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
    ]);
    same(400, $noCapabilities['status'], 'a _meta without clientCapabilities is a 400');
    same(-32602, $noCapabilities['json']['error']['code'] ?? null, 'and Invalid params, as the envelope rules say');
    ok(
        str_contains((string)($noCapabilities['json']['error']['message'] ?? ''), 'clientCapabilities'),
        'naming the field that is missing'
    );

    $discoverBare = McpWire::send('POST', '{"jsonrpc":"2.0","id":9,"method":"server/discover"}', [
        'Authorization' => 'Bearer ' . McpWire::token(),
        'Content-Type' => 'application/json',
    ]);
    same(400, $discoverBare['status'], 'server/discover exists only in the modern revision, so it needs the envelope');
    same(-32602, $discoverBare['json']['error']['code'] ?? null, 'and is refused as malformed without one');
});

test('a version this server does not speak is refused with the ones it does', static function (): void {
    $reply = McpWire::modern('tools/list', [], [], ['MCP-Protocol-Version' => '2099-01-01'], [
        'io.modelcontextprotocol/protocolVersion' => '2099-01-01',
        'io.modelcontextprotocol/clientCapabilities' => new stdClass(),
    ]);
    same(400, $reply['status'], 'an unsupported version is a 400');
    same(-32022, $reply['json']['error']['code'] ?? null, 'UnsupportedProtocolVersion');
    same('2099-01-01', $reply['json']['error']['data']['requested'] ?? null, 'saying what was asked for');
    ok(in_array('2026-07-28', $reply['json']['error']['data']['supported'] ?? [], true), 'and what would have worked');
});

test('a modern unknown method is a 404 that still carries -32601', static function (): void {
    $reply = McpWire::modern('nonsense/method');
    same(404, $reply['status'], 'the transport requires a 404');
    same(-32601, $reply['json']['error']['code'] ?? null, 'and the JSON-RPC body is what marks it as a modern server');
});

test('an unknown tool is a protocol error, not a tool that failed', static function (): void {
    $reply = McpWire::modern('tools/call', ['name' => 'no_such_tool', 'arguments' => []]);
    same(200, $reply['status'], 'answered');
    same(-32602, $reply['json']['error']['code'] ?? null, 'as -32602, which is what every revision lists it under');
    ok(
        str_contains((string)($reply['json']['error']['message'] ?? ''), 'no tool called "no_such_tool"'),
        'in the words a model can act on'
    );
    ok(!isset($reply['json']['result']), 'and not as an isError result');

    $legacy = McpWire::legacy('tools/call', ['name' => 'no_such_tool', 'arguments' => []]);
    same(-32602, $legacy['json']['error']['code'] ?? null, 'the same in the legacy era');
});

/* ------------------------------------------------------------ the transport */

test('the transport refuses what it does not speak, in the shapes it promises', static function (): void {
    $get = McpWire::send('GET', '', ['Authorization' => 'Bearer ' . McpWire::token()]);
    same(405, $get['status'], 'GET is 405 - there is no stream to open');
    $delete = McpWire::send('DELETE', '', ['Authorization' => 'Bearer ' . McpWire::token()]);
    same(405, $delete['status'], 'DELETE is 405 - there is no session to end');

    $anonymous = McpWire::send('POST', '{"jsonrpc":"2.0","id":1,"method":"tools/list"}', ['Content-Type' => 'application/json']);
    same(401, $anonymous['status'], 'no token is a 401');
    ok(str_starts_with($anonymous['headers']['www-authenticate'] ?? '', 'Bearer'), 'with a Bearer challenge');

    $foreign = McpWire::legacy('tools/list', [], ['Origin' => 'https://evil.example']);
    same(403, $foreign['status'], 'a browser on another origin is a 403');
    same('2.0', $foreign['json']['jsonrpc'] ?? null, 'whose body is a JSON-RPC error');
    ok(!array_key_exists('id', (array)$foreign['json']), 'with no id, as the transport allows');

    $batch = McpWire::send('POST', '[{"jsonrpc":"2.0","id":1,"method":"tools/list"}]', [
        'Authorization' => 'Bearer ' . McpWire::token(),
        'Content-Type' => 'application/json',
    ]);
    same(400, $batch['status'], 'a batch is a 400');
    same(-32600, $batch['json']['error']['code'] ?? null, 'and Invalid Request - batching left the protocol in 2025-06-18');

    $nullId = McpWire::send('POST', '{"jsonrpc":"2.0","id":null,"method":"tools/list"}', [
        'Authorization' => 'Bearer ' . McpWire::token(),
        'Content-Type' => 'application/json',
    ]);
    same(400, $nullId['status'], 'a request id of null is a 400');
    same(-32600, $nullId['json']['error']['code'] ?? null, 'because MCP requests may not use one');

    $noMethod = McpWire::send('POST', '{"jsonrpc":"2.0","id":3}', [
        'Authorization' => 'Bearer ' . McpWire::token(),
        'Content-Type' => 'application/json',
    ]);
    same(-32600, $noMethod['json']['error']['code'] ?? null, 'and so is a request that names no method');
});

/* ------------------------------------------------------------- elicitation */

test('a paused call asks only a client that can show a form, and the retry carries the answer', static function (): void {
    $course = McpWire::call('create_course', ['name' => 'Wire course', 'topic' => 'Testing an endpoint end to end']);
    $courseId = (int)($course['structuredContent']['course_id'] ?? 0);
    ok($courseId > 0, 'a course to work on');

    $outline = "# Wire\n\n1. One\n   About one.\n   1. Page A\n      About A.\n   2. Page B\n      About B.\n";
    McpWire::call('apply_structure', ['course_id' => $courseId, 'structure' => $outline]);
    $pages = McpWire::call('list_pages', ['course_id' => $courseId])['structuredContent']['pages'] ?? [];
    same(2, count($pages), 'two pages');
    $written = McpWire::call('write_page', [
        'course_id' => $courseId,
        'page_id' => (int)$pages[0]['page_id'],
        'content' => "Page A has text now, and losing it would matter.\n",
    ]);
    same(false, $written['isError'] ?? null, 'page A has text');

    $smaller = "# Wire\n\n1. One\n   About one.\n   1. Page B\n      About B.\n";
    $args = ['course_id' => $courseId, 'structure' => $smaller];

    // A client that can open a link but cannot show a form must not be sent
    // a form. It gets the refusal naming the argument, as a legacy one does.
    $urlOnly = McpWire::call('apply_structure', $args, ['elicitation' => ['url' => new stdClass()]]);
    same(true, $urlOnly['isError'] ?? null, 'a URL-only client is refused, not asked');
    ok(str_contains((string)($urlOnly['content'][0]['text'] ?? ''), 'confirm_removals'), 'and told which flag to set');

    $legacy = McpWire::legacy('tools/call', ['name' => 'apply_structure', 'arguments' => $args]);
    same(true, $legacy['json']['result']['isError'] ?? null, 'a legacy client is refused the same way');
    ok(!isset($legacy['json']['result']['resultType']), 'and never sees input_required');

    // `{}` is the old spelling of form-only, and is the one most clients send.
    $paused = McpWire::call('apply_structure', $args, ['elicitation' => new stdClass()]);
    same('input_required', $paused['resultType'] ?? null, 'a form-capable client is asked');
    $request = $paused['inputRequests']['apply_structure_removals'] ?? [];
    same('elicitation/create', $request['method'] ?? null, 'with an elicitation request');
    same('form', $request['params']['mode'] ?? null, 'in form mode');
    ok(is_string($paused['requestState'] ?? null) && $paused['requestState'] !== '', 'and a continuation');
    ok(!isset($paused['content']) && !isset($paused['ttlMs']), 'and nothing a finished result would carry');

    $retry = McpWire::modern('tools/call', [
        'name' => 'apply_structure',
        'arguments' => $args,
        'inputResponses' => ['apply_structure_removals' => ['action' => 'accept', 'content' => ['confirm' => true]]],
        'requestState' => $paused['requestState'],
    ], ['elicitation' => ['form' => new stdClass()]]);
    $done = $retry['json']['result'] ?? [];
    same('complete', $done['resultType'] ?? null, 'the retry with the answer completes');
    same(false, $done['isError'] ?? null, 'without error');
    same(true, $done['structuredContent']['applied'] ?? null, 'and the outline was applied');

    $replay = McpWire::modern('tools/call', [
        'name' => 'apply_structure',
        'arguments' => $args,
        'inputResponses' => ['apply_structure_removals' => ['action' => 'accept', 'content' => ['confirm' => true]]],
        'requestState' => $paused['requestState'],
    ], ['elicitation' => new stdClass()]);
    same(true, $replay['json']['result']['isError'] ?? null, 'the same continuation does not work twice');
});

/* ------------------------------------------------- decisions, by reflection */

/** One of Server's private decisions, reached by name. @return mixed */
function wireDecision(string $method, mixed ...$args): mixed
{
    return (new ReflectionMethod(Server::class, $method))->invoke(null, ...$args);
}

test('which elicitation declarations mean a form may be shown', static function (): void {
    $caps = static fn(mixed $elicitation): array => [
        'io.modelcontextprotocol/clientCapabilities' => $elicitation === '__absent__' ? [] : ['elicitation' => $elicitation],
    ];
    same(true, wireDecision('declaresElicitation', $caps([])), '{} is form only, for backwards compatibility');
    same(true, wireDecision('declaresElicitation', $caps(['form' => []])), '{form} is form');
    same(true, wireDecision('declaresElicitation', $caps(['form' => [], 'url' => []])), '{form, url} includes form');
    same(false, wireDecision('declaresElicitation', $caps(['url' => []])), '{url} alone is not form');
    same(false, wireDecision('declaresElicitation', $caps('__absent__')), 'no declaration is no');
    same(false, wireDecision('declaresElicitation', $caps(true)), 'and neither is something that is not an object');
    same(false, wireDecision('declaresElicitation', []), 'nor a request with no capabilities at all');
});

test('structured content is only ever an object', static function (): void {
    $object = wireDecision('toolResult', ['text' => '{}', 'data' => ['a' => 1]], false);
    same(['a' => 1], $object['structuredContent'] ?? null, 'an object is passed through');

    $list = wireDecision('toolResult', ['text' => '[1,2]', 'data' => [1, 2]], false);
    ok(!array_key_exists('structuredContent', $list), 'a list is left in the text, where every revision accepts it');

    $empty = wireDecision('toolResult', ['text' => '[]', 'data' => []], false);
    ok(!array_key_exists('structuredContent', $empty), 'and so is nothing at all, which would encode as []');

    $failed = wireDecision('toolResult', ['text' => 'no', 'data' => ['a' => 1]], true);
    ok(!array_key_exists('structuredContent', $failed), 'an error carries no structured copy');
});

test('a detail value is judged as a number before it is ever cast to one', static function (): void {
    // set_details takes JSON numbers, and json_decode makes 1e20 a float.
    // (int) on a float outside the integer range warns on PHP 8.5+ and yields
    // garbage, which used to be range-checked and reported back as if the
    // client had sent it.
    $read = static function (array $values): array {
        $warnings = [];
        set_error_handler(static function (int $no, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            $result = (new ReflectionMethod(\CourseForge\Mcp\Handlers\DetailTools::class, 'readValues'))
                ->invoke(null, $values);
            return ['ok' => $result, 'warnings' => $warnings];
        } catch (\CourseForge\Support\HttpException $e) {
            return ['error' => $e->getMessage(), 'warnings' => $warnings];
        } finally {
            restore_error_handler();
        }
    };

    $huge = $read(['diagram_max' => 1e20]);
    same([], $huge['warnings'], 'a number far outside the integer range raises no warning');
    ok(str_contains($huge['error'] ?? '', 'outside the permitted range 0 to 20'), 'and is refused as out of range');

    $fraction = $read(['diagram_max' => 2.5]);
    ok(str_contains($fraction['error'] ?? '', 'must be a whole number'), 'a fraction is refused, not truncated');

    same(['diagram_max' => 3], $read(['diagram_max' => 3.0])['ok'] ?? null, 'a whole float is accepted as an int');
    same(['diagram_max' => 4], $read(['diagram_max' => '4'])['ok'] ?? null, 'and so is a numeric string');
    ok(str_contains($read(['diagram_max' => 21])['error'] ?? '', 'is 21,'), 'the range is still enforced');
    ok(str_contains($read(['diagram_max' => 'lots'])['error'] ?? '', 'must be a whole number'), 'and words refused');
});

test('the tidying up', static function (): void {
    \CourseForge\Support\Db::run("DELETE FROM mcp_clients WHERE username = 'wire-ada'");
    ok(true, 'the connection this file made is gone');
});
