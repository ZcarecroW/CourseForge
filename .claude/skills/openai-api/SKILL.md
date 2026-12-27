---
name: openai-api
description: The OpenAI platform API as it stood on 2026-11-30, used from raw PHP and cURL with no SDK - the current model lineup (GPT-6.2 Astra/Sol, GPT-6.1 Terra/Sol, GPT-6 Luna/Sol/Astra, GPT-5.6 Sol/Terra/Luna, GPT-5.5, chat-latest) with ids, context, prices, reasoning-effort support and shutdown dates; the Responses API and Chat Completions request/response shapes; reasoning effort, verbosity, reasoning.mode; prompt caching (prompt_cache_key, prompt_cache_options, prompt_cache_breakpoint, cache-write billing from gpt-5.6); the web_search tool and search models; the Batch and Files APIs; errors, rate limits and Retry-After; the deprecation timeline; regional data-residency hosts; and how CourseForge implements each of these. Load it before touching src/Ai/Provider/OpenAiProvider.php, src/Ai/Batch/Driver/OpenAiFileBatch.php, src/Ai/Provider/OpenAiCompatibleProvider.php, tests/openai-current.test.php or tests/provider-wire.test.php, and whenever a task mentions OpenAI, GPT, gpt-5/gpt-6 model ids, o3, chat-latest, max_completion_tokens, max_output_tokens, reasoning_effort, the Responses API, /v1/responses, /v1/chat/completions, web_search, web_search_options, gpt-5-search-api, prompt_cache_key, prompt_cache_options, OpenAI batch, JSONL batch files, output_file_id, error_file_id, shutdown_date or eu.api.openai.com. Your training data is probably older than this: trust this file over memory, and re-verify anything that matters with the URLs in it.
---

# OpenAI API (state of 2026-11-30)

Checked against developers.openai.com on **2026-11-30**. Everything below
was read from the official docs that day unless it is marked
**UNVERIFIED**. If today is much later than that, re-check the sections you
rely on (see "How to re-verify") before changing code.

Long material lives in `references/`:

| File | What is in it |
| --- | --- |
| `references/models.md` | Every current model id with context, output cap, price, cached/cache-write price, reasoning efforts, endpoint support; the full deprecation and shutdown timeline |
| `references/requests.md` | Full JSON request/response examples for Responses and Chat Completions, caching, web search, usage objects, PHP/cURL notes |
| `references/batch-and-files.md` | Batch API and Files API in detail: JSONL line shapes, statuses, limits, expiry, result files, deletion |
| `references/errors-and-limits.md` | Error table, 429/503 codes, Retry-After, rate-limit headers, usage tiers, batch queue limits |

## 0. Since 2026-11-30 (checked 2026-12-27 on developers.openai.com, .md pages)

- **`gpt-6.3-astra`** (2026-12-11) is the new flagship: $8 / $40 (cached $0.40,
  30-min cache write $10, 12-h $20; above 272K input the whole request is billed at
  $16 / $60), 1,050,000 context, 922K max input, 128K output, knowledge 2026-05-18.
  Chat Completions, Responses and **Batch** supported. Efforts `low`, `medium`,
  `high`, `xhigh`, `max` (no `none`); "persistent reasoning" (beta, Responses,
  hosted `clock` tool, omit the effort) is an alternative to a fixed effort.
  CourseForge needs no change: `REASONING`/`CHAT_MODELS` match `gpt-6`, no
  effort is sent, and the model comes from the listing.
