<?php
declare(strict_types=1);

namespace CourseForge\Ai\Provider;

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchLimits;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\Batch\Driver\OpenRouterInlineBatch;
use CourseForge\Support\Config;
use CourseForge\Support\Http;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Runtime;
use Throwable;

/**
 * OpenRouter: one key in front of every vendor it fronts.
 *
 * The chat body is OpenAI's, which is why this sits on the preset driver and
 * restates none of it. Everything else about the endpoint is its own, and
 * three of those differences are the kind that produce a blank course page
 * rather than an error.
 *
 * The first and worst: a status code says almost nothing here. OpenRouter
 * commits the HTTP 200 as soon as the model it routed to starts producing, so
 * anything that goes wrong after that point - a rate limit two hops away, a
 * provider falling over mid-answer, a refusal - arrives as a successful
 * response with a top-level `error` object, or as a choice whose
 * `finish_reason` is `error`. Their own documented read order is error first,
 * finish_reason second, content last, and completionFailure() is that order
 * written down. It is used by chat() and by the batch driver alike, because a
 * queued page fails in exactly the same shapes as a live one.
 *
 * The second: the catalogue contains real model slugs ending in `:batch` -
 * ninety-six of them on 2026-11-30 - which collides head-on with CourseForge's
 * own convention that a `:batch` suffix means "send this through the queue".
 * The two readings happen to agree: `:batch` is a documented catalogue variant
 * that describes the queue's price, and the Batch API takes the plain slug and
 * resolves the `:batch` entry itself. So this adapter removes the ambiguity
 * rather than resolving it case by case: variants never enter the model
 * picker, a slug is split on its last colon, and what goes upstream is always
 * the plain one. The `:batch` twins are kept for two purposes - reading what
 * the queue actually costs rather than assuming it is half, and knowing which
 * models the queue takes at all, since one without a twin is answered 400.
 *
 * The third: the batch queue is not OpenAI's. It has lived at /api/v1/batches
 * in the published API since 2026-09-25 (it began as an undocumented beta under
 * /api/beta), takes its requests inline, hands the results back inside the
 * status response, cannot search the web and has no way to be cancelled - only
 * deleted once it has finished. All of that is in OpenRouterInlineBatch, and
 * the inherited file-upload lane is replaced whole.
 */
final class OpenRouterProvider extends OpenAiCompatibleProvider implements SearchCapable
{
    /**
     * OpenRouter's spec. Baked in rather than listed in the preset table
     * because an account of this kind is never anything else, and because the
     * queue below is not the one a preset would give it.
     */
    private const PRESET = [
        'label' => 'OpenRouter',
        'batch' => true,
        'window' => '24h',
        // `max_tokens` is marked deprecated in the chat schema in favour of
        // this one; both still set the same budget, and the queue's cost
        // estimate reads either.
        'max_tokens_field' => 'max_completion_tokens',
        'models_quirk' => 'Public (no auth), about 475 text-output models by default, pricing as strings in USD '
            . 'per single token (-1 on the routers), :free and :batch catalogue variants listed as entries of '
            . 'their own, and routing suffixes that are not listed at all.',
        'docs' => 'https://openrouter.ai/docs',
        'hint' => 'One key for every vendor OpenRouter fronts. Model ids carry the vendor prefix, '
            . 'as in anthropic/claude-opus-5.',
        'verified' => true,
    ];

    /**
     * Suffixes that are not a model of their own.
     *
     * OpenRouter documents two kinds. Catalogue variants are entries in the
     * model list with their own price and endpoints: `:free`, `:batch`, and the
     * deprecated `:thinking` and `:extended`. Routing variants are accepted on
     * any model and listed nowhere: `:nitro`, `:floor`, `:exacto`, and the
     * deprecated `:online`. None of them belongs in a picker: each is a variant
     * of an entry that is already in the list, and a dropdown offering eight
     * spellings of one model is worse than one offering the model. They stay
     * reachable by typing one into the model box, which is the only way to ask
     * for :free deliberately.
     */
    private const ROUTING_VARIANTS = [
        'batch', 'free', 'nitro', 'floor', 'online', 'thinking', 'extended', 'exacto',
    ];

    /** What a model's `endpoints` list says when it can be asked live. */
    private const CHAT_ENDPOINT = '/api/v1/chat/completions';

