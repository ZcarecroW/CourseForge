# How CourseForge talks to the Claude API (state of 2026-11-30)

Two files own the integration; everything else is shared plumbing.

| File | Owns |
|---|---|
| `src/Ai/Provider/AnthropicProvider.php` | request bodies, live calls, reading a Message, the model listing and its cache, search and fallback decisions, batch submission glue |
| `src/Ai/Batch/Driver/AnthropicInlineBatch.php` | the Message Batches protocol: create, poll, cancel, streamed JSONL results |
| `src/Ai/Provider/HttpProvider.php` | base URL, key, `send()`, `assertOk()` error ladder, `chatTimeout()` (`app.ai_timeout_seconds`, default 1800 s), `metaTimeout()` (default 240 s) |
| `src/Support/Http.php` | the cURL wrapper: TCP keep-alive, `CURLOPT_PROTOCOLS` http/https, no redirects for providers, User-Agent `CourseForge/<ver>`; **does not capture response headers** |
| `src/Support/HttpResult.php` | status / raw / decoded / errno; `ok()` is false on a 200 with a cURL error (truncated body) |
| `src/Ai/AiRequest.php` | the neutral request: model, system, user, temperature (ignored by Claude), maxTokens, research, maxSearches, context segments |
| `src/Ai/Run/LiveDriver.php` | cron loop; a failed page is requeued up to `app.cron_max_attempts` (3) - this, not the provider, is the retry for 429/529/5xx |
| `src/Ai/Run/BatchDriver.php`, `RunManager.php` | queue lifecycle, deadlines, 100,000-row guard |
| `src/Api/ProfileController.php` | model picker; reads `lastReach()` to tell an offline seed list from a real one |

## AnthropicProvider, method by method

Line numbers drift; search by name.

- **Constants.** `VERSION = '2026-10-21'`; `SEARCH_TOOL = 'web_search_20250305'`;
  `FILTERED_SEARCH_TOOL = 'web_search_20260318'`; `FALLBACK_BETA =
  'server-side-fallback-2026-07-01'`; `MAX_RESUMES = 4`; `CATALOGUE_SECONDS =
  86400`; `SEED = [claude-haiku-5-5, claude-opus-5-5, claude-sonnet-5-5]`;
  `CACHE_MIN_BYTES = 2000` (~500 tokens, the smallest current minimum).
- **`headers()`** - `x-api-key`, `anthropic-version`, and `anthropic-beta` only
  while `$this->betas` is set by `post()`. The batch driver is handed this array
  at construction (no betas).
- **`normaliseBaseUrl()`** - accepts the base URL with or without `/v1`.
- **`models()`** - the picker list. Fetches the full paginated listing
  (`fetchCatalogue()`); on "nothing answered" (`listingUnreachable`) returns
  `SEED` and records `reachedEndpoint = false`; a refused key or an empty
  listing raises.
- **`batchModels()` / `searchModels()`** - ids whose distilled `batch` /
  `web_search` flag is `true`; empty means "the listing did not say".
- **`chat()`** - `payload()` -> `post()` -> up to `MAX_RESUMES` resumes while
  `stop_reason == pause_turn` -> `assertModelServed()` (404 `model: ...`) ->
  `assertOk()` -> `noteFallback()` -> `readMessage()`; throws on any problem.
- **`post(&$payload)`** - one live call. On a 400: a message containing
  `fallback` drops `fallbacks` (and with it the beta); on the **opening**
  request only, a message containing `web_search`, `code_execution` or
  `allowed_callers` swaps the filtering tool for the basic one. Each removal is
  remembered in `self::$refused[fallback|filter][refusalKey]` for the rest of
  the process, then the call recurses (terminates: each step removes something).
- **`refusalKey()`** - `catalogueKey() . '|' . lower(model)`.
- **`assertModelServed()`** - turns `404 not_found_error "model: <id>"` into
  "this key cannot use the model ... misspelt, not enabled, or retired".
- **`resumed()`** - re-decodes the paused body as objects (so `{}` survives),
  appends it as an `assistant` message, copies `container.id` into
  `container`.
- **`noteFallback()`** - logs once per process and model pair when
  `usage.iterations` holds a `fallback_message` and the final stop reason is
  not `refusal`.
- **`submitBatch()`** - `assertModel()` + `assertQueueable()` (refuses only a
  listing that says `batch: false`) per item, `payload($request, true)`, hands
  `[custom_id, params]` rows to the driver.
- **`releaseBatch()`** - deliberately does nothing: the batch object (29-day
  results) is the only copy of paid output until CourseForge stores it.
