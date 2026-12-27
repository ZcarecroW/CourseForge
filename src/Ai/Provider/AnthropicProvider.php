<?php
declare(strict_types=1);

namespace CourseForge\Ai\Provider;

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchLimits;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\Batch\Driver\AnthropicInlineBatch;
use CourseForge\Ai\Batch\JsonlChunker;
use CourseForge\Support\Config;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Meta;
use CourseForge\Support\Runtime;
use CourseForge\Support\Text;
use RuntimeException;
use Throwable;

/**
 * The native Anthropic Messages API.
 *
 * Four things make it genuinely different from an OpenAI-compatible endpoint,
 * and all four are handled here so the generators never see them:
 *
 *   - the system prompt is a top-level `system` field, not a message,
 *   - `max_tokens` is required and has no server-side default,
 *   - the answer is an array of typed blocks, and on the current models a
 *     `thinking` block arrives before the text one, so `content[0]` is the
 *     wrong thing to read,
 *   - there is no sampling parameter at all: on API version 2026-10-21 a
 *     `temperature`, `top_p` or `top_k` is a 400 on every model, so the
 *     profile's temperature slider does not apply to Claude.
 *
 * What differs between models is not decided here by name. The models endpoint
 * reports a `capabilities` object per model, and every gate in this class is
 * read out of it: whether the queue takes this model, and how large an output
 * it will produce. A list of model ids written today is wrong within a release
 * or two, and the way it fails is silent. The capability shape has outlived
 * several generations of model ids, so that is what is read, and the listing is
 * cached for a day so the cost of reading it is a database row rather than a
 * request.
 *
 * The other thing this class refuses to do is return a bad page. Anthropic
 * reports two failures at HTTP 200 - a refusal, and an answer cut off at the
 * output ceiling - and both used to arrive in CourseForge as an empty or
 * half-written page with nothing to say why. Every path that produces text goes
 * through readMessage(), which throws instead.
 *
 * The Message Batches queue answers the same prompts at half price within 24
 * hours, and the discount stacks with the prompt cache. The queue protocol
 * lives in AnthropicInlineBatch; what a request body looks like lives here.
 */
final class AnthropicProvider extends HttpProvider implements BatchCapable, SearchCapable
{
    /**
     * Required on every call, the model listing and the batch routes included.
     *
     * 2026-10-21 replaced 2023-06-01, the version the API launched with. What
     * it changed for CourseForge is one thing: sampling parameters are refused
     * on every model, where 2023-06-01 refused them only on the models that had
     * moved to adaptive thinking - which is every current one, so a course
     * written by a current model reads the same either way. The rest of the
     * version (documents in assistant turns, citations in user turns, the
     * Admin API fields) concerns requests this class does not make. A batch
     * submitted under the old version finishes under it.
     */
    private const VERSION = '2026-10-21';

    /**
     * The search tool every Claude model has ever taken: results go straight
     * into the context window. Used by the queue, and by any model the listing
     * does not say can do better.
     */
    private const SEARCH_TOOL = 'web_search_20250305';

    /**
     * The search tool that filters before it reads: the model runs code over
     * the results and only what is relevant reaches the context window, which
     * is where a searching page spends most of its input.
     *
     * Dynamic filtering arrived with `web_search_20260209`; this later version
     * adds `response_inclusion`, which is the only reason it is the one named.
     */
    private const FILTERED_SEARCH_TOOL = 'web_search_20260318';

    /** The beta that lets a declined request be retried on another model. */
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /**
     * How many times one page may be resumed after the API paused its search.
     * Each resume is a further paid request, so it is a retry limit like any
     * other; a page that needs more than this stops and says so.
     */
    private const MAX_RESUMES = 4;

    /** How long a fetched model listing stands before it is read again. */
    private const CATALOGUE_SECONDS = 86400;

    /**
     * The emergency seed: what an install with no route to /v1/models may pick.
     *
     * Three model ids, and deliberately not a catalogue. It is never merged
     * into a listing, never remembered as one, and never consulted by anything
     * in this class that gates a parameter - a model that came from here is a
     * model nothing is known about, which is the literal truth. The listing is
     * the source of truth everywhere else; this exists because the alternative
     * is a dead end, where an install that cannot reach the endpoint cannot
     * pick a model, so cannot save an account, so can never be told what is
     * wrong with it.
     */
    private const SEED = ['claude-haiku-5-5', 'claude-opus-5-6', 'claude-sonnet-5-6'];

    /** Whether the last models() call actually spoke to the endpoint. */
    private bool $reachedEndpoint = true;

    /** Why it did not, when it did not. */
    private string $whyNot = '';

    /**
     * Whether the model list just returned came from the endpoint or from SEED.
     *
     * @return array{reached:bool,why:string}
     */
    public function lastReach(): array
    {
        return ['reached' => $this->reachedEndpoint, 'why' => $this->whyNot];
    }

    /**
     * The shortest prefix worth putting a cache breakpoint behind.
     *
     * Roughly 500 tokens of English, which is the smallest cacheable prefix any
     * current model has; the older ones want up to 4,096. Below the model's own
     * minimum a breakpoint is not an error, it silently does nothing - so this
     * is not a safety check, it is a way of keeping the wire format plain for
     * the short prompts where caching could never have applied.
     */
    private const CACHE_MIN_BYTES = 2000;

    /** @var array<string,array<string,mixed>> lower-case model id => what the listing said about it */
    private array $catalogue = [];

    private bool $catalogueLoaded = false;

    /** Whether this instance has already been to the network for a fresh listing. */
    private bool $refreshed = false;

    /** Whether the last listing attempt failed because nothing answered at all. */
    private bool $listingUnreachable = false;

    private ?AnthropicInlineBatch $driver = null;

