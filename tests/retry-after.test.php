<?php
/**
 * BookStack's Retry-After, read and honoured.
 *
 * The HTTP layer used to hand back a status and a body and nothing else, so a
 * wiki that answered 429 with "come back in 20 seconds" was asked again after
 * 3, 7, 15 and 30 regardless - three of them guaranteed refusals. These hold
 * down the three pieces that fixed it: the headers of the final response are
 * kept (and only those, when a redirect was followed), Retry-After is read in
 * both of its forms, and the wait it asks for is made - but never past the
 * request's minute or the slice's deadline, and with the old backoff whenever
 * the header is missing or makes no sense.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use CourseForge\Publish\BookStackClient;
use CourseForge\Publish\PublishBudget;
use CourseForge\Support\Http;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;

/* ----------------------------------------------------------------- fixtures */

/**
 * A wiki whose wire answers from a script. The pauses are recorded rather than
 * slept, and the clock moves on by what was "slept", so the per-request ceiling
 * is measured as it would be for real.
 */
final class RetryAfterWire extends BookStackClient
{
    /** @var HttpResult[] */
    public array $script = [];
    /** @var int[] */
    public array $pauses = [];
    public int $requests = 0;
    private float $slept = 0.0;

    public function __construct()
    {
        parent::__construct('https://retry-after.test', 'id', 'secret');
    }

    protected function request(string $method, string $path, mixed $payload): HttpResult
    {
        $this->requests++;
        return count($this->script) > 1 ? array_shift($this->script) : $this->script[0];
    }

    protected function pause(int $seconds): void
    {
        $this->pauses[] = $seconds;
        $this->slept += $seconds;
    }

    protected function clock(): float
    {
        return microtime(true) + $this->slept;
    }
}

/** The real wire against the test server, with the waits recorded rather than slept. */
final class RetryAfterRealWire extends BookStackClient
{
    /** @var int[] */
    public array $pauses = [];

    protected function pause(int $seconds): void
    {
        $this->pauses[] = $seconds;
    }
}

/** @param array<string,string> $headers */
function retryAfterResult(int $status, array $headers = [], mixed $data = []): HttpResult
{
    return new HttpResult($status, (string)json_encode($data), $data, '', 0, $headers);
}

function retryAfterDate(int $timestamp): string
{
    return gmdate('D, d M Y H:i:s', $timestamp) . ' GMT';
}

/**
 * A `php -S` that answers 429 with headers, so the headers can be read off a
 * real cURL transfer. /limited always refuses; /api/books/5 refuses its first
 * request and answers every one after it.
 */
final class RetryAfterServer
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
        ok($probe !== false, 'a free port for the test server');
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);

        self::$dir = sys_get_temp_dir() . '/cf-retry-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir(self::$dir, 0770, true);
        file_put_contents(self::$dir . '/router.php', <<<'PHP'
            <?php
            $path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
            header('Content-Type: application/json');
            if ($path === '/limited') {
                http_response_code(429);
                header('Retry-After: 7');
                header('X-CourseForge-Probe: limited');
                echo '{"error":{"message":"Too Many Attempts."}}';
                return true;
            }
            if ($path === '/api/books/5') {
                $counter = __DIR__ . '/hits';
                $hits = (int)@file_get_contents($counter);
                file_put_contents($counter, (string)($hits + 1));
                if ($hits === 0) {
                    http_response_code(429);
                    header('Retry-After: 17');
                    echo '{"error":{"message":"Too Many Attempts."}}';
                    return true;
                }
                echo '{"id":5,"name":"A real book"}';
                return true;
            }
            http_response_code(404);
            echo '{}';
            return true;
            PHP);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$process = proc_open(
            [PHP_BINARY, '-S', $name, self::$dir . '/router.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
        );
        ok(is_resource(self::$process), 'the test server started');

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
        throw new RuntimeException('The test server never answered on ' . $name);
    }
}

/* ------------------------------------------------------------------ headers */

