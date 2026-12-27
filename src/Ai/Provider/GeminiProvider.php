<?php
declare(strict_types=1);

namespace CourseForge\Ai\Provider;

use CourseForge\Ai\AiRequest;
use CourseForge\Ai\Batch\BatchHandle;
use CourseForge\Ai\Batch\BatchItemRequest;
use CourseForge\Ai\Batch\BatchItemResult;
use CourseForge\Ai\Batch\BatchLimits;
use CourseForge\Ai\Batch\BatchStatus;
use CourseForge\Ai\Batch\Driver\GeminiLroBatch;
use CourseForge\Ai\Batch\JsonlChunker;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;
use CourseForge\Support\Runtime;
use CourseForge\Support\Text;
use RuntimeException;

/**
 * Google's Gemini Developer API, the native `generateContent` surface.
 *
 * Nothing about this endpoint is OpenAI-shaped, which is why it gets a class
 * rather than a preset. The model id lives in the URL path instead of the body,
 * authentication is an `x-goog-api-key` header, the conversation is
 * `contents[].parts[]` with the roles `user` and `model`, there is no `system`
 * role at all - the system prompt is a top-level `systemInstruction` object -
 * and everything to do with sampling or length is nested inside
 * `generationConfig` under different names. The answer comes back in
 * `candidates[]`, not `choices[]`.
 *
 * The thing worth reading this file for, though, is how it fails. Gemini
 * reports most of its refusals at HTTP 200: a prompt the safety layer rejected
 * comes back as a 200 with no `candidates` key whatsoever and a
 * `promptFeedback.blockReason`, and an answer that ran into the output cap or
 * that the model stopped reciting comes back as a 200 with a `finishReason` of
 * MAX_TOKENS or RECITATION and text that is missing or cut off mid-sentence.
 * RECITATION in particular is a real and frequent outcome for long-form
 * educational prose, which is precisely what CourseForge asks for. Every one of
 * those paths throws here. A course page that is blank, or that stops halfway
 * through a sentence, is a far worse outcome than a run that stopped and said
 * why, and a caller cannot tell the two apart from an empty string.
 *
 * A note on keys, last checked 2026-11-30. Google rejects unrestricted standard
 * keys (and since 2026-05-07 blocks unrestricted ones left dormant), while
 * standard keys with explicit restrictions keep working, and every key AI
 * Studio has created since 2026-05-28 is a service-account-bound "auth key"
 * with an `AQ.` prefix, sent the same way in `x-goog-api-key`. Developers
 * still report those keys answering 401 ACCESS_TOKEN_TYPE_UNSUPPORTED on
 * `generateContent`, and a key Google does not recognise at all is a 400
 * INVALID_ARGUMENT with the reason API_KEY_INVALID rather than a 401. Because
 * of that, this class never collapses a Gemini 4xx into "authentication
 * failed": describeFailure() hands the operator Google's own error envelope
 * verbatim - status, numeric code, every `reason` in `details[]` - because
 * that envelope is the only thing that distinguishes a wrong key from a key
 * type the endpoint will not take.
 *
 * It is offered in the account picker as beta for the same reason.
 *
 * Google's documentation now calls `generateContent` the legacy surface and
 * points new work at the Interactions API. It is still fully supported, and
 * it stays the surface here for one decisive reason: the Batch API, which is
 * half the point of this adapter, exists only on `generateContent`.
 */
final class GeminiProvider extends HttpProvider implements BatchCapable, SearchCapable
{
    /** The account kind stored in a profile, and the key Providers maps to this class. */
    public const KIND = 'gemini';

    private const LABEL = 'Google Gemini';

    /**
     * The models the Batch API accepts.
     *
     * A hardcoded list, and unavoidably so: `GET /v1beta/models` says nothing
     * about batch support. That fact lives only on the per-model documentation
     * pages, so there is no runtime source to read and this is seeded from the
     * design brief instead. It is intersected with the live listing whenever
     * models() has been called, so a model the account cannot see never reaches
     * the picker, and matching is by prefix so a dated or "-latest" variant of
     * a listed family still counts.
     */
    private const BATCH_MODELS = [
        'gemini-helium',
        'gemini-4-neon',
        'gemini-4-hydrogen',
        'gemini-4-carbon',
        // Deprecated on 2026-12-01; since 2026-12-15 Google routes it to
        // gemini-4-carbon at Carbon rates, and new projects cannot call it.
        // Kept for profiles saved before then, like the Flash models below.
        'gemini-4-argon',
        'gemini-3.8-flash',
        // Deprecated on 2026-10-08; Google routes requests that name them to
        // 3.8 and 3.6. Kept because a profile saved before then still names
        // them, and refusing the run would be stricter than Google is.
        'gemini-3.7-flash',
        'gemini-3.5-flash',
        'gemini-3.6-flash',
        'gemini-3.5-flash-lite',
        'gemini-3.1-flash-lite',
        'gemini-3.1-pro-preview',
        // Deprecated on 2026-11-02 and routed to gemini-3.8-flash, at 3.8 Flash
        // prices, from 2026-12-01. Kept for the same reason as the two above.
        'gemini-2.5-pro',
    ];

