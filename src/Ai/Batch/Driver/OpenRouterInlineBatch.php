<?php
declare(strict_types=1);

namespace CourseForge\Ai\Batch\Driver;

use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\Batch\JsonlChunker;
use CourseForge\Ai\Provider\OpenRouterProvider;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Runtime;
use Generator;

/**
 * OpenRouter's batch queue, which is unlike the other three in almost every
 * mechanical detail and therefore has its own class.
 *
 * Nothing is uploaded and nothing is downloaded as a file. The whole
 * submission travels as one JSON body to {base}/batches - /api/v1/batches, in
 * the published API since 2026-09-25, after a spell as an undocumented beta
 * under /api/beta - and the answers come back inside the ordinary status
 * response, in a `results` array. A second route, /batches/{id}/results, pages
 * through the same rows four megabytes at a time; it is read only when a
 * finished batch comes back without the inline array.
 *
 * Two properties of that endpoint shape everything below.
 *
 * The first is that the create body is stream-parsed, so its key order is part
 * of the contract, and the documentation says so: `endpoint` and `model` have
 * to be on the wire before `requests`, or a body that is otherwise perfectly
 * valid comes back as a 400. That is what body() is for, and why it is one
 * literal with nothing merged into it.
 *
 * The second is that only one ceiling is published - 200 MB of body - while
 * the cap on requests "follows the upstream providers", differs between
 * accounts and is stated only in the 413 that enforces it. So the limits this
 * driver works to are deliberately inside both: a submission is chunked
 * against them, halved once if a chunk is refused, and sent as however many
 * batches that takes. One CourseForge run can therefore stand behind more
 * than one OpenRouter batch - their ids live in the handle's `ref`, the poll
 * reports them as a single aggregate state, and the fetch reads them in turn.
 * The file lane refuses a run that needs more than one batch, and is right to,
 * because its limits are published numbers; refusing on the strength of a
 * number nobody published would stop a course being written for no reason,
 * while submitting only part of it would lose pages - and lost pages here are
 * unrecoverable, since OpenRouter offers no way to cancel what is already
 * running.
 *
 * A 202 means the batch was stored, not that it is valid: every line is
 * checked afterwards, and a batch with one bad line moves to `failed` with the
 * reason in `error.message`. The status vocabulary is mapped by name, with
 * anything unrecognised counted as still running, and every response is
 * checked for being JSON at all before it is read.
 */
final class OpenRouterInlineBatch
{
    /** The only endpoint field a chat batch may declare. One shape per batch, no mixing. */
    public const ENDPOINT = '/v1/chat/completions';

    /** Where the ids of every batch behind one run are kept inside the handle. */
    public const REF_IDS = 'batch_ids';

    /**
     * Where the latest deadline any part of the run has reported is kept.
     *
     * OpenRouter can move a batch to another provider before it starts, and
     * the deadline moves with it. The handle's own deadline is fixed at
     * submit, so the current one travels here for anything that wants to read
     * it.
     */
    public const REF_EXPIRES = 'expires_at';

    /**
     * The longest window the queue documents, in seconds.
     *
     * Most providers finish within 24 hours, Google AI Studio allows 48, and a
     * Google Vertex batch can queue for 72 before it runs for 24. The handle's
     * deadline is a safety net for a batch the queue stops reporting on - the
     * queue reports `expired` by itself - so it is set at the longest of these
     * rather than at the provider chosen at submit, because a deadline that
     * passes early writes off pages a moved batch is still going to answer.
     */
    private const LONGEST_WINDOW_SECONDS = 96 * 3600;

    /** Stored requests and results are deleted 30 days after each is written. */
    private const RETENTION_DAYS = 30;

    /** The words that mean a batch will not change again. */
    private const ENDED = ['completed', 'failed', 'expired', 'cancelled', 'canceled'];

    /** Rows per page on the results route, which is its own maximum; the 4 MiB byte budget usually binds first. */
    private const PAGE_ROWS = 1000;