- **`readMessage()`** (public static; the batch driver uses it too) - order:
  `refusal` -> `refusal()` text; no text -> problem; `max_tokens` ->
  problem (text discarded); `model_context_window_exceeded` -> problem;
  `pause_turn` -> problem; else the text.
- **`payload($request, $queued)`** - `model`, `max_tokens` (`maxTokens()`),
  one `user` message, `system` (`system()`), search tool per the listing,
  `fallbacks: "default"` when live and not remembered as refused. Never
  `temperature`/`top_p`/`top_k`, `thinking`, `output_config`, `tool_choice`,
  `stream`, `speed`, `metadata`.
- **`basicSearchTool()` / `filteredSearchTool()` / `capped()`** - tool arrays;
  `max_uses` only when the page sets a positive cap; filtered adds
  `response_inclusion: "excluded"`.
- **`system()`** - plain string when the request has no shared context;
  otherwise one text block per part with `cache_control` once the running
  prefix reaches `CACHE_MIN_BYTES`, `ttl: "1h"` when queued. At most three
  parts, so at most three breakpoints.
- **`maxTokens()`** - slot value, else `app.anthropic_max_tokens` (16000),
  capped by the listing's `max_tokens` when known.
- **`catalogue()` / `record()` / `match()` / `refresh()`** - listing from the
  `meta` table (`anthropic.models.<hash(base,key)>`, one day), fetched at most
  once per instance on a miss. `match()`: exact id, else the longest listed id
  the model extends (`<listed>-...`), else the newest listed `<model>-YYYYMMDD`
  (alias -> dated snapshot).
- **`fetchCatalogue()`** - `GET /v1/models?limit=1000[&after_id=]`, up to 20
  pages, `has_more` / `last_id`.
- **`distil()`** - per model: `batch` (`capabilities.batch.supported`),
  `web_search` (`server_tools.web_search.supported`), `filtered_search`
  (top-level `code_execution.supported`), `thinking`, `legacy_thinking`
  (`thinking.types.enabled`), `effort` levels, `max_tokens`,
  `max_input_tokens`. Three-valued: `null` = not said.
- **`extractText()`** - text blocks after the last `server_tool_use` /
  `*_tool_result` block, joined, trimmed.
- **`refusal()`** - category and explanation (full stop not doubled), then
  advice: `reasoning_extraction` -> remove the reasoning instruction;
  `recommended_model` -> retry later or on that model; otherwise reword.
- **`searchNote()`** - "$10 per 1,000 searches" plus token note.

## AnthropicInlineBatch

- `limits()` - 100,000 requests, `256 * 1048576` bytes, window `24h`,
  retention 29 days.
- `submit()` - validates custom ids (`^[a-zA-Z0-9_-]{1,64}$`, unique), encodes
  once, refuses locally above `MAX_BYTES`, POSTs `{"requests": [...]}`, reads
  `id`, `processing_status`, `created_at`, `expires_at` (falls back to
  created + 24 h), stores `results_url` and the 29-day retention deadline in the
  handle's reference bag.
- `poll()` - `ended` -> DONE, `canceling` -> CANCELLING, anything else
  RUNNING; `request_counts` copied.
- `results()` - downloads `/results` (the canonical path, never the
  `results_url` from the body) through a cURL write callback that spools whole
  lines into `php://temp/maxmemory:8MB`; a generator decodes one line at a
  time; `fclose` in `finally`.
- `result()` - `succeeded` goes through `AnthropicProvider::readMessage()`
  (refusal, truncation, empty -> ERRORED with type `incomplete_result`);
  `errored` keeps the whole envelope; `expired`; `canceled`/`cancelled`;
  unknown type -> ERRORED.
- `cancel()` - true only when the API accepted it; 400/404/409 mean "too late"
  and return false quietly.
- `download()` - no redirects, keep-alive, timeout = the provider's chat
  timeout; a non-2xx or a cURL error reads back at most 8 KB to explain itself.

## Invariants and the tests that hold them