test('response headers are those of the last response only, with lower-case names', static function (): void {
    // What cURL hands the header callback for a request that was redirected
    // from http to https, drew a "100 Continue", and was then refused.
    $lines = [
        "HTTP/1.1 301 Moved Permanently\r\n",
        "Location: https://wiki.example/api/books/1\r\n",
        "Retry-After: 999\r\n",
        "Content-Type: text/html\r\n",
        "\r\n",
        "HTTP/1.1 100 Continue\r\n",
        "\r\n",
        "HTTP/2 429\r\n",
        "Retry-After: 12\r\n",
        "X-RateLimit-Remaining: 0\r\n",
        "Vary: Accept\r\n",
        "vary: Origin\r\n",
        " a folded continuation: dropped\r\n",
        "\r\n",
    ];
    $headers = [];
    foreach ($lines as $line) {
        Http::collectHeader($headers, $line);
    }
    same(['retry-after' => '12', 'x-ratelimit-remaining' => '0', 'vary' => 'Accept, Origin'], $headers,
        'nothing of the redirect or the interim answer is left, and a repeated header is joined');

    $result = new HttpResult(429, '', null, '', 0, $headers);
    same('12', $result->header('RETRY-AFTER'), 'a header is found whatever case it is asked for in');
    same(null, $result->header('Location'), 'the redirect\'s Location is not the answer\'s');
    same(12, $result->retryAfter(), 'and the wait is the answer\'s, not the 301\'s');

    $old = new HttpResult(429, '', null, '', 0);
    same([], $old->headers, 'a result built the way every existing call site builds it has no headers');
    same(null, $old->retryAfter(), 'and so no Retry-After');
});

test('a real request hands back the headers of its answer', static function (): void {
    $result = Http::request('GET', RetryAfterServer::base() . '/limited', [], null, 10);
    same(429, $result->status, 'the refusal arrives');
    same('7', $result->header('Retry-After'), 'with its Retry-After');
    same('limited', $result->header('x-courseforge-probe'), 'and every other header, names lower-cased');
    same('Too Many Attempts.', $result->errorMessage(), 'the body is still read as before');
    ok(!isset($result->headers['http/1.1 429 too many requests']) && !isset($result->headers['']), 'the status line is not a header');
});

test('the BookStack client waits what a real wiki asks for and then gets its answer', static function (): void {
    $wire = new RetryAfterRealWire(RetryAfterServer::base(), 'id', 'secret');
    same('A real book', (string)($wire->getBook(5)['name'] ?? ''), 'the second request is answered');
    same([17], $wire->pauses, 'after the 17 seconds the refusal asked for, not the 3 of the backoff');
});

/* ------------------------------------------------------------- Retry-After */

test('Retry-After in seconds is waited instead of the fixed backoff', static function (): void {
    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(429, ['retry-after' => '20']), retryAfterResult(200, [], ['id' => 7])];
    same(7, (int)($wire->getBook(7)['id'] ?? 0), 'the retry is answered');
    same([20], $wire->pauses, 'after the twenty seconds asked for');

    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(503, ['retry-after' => '5']), retryAfterResult(200, [], ['id' => 8])];
    $wire->updatePage(8, 'Name', 'Text', 1, []);
    same([5], $wire->pauses, 'a 503 from an instance in maintenance mode is waited the same way');

    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(429, ['retry-after' => '0']), retryAfterResult(200, [], ['id' => 9])];
    $wire->getPage(9);
    same([1], $wire->pauses, 'a "0" still waits a second rather than hammering an overloaded wiki');
});