    /**
     * The queue publishes one bound - 200 MB of request body - and says the
     * request cap follows the upstream providers, differs between accounts and
     * is only ever stated in the 413 that enforces it. So these are a
     * deliberate guess rather than a limit, and both sit well inside what is
     * documented: the byte figure is about this process rather than about
     * OpenRouter - the whole submission is built as one PHP array and encoded
     * in a single pass, so a body near the 200 MB ceiling would exhaust the
     * memory limit long before it reached the wire. A chunk refused anyway is
     * halved once and resent.
     */
    private const BATCH_REQUESTS = 10000;
    private const BATCH_BYTES = 64 * BatchLimits::MEGABYTE;

    /**
     * Stored requests and results are deleted 30 days after each is written,
     * or sooner when the batch is deleted - which releaseBatch() now does once
     * the answers are home.
     */
    private const RETENTION_DAYS = 30;

    /** The one queue object, so a poll that reads a finished batch can hand it to the fetch that follows. */
    private ?OpenRouterInlineBatch $queue = null;

    /** @var array<string,array<string,mixed>>|null the annotated catalogue, built as a side effect of models() */
    private ?array $catalogue = null;

    public static function defaultBaseUrl(): string
    {
        return 'https://openrouter.ai/api/v1';
    }

    public function kind(): string
    {
        return Providers::OPENROUTER;
    }

    public function label(): string
    {
        return 'OpenRouter';
    }

    /**
     * There is one address and one shape, so nothing here depends on the
     * account beyond letting a user point at a mirror.
     *
     * @param array<string,mixed> $account
     */
    protected static function resolveSpec(array $account): PresetSpec
    {
        $baseUrl = rtrim(trim((string)($account['base_url'] ?? '')), '/');

        $row = self::PRESET;
        $row['base_url'] = $baseUrl !== '' ? $baseUrl : self::defaultBaseUrl();

        return PresetSpec::fromArray(Providers::OPENROUTER, $row);
    }

    /** OpenRouter always has the queue, so there is nothing to probe for. */
    public function supportsBatch(): bool
    {
        // The queue is always there; the only question is whether this account
        // can reach it. Answering true for an account with no key would have
        // the readiness check promise a batch run that 401s at submit.
        return $this->baseUrl !== '' && $this->apiKey !== '';
    }

    /**
     * The capability probe is answered without asking anybody.
     *
     * Probe looks for an OpenAI-shaped queue at {base}/batches and an upload
     * lane for it at {base}/files, and OpenRouter's is neither: its queue takes
     * the requests inline and has no use for an uploaded file, and its /files
     * route is a workspace store for documents, not a batch input lane. Running
     * the generic probe would judge an account against a shape it was never
     * going to have, and a badge that is wrong is worse than a badge that was
     * never earned.
     *
     * @return array{at:int,result:string,codes:array<string,int>,window:string,probe_ver:int,reason:string}
     */
    public function probe(): array
    {
        return [
            'at' => time(),
            'result' => Probe::YES,
            'codes' => ['models' => 0, 'batches' => 0, 'files' => 0, 'create' => 0],
            'window' => '24h',
            'probe_ver' => Probe::VERSION,
            'reason' => 'OpenRouter has its own inline batch queue at /api/v1/batches, which needs no probing '
                . 'and has no file upload lane to look for.',
        ];
    }

    public function batchLimits(): BatchLimits
    {
        return new BatchLimits(
            self::BATCH_REQUESTS,
            BatchLimits::affordable(self::BATCH_BYTES),
            null,
            '24h', // the only supported completion window; there is no flex option
            self::RETENTION_DAYS,
        );
    }

    /**
     * Bearer, plus the two headers that make the account's usage visible.
     *
     * HTTP-Referer is what OpenRouter identifies an application by: without it
     * there is no app page and no entry in the rankings, and the title header
     * creates nothing on its own. The key itself comes from the spec, which
     * omits the header entirely when there is no key - and that omission is
     * what lets the public model list be read by an account that has not been
     * given one yet.
     *
     * @return array<string,string>
     */
    protected function headers(): array
    {
        $headers = parent::headers();

        $site = trim((string)($this->account['site_url'] ?? ''));
        if ($site !== '') {
            $headers['HTTP-Referer'] = $site;
        }

        $title = trim((string)($this->account['site_name'] ?? ''));
        $title = $title !== '' ? $title : Config::str('app.name', 'CourseForge');
        $headers['X-OpenRouter-Title'] = $title;
        $headers['X-Title'] = $title; // the older spelling of the same header, still accepted

        return $headers;
    }