    /** A ceiling on pages, so a cursor that never ends cannot hold a request open for ever. */
    private const MAX_PAGES = 5000;

    /**
     * Finished batch objects read by poll(), for the fetch that follows it.
     *
     * A finished batch answers its status request with every result inline,
     * and the batch driver polls and then fetches on the same provider within
     * one request - so without this the whole course would be downloaded
     * twice, one call after the other. Only a run that stands behind a single
     * batch is kept, because a run spanning several would otherwise hold all
     * of their answers at once, where reading them again one at a time holds
     * one.
     *
     * @var array<string,array<string,mixed>>
     */
    private array $finished = [];

    public function __construct(private readonly OpenRouterProvider $provider)
    {
    }

    /**
     * Hands the whole submission over, in as few batches as it takes.
     *
     * @param array<int,BatchItemRequest> $items
     * @param string $model the plain OpenRouter slug, applied batch-wide
     */
    public function submit(array $items, string $model): BatchHandle
    {
        $items = array_values($items);
        if ($items === []) {
            throw HttpException::unprocessable('There is nothing to submit.');
        }
        if (trim($model) === '') {
            throw HttpException::unprocessable('An OpenRouter batch needs a model, and none was given.');
        }

        // Measured rather than estimated, so the chunker is given the real
        // encoded length instead of JsonlChunker's default guess. Bytes are the bound that matters here - the request
        // count is a defensive number rather than a published one.
        $sizes = $this->measure($items);
        $chunks = (new JsonlChunker($this->provider->batchLimits()))->chunk(
            $items,
            static fn (BatchItemRequest $item): int => $sizes[$item->customId] ?? 1,
        );

        $accepted = [];
        try {
            foreach ($chunks as $chunk) {
                $this->create($chunk, $model, $accepted);
            }
        } catch (HttpException $e) {
            $ids = self::idsOf($accepted);
            if ($ids === []) {
                throw $e;
            }
            // The parts that were accepted are running and are paid for. They
            // are what this run is from here on: their pages are collected, and
            // those of the part that was refused come back unanswered, to be
            // sent again. Raised instead, the accepted ones were nobody's.
            $note = 'Part of this run was refused (' . $e->getMessage() . '). The rest was accepted and is being written; '
                . 'start the pages that come back unanswered again afterwards.';
            Runtime::log('openrouter.batch.partly', $e);
        }

        $ids = self::idsOf($accepted);
        $createdAt = null;
        foreach ($accepted as $batch) {
            $createdAt ??= self::timestamp($batch['created_at'] ?? null);
        }
        $createdAt ??= time();

        $reported = self::latestExpiry($accepted);
        $ref = [self::REF_IDS => $ids] + (isset($note) ? ['note' => $note] : []);
        if (is_int($reported)) {
            $ref[self::REF_EXPIRES] = $reported;
        }

        // Results are deleted 30 days after they are written, which is never
        // earlier than 30 days after the batch was created - so the download
        // deadline errs on the side of closing a run a little before the
        // answers are actually gone, never after.
        return new BatchHandle(
            $ids[0],
            (string)($accepted[0]['status'] ?? ''),
            $ref,
            self::deadline($reported, $createdAt),
            $createdAt + self::RETENTION_DAYS * 86400,
        );
    }