    /** @var string[] the betas the request being sent asks for */
    private array $betas = [];

    /** @var array<string,true> fallbacks already logged this process */
    private static array $noticed = [];

    /**
     * Account and model pairs whose 400 has already refused an optional extra
     * this process, so the next page is not sent to be refused again.
     *
     * A cron tick writes pages one after another in the same process, and
     * without this every one of them would make the same free but pointless
     * round trip first - on a model that takes no refusal fallback, or an
     * account that has turned code execution off, that is a second request for
     * every page of the course. It lasts one process and no longer: a setting
     * changed in the Console is picked up by the next tick, which is the right
     * lifetime for something that was only ever learned from an error.
     *
     * @var array<string,array<string,true>> extra ('fallback'|'filter') => key => true
     */
    private static array $refused = ['fallback' => [], 'filter' => []];

    public static function defaultBaseUrl(): string
    {
        return 'https://api.anthropic.com';
    }

    public function kind(): string
    {
        return Providers::ANTHROPIC;
    }

    public function label(): string
    {
        return 'Anthropic';
    }

    public function supportsBatch(): bool
    {
        return true;
    }

    /** The queue's own numbers: 100,000 requests or 256 MB, and 29 days to collect. */
    public function batchLimits(): BatchLimits
    {
        return AnthropicInlineBatch::limits();
    }