    /* --------------------------------------------------------------- models */

    /**
     * The catalogue, fetched without demanding a key.
     *
     * GET /api/v1/models needs no authentication whatsoever, and refusing to
     * list models until a key has been saved would make the picker useless on a
     * fresh account for no reason - so this fetches the rows itself rather than
     * going through the inherited path, which insists on a configured account.
     * Everything that does need the key still calls assertConfigured().
     *
     * @return string[]
     */
    public function models(): array
    {
        return $this->pickModels($this->catalogueRows());
    }

    /**
     * The picker: plain slugs that can be asked live.
     *
     * Every variant is left out, `:batch` included. That one matters beyond
     * tidiness - `anthropic/claude-opus-5:batch` is simultaneously a real
     * OpenRouter slug and CourseForge's own way of writing "queue this model",
     * and a picker that offers it invites the user to store a string whose
     * meaning depends on who reads it. The queue is turned on by the toggle
     * beside the field, and the plain slug is what goes up either way.
     *
     * An entry whose `endpoints` list leaves out chat completions is left out
     * too. Today that is exactly the `:batch` entries, which list only
     * /api/v1/batches - but it is the field that says so, and a model that is
     * only ever served through some other route would otherwise be offered for
     * a page it cannot write.
     *
     * @param array<int,mixed> $rows
     * @return string[]
     */
    protected function pickModels(array $rows): array
    {
        $this->catalogue = self::annotate($rows);

        $picker = [];
        foreach ($this->catalogue as $id => $info) {
            if ($info['variant'] === '' && $info['chat'] === true) {
                $picker[] = $id;
            }
        }
        sort($picker, SORT_NATURAL | SORT_FLAG_CASE);

        if ($picker === []) {
            throw HttpException::badRequest('OpenRouter answered, but its catalogue held no plain model ids.');
        }

        return $picker;
    }

    /**
     * The models the queue takes: the ones with a `:batch` twin.
     *
     * The twin is the documented test - "a model with no batch variant returns
     * 400" - so this is no longer only evidence about pricing. The interface
     * still treats a missing entry as a warning rather than a block, and
     * submitBatch() refuses such a model before the queue does, with a sentence
     * that says why.
     *
     * @return string[]
     */
    public function batchModels(): array
    {
        $batchable = [];
        foreach ($this->catalogue() as $id => $info) {
            if ($info['variant'] === '' && $info['batch'] === true) {
                $batchable[] = $id;
            }
        }
        sort($batchable, SORT_NATURAL | SORT_FLAG_CASE);

        return $batchable;
    }

    /**
     * The whole live catalogue, annotated, keyed by slug.
     *
     * Every entry carries what a cost estimate and a deprecation warning need:
     * prices as floats in USD per single token, the context window, the output
     * cap, and - on a plain slug whose `:batch` twin exists - what the same
     * work costs through the queue. That last pair is read rather than
     * calculated, on purpose. The discount is usually exactly half, but on
     * 2026-11-30 a fifth of the twins were priced otherwise - from a seventh of
     * the live rate to slightly above it - and a twin can carry a different
     * context window as well, so a hardcoded 0.5 would quietly misprice a
     * course.
     *
     * `expires` is the other reason this is worth keeping: a non-null
     * expiration_date means the model is scheduled for removal, which is free
     * deprecation telemetry for a picker that would otherwise break silently.
     *
     * @return array<string,array<string,mixed>>
     */
    public function catalogue(): array
    {
        if ($this->catalogue === null) {
            $this->pickModels($this->catalogueRows());
        }

        return $this->catalogue ?? [];
    }

    /**
     * What the catalogue says about one model, by its plain slug.
     *
     * @return array<string,mixed>
     */
    public function modelInfo(string $model): array
    {
        $plain = self::plainSlug($model);
        foreach ($this->catalogue() as $id => $info) {
            if (strcasecmp((string)$id, $plain) === 0) {
                return $info;
            }
        }

        return [];
    }

    /* ---------------------------------------------------- reading an answer */