| Invariant | Guarded by |
|---|---|
| Version `2026-10-21` on every call; no sampling parameter on any model | `course-context.test.php` ("Claude is asked on API version 2026-10-21..."), `provider-wire.test.php` (first Claude test), `anthropic-current.test.php` (wire guard) |
| No `output_config` unless a course sets an effort the model has; no `thinking`, `tool_choice`, `speed`, `stream`, prefill | `anthropic-current.test.php` ("carries no thinking, effort or sampling field") |
| Fallback live only, beta only with it, dropped on a 400 that blames it, remembered per account+model | `provider-wire.test.php`, `anthropic-current.test.php` |
| Queued payload: no `fallbacks`, basic search only | `provider-wire.test.php` ("a queued page is asked for without the fallback...") |
| Filtering search only where `code_execution` is true; basic otherwise; none where `web_search` is false; downgrade on a 400; not on a resume | `provider-wire.test.php`, `anthropic-current.test.php` |
| pause_turn resumed byte-faithfully, same tools, container, every pause kept, capped at 4 | `provider-wire.test.php` (three pause tests) |
| Page text = text after the last tool block; fallback block ignored | `provider-wire.test.php`, `batch-providers.test.php` |
| Refusal / max_tokens never stored; advice per category | `adapters.test.php`, `provider-wire.test.php`, `anthropic-current.test.php` |
| Breakpoint behind each shared part; none on a one-off; 1h when queued | `course-context.test.php` |
| Alias matched to dated snapshot; shorter ids never mismatched | `anthropic-current.test.php` |
| 404 `model:` explained | `anthropic-current.test.php` |
| Batch line refusal -> errored with the same advice | `anthropic-current.test.php`, `batch-providers.test.php` |
| Batch deadlines (24 h, 29 days) | `batch-deadlines.test.php` |

## Change log of 2026-11-30 (this review)

Verified current and left alone: API version, headers, endpoints, model
listing fields and pagination, `web_search_20260318` + `response_inclusion`,
the `code_execution` capability gate, `fallbacks: "default"` + beta, no
fallbacks in batches, stop-reason handling, pause/resume shape, cache
breakpoints and TTL ordering, batch limits / deadlines / result types, the
seed model ids.

Changed in `AnthropicProvider.php`:

1. `refusal()` - category-specific advice (`reasoning_extraction`: remove the
   reasoning instruction, because no fallback is tried and rewording the brief
   does nothing; `stop_details.recommended_model`: retry later or on that
   model); no doubled full stop after the API's explanation.
2. `assertModelServed()` - a 404 `model: <id>` now says the model is
   misspelt, unavailable or retired (Sonnet 4.5 retired on the Claude API
   2026-11-30) instead of a bare "failed (HTTP 404): model: ...".
3. `match()` - an alias (`claude-haiku-4-5`) now finds its dated snapshot in
   the listing (`claude-haiku-4-5-20251001`), so it gets its output cap and
   search capability and stops forcing a fresh listing fetch per instance.
4. `post()` / `payload()` - a refused fallback field or filtering tool is
   remembered per account+model for the process (`$refused`), so a cron tick
   does not pay the same 400 on every page; the tool downgrade no longer
   reshapes a resumed (paused) turn, whose tools must not change.
5. Comments: the effort note in `system()` was wrong (a constant effort does
   not break caching; only a change does) and now says so; the
   `FILTERED_SEARCH_TOOL` note says why 20260318 rather than 20260209.

`AnthropicInlineBatch.php`: no change needed.

## Known gaps and open proposals (not done; files owned elsewhere)

- **No in-provider retry for 429 / 529 / 5xx.** The run-level requeue covers
  cron runs; the Content tab's single-page path just shows the error.
  Honouring `retry-after` would need `Support/Http.php` to capture response
  headers (e.g. a `CURLOPT_HEADERFUNCTION` into `HttpResult`).
- (Done in 5.6) **Effort** is sent as `output_config.effort` when a course sets
  *Thinking effort*, and only a level the listing's `capabilities.effort` names
  for the model. It is not the main cost lever: Anthropic's effort guide says it
  hardly changes the length of the visible text, and on a course page that text
  is most of the bill. The page length is the lever.
- (5.6) **Earlier pages** of a chapter are sent as one text block each at the
  front of the user turn, with the fourth cache breakpoint on the last of them:
  system parts use at most three. More would be a 400.
- **Model lifecycle unused.** `distil()` could keep `lifecycle` and
  `retires_at` so the picker can flag deprecated models before they 404.
- **Org-disabled web search** fails every researching page with the API's 400
  ("web search is not enabled") - deliberate: the user should fix the Console
  setting or turn research off. Revisit if that proves noisy.
- **Haiku 5.5** is sent `fallbacks: "default"` + beta though it has no
  server-side fallback; the API accepts it as a no-op. Nothing in the listing
  says which models have fallback routing.
- **256 MB batch ceiling** is computed as MiB; whether Anthropic means
  10^6 or 2^20 is not documented.