    /**
     * Anthropic paths all start at `/v1`, but people paste the base URL with
     * and without it. Both are accepted and mean the same endpoint.
     */
    protected function normaliseBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        return (string)preg_replace('#/v1$#i', '', $url);
    }

    /**
     * @return array<string,string>
     *
     * `anthropic-version` is mandatory on every endpoint this class touches,
     * the model listing and the batch routes included, and a missing one is the
     * single most common 400 against this API. It is set here, once, so no call
     * site can forget it - the batch driver is handed this same array.
     *
     * Nothing else belongs here permanently. `service_tier` is vestigial: batch
     * pricing comes from using the batch endpoint and there is no value that
     * asks for it. The `context-1m` and `extended-cache-ttl` beta flags are
     * retired - both behaviours are on by default now - and carrying a stale
     * beta header is how a working integration starts failing on a day nobody
     * deployed. So a beta is named only on the request that uses it, and post()
     * asks again without it when the API will not have it.
     */
    protected function headers(): array
    {
        $headers = [
            'x-api-key' => $this->apiKey,
            'anthropic-version' => self::VERSION,
        ];
        if ($this->betas !== []) {
            $headers['anthropic-beta'] = implode(',', $this->betas);
        }
        return $headers;
    }

    /* --------------------------------------------------------------- models */

    /**
     * Every model this key can use - or, when nothing can be reached at all,
     * the three ids that let an offline install finish configuring itself.
     *
     * The seed is offered for exactly one failure, and it is the one with no
     * other way out: the endpoint never answered. An endpoint that did answer
     * is a different situation with a different answer, and both of those still
     * raise. A refused key comes back through the error ladder with its own
     * status on it, and a listing that came back empty means the key reached a
     * workspace with no models in it - putting three ids in the picker there
     * would hide a real account problem behind a dropdown that looks healthy
     * and 404s on the first page of the course.
     *
     * @return string[]
     */
    public function models(): array
    {
        $this->assertConfigured();

        try {
            $catalogue = $this->fetchCatalogue();
        } catch (HttpException $e) {
            if (!$this->listingUnreachable) {
                throw $e;
            }
            // Logged rather than swallowed: the picker works from here on, and
            // the reason the real catalogue is missing has to be readable
            // somewhere.
            Runtime::log('anthropic.models', $e);

            // Remembered, because the same list means two different things
            // depending on how it was arrived at. As a model picker it is a
            // reasonable fallback; as an answer to "is this endpoint and key
            // right?" it is a lie, and check() asks.
            $this->reachedEndpoint = false;
            $this->whyNot = $e->getMessage();
            return self::SEED;
        }

        if ($catalogue === []) {
            throw HttpException::badRequest(
                'Anthropic answered, but returned no models. Check that the key belongs to an active workspace.'
            );
        }

        $this->remember($catalogue);

        return self::collectModelIds(array_column($catalogue, 'id'));
    }

    /**
     * The models the queue will take, straight from the listing.
     *
     * No allowlist is involved and none is needed: `capabilities.batch.supported`
     * is reported per model, which is the one provider that says so directly.
     *
     * @return string[]
     */
    public function batchModels(): array
    {
        $ids = [];
        foreach ($this->catalogue() as $record) {
            if (($record['batch'] ?? null) === true) {
                $ids[] = (string)$record['id'];
            }
        }
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);
        return $ids;
    }

    /* ----------------------------------------------------------------- chat */

    public function chat(AiRequest $request): string
    {
        $this->assertConfigured();
        $this->assertModel($request);

        $payload = $this->payload($request);
        $res = $this->post($payload);

        // A search that runs long comes back paused rather than finished. The
        // turn carries on when the paused content is sent back as it arrived,
        // so a page that has already paid for its searches is not thrown away
        // for it. The queue has no such second request, which is why
        // readMessage() still treats a pause as a failure.
        for ($resumes = 0; $resumes < self::MAX_RESUMES && self::isPaused($res); $resumes++) {
            $payload = self::resumed($payload, $res);
            $res = $this->patiently(function () use (&$payload): HttpResult {
                return $this->post($payload);
            });
        }

        $this->assertModelServed($res, $request->model);
        $this->assertOk($res, 'the completion', $this->url('/v1/messages'));
        $this->assertJson($res, 'the completion');

        $message = is_array($res->data) ? $res->data : [];
        self::noteFallback($message, $request->model);

        $read = self::readMessage($message);
        if ($read['problem'] !== '') {
            throw HttpException::badRequest($this->label() . ': ' . $read['problem'], $read['final'] ? ['final' => true] : []);
        }

        return $read['text'];
    }

    /**
     * One live Messages call, asked again without whatever a 400 blamed.
     *
     * Both things this can remove are optional extras a model or an account may
     * not have: the refusal fallback is a beta that not every model takes, and
     * the filtering search needs code execution, which an administrator can
     * turn off. Neither is worth losing a page over, and a 400 costs nothing,
     * so the page is asked for again in the plainest form that still does what
     * was requested. By reference so that a resumed turn keeps the shape the
     * API accepted, as it has to.
     *
     * Whatever is taken out is also remembered for the rest of the process
     * (see $refused), so the pages after this one are asked in the accepted
     * shape from the start. Both refusals are about the account and the model,
     * never about the page - a model with no fallback routing, or an account
     * where code execution is off or that has zero data retention, which the
     * filtering search is not eligible for.
     *
     * @param array<string,mixed> $payload
     */
    private function post(array &$payload): HttpResult
    {
        $this->betas = isset($payload['fallbacks']) ? [self::FALLBACK_BETA] : [];
        try {
            $res = $this->send('POST', '/v1/messages', $payload, $this->chatTimeout());
        } finally {
            $this->betas = [];
        }

        if ($res->status !== 400) {
            return $res;
        }

        $reason = strtolower($res->errorMessage(500));
        $refusal = $this->refusalKey((string)($payload['model'] ?? ''));
        $changed = false;

        if (isset($payload['fallbacks']) && str_contains($reason, 'fallback')) {
            unset($payload['fallbacks']);
            self::$refused['fallback'][$refusal] = true;
            $changed = true;
        }

        // Only on the opening request. A resumed turn has to carry the tools
        // its paused half ran with - the paused content can end on a search the
        // filtering tool started - so a 400 there is reported, not reshaped.
        $tool = $payload['tools'][0] ?? null;
        if (is_array($tool) && ($tool['type'] ?? '') === self::FILTERED_SEARCH_TOOL
            && count((array)($payload['messages'] ?? [])) === 1
            && (str_contains($reason, 'web_search') || str_contains($reason, 'code_execution')
                || str_contains($reason, 'allowed_callers'))) {
            $payload['tools'][0] = self::basicSearchTool((int)($tool['max_uses'] ?? 0));
            self::$refused['filter'][$refusal] = true;
            $changed = true;
        }

        return $changed ? $this->post($payload) : $res;
    }

    /** Which account and model a remembered refusal belongs to. */
    private function refusalKey(string $model): string
    {
        return $this->catalogueKey() . '|' . strtolower(trim($model));
    }

    /**
     * Says what a 404 naming the model means, which the API itself does not.
     *
     * A model that does not exist, one this workspace may not use and one that
     * has been retired all come back the same way - `not_found_error` with a
     * message that is just `model: <id>` - because the API will not say which
     * models exist to a caller who cannot use them. Read raw, that is an error
     * about a URL. The usual cause in a course that used to work is the third:
     * models retire on a published schedule, and a profile written a year ago
     * still names the one it was written for.
     */
    private function assertModelServed(HttpResult $res, string $model): void
    {
        if ($res->status !== 404 || !str_starts_with(strtolower($res->errorMessage(300)), 'model:')) {
            return;
        }
        throw HttpException::badRequest(
            $this->label() . ': this key cannot use the model "' . $model . '" (HTTP 404: '
            . $res->errorMessage(200) . '). It may be misspelt, not enabled for this workspace, or retired - '
            . 'Anthropic retires models on a published schedule. Pick a current model in the profile.'
        );
    }

    private static function isPaused(HttpResult $res): bool
    {
        return $res->ok() && is_array($res->data) && ($res->data['stop_reason'] ?? '') === 'pause_turn';
    }

    /**
     * The same request with the paused turn appended, ready to continue.
     *
     * Decoded a second time, as objects, because the content has to go back as
     * it arrived: the array form every other reader uses turns an empty `{}`
     * tool input into `[]`, and the API refuses a block that has changed.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function resumed(array $payload, HttpResult $res): array
    {
        $message = json_decode($res->raw);

        $payload['messages'][] = ['role' => 'assistant', 'content' => $message->content ?? []];

        // Present when the search ran through code execution; the continuation
        // has to land in the same container or the work so far is lost.
        $container = $message->container->id ?? null;
        if (is_string($container) && $container !== '') {
            $payload['container'] = $container;
        }

        return $payload;
    }

    /**
     * Writes a line when another model finished a page this one declined.
     *
     * The page is good and the run carries on, so it is a note and not an
     * error - but a course with one chapter written by a different model is
     * something its author may want to be able to find out. Once per process
     * and pair of models, so a long run contributes one line.
     *
     * @param array<string,mixed> $message
     */
    private static function noteFallback(array $message, string $requested): void
    {
        if (($message['stop_reason'] ?? '') === 'refusal') {
            return;
        }

        foreach ((array)($message['usage']['iterations'] ?? []) as $iteration) {
            if (!is_array($iteration) || ($iteration['type'] ?? '') !== 'fallback_message') {
                continue;
            }
            $served = (string)($message['model'] ?? 'another model');
            $key = $requested . '|' . $served;
            if (!isset(self::$noticed[$key])) {
                self::$noticed[$key] = true;
                Runtime::log('anthropic.fallback', new RuntimeException(
                    $requested . ' declined a request, so ' . $served . ' wrote that page instead.'
                ));
            }
            return;
        }
    }

    /* ---------------------------------------------------------------- batch */

    /** @param array<int,BatchItemRequest> $items */
    public function submitBatch(array $items): BatchHandle
    {
        $this->assertConfigured();
        JsonlChunker::assertOne($this->batchLimits(), $items, $this->label());

        $rows = [];
        foreach ($items as $item) {
            $this->assertModel($item->request);
            $this->assertQueueable($item->request->model);
            // max_tokens: 0 and stream are both rejected inside a batch, and
            // payload() never emits either.
            $rows[] = ['custom_id' => $item->customId, 'params' => $this->payload($item->request, true)];
        }

        return $this->driver()->submit($rows);
    }

    public function pollBatch(BatchHandle $handle): BatchStatus
    {
        $this->assertConfigured();
        return $this->driver()->poll($handle);
    }

    /** @return iterable<string,BatchItemResult> */
    public function fetchBatchResults(BatchHandle $handle): iterable
    {
        $this->assertConfigured();
        return $this->driver()->results($handle);
    }

    public function canCancel(): bool
    {
        return true;
    }

    public function cancelBatch(BatchHandle $handle): bool
    {
        $this->assertConfigured();
        return $this->driver()->cancel($handle);
    }

    /**
     * Nothing to release, on purpose.
     *
     * The requests were submitted inline, so there is no uploaded file sitting
     * at Anthropic costing anyone storage - the litter this call exists to
     * clear up on the file-based providers does not accumulate here. The batch
     * object itself could be deleted once processing has ended, and is not:
     * until CourseForge keeps its own copy of a results file, that object is
     * the only remaining copy of output somebody paid for, and it is kept for
     * 29 days for exactly this reason. Deleting it the instant the pages appear
     * to have been written would mean a storage failure discovered an hour
     * later has nothing left to be retried against.
     */
    public function releaseBatch(BatchHandle $handle): void
    {
    }

    /* ------------------------------------------------- reading a Message object */

    /**
     * The one place a Messages response is turned into a page, or refused.
     *
     * Public because the batch results file is made of these same objects, one
     * per line, and a queued page has to be judged by exactly the rules a live
     * one is. The alternative - the driver reading `content` itself - is how
     * the two paths drift until only one of them notices a refusal.
     *
     * `problem` is empty when the text can be stored, and otherwise says what
     * went wrong in the words the person who has to fix it needs. It is never
     * both: a truncated answer is a problem even though it has text in it,
     * because half a course page written into the database with no error beside
     * it is the failure that costs the most to find.
     *
     * `final` where the same request would only buy the same answer again.
     *
     * @param array<string,mixed> $message
     * @return array{text:string,problem:string,final:bool}
     */
    public static function readMessage(array $message): array
    {
        $stop = is_string($message['stop_reason'] ?? null) ? (string)$message['stop_reason'] : '';

        // Before the content array is touched. A refusal is a perfectly ordinary
        // HTTP 200 whose content carries no usable text, and branching on the
        // stop reason first is the only way it is ever seen.
        if ($stop === 'refusal') {
            // Declined by the model that was to stand in, because it was busy:
            // that one is worth asking again.
            $busy = is_string($message['stop_details']['recommended_model'] ?? null);
            return ['text' => '', 'problem' => self::refusal($message), 'final' => !$busy];
        }

        $text = self::extractText($message);

        if ($text === '') {
            return [
                'text' => '',
                'problem' => 'the answer contained no text' . self::because($stop) . '.',
                'final' => in_array($stop, ['max_tokens', 'model_context_window_exceeded'], true),
            ];
        }

        if ($stop === 'max_tokens') {
            return [
                'text' => '',
                'problem' => 'the answer was cut off at the output ceiling after '
                    . number_format(self::outputTokens($message)) . ' tokens (stop_reason=max_tokens). '
                    . 'Raise "Max tokens" for this slot - thinking tokens are drawn from the same ceiling, '
                    . 'and it is on by default on the current models.',
                'final' => true,
            ];
        }

        if ($stop === 'model_context_window_exceeded') {
            return [
                'text' => '',
                'problem' => 'the prompt and the requested output together do not fit this model\'s context '
                    . 'window (stop_reason=model_context_window_exceeded). Shorten the course context or '
                    . 'lower "Max tokens".',
                'final' => true,
            ];
        }

        // Reached by a queued page, which has no way to continue, and by a live
        // one that is still paused after every resume chat() will make.
        if ($stop === 'pause_turn') {
            return [
                'text' => '',
                'problem' => 'the model paused before finishing the answer (stop_reason=pause_turn), '
                    . 'so the page would have been stored half written. Generate this page live, or lower '
                    . 'the number of searches it may make.',
                'final' => true,
            ];
        }

        // A reason nobody has told this release about is no proof of a page.
        if (!in_array($stop, ['', 'end_turn', 'stop_sequence'], true)) {
            return [
                'text' => '',
                'problem' => 'the model stopped for a reason CourseForge does not know (stop_reason='
                    . mb_substr($stop, 0, 60) . '), so the page may be unfinished and was not stored.',
                'final' => false,
            ];
        }

        return ['text' => $text, 'problem' => '', 'final' => false];
    }

    /* ------------------------------------------------------------ internals */

    /**
     * One Messages request body.
     *
     * @return array<string,mixed>
     */
    private function payload(AiRequest $request, bool $queued = false): array
    {
        $payload = [
            'model' => $request->model,
            'max_tokens' => $this->maxTokens($request),
            'messages' => [['role' => 'user', 'content' => self::userTurn($request)]],
        ];

        if ($request->systemParts() !== []) {
            $payload['system'] = self::system($request, $queued);
        }

        // Searching is decided per model from the listing. Only an explicit
        // `false` keeps the tool off: a model the listing has nothing to say
        // about is asked to search, and answers from what it knows if it cannot.
        $record = $this->record($request->model) ?? [];
        $refusal = $this->refusalKey($request->model);
        if ($request->research && ($record['web_search'] ?? null) !== false) {
            // The filtering tool is live only. It is the cheaper one, but a
            // queued request that an account turns out not to allow is refused
            // a day later with nothing to retry; a live one is asked again.
            $payload['tools'] = [!$queued && ($record['filtered_search'] ?? null) === true
                && !isset(self::$refused['filter'][$refusal])
                ? self::filteredSearchTool($request->maxSearches)
                : self::basicSearchTool($request->maxSearches)];
        }

        // Only a level the listing says this model has: a model without the
        // setting - Haiku 4.5 is one - answers 400 to the field.
        if ($request->effort !== '' && in_array($request->effort, (array)($record['effort'] ?? []), true)) {
            $payload['output_config'] = ['effort' => $request->effort];
        }

        // A model can decline a page for what it is about - a security course
        // is the usual case. This has the API retry on the model Anthropic
        // recommends for that kind of refusal, in place of failing the page.
        // Never on a queued request, where the field errors the item. A model
        // with no fallback routing either refuses the field, which post()
        // remembers, or - Claude Haiku 5.5 - accepts it and leaves a declined
        // request declined, which costs nothing.
        if (!$queued && !isset(self::$refused['fallback'][$refusal])) {
            $payload['fallbacks'] = 'default';
        }

        // No `temperature`, `top_p` or `top_k`, whatever the profile says: on
        // 2026-10-21 any of them is a 400 on every model, live or queued, and a
        // queued one would only say so a day later. See VERSION.

        return $payload;
    }

    /**
     * The user's turn, with a breakpoint behind the earlier pages.
     *
     * One block per page and the breakpoint on the last of them. The next page
     * sends the same blocks and one more, and the API looks back from its
     * breakpoint for the longest prefix it has seen - which is everything the
     * request before it sent. Blocks joined into one text would be a new text
     * every time and never be read back.
     *
     * @return string|array<int,array<string,mixed>>
     */
    private static function userTurn(AiRequest $request): string|array
    {
        if ($request->earlier === []) {
            return $request->user;
        }
        $blocks = array_map(static fn(string $text): array => ['type' => 'text', 'text' => $text], $request->userParts());
        $blocks[count($blocks) - 2]['cache_control'] = ['type' => 'ephemeral'];
        return $blocks;
    }

    /** @return array<string,mixed> */
    private static function basicSearchTool(int $maxSearches): array
    {
        return self::capped(['type' => self::SEARCH_TOOL, 'name' => 'web_search'], $maxSearches);
    }

    /**
     * `response_inclusion` leaves out the raw results a filter already read,
     * which CourseForge would only discard - it keeps the page and nothing else.
     *
     * @return array<string,mixed>
     */
    private static function filteredSearchTool(int $maxSearches): array
    {
        return self::capped([
            'type' => self::FILTERED_SEARCH_TOOL,
            'name' => 'web_search',
            'response_inclusion' => 'excluded',
        ], $maxSearches);
    }

    /**
     * @param array<string,mixed> $tool
     * @return array<string,mixed>
     */
    private static function capped(array $tool, int $maxSearches): array
    {
        if ($maxSearches > 0) {
            $tool['max_uses'] = $maxSearches;
        }
        return $tool;
    }

    /**
     * The system field, with a cache breakpoint behind every part that repeats.
     *
     * A page request arrives as up to three parts: the course context (the map
     * and the research - identical for every page of the course), the chapter
     * context (identical for every page of the chapter), and the system text
     * (identical for every page whose content details match, which in a course
     * nobody has tuned page by page is all of them). Anthropic renders tools,
     * then system, then messages, and caches the prefix up to each breakpoint,
     * so one breakpoint per part means a page that shares only the course with
     * the previous one still reads the course from the cache, and a page in the
     * same chapter reads all three. Everything that differs per page - the
     * brief, its own tags, the neighbours already written - is in the user
     * turn, behind the last breakpoint, where it belongs.
     *
     * This replaced a single breakpoint on the system text alone, which looked
     * right and was not: the default page prompt put the page's own tags into
     * the system text, so with tagging on no two pages shared it, every page
     * paid the cache-write premium and none ever read the entry back - while
     * the outline, by far the largest part of the prompt and the same for every
     * page, sat in the user turn where it could never be cached.
     *
     * A request with no shared context gets no breakpoint at all. That is an
     * outline, a revision or a scope plan: sent once, so a cache entry written
     * for it is a quarter more on the input bill and never read back.
     *
     * The queued path asks for the one-hour lifetime rather than the default
     * five minutes because a batch is answered concurrently over an hour or
     * more, and a five-minute entry would be cold for most of it. Live
     * generation keeps the five-minute default, where each page refreshes the
     * entry for free as the run walks through the course.
     *
     * A part shorter than CACHE_MIN_BYTES is sent without a breakpoint of its
     * own; the next breakpoint still covers it, because the cache is a prefix.
     *
     * `output_config.effort` is sent only when a course decides it; without it
     * every model runs at its own default (medium on Claude Opus 5.6, Sonnet 5.6
     * and Haiku 5.5, high on Fable 5.2, as of December 2026). The value is
     * rendered into the prompt, so pages that ask for different efforts do not
     * share a cache entry - one more reason to decide it for the whole course.
     *
     * @return string|array<int,array<string,mixed>>
     */
    private static function system(AiRequest $request, bool $queued): string|array
    {
        if (!$request->hasContext()) {
            return $request->systemText();
        }

        $control = ['type' => 'ephemeral'];
        if ($queued) {
            $control['ttl'] = '1h';
        }

        // Anthropic allows four breakpoints. The parts are at most three, and
        // the fourth is the user's turn's - see userTurn().
        $blocks = [];
        $prefix = 0;
        foreach ($request->systemParts() as $part) {
            $block = ['type' => 'text', 'text' => $part];
            $prefix += strlen($part);
            if ($prefix >= self::CACHE_MIN_BYTES) {
                $block['cache_control'] = $control;
            }
            $blocks[] = $block;
        }
        return $blocks;
    }

    /**
     * Unlike OpenAI, there is no "let the provider decide" here: the field is
     * required. A slot left at 0 gets the configured default, and either is
     * held to whatever the model will actually produce - the listing reports
     * that as `max_tokens`, which is the output cap and not the context window.
     * The context window is `max_input_tokens`; there is no `context_window`
     * field on this API, and asking for more output than the model can give is
     * a 400 rather than a truncation.
     */
    private function maxTokens(AiRequest $request): int
    {
        $wanted = $request->maxTokens > 0
            ? $request->maxTokens
            : max(1, Config::int('app.anthropic_max_tokens', 16000));

        $cap = (int)($this->record($request->model)['max_tokens'] ?? 0);

        return $cap > 0 ? min($wanted, $cap) : $wanted;
    }

    private function assertModel(AiRequest $request): void
    {
        if (trim($request->model) === '') {
            throw HttpException::unprocessable('No model is selected for this request.');
        }
    }

    /**
     * Refuses a model the queue is known not to take, before a day is spent
     * finding out.
     *
     * Batch parameters are validated asynchronously: a submission Anthropic
     * cannot serve is accepted at the door and comes back as an errored result
     * when the batch ends, which can be 24 hours later. The listing knows the
     * answer now. Only an explicit `false` refuses - a model the listing has
     * nothing to say about is submitted, because being unable to look
     * something up is not evidence against it.
     */
    private function assertQueueable(string $model): void
    {
        if (($this->record($model)['batch'] ?? null) === false) {
            throw HttpException::unprocessable(
                'Anthropic does not accept "' . $model . '" through its batch queue. '
                . 'Pick a model the queue takes, or run this generation live.'
            );
        }
    }

    /* ------------------------------------------------------- SearchCapable */

    public function supportsSearch(): bool
    {
        return true;
    }

    public function searchesInQueue(): bool
    {
        return true;
    }

    /**
     * The models the listing says can search.
     *
     * `capabilities.server_tools.web_search` answers it per model. An empty
     * result means the listing did not say, which the interface reads as "any".
     *
     * @return array<int,string>
     */
    public function searchModels(): array
    {
        $ids = [];
        foreach ($this->catalogue() as $record) {
            if (($record['web_search'] ?? null) === true) {
                $ids[] = (string)$record['id'];
            }
        }
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);
        return $ids;
    }

    public function searchNote(): string
    {
        return 'Anthropic charges $10 per 1,000 searches, and what comes back is billed as input '
            . 'tokens on top. A 200-page course researching five times a page is a thousand searches.';
    }

    private function driver(): AnthropicInlineBatch
    {
        // The driver is given the provider's own error ladder rather than
        // growing a second one: a batch that is refused should read like every
        // other refusal from this account, down to the label.
        return $this->driver ??= new AnthropicInlineBatch(
            $this->baseUrl,
            $this->headers(),
            $this->assertOk(...),
            $this->metaTimeout(),
            $this->chatTimeout(),
        );
    }

    /* ------------------------------------------------- the capability listing */

    /**
     * What the models endpoint says, without insisting on an answer.
     *
     * Used by everything that gates a parameter, which means it runs in front
     * of every generation - so it must be cheap and it must not be able to stop
     * a page being written. A listing is read from the local cache when there
     * is a fresh one, fetched at most once per instance when there is not, and
     * a fetch that fails is logged and treated as "nothing is known": the
     * request then goes out with the configured output ceiling and the queue
     * check lets it through, because being unable to look something up is not
     * evidence against it.
     *
     * @return array<string,array<string,mixed>>
     */
    private function catalogue(): array
    {
        if ($this->catalogueLoaded) {
            return $this->catalogue;
        }

        $stored = $this->readCatalogue();
        if ($stored !== null) {
            $this->catalogue = $stored;
            $this->catalogueLoaded = true;
            return $this->catalogue;
        }

        return $this->refresh();
    }

    /**
     * What the listing says about one model.
     *
     * A model id the listing does not carry is looked for once more against a
     * freshly fetched listing, because the usual reason for a miss is a model
     * released since the cached copy was written - which is exactly the moment
     * a stale gating decision would be most wrong. The second look happens once
     * per instance and never again.
     *
     * Ids that are not listed verbatim are matched to the longest listed id
     * they extend, so a dated snapshot inherits the capabilities of the family
     * it belongs to - and the other way round for the older models, whose
     * listing carries only the dated snapshot (`claude-haiku-4-5-20251001`)
     * while profiles mostly name the alias (`claude-haiku-4-5`).
     *
     * @return array<string,mixed>|null
     */
    private function record(string $model): ?array
    {
        $model = strtolower(trim($model));
        if ($model === '') {
            return null;
        }

        $hit = self::match($this->catalogue(), $model);
        if ($hit !== null || $this->refreshed) {
            return $hit;
        }

        return self::match($this->refresh(), $model);
    }

    /**
     * @param array<string,array<string,mixed>> $catalogue
     * @return array<string,mixed>|null
     */
    private static function match(array $catalogue, string $model): ?array
    {
        if (isset($catalogue[$model])) {
            return $catalogue[$model];
        }

        $best = null;
        $length = 0;
        foreach ($catalogue as $id => $record) {
            // The trailing hyphen matters: it is what makes this "a variant of
            // that model" rather than "some id starting with those letters".
            if (str_starts_with($model, $id . '-') && strlen($id) > $length) {
                $best = $record;
                $length = strlen($id);
            }
        }
        if ($best !== null) {
            return $best;
        }

        // An alias of a dated snapshot: the listed id is the alias plus an
        // eight-digit date and nothing else. Only the date is allowed after
        // the hyphen, so `claude-opus-4` can never be read as
        // `claude-opus-4-5-20251101`. The newest date wins, which is what the
        // alias itself points at. Without this every page on an alias missed
        // the listing, went back to the network for a fresh copy on each new
        // instance, and was sent with no output cap read from it.
        $dated = '';
        foreach ($catalogue as $id => $record) {
            $id = (string)$id;
            if (str_starts_with($id, $model . '-') && preg_match('/^\d{8}$/', substr($id, strlen($model) + 1)) === 1
                && strcmp($id, $dated) > 0) {
                $dated = $id;
                $best = $record;
            }
        }
        return $best;
    }

    /**
     * Goes to the network for a listing, and never lets that be fatal.
     *
     * @return array<string,array<string,mixed>>
     */
    private function refresh(): array
    {
        $this->refreshed = true;
        $this->catalogueLoaded = true;

        try {
            $this->remember($this->fetchCatalogue());
        } catch (Throwable $e) {
            Runtime::log('anthropic.models', $e);
        }

        return $this->catalogue;
    }

    /**
     * The whole listing, distilled.
     *
     * @return array<string,array<string,mixed>>
     */
    private function fetchCatalogue(): array
    {
        $models = [];
        $after = '';

        // The list is paginated and newest-first; 1000 is the documented cap.
        for ($page = 0; $page < 20; $page++) {
            $query = '/v1/models?limit=1000' . ($after !== '' ? '&after_id=' . rawurlencode($after) : '');
            $res = $this->send('GET', $query, null, $this->metaTimeout());
            // Recorded before the error ladder turns it into an exception:
            // "nothing answered" is the one listing failure with a fallback
            // behind it, and once it is an exception it cannot be told apart
            // from "the key was refused".
            $this->listingUnreachable = $res->unreachable();
            $this->assertOk($res, 'the model list', $this->url($query));
            $this->assertJson($res, 'the model list');

            $items = is_array($res->data['data'] ?? null) ? $res->data['data'] : [];
            foreach ($items as $item) {
                if (!is_array($item) || !is_string($item['id'] ?? null) || trim($item['id']) === '') {
                    continue;
                }
                $id = trim($item['id']);
                $models[strtolower($id)] = self::distil($id, $item);
            }

            if (($res->data['has_more'] ?? false) !== true || !is_string($res->data['last_id'] ?? null)) {
                break;
            }
            $after = (string)$res->data['last_id'];
        }

        return $models;
    }

    /**
     * One model's row, reduced to the facts CourseForge gates on.
     *
     * Kept small deliberately, because it is written to a cache row and read
     * back on every generation. Three-valued on purpose: `null` means the
     * listing did not say, which is a different thing from `false`, and the
     * difference decides whether a submission is refused or merely allowed to
     * go and find out.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private static function distil(string $id, array $item): array
    {
        $capabilities = is_array($item['capabilities'] ?? null) ? $item['capabilities'] : [];
        $thinking = is_array($capabilities['thinking'] ?? null) ? $capabilities['thinking'] : [];
        $effort = is_array($capabilities['effort'] ?? null) ? $capabilities['effort'] : [];

        // The effort levels this model offers, which is what decides whether a
        // course's thinking effort is sent, and which kinds of thinking.
        $levels = [];
        if (($effort['supported'] ?? null) === true) {
            foreach (['low', 'medium', 'high', 'xhigh', 'max'] as $level) {
                if (isset($effort[$level]) && ($effort[$level]['supported'] ?? null) !== false) {
                    $levels[] = $level;
                }
            }
        }

        return [
            'id' => $id,
            'batch' => self::flag($capabilities['batch']['supported'] ?? null),
            'web_search' => self::flag($capabilities['server_tools']['web_search']['supported'] ?? null),
            // Named `code_execution` on the API, and it is the right thing to
            // read: it says whether code the model runs can call the request's
            // other tools, which is exactly what filtering a search does.
            'filtered_search' => self::flag($capabilities['code_execution']['supported'] ?? null),
            'thinking' => self::flag($thinking['supported'] ?? null),
            'legacy_thinking' => self::flag($thinking['types']['enabled']['supported'] ?? null),
            'effort' => $levels,
            // max_tokens is the OUTPUT cap and max_input_tokens is the context
            // window. There is no context_window field on this API, and reading
            // the two the other way round produces requests that are refused
            // for a reason the message does not explain.
            'max_tokens' => is_int($item['max_tokens'] ?? null) ? $item['max_tokens'] : 0,
            'max_input_tokens' => is_int($item['max_input_tokens'] ?? null) ? $item['max_input_tokens'] : 0,
        ];
    }

    private static function flag(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    /** @param array<string,array<string,mixed>> $catalogue */
    private function remember(array $catalogue): void
    {
        if ($catalogue === []) {
            return;
        }

        $this->catalogue = $catalogue;
        $this->catalogueLoaded = true;
        $this->refreshed = true;

        try {
            Meta::set($this->catalogueKey(), (string)json_encode(
                ['at' => time(), 'models' => $catalogue],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));
        } catch (Throwable $e) {
            // A cache that cannot be written costs one extra request per
            // process, which is not a reason to refuse to generate anything.
            Runtime::log('anthropic.models.cache', $e);
        }
    }

    /** @return array<string,array<string,mixed>>|null null when there is nothing usable and fresh */
    private function readCatalogue(): ?array
    {
        try {
            $raw = Meta::get($this->catalogueKey());
        } catch (Throwable $e) {
            Runtime::log('anthropic.models.cache', $e);
            return null;
        }
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        $at = (int)($decoded['at'] ?? 0);
        $models = $decoded['models'] ?? null;
        if (!is_array($models) || $models === [] || $at <= 0 || time() - $at > self::CATALOGUE_SECONDS) {
            return null;
        }

        $catalogue = [];
        foreach ($models as $id => $record) {
            if (is_array($record) && is_string($record['id'] ?? null)) {
                $catalogue[(string)$id] = $record;
            }
        }
        return $catalogue === [] ? null : $catalogue;
    }

    /**
     * Where one account's listing is cached.
     *
     * A hash of the endpoint and the key, never either of them: the meta table
     * is readable by anything that can read the database, and a credential has
     * no business being in a cache key. Two accounts on the same endpoint with
     * different keys can see different models, so the key has to cover both -
     * and a rotated key leaves a few stale kilobytes behind, which is
     * cheaper than anything that would clean them up.
     */
    private function catalogueKey(): string
    {
        return 'anthropic.models.' . Text::hash($this->baseUrl, $this->apiKey);
    }

    /* ------------------------------------------------- reading the blocks */

    /**
     * The assistant text out of one Message object.
     *
     * `content` is an array of typed blocks and the text is not reliably the
     * first of them: with adaptive thinking - on by default on the current
     * models - block zero is a `thinking` block whose `text` key does not
     * exist, so `content[0]['text']` reads as an empty page. Every block whose
     * type is not `text` is skipped rather than rejected, because the union
     * grows with every release.
     *
     * All text blocks are joined rather than only the first. A plain prose
     * answer is one block, but a cited one is split at every citation boundary,
     * and taking the first would store the opening paragraph as the whole page.
     *
     * @param array<string,mixed> $message
     */
    private static function extractText(array $message): string
    {
        $blocks = (array)($message['content'] ?? []);

        // With the search tool attached the answer is not the whole of the text.
        // The model narrates first - "I'll look up the current version" - then
        // the server tool runs, and only what follows the last result is the
        // page. Concatenating every text block would publish the narration as
        // the opening paragraph, which is the kind of thing nobody notices until
        // it is in BookStack.
        //
        // Everything before the last tool block is therefore dropped. With no
        // tool blocks at all - every request that does not research - the loop
        // below finds nothing and this is exactly what it was before. The
        // result blocks are matched by their ending because a filtered search
        // adds code execution's own, and the family grows with the tools.
        $lastTool = -1;
        foreach ($blocks as $index => $block) {
            $type = is_array($block) ? (string)($block['type'] ?? '') : '';
            if ($type === 'server_tool_use' || str_ends_with($type, '_tool_result')) {
                $lastTool = (int)$index;
            }
        }

        $parts = [];
        foreach ($blocks as $index => $block) {
            if ((int)$index <= $lastTool) {
                continue;
            }
            if (is_array($block) && ($block['type'] ?? '') === 'text' && is_string($block['text'] ?? null)) {
                $parts[] = $block['text'];
            }
        }
        return trim(implode('', $parts));
    }

    /**
     * A refusal, explained as far as the response explains it.
     *
     * `stop_details` is only populated for this stop reason, and carries the
     * category the model refused under and sometimes a sentence about it. Both
     * can be null on a perfectly ordinary refusal, so neither is relied on.
     *
     * Two categories get advice of their own, because the generic advice is
     * wrong for them. `reasoning_extraction` is a prompt that asks the model to
     * write its own reasoning into the answer - a "show your reasoning" line or
     * a scratchpad section in an edited prompt library - and no fallback model
     * is tried for it, so rewording the brief does nothing; the instruction has
     * to go. And `recommended_model` is only ever set when the fallback could
     * not run (its model was rate limited, say), which makes it the one case
     * where trying the same page again later is the right answer.
     *
     * @param array<string,mixed> $message
     */
    private static function refusal(array $message): string
    {
        $details = is_array($message['stop_details'] ?? null) ? $message['stop_details'] : [];
        $category = trim((string)($details['category'] ?? ''));
        $why = trim((string)($details['explanation'] ?? ''));
        $recommended = is_string($details['recommended_model'] ?? null) ? trim($details['recommended_model']) : '';

        if ($category === 'reasoning_extraction') {
            $advice = 'The prompt asks the model to write out its own reasoning (a "show your reasoning" instruction, '
                . 'a scratchpad or <thinking> section, a reasoning field), which current Claude models decline. '
                . 'Remove that instruction from the system prompt or the prompt library.';
        } elseif ($recommended !== '') {
            $advice = 'The fallback model could not take the request just then; Anthropic suggests retrying on '
                . $recommended . '. Try the page again later, or pick that model for it.';
        } else {
            $advice = 'Rewording the page brief or the system prompt is the only way past it.';
        }

        // The explanation is a sentence with its own full stop, and the message
        // adds one after it.
        return 'the model declined to answer this request (stop_reason=refusal'
            . ($category !== '' ? ', category ' . $category : '') . ')'
            . ($why !== '' ? ' - ' . rtrim(mb_substr($why, 0, 200), '. ') : '')
            . '. ' . $advice;
    }

    /** The stop reason as a parenthetical, for a message that already reads well without one. */
    private static function because(string $stop): string
    {
        return $stop !== '' ? ' (stop_reason=' . $stop . ')' : '';
    }

    /** @param array<string,mixed> $message */
    private static function outputTokens(array $message): int
    {
        return (int)($message['usage']['output_tokens'] ?? 0);
    }
}