    /**
     * The failure inside a body that arrived as a success, or null.
     *
     * Read before the text on every completion this provider handles, live or
     * queued, because the status code was committed before the answer existed.
     * The order is OpenRouter's own: a top-level `error` first, then a choice
     * whose `finish_reason` is `error`, and only then the content. The two
     * stopping reasons are treated as failures too - a page cut off by the
     * output cap or halted by a content filter is not a page, and returning one
     * would leave half a lesson in the database looking finished.
     *
     * The envelope comes back as it arrived rather than flattened, so a batch
     * result can keep it and a caller can still tell a rate limit apart from an
     * invalid request.
     *
     * @param array<string,mixed> $body
     * @return array<string,mixed>|null
     */
    public static function completionFailure(array $body): ?array
    {
        $error = $body['error'] ?? null;
        if (is_array($error) && $error !== []) {
            return $error;
        }
        if (is_string($error) && trim($error) !== '') {
            return ['message' => trim($error)];
        }

        $choice = is_array($body['choices'][0] ?? null) ? $body['choices'][0] : [];
        if ($choice === []) {
            return null;
        }

        $finish = self::finishReason($body);
        $native = is_string($choice['native_finish_reason'] ?? null) ? trim($choice['native_finish_reason']) : '';

        if ($finish === 'error') {
            // A mid-answer failure carries its own error object beside the
            // partial content, and it is more specific than anything that could
            // be said here.
            $inner = is_array($choice['error'] ?? null) ? $choice['error'] : [];
            if ($inner !== []) {
                return $inner;
            }
            return [
                'code' => 'error',
                'message' => 'The upstream provider failed while it was producing this answer'
                    . ($native !== '' ? ' (' . $native . ')' : '') . '.',
            ];
        }

        if ($finish === 'length') {
            return [
                'code' => 'length',
                'message' => 'The answer was cut off by the output limit, so the page is incomplete. '
                    . 'Raise "Max tokens" for this slot, or shorten the brief.',
                'final' => true,
            ];
        }

        if ($finish === 'content_filter') {
            return [
                'code' => 'content_filter',
                'message' => 'The upstream provider blocked this answer'
                    . ($native !== '' ? ' (' . $native . ')' : '') . '.',
                'final' => true,
            ];
        }

        return null;
    }

