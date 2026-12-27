<?php
declare(strict_types=1);

namespace CourseForge\Ai\Provider;

use CourseForge\Ai\AiRequest;
use CourseForge\Support\HttpException;
use CourseForge\Support\HttpResult;

/**
 * OpenAI itself, and every endpoint that was configured before the preset
 * picker existed.
 *
 * The chat body needs no adapter at all - OpenAI is the reference
 * implementation of the shape the whole preset lane imitates, so this class
 * inherits it rather than restating it. That inheritance is the point: the
 * generic driver is exercised by the busiest provider on every single request
 * and cannot quietly stop working. What is added here are the four behaviours
 * that belong to OpenAI alone and would poison a driver that also has to serve
 * Ollama:
 *
 *   - `max_tokens` is a hard 400 on every reasoning model and has to become
 *     `max_completion_tokens`, decided from the model id because the model list
 *     carries no capability metadata to ask instead - and towards OpenAI
 *     itself the cap is always sent under that name, because `max_tokens` is
 *     deprecated there for every model and the newer name is accepted by all
 *     of them,
 *   - the same models reject `temperature`, `top_p`, the two penalties,
 *     `logit_bias` and `logprobs` outright rather than ignoring them, so those
 *     are stripped rather than sent,
 *   - a finished batch produces two result files, which the shared file driver
 *     already handles because Groq copied that part too,
 *   - `GET /v1/models` is unfiltered, unordered and mixes embeddings, audio,
 *     image, moderation and every fine-tune the organisation ever trained in
 *     with the chat models, so the picker needs a curated intersection rather
 *     than the raw list - plus the `shutdown_date` field, which is free
 *     deprecation telemetry and is surfaced as a badge rather than copied into
 *     a hardcoded table that would rot.
 *
 * Two kinds of request leave that shape. A live page that researches is one:
 * searching needs the Responses API on every model that is not search-tuned.
 * The other is any page for a model OpenAI serves on the Responses API and
 * nowhere else - the `-pro` models, the codex line - which /chat/completions
 * answers with an error rather than a page. chat() sends both there and reads
 * the answer back from its different envelope.
 *
 * The curation applies only when the endpoint really is OpenAI: api.openai.com,
 * or one of the regional hosts in front of it (eu.api.openai.com and the rest)
 * that OpenAI's data-residency projects are told to use. Every account written
 * before 4.0 has this class whatever it points at, because "OpenAI-compatible"
 * was the only kind there was, and filtering a Groq or an LM Studio catalogue
 * against OpenAI's own model names would empty the picker of the models the
 * user actually has.
 */
class OpenAiProvider extends OpenAiCompatibleProvider implements SearchCapable
{
    /**
     * The preset OpenAI would have if it were in the table.
     *
     * Baked in rather than listed there because OpenAI is not one gateway
     * choice among many - it is the shape every other row is a variation of -
     * and because the reasoning rules below have no representation in a table
     * of strings.
     */
    private const PRESET = [
        'label' => 'OpenAI',
        'batch' => true,
        'window' => '24h',
        'models_quirk' => 'Unfiltered, unordered, no capability metadata; carries shutdown_date.',
        'docs' => 'https://developers.openai.com/api/docs',
        'hint' => 'OpenAI itself, and any gateway that copies its API.',
        'verified' => true,
        // `max_tokens` is deprecated on OpenAI in favour of this, and refused
        // outright by every reasoning model; the newer name is taken by every
        // chat model, reasoning or not. A gateway reached through this class
        // keeps the old name - see resolveSpec().
        'max_tokens_field' => 'max_completion_tokens',
    ];

    /**
     * Reasoning models: gpt-5 and every generation after it, and the o-series.
     *
     * Matched on the id because there is nowhere else to look - unlike
     * Anthropic, OpenAI's model list reports no capabilities at all. What it
     * prevents is a hard 400, and chat() still retries once when a 400 blames a
     * parameter, so a model released after this line was written costs one
     * extra round trip rather than a lost page. A queued page has no such
     * retry, which is why the generation number is matched as a number: the
     * pattern used to say `gpt-5` literally, so the whole GPT-6 family was
     * hidden from the model picker and, typed in by hand, went out with
     * `max_tokens` and a temperature it refuses.
     */
    private const REASONING = '/^(gpt-([5-9]|[1-9]\d)|o[134])/i';