    /**
     * Where the run stands, as one answer over however many batches it took.
     *
     * A run is only finished when every part of it is, so anything still moving
     * decides the reported state. When they have all finished and disagree, a
     * part that completed outranks one that expired: its answers are worth
     * collecting, and the pages behind the dead part are written off one at a
     * time by the caller when no result arrives for them.
     */
    public function poll(BatchHandle $handle): BatchStatus
    {
        $ids = $this->batchIds($handle);

        $states = [];
        $raw = [];
        $counts = [];
        $errors = [];
        $expiries = [];

        foreach ($ids as $id) {
            $batch = $this->read($id);

            $remote = strtolower(trim((string)($batch['status'] ?? '')));
            $states[] = self::state($remote);
            $raw[] = $remote !== '' ? $remote : 'unknown';

            foreach ((array)($batch['request_counts'] ?? []) as $key => $value) {
                $counts[(string)$key] = ($counts[(string)$key] ?? 0) + (int)$value;
            }

            $error = OpenRouterProvider::failureText($batch['error'] ?? null);
            if ($error !== '') {
                $errors[] = count($ids) > 1 ? $id . ': ' . $error : $error;
            }

            $expiries[] = $batch;

            if (count($ids) === 1 && in_array($remote, self::ENDED, true)) {
                $this->finished[$id] = $batch;
            } else {
                unset($this->finished[$id]);
            }
            unset($batch);
        }

        $ref = [self::REF_IDS => $ids];
        $latest = self::latestExpiry($expiries);
        if (is_int($latest)) {
            $ref[self::REF_EXPIRES] = $latest;
        }

        return BatchStatus::fromCounts(
            self::combine($states),
            implode(', ', $raw),
            $counts,
            $ref,
            implode(' ', $errors),
        );
    }

