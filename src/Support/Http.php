<?php
declare(strict_types=1);

namespace CourseForge\Support;

use RuntimeException;

/**
 * The single cURL wrapper used for the AI provider and for BookStack.
 *
 * Keep-alive is on because a long generation otherwise gets dropped by
 * intermediate proxies, and redirects keep their method so a 307/308 on a POST
 * does not silently turn into a GET.
 */
final class Http
{
    /**
     * @param array<string,string> $headers
     * @param bool $follow Whether to follow redirects. On for BookStack, which
     *                     is routinely installed behind an http-to-https
     *                     redirect; off for the AI providers, because cURL only
     *                     strips `Authorization` when a redirect changes host -
     *                     a custom header such as Anthropic's `x-api-key` would
     *                     be replayed verbatim to wherever the redirect points.
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 60, bool $follow = true): HttpResult
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is not enabled on this server.');
        }

        $headers['User-Agent'] ??= 'CourseForge/' . CF_VERSION . ' (+PHP ' . PHP_VERSION . ')';
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = self::headerLine($name, (string)$value);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT => max(0, $timeout),                                  // 0 = no limit
            CURLOPT_CONNECTTIMEOUT => max(5, Config::int('app.connect_timeout_seconds', 30)),
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,                // a typed address is a web address, never file:// or gopher://
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,                           // never downgrade on a redirect
            CURLOPT_POSTREDIR => 7,                                               // keep method + body on 301/302/303
            CURLOPT_SSL_VERIFYPEER => true,
            // Named rather than '' - which means every decoder this libcurl was
            // built with, brotli and zstd included. Some of these addresses are
            // typed by a user, so the answer is attacker-shaped, and a
            // decompressor is the part of the stack that has had the advisories
            // (Brotli, CVE-2026-111497). gzip and deflate are what every
            // provider and BookStack actually send.
            CURLOPT_ENCODING => 'gzip, deflate',
            CURLOPT_NOSIGNAL => true,                                             // safe with long timeouts
            CURLOPT_TCP_KEEPALIVE => 1,                                           // keep idle AI connections alive
            CURLOPT_TCP_KEEPIDLE => 60,
            CURLOPT_TCP_KEEPINTVL => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        // The answer's headers, for a caller that needs more than the status -
        // a 429 or a 503 says in Retry-After how long to stay away. cURL hands
        // every header line of every response to this callback in turn, the
        // 301 of an http-to-https hop included, so collectHeader() starts
        // afresh at each status line and only the last response's are kept.
        $responseHeaders = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($handle, string $line) use (&$responseHeaders): int {
            self::collectHeader($responseHeaders, $line);
            return strlen($line);
        });

        // Base URLs are typed by users, so every request is kept away from the
        // cloud metadata service - by address, by what the name resolves to,
        // and by where the connection actually lands. A refusal comes back as
        // a transport failure, which is what it is to the caller: nothing was
        // sent.
        $refused = false;
        $refusal = SafeUrl::protect($ch, $url, $refused);
        if ($refusal !== '') {
            unset($ch);
            return new HttpResult(0, '', null, $refusal, CURLE_COULDNT_CONNECT, sent: false);
        }

        self::pulseWhileWaiting($ch);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $sent = $status > 0 || (int)curl_getinfo($ch, CURLINFO_REQUEST_SIZE) > 0;
        if ($refused || SafeUrl::refusedAfter($ch)) {
            // Before anything was sent where PHP has the connection hook;
            // afterwards, with the answer thrown away unread, where it has not.
            $error = 'The connection reached the cloud metadata service (' . (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP)
                . '), so ' . ($refused ? 'it was dropped before anything was sent' : 'its answer was discarded unread')
                . '. CourseForge never calls it';
            $errno = $refused ? $errno : CURLE_COULDNT_CONNECT;
            $status = 0;
            $response = '';
            $responseHeaders = [];
        }
        unset($ch); // PHP 8 frees the handle; curl_close() is deprecated in 8.5

        $raw = is_string($response) ? $response : '';
        return new HttpResult(
            $status,
            $raw,
            json_decode($raw, true),
            $error !== '' ? $error . ' (errno ' . $errno . ')' : '',
            $errno,
            $responseHeaders,
            $sent,
        );
    }

    /**
     * Lets whoever holds a lease, or an answer somebody waits for, say so while
     * this transfer runs: cURL calls this about once a second even when nothing
     * is coming in, which is most of the time a model is thinking.
     */
    public static function pulseWhileWaiting(\CurlHandle $ch): void
    {
        curl_setopt($ch, CURLOPT_NOPROGRESS, false);
        // The current option has a constant from PHP 8.2 on.
        curl_setopt($ch, defined('CURLOPT_XFERINFOFUNCTION') ? CURLOPT_XFERINFOFUNCTION : CURLOPT_PROGRESSFUNCTION,
            static function (): int {
                Runtime::pulse();
                return 0;
            });
    }