test('Retry-After as an HTTP date is measured against the answer\'s own Date', static function (): void {
    // A fixed server clock, nowhere near this machine's, on a day of one digit
    // so that asctime's padding is part of what is read.
    $sent = gmmktime(8, 49, 12, 3, 6, 2030);
    $at = $sent + 25;
    $forms = [
        'IMF-fixdate' => retryAfterDate($at),
        'RFC 850' => gmdate('l, d-M-y H:i:s', $at) . ' GMT',
        'asctime' => gmdate('D M ', $at) . str_pad(gmdate('j', $at), 2, ' ', STR_PAD_LEFT) . gmdate(' H:i:s Y', $at),
    ];
    foreach ($forms as $form => $value) {
        $result = retryAfterResult(429, ['date' => retryAfterDate($sent), 'retry-after' => $value]);
        same(25, $result->retryAfter(), $form . ' (' . $value . ')');
    }
    // 6 March 2030 is a Wednesday. PHP would move a date named "Mon" to the
    // Monday after it, five days on, if the day name were parsed.
    $wrongDay = retryAfterResult(429, ['date' => retryAfterDate($sent), 'retry-after' => 'Mon, 06 Mar 2030 08:49:37 GMT']);
    same(25, $wrongDay->retryAfter(), 'a day name that does not match its date changes nothing');

    $wire = new RetryAfterWire();
    $wire->script = [
        retryAfterResult(429, ['date' => retryAfterDate($sent), 'retry-after' => retryAfterDate($sent + 25)]),
        retryAfterResult(200, [], ['id' => 3]),
    ];
    $wire->getPage(3);
    same([25], $wire->pauses, 'the client waits the twenty-five seconds the dates are apart');

    $result = retryAfterResult(429, ['retry-after' => retryAfterDate(time() + 30)]);
    $wait = $result->retryAfter();
    ok($wait !== null && $wait >= 29 && $wait <= 30, 'without a Date header it is measured against this clock: ' . json_encode($wait));

    $past = retryAfterResult(429, ['date' => retryAfterDate($sent), 'retry-after' => retryAfterDate($sent - 60)]);
    same(0, $past->retryAfter(), 'a date already past is no wait at all');
});

test('a Retry-After that does not fit the request\'s minute or the slice is not waited', static function (): void {
    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(429, ['retry-after' => '90'])];
    $e = raises(static fn() => $wire->getPage(4), 'a wait longer than a request may spend is not made');
    ok($e instanceof HttpException && $e->status() === 429, 'the refusal is reported as the rate limit it is');
    same([], $wire->pauses, 'nothing is waited for');
    same(1, $wire->requests, 'and nothing asked again early, to be told no again');

    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(429, ['retry-after' => '40'])];
    raises(static fn() => $wire->getPage(4), 'a limit that does not lift');
    same([40], $wire->pauses, 'the first wait fits the minute, the second would not');
    same(2, $wire->requests, 'so the request is made twice');
    ok(array_sum($wire->pauses) <= BookStackClient::RETRY_SECONDS, 'and no more is waited than a request may');

    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(429, ['retry-after' => '20'])];
    $wire->within(new PublishBudget(microtime(true) + 10.0));
    raises(static fn() => $wire->getPage(4), 'a wait past the slice\'s deadline');
    same([], $wire->pauses, 'is not made');
    same(1, $wire->requests, 'and the slice ends with the refusal, for the next tick to carry on');

    $wire = new RetryAfterWire();
    $wire->script = [retryAfterResult(429, ['retry-after' => '3']), retryAfterResult(200, [], ['id' => 4])];
    $wire->within(new PublishBudget(microtime(true) + 10.0));
    same(4, (int)($wire->getPage(4)['id'] ?? 0), 'a wait that fits the slice');
    same([3], $wire->pauses, 'is made');
});

test('a missing or unreadable Retry-After falls back to the fixed backoff', static function (): void {
    $wire = new RetryAfterWire();
    $wire->script = [
        retryAfterResult(429),
        retryAfterResult(429, ['retry-after' => 'soon']),
        retryAfterResult(503, ['retry-after' => 'Mon, 31 Nov 2026 08:00:00 GMT']),
        retryAfterResult(429, ['retry-after' => '-5']),
        retryAfterResult(200, [], ['id' => 6]),
    ];
    same(6, (int)($wire->getBook(6)['id'] ?? 0), 'the fifth answer is the book');
    same([3, 7, 15, 30], $wire->pauses, 'every wait was the backoff\'s: no header, a word, a day that does not exist, a negative');

    foreach (['tomorrow', '+1 week', '12 seconds', '1e3', ''] as $value) {
        same(null, retryAfterResult(429, ['retry-after' => $value])->retryAfter(), '"' . $value . '" is not a Retry-After');
    }
});