    /**
     * Variants of a batch-capable family that cannot write a course page.
     *
     * The allowlist matches by prefix so that a dated or "-latest" id still
     * counts, and a prefix match alone would also admit gemini-3.8-flash-tts
     * or gemini-3.8-flash-lite-tts - speech models that list generateContent
     * among their methods and would answer a page brief with audio or not at
     * all. A queued run discovers that a day later, so they are kept out here.
     */
    private const NOT_TEXT = '/-(?:tts|image|live|native-audio|transcribe|embedding|robotics|computer-use)(?:-|$)/';

    /**
     * The inline submission ceiling. The alternative 2 GB file lane is not
     * built - see GeminiLroBatch for why the resumable upload it requires
     * cannot be driven through Support\Http.
     */
    private const INLINE_MAX_BYTES = 20 * BatchLimits::MEGABYTE;

    /**
     * Google publishes no per-batch request count, so this number is derived
     * rather than quoted. The bound that binds is the 20 MB inline body, and a
     * CourseForge page prompt carries the whole course context with it and runs
     * to roughly 8 KB once it is JSON-encoded - which is where 2,500 comes
     * from, by the same arithmetic the design brief uses for OpenAI's 200 MB.
     * The exact test is still made on bytes at submit time; this number exists
     * so the run form can warn a person before they select a thousand pages too
     * many rather than after the prompts have all been built.
     */
    private const BATCH_MAX_REQUESTS = 2500;

    /**
     * The per-model "batch enqueued tokens" quota, summed across every active
     * batch job on the project. On Tier 1 (checked 2026-11-30) it is 3,000,000
     * for Gemini 4 Hydrogen, 3.8 Flash and 3.6 Flash, 5,000,000 for Carbon,
     * Argon, Neon and 3.1 Pro, and 10,000,000 for 3.5 Flash-Lite; the lowest is
     * used here because batchLimits() is not told which model is about to be
     * sent and a quota quoted too high is one nobody plans around.
     */
    private const BATCH_ENQUEUED_TOKENS = 3000000;

    /**
     * How many long-decode hops one live page may take before it is given up.
     *
     * A hop is at most 32,768 tokens (Gemini 4 Carbon and Argon over plain
     * REST) and the whole generation at most the 1,048,576-token window, so 32
     * hops is the most a legitimate generation can need. The margin is for a
     * hop that returns less than its cap; the bound itself exists so that a
     * continuation token which never stops coming cannot bill without end.
     */
    private const MAX_HOPS = 40;

    /** @var string[] the batch-capable subset, filled as a side effect of models() */
    private array $batchModels = [];

    private bool $listed = false;

    /** @var array<string,true> deprecation notices already logged this process */
    private static array $noticed = [];

    public static function defaultBaseUrl(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta';
    }

    public function kind(): string
    {
        return self::KIND;
    }

    public function label(): string
    {
        return self::LABEL;
    }

    /**
     * The row the Profiles picker should offer.
     *
     * It lives here rather than being written out inside Providers::catalogue()
     * because the beta warning and the account form belong to the same fact,
     * and a warning kept in a different file from the code it warns about goes
     * stale first.
     *
     * @return array{kind:string,label:string,base_url:string,needs_key:bool,batch:bool,beta:bool,hint:string}
     */
    public static function catalogueEntry(): array
    {
        return [
            'kind' => self::KIND,
            'label' => 'Google Gemini (beta)',
            'base_url' => self::defaultBaseUrl(),
            'needs_key' => true,
            'batch' => true,
            'beta' => true,
            'hint' => 'The native Gemini Developer API with an AI Studio key. Marked beta because Google refuses '
                . 'unrestricted standard keys and the auth keys AI Studio issues now are still being reported as '
                . 'refused on this endpoint - if a call fails, read the reply CourseForge shows you word for word '
                . 'before changing anything. The batch queue halves the price but needs the paid tier on almost '
                . 'every model, and a batch that has not finished within 48 hours expires with no results at all.',
        ];
    }

    public function supportsBatch(): bool
    {
        // True for the endpoint, which is all this can answer. The queue itself
        // is paid-tier only on almost every model (the 3.1 and 3.5 Flash-Lite
        // models are the exceptions the pricing page lists on 2026-11-30): a
        // free-tier key
        // is refused at submit, and that refusal reaches the operator with
        // Google's own wording rather than a guess made here.
        return true;
    }

    /**
     * No request-count cap is published, a 20 MB inline body, a per-model
     * enqueued-token quota, a 24 hour target and results kept for six weeks.
     *
     * The window is the one number here that is a promise rather than a limit,
     * and Gemini's is softer than everyone else's: 24 hours is a stated target,
     * while the hard fact is the 48 hour expiry that returns nothing. The six
     * weeks is the least certain figure of the five - see RETENTION_DAYS.
     */
    public function batchLimits(): BatchLimits
    {
        return new BatchLimits(
            self::BATCH_MAX_REQUESTS,
            BatchLimits::affordable(self::INLINE_MAX_BYTES),
            self::BATCH_ENQUEUED_TOKENS,
            '24h',
            GeminiLroBatch::RETENTION_DAYS,
        );
    }

