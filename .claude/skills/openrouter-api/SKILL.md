---
name: openrouter-api
description: The OpenRouter API as it stood on 2026-11-30, used from raw PHP and cURL with no SDK - base URL and Bearer auth, the attribution headers (HTTP-Referer, X-OpenRouter-Title with X-Title still accepted, X-OpenRouter-Categories), the Chat Completions request and response (max_completion_tokens replacing max_tokens, finish_reason/native_finish_reason, errors inside an HTTP 200, the typed error_type vocabulary), reasoning, provider routing (the provider object, session_id and prompt_cache_key sticky routing), prompt caching (cache_control for Claude/Gemini/Qwen, 1h TTL, OpenAI prompt_cache_breakpoint), web search (the deprecated web plugin and :online versus the beta openrouter:web_search server tool, max_uses vs max_results, pricing), usage and cost accounting (usage.include is deprecated and does nothing), the model catalogue (/api/v1/models fields, :free and :batch catalogue variants, routing suffixes, ~ rolling aliases, -1 router prices, endpoints lists), the Batch API (GA at /api/v1/batches since 2026-09-25, inline requests, key order, results inline or paged on /results, DELETE, no cancel, no OpenRouter web search, ZDR or provider order in a batch, expires_at up to 96 h), key/credits/generation endpoints - plus exactly how CourseForge's OpenRouterProvider and OpenRouterInlineBatch implement each of these and which invariants they keep. Load it before touching src/Ai/Provider/OpenRouterProvider.php, src/Ai/Batch/Driver/OpenRouterInlineBatch.php, tests/openrouter-body.test.php, tests/openrouter-current.test.php, the OpenRouter rows of docs/pages/providers.md, research.md or token-economy.md, and whenever a task mentions OpenRouter, openrouter.ai, sk-or-v1 keys, :batch/:free/:nitro/:online suffixes, the web plugin, openrouter:web_search, provider routing, HTTP-Referer/X-Title, /api/beta/batches or /api/v1/batches. Training data from before late 2026 is wrong about much of this; re-verify with the URLs in the Sources section.
---

# OpenRouter API (state of 2026-11-30)

Checked against **openrouter.ai/docs** (the `.md` versions of every page, the
`llms.txt` index, the OpenAPI-generated API changelog) and against the live,
unauthenticated `GET https://openrouter.ai/api/v1/models` on **2026-11-30**.
Everything below was read from those sources that day unless it is marked
**UNVERIFIED**. If today is much later, re-check what you rely on (see
"How to re-verify") before changing code.

Long material lives in `references/`:

| File | What is in it |
| --- | --- |
| `references/batch-api.md` | The Batch API in full: create body and key order, every field, the batch object, statuses, results inline and paged, DELETE, webhooks, limits, errors, what a batch refuses, provider choice, BYOK |
| `references/requests-and-responses.md` | Chat Completions request and response JSON, error envelopes and the typed `error_type` table, caching examples per vendor, web search (plugin and server tool), reasoning, usage objects |
| `references/models-and-account.md` | `/api/v1/models` fields and query parameters, catalogue vs routing variants, a snapshot of the live catalogue, `/api/v1/key`, `/api/v1/credits`, `/api/v1/generation` |

## Since 2026-11-30 (checked 2026-12-27 against /api/v1/models)

The catalogue carries the December models with their `:batch` twins:
`anthropic/claude-opus-5.6`, `anthropic/claude-sonnet-5.6` (2026-12-21),
`google/gemini-helium` (12-18), `openai/gpt-6.3-astra` (12-11). Every field
`OpenRouterProvider` reads (`context_length`, `top_provider.max_completion_tokens`,
`pricing.prompt`/`completion`, `expiration_date`) is still present; entries now
also carry `canonical_slug` with a date (`anthropic/claude-opus-5.6-20261221`),
`knowledge_cutoff`, `endpoints` and `benchmarks` - not used. No code change.

## What changed (what stale training data gets wrong)