    /**
     * The first generation whose prompt cache is billed for writing, and can
     * therefore be told where to stop: gpt-5.6.
     *
     * From there a write costs a quarter more than an uncached token, and the
     * implicit cache point sits at the end of the prompt - so every page would
     * pay that quarter on its own brief, which no other request will ever read.
     * An explicit point after the shared course context writes only what the
     * next page reads back, at a tenth of the price. Earlier models charge
     * nothing to write and take no such field.
     */
    private const EXPLICIT_CACHE_FROM = [5, 6];

    /**
     * Whether a model takes the reasoning parameters and refuses the chat ones.
     *
     * The prefix alone is not enough: `gpt-5-chat-latest` and its versioned
     * siblings are the non-reasoning chat models of the gpt-5 family, and
     * they take temperature and max_tokens like gpt-4o did. Matched by prefix
     * they had their temperature stripped before the first request - silently,
     * because there was nothing left for the 400-retry to restore.
     */
    public static function isReasoning(string $model): bool
    {
        $model = strtolower(trim($model));
        if (preg_match(self::REASONING, $model) !== 1) {
            return false;
        }
        foreach (self::ALSO_CHAT as $ending) {
            if (str_ends_with($model, $ending)) {
                return false;
            }
        }
        return true;
    }

    /** Rejected outright by the reasoning models, not ignored. */
    private const REASONING_REJECTS = [
        'temperature',
        'top_p',
        'presence_penalty',
        'frequency_penalty',
        'logit_bias',
        'logprobs',
        'top_logprobs',
    ];

    /** The families worth writing a course with, out of an unfiltered list. */
    private const CHAT_MODELS = '/^(gpt-([5-9]|[1-9]\d)|gpt-4\.1|gpt-4o|o[134])/i';

    /**
     * Chat models whose ids the pattern above cannot describe, as id endings.
     *
     * `chat-latest` is both an ending and, since May 2026, a whole id: the
     * alias for whatever Instant model ChatGPT runs today. The versioned ones
     * (`gpt-5-chat-latest` to `gpt-5.3-chat-latest`) and `chatgpt-4o-latest`
     * have all been shut down, and an ending covers every one of them still
     * listed on an older key.
     */
    private const ALSO_CHAT = ['chat-latest', 'chatgpt-4o-latest'];

    /** Substrings that mark a non-text model the pattern would otherwise keep. */
    private const NOT_CHAT = [
        'audio',
        'realtime',
        'transcribe',
        'tts',
        'image',
        'embedding',
        'moderation',
        'search-preview',
    ];

    /**
     * Models the queue will not take, as id endings.
     *
     * Short and hardcoded because the API does not report it anywhere: the
     * model pages list `chat-latest` as unsupported by Batch, while every
     * general gpt-5.6 and GPT-6 model is supported. The models that answer
     * only on the Responses API, and the cyber models, are refused as well, by
     * RESPONSES_ONLY - see pickModels().
     *
     * Endings rather than whole ids, because the same alias has carried a
     * version in front of it (`gpt-5-chat-latest`, `gpt-5.1-chat-latest`) as
     * often as not, and an entry matched against a whole id would exclude
     * none of those while looking exactly like a list that works.
     */
    private const NO_BATCH = ['chat-latest', 'chatgpt-4o-latest'];

    /**
     * The models OpenAI serves on /v1/responses and nowhere else, by id.
     *
     * Every `-pro` model (gpt-5-pro to gpt-5.5-pro, o3-pro and their dated
     * snapshots), the codex line and gpt-5.6-cyber: their model pages list
     * Chat Completions as not supported, so a page sent the ordinary way comes
     * back as an error rather than as a page. chat() sends them through the
     * Responses API instead. gpt-6-cyber does take Chat Completions, but it is
     * matched with its predecessor and loses nothing by taking the endpoint
     * every model serves. The queue cannot do the same - its input file
     * names /v1/chat/completions on every line, and gpt-5.2-pro, gpt-5.4-pro,
     * gpt-5.3-codex and both cyber models have no batch support at all - so
     * they are never offered for it. From gpt-5.6 on, "pro" is a request
     * setting (`reasoning.mode`) rather than a model of its own, which is why
     * this list does not grow with each generation.
     *
     * Matched only on OpenAI's own host: a gateway's `-pro` model is somebody
     * else's naming, and on a gateway /responses may not exist at all.
     */
    private const RESPONSES_ONLY = '/^(?:gpt-|o\d).*?(?:-pro|codex|-cyber)(?:-[a-z]+)?(?:-\d{4}-\d{2}-\d{2})?$/i';