- Shut down 2026-12-11: `gpt-5-mini`, `gpt-5-nano`, `gpt-5-pro`, `o3`,
  `o3-pro` (a profile naming one now gets the API's 404). The self-serve
  fine-tuning API closed 2026-12-15 (not used).

## 1. What changed since most training data

If you remember 2024-2025 OpenAI, these are the facts most likely to be wrong
in your head:

- **The lineup is GPT-6.x.** Flagships on 2026-11-30: `gpt-6.2-astra`
  (default recommendation), `gpt-6.2-sol`, `gpt-6.1-terra`, `gpt-6-luna`.
  Also current: `gpt-6.1-sol`, `gpt-6-sol`, `gpt-6-astra`, `gpt-5.6-sol`,
  `gpt-5.6-terra`, `gpt-5.6-luna` (alias `gpt-5.6` -> Sol), `gpt-5.5`,
  `gpt-5.5-pro`, `gpt-5.4`, `gpt-5.4-mini`, `gpt-5.4-pro`, `gpt-5.2`,
  `gpt-5.2-pro`. Names are generation + tier word (Astra > Sol > Terra >
  Luna), not `-mini`/`-nano`.
- **Everything in the GPT-5/6 families is a reasoning model.** GPT-6.2 docs
  say: omit `temperature`, `top_p`, `logprobs`, `top_logprobs` on Chat
  Completions (and `temperature`, `top_p`, `top_logprobs` on Responses).
  GPT-6 Astra explicitly rejects custom temperature/top_p and logprobs.
- **Reasoning effort values are now** `none`, `minimal`, `low`, `medium`,
  `high`, `xhigh`, `max` - not every model takes every value (Astra/6.2 Sol
  reject `none`; 6.1 Sol rejects `none` and `minimal`). Default is `medium`
  on GPT-5.5, 5.6 and GPT-6; **`none` is the default on gpt-5.2, gpt-5.4,
  gpt-5.4-mini**.
- **`reasoning.mode: "pro"`** (Responses, GPT-5.6 and GPT-6) replaced
  separate `-pro` models from 5.6 on. Older `-pro` models are
  Responses-only.
- **`max_tokens` is deprecated** on Chat Completions in favour of
  `max_completion_tokens` (and is "not compatible with o-series"). Responses
  uses `max_output_tokens` (minimum 16).
- **Prompt caching changed fundamentally with gpt-5.6**: explicit cache
  breakpoints (`prompt_cache_breakpoint` on content blocks), request-level
  `prompt_cache_options` (`mode`, `ttl`, `prewarm`), **cache writes are
  billed** (1.25x input for 30m, 2.5x for 12h in Responses), reads 0.1x
  (0.05x on 6.2 Astra/Sol, 6.1 Sol/Terra). `prompt_cache_retention` is
  deprecated. Details in section 5.
- **Instructions placement (GPT-6.2+)**: top-level `instructions` is
  appended *after* `input` and billed uncached every time. Put reusable
  instructions in the first `developer` message.
- **Chat Completions is still supported** ("While Chat Completions remains
  supported, Responses is recommended for all new projects"), but tool
  calling on GPT-6.2 requires Responses, and some models have no Chat
  Completions at all (all `-pro` models, `gpt-5.3-codex`, `gpt-5.6-cyber`,
  `gpt-oss-120b` on OpenAI).
- **`chat-latest` is now a literal model id** (the ChatGPT Instant model),
  not only a suffix. All versioned `gpt-5.x-chat-latest` ids and
  `chatgpt-4o-latest` are shut down. `chat-latest` has **no Batch support**.
- **Search-preview models are gone** (`gpt-4o-search-preview`,
  `gpt-4o-mini-search-preview` shut down 2026-07-23). The Chat Completions
  search model is `gpt-5-search-api` (200k context, "always searches").
- **Assistants API shut down 2026-08-26.** `/v1/prompts` reusable prompts,
  the Evals platform and Agent Builder are scheduled to shut down on
  2026-11-30 (the day this was checked).
- **Priority processing was renamed "Fast"** (2026-07-30); `service_tier`
  values now include `fast` (and `ultrafast` in Responses). Flex is being
  wound down and is not offered on new models (6.2 Astra/Sol).
- **Usage tiers are Build / Launch / Grow** (since 2026-10-06), not 1-5.
- **429 `slow_down` / 503 `server_is_overloaded`** (since 2026-09-02):
  honour `Retry-After` when present.
- **Regional hosts** `us.`, `eu.`, `au.`, `ca.`, `jp.`, `in.`, `sg.`, `kr.`,
  `gb.`, `ae.api.openai.com` serve the same API for data-residency projects.
- **Batch input files expire after 30 days** by default now (Files API
  `expires_after`), and batch result files expire after 30 days unless
  `output_expires_after` is set on the batch.

## 2. Model quick reference

Short version; full tables, cached prices and endpoint matrices are in
`references/models.md`. Prices are USD per 1M tokens, Standard tier, prompts
up to 272K input tokens (longer prompts cost 2x input / 1.5x output on the
1.05M-context models). Batch is 50% of Standard.

| Model id | Context / max out | Input / Output | Reasoning efforts (default) | Chat Compl. | Batch |
| --- | --- | --- | --- | --- | --- |
| `gpt-6.2-astra` | 1.05M / 128K | $8 / $40 | low..max, rejects `none` | yes | yes |
| `gpt-6.2-sol` | 1.05M / 128K | $2 / $10 | low..max, rejects `none` | yes | yes |
| `gpt-6.1-terra` | 1.05M / 128K | $1 / $5 | none..max (medium) | yes | yes |
| `gpt-6.1-sol` | 1.05M / 128K | $2 / $10 | low..max (medium) | yes | yes |
| `gpt-6-sol` | 1.05M / 128K | $2 / $10 | none..max (medium) | yes | yes |
| `gpt-6-astra` | 1.05M / 128K | $10 / $50 | low..max, `none` is a 400 | yes | yes |
| `gpt-6-luna` | 1.05M / 128K | $0.10 / $0.50 | none..max (medium) | yes | yes |
| `gpt-5.6-sol` | 1.05M / 128K | $4 / $20 | none..max (medium) | yes | yes |
| `gpt-5.6-terra` | 1.05M / 128K | $2 / $12 | none..max (medium) | yes | yes |
| `gpt-5.6-luna` | 1.05M / 128K | $0.20 / $1.20 | none..max (medium) | yes | yes |
| `gpt-5.5` | 1.05M / 128K | $5 / $30 | none..xhigh (medium) | yes | yes |
| `gpt-5.5-pro` | 1.05M / 128K | $30 / $180 | medium, high (default), xhigh | **no** | yes (Responses only) |
| `gpt-5.4` | 1.05M / 128K | $2.50 / $15 | none (default)..xhigh | yes | yes |
| `gpt-5.4-mini` | 400K / 128K | $0.75 / $4.50 | none (default)..xhigh | yes | yes |
| `gpt-5.2` | 400K / 128K | $1.75 / $14 | none (default)..xhigh | yes | yes |
| `chat-latest` | 400K / 128K | $5 / $30 | not listed | yes | **no** |
| `gpt-5-search-api` | 200k | $1.25 / $10 | not documented | yes (search model) | **UNVERIFIED** |

"none..max" means `none, low, medium, high, xhigh, max`.

Deprecated but still running on 2026-11-30 (shutdown date): `gpt-5`,
`gpt-5-mini`, `gpt-5-nano`, `gpt-5-pro`, `o3`, `o3-pro` (**2026-12-11**);
`gpt-4o-2024-08-06`, `gpt-4o-2024-11-20`, `gpt-4o-mini-2024-07-18`,
`gpt-4.1-2025-04-14`, `gpt-4.1-mini-2025-04-14` (2027-01-14); `gpt-5.1`,
`gpt-5.4-nano`, `gpt-5.3-codex` (2027-04-01). Already shut down: o1, o1-pro,
o3-mini, o4-mini, gpt-4.1-nano, all `gpt-5.x-chat-latest`, chatgpt-4o-latest,
gpt-4o search previews, all codex before 5.3, deep-research models,
computer-use-preview, gpt-3.5-turbo, gpt-4, gpt-4-turbo. Full list:
`references/models.md`.

`GET /v1/models` returns only `id`, `object`, `created`, `owned_by` and
`shutdown_date` (date string or null). No capability, context or modality
data - a client has to know the families itself.

## 3. Choosing an endpoint

| Need | Endpoint |
| --- | --- |
| Plain text generation, any current model except Responses-only ones | `POST /v1/chat/completions` or `POST /v1/responses` |
| Hosted tools (web_search, file_search, code interpreter, MCP...) | `POST /v1/responses` only (Chat Completions only has the search *models*) |
| `-pro` models, `gpt-5.3-codex`, `gpt-5.6-cyber` | `POST /v1/responses` only |
| Function calling on GPT-6.2 | Responses only ("tool calling requires Responses") |
| 50%-off async | `POST /v1/batches` over an uploaded JSONL file |
| 30-40% off, 2h/8h window (beta, Nov 2026) | Responses with `background: true` and `background_options.completion_window: "2h"|"8h"` |

## 4. Request essentials

### Chat Completions (`POST /v1/chat/completions`)

```json
{
  "model": "gpt-6.2-sol",
  "messages": [
    {"role": "developer", "content": "You write one course page."},
    {"role": "user", "content": "Write page 3.2: ..."}
  ],
  "max_completion_tokens": 16000,
  "reasoning_effort": "medium",
  "verbosity": "medium",
  "store": false
}
```

- `store` defaults to **false** here. `messages[].role` may be `developer`,
  `system`, `user`, `assistant`, `tool`.
- Text is `choices[0].message.content` (a string on OpenAI itself).
  `finish_reason`: `stop`, `length`, `content_filter`, `tool_calls`,
  `function_call` (deprecated).
  `length` arrives with partial text - never store it as finished.
- Usage: `usage.prompt_tokens`, `completion_tokens`, `total_tokens`,
  `prompt_tokens_details.cached_tokens`,
  `prompt_tokens_details.cache_write_tokens`,
  `completion_tokens_details.reasoning_tokens`.
- `web_search_options: {search_context_size, user_location}` only on search
  models (`gpt-5-search-api`).
- `n` other than default is rejected by newer models (even `n=1` explicit).
- `prompt_cache_options` here takes `mode` and `ttl: "30m"` only (12h is
  Responses-only at request level).

### Responses (`POST /v1/responses`)

```json
{
  "model": "gpt-6.2-sol",
  "input": [
    {"role": "developer", "content": [{"type": "input_text", "text": "Shared course context..."}]},
    {"role": "user", "content": [{"type": "input_text", "text": "Write page 3.2: ..."}]}
  ],
  "max_output_tokens": 16000,
  "reasoning": {"effort": "medium"},
  "text": {"verbosity": "medium"},
  "store": false
}
```

- **`store` defaults to true** (kept at least 30 days). Send `false` unless
  you need `previous_response_id`.
- `status`: `completed`, `failed`, `in_progress`, `cancelled`, `queued`,
  `incomplete`. `incomplete_details.reason`: `max_output_tokens`,
  `max_messages`, `content_filter`, `steered`. An incomplete response can
  carry partial text, or none at all (reasoning used the whole cap).
- `output[]` is a list of items: `reasoning`, `web_search_call`, `message`,
  `function_call`, ... A `message` has `content[]` of `output_text`
  (`text`, `annotations`) or `refusal` (`refusal`), and may carry
  `phase: "commentary" | "final_answer"`. With tools, the model can write
  commentary messages between tool calls: read the **last** message (or the
  one with `phase: final_answer`), not the first.
- `output_text` is an SDK convenience; over raw HTTP, walk `output[]`.
- Usage: `usage.input_tokens`, `input_tokens_details.cached_tokens`,
  `input_tokens_details.cache_write_tokens`
  (+ `cache_write_tokens_details.ttl_30m_tokens` / `ttl_12h_tokens`),
  `output_tokens`, `output_tokens_details.reasoning_tokens`, `total_tokens`.
- `max_tool_calls`: cap on **all built-in tool calls** in the response;
  further attempts are ignored.
- `reasoning.context`: `auto`, `current_turn`, `all_turns` (5.6 family
  defaults to `all_turns`). `reasoning.summary`: `auto`/`concise`/`detailed`.
- `include` values worth knowing: `web_search_call.action.sources`,
  `web_search_call.results`, `reasoning.encrypted_content`,
  `message.output_text.logprobs`.

### Reasoning and token budgets

- Both `max_completion_tokens` and `max_output_tokens` include hidden
  reasoning tokens. Too small a cap returns `finish_reason: length` /
  `status: incomplete` with little or no visible text, billed. The reasoning
  guide suggests reserving "at least 25,000 tokens" when starting out.
- Reasoning tokens are billed as output tokens and reported in
  `*_tokens_details.reasoning_tokens`.
- Sampling parameters: treat `temperature`/`top_p`/`logprobs` as
  **unsupported** on every GPT-5.x/6.x/o-series model. (Some GPT-5.x models
  accepted them at effort `none`; the GPT-6.2 guide lists no exception.)
  Non-reasoning models (`gpt-4.1`, `gpt-4o` snapshots) still take them.

## 5. Prompt caching

### GPT-5.6 and later (incl. all GPT-6)

- Breakpoint on a content block: `"prompt_cache_breakpoint": {"mode":
  "explicit"}` (optional `"ttl": "30m"|"12h"`). Supported on `input_text`
  (Responses) and on text/image/audio/file parts of developer, system, user
  and tool messages (Chat Completions, `type: "text"` parts).
- Request level: `"prompt_cache_options": {"mode": "implicit"|"explicit",
  "ttl": "30m"|"12h", "prewarm": true}` (Responses also has
  `comparison_response_id` for diagnostics). Chat Completions: `mode`, and
  `ttl: "30m"` only.
- `mode: "implicit"` (default): one automatic breakpoint at the end of the
  latest eligible message, plus up to 3 explicit ones written.
  `mode: "explicit"`: no automatic breakpoint, up to the latest **4**
  explicit breakpoints written; **no breakpoints = no caching at all**.
  Extra breakpoints are not an error; only the latest four are written.
- Billing: write 1.25x (30m) / 2.5x (12h, Responses) of the uncached input
  rate; read 0.1x (0.05x on gpt-6.2-astra, gpt-6.2-sol, gpt-6.1-sol,
  gpt-6.1-terra). Content after the last explicit breakpoint is billed at
  the plain rate with no write charge - that is the point of explicit mode.
- Minimum cacheable prefix: 1,024 visible tokens.
- Top-level `instructions` cannot hold a breakpoint; on GPT-6.2+ it is
  appended after `input` anyway.
- `prompt_cache_key` is optional and now mainly separates cache accounting
  (e.g. per customer).
- Lookup boundaries (explicit mode): the first 2 and latest 50 explicit
  breakpoints.

### Earlier models (gpt-5.5 and before)

- Implicit only; breakpoints at model-dependent intervals (2,048 tokens on
  gpt-5.5). No write charge. `prompt_cache_key` helps routing (aim for ~15
  requests/minute per key). `prompt_cache_retention`: `in_memory` | `24h`
  (default `24h` for non-ZDR orgs since 2026-05-29; gpt-5.5 takes `24h`
  only). Deprecated in favour of `prompt_cache_options.ttl` on 5.6+.
- Sending `prompt_cache_options` to these models: **UNVERIFIED** whether it
  is ignored or a 400 - CourseForge never sends it there.

## 6. Web search

- Responses tool: `{"type": "web_search"}` (versioned alias
  `web_search_2025_08_26`; legacy `web_search_preview` lacks the newer
  controls). Options: `search_context_size` (`low`|`medium`|`high`),
  `filters.allowed_domains` / `blocked_domains` (up to 100, no scheme),
  `user_location` (`type: "approximate"`, `country`, `city`, `region`,
  `timezone`), `external_web_access` (default true), `return_token_budget`
  (`default`|`unlimited`, GPT-5+ reasoning only), image search via
  `search_content_types`.
- `tool_choice: "auto"` makes search optional; `"required"` forces it.
- Output: `web_search_call` items (`action.type`: `search`, `open_page`,
  `find_in_page`) and a `message` whose `output_text.annotations[]` holds
  `url_citation` (`start_index`, `end_index`, `url`, `title`). Displayed
  results must show citations as clickable links.
- Search context window is capped at 128k regardless of the model.
- gpt-5 at effort `minimal` cannot search ("requires reasoning effort above
  minimal").
- Pricing: **$10 per 1,000 calls + search content tokens at the model's
  rates** (web_search and web_search_preview on reasoning models);
  web_search_preview on non-reasoning models $25/1k calls, content free;
  gpt-4o-mini/gpt-4.1-mini with web_search bill a fixed 8,000 input tokens
  per call.
- Chat Completions: only search models (`gpt-5-search-api`), configured with
  `web_search_options`; they always search; no domain filters.
- **Batch + web search: officially undocumented.** Developers reported
  `web_search_unsupported` ("Web search is not supported in the Batch API")
  on `/v1/responses` batch lines in Jul and Oct 2025
  (community.openai.com); no OpenAI doc or changelog entry up to
  2026-11-30 says otherwise. Treat as unsupported until a test batch proves
  it.

## 7. Batch and Files (summary; details in references/batch-and-files.md)

1. `POST /v1/files` multipart: `file` (the `.jsonl`), `purpose=batch`,
   optional `expires_after[anchor]=created_at`, `expires_after[seconds]`
   (3600-2592000). Batch-purpose files expire after 30 days by default.
2. Each line: `{"custom_id": "...", "method": "POST", "url":
   "/v1/chat/completions", "body": {...}}`. One model per file; `custom_id`
   unique; `stream: true` rejected; `url` must equal the batch `endpoint`.
3. `POST /v1/batches` `{"input_file_id", "endpoint", "completion_window":
   "24h", "metadata"?, "output_expires_after"?: {"anchor": "created_at",
   "seconds": N}}`. Endpoints: `/v1/responses`, `/v1/chat/completions`,
   `/v1/embeddings`, `/v1/completions`, `/v1/moderations`,
   `/v1/images/generations`, `/v1/images/edits`. Only `24h` is accepted.
4. Poll `GET /v1/batches/{id}`: `validating` -> `in_progress` ->
   `finalizing` -> `completed`; or `failed` (validation, see
   `errors.data[]` with `code`, `line`, `message`, `param`), `expired`,
   `cancelling` (up to 10 min) -> `cancelled`. `request_counts {total,
   completed, failed}`; `usage` on batches created after 2025-09-07.
5. Download `GET /v1/files/{output_file_id}/content` **and**
   `{error_file_id}` (null when nothing failed). Lines are in arbitrary
   order; match by `custom_id`. Each: `{"id", "custom_id", "response":
   {"status_code", "request_id", "body"}, "error"}`. A 200 download can hold
   per-line 4xx/5xx; expired requests appear in the error file with
   `error.code: "batch_expired"`; completed work in an expired or cancelled
   batch is still in the output file and is billed.
6. Limits: 50,000 requests, 200 MB per input file, 2,000 batches/hour,
   per-model queued-input-token limit (shared with 2h/8h background
   requests), no output-token limit, does not consume normal RPM/TPM.
7. `DELETE /v1/files/{id}` removes a file; `POST /v1/batches/{id}/cancel`.

## 8. Errors and retries (summary; details in references/errors-and-limits.md)

- Body: `{"error": {"message", "type", "param", "code"}}`.
- 400 invalid request (incl. unsupported parameter - the message names
  it); 401 bad key / IP not allowlisted; 403 unsupported country or missing
  access (e.g. Daybreak cyber access); a model sent to an endpoint it does
  not serve, or an unknown model id, is a 4xx (exact status and code
  **UNVERIFIED** - read the message); 429 with codes `rate_limit_exceeded`, `slow_down`,
  `credit_balance_exhausted`, `organization_spend_limit_exceeded`,
  `project_spend_limit_exceeded`, `organization_usage_limit_exceeded`
  (`type` may still be `insufficient_quota`); 500 server error; 503
  `server_is_overloaded`.
- Retry only 429 `slow_down`/`rate_limit_exceeded`, 500 and 503, honouring
  `Retry-After` (seconds) when present, otherwise exponential backoff with
  jitter. Never retry spend/credit 429s - they need a human.
- Headers: `x-ratelimit-limit-requests`, `-tokens`,
  `x-ratelimit-remaining-requests`, `-tokens`, `x-ratelimit-reset-requests`,
  `-tokens` (e.g. `6m0s`), project-token variants.

## 9. How CourseForge implements this

Files: `src/Ai/Provider/OpenAiProvider.php` (OpenAI itself),
`src/Ai/Provider/OpenAiCompatibleProvider.php` (the shared chat/batch body
and every preset gateway - parent class), `src/Ai/Batch/Driver/OpenAiFileBatch.php`
(upload/create/poll/fetch/cancel/release for every file-JSONL queue),
`src/Ai/AiRequest.php` (neutral request: system, user, context segments,
research flag, maxSearches), `src/Ai/PageGenerator.php` (builds context:
course segment, chapter segment, then system and user).

Invariants and decisions (check them before changing anything):

1. **Which host is OpenAI.** `OpenAiProvider::isOpenAiHost()` accepts
   `api.openai.com` and `*.api.openai.com` (regional data-residency hosts,
   added 2026-11-30). Everything OpenAI-specific (curated picker, cache
   fields, Responses routing, `max_completion_tokens`, label "OpenAI",
   documented queue) applies only there; any other host on this class is a
   pre-4.0 gateway account and gets the generic behaviour.
2. **Default lane is Chat Completions** (`spec->chatPath`). The output cap
   is `max_completion_tokens` on OpenAI (PRESET `max_tokens_field`), and
   `max_tokens` on legacy gateways, renamed by `tuneForModel()` for
   reasoning models.
3. **Reasoning detection is by id**: `REASONING =
   /^(gpt-([5-9]|[1-9]\d)|o[134])/i` minus ids ending `chat-latest`
   (`isReasoning()`). Reasoning models get `temperature`, `top_p`,
   penalties, `logit_bias`, `logprobs`, `top_logprobs` stripped. A 400 that
   names one of those is retried once without it
   (`retryWithoutRejectedParams()` live; the queue has no retry, so the
   batch body must be right first time).
4. **Responses lane** (`chat()` -> `responsesPayload()`): used for (a) a
   live page with `research` on a model that is not search-tuned, and (b)
   any page for a `RESPONSES_ONLY` model (`-pro`, codex, cyber) on OpenAI's
   host. Body: developer message of `input_text` blocks (context segments
   then system text), user message, `store: false`, `max_output_tokens`,
   `tools: [{type: web_search}]` and `max_tool_calls` only when searching,
   `temperature` only for non-reasoning models, `prompt_cache_key` when
   there is shared context. A 400 blaming the tool falls back to Chat
   Completions without search - or, for a Responses-only model, to
   Responses without the tool. `readResponse()` refuses `incomplete`,
   `failed`, refusals and empty output, and reads the last `message`.
5. **Search-tuned models** (`SEARCH_MODELS`, e.g. `gpt-5-search-api`) stay
   on Chat Completions with `web_search_options: {}` when researching.
6. **Prompt cache**: on OpenAI's host, any request with shared context gets
   `prompt_cache_key = AiRequest::cacheKey()`. For `cachesExplicitly()`
   models (gpt-5.6 and later, parsed from `gpt-<major>.<minor>`), every
   system part (course segment, chapter segment, system text - at most 3,
   under the 4-write cap) becomes a content part with
   `prompt_cache_breakpoint: {mode: explicit}` and the request gets
   `prompt_cache_options: {mode: explicit}`, so the per-page brief after
   the last point is never billed as a write. Never sent to gateways. A 400
   naming `prompt_cache` is retried once without any cache fields.
7. **Queue never searches.** `batchBody()` is `payload()` - a Chat
   Completions body; no tools. `searchNote()` tells the user queued pages
   are written from model knowledge.
8. **Batch model list** (`batchModels()`, filled as a side effect of
   `models()`): picked chat models minus ids ending `chat-latest` /
   `chatgpt-4o-latest`, minus `RESPONSES_ONLY`, minus `SEARCH_MODELS`. An
   empty list means "did not say", never "none". The UI warns, it does not
   block.
9. **Picker curation**: `CHAT_MODELS` pattern plus `ALSO_CHAT` endings,
   minus `NOT_CHAT` substrings (audio, realtime, transcribe, tts, image,
   embedding, moderation, search-preview); falls back to the raw list if
   the intersection is empty. `shutdown_date` becomes a notice
   ("Scheduled for shutdown on YYYY-MM-DD.").
10. **Batch driver** (`OpenAiFileBatch`): refuses duplicate `custom_id`s;
    chunks by bytes (`JsonlChunker`, ceiling = min(200 MB, memory_limit/5));
    one run = one remote batch; reads both result files with a streaming
    cURL write callback (`batchStream()`), where only a missing **error**
    file is benign; judges each line by `error` object/string, then
    `response.status_code`, then `batchFailure()` (`finish_reason` length /
    content_filter / error), then empty text; maps `batch_expired` to
    EXPIRED; deletes the input file in `release()` and leaves the result
    files; `retentionDeadline` = batch `created_at` + 30 days.
11. **Organisation header**: `OpenAI-Organization` is sent only when the
    account has one.

Tests that pin this: `tests/openai-current.test.php` (regional hosts, cap
name, Responses-only routing, batch exclusions, GPT-6.2),
`tests/provider-wire.test.php` (Responses search lane, readResponse),
`tests/batch-providers.test.php` (catalogue, batch exclusions, research
fields), `tests/course-context.test.php` (explicit cache body),
`tests/review-fixes.test.php` (chat-latest is not reasoning). Run:
`MSYS_NO_PATHCONV=1 docker run --rm -v "<project>:/app" -w /app cf-php:8.6 php -d memory_limit=2G tests/run.php openai`
(and the same with `cf-php:8.1` - PHP 8.1 is the floor).

### Known gaps / ideas not implemented (as of 2026-11-30)

- (Done in 5.6) `reasoning_effort` / `reasoning.effort` is sent when a course
  sets **Thinking effort** (`page_effort`), only to reasoning models, and
  dropped on a 400 that names it. Left at "As the model decides" nothing is
  sent (`none` on gpt-5.2/5.4, `medium` on 5.5/5.6/6). The earlier pages of a
  chapter go into the user turn as parts, with a cache point behind the last.
- Batch lines could use `/v1/responses` (needed to queue `gpt-5-pro`,
  `gpt-5.5-pro`, `o3-pro`), but the driver and `batchText()` /
  `batchFailure()` read only the Chat Completions shape.
- `Retry-After` is not read; the run drivers requeue a failed page up to
  its attempt limit instead.
- Cache usage fields (`cached_tokens`, `cache_write_tokens`) are not
  recorded anywhere.
- `batchReadiness()` in `Providers.php` would see an empty `batchModels()`
  on a fresh OpenAiProvider (the list is filled only by `models()`); it has
  no caller today.

## 10. Pitfalls when writing raw PHP/cURL against this API

- Send `Authorization: Bearer <key>`; optional `OpenAI-Organization`,
  `OpenAI-Project`. JSON bodies with `Content-Type: application/json`.
- Do not follow redirects with the key in a header (CourseForge sets
  `CURLOPT_FOLLOWLOCATION => false`).
- `web_search_options` must encode as `{}` not `[]` - use `new \stdClass()`
  in PHP; an empty PHP array encodes as a JSON list.
- Batch result files can be tens of MB: stream them line by line; never
  `json_decode` the whole download.
- The batch `endpoint` value is a path (`/v1/chat/completions`), while the
  request URL is base URL + `/batches`. On api.openai.com both include
  `/v1`; on other gateways they differ (Groq).
- Multipart upload: let cURL build the boundary; do not set
  `Content-Type: application/json` on it.
- `max_output_tokens` minimum is 16.
- On Responses, `store` defaults to true: send `false` explicitly.
- `chat-latest` changes underneath you ("regularly updated") and is
  "not recommended for API use".

## How to re-verify (append `.md` to any docs URL for raw Markdown)

```bash
B=https://developers.openai.com
curl -sL $B/api/docs/models.md            # lineup + recommended default
curl -sL $B/api/docs/models/all.md        # every model incl. deprecated
curl -sL $B/api/docs/models/gpt-6.2-sol.md   # per-model: endpoints, efforts, prices, rate limits
curl -sL $B/api/docs/deprecations.md
curl -sL $B/api/docs/changelog.md
curl -sL $B/api/docs/pricing.md
curl -sL $B/api/docs/guides/prompt-caching.md
curl -sL $B/api/docs/guides/batch.md
curl -sL $B/api/docs/guides/tools-web-search.md
curl -sL $B/api/docs/guides/reasoning.md
curl -sL $B/api/docs/guides/latest-model.md
curl -sL $B/api/docs/guides/error-codes.md
curl -sL $B/api/docs/guides/rate-limits.md
curl -sL $B/api/docs/guides/data-residency.md
curl -sL $B/api/reference/resources/responses/methods/create.md      # 560 KB: grep it
curl -sL $B/api/reference/resources/chat/subresources/completions/methods/create.md
curl -sL $B/api/reference/resources/batches/methods/create.md
curl -sL $B/api/reference/resources/files.md
curl -sL $B/api/reference/resources/models.md
```

platform.openai.com/docs/* now 301-redirects to developers.openai.com.
What to grep for when checking: `prompt_cache_options`,
`prompt_cache_breakpoint`, `max_tool_calls`, `max_completion_tokens`,
`reasoning_effort`, `| Batch |`, `| Chat Completions |`, `shutdown`.

## Sources (all checked 2026-11-30)

- https://developers.openai.com/api/docs/models
- https://developers.openai.com/api/docs/models/all
- https://developers.openai.com/api/docs/models/gpt-6.2-astra , gpt-6.2-sol, gpt-6.1-terra, gpt-6.1-sol, gpt-6-sol, gpt-6-astra, gpt-6-luna, gpt-5.6-sol, gpt-5.6-terra, gpt-5.6-luna, gpt-5.5, gpt-5.5-pro, gpt-5.4, gpt-5.4-mini, gpt-5.4-pro, gpt-5.2, gpt-5.2-pro, gpt-5.3-codex, gpt-5.6-cyber, gpt-6-cyber, gpt-5-pro, o3-pro, o3, chat-latest (same path pattern)
- https://developers.openai.com/api/docs/deprecations
- https://developers.openai.com/api/docs/changelog
- https://developers.openai.com/api/docs/pricing
- https://developers.openai.com/api/docs/guides/prompt-caching
- https://developers.openai.com/api/docs/guides/batch
- https://developers.openai.com/api/docs/guides/tools-web-search
- https://developers.openai.com/api/docs/guides/reasoning
- https://developers.openai.com/api/docs/guides/latest-model
- https://developers.openai.com/api/docs/guides/migrate-to-responses
- https://developers.openai.com/api/docs/guides/error-codes
- https://developers.openai.com/api/docs/guides/rate-limits
- https://developers.openai.com/api/docs/guides/data-residency
- https://developers.openai.com/api/reference/resources/responses/methods/create
- https://developers.openai.com/api/reference/resources/chat/subresources/completions/methods/create
- https://developers.openai.com/api/reference/resources/batches
- https://developers.openai.com/api/reference/resources/files
- https://developers.openai.com/api/reference/resources/models
- Community reports on Batch + web search (not official):
  https://community.openai.com/t/batch-api-is-web-search-supported-for-v1-responses-getting-web-search-unsupported-on-every-line/1361886 ,
  https://community.openai.com/t/web-search-is-not-support-with-batch-api/1306968