    /**
     * One error envelope as a single line, for a person to read.
     *
     * `error_type` goes in front of the message because it is the stable
     * half: OpenRouter's typed vocabulary - context_length_exceeded,
     * provider_overloaded, payload_too_large - survives across the three API
     * skins it serves, while the status code and the upstream's own wording do
     * not. Chat Completions carries it in `metadata`; a batch result row
     * carries it beside the message. `provider_code` names the vendor behind
     * the failure where there is one, and is omitted on a 500, where the
     * message is masked anyway.
     */
    public static function failureText(mixed $envelope): string
    {
        if (is_string($envelope)) {
            return mb_substr(trim($envelope), 0, 400);
        }
        if (!is_array($envelope) || $envelope === []) {
            return '';
        }

        $message = trim((string)($envelope['message'] ?? ''));
        $type = trim((string)(
            $envelope['metadata']['error_type'] ?? $envelope['error_type'] ?? $envelope['type'] ?? $envelope['code'] ?? ''
        ));
        $provider = trim((string)($envelope['metadata']['provider_code'] ?? ''));

        if ($message === '') {
            $message = (string)(json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
        }
        if ($type !== '' && !str_starts_with(strtolower($message), strtolower($type))) {
            $message = $type . ': ' . $message;
        }
        if ($provider !== '') {
            $message .= ' (upstream: ' . $provider . ')';
        }

        return mb_substr(trim($message), 0, 400);
    }

    /* ---------------------------------------------------------------- batch */

    /**
     * Hands the run to the beta queue.
     *
     * @param array<int,BatchItemRequest> $items
     */
    public function submitBatch(array $items): BatchHandle
    {
        $this->assertConfigured();

        $items = array_values($items);
        if ($items === []) {
            throw HttpException::unprocessable('There is nothing to submit.');
        }

        // The model is a property of the batch rather than of its requests, and
        // it goes up plain: the queue is what halves the price, not a suffix on
        // the id.
        $model = self::plainSlug($items[0]->request->model);
        foreach ($items as $item) {
            if (self::plainSlug($item->request->model) !== $model) {
                throw HttpException::unprocessable(
                    'An OpenRouter batch carries one model for every request in it, and this run has more than one.'
                );
            }
        }
        $this->assertQueueModel($model);

        return $this->queue()->submit($items, $model);
    }

    public function pollBatch(BatchHandle $handle): BatchStatus
    {
        $this->assertConfigured();

        return $this->queue()->poll($handle);
    }

    /** @return iterable<string,BatchItemResult> */
    public function fetchBatchResults(BatchHandle $handle): iterable
    {
        $this->assertConfigured();

        return $this->queue()->fetch($handle);
    }

    /**
     * There is a route to ask since 2 December 2026, for the batches of some of
     * the vendors behind OpenRouter and for accounts it has been switched on
     * for. Nothing says beforehand whether this is one of them, so it is asked,
     * and cancelBatch() answers false where it is not.
     */
    public function canCancel(): bool
    {
        return true;
    }

    public function cancelBatch(BatchHandle $handle): bool
    {
        $this->assertConfigured();
        return $this->queue()->cancel($handle);
    }

    /**
     * Deletes the finished batches behind a run, once their answers are home.
     *
     * The requests went up inside the create body and the answers came back
     * inside the status response, so no file of ours was ever uploaded - but
     * OpenRouter keeps both on its side for thirty days, and a course is the
     * kind of text an operator may not want held anywhere for a month. The
     * batch driver only calls this after every answer has been written and
     * every unanswered page settled, which is the one moment a delete loses
     * nothing. Billing and usage records survive it; the batch itself does not.
     */
    public function releaseBatch(BatchHandle $handle): void
    {
        $this->assertConfigured();
        $this->queue()->release($handle);
    }

    /* ------------------------------------------- what the batch driver needs */

    /*
     * The queue lives under the account's own /api/v1 base URL, but it is not
     * the file lane's shape and it needs a longer timeout than batchRequest()
     * gives, because one GET can carry a whole course. These two are its whole
     * view of this provider, alongside batchBody(), batchText(), batchLimits()
     * and label().
     */

    /** An address on the batch queue, which sits directly under the base URL: {base}/batches. */
    public function queueUrl(string $path): string
    {
        return $this->url($path);
    }

    /**
     * One call against the queue, with the result handed back untouched.
     *
     * Which statuses matter is a question about that endpoint - a 413 is a
     * chunk to halve rather than an error to raise, a 409 on the results route
     * means "not yet" - and the driver is what knows the answers. The timeout
     * is chosen here rather than passed in: `$long` is every call that can
     * carry a whole course, which is the submission and any read of a batch
     * that may have finished, since a finished batch answers with every result
     * inline.
     *
     * @param array<string,mixed>|null $payload
     */
    public function queueRequest(string $method, string $url, ?array $payload = null, bool $long = false): HttpResult
    {
        $this->assertConfigured();

        try {
            // follow: false, for the same reason every other provider call does
            // it - a redirect must never replay the key at wherever it points.
            return Http::json(
                $method,
                $url,
                $this->headers(),
                $payload,
                $long ? $this->chatTimeout() : $this->metaTimeout(),
                false,
            );
        } catch (Throwable $e) {
            throw HttpException::badRequest(
                $this->label() . ': the request to ' . $url . ' crashed - ' . $e->getMessage()
            );
        }
    }

    /* ------------------------------------------------------------ internals */

    /** Every request body, with the slug reduced to the one OpenRouter knows. */
    protected function payload(AiRequest $request): array
    {
        $payload = parent::payload($request);
        $payload['model'] = self::plainSlug((string)($payload['model'] ?? ''));

        // The web plugin rather than the `:online` suffix. They do the same
        // thing, but the suffix is a second way of writing a model id - and this
        // adapter already spends effort reducing model ids to the one form
        // OpenRouter knows, because `anthropic/claude-opus-5:batch` means
        // something to CourseForge and nothing to the endpoint. A plugin is a
        // field, which cannot collide with any of that.
        //
        // Both are deprecated in favour of the `openrouter:web_search` server
        // tool, which lets the model decide how often to search. The plugin is
        // kept for now on purpose: it runs in front of any model, while a tool
        // only helps a model that can call tools, and the server tools are
        // still marked beta. The move is a change of this one block.
        //
        // The page's cap is `max_uses` - how many searches - and never
        // `max_results`, which is how many results one search returns. The
        // plugin searches once on its own engine, where the cap has nothing to
        // limit, and hands the cap to the models that search natively, which is
        // where an uncapped page could otherwise search as often as it liked.
        if ($request->research) {
            $plugin = ['id' => 'web'];
            if ($request->maxSearches > 0) {
                $plugin['max_uses'] = $request->maxSearches;
            }
            $payload['plugins'] = [$plugin];
        }

        // One field for every upstream that can think; OpenRouter translates it
        // and leaves it out for a model that has no such setting.
        if ($request->effort !== '') {
            $payload['reasoning'] = ['effort' => $request->effort];
        }

        // The prompt cache. OpenRouter passes each upstream's own caching
        // through, and routes requests that share a key to the provider that
        // served the last one - which is where that cache is warm. Claude only
        // caches behind an explicit marker, Gemini and Qwen honour one, and the
        // rest cache their prefix by themselves, so the markers go only where
        // they change something and the key goes everywhere.
        if ($request->hasContext()) {
            $payload['prompt_cache_key'] = $request->cacheKey();

            if (self::wantsCacheMarkers((string)$payload['model'])) {
                $parts = [];
                foreach ($request->systemParts() as $part) {
                    $parts[] = ['type' => 'text', 'text' => $part, 'cache_control' => ['type' => 'ephemeral']];
                }
                $payload['messages'][0] = ['role' => 'system', 'content' => $parts];

                // One marker behind the last of the earlier pages, which is as
                // far as the next page's request will be the same.
                if ($request->earlier !== []) {
                    $turn = array_map(static fn(string $text): array => ['type' => 'text', 'text' => $text], $request->userParts());
                    $turn[count($turn) - 2]['cache_control'] = ['type' => 'ephemeral'];
                    $payload['messages'][1]['content'] = $turn;
                }
            }
        }

        return $payload;
    }

    /**
     * One queued line: the live body, minus what the queue refuses.
     *
     * Two differences, both documented and both about the queue rather than
     * the model. OpenRouter's own web search - the plugin, the `:online`
     * suffix, `web_search_options` - is listed among what a batch does not
     * support, and a line that asks for it fails the whole batch rather than
     * that one page. So a queued page is written from what the model knows,
     * which is what searchNote() tells the person before they switch research
     * on. And Claude's cache markers ask for the one-hour lifetime, because the
     * lines of a batch are answered concurrently over an hour or more and
     * OpenRouter's own advice for a shared prefix in a batch is exactly that;
     * the five-minute default would be cold for most of the run. Only Claude
     * takes the field - Gemini's and Qwen's caches keep their own lifetimes.
     *
     * @return array<string,mixed>
     */
    public function batchBody(AiRequest $request): array
    {
        $body = parent::batchBody($request);
        unset($body['plugins'], $body['web_search_options']);

        if (self::vendorOf((string)($body['model'] ?? '')) === 'anthropic') {
            foreach ($body['messages'] ?? [] as $i => $message) {
                if (!is_array($message['content'] ?? null)) {
                    continue;
                }
                foreach ($message['content'] as $j => $part) {
                    if (is_array($part) && isset($part['cache_control'])) {
                        $body['messages'][$i]['content'][$j]['cache_control']['ttl'] = '1h';
                    }
                }
            }
        }

        return $body;
    }

    /* ------------------------------------------------------- SearchCapable */

    public function supportsSearch(): bool
    {
        return true;
    }

    public function searchesInQueue(): bool
    {
        return false;
    }

    /**
     * Empty: the plugin is OpenRouter's own, applied in front of whichever
     * upstream model is chosen, so it is not a property of the model.
     *
     * @return array<int,string>
     */
    public function searchModels(): array
    {
        return [];
    }

    public function searchNote(): string
    {
        return 'OpenRouter bills each search on top of the model\'s tokens: $0.007 per search on its own '
            . 'engine (up to 10 results), or the upstream\'s own price where the model searches natively. '
            . 'Its batch queue cannot search, so pages generated through the queue are written from what '
            . 'the model knows - generate them live to have them researched.';
    }

    /**
     * The 200-that-is-not check, on the way through chat().
     *
     * The inherited version reads the same two shapes and phrases them
     * generically; this one reads the typed error vocabulary that only
     * OpenRouter has, and adds the two stopping reasons that leave a page
     * half-written rather than empty - which the generic path cannot notice,
     * because there is text in the body.
     */
    protected function assertBodyOk(HttpResult $res): void
    {
        if (!is_array($res->data)) {
            return;
        }

        $failure = self::completionFailure($res->data);
        if ($failure !== null) {
            throw HttpException::badRequest(
                $this->label() . ' reported an error: ' . self::failureText($failure),
                $res->trouble() + (($failure['final'] ?? false) === true ? ['final' => true] : []),
            );
        }
    }

    /** Whether this upstream caches only, or best, behind an explicit `cache_control` marker. */
    private static function wantsCacheMarkers(string $slug): bool
    {
        return in_array(self::vendorOf($slug), ['anthropic', 'google', 'qwen'], true);
    }

    /**
     * The vendor half of a slug, lower-cased.
     *
     * A rolling alias such as `~anthropic/claude-sonnet-latest` carries a
     * tilde in front of the vendor, and it routes to the same upstream as the
     * pinned slug it points at, so it needs the same cache markers.
     */
    private static function vendorOf(string $slug): string
    {
        return strtolower(ltrim((string)strstr(trim($slug), '/', true), '~'));
    }

    /**
     * The slug OpenRouter is actually asked for.
     *
     * Split on the last colon, because the vendor prefix uses a slash and the
     * variant uses a colon - and only `:batch` is removed. The other variants
     * are genuine routing instructions: `:free` picks free-tier hosting,
     * `:nitro` sorts by throughput and can bill at a priority rate, so
     * stripping one would silently change what the user asked for. `:batch` is
     * the ambiguous one, and both of its readings end in the same place - the
     * plain slug, submitted to the Batch API, which resolves the `:batch`
     * entry itself.
     */
    private static function plainSlug(string $model): string
    {
        $model = trim($model);
        $colon = strrpos($model, ':');
        if ($colon === false) {
            return $model;
        }

        return strtolower(substr($model, $colon + 1)) === 'batch'
            ? rtrim(substr($model, 0, $colon))
            : $model;
    }

    /** The routing variant a slug ends in, or an empty string. */
    private static function variantOf(string $id): string
    {
        $colon = strrpos($id, ':');
        if ($colon === false) {
            return '';
        }
        $suffix = strtolower(substr($id, $colon + 1));

        return in_array($suffix, self::ROUTING_VARIANTS, true) ? $suffix : '';
    }

    /**
     * The model list turned into the annotated catalogue.
     *
     * @param array<int,mixed> $rows
     * @return array<string,array<string,mixed>>
     */
    private static function annotate(array $rows): array
    {
        $entries = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string)($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }

            $variant = self::variantOf($id);
            // A row with no `endpoints` list is read as live-capable, which is
            // what every row was before the field existed.
            $routes = $row['endpoints'] ?? null;
            $entries[$id] = [
                'id' => $id,
                'base' => $variant !== '' ? substr($id, 0, -(strlen($variant) + 1)) : $id,
                'variant' => $variant,
                'chat' => !is_array($routes) || in_array(self::CHAT_ENDPOINT, $routes, true),
                'name' => trim((string)($row['name'] ?? $id)),
                'context' => (int)($row['context_length'] ?? 0),
                'max_output' => (int)($row['top_provider']['max_completion_tokens'] ?? 0),
                'prompt_usd' => self::price($row['pricing']['prompt'] ?? null),
                'completion_usd' => self::price($row['pricing']['completion'] ?? null),
                'batch' => false,
                'batch_prompt_usd' => null,
                'batch_completion_usd' => null,
                'batch_context' => null,
                'batch_ratio' => null,
                'expires' => trim((string)($row['expiration_date'] ?? '')),
            ];
        }