    /**
     * A header as cURL wants it, and one line however it was typed. A key that
     * was pasted together with a line break would otherwise go on as a header
     * of its own, with a name of the paster's choosing.
     */
    public static function headerLine(string $name, string $value): string
    {
        return $name . ': ' . trim((string)preg_replace('/[\r\n\0]+/', '', $value));
    }

    /**
     * Folds one header line, exactly as cURL hands it to CURLOPT_HEADERFUNCTION,
     * into the headers collected so far.
     *
     * A status line starts a new response and forgets the last one's headers.
     * With redirects followed, the headers of each hop arrive before those of
     * the answer, and a Retry-After or a Location left over from a 301 is a
     * statement about a different response - as are the interim "100 Continue"
     * a POST can draw and a proxy's "200 Connection established", which reach
     * here the same way. Names are lower-cased, because HTTP header names are
     * case-insensitive and HTTP/2 sends them lower-case anyway; a header that
     * is repeated is joined with a comma, which is what HTTP says repeating
     * one means.
     *
     * Public so that a test can hand it the lines of a redirect without a
     * server that speaks TLS: the requests here only ever follow a redirect to
     * https.
     *
     * @param array<string,string> $headers
     */
    public static function collectHeader(array &$headers, string $line): void
    {
        $line = rtrim($line, "\r\n");
        if (preg_match('#^HTTP/\d#i', $line) === 1) {
            $headers = [];
            return;
        }
        // The blank line that ends a block has no colon. A line beginning with
        // white space is the obsolete folded continuation of the previous
        // header, which a server may not send in a response; it is dropped
        // rather than being read as a header of its own.
        $colon = strpos($line, ':');
        if ($colon === false || $colon === 0 || $line[0] === ' ' || $line[0] === "\t") {
            return;
        }
        $name = strtolower(trim(substr($line, 0, $colon)));
        $value = trim(substr($line, $colon + 1));
        $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
    }

    /**
     * A multipart/form-data POST, for the one endpoint that needs it: uploading
     * a batch input file to an OpenAI-compatible gateway.
     *
     * The body is assembled here rather than handed to cURL as an array of
     * CURLFile objects, because that form requires the payload to exist as a
     * real file on disk first. CourseForge generates the JSONL in memory and a
     * shared host is exactly where a temp file is most likely to fail.
     *
     * @param array<string,string> $headers
     * @param array<string,string> $fields    plain text fields
     * @param array<string,array{filename:string,type:string,content:string}> $files
     */
    public static function multipart(string $url, array $headers, array $fields, array $files, int $timeout = 60): HttpResult
    {
        // 32 random hex characters: the boundary must not occur inside any part,
        // and there is nothing to escape it with if it does.
        $boundary = '----CourseForge' . bin2hex(random_bytes(16));
        $eol = "\r\n";   // RFC 7578: every delimiter is CRLF, never bare LF
        $body = '';

        foreach ($fields as $name => $value) {
            $body .= '--' . $boundary . $eol
                . 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol
                . $value . $eol;
        }
        foreach ($files as $name => $file) {
            $body .= '--' . $boundary . $eol
                . 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $file['filename'] . '"' . $eol
                . 'Content-Type: ' . $file['type'] . $eol . $eol
                . $file['content'] . $eol;
        }
        $body .= '--' . $boundary . '--' . $eol;

        $headers['Accept'] = 'application/json';
        $headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;

        return self::request('POST', $url, $headers, $body, $timeout, false);
    }

    /** @param array<string,string> $headers */
    public static function json(string $method, string $url, array $headers = [], mixed $payload = null, int $timeout = 60, bool $follow = true): HttpResult
    {
        $headers['Accept'] = 'application/json';
        $body = null;
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            if ($body === false) {
                throw new RuntimeException('The request body could not be encoded as JSON: ' . json_last_error_msg());
            }
        }
        return self::request($method, $url, $headers, $body, $timeout, $follow);
    }
}
