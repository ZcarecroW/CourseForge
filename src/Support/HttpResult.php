<?php
declare(strict_types=1);

namespace CourseForge\Support;

/** Result of one outbound HTTP call – a non-2xx status is data, never an exception. */
final class HttpResult
{
    /**
     * @param array<string,string> $headers the headers of the final response,
     *        names lower-cased - see Http::collectHeader(). Last and optional,
     *        so every result built before there were headers still builds.
     * @param bool $sent whether a single byte of the request left this machine. A
     *        name that does not resolve and a server that never picks up are
     *        failures nobody was charged for.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $raw,
        public readonly mixed $data,
        public readonly string $error,
        public readonly int $errno,
        public readonly array $headers = [],
        public readonly bool $sent = true,
    ) {
    }

    /** One response header, named in any case; null when the answer did not carry it. */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * How many seconds the server asked to be left alone for, from its
     * Retry-After header; null when it did not say, or said something that is
     * neither of the two forms the header has.
     *
     * Retry-After is a number of seconds or an HTTP date (RFC 9110, 10.2.3).
     * A date is measured against the response's own Date header when there is
     * one, rather than against this machine's clock: both come from the
     * server's clock, so a host whose time is a few minutes out still waits as
     * long as it was asked to, rather than minutes longer or not at all. A
     * date already past is zero.
     */
    public function retryAfter(): ?int
    {
        $value = trim((string)$this->header('retry-after'));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{1,10}$/', $value) === 1) {
            return (int)$value;
        }
        $at = self::httpDate($value);
        if ($at === null) {
            return null;
        }
        $reference = self::httpDate((string)$this->header('date')) ?? time();
        return max(0, $at - $reference);
    }

    /**
     * An HTTP date as a timestamp, in any of the three forms RFC 9110 obliges a
     * recipient to read: the IMF-fixdate everybody sends, and the RFC 850 and
     * asctime forms older software still does. Null for anything else.
     *
     * Read with fixed formats rather than strtotime(), which takes "tomorrow"
     * or "+1 week" just as happily, and a header that is not a date is not a
     * wait: the caller falls back to its own.
     */
    private static function httpDate(string $value): ?int
    {
        // asctime pads a one-digit day with a second space. The day of the
        // week is taken off before parsing: it says nothing the date does not,
        // and PHP reads a day name as "move to that weekday", so one that did
        // not match its date would shift the wait by up to six days.
        $value = trim((string)preg_replace('/\s+/', ' ', $value));
        $value = (string)preg_replace('/^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*,? /i', '', $value);
        if ($value === '') {
            return null;
        }
        $utc = new \DateTimeZone('UTC');
        foreach (['d M Y H:i:s \G\M\T', 'd-M-y H:i:s \G\M\T', 'M j H:i:s Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, $utc);
            // false when nothing went wrong from PHP 8.2 on, an array of counts
            // before it - and a warning means a value that rolled over, such as
            // the 31st of a month with thirty days, which is not a date either.
            $problems = \DateTimeImmutable::getLastErrors();
            $clean = $problems === false || ($problems['warning_count'] === 0 && $problems['error_count'] === 0);
            if ($date !== false && $clean) {
                return $date->getTimestamp();
            }
        }
        return null;
    }

    /**
     * A 2xx that actually arrived in full.
     *
     * The errno check is not paranoia: with CURLOPT_RETURNTRANSFER a transfer
     * that dies after the response line - a timeout mid-body, a dropped
     * connection - leaves the status at 200 while the body is truncated or
     * empty. Reading that as success is how a whole batch of finished pages
     * gets thrown away and marked as never answered.
     */
    public function ok(): bool
    {
        return $this->errno === 0 && $this->status >= 200 && $this->status < 300;
    }

    /** True when the request never reached the server (DNS, TLS, timeout). */
    public function unreachable(): bool
    {
        return $this->status === 0 && $this->error !== '';
    }

    /** True when the server answered but the body did not arrive intact. */
    public function truncated(): bool
    {
        return $this->status !== 0 && $this->errno !== 0;
    }

    /**
     * What a failed call says about trying again, as the extra fields of the
     * error it becomes. Empty when the failure is an answer: a wrong key or a
     * refused prompt is as wrong a minute later.
     *
     * `retry_after` is there when the other side could not answer now - a rate
     * limit, an overload, a connection that dropped - and holds the seconds it
     * asked to be left alone for, or 0. `uncertain` is there when the request may
     * have been carried out although no answer to it arrived, which is what
     * decides whether something that costs money may be sent again.
     *
     * @return array{retry_after?:int,uncertain?:true}
     */
    public function trouble(): array
    {
        $lost = $this->status === 0 || $this->errno !== 0;
        $code = $this->status;
        if (!$lost && $this->ok()) {
            // A gateway commits to its 200 before the upstream it hands the
            // request to has answered, and puts that one's status in the body.
            $error = is_array($this->data) ? $this->data['error'] ?? $this->data['choices'][0]['error'] ?? null : null;
            $code = is_array($error) && is_numeric($error['code'] ?? null) ? (int)$error['code'] : 0;
        }
        if (!$lost && $code !== 408 && $code !== 429 && ($code < 500 || $code === 501)) {
            return [];
        }
        // An account without credit, or one that has reached the limit its owner
        // set for it, is a 429 at OpenAI and at Anthropic. No wait pays a bill.
        if ($code === 429 && preg_match('/insufficient_quota|spend_limit|credit_balance|usage_limit_exceeded|billing_hard_limit/', $this->raw) === 1) {
            return [];
        }

        $neverSent = [
            CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR,
            CURLE_SSL_CACERT, CURLE_SSL_PEER_CERTIFICATE, 60,
        ];
        $uncertain = $lost
            ? $this->sent && !in_array($this->errno, $neverSent, true)
            : in_array($code, [502, 504, 524], true);

        return ['retry_after' => $this->retryAfter() ?? 0] + ($uncertain ? ['uncertain' => true] : []);
    }

    /**
     * The error the server put in its JSON envelope, and nothing else.
     *
     * message() falls back to the raw body when there is no envelope, which is
     * right for a log and wrong for a sentence shown to whoever typed the
     * address: a base URL pointed at something that is not a provider would
     * have its answer quoted back, and reading a stranger's answer through
     * CourseForge is exactly what an address field must not be good for. So
     * an error that reaches a person carries the envelope's message or a
     * description of what arrived - never the body.
     */
    public function errorMessage(int $length = 300): string
    {
        if (is_array($this->data)) {
            $said = self::envelope($this->data);
            return $said !== '' ? mb_substr($said, 0, $length) : 'The answer was JSON without an error message.';
        }
        if ($this->raw === '') {
            return $this->error !== '' ? $this->error : 'The answer was empty.';
        }
        $looksHtml = preg_match('/<\s*(html|!doctype|body|head)\b/i', substr($this->raw, 0, 512)) === 1;
        return ($looksHtml ? 'The answer was an HTML page' : 'The answer was not JSON')
            . ' (' . strlen($this->raw) . ' bytes), which is not what a provider sends - check the address.';
    }

    /** Best-effort error text from the usual JSON error envelopes. */
    public function message(int $length = 400): string
    {
        $said = is_array($this->data) ? self::envelope($this->data) : '';
        return $said !== '' ? mb_substr($said, 0, $length) : Text::snippet($this->raw !== '' ? $this->raw : $this->error, $length);
    }

    /**
     * The sentence in a JSON error envelope, whichever of the usual shapes it
     * has: a string, {"message"}, or the list of {"loc", "msg"} a server built
     * on FastAPI answers a malformed request with.
     *
     * @param array<mixed> $data
     */
    public static function envelope(array $data): string
    {
        $error = $data['error'] ?? null;
        foreach ([is_array($error) ? $error['message'] ?? null : null, $error, $data['message'] ?? null, $data['detail'] ?? null] as $node) {
            if (is_string($node) && trim($node) !== '') {
                return trim($node);
            }
            if (!is_array($node)) {
                continue;
            }
            $lines = [];
            foreach (array_is_list($node) ? $node : [$node] as $entry) {
                $text = is_array($entry) ? $entry['msg'] ?? $entry['message'] ?? null : $entry;
                if (is_string($text) && trim($text) !== '') {
                    $where = is_array($entry) && is_array($entry['loc'] ?? null) ? implode('.', array_filter($entry['loc'], 'is_scalar')) . ': ' : '';
                    $lines[] = $where . trim($text);
                }
            }
            if ($lines !== []) {
                return implode('; ', array_slice($lines, 0, 5));
            }
        }
        return '';
    }
}