| Topic | Old belief | Fact on 2026-11-30 |
| --- | --- | --- |
| Batch API location | "beta, at /api/beta/batches, not in the OpenAPI spec" | **`/api/v1/batches`**, in the published spec since the changelog entry of **2026-09-25** (List/Create/Get/Delete), with `GET /batches/{id}/results` added **2026-11-24**. No current page mentions `/api/beta`. Unauthenticated, `/api/beta/batches` still answers the same 401 JSON as `/api/v1/batches`; whether it still works with a key is **UNVERIFIED** - do not use it. |
| Batch cancel | "a cancel route might exist" | "There is no cancel endpoint yet." Delete a *finished* batch instead (`DELETE /api/v1/batches/{id}`, 409 while running). |
| Batch and web search | "the web plugin works in a batch" | OpenRouter web search (`:online`, the `web` plugin, `web_search_options`) is **not supported** in a batch; the batch fails. Also refused: ZDR, `provider.order`, `provider.sort`, image/audio output, `stream`, regional hosts. |
| Batch model | "model is optional; a typo is answered by the account default" | `model` is **required** and a model with no `:batch` catalogue variant gets **400**. The API takes the plain slug and resolves the `:batch` entry itself. |
| Batch expiry | "always 24 h" | `expires_at` is on the batch object and depends on the provider OpenRouter picked: 24 h on most, 48 h on Google AI Studio, up to 96 h on Google Vertex (72 h queue + 24 h run). It can move if the batch is moved before it starts. `null` = no hard expiry. |
| Web search | "`plugins: [{id:"web"}]` / `:online`" | Both **deprecated** in favour of the **`openrouter:web_search` server tool** (`tools: [{type: "openrouter:web_search", parameters: {...}}]`), which is itself marked **beta**. The plugin still works. |
| Plugin `max_results` | "number of searches" | Results **per search** (default 5). The number of searches is `max_uses`. |
| Search price | "$4 per 1,000 results" | Exa (default engine): **$0.007 per request** incl. up to 10 results, +$0.001 per extra result; native engines pass the provider's price through. |
| Usage | "send `usage: {include: true}`" | Deprecated, **no effect**. Full `usage` (tokens, `cost`, cache counts) is always in every response. |
| Output cap | `max_tokens` | `max_tokens` is marked **deprecated** in the chat schema; use `max_completion_tokens` (same budget). |
| Title header | `X-Title` | **`X-OpenRouter-Title`** (`X-Title` "still supported for backwards compatibility"). New: `X-OpenRouter-Categories`, `X-OpenRouter-App-Visibility`. |
| Responses API | "beta" | **GA** since 2026-07-25 (only the SDK namespace/tag changed; the URL `/api/v1/responses` did not). |
| Sticky routing | "provider routing is random" | Requests with caching stick to one provider for 60 min of inactivity; key = `session_id` (body or `x-session-id`), else `prompt_cache_key`, else a hash of the first system + first user message. |
| Catalogue size | "~400 models" | Default `GET /api/v1/models` returns **text-output models only** (475 on 2026-11-30); `output_modalities=all` returns 774 in the doc example. 96 `:batch` entries, 10 `:free`, 19 `~` aliases. |
| Variants | ":thinking/:extended are live" | `:thinking` and `:extended` are deprecated catalogue variants (no model offers `:extended`); `:online` is a deprecated routing suffix. |
| xAI | "xAI" | OpenRouter's docs name the vendor **SpaceXSI** (Grok models). Slugs still start `x-ai/`. |
| Credits endpoint | "`GET /api/v1/credits` with any key" | Needs a **management key**. `GET /api/v1/key` works with an ordinary key. |

## Basics