    /**
     * Every path is anchored on a version segment, so the base URL is
     * normalised to end in exactly one `/v1beta` however it was typed.
     *
     * `v1beta` and not `v1`, even though Google's SDKs switched their default
     * to `v1` in November 2026: every REST example in the guides - batch,
     * long decode, grounding - is written against `v1beta`, explicit caching
     * exists only there, and it is the version this adapter's request and
     * response shapes were checked against. An SDK default is not a reason to
     * move a raw integration.
     */
    protected function normaliseBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        if ($url === '') {
            return '';
        }
        $url = (string)preg_replace('#/v1(beta\d*)?$#i', '', $url);
        return rtrim($url, '/') . '/v1beta';
    }

    /**
     * The complete header set, rebuilt for every single request.
     *
     * Completely, and never merged into whatever a previous call left behind.
     * Sending `Authorization: Bearer` to this host returns 401
     * ACCESS_TOKEN_TYPE_UNSUPPORTED even when a perfectly valid
     * `x-goog-api-key` is present alongside it - the Authorization header wins
     * and is parsed as an OAuth token - and the error text it produces points
     * nowhere near the cause. A leftover Authorization header from the OpenAI
     * or Anthropic path is therefore all it takes to make Gemini look broken,
     * which is why Support\Http is handed a fresh, complete header list on
     * every call and no cURL handle is ever reused across providers.
     *
     * @return array<string,string>
     */
    protected function headers(): array
    {
        return self::authHeaders($this->apiKey);
    }

    /** @return array<string,string> */
    public static function authHeaders(string $apiKey): array
    {
        return [
            'x-goog-api-key' => $apiKey,
            'Accept' => 'application/json',
        ];
    }

    /**
     * Every failed call, reported as Google phrased it.
     *
     * HttpProvider turns a 401 or 403 into "check the API key and its
     * permissions", which is the single most useless sentence anyone could be
     * given during the key migration described at the top of this file - it is
     * the same sentence for a revoked key, for a key of a type this endpoint no
     * longer accepts, and for a project without the API enabled. The raw
     * envelope separates them and nothing else does.
     */
    protected function assertOk(HttpResult $res, string $what, string $url = ''): void
    {
        if ($res->ok()) {
            return;
        }
        throw HttpException::badRequest(self::describeFailure($res, $what, $url, $this->apiKey), $res->trouble());
    }

    /* --------------------------------------------------------------- models */

    /** @return string[] */
    public function models(): array
    {
        $this->assertConfigured();

        $ids = [];
        $batch = [];
        $token = '';

        // 1000 is the documented maximum page size; the loop bound is a guard
        // against a nextPageToken that never empties, not an expected count.
        for ($page = 0; $page < 20; $page++) {
            $path = '/models?pageSize=1000' . ($token !== '' ? '&pageToken=' . rawurlencode($token) : '');
            $res = $this->send('GET', $path, null, $this->metaTimeout());
            $this->assertOk($res, 'the model list', $this->url($path));
            $this->assertJson($res, 'the model list');

            $data = is_array($res->data) ? $res->data : [];
            foreach ((array)($data['models'] ?? []) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                // Every name is returned fully qualified as models/gemini-x.
                // The picker and the URL path both want the bare id.
                $name = trim((string)($item['name'] ?? ''));
                $id = str_starts_with($name, 'models/') ? substr($name, 7) : $name;
                if ($id === '') {
                    continue;
                }

                // The REST field is supportedGenerationMethods. The Python and
                // Go SDKs surface the same data as supported_actions, which
                // does not exist in the raw JSON - looking for it finds
                // nothing and quietly empties the picker.
                $methods = array_map('strval', (array)($item['supportedGenerationMethods'] ?? []));
                if (!in_array('generateContent', $methods, true)) {
                    continue;
                }

                $ids[] = $id;
                if (self::batchAccepts($id)) {
                    $batch[] = $id;
                }
            }

            $token = trim((string)($data['nextPageToken'] ?? ''));
            if ($token === '') {
                break;
            }
        }

        if ($ids === []) {
            throw HttpException::badRequest(
                self::LABEL . ' answered, but listed no model that can generate content. '
                . 'Check that the key belongs to a project with the Generative Language API enabled.'
            );
        }

        sort($batch, SORT_NATURAL | SORT_FLAG_CASE);
        $this->batchModels = array_values(array_unique($batch));
        $this->listed = true;

        return self::collectModelIds($ids);
    }

    /**
     * @return string[] the allowlist, narrowed to what this account can see
     *                  once models() has been called
     */
    public function batchModels(): array
    {
        // Before the listing has been fetched there is nothing to narrow, and
        // returning an empty array would be read as "the provider did not say".
        // Here the provider is the only thing that ever says, so the seed is
        // returned instead.
        return $this->listed ? $this->batchModels : self::BATCH_MODELS;
    }

    /* ----------------------------------------------------------------- chat */

    /**
     * One page, in as many requests as Google asks for.
     *
     * Usually one. The Gemini 4 models cap a single request - 32,768 tokens
     * on Carbon and Argon over plain non-streaming REST, 65,536 on Neon and
     * Hydrogen - and when "Max tokens" is set above that cap, a request that
     * reaches it with budget left ends with finishReason CONTINUATION and a
     * `continuationToken`. Google calls this long decode. The next request is
     * the same body again with the token beside it - the same contents, the
     * same system instruction, the same generationConfig, and never the
     * partial text appended - and the answer is the text of every hop joined.
     * A hop spent entirely on thinking returns no text at all, which is
     * progress and not failure. Google's own SDKs run this loop by default;
     * over raw REST nothing does unless it is written here, and without it a
     * long page would be thrown away as an unrecognised stop.
     */
    public function chat(AiRequest $request): string
    {
        $this->assertConfigured();

        $model = self::modelSegment($request->model);
        $path = '/models/' . $model . ':generateContent';
        $payload = $this->payload($request);

        $text = '';
        $data = [];
        for ($hop = 1; ; $hop++) {
            $ask = fn(): HttpResult => $this->send('POST', $path, $payload, $this->chatTimeout());
            $res = $hop === 1 ? $ask() : $this->patiently($ask);
            $what = $hop === 1 ? 'the completion' : 'part ' . $hop . ' of the completion';
            $this->assertOk($res, $what, $this->url($path));
            $this->assertJson($res, $what);

            $data = is_array($res->data) ? $res->data : [];

            // Free deprecation telemetry: every response may carry the model's
            // own lifecycle stage and retirement date. Reading it here is
            // cheaper and far more timely than watching a documentation page.
            if ($hop === 1) {
                self::noteModelStatus($data, $model);
            }

            $token = self::continuationOf($data);
            if ($token === '') {
                break;
            }

            // Kept untrimmed: a hop can stop between two words, and trimming
            // each piece before joining them is how "the" and "cat" become
            // "thecat" in the middle of a page.
            $text .= self::rawText($data);

            if ($hop >= self::MAX_HOPS) {
                throw HttpException::badRequest(
                    self::LABEL . ': the answer was still asking to be continued after ' . self::MAX_HOPS
                    . ' requests, which is more than a whole 1M-token generation needs, so it was stopped and '
                    . 'nothing was stored. Lower "Max tokens" for this slot and run the page again.'
                );
            }

            // The latest token only: each one carries all the progress before
            // it, which is why the body is otherwise sent exactly as it was.
            $payload['continuationToken'] = $token;
        }

        // The whole point of this adapter. Gemini answers HTTP 200 to a blocked
        // prompt, to an answer cut off at the output cap and to one stopped for
        // reciting training data, and each of those would otherwise be stored
        // as a blank or half-written page with nothing to explain it. Only the
        // last hop can say how the generation ended; the earlier ones all said
        // CONTINUATION, which is why they reach this point at all.
        $why = self::rejection($data, $text);
        if ($why !== '') {
            throw HttpException::badRequest(self::LABEL . ': ' . $why, self::rejectedForGood($data) ? ['final' => true] : []);
        }

        return trim($text . self::rawText($data));
    }

    /**
     * Whether asking again would only buy the same rejection. RECITATION is not
     * one of these: the next answer is worded differently.
     *
     * @param array<string,mixed> $response
     */
    private static function rejectedForGood(array $response): bool
    {
        if (trim((string)($response['promptFeedback']['blockReason'] ?? '')) !== '') {
            return true;
        }
        $finish = strtoupper(trim((string)($response['candidates'][0]['finishReason'] ?? '')));
        return in_array($finish, ['MAX_TOKENS', 'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'LANGUAGE'], true);
    }

    /* ---------------------------------------------------------------- batch */

    /** @param array<int,BatchItemRequest> $items */
    public function submitBatch(array $items): BatchHandle
    {
        $this->assertConfigured();
        if ($items === []) {
            throw HttpException::unprocessable('There is nothing to submit.');
        }
        JsonlChunker::assertOne($this->batchLimits(), $items, self::LABEL);

        $model = '';
        $seen = [];
        $rows = [];

        foreach ($items as $item) {
            $id = trim($item->customId);
            self::assertCustomId($id);
            if (isset($seen[$id])) {
                throw HttpException::unprocessable(
                    'Two requests in this batch share the id "' . $id . '", and the answers are matched back by '
                    . 'nothing else.'
                );
            }
            $seen[$id] = true;

            // One batch, one model, because the model is in the URL rather than
            // in each request. Every other queue would accept a mixed
            // submission; this one has nowhere to put the second model.
            $segment = self::modelSegment($item->request->model);
            if ($model === '') {
                $model = $segment;
            } elseif ($model !== $segment) {
                throw HttpException::unprocessable(
                    self::LABEL . ' addresses a batch by model, so every request in one submission has to use the '
                    . 'same model - this one mixes "' . $model . '" with "' . $segment . '".'
                );
            }

            $rows[] = ['key' => $id, 'request' => $this->payload($item->request)];
        }

        // No count check here on purpose: Gemini publishes no request cap, and
        // the bound that decides is the 20 MB inline body, which the driver
        // measures exactly once the bodies have been built.
        return $this->batch()->submit($model, $rows);
    }

    public function pollBatch(BatchHandle $handle): BatchStatus
    {
        $this->assertConfigured();
        return $this->batch()->poll($handle);
    }

    /** @return iterable<string,BatchItemResult> */
    public function fetchBatchResults(BatchHandle $handle): iterable
    {
        $this->assertConfigured();
        return $this->batch()->fetch($handle);
    }

    public function canCancel(): bool
    {
        return true;
    }

    public function cancelBatch(BatchHandle $handle): bool
    {
        $this->assertConfigured();
        return $this->batch()->cancel($handle);
    }

    public function releaseBatch(BatchHandle $handle): void
    {
        $this->assertConfigured();
        $this->batch()->release($handle);
    }

    /**
     * The long-running-operation driver, built fresh per call.
     *
     * It is not a stored property because it holds no state worth keeping
     * between calls and because a provider is routinely constructed for a
     * single question about models. The timeouts differ by what is being done:
     * submitting, polling and cancelling are quick control-plane calls, while
     * downloading a results file is on the same footing as a generation.
     */
    private function batch(): GeminiLroBatch
    {
        return new GeminiLroBatch(
            $this->baseUrl,
            $this->apiKey,
            self::INLINE_MAX_BYTES,
            $this->metaTimeout(),
            $this->chatTimeout(),
        );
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
     * Empty: the models listing says nothing about grounding either, and the
     * tool is accepted across the current families.
     *
     * @return array<int,string>
     */
    public function searchModels(): array
    {
        return [];
    }

    /**
     * The bill, and the one thing about privacy that `store: false` cannot
     * change: Google keeps the prompt and answer of every grounded request for
     * 30 days to build the search results, and there is no setting that turns
     * that off (the "zero data retention" page, checked 2026-11-30). Someone
     * who chose Gemini because pages are not logged deserves to read that next
     * to the switch rather than discover it.
     */
    public function searchNote(): string
    {
        return 'From Gemini 3 on, grounding with Google Search is billed per search query, at $14 per 1,000 '
            . 'after 5,000 free a month, up to 1,500 a day. It is not available on the free tier, and Google '
            . 'keeps the prompt and answer of every searched page for 30 days whatever the logging setting says.';
    }

    /* ------------------------------------------------- the wire body, shared */

    /**
     * One GenerateContentRequest, as sent live and as embedded in a batch.
     *
     * Live and queued generation share this deliberately. A batch line is
     * byte-identical to the body of a live call, and the moment the two are
     * built in different places they start to differ in ways that only show up
     * a day later in half a course.
     *
     * @return array<string,mixed>
     */
    private function payload(AiRequest $request): array
    {
        $payload = [
            'contents' => [
                ['role' => 'user', 'parts' => array_map(
                    static fn(string $text): array => ['text' => $text],
                    $request->userParts()
                )],
            ],
            // Paid projects created on or after 2026-10-26 keep every
            // generateContent and batchGenerateContent request in AI Studio's
            // logs unless told otherwise, and the request-level field outranks
            // the project setting. Nothing here reads those logs, so a course
            // is not left on Google's side for up to 55 days. It is top-level
            // in the REST body - the SDKs show it inside their config object,
            // which is not where the wire puts it. It does not reach the
            // 30-day copy Google keeps of grounded requests; see searchNote().
            'store' => false,
        ];

        if ($request->systemParts() !== []) {
            // A Content object with parts, not a string, and it takes no role.
            // There is no system role in contents[] to put this in. The shared
            // course and chapter context are its first parts, which is what
            // implicit caching keys on: every page of a course opens with the
            // same few thousand tokens, and from the second page on Google
            // bills them at the cached rate without being asked.
            $payload['systemInstruction'] = ['parts' => array_map(
                static fn(string $part): array => ['text' => $part],
                $request->systemParts()
            )];
        }

        $config = [];
        if ($request->maxTokens > 0) {
            // Optional here, unlike Anthropic: omitting it means the model's
            // own default, which is 65,536 tokens on the Gemini 3 family and on
            // Gemini 4 Neon and Hydrogen, but 32,768 on Gemini 4 Carbon and
            // Argon over plain non-streaming REST - either is more room than a
            // course page needs. Thinking is spent from the same budget. A
            // value above the per-request cap turns on long decode, which
            // chat() follows hop by hop; Google's long-decode guide also says a
            // value between 32,768 and 65,536 on Carbon or Argon is refused
            // with a 400, so that refusal arrives in Google's own words.
            $config['maxOutputTokens'] = $request->maxTokens;
        }
        // Only where the word exists: 2.5 counts its thinking in tokens and
        // refuses a level. low, medium and high are the three that every
        // model since Gemini 3 takes.
        if ($request->effort !== '' && preg_match('/^(?:models\/)?gemini-(?:[3-9]|\d{2}|helium)/', trim($request->model)) === 1) {
            $config['thinkingConfig'] = ['thinkingLevel' => $request->effort];
        }
        if ($config !== []) {
            $payload['generationConfig'] = $config;
        }

        // Grounding with Google Search is a tool with an empty configuration
        // object - there is no per-request cap to set, which is why
        // maxSearches is not read here. The older googleSearchRetrieval spelling
        // belongs to the 1.5 family and is an error on everything current.
        if ($request->research) {
            $payload['tools'] = [['google_search' => new \stdClass()]];
        }

        // Four things are deliberately absent. `temperature` and the other
        // sampling parameters were deprecated on 2026-07-21: Gemini 3.6 and
        // newer and every Gemini 4 model ignore them with a deprecation
        // warning header, Google says they become a 400 in a future release,
        // and an out-of-range value is a 400 on Gemini 4 already - so the
        // slider does not apply to Gemini. `candidateCount` is unsupported on
        // Gemini 3 and 4. `safetySettings` default to off on 2.5 and later, so
        // sending them can only make the filters stricter than they already
        // are. `thinkingConfig` without anybody asking for it: the per-model
        // default - medium on Carbon, Argon and 3.8 Flash, high on Neon,
        // Hydrogen and Helium - is the right setting for prose and the one
        // that is never refused. When a course does ask, only a level goes
        // out, never `minimal`, which Gemini 4 and 3.8 Flash reject, nor a
        // `thinkingBudget`, which beside a level is a 400 on Gemini 4.

        return $payload;
    }

    /**
     * The model id as it goes into the URL path.
     *
     * Not rawurlencode: model ids are path segments here, and encoding one is
     * how a slash-bearing id becomes a 404 elsewhere in this codebase. A
     * character set is checked instead, which is the safe half of the same
     * concern - nothing reaches the URL that could climb out of the segment.
     */
    private static function modelSegment(string $model): string
    {
        $model = trim($model);
        if ($model === '') {
            throw HttpException::unprocessable('No model is selected for this request.');
        }
        // The model list writes every name as models/gemini-3.8-flash, and that
        // is what people paste back in.
        if (str_starts_with($model, 'models/')) {
            $model = substr($model, 7);
        }
        if (preg_match('#^[A-Za-z0-9._-]+$#', $model) !== 1) {
            throw HttpException::unprocessable(
                '"' . $model . '" is not a ' . self::LABEL . ' model id. It should look like gemini-3.8-flash.'
            );
        }
        return $model;
    }

    /** Whether the hardcoded batch allowlist covers this id. */
    private static function batchAccepts(string $model): bool
    {
        $model = strtolower(trim($model));
        if (preg_match(self::NOT_TEXT, $model) === 1) {
            return false;
        }
        foreach (self::BATCH_MODELS as $allowed) {
            if ($model === $allowed || str_starts_with($model, $allowed . '-')) {
                return true;
            }
        }
        return false;
    }

    private static function assertCustomId(string $id): void
    {
        // Google documents no character set for metadata.key, so the house rule
        // applies: an id has to satisfy every provider at once, and Anthropic's
        // is the narrowest. The value is echoed back verbatim and is the only
        // thing that matches an answer to a page.
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) !== 1) {
            throw HttpException::unprocessable(
                'A batch id must be 1-64 letters, digits, hyphens or underscores - got "' . $id . '".'
            );
        }
    }

    /* ------------------------------------------------- reading a 200 that failed */

    /**
     * The answer text out of one GenerateContentResponse.
     *
     * `parts` is an array of typed blocks and not a text field with extra
     * decoration. Thought summaries arrive in that same array flagged
     * `"thought": true`, so on a thinking model `parts[0]` is the reasoning and
     * not the answer; blocks carrying inline data or a function call have no
     * `text` key at all. Every part that is not plain answer text is skipped
     * rather than rejected, because the union grows with each release.
     *
     * Only the first candidate is read, which is not a guess: `candidateCount`
     * is unsupported on Gemini 3 and 4, so there is exactly one.
     *
     * @param array<string,mixed> $response
     */
    public static function readText(array $response): string
    {
        return trim(self::rawText($response));
    }

    /**
     * The same text, untrimmed, for joining long-decode hops.
     *
     * @param array<string,mixed> $response
     */
    private static function rawText(array $response): string
    {
        $parts = $response['candidates'][0]['content']['parts'] ?? null;
        if (!is_array($parts)) {
            return '';
        }

        $out = [];
        foreach ($parts as $part) {
            if (!is_array($part) || !empty($part['thought']) || !is_string($part['text'] ?? null)) {
                continue;
            }
            $out[] = $part['text'];
        }
        return implode('', $out);
    }

    /**
     * The token to continue with, or '' when this response is the last.
     *
     * Both halves are required. MAX_TOKENS carries a token too - it is how a
     * caller would resume with a higher limit - but that is a decision about
     * money for the person who set the limit, not something to do silently,
     * so only CONTINUATION is followed. A CONTINUATION that arrives without a
     * token cannot be followed either, and falls through to rejection().
     *
     * @param array<string,mixed> $response
     */
    private static function continuationOf(array $response): string
    {
        $candidate = $response['candidates'][0] ?? null;
        if (!is_array($candidate)) {
            return '';
        }
        if (strtoupper(trim((string)($candidate['finishReason'] ?? ''))) !== 'CONTINUATION') {
            return '';
        }
        $token = $candidate['continuationToken'] ?? '';
        return is_string($token) ? trim($token) : '';
    }

    /**
     * Why this response must not be written to a page, or '' when it may.
     *
     * The one function that both the live path and the batch path ask, because
     * a batch line is the same GenerateContentResponse the live call returns
     * and the two must not disagree about what counts as an answer.
     *
     * Three failures hide behind HTTP 200 and each is checked here. A prompt
     * the safety layer rejected produces no `candidates` key at all, which is
     * documented behaviour and the reason `candidates[0]` can never be assumed
     * to exist. A `finishReason` other than STOP means the text is partial: at
     * the output cap the page stops mid-sentence, and under RECITATION the
     * model stopped because the answer was tracking its training data too
     * closely - a genuine and common outcome for long educational prose, which
     * is exactly the workload here. Whatever text arrived alongside those is
     * discarded on purpose; half a page stored as though it were whole is the
     * failure this adapter exists to prevent.
     *
     * `$prior` is the text earlier long-decode hops already delivered. It only
     * matters to the "no text at all" check: the last hop of a long generation
     * can legitimately finish with little or nothing of its own.
     *
     * @param array<string,mixed> $response
     */
    public static function rejection(array $response, string $prior = ''): string
    {
        $candidates = $response['candidates'] ?? null;

        if (!is_array($candidates) || $candidates === []) {
            $reason = strtoupper(trim((string)($response['promptFeedback']['blockReason'] ?? '')));
            $detail = trim((string)($response['promptFeedback']['blockReasonMessage'] ?? ''));
            if ($reason !== '') {
                return 'the prompt was refused before the model saw it (blockReason=' . $reason . ')'
                    . ($detail !== '' ? ' - ' . mb_substr($detail, 0, 200) : '')
                    . '. Nothing was generated and nothing was billed. Rephrase the page brief or the course '
                    . 'context and run it again.';
            }
            return 'the reply contained no candidates at all, which the API documents as a rejected prompt, '
                . 'and no blockReason came with it.';
        }

        $candidate = is_array($candidates[0] ?? null) ? $candidates[0] : [];
        $finish = strtoupper(trim((string)($candidate['finishReason'] ?? '')));
        $text = trim($prior . self::rawText($response));

        // Google's own sentence about why it stopped. Populated only alongside
        // a finishReason, and the most specific thing available for the rarer
        // reasons, so it is carried into every message below.
        $said = trim((string)($candidate['finishMessage'] ?? ''));
        $said = $said !== '' ? ' Google said: "' . mb_substr($said, 0, 300) . '".' : '';

        if ($finish !== '' && $finish !== 'STOP' && $finish !== 'STOP_SEQUENCE') {
            return match ($finish) {
                'MAX_TOKENS' => 'the answer ran into the output limit (finishReason=MAX_TOKENS), so the page '
                    . 'would have been stored cut off mid-sentence. Raise "Max tokens" for this slot, or set it '
                    . 'to 0 to use the model\'s own default (65,536 tokens on most models, 32,768 on Gemini 4 '
                    . 'Carbon and Argon). Thinking tokens are spent from the same budget, which is how a low limit '
                    . 'produces no text whatsoever; Google advises at least 32,768 on Gemini 4.' . $said,
                'CONTINUATION' => 'the model reached the single-request output cap with budget left and asked to '
                    . 'be continued (finishReason=CONTINUATION), but this answer could not be continued - a queued '
                    . 'request has no way to send the continuation back, and a live one needs the token that came '
                    . 'with it. Nothing was stored. For queued pages, keep "Max tokens" at or below the model\'s '
                    . 'per-request cap (32,768 on Gemini 4 Carbon and Argon, 65,536 otherwise), or write the page '
                    . 'live.' . $said,
                'RECITATION' => 'the model stopped because the answer was reproducing its training data too '
                    . 'closely (finishReason=RECITATION). This is a common outcome for long-form educational '
                    . 'writing rather than a sign of anything wrong: reword the page brief so it asks for the '
                    . 'material in your own framing, or split the page into smaller sections and run it again.'
                    . $said,
                'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'IMAGE_SAFETY', 'SPII' =>
                    'the answer was withheld by the safety filters (finishReason=' . $finish . '). Blocked '
                    . 'content is never returned, so there is nothing to salvage from this response; the '
                    . 'per-category ratings are in candidates[0].safetyRatings.' . $said,
                'LANGUAGE' => 'the model stopped because the request is in a language it does not support '
                    . '(finishReason=LANGUAGE). Check the course language in the profile.' . $said,
                default => 'the model stopped for a reason CourseForge does not recognise (finishReason='
                    . mb_substr($finish, 0, 60) . '). Anything other than STOP means the page is incomplete, so it was not '
                    . 'stored.' . $said,
            };
        }

        if ($text === '') {
            return 'the model reported a normal stop and returned no text at all.';
        }

        return '';
    }

    /**
     * Google's own words about a failed call, kept whole.
     *
     * Static, and shared with the batch driver, so that the two never describe
     * the same 401 differently. The summary line ahead of the envelope is a
     * convenience; the envelope is the evidence, and it is what the migration
     * warning at the top of this file asks the operator to read.
     *
     * The envelope, and not the body it came in. The base URL is typed by a
     * person, and quoting whatever answered at that address back to them -
     * an intranet page, a cloud metadata service - would make the account form
     * a way of reading things this server can reach and they cannot. That is
     * the rule HttpResult::errorMessage() keeps for every other provider. So
     * Google's `error` object is re-encoded whole, every code, status, reason
     * and detail in it, and anything that is not one is described, not shown.
     *
     * The key is passed in only to be removed: the legacy `?key=` form of this
     * API still routes, so a URL echoed back inside an error body is a real
     * place for a credential to end up in a log or on a screen.
     */
    public static function describeFailure(HttpResult $res, string $what, string $url, string $apiKey = ''): string
    {
        $where = $url !== '' ? ' (' . self::redact($url, $apiKey) . ')' : '';

        if ($res->unreachable()) {
            return self::LABEL . ': could not reach the endpoint' . $where . ' - ' . $res->error . '.';
        }
        if ($res->truncated()) {
            return self::LABEL . ': the connection dropped part way through ' . $what . $where
                . ' - ' . $res->error . '. Nothing was stored; try again.';
        }
        if ($res->status >= 300 && $res->status < 400) {
            return self::LABEL . ': the endpoint redirected' . $where . ' (HTTP ' . $res->status . '). '
                . 'The key travels in a header that cURL would replay to wherever the redirect points, so '
                . 'redirects are not followed here. Point the base URL at the address it redirects to.';
        }

        $data = is_array($res->data) ? $res->data : [];
        $error = is_array($data['error'] ?? null) ? $data['error'] : [];

        $status = trim((string)($error['status'] ?? ''));
        $code = $error['code'] ?? null;
        $message = trim((string)($error['message'] ?? ''));
        $reasons = self::reasons($error);

        $head = self::LABEL . ': ' . $what . ' failed (HTTP ' . $res->status
            . ($status !== '' ? ' ' . $status : '')
            . (is_numeric($code) ? ', code ' . (int)$code : '')
            . ($reasons !== '' ? ', reason ' . $reasons : '')
            . ')' . $where . '.';

        $evidence = $error !== []
            ? ' Google\'s reply, word for word: ' . self::redact(Text::snippet(
                (string)(json_encode(['error' => $error], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: ''),
                700
            ), $apiKey)
            : ' ' . self::redact($res->errorMessage(300), $apiKey);

        return $head
            . ($message !== '' ? ' ' . self::redact(mb_substr($message, 0, 400), $apiKey) : '')
            . self::migrationNote($res->status, $apiKey)
            . $evidence;
    }

    /* ------------------------------------------------------------ internals */

    /**
     * Every `reason` inside `error.details[]`, comma separated.
     *
     * This is where the answer usually is. A 401 whose message is "Expected
     * OAuth 2 access token" carries the reason ACCESS_TOKEN_TYPE_UNSUPPORTED,
     * and the reason names the actual problem while the message points at
     * something the caller never sent.
     *
     * @param array<string,mixed> $error
     */
    private static function reasons(array $error): string
    {
        $found = [];
        foreach ((array)($error['details'] ?? []) as $detail) {
            if (!is_array($detail)) {
                continue;
            }
            $reason = trim((string)($detail['reason'] ?? ''));
            if ($reason !== '' && !in_array($reason, $found, true)) {
                $found[] = $reason;
            }
        }
        return implode(', ', array_slice($found, 0, 4));
    }

    /**
     * The one piece of interpretation this adapter allows itself on a 4xx, and
     * it interprets nothing away: it adds the dated context an operator needs
     * and then defers to the raw reply above it.
     */
    private static function migrationNote(int $status, string $apiKey): string
    {
        if ($status !== 401 && $status !== 403) {
            return '';
        }

        // Only the documented shape of the key is named here, never any part of
        // its value.
        $form = match (true) {
            str_starts_with($apiKey, 'AQ.') => 'The account holds one of the new service-account-bound auth keys.',
            str_starts_with($apiKey, 'AIza') => 'The account holds a standard API key, which only works while it '
                . 'has explicit restrictions - restrict it to the Generative Language API, or create an auth key '
                . 'in AI Studio.',
            default => 'The key stored for this account is in neither of the two documented forms.',
        };

        return ' Google refuses unrestricted standard keys, and the auth keys AI Studio issues now have been '
            . 'reported answering exactly this way on generateContent. ' . $form
            . ' Read the reply below before changing anything - it is the only thing that tells a wrong key '
            . 'apart from a key type this endpoint will not take.';
    }

    /** Removes the key, and the legacy query form of it, from anything shown to a person. */
    private static function redact(string $text, string $apiKey): string
    {
        if (strlen($apiKey) >= 8) {
            $text = str_replace($apiKey, '[key removed]', $text);
        }
        return (string)preg_replace('/([?&]key=)[^&\s"]+/i', '$1[removed]', $text);
    }

    /**
     * Writes the model's own deprecation signal to the log, once per process.
     *
     * Every response may carry `modelStatus` with a lifecycle stage and a
     * retirement date. It costs nothing to read and it is the earliest warning
     * available that a model a profile depends on is going away - considerably
     * earlier, and more reliable, than noticing a documentation page changed.
     * The batch driver reads it from finished batch lines for the same reason,
     * which is why this is public: a queued run of several hundred pages is
     * exactly the job that would otherwise discover a retirement by failing.
     *
     * Runtime::log is the only log channel here and it takes a Throwable, so
     * the notice is wrapped in one. It is wrapped rather than thrown because a
     * deprecation warning must never fail a page that generated perfectly well.
     * The record is deduplicated per model and stage so that a five-hundred-page
     * run contributes one line rather than five hundred.
     *
     * @param array<string,mixed> $response
     */
    public static function noteModelStatus(array $response, string $model): void
    {
        $status = is_array($response['modelStatus'] ?? null) ? $response['modelStatus'] : [];
        if ($status === []) {
            return;
        }

        $stage = strtoupper(trim((string)($status['modelStage'] ?? '')));
        $stage = (string)preg_replace('/^MODEL_STAGE_/', '', $stage);
        $retires = trim((string)($status['retirementTime'] ?? ''));
        $message = trim((string)($status['message'] ?? ''));

        // STABLE is the answer for a healthy model and is not worth a line.
        if (($stage === '' || $stage === 'STABLE' || $stage === 'UNSPECIFIED') && $retires === '') {
            return;
        }

        $key = $model . '|' . $stage . '|' . $retires;
        if (isset(self::$noticed[$key])) {
            return;
        }
        self::$noticed[$key] = true;

        Runtime::log('gemini.model-status', new RuntimeException(
            $model . ' is reported by Google as ' . ($stage !== '' ? $stage : 'not stable')
            . ($retires !== '' ? ', retiring ' . $retires : '')
            . ($message !== '' ? ' - ' . mb_substr($message, 0, 300) : '') . '.'
        ));
    }

}