    /** @var string[] filled as a side effect of models() */
    private array $batchAccepted = [];

    /** @var array<string,string> model id to warning, filled as a side effect of models() */
    private array $notices = [];

    public static function defaultBaseUrl(): string
    {
        return 'https://api.openai.com/v1';
    }

    public function kind(): string
    {
        return Providers::OPENAI;
    }

    /**
     * OpenAI's own spec, aimed at whatever address the account carries.
     *
     * Two fields move with the host, and the label is one of them. On
     * api.openai.com it is "OpenAI" - the same word the account picker prints
     * over this row, because an error signed with any other name reads as
     * though it came from some other account. Anywhere else this class is
     * serving a gateway configured before the preset picker existed, where
     * "OpenAI" would be the misleading half of the same problem, so those keep
     * the generic name. The queue flag moves for the same reason: on
     * api.openai.com the queue is never absent, so there is nothing to ask;
     * anywhere else the only honest answer is the one that endpoint gives when
     * it is asked.
     *
     * The name of the output cap moves too. OpenAI deprecated `max_tokens` for
     * `max_completion_tokens`, but a gateway configured before presets existed
     * may know only the old name, and it has been sent the old name all along.
     *
     * @param array<string,mixed> $account
     */
    protected static function resolveSpec(array $account): PresetSpec
    {
        $baseUrl = rtrim(trim((string)($account['base_url'] ?? '')), '/');
        if ($baseUrl === '') {
            // Late static binding, so a subclass anchored somewhere else -
            // OpenRouter is one - never inherits api.openai.com by accident.
            $baseUrl = static::defaultBaseUrl();
        }

        $row = self::PRESET;
        $row['base_url'] = $baseUrl;
        if (!self::isOpenAiHost($baseUrl)) {
            $row['label'] = 'OpenAI-compatible endpoint';
            $row['batch'] = PresetSpec::PROBE;
            $row['verified'] = false;
            unset($row['max_tokens_field']); // the shared default, `max_tokens`
        }
        return PresetSpec::fromArray(Providers::OPENAI, $row);
    }

    /**
     * Bearer, plus the organisation header when the key belongs to more than
     * one organisation.
     *
     * It is sent only when the account carries one, which for a gateway that is
     * not OpenAI is never - and an unexpected header is exactly the kind of
     * thing a strict gateway answers 400 to.
     *
     * @return array<string,string>
     */
    protected function headers(): array
    {
        $headers = parent::headers();
        $organization = trim((string)($this->account['organization'] ?? ''));
        if ($organization !== '') {
            $headers['OpenAI-Organization'] = $organization;
        }
        return $headers;
    }

    /* --------------------------------------------------------------- models */

    /**
     * A picker, out of a list that is not one.
     *
     * `/v1/models` returns everything the key can see, in no order, with no
     * capability, context-window or modality metadata attached. The live call
     * proves the key can see a model; it cannot build a picker on its own. So
     * the list is intersected with a pattern for the current chat families and
     * a short table of the ids that pattern cannot describe.
     *
     * The intersection is never allowed to empty the picker. If it matches
     * nothing, the raw list is handed back: a dropdown filtered down to zero
     * looks like a broken account, while being wrong about one model id is a
     * 404 the user can read.
     *
     * @param array<int,mixed> $rows
     * @return string[]
     */
    protected function pickModels(array $rows): array
    {
        $ids = parent::pickModels($rows);
        $this->notices = self::readNotices($rows);
        $this->batchAccepted = [];

        if (!self::isOpenAiHost($this->baseUrl)) {
            // Some other gateway, reached through this class because it was
            // configured before presets existed. Its catalogue is its own.
            return $ids;
        }

        $picked = [];
        foreach ($ids as $id) {
            if (self::isChatModel($id)) {
                $picked[] = $id;
            }
        }
        if ($picked === []) {
            return $ids;
        }

        // A queued line is a /chat/completions body, so a model that answers
        // only on /responses is refused there too - hours later, line by line.
        // The search-tuned models are held back as well: they search on every
        // request, the queue is not known to take them, and a queued page is
        // promised to be written without searching.
        foreach ($picked as $id) {
            if (!self::endsWithAny($id, self::NO_BATCH)
                && preg_match(self::RESPONSES_ONLY, $id) !== 1
                && preg_match(self::SEARCH_MODELS, $id) !== 1) {
                $this->batchAccepted[] = $id;
            }
        }
        return $picked;
    }