- **Base URL:** `https://openrouter.ai/api/v1`. Regional hosts `https://eu.openrouter.ai` and `https://us.openrouter.ai` exist for in-region routing; the Batch API is **not** available there ("use the global endpoint").
- **Auth:** `Authorization: Bearer sk-or-v1-...`. (An `x-api-key` header is also accepted for Anthropic-SDK clients.) Without a key, protected routes answer `401 {"error":{"message":"No cookie auth credentials found","code":401}}` - the wording is misleading; a Bearer key is the right credential.
- **Public routes:** `GET /api/v1/models` and the model/endpoint lookups need no key.
- **Unknown paths** answer a JSON `404 {"error":{"message":"Not Found","code":404}}` (checked live; older code assumed an HTML page).
- **API skins:** `/chat/completions` (OpenAI Chat), `/responses` (OpenAI Responses, GA), `/messages` (Anthropic Messages), plus `/embeddings`, `/audio/*`, `/images/*`, `/videos`, `/batches`.
- **Versioning:** one stable `v1`, no version headers; non-breaking changes ship without notice; breaking ones are tagged in the changelog (RSS: `https://openrouter.ai/docs/changelog/rss.xml`). Write clients defensively: ignore unknown fields, tolerate unknown enum values.

### Attribution headers

| Header | Effect |
| --- | --- |
| `HTTP-Referer: https://your.app` | **Required** for an app page and rankings; the URL is the app's identity. |
| `X-OpenRouter-Title: Name` | Display name. `X-Title` still accepted. Alone it creates nothing. Apps on `localhost` URLs need it to be tracked. |
| `X-OpenRouter-Categories: a,b` | Up to 2 recognised categories per request (e.g. `writing-assistant`); unknown ones dropped silently. |
| `X-OpenRouter-App-Visibility: hidden` | Only on the request that *creates* a new app: keeps it out of public rankings. |

## Chat Completions in one screen

```json
POST https://openrouter.ai/api/v1/chat/completions
{
  "model": "anthropic/claude-opus-5.5",
  "messages": [
    {"role": "system", "content": [
      {"type": "text", "text": "<course map>", "cache_control": {"type": "ephemeral"}},
      {"type": "text", "text": "<page rules>"}
    ]},
    {"role": "user", "content": "Write page 3.2 ..."}
  ],
  "max_completion_tokens": 16000,
  "temperature": 0.7,
  "prompt_cache_key": "cf-<hash of the shared context>",
  "plugins": [{"id": "web", "max_uses": 4}]
}
```

Other request fields worth knowing (all in the OpenAPI `ChatRequest`):
`reasoning` / `reasoning_effort`, `provider`, `models` (fallback list),
`session_id`, `prompt_cache_options`, top-level `cache_control` (Anthropic
automatic caching), `tools` (function tools **and** `openrouter:*` server
tools), `max_tool_calls`/`stop_server_tools_when`, `service_tier`
(`auto|default|flex|priority|scale|fast|ultrafast`), `response_format`,
`user`, `metadata`, `trace`, `debug`. Unknown parameters are dropped before
the request reaches the provider, not refused; `provider.require_parameters:
true` instead restricts routing to providers that support every parameter
sent.

Response (non-streaming):

```json
{
  "id": "gen-...",
  "object": "chat.completion",
  "model": "anthropic/claude-opus-5.5",
  "choices": [{
    "index": 0,
    "finish_reason": "stop",
    "native_finish_reason": "end_turn",
    "message": {"role": "assistant", "content": "## ...", "reasoning": null}
  }],
  "usage": {
    "prompt_tokens": 10339, "completion_tokens": 1200, "total_tokens": 11539,
    "prompt_tokens_details": {"cached_tokens": 10318, "cache_write_tokens": 0},
    "completion_tokens_details": {"reasoning_tokens": 0},
    "cost": 0.0123, "is_byok": false
  }
}
```

`finish_reason` is normalised to `stop | length | tool_calls | content_filter | error`;
the raw value is `native_finish_reason`. A model refusal that the provider
returns as output comes back as `message.refusal` with `finish_reason: "content_filter"`.
Reasoning text, when returned, is in `message.reasoning` / `message.reasoning_details`,
never in `content` - but CourseForge still skips `thinking`/`reasoning` parts
if a gateway ever puts them in `content`.

## The 200 that is not a success (read this before touching chat())

OpenRouter commits **HTTP 200 as soon as the provider accepts the request** -
before a single token. Everything that goes wrong afterwards is in the body:

