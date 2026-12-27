<?php
declare(strict_types=1);

namespace CourseForge\Support;

/**
 * Keeps the answer to a long request for a browser whose connection was cut.
 *
 * Writing a page takes minutes. The web server, a proxy or a CDN in front of
 * PHP often hangs up after one, and most people cannot change that: it is a
 * setting of their host. PHP carries on (see Runtime::beginLongRequest()), and
 * the page was written, stored and paid for - while the browser had long said
 * that it failed, and its owner had pressed the button again.
 *
 * So every request the browser sends carries a name of its own. A request that
 * turns out to be long leaves a file under that name in data/answers, touches
 * it for as long as it is at work, and puts its answer into it at the end. A
 * browser that was cut off asks for it - see lateAnswer() in core/api.js.
 *
 * Files rather than a table: a reading request must not have to wait for the
 * database's write lock to say that it is still there.
 */
final class LateAnswer
{
    /** The header that names a request. Not X-Request-Id, which proxies overwrite. */
    public const HEADER = 'X-CourseForge-Answer';

    /** How long an answer is kept for somebody to come back for it. */
    private const KEEP_SECONDS = 3600;

    /** How long a request may say nothing before it is taken for dead. See Runtime::pulse(). */
    private const SILENT_SECONDS = 120;

    private static string $file = '';
    private static bool $open = false;

    /** Remembers what the request is called. Nothing is written until it turns out to be a long one. */
    public static function expect(string $username, string $id): void
    {
        self::$open = false;
        self::$file = preg_match('/^[a-f0-9]{32}$/', $id) === 1 ? self::fileFor($username, $id) : '';
    }

    /**
     * Leaves word that this request is being worked on.
     *
     * @throws HttpException when it already is: some browsers send a request again by
     *         themselves when a connection breaks, and it would be carried out twice
     */
    public static function open(): void
    {
        if (self::$file === '' || self::$open) {
            return;
        }
        $directory = dirname(self::$file);
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            return; // the answer is given all the same, only not kept
        }
        foreach (glob($directory . '/*') ?: [] as $old) {
            if ((int)@filemtime($old) < time() - self::KEEP_SECONDS) {
                @unlink($old);
            }
        }

        $handle = @fopen(self::$file, 'x');
        if ($handle === false) {
            if (is_file(self::$file)) {
                throw new HttpException('This request is already being worked on.', 409, ['late' => true]);
            }
            return;
        }
        fclose($handle);
        @chmod(self::$file, 0660);
        self::$open = true;

        $file = self::$file;
        Runtime::whileWaiting(static function () use ($file): void {
            @touch($file);
        });
    }

    /** Keeps the answer, just before it is sent. */
    public static function store(int $status, string $body): void
    {
        if (!self::$open) {
            return;
        }
        self::$open = false;
        $temporary = self::$file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($temporary, $status . "\n" . $body) === false || !@rename($temporary, self::$file)) {
            @unlink($temporary);
        }
    }

    /**
     * What has become of a request: null when nobody knows it, `pending` while
     * it is at work, and otherwise its answer.
     *
     * @return array{pending:true}|array{answer:array{status:int,body:mixed}}|null
     */
    public static function find(string $username, string $id): ?array
    {
        $file = preg_match('/^[a-f0-9]{32}$/', $id) === 1 ? self::fileFor($username, $id) : '';
        clearstatcache(true, $file);
        if ($file === '' || !is_file($file)) {
            return null;
        }
        $kept = (string)@file_get_contents($file);
        if ($kept !== '') {
            [$status, $body] = explode("\n", $kept, 2) + [1 => ''];
            return ['answer' => ['status' => (int)$status, 'body' => json_decode($body, true)]];
        }
        if ((int)@filemtime($file) >= time() - self::SILENT_SECONDS) {
            return ['pending' => true];
        }
        return ['answer' => ['status' => 500, 'body' => [
            'ok' => false,
            'error' => 'The web server stopped this before it was finished, which hosts do with requests that take long. '
                . 'Look whether the result has arrived all the same. If this happens again, let it run in the background, or '
                . 'ask the host to allow longer requests.',
        ]]];
    }

    /** One account cannot name another's: the name of the file is made of both. */
    private static function fileFor(string $username, string $id): string
    {
        return CF_DATA . '/answers/' . hash('sha256', $username . "\0" . $id) . '.json';
    }
}