    /** @return string[] */
    public function batchModels(): array
    {
        return $this->batchAccepted;
    }

    /**
     * What is wrong with a model the user can still pick, keyed by model id.
     *
     * Today that is one thing: `shutdown_date`, which OpenAI added to the model
     * list so a client can warn about a scheduled removal without carrying a
     * deprecation table of its own. Reading it beats hardcoding the dates,
     * which would be a second list to keep in step with the first and would be
     * wrong the day one of them moved.
     *
     * @return array<string,string>
     */
    public function modelNotices(): array
    {
        return $this->notices;
    }

    /* ------------------------------------------------------------ internals */

    /**
     * The search-tuned models: the only ones that can search from
     * /chat/completions, through a `web_search_options` field. `gpt-5-search-api`
     * is the current one. Everything else searches through the Responses API.
     */
    private const SEARCH_MODELS = '/-search(-api|-preview)?(-\\d{4}-\\d{2}-\\d{2})?$/i';

    /* ------------------------------------------------------- SearchCapable */

    /** OpenAI's own endpoint only: a gateway reached through this kind has no such tool. */
    public function supportsSearch(): bool
    {
        return self::isOpenAiHost($this->baseUrl);
    }

    public function searchesInQueue(): bool
    {
        return false;
    }

    /**
     * Empty: on a live page every model can search, through the Responses API
     * or, for the search-tuned ones, through their own field.
     *
     * @return array<int,string>
     */
    public function searchModels(): array
    {
        return [];
    }

    public function searchNote(): string
    {
        return 'OpenAI charges $10 per 1,000 searches, plus the search content at the model\'s token '
            . 'rates. Its batch queue cannot search, so pages generated through the queue are written '
            . 'from what the model knows - generate them live to have them researched.';
    }

    /* ----------------------------------------------------------------- chat */

    /**
     * A live page that has to search, and any page for a model that answers
     * nowhere else, goes through the Responses API.
     */
    public function chat(AiRequest $request): string
    {
        $search = $this->searchesThroughResponses($request);
        $only = $this->answersOnlyOnResponses($request->model);
        if (!$search && !$only) {
            return parent::chat($request);
        }

        $this->assertConfigured();

        $payload = $this->responsesPayload($request, $search);
        $res = $this->send('POST', '/responses', $payload, $this->chatTimeout());
        $res = $this->retryResponse($res, $payload);

        // A model or an account without the tool. A provider that cannot search
        // writes the same page from what it knows; nothing is refused for
        // wanting to search. The ordinary way is /chat/completions - except for
        // a model that has no such endpoint, which is asked again here without
        // the tool rather than sent somewhere that can only answer 404.
        if ($search && $res->status === 400
            && preg_match('/web_search|\btools?\b/i', $res->errorMessage(500)) === 1) {
            if (!$only) {
                return parent::chat($request);
            }
            $payload = $this->responsesPayload($request, false);
            $res = $this->send('POST', '/responses', $payload, $this->chatTimeout());
            $res = $this->retryResponse($res, $payload);
        }

        $this->assertOk($res, 'the completion', $this->url('/responses'));
        $this->assertJson($res, 'the completion');

        $read = self::readResponse(is_array($res->data) ? $res->data : []);
        if ($read['problem'] !== '') {
            throw HttpException::badRequest($this->label() . ': ' . $read['problem'], $read['final'] ? ['final' => true] : []);
        }

        return $read['text'];
    }