1. a top-level `error` object (`{code, message, metadata: {error_type, provider_code}}`), or
2. `choices[0].finish_reason === "error"` with `choices[0].error` beside partial content, or
3. `finish_reason: "length"` (cut by the output cap - including a reasoning model that spent the whole budget thinking, which returns **empty content**), or
4. `finish_reason: "content_filter"`.

The documented read order is **error first, finish_reason second, content
last**. Non-200 statuses only happen before generation: 400, 401, 402
(credits), 403 (guardrail/moderation), 408, 429, 502 (model down), 503 (no
provider meets the routing requirements). Switch on
`error.metadata.error_type` (stable across skins), not on the status. On a 500
the message is masked and `provider_code` omitted, but `error_type: "server"`
remains. Full table: `references/requests-and-responses.md`.

## Reasoning

`reasoning: {effort: "max|xhigh|high|medium|low|minimal|none"}` **or**
`reasoning: {max_tokens: N}` - never both (400). `exclude: true` (Chat only)
hides it but still bills it. `reasoning_effort` is a shorthand. Reasoning
tokens count against `max_completion_tokens`; if the model spends all of it
reasoning you get `finish_reason: "length"` and empty `content`. Per-model
options are in the model's `reasoning` object in `/models` (e.g.
`{"mandatory": false, "default_enabled": true}`) and `supported_parameters`.
CourseForge sends no `reasoning` field to OpenRouter.

## Provider routing (the `provider` object)

`order`, `allow_fallbacks` (default true), `require_parameters` (default
false), `data_collection` (`allow|deny`), `zdr`, `enforce_distillable_text`,
`only`, `ignore`, `quantizations`, `sort` (`price|throughput|latency` or
`{by, partition}`), `preferred_min_throughput`, `preferred_max_latency`,
`max_price`. Suffix shortcuts: `:nitro` (throughput, admits priority tier -
can bill at priority rates), `:floor` (price, admits flex tier), `:exacto`
(tool-calling quality). With several sort suffixes the last wins. A manual
`provider.order` disables sticky routing. **In a batch only `provider.only`
and `provider.allow_fallbacks` are accepted.** CourseForge sends no
`provider` object.

## Prompt caching

- **Sticky routing** keeps a conversation on the provider whose cache is warm: 60 min idle expiry; key = `session_id` → `prompt_cache_key` → hash of first system + first non-system message. With `session_id` it activates on the first success; otherwise only after a cache hit is observed.
- **Anthropic (Claude):** explicit `cache_control: {"type":"ephemeral"}` on content blocks, max **4** breakpoints, or one top-level `cache_control` for automatic caching. Writes 1.25× (5 min) or 2× with `"ttl": "1h"`; reads 0.1×. Minimum cacheable prompt 512 tokens on the Claude 5.x family (1,024-4,096 on older ones). **Batch:** lines run concurrently, so use `ttl: "1h"` on the shared prefix.
- **Gemini:** needs `cache_control` breakpoints too; any number may be sent but **only the last one is used**; the first system message is cached whole (no uncached tail inside it). Implicit caching also exists (0.25× reads).
- **Alibaba/Qwen:** explicit `cache_control` like Anthropic (5 min, writes 1.25×, reads 0.1×) on listed models.
- **OpenAI:** automatic (≥1,024 tokens); GPT-5.6+ bills writes at 1.25×. Explicit mode: `prompt_cache_breakpoint: {mode: "explicit"}` on a text block plus root `prompt_cache_options: {mode: "explicit", ttl: "30m"|"12h"}`. Block markers are **interchangeable**: a `cache_control` block becomes a `prompt_cache_breakpoint` toward GPT-5.6+, and vice versa toward Anthropic/Google (TTLs are not translated).
- **DeepSeek, Grok, Moonshot, Groq, Z.AI:** automatic, no markers.
- Cache activity: `usage.prompt_tokens_details.cached_tokens` (reads) and `cache_write_tokens` (writes).

## Web search

