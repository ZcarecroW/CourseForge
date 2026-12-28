<?php
declare(strict_types=1);

namespace CourseForge\Support;

/**
 * The only place that writes to the output buffer.
 *
 * Every response but a download is JSON, carries the hardening headers and ends
 * the request, so a half-rendered body can never reach the browser.
 */
final class Response
{
    /**
     * @param array<string,mixed> $payload
     * @param array<string,string> $headers
     */
    public static function send(array $payload, int $status = 200, array $headers = []): never
    {
        if (!headers_sent()) {
            // 419 is nobody's official status, and Apache's own PHP module turns
            // a code it has no name for into a 500 - unless it is handed the
            // whole line. The browser repeats a request on 419 and not on 500.
            $status === 419 ? header('HTTP/1.1 419 Token Expired', true, 419) : http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
            foreach ($headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        $body = (string)json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        LateAnswer::store($status, $body);
        echo $body;
        exit;
    }

    /** @param array<string,mixed> $payload */
    public static function ok(array $payload = []): never
    {
        self::send(['ok' => true] + $payload);
    }

    /**
     * Sends a file that was made for this request, and removes it.
     *
     * Always as something to save and never as something to look at: what is in
     * it was written by a model or by a person, and a browser that opened it
     * here would do so with the rights of this address.
     *
     * @param string $name what the browser saves it as
     */
    public static function download(string $path, string $name, string $type): never
    {
        // Compressed on the way out, the length below would be wrong.
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0 && @ob_end_clean()) {
            // nothing of what was buffered belongs into the file
        }
        // A person who closes the tab must not leave the file behind.
        ignore_user_abort(true);

        header('Content-Type: ' . $type);
        header('Content-Length: ' . (int)filesize($path));
        header('Content-Disposition: ' . self::attachment($name));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        readfile($path);
        @unlink($path);
        exit;
    }

    /**
     * The name twice, as RFC 6266 has it: in ASCII for whoever knows no better,
     * and whole. Nothing in either can end the header or the quotes.
     */
    public static function attachment(string $name): string
    {
        $plain = trim((string)preg_replace('/[^A-Za-z0-9 ._()-]+/', '_', $name)) ?: 'download';
        return 'attachment; filename="' . $plain . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /** @param array<string,mixed> $extra */
    public static function fail(string $error, int $status = 400, array $extra = []): never
    {
        $headers = [];
        if (isset($extra['allow']) && is_array($extra['allow'])) {
            $headers['Allow'] = implode(', ', array_unique([...$extra['allow'], 'OPTIONS']));
            unset($extra['allow']);
        }
        self::send(['ok' => false, 'error' => $error] + $extra, $status, $headers);
    }
}