    /**
     * The answers, read straight out of the status response.
     *
     * A generator rather than an array, because a finished batch of a few
     * hundred course pages is a JSON document of tens of megabytes and there is
     * no reason to hold two of them at once when a run spans several batches.
     * `results` is null while the batch is running and stays null when it
     * failed before anything ran, so yielding nothing is a normal outcome the
     * caller already handles.
     *
     * A batch that finished with answers but came back without the inline
     * array is read through the results route instead, page by page. The
     * documentation names that route for large batches, and reading it here
     * is what stops a finished course from being written off as unanswered
     * because one field was null.
     *
     * @return Generator<string,BatchItemResult>
     */
    public function fetch(BatchHandle $handle): Generator
    {
        foreach ($this->batchIds($handle) as $id) {
            $batch = $this->finished[$id] ?? $this->read($id);
            unset($this->finished[$id]);

            $rows = $batch['results'] ?? null;
            $paged = !is_array($rows) && self::answeredWithoutRows($batch);
            unset($batch);

            if ($paged) {
                yield from $this->pages($id);
                continue;
            }

            foreach (is_array($rows) ? $rows : [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $result = $this->readRow($row);
                if ($result !== null) {
                    yield $result->customId => $result;
                }
            }
            unset($rows);
        }
    }

    /**
     * Asks for every batch behind a run to stop.
     *
     * The route is new - 2 December 2026 - and works for some of the vendors
     * behind OpenRouter and for accounts it has been switched on for. Anywhere
     * else it is refused, and the batch runs on: false says so.
     */
    public function cancel(BatchHandle $handle): bool
    {
        $stopped = true;
        foreach ($this->batchIds($handle) as $id) {
            $url = $this->provider->queueUrl('/batches/' . rawurlencode($id) . '/cancel');
            $res = $this->provider->queueRequest('POST', $url);
            if ($res->unreachable() || $res->truncated() || $res->status >= 500) {
                $this->assertQueue($res, 'the batch cancellation', $url);
            }
            $stopped = $res->ok() && $stopped;
        }
        return $stopped;
    }

    /**
     * Deletes every finished batch behind a run, with its stored requests and results.
     *
     * Only ever called once the answers are home. A 404 is the outcome wanted -
     * the batch is gone already - and anything else is reported for the log,
     * after every part has been tried, because one batch that would not go is
     * no reason to keep the others.
     */
    public function release(BatchHandle $handle): void
    {
        $problems = [];
        foreach ($this->batchIds($handle) as $id) {
            $url = $this->provider->queueUrl('/batches/' . rawurlencode($id));
            $res = $this->provider->queueRequest('DELETE', $url);
            if ($res->ok() || $res->status === 404) {
                continue;
            }
            $problems[] = $id . ' (HTTP ' . $res->status . ': '
                . (is_array($res->data) ? self::describe($res->data) : $res->errorMessage())
                . ')';
        }

        if ($problems !== []) {
            throw HttpException::badRequest(
                $this->provider->label() . ' did not delete ' . count($problems) . ' finished batch(es): '
                . implode('; ', $problems) . '. They are deleted on OpenRouter\'s side 30 days after they were written.'
            );
        }
    }

    /* ------------------------------------------------------------- building */

    /**
     * The create body, in the one order OpenRouter accepts.
     *
     * This is not a style choice. The endpoint stream-parses the body as it
     * arrives, so `endpoint` and `model` must already have been read by the
     * time it reaches `requests`; send them the other way round and a body that
     * validates perfectly by eye comes back as a 400. The documentation puts it
     * the same way: everything else first, `requests` last. PHP preserves
     * insertion order through json_encode, which is the only reason this can be
     * written as ordinary code - and the reason it has to stay one literal. A
     * later array_merge(), array_filter() or `+` that rebuilds this array can
     * move `requests` in front of the other two keys and reintroduce the bug
     * silently, with nothing failing until a submission is refused.
     *
     * @param array<int,array<string,mixed>> $requests
     * @return array<string,mixed>
     */
    private static function body(string $model, array $requests): array
    {
        return [
            'endpoint' => self::ENDPOINT,
            'model' => $model,
            'requests' => array_values($requests),
        ];
    }

    /**
     * What every request costs in bytes, which is what the chunker splits on.
     *
     * Each is encoded for real, measured and let go: the rows of a whole course
     * held at once took several times the memory of the part being sent.
     *
     * @param array<int,BatchItemRequest> $items
     * @return array<string,int>
     */
    private function measure(array $items): array
    {
        $sizes = [];
        foreach ($items as $item) {
            $customId = $item->customId;
            if (trim($customId) === '') {
                throw HttpException::unprocessable(
                    'A page was queued without a custom id, so its answer could never be matched back.'
                );
            }
            if (isset($sizes[$customId])) {
                throw HttpException::unprocessable(
                    'Two requests were queued under the custom id "' . $customId . '". OpenRouter requires them '
                    . 'to be unique inside one batch, and there is nothing else an answer is matched back by.'
                );
            }

            $encoded = json_encode($this->row($item), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($encoded === false) {
                // Better here than as a validation failure hours later, where
                // the only clue would be a row number.
                throw HttpException::unprocessable(
                    'The page queued as "' . $customId . '" could not be encoded for the batch ('
                    . json_last_error_msg() . '). Check it for invalid characters and try again.'
                );
            }
            $sizes[$customId] = strlen($encoded) + 1; // plus the comma that joins it to the next
        }
        return $sizes;
    }

    /** @return array{custom_id:string,body:array<string,mixed>} */
    private function row(BatchItemRequest $item): array
    {
        $body = $this->provider->batchBody($item->request);

        // A request body may leave `model` out and inherit the batch-level
        // one; a body that sets its own must match it exactly or the entire
        // submission is rejected. Having none is the only shape that cannot
        // disagree with the batch.
        unset($body['model']);

        return ['custom_id' => $item->customId, 'body' => $body];
    }

    /**
     * Sends one chunk, and splits it once if the endpoint says it is too big.
     *
     * The request cap is per account and published only in the 413 that
     * enforces it, so a 413 is the only way to learn where it is. The answer is
     * one halving and no more: a second refusal at half the size means the
     * assumed limits are wrong by more than a factor of two, which is a thing
     * to tell the operator about rather than to keep bisecting silently while
     * accepted batches pile up behind it.
     *
     * @param array<int,BatchItemRequest> $chunk
     * @param array<int,array<string,mixed>> $accepted collects every batch created, by reference
     */
    private function create(array $chunk, string $model, array &$accepted): void
    {
        $res = $this->post($chunk, $model);
        if (!self::tooLarge($res)) {
            $accepted[] = $this->accept($res);
            return;
        }

        if (count($chunk) < 2) {
            throw HttpException::unprocessable(
                'OpenRouter refused a single page as too large to queue. Shorten the course context or that '
                . 'page brief, or generate this one live instead.'
            );
        }

        $half = intdiv(count($chunk), 2);
        foreach ([array_slice($chunk, 0, $half), array_slice($chunk, $half)] as $piece) {
            $retry = $this->post($piece, $model);
            if (self::tooLarge($retry)) {
                throw HttpException::unprocessable(
                    'OpenRouter refused this submission as too large even at half the size (' . count($piece)
                    . ' pages). Queue fewer pages at a time.'
                );
            }
            $accepted[] = $this->accept($retry);
        }
    }

    /** @param array<int,BatchItemRequest> $chunk */
    private function post(array $chunk, string $model): HttpResult
    {
        $requests = array_map($this->row(...), $chunk);

        return $this->provider->queueRequest(
            'POST',
            $this->provider->queueUrl('/batches'),
            self::body($model, $requests),
            true,
        );
    }

    /**
     * A created batch, or the reason there is not one.
     *
     * @return array<string,mixed>
     */
    private function accept(HttpResult $res): array
    {
        $batch = $this->assertQueue($res, 'the batch submission', $this->provider->queueUrl('/batches'));

        $id = trim((string)($batch['id'] ?? ''));
        if ($id === '') {
            // 202 Accepted means the batch was persisted and queued for
            // validation, and its id is the whole of what CourseForge gets to
            // keep. Without one the submission is unrecoverable.
            throw HttpException::badRequest(
                $this->provider->label() . ' accepted the batch but returned no id, so it could never be polled.',
                ['uncertain' => true],
            );
        }
        $batch['id'] = $id;

        return $batch;
    }

    /* -------------------------------------------------------------- reading */

    /**
     * One batch object. The same call answers "where is it" and "what did it say".
     *
     * Always on the long timeout: a running batch answers with a dozen fields,
     * but the poll that first sees it finished receives every result inline,
     * and that is a whole course.
     *
     * @return array<string,mixed>
     */
    private function read(string $id): array
    {
        // Ids look like batch-1794949632-xDGJ..., but they came off the wire,
        // so they are encoded rather than trusted into a path.
        $url = $this->provider->queueUrl('/batches/' . rawurlencode($id));
        $res = $this->provider->queueRequest('GET', $url, null, true);

        return $this->assertQueue($res, 'the batch status', $url);
    }

    /**
     * Every row of one finished batch, through the paged results route.
     *
     * The route answers in pages of at most 4 MiB, follows an opaque cursor
     * that is stable across retries, and answers 400 for a batch type it does
     * not serve - which here means there is nothing more to read, not that
     * anything failed. A 409 means the batch is still settling and is raised,
     * so the run stays open and the next poll asks again.
     *
     * @return Generator<string,BatchItemResult>
     */
    private function pages(string $id): Generator
    {
        $base = $this->provider->queueUrl('/batches/' . rawurlencode($id) . '/results') . '?limit=' . self::PAGE_ROWS;
        $cursor = '';

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $url = $base . ($cursor !== '' ? '&cursor=' . rawurlencode($cursor) : '');
            $res = $this->provider->queueRequest('GET', $url, null, true);
            if ($page === 0 && $res->status === 400) {
                return;
            }
            $body = $this->assertQueue($res, 'the batch results', $url);

            foreach ((array)($body['data'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $result = $this->readRow($row);
                if ($result !== null) {
                    yield $result->customId => $result;
                }
            }

            $next = trim((string)($body['next_cursor'] ?? ''));
            if (empty($body['has_more']) || $next === '') {
                return;
            }
            $cursor = $next;
        }
    }

    /**
     * Whether a finished batch has answers that its status response left out.
     *
     * @param array<string,mixed> $batch
     */
    private static function answeredWithoutRows(array $batch): bool
    {
        $status = strtolower(trim((string)($batch['status'] ?? '')));
        if (!in_array($status, ['completed', 'expired', 'cancelled', 'canceled'], true)) {
            return false;
        }
        $counts = is_array($batch['request_counts'] ?? null) ? $batch['request_counts'] : [];

        return (int)($counts['completed'] ?? 0) + (int)($counts['failed'] ?? 0) > 0
            || $status === 'completed';
    }

    /**
     * One row of the results array.
     *
     * It can fail in three unrelated ways and only the first is obvious.
     * `error` is set when the request never produced a response at all. A
     * populated `response` with a non-2xx `status_code` is a per-request
     * rejection inside an HTTP 200 download - the batch succeeded and this one
     * line did not. And a `status_code` of 200 still proves nothing on
     * OpenRouter, where a failure that happened after the model started
     * producing arrives as a successful response with an error in the body.
     *
     * @param array<string,mixed> $row
     */
    private function readRow(array $row): ?BatchItemResult
    {
        $customId = trim((string)($row['custom_id'] ?? ''));
        if ($customId === '') {
            return null;
        }

        // Exactly one of `response` and `error` is populated per result.
        $error = $row['error'] ?? null;
        if (is_array($error) && $error !== []) {
            return BatchItemResult::failed($customId, self::itemStatus($error), $error);
        }
        if (is_string($error) && trim($error) !== '') {
            return BatchItemResult::failed($customId, BatchItemResult::ERRORED, ['message' => trim($error)]);
        }

        $response = is_array($row['response'] ?? null) ? $row['response'] : [];
        $status = (int)($response['status_code'] ?? 0);
        $body = is_array($response['body'] ?? null) ? $response['body'] : [];
        // usage carries `cost` as well as the token counts, and a queued run is
        // the only place the accounting for a whole course is reported.
        $usage = is_array($body['usage'] ?? null) ? $body['usage'] : null;

        if ($status !== 0 && ($status < 200 || $status >= 300)) {
            $envelope = is_array($body['error'] ?? null) ? $body['error'] : ['message' => 'HTTP ' . $status . '.'];
            return BatchItemResult::failed($customId, BatchItemResult::ERRORED, $envelope, $status, $usage);
        }

        // The status is deliberately not carried past this point. It is a 200 -
        // that is the whole problem with this branch - and prefixing the
        // operator's error line with "HTTP 200" would read as a contradiction
        // while telling them nothing they can act on.
        $failure = OpenRouterProvider::completionFailure($body);
        if ($failure !== null) {
            return BatchItemResult::failed($customId, BatchItemResult::ERRORED, $failure, null, $usage);
        }

        // The same extraction chat() uses, so a queued page and a live one are
        // read out of the response by one piece of code rather than two.
        $text = $this->provider->batchText($body);
        if ($text === '') {
            return BatchItemResult::failed(
                $customId,
                BatchItemResult::ERRORED,
                ['message' => 'The model answered this page with no text at all.'],
                null,
                $usage,
            );
        }

        return BatchItemResult::ok($customId, $text, $usage);
    }

    /**
     * A row's error is typed beside its message (`error_type`), where Chat
     * Completions puts the same word under `metadata`; both are read.
     *
     * @param array<string,mixed> $error
     */
    private static function itemStatus(array $error): string
    {
        $code = strtolower(trim((string)(
            $error['error_type'] ?? $error['code'] ?? $error['metadata']['error_type'] ?? $error['type'] ?? ''
        )));

        return str_contains($code, 'expired') ? BatchItemResult::EXPIRED : BatchItemResult::ERRORED;
    }

    /**
     * The documented progression is validating, in_progress, finalizing,
     * completed, with failed, expired, cancelling and cancelled off to the
     * side - cancelled meaning the provider cancelled it, since there is no
     * route to ask. An unrecognised word counts as work still in progress:
     * calling it finished would write every page off as unanswered, and the
     * word itself travels back untouched for the operator to read.
     */
    private static function state(string $remote): string
    {
        return match ($remote) {
            'validating' => BatchStatus::PENDING,
            'in_progress' => BatchStatus::RUNNING,
            'finalizing' => BatchStatus::FINALIZING,
            'completed' => BatchStatus::DONE,
            'failed' => BatchStatus::FAILED,
            'expired' => BatchStatus::EXPIRED,
            'cancelling', 'canceling' => BatchStatus::CANCELLING,
            'cancelled', 'canceled' => BatchStatus::CANCELLED,
            default => BatchStatus::RUNNING,
        };
    }

    /** @param array<int,string> $states */
    private static function combine(array $states): string
    {
        $states = array_values(array_unique($states));
        if ($states === []) {
            return BatchStatus::RUNNING;
        }
        if (count($states) === 1) {
            return $states[0];
        }

        foreach ([BatchStatus::PENDING, BatchStatus::RUNNING, BatchStatus::FINALIZING, BatchStatus::CANCELLING] as $open) {
            if (in_array($open, $states, true)) {
                return $open;
            }
        }
        foreach ([BatchStatus::DONE, BatchStatus::EXPIRED, BatchStatus::FAILED] as $ended) {
            if (in_array($ended, $states, true)) {
                return $ended;
            }
        }

        return BatchStatus::CANCELLED;
    }

    /* ------------------------------------------------------------ internals */

    /**
     * The latest `expires_at` any of these batches reported.
     *
     * Null when none of them carries the field at all, and also when one of
     * them carries it as null - which the API uses for a provider that
     * documents no hard expiry, and which therefore outranks every number.
     * False is never returned; the distinction a caller needs is only whether
     * there is a number.
     *
     * @param array<int,array<string,mixed>> $batches
     */
    private static function latestExpiry(array $batches): ?int
    {
        $latest = null;
        foreach ($batches as $batch) {
            if (!array_key_exists('expires_at', $batch)) {
                continue;
            }
            $at = self::timestamp($batch['expires_at']);
            if ($at === null) {
                return null;
            }
            $latest = max($latest ?? $at, $at);
        }

        return $latest;
    }

    /**
     * The deadline the handle carries: the longest documented window, or a
     * later one if a provider reported it. See LONGEST_WINDOW_SECONDS for why
     * it is not simply the deadline OpenRouter reported at submit.
     */
    private static function deadline(?int $reported, int $createdAt): int
    {
        return max($createdAt + self::LONGEST_WINDOW_SECONDS, $reported ?? 0);
    }

    /**
     * Every batch id this run stands behind.
     *
     * The handle's remote id comes first because that is the one written into
     * the run row and shown in the interface; the rest live in `ref`. A handle
     * stored before a submission ever spanned more than one batch carries only
     * the remote id, and keeps working unchanged.
     *
     * @return array<int,string>
     */
    private function batchIds(BatchHandle $handle): array
    {
        $ids = [];
        if (trim($handle->remoteId) !== '') {
            $ids[] = trim($handle->remoteId);
        }
        foreach ((array)($handle->ref[self::REF_IDS] ?? []) as $id) {
            if (is_string($id) && trim($id) !== '') {
                $ids[] = trim($id);
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            throw HttpException::unprocessable('This run has no OpenRouter batch id to look up.');
        }

        return $ids;
    }

    /**
     * @param array<int,array<string,mixed>> $batches
     * @return array<int,string>
     */
    private static function idsOf(array $batches): array
    {
        $ids = [];
        foreach ($batches as $batch) {
            $id = trim((string)($batch['id'] ?? ''));
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * A refusal for size, in either of the two ways it is reported.
     *
     * The typed vocabulary is the reliable half: OpenRouter's own guidance is
     * to switch on error_type rather than on the status, because the status is
     * lossy across the API skins it serves.
     */
    private static function tooLarge(HttpResult $res): bool
    {
        if ($res->status === 413) {
            return true;
        }
        $type = is_array($res->data)
            ? strtolower(trim((string)($res->data['error']['metadata']['error_type'] ?? '')))
            : '';

        return $type === 'payload_too_large';
    }

    /**
     * The one place a queue response is turned into something readable.
     *
     * @return array<string,mixed>
     */
    private function assertQueue(HttpResult $res, string $what, string $url): array
    {
        $label = $this->provider->label();

        if ($res->unreachable()) {
            throw HttpException::badRequest(
                $label . ': could not reach ' . $url . ' - ' . $res->error . '.',
                $res->trouble(),
            );
        }
        if ($res->truncated()) {
            throw HttpException::badRequest(
                $label . ': the connection dropped part way through ' . $what . ' (' . $url . ') - '
                . $res->error . '. Nothing was stored; try again.',
                $res->trouble(),
            );
        }

        // OpenRouter answers every route, an unknown one included, with a JSON
        // error envelope, and Http keeps no response headers, so the shape of
        // the body has to stand in for Content-Type. A body that will not
        // decode came from something in between - a proxy, a captive portal, a
        // route that moved - which is a different problem from a request the
        // queue rejected.
        if (!is_array($res->data)) {
            throw HttpException::badRequest(
                $label . ': ' . $what . ' at ' . $url . ' did not answer with JSON (HTTP ' . $res->status . '). '
                . $res->errorMessage(),
                // A 200 to a submission is a batch until somebody has looked.
                $res->ok() ? ['uncertain' => true] : $res->trouble(),
            );
        }

        // Only for a failure. A finished batch is the whole course, and putting
        // all of it into words to throw them away took as much memory again.
        $detail = $res->ok() ? '' : self::describe($res->data);

        if ($res->status === 401 || $res->status === 403) {
            // Without a key the gate answers "No cookie auth credentials
            // found", which reads as though a browser session were wanted. It
            // is not: a Bearer key is the credential here as everywhere else.
            throw HttpException::badRequest(
                $label . ' refused ' . $what . ' (HTTP ' . $res->status . '). Check the API key and its limits. '
                . $detail
            );
        }
        if ($res->status === 402) {
            throw HttpException::badRequest(
                $label . ' needs more credit for ' . $what . ' (HTTP 402). A submission is refused when its '
                . 'estimated cost exceeds the balance, and a finished batch withholds its results until the '
                . 'balance covers what it cost. Add credits and check again; nothing is run twice. ' . $detail
            );
        }
        if ($res->status === 409) {
            throw HttpException::badRequest(
                $label . ': the batch is still settling, so ' . $what . ' is not ready yet (HTTP 409). '
                . 'It is asked again with the next check.'
            );
        }
        if ($res->status === 410) {
            throw HttpException::badRequest(
                $label . ' no longer has ' . $what . ' (HTTP 410): stored results are deleted 30 days after '
                . 'they are written and cannot be fetched again.'
            );
        }
        if ($res->status === 429) {
            throw HttpException::badRequest(
                $label . ': rate limited during ' . $what . ' (HTTP 429) - too many submissions in a minute, '
                . 'or too many batches or requests in progress on this account. ' . $detail,
                $res->trouble(),
            );
        }
        if (!$res->ok()) {
            throw HttpException::badRequest(
                $label . ': ' . $what . ' failed (HTTP ' . $res->status . '): ' . $detail,
                $res->trouble(),
            );
        }

        return $res->data;
    }

    /** @param array<string,mixed> $body */
    private static function describe(array $body): string
    {
        $text = OpenRouterProvider::failureText($body['error'] ?? null);

        return $text !== '' ? $text : (HttpResult::envelope($body) ?: 'No reason was given.');
    }

    /** A unix second out of whatever the field turned out to hold. */
    private static function timestamp(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && trim($value) !== '') {
            $text = trim($value);
            if (ctype_digit($text)) {
                return (int)$text > 0 ? (int)$text : null;
            }
            $parsed = strtotime($text);
            return $parsed !== false ? $parsed : null;
        }

        return null;
    }
}