    /**
     * Only towards OpenAI itself, and never for a search-tuned model, which
     * stays on /chat/completions. The queue never comes through here: its
     * lines are /chat/completions bodies, and OpenAI has answered
     * `web_search_unsupported` to batch lines that asked for the tool on
     * /v1/responses (reported by developers since 2025; the Batch guide still
     * says nothing either way in November 2026).
     */
    private function searchesThroughResponses(AiRequest $request): bool
    {
        return $request->research
            && trim($request->model) !== ''
            && self::isOpenAiHost($this->baseUrl)
            && preg_match(self::SEARCH_MODELS, trim($request->model)) !== 1;
    }

    /** Whether this model is one OpenAI serves only on /v1/responses (see RESPONSES_ONLY). */
    private function answersOnlyOnResponses(string $model): bool
    {
        return trim($model) !== ''
            && self::isOpenAiHost($this->baseUrl)
            && preg_match(self::RESPONSES_ONLY, trim($model)) === 1;
    }

    /**
     * One Responses request, with the search tool or without it.
     *
     * The shared course context goes in as a developer message, because
     * `instructions` cannot carry a cache point - and from GPT-6.2 on it is
     * placed after the input, where nothing behind it could be cached anyway.
     * `store: false` matches what /chat/completions does by default: this
     * endpoint would otherwise keep the course on OpenAI's side for thirty
     * days.
     *
     * @return array<string,mixed>
     */
    private function responsesPayload(AiRequest $request, bool $search = true): array
    {
        $explicit = $request->hasContext() && self::cachesExplicitly($request->model);

        $input = [];
        if ($request->systemParts() !== []) {
            $parts = [];
            foreach ($request->systemParts() as $part) {
                $block = ['type' => 'input_text', 'text' => $part];
                if ($explicit) {
                    $block['prompt_cache_breakpoint'] = ['mode' => 'explicit'];
                }
                $parts[] = $block;
            }
            $input[] = ['role' => 'developer', 'content' => $parts];
        }
        $input[] = ['role' => 'user', 'content' => self::userTurn($request, 'input_text', $explicit)];

        $payload = [
            'model' => $request->model,
            'input' => $input,
            'store' => false,
        ];

        if ($search) {
            $payload['tools'] = [['type' => 'web_search']];
            // Counts every built-in tool call in the response, which here is
            // only ever a search.
            if ($request->maxSearches > 0) {
                $payload['max_tool_calls'] = $request->maxSearches;
            }
        }
        if ($request->maxTokens > 0) {
            $payload['max_output_tokens'] = $request->maxTokens;
        }
        if (!self::isReasoning($request->model)) {
            $payload['temperature'] = $request->temperature;
        } elseif ($request->effort !== '') {
            $payload['reasoning'] = ['effort' => $request->effort];
        }
        if ($request->hasContext()) {
            $payload['prompt_cache_key'] = $request->cacheKey();
        }
        if ($explicit) {
            $payload['prompt_cache_options'] = ['mode' => 'explicit'];
        }

        return $payload;
    }

    /**
     * One retry when a 400 blames an optional field, as the chat lane has.
     *
     * @param array<string,mixed> $payload
     */
    private function retryResponse(HttpResult $res, array $payload): HttpResult
    {
        if ($res->status !== 400) {
            return $res;
        }

        $reason = strtolower($res->errorMessage(500)) . ' ' . self::blamed($res->data);
        $changed = false;

        foreach (['temperature', 'max_tool_calls', 'reasoning'] as $param) {
            if (isset($payload[$param]) && str_contains($reason, $param)) {
                unset($payload[$param]);
                $changed = true;
            }
        }

        if (str_contains($reason, 'prompt_cache')
            && (isset($payload['prompt_cache_key']) || isset($payload['prompt_cache_options']))) {
            unset($payload['prompt_cache_key'], $payload['prompt_cache_options']);
            foreach ($payload['input'] as $i => $message) {
                foreach ($message['content'] as $j => $_) {
                    unset($payload['input'][$i]['content'][$j]['prompt_cache_breakpoint']);
                }
            }
            $changed = true;
        }

        return $changed ? $this->send('POST', '/responses', $payload, $this->chatTimeout()) : $res;
    }