| Surface | How | Who decides | Status |
| --- | --- | --- | --- |
| `web` plugin | `plugins: [{"id":"web", "max_uses": N, "max_results": M, "engine": ...}]` | Always searches once on Exa; on native-search models the provider searches (capped by `max_uses`, forwarded to Anthropic) | **deprecated**, still works, runs in front of any model |
| `:online` suffix | `"model": "x/y:online"` | = the plugin | **deprecated** |
| server tool | `tools: [{"type":"openrouter:web_search", "parameters": {"max_uses": N, "max_results": M, "max_total_results": T, "engine": "auto"}}]` | The model, 0..N times | recommended, **beta**; accepted by Chat Completions, Responses, Messages |

Engines: `auto` (native where the provider has it, else Exa), `native`,
`exa`, `firecrawl` (BYOK, refused under ZDR), `parallel`, `perplexity`.
Native search: OpenAI GPT-4.1/GPT-5+/o3/o4-mini, Anthropic Claude 3.5 Haiku
/ 3.7 Sonnet / 4+, Google Gemini 3.x, SpaceXSI Grok 4+, Perplexity.
Prices: Exa $0.007/request (instant/fast/auto; deep $0.012; deep-reasoning
$0.015) incl. 10 results then $0.001/result; Parallel $0.001-$0.005;
Perplexity $0.005; Firecrawl $0.005 + $0.0125/result; native = provider's
price. Results come back as `message.annotations[]` of type `url_citation`.
Usage: `usage.server_tool_use_details.web_search_requests`. **Not in a batch.**

## Usage and cost

Always returned: tokens by native tokenizer, `cost` (credits, = USD),
`is_byok`, `cost_details.upstream_inference_cost` (+ prompt/completions split
on Chat), `prompt_tokens_details.cached_tokens / cache_write_tokens`,
`completion_tokens_details.reasoning_tokens`, `server_tool_use_details`.
After the fact: `GET /api/v1/generation?id=gen-...`. "Zero completion
insurance" (automatic): a response with zero completion tokens and a blank
finish reason, or with `finish_reason: "error"`, is not billed for its tokens -
but search fees, PDF parsing and web fetch that already ran still are. A
`length` or `content_filter` answer **is** billed.

## Models catalogue (summary)

`GET /api/v1/models` → `{data: [...], total_count, links: {next: null}}`.
Per model: `id`, `canonical_slug`, `name`, `created`, `context_length`,
`architecture{modality,input_modalities,output_modalities,tokenizer}`,
`pricing{prompt,completion,input_cache_read,input_cache_write,input_cache_write_1h,web_search,internal_reasoning,...}`
(**strings, USD per single token**; `"-1"` on routers like `openrouter/auto`),
`top_provider{context_length,max_completion_tokens,is_moderated}`,
`supported_parameters[]`, `default_parameters`, `knowledge_cutoff`,
`expiration_date` (non-null = scheduled removal), `endpoints[]` (API paths
the entry serves; `:batch` entries list only `/api/v1/batches`), `reasoning`,
`alias_target` (on `~` aliases). Default filter is text output only. Details,
query parameters and the variant rules: `references/models-and-account.md`.

## Batch API (summary - read references/batch-api.md before changing the driver)

```json
POST https://openrouter.ai/api/v1/batches        (keys in THIS order; requests last)
{"endpoint": "/v1/chat/completions", "model": "anthropic/claude-sonnet-5.5",
 "requests": [{"custom_id": "cf-page-12", "body": {"messages": [...], "max_completion_tokens": 16000}}]}
→ 202 {"id": "batch-1794949632-...", "object": "batch", "status": "validating", "provider": "Anthropic",
       "created_at": ..., "expires_at": ..., "request_counts": {"total":1,"completed":0,"failed":0},
       "usage": null, "results": null, "error": null}
```