        foreach ($entries as $entry) {
            $base = (string)$entry['base'];
            if ($entry['variant'] !== 'batch' || !isset($entries[$base])) {
                continue;
            }

            $standard = (float)$entries[$base]['completion_usd'];
            $entries[$base]['batch'] = true;
            $entries[$base]['batch_prompt_usd'] = $entry['prompt_usd'];
            $entries[$base]['batch_completion_usd'] = $entry['completion_usd'];
            // The twin can carry a different context window as well, which is
            // the detail that catches out anyone assuming it is the same model
            // at half the price.
            $entries[$base]['batch_context'] = $entry['context'];
            $entries[$base]['batch_ratio'] = $standard > 0.0
                ? round((float)$entry['completion_usd'] / $standard, 3)
                : null;
        }

        return $entries;
    }

    /**
     * One price field.
     *
     * Every `pricing.*` value is a string in USD per SINGLE token - "0.000005"
     * is five dollars per million - and the strings are there to dodge float
     * precision rather than to be decorative. Reading one as a per-1K rate, the
     * habit every other provider's pricing page teaches, is out by a factor of
     * a thousand. floatval is accurate enough for an estimate, and bcmath is
     * not present on every host CourseForge runs on.
     */
    private static function price(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }
        if (!is_string($value) || trim($value) === '') {
            return 0.0;
        }

        return (float)trim($value);
    }

    /**
     * The raw model list, without demanding a key.
     *
     * @return array<int,mixed>
     */
    private function catalogueRows(): array
    {
        if ($this->baseUrl === '') {
            throw HttpException::unprocessable(
                'This OpenRouter account has no base URL (for example ' . self::defaultBaseUrl() . ').'
            );
        }
        if (preg_match('#^https?://#i', $this->baseUrl) !== 1) {
            throw HttpException::unprocessable(
                'The base URL must start with http:// or https:// - got "' . $this->baseUrl . '".'
            );
        }

        // No limit and no offset: pagination on this endpoint is opt-in, and
        // asking for neither returns the whole catalogue with links.next null,
        // so there is no cursor to follow and nothing to page through.
        $path = $this->spec->modelsPath;
        $url = $this->url($path);
        $res = $this->send('GET', $path, null, $this->metaTimeout());
        $this->assertOk($res, 'the model list', $url);
        $this->assertJson($res, 'the model list');

        $rows = is_array($res->data['data'] ?? null) ? $res->data['data'] : null;
        if ($rows === null) {
            throw HttpException::badRequest(
                'The OpenRouter model list came back without a list of models. Check the base URL of the account.'
            );
        }

        return $rows;
    }

    /**
     * Refuses a model the queue would refuse, with a sentence that says why.
     *
     * The queue answers 400 to a model it does not know and to one it knows
     * but has no batch variant of, and it says so only after the whole course
     * has been planned and encoded. The catalogue answers both questions for
     * nothing - it needs no key and no credit - so it is asked first, on every
     * submission. A model counts as queueable when its `:batch` twin is listed,
     * whether or not the plain slug is: three twins on 2026-11-30 stood alone,
     * with their live model already gone from the list.
     *
     * Only a catalogue that lists some twins at all is trusted to refuse for a
     * missing one: a list that comes back without any would mean the shape had
     * changed, not that the queue had closed. Only the queue is guarded this
     * way; a live request comes back in seconds and shows the same mistake
     * immediately.
     */
    private function assertQueueModel(string $model): void
    {
        try {
            $catalogue = $this->catalogue();
        } catch (Throwable $e) {
            // A catalogue that cannot be read right now is not a reason to
            // refuse work that would otherwise be accepted.
            Runtime::log('openrouter.catalogue', $e);
            return;
        }

        $known = false;
        $anyTwin = false;
        foreach ($catalogue as $id => $info) {
            if (($info['variant'] ?? '') === 'batch') {
                $anyTwin = true;
                if (strcasecmp((string)($info['base'] ?? ''), $model) === 0) {
                    return;
                }
            }
            if (strcasecmp((string)$id, $model) === 0) {
                $known = true;
            }
        }

        if (!$known) {
            throw HttpException::unprocessable(
                'OpenRouter has no model called "' . $model . '", so its batch queue would refuse the run. Fetch '
                . 'the model list and pick the id from it.'
            );
        }
        if ($anyTwin) {
            throw HttpException::unprocessable(
                'OpenRouter cannot queue "' . $model . '": only models with a batch variant go through its batch '
                . 'queue, and this one has none. Pick a model from openrouter.ai/models?variant=batch, or generate '
                . 'these pages live.'
            );
        }
    }

    private function queue(): OpenRouterInlineBatch
    {
        return $this->queue ??= new OpenRouterInlineBatch($this);
    }
}