    /**
     * The page out of a Responses object, or why there is none.
     *
     * The same rule as the other providers: a body that arrived as a success is
     * not yet a page. An answer stopped at the output limit is `incomplete` and
     * can carry most of a lesson. The text is the last `message` item only -
     * with a search tool the model can write between searches, and that
     * narration is not the page.
     *
     * @param array<string,mixed> $response
     * `final` where the same request would only buy the same answer again.
     *
     * @return array{text:string,problem:string,final:bool}
     */
    public static function readResponse(array $response): array
    {
        $fail = static fn(string $why, bool $final = false): array => ['text' => '', 'problem' => $why, 'final' => $final];

        $error = $response['error'] ?? null;
        if (is_array($error) && $error !== []) {
            return $fail(self::failureLine($error));
        }

        $status = strtolower((string)($response['status'] ?? ''));
        if ($status === 'incomplete') {
            $reason = strtolower((string)($response['incomplete_details']['reason'] ?? ''));
            return $fail(match ($reason) {
                'max_output_tokens' => 'The answer was cut off by the output limit, so the page is incomplete '
                    . '(incomplete_details.reason=max_output_tokens). Raise "Max tokens" for this slot - searching '
                    . 'and reasoning are spent from the same limit.',
                'content_filter' => 'OpenAI blocked this answer (incomplete_details.reason=content_filter). '
                    . 'Whatever text came with it is the part written before the block, not a page.',
                default => 'The model stopped before finishing the answer (status=incomplete'
                    . ($reason !== '' ? ', reason ' . $reason : '') . ').',
            }, in_array($reason, ['max_output_tokens', 'content_filter'], true));
        }
        if ($status !== '' && $status !== 'completed') {
            return $fail('The response ended with status ' . $status . ' and no page.');
        }

        $message = null;
        foreach (array_reverse((array)($response['output'] ?? [])) as $item) {
            if (is_array($item) && ($item['type'] ?? '') === 'message') {
                $message = $item;
                break;
            }
        }

        $parts = [];
        foreach ((array)($message['content'] ?? []) as $part) {
            if (!is_array($part)) {
                continue;
            }
            if (($part['type'] ?? '') === 'refusal') {
                return $fail('The model declined to answer this request: '
                    . mb_substr(trim((string)($part['refusal'] ?? '')), 0, 200), true);
            }
            if (($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) {
                $parts[] = $part['text'];
            }
        }

        $text = trim(implode('', $parts));
        return $text !== '' ? ['text' => $text, 'problem' => '', 'final' => false] : $fail('The response contained no text.');
    }

    /** The shared body, plus the one field that is OpenAI's alone. */
    protected function payload(AiRequest $request): array
    {
        $payload = parent::payload($request);

        if ($request->effort !== '' && self::isReasoning($request->model)) {
            $payload['reasoning_effort'] = $request->effort;
        }

        // Added here rather than in the shared builder because it is not a
        // shared field: OpenRouter, Groq, Together and the rest of the
        // compatible lane have never heard of it, and OpenRouter - which does
        // search, through a plugin - would then carry two contradictory ways of
        // asking for the same thing.
        if ($request->research && preg_match(self::SEARCH_MODELS, trim($request->model)) === 1) {
            $payload['web_search_options'] = new \stdClass();
        }

        // The prompt cache, told where the shared part ends. Only towards
        // OpenAI itself: a gateway wearing this API may refuse fields it has
        // never heard of, and a queued line has no retry to find out with.
        if ($request->hasContext() && self::isOpenAiHost($this->baseUrl)) {
            // Keeps the pages of one course together where the cache is warm;
            // on the newer models it also keeps their cache accounting apart.
            $payload['prompt_cache_key'] = $request->cacheKey();

            if (self::cachesExplicitly($request->model)) {
                $parts = [];
                foreach ($request->systemParts() as $part) {
                    $parts[] = [
                        'type' => 'text',
                        'text' => $part,
                        'prompt_cache_breakpoint' => ['mode' => 'explicit'],
                    ];
                }
                $payload['messages'][0] = ['role' => 'system', 'content' => $parts];
                if ($request->earlier !== []) {
                    $payload['messages'][1]['content'] = self::userTurn($request, 'text', true);
                }
                // Explicit only: the brief behind the last point is never
                // written to the cache, so never billed as a write.
                $payload['prompt_cache_options'] = ['mode' => 'explicit'];
            }
        }

        return $payload;
    }

    /**
     * The user's turn as content parts, with a cache point behind the last of
     * the earlier pages - the one place in it the next page will share.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function userTurn(AiRequest $request, string $type, bool $explicit): array
    {
        $parts = array_map(static fn(string $text): array => ['type' => $type, 'text' => $text], $request->userParts());
        if ($explicit && $request->earlier !== []) {
            $parts[count($parts) - 2]['prompt_cache_breakpoint'] = ['mode' => 'explicit'];
        }
        return $parts;
    }

    /** Whether this model bills cache writes and takes explicit cache points (gpt-5.6 and later). */
    public static function cachesExplicitly(string $model): bool
    {
        if (preg_match('/^gpt-(\d+)(?:\.(\d+))?(?:-|$)/i', trim($model), $m) !== 1) {
            return false;
        }
        [$major, $minor] = [(int)$m[1], (int)($m[2] ?? 0)];
        [$fromMajor, $fromMinor] = self::EXPLICIT_CACHE_FROM;
        return $major > $fromMajor || ($major === $fromMajor && $minor >= $fromMinor);
    }

    /**
     * The reasoning-model parameter rules, which are hard 400s rather than
     * ignored fields.
     *
     * Both token caps include the invisible reasoning tokens, so a budget that
     * was generous for prose can leave nothing for the prose: too small a
     * `max_completion_tokens` comes back billed and empty. That one is caught
     * downstream, where an empty completion raises instead of being written to
     * a page.
     *
     * The rename only ever does anything on a gateway reached through this
     * class: towards OpenAI itself the cap already left payload() under its
     * new name (see PRESET).
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    protected function tuneForModel(array $payload, string $model): array
    {
        if (!self::isReasoning($model)) {
            return $payload;
        }

        if (isset($payload['max_tokens'])) {
            $payload['max_completion_tokens'] = $payload['max_tokens'];
            unset($payload['max_tokens']);
        }
        foreach (self::REASONING_REJECTS as $param) {
            unset($payload[$param]);
        }
        return $payload;
    }

    /**
     * The deprecation warnings the model list volunteered.
     *
     * @param array<int,mixed> $rows
     * @return array<string,string>
     */
    private static function readNotices(array $rows): array
    {
        $notices = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string)($row['id'] ?? ''));
            $shutdown = trim((string)($row['shutdown_date'] ?? ''));
            if ($id !== '' && $shutdown !== '') {
                $notices[$id] = 'Scheduled for shutdown on ' . $shutdown . '.';
            }
        }
        return $notices;
    }

    private static function isChatModel(string $id): bool
    {
        $id = strtolower(trim($id));
        foreach (self::NOT_CHAT as $marker) {
            if (str_contains($id, $marker)) {
                return false;
            }
        }
        return preg_match(self::CHAT_MODELS, $id) === 1 || self::endsWithAny($id, self::ALSO_CHAT);
    }

    /**
     * Whether a model id ends with any of a list of id endings.
     *
     * The two curated lists here name families by the tail of the id, which is
     * the part OpenAI keeps stable while the prefix moves with the generation -
     * `gpt-5-chat-latest` became `gpt-5.1-chat-latest` without the meaning
     * changing.
     *
     * @param string[] $endings already lower case
     */
    private static function endsWithAny(string $id, array $endings): bool
    {
        $id = strtolower(trim($id));
        foreach ($endings as $ending) {
            if (str_ends_with($id, $ending)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether this really is OpenAI, rather than something wearing its API.
     *
     * api.openai.com, or one of the regional hosts in front of it -
     * `eu.api.openai.com`, `us.`, `jp.`, `au.`, `in.` and the rest - which is
     * the address OpenAI tells a data-residency project to use. Those serve
     * the same API, queue included, and an account pointed at one used to be
     * treated as an unknown gateway: no curated picker, no prompt cache, no
     * search, and a label that blamed "an OpenAI-compatible endpoint". Matched
     * as a suffix after a dot, so `api.openai.com.example` and
     * `notapi.openai.com` are still somebody else.
     */
    private static function isOpenAiHost(string $baseUrl): bool
    {
        $host = rtrim(strtolower((string)parse_url(trim($baseUrl), PHP_URL_HOST)), '.');
        return $host === 'api.openai.com' || str_ends_with($host, '.api.openai.com');
    }
}