- Endpoints: `/v1/chat/completions`, `/v1/responses`, `/v1/messages`, `/v1/embeddings` (+ `/v1/audio/speech` in the spec). One model, one endpoint per batch. Bodies are the sync bodies; a body's `model`, if present, must equal the batch's.
- A **202 means stored, not valid**: lines are checked afterwards; one bad line → whole batch `failed` with `error.message` naming the `custom_id`.
- Statuses: `validating → in_progress → finalizing → completed`, plus `failed`, `expired`, `cancelling`, `cancelled` (provider-cancelled).
- Results: inline `results[]` on `GET /batches/{id}` once ended, or paged `GET /batches/{id}/results?limit=1..1000&cursor=` (4 MiB pages, 409 while settling, 410 after 30 days). Each row has exactly one of `response{status_code, request_id, body}` or `error{type, message, param, error_type}`. Order is not preserved - match by `custom_id`.
- Price: typically 50% (the `:batch` entry's price is the truth; 20% of twins differed on 2026-11-30). Web search calls bill at standard rates. Submit estimates cost and returns **402** if it exceeds the balance; results can be withheld with 402 when payment gating applies.
- Limits: 200 MB body; request cap per batch, in-progress batches/requests and submits/minute are per account and only stated in the 413/429 message.
- Retention: 30 days from each artifact's write, or `DELETE` sooner (finished batches only; 409 while running; no refund).
- Webhook: optional `callback_url` (public HTTPS) → `batch.completed|failed|expired|cancelled` events signed with `X-OpenRouter-Signature`. CourseForge polls instead.

## How CourseForge implements it

| File | Role |
| --- | --- |
| `src/Ai/Provider/OpenRouterProvider.php` | `final`, extends `OpenAiCompatibleProvider` (the preset driver) with a baked-in `PRESET` (not a row in `Presets.php`). Kind `openrouter` (`Providers::OPENROUTER`). |
| `src/Ai/Batch/Driver/OpenRouterInlineBatch.php` | The batch queue: submit/poll/fetch/release. |
| `src/Ai/Provider/Providers.php` | Catalogue entry for OpenRouter (label, docs, `batch_note`) - not owned by the OpenRouter work; see "Docs and catalogue text" below. |
| `tests/openrouter-body.test.php` | Key order of the create body, on the encoded JSON. |
| `tests/openrouter-current.test.php` | Every fact in this skill that changed in 2026 (queue URL, deadlines, fetch reuse, paging fallback, search in batch, 1h TTL, `~` aliases, `max_completion_tokens`, picker, batch-variant guard, preset rows). |
| `tests/adapters.test.php`, `tests/batch-providers.test.php`, `tests/course-context.test.php` | Older OpenRouter assertions (200-with-error, plugin id `web`, cache markers). |

What the provider does, and why:

1. **Headers:** spec Bearer header (omitted when there is no key, so the public model list works on a fresh account), `HTTP-Referer` from the account's `site_url` (only if set), `X-OpenRouter-Title` **and** `X-Title` from `site_name` or `app.name`.
2. **Model ids:** `plainSlug()` strips only a trailing `:batch` (CourseForge's own queue marker and an OpenRouter catalogue variant at once); every other suffix is a real routing instruction and is kept.
3. **Picker:** `pickModels()` offers entries with no variant suffix whose `endpoints` include `/api/v1/chat/completions` (or that have no `endpoints` field). `batchModels()` = plain slugs with a `:batch` twin. `catalogue()/modelInfo()` annotate prices (USD per token, read from strings), context, output cap, `expires`, and the twin's prices/context/ratio (read, never assumed 0.5).
4. **Body (`payload()`):** inherited OpenAI body with `max_completion_tokens` (PRESET `max_tokens_field`), plain slug; research → `plugins: [{id: "web", max_uses: <searches per page>}]` (never `max_results`); shared context → `prompt_cache_key` always, plus `cache_control: {type: ephemeral}` on every system part when the vendor (after stripping a leading `~`) is `anthropic`, `google` or `qwen`.
5. **Queued line (`batchBody()`):** the live body minus `plugins`/`web_search_options` (refused by the queue), and `ttl: "1h"` on Claude's markers.
6. **Reading answers:** `completionFailure()` implements the error → finish_reason → content order (`error`, `length` and `content_filter` are failures); `failureText()` prefixes the typed `error_type` (from `metadata` or beside the message) and appends `provider_code`. Used by `chat()` (`assertBodyOk`) and by every batch row.
7. **Capabilities:** `supportsBatch()` = base URL + key; `probe()` answers YES without network (the generic probe looks for an OpenAI file lane OpenRouter does not have); `canCancel()` false; `searchNote()` states the price and that the queue cannot search.
8. **Submit guard (`assertQueueModel()`):** with a readable catalogue, refuses a model the catalogue does not know, and one with no `:batch` twin when the catalogue lists twins at all; a `:batch` twin alone (live slug gone) is accepted. A catalogue that cannot be fetched never blocks.

What the driver does, and why:

1. **Submit:** encodes every line once (unique non-empty `custom_id`, `model` removed from each body), chunks by measured bytes against `BatchLimits(10000 requests, 64 MB)`, POSTs `{endpoint, model, requests}` as one literal (key order!), halves a chunk once on 413 / `payload_too_large`, and names any already-accepted batches if a later chunk fails (they cannot be stopped). Handle: first id as `remoteId`, all ids in `ref.batch_ids`, `ref.expires_at` = latest reported deadline, `expiresAt` = max(created + **96 h**, reported) or a later reported value (a deadline that passes early writes off pages a moved batch will still answer), `resultsExpireAt` = created + 30 d.
2. **Poll:** `GET /batches/{id}` for each id on the **long** timeout (the first poll that sees a batch finished receives every result inline); states mapped by name, unknown = running; several batches combine (open states win, then done > expired > failed > cancelled). A single finished batch object is kept in memory for the fetch that follows on the same provider instance (`queue()` is memoised), so the course is downloaded once, not twice.
3. **Fetch:** a generator over inline `results`; if a finished batch came back with `results: null` but has answers, it pages `/results?limit=1000` by `next_cursor` (400 on the first page = nothing to page; 409 = not ready, raised so the run stays open).
4. **Rows:** row `error` → failed (status `expired` if the typed word says so); non-2xx `status_code` → failed with the body's error; 2xx → `completionFailure()` then `batchText()`; empty text → failed; `usage` (with `cost`) kept.
5. **Release:** after the batch driver has applied every answer, `DELETE /batches/{id}` for each part; 404 counts as done; other failures are collected and raised once (the run driver only logs them).
6. **Errors:** non-JSON → "check the base URL"; 401/403 (note the "cookie" wording); 402 credits (submit estimate or withheld results); 409 settling; 410 deleted after 30 days; 429 rate/in-progress limits.

Invariants - do not break:

- `body()` must stay **one literal** `endpoint, model, requests`; never `array_merge`/`+` it. If you add `provider`, `callback_url` or `completion_window`, put them **before** `requests` and extend the test.
- A queued line must never carry `plugins`, `web_search_options`, `:online`, `stream`, or `provider` (it is ignored inside a body and rejected at top level unless `only`/`allow_fallbacks`).
- Never strip any suffix but `:batch`; never send a `:batch` slug upstream.
- Read the failure before the text, on both paths.
- Treat `pricing.*` as USD **per token** strings; never per 1K.
- No cancel: `canCancel()` stays false until a cancel endpoint is documented.

## Known gaps and proposals (as of 2026-11-30)

- **Server tool migration:** the live path still uses the deprecated `web` plugin. Moving to `tools: [{type: "openrouter:web_search", parameters: {max_uses: N}}]` is a one-block change in `payload()`, but `tests/batch-providers.test.php` asserts `plugins[0].id === "web"` and must change with it. Open question (**UNVERIFIED**): what a model without tool support does with a server tool (ignore it, or 404 "no endpoints support tool use"?). The plugin works on every model.
- **Deadline refresh:** `ref.expires_at` carries the current provider deadline on every poll, but `BatchDriver` (src/Ai/Run) never moves a run's `expires_at` after submit; the 96 h floor in the handle is what keeps a moved batch alive.
- **Bounded memory:** the poll that first sees a batch finished downloads every inline result; a very large run could instead poll `/results?limit=1` (409 = running) and page. Not done because the status/counts then need a second call.
- **Native search in a batch:** the quickstart suggests the provider's own search tool on `/v1/responses` or `/v1/messages` batches; CourseForge's queue uses `/v1/chat/completions` only, so queued pages are written without search.
- **OpenAI explicit caching through OpenRouter:** markers + `prompt_cache_options.mode: explicit` would limit GPT-5.6+ cache writes to the shared part, as `OpenAiProvider` does natively; not done.
- **`-1` prices:** router entries (`openrouter/auto`, `~...-latest` routers) carry `-1`; `catalogue()` stores it as-is. Nothing in CourseForge reads those prices today.

## Docs and catalogue text that must agree with this (not in the OpenRouter files)

`docs/pages/providers.md` (table row "yes, `/api/beta/batches`" and the
OpenRouter section), the generated `docs.md`, `docs/pages/research.md` (only
OpenAI is named as unable to search in a batch), `docs/pages/token-economy.md`,
`Providers.php` (`batch_note` "beta API with no published size limits"). Fix
them together with the code.

## How to re-verify

```bash
# The doc index, then any page as markdown (append .md to the page URL)
curl -s https://openrouter.ai/docs/llms.txt | head -50
curl -s https://openrouter.ai/docs/guides/features/batch-api.md
curl -s https://openrouter.ai/docs/batch-quickstart.md
# What changed, generated from the OpenAPI spec
curl -s https://openrouter.ai/docs/changelog.md | head -200
# The spec for one operation (request/response schemas, status codes)
curl -s https://openrouter.ai/docs/api/api-reference/batch/create-a-batch.md
curl -s https://openrouter.ai/docs/api/api-reference/chat/create-a-chat-completion.md
# Live catalogue (no key): count, variants, fields
curl -s https://openrouter.ai/api/v1/models | php -r '$d=json_decode(stream_get_contents(STDIN),true)["data"]; echo count($d),"\n";'
# Route existence without a key: 401 JSON = route exists, 404 JSON = it does not
curl -s -o /dev/null -w "%{http_code}\n" https://openrouter.ai/api/v1/batches
```

Then run `tests/run.php openrouter` on both PHP images.

## Sources (all checked 2026-11-30)

- https://openrouter.ai/docs/llms.txt and https://openrouter.ai/docs/_llms/docs.txt, https://openrouter.ai/docs/_llms/api-reference.txt
- https://openrouter.ai/docs/guides/features/batch-api.md
- https://openrouter.ai/docs/batch-quickstart.md
- https://openrouter.ai/docs/api/api-reference/batch/create-a-batch.md (OpenAPI: BatchSubmitBody, BatchObject, BatchResult, status codes)
- https://openrouter.ai/docs/changelog.md (2026-09-25 batch endpoints, 2026-11-24 results route, 2026-07-25 Responses GA)
- https://openrouter.ai/docs/api/api-reference/chat/create-a-chat-completion.md (ChatRequest, OpenRouterWebSearchServerTool, WebSearchPlugin, WebSearchConfig)
- https://openrouter.ai/docs/api_reference/overview.md (response format, finish reasons, headers, generation stats)
- https://openrouter.ai/docs/api_reference/errors-and-debugging.md
- https://openrouter.ai/docs/api_reference/authentication.md
- https://openrouter.ai/docs/api_reference/limits.md
- https://openrouter.ai/docs/api_reference/models.md
- https://openrouter.ai/docs/api_reference/versioning.md
- https://openrouter.ai/docs/guides/routing/model-variants/overview.md
- https://openrouter.ai/docs/guides/routing/provider-selection.md
- https://openrouter.ai/docs/guides/best-practices/prompt-caching.md
- https://openrouter.ai/docs/guides/best-practices/reasoning-tokens.md
- https://openrouter.ai/docs/guides/features/plugins/web-search.md
- https://openrouter.ai/docs/guides/features/server-tools.md and https://openrouter.ai/docs/guides/features/server-tools/web-search.md
- https://openrouter.ai/docs/cookbook/administration/usage-accounting.md
- https://openrouter.ai/docs/app-attribution.md
- https://openrouter.ai/api/v1/models (live, unauthenticated: 475 entries, 96 `:batch`, 10 `:free`, 19 `~`)
- Live route checks (unauthenticated): `/api/v1/batches` → 401 JSON, `/api/beta/batches` → 401 JSON, `/api/beta/nonexistent` → 404 JSON
