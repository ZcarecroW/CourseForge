---
name: anthropic-api
description: The Claude API (Anthropic Messages API) as it stood on 2026-11-30, used from raw PHP/cURL with no SDK - API version `anthropic-version: 2026-10-21`, every current model id with context, output cap, prices, thinking and effort rules (Claude Opus 5.5, Sonnet 5.5, Haiku 5.5, Fable 5.2, Mythos 5.x and the older ones still served), what now returns a 400 (sampling parameters, budget_tokens, disabled thinking, prefill, forced tool_choice), prompt caching, Message Batches, web search (`web_search_20250305` / `20260209` / `20260318`, dynamic filtering, `pause_turn`), refusals and server-side fallbacks (`server-side-fallback-2026-07-01`, `fallbacks: "default"`), the /v1/models capability listing, errors, rate limits and beta headers - plus exactly how CourseForge's AnthropicProvider and AnthropicInlineBatch implement each of these and which invariants they must keep. Load it before touching src/Ai/Provider/AnthropicProvider.php, src/Ai/Batch/Driver/AnthropicInlineBatch.php, tests/anthropic-current.test.php, tests/provider-wire.test.php (the Claude half), the Anthropic rows of docs/pages/providers.md or token-economy.md, or whenever a task mentions Claude, Anthropic, claude-opus / claude-sonnet / claude-haiku / claude-fable ids, anthropic-version, anthropic-beta, stop_reason refusal, pause_turn, cache_control, Message Batches, web_search tool versions or the models capability listing. Training data from before late 2026 is wrong about much of this; re-verify with the URLs in the Sources section.
---

# Claude API from raw PHP/cURL - state of 2026-11-30

Everything here was checked against platform.claude.com on **2026-11-30**
unless marked otherwise. Facts marked **[unverified]** were not stated on any
page read that day; treat them as working assumptions.

Long material lives in `references/`:

- [references/models-and-pricing.md](references/models-and-pricing.md) - every
  model, every price (standard, cache, batch, fast mode), lifecycle dates, rate
  limits.
- [references/wire-examples.md](references/wire-examples.md) - complete request
  and response JSON (page, refusal, fallback, pause/resume, batch, model
  listing, errors) and PHP 8.1 cURL snippets.
- [references/features.md](references/features.md) - caching, batches, web
  search, refusals/fallbacks and preserved thinking in depth.
- [references/courseforge-implementation.md](references/courseforge-implementation.md) -
  method-by-method map of the two CourseForge files, their invariants, the
  tests that guard them, the 2026-11-30 change log and open proposals.

---

## 0. Since 2026-11-30 (checked 2026-12-27 on platform.claude.com)

**Claude Opus 5.6 and Sonnet 5.6** (`claude-opus-5-6`, `claude-sonnet-5-6`,
released 2026-12-21): 1M context / 128K output, adaptive thinking always on,
default effort `medium` on both, knowledge to Oct 2026. Opus 5.6 $4 / $20
(5m write $5, 1h write $8, read $0.20); Sonnet 5.6 $2 / $10 (2.50 / 4 / 0.10).
Haiku 5.5 and Fable 5.2 stay current. `anthropic-version: 2026-10-21`,
`web_search_20260318` and `server-side-fallback-2026-07-01` are still the
newest.

What breaks on 5.6, and where CourseForge stands (code read 2026-12-27):

| 5.6 change | CourseForge |
|---|---|
| Opus 5.6 needs 30-day data retention; otherwise 400 (ZDR orgs) | API message passed through; such an account keeps `claude-opus-5-5` |
| Sending a thinking block back after editing system, tools or earlier messages -> 400 "bound to a different conversation" (an empty thinking block left out counts) | `resumed()` appends the paused content exactly as it arrived (decoded as objects); `post()` reshapes tools only on the opening request - safe |
| New `stop_reason: schema_enforcement_failed`; nonstandard schema keywords (`nullable`) -> 400 | no structured outputs or strict tools are sent - not affected |
| `output-300k` batch header has no effect | not sent |
| Thinking summaries arrive after the reasoning; empty `thinking_delta` about once a second | no streaming - not affected |
| Writes more concisely; reads more with search tools | watch page length (`min_length`) and the search budget |

`SEED` (the no-listing emergency list) is now haiku-5-5, opus-5-6, sonnet-5-6.
Server-side fallback from Opus 5.6 can retry on `claude-opus-5-5`; it never
retries `general_harms` or `reasoning_extraction`.

## 1. If your training data is older than late 2026, these are wrong

| You may remember | True on 2026-11-30 |
|---|---|
| `anthropic-version: 2023-06-01` | `2026-10-21` (released 2026-10-21). On it, **any** `temperature`, `top_p` or `top_k` is a 400 on **every** model, batch `params` included. `2023-06-01` still works. |
| `thinking: {type: "enabled", budget_tokens: N}` | 400 on Fable 5.x, Mythos 5.x, Opus 5.5 / 5 / 4.8 / 4.7, Sonnet 5.5 / 5, Haiku 5.5. Use adaptive thinking + `output_config.effort`. Still works (deprecated) on Opus 4.6 / Sonnet 4.6; required for thinking on Haiku 4.5. |
| `thinking: {type: "disabled"}` turns thinking off | 400 on Opus 5.5 (every effort), Sonnet 5.5 (use `{type: "between_tools"}`, effort <= high), Fable/Mythos 5.x. Accepted at effort <= high on Opus 5 and Haiku 5.5. |
| `content[0].text` is the answer | Current models think by default; `content` usually starts with a `thinking` block (empty text under the default `display: "omitted"`). Read blocks by `type`. |
| A refusal is an HTTP error | It is **HTTP 200** with `stop_reason: "refusal"` and a `stop_details` object. |
| Assistant prefill for formatting | 400 on every 4.6+ model and Haiku 5.5. |
| `tool_choice: {type: "any"}` / `{type: "tool"}` | 400 on Opus 5.5, Sonnet 5.5, Fable 5.2 / 5.1, Mythos 5.2 / 5.1 (also on count_tokens and Batches). |
| `web_search_20250305` is the search tool | Still valid (basic). `web_search_20260209` adds dynamic filtering; `web_search_20260318` adds `response_inclusion`. |
| 200K context, 8K-64K output | Every current model: 1M context, 128K output (300K on Batches with `output-300k-2026-03-24`). Haiku 4.5 / Opus 4.5 / Sonnet 4.5: 200K / 64K. |
| Cache read = 0.1x | 0.1x on most; **0.05x** on Opus 5.5 / Sonnet 5.5; **0.025x** on Fable/Mythos 5.2 and 5.1. |
| Cache minimum 1024 / 2048 tokens | 512 tokens on the 5.x generation (see section 7). |
| `/v1/models` lists ids and names only | It reports `max_input_tokens` (context), `max_tokens` (output cap), `capabilities`, `line`, `lifecycle`, `retires_at`. There is **no** `context_window` field. |
| SDKs send `x-api-key` | The 2026-10-21 SDK majors send `Authorization: Bearer <key>`; the API accepts **either** header. Raw HTTP may keep `x-api-key`. |
| Messages request max 32 MB | 128 MB since 2026-10-28 (Batches 256 MB, Files 500 MB). |

Model ids that look unfamiliar (Fable, Mythos, Opus 5.5...) are real.

## 2. The wire in one screen

Base URL `https://api.anthropic.com`. Every path starts `/v1`.

| Purpose | Method + path |
|---|---|
| Generate | `POST /v1/messages` |
| Count tokens | `POST /v1/messages/count_tokens` |
| List models (paginated) | `GET /v1/models?limit=1000&after_id=<last_id>` (limit 1-1000, default 20) |
| One model | `GET /v1/models/{id}` |
| Create batch | `POST /v1/messages/batches` |
| Batch status | `GET /v1/messages/batches/{id}` |
| Batch results (JSONL) | `GET /v1/messages/batches/{id}/results` |
| Cancel batch | `POST /v1/messages/batches/{id}/cancel` |
| Delete batch (after it ends) | `DELETE /v1/messages/batches/{id}` |

Headers on **every** call (models and batch routes included):

```
x-api-key: sk-ant-...            (or  Authorization: Bearer sk-ant-...)
anthropic-version: 2026-10-21
content-type: application/json   (on bodies)
anthropic-beta: a,b              (only when a beta feature is used - comma separated)
```

A missing `anthropic-version` is a 400 on every endpoint. An `anthropic-beta`
value that does not exist or is not enabled for the org is a 400:
``Unexpected value(s) `<value>` for the `anthropic-beta` header.``
Every response carries a `request-id` header; error bodies repeat it as
`request_id`. Do not follow redirects with `x-api-key` set (cURL replays custom
headers to the new host).

## 3. Request body (Messages)

Minimal page request, the shape CourseForge sends live:

```json
{
  "model": "claude-opus-5-5",
  "max_tokens": 16000,
  "system": [
    {"type": "text", "text": "<course map>", "cache_control": {"type": "ephemeral"}},
    {"type": "text", "text": "<chapter>",    "cache_control": {"type": "ephemeral"}},
    {"type": "text", "text": "<rules>",      "cache_control": {"type": "ephemeral"}}
  ],
  "messages": [{"role": "user", "content": "Write the page ..."}],
  "tools": [{"type": "web_search_20260318", "name": "web_search", "max_uses": 3, "response_inclusion": "excluded"}],
  "fallbacks": "default"
}
```

with `anthropic-beta: server-side-fallback-2026-07-01` because `fallbacks` is
present.

Field rules that matter:

- `max_tokens` is **required**, >= 1 (0 is allowed only for cache pre-warming,
  never in a batch), and must not exceed the model's `max_tokens` from
  `/v1/models` (exceeding it is a 400, not a truncation). Thinking tokens count
  against it.
- `system` is top-level (string or array of text blocks). A mid-conversation
  `{"role": "system"}` message exists on Opus 5.5 / Opus 5 / Opus 4.8 / Sonnet
  5.5 / Haiku 5.5 / Fable & Mythos 5.x (not Sonnet 5) - CourseForge does not use it.
- `messages` must start with `user` and alternate; the last turn must be
  `user` (prefill is a 400) except when resuming a `pause_turn`, where the
  paused `assistant` turn is last.
- `thinking`: `{type: "adaptive"}`, `{type: "adaptive", display: "summarized"|"omitted"|"updates"}`,
  `{type: "disabled"}`, `{type: "between_tools"}` (Sonnet 5.5 only),
  `{type: "enabled", budget_tokens: N}` (older models only). See section 6.
- `output_config`: `{effort: "low"|"medium"|"high"|"xhigh"|"max"}`, and/or
  `{format: {...}}` for structured outputs (replaces the deprecated top-level
  `output_format`).
- `tools`, `tool_choice` (`auto` | `none` | `any` | `tool`), `stop_sequences`,
  `metadata`, `service_tier`, `container`, `inference_geo` (`"us"` costs 1.1x,
  4.6+ only), `speed: "fast"` (fast mode), `cache_control` (top-level automatic
  caching), `fallbacks`, `stream`.
- **Never** `temperature`, `top_p`, `top_k` on `2026-10-21`.

## 4. Response body and how to read it

```json
{
  "id": "msg_...", "type": "message", "role": "assistant",
  "model": "claude-opus-5-5",
  "content": [
    {"type": "thinking", "thinking": "", "signature": "..."},
    {"type": "text", "text": "# The page ..."}
  ],
  "stop_reason": "end_turn", "stop_sequence": null, "stop_details": null,
  "usage": {
    "input_tokens": 812, "output_tokens": 5120,
    "cache_creation_input_tokens": 0, "cache_read_input_tokens": 11872,
    "cache_creation": {"ephemeral_5m_input_tokens": 0, "ephemeral_1h_input_tokens": 0},
    "server_tool_use": {"web_search_requests": 2}
  }
}
```

`stop_reason` values (all seven, per the stop-reasons page):

| Value | Meaning | What to do |
|---|---|---|
| `end_turn` | finished | use it |
| `max_tokens` | hit `max_tokens` | text is truncated - raise the cap (thinking counts) |
| `stop_sequence` | a stop sequence fired | read `stop_sequence` |
| `tool_use` | a client tool is called (or a server tool waits behind one) | run tools, send `tool_result` |
| `pause_turn` | server-tool loop hit its iteration limit (10 per request live; higher in batches) | send the content back unchanged as an `assistant` turn, same `tools`, same `container` id, no extra user message |
| `refusal` | classifier/model declined; HTTP 200 | read `stop_details`, do not use `content` |
| `model_context_window_exceeded` | response filled the context window | treat as truncated |

Reading rules (all implemented in `AnthropicProvider::readMessage()`):

1. Branch on `stop_reason` **before** touching `content`.
2. Skip every block whose `type` is not `text` - the union grows every release
   (`thinking`, `redacted_thinking`, `server_tool_use`, `*_tool_result`,
   `fallback`, `connector_text`, ...).
3. Join all `text` blocks: a cited answer is split at every citation.
4. With server tools, only the text **after the last** `server_tool_use` /
   `*_tool_result` block is the answer; earlier text is narration.
5. `usage.input_tokens` is only the uncached tail. Total prompt =
   `input_tokens + cache_creation_input_tokens + cache_read_input_tokens`.
6. With fallbacks, top-level `usage` is only the serving attempt;
   `usage.iterations[]` is the per-attempt billing record.

## 5. Models (Claude API, 2026-11-30)

| Model | API id | Context / output | $ in / out per MTok | Cache hit | Default effort | Thinking |
|---|---|---|---|---|---|---|
| Claude Fable 5.2 | `claude-fable-5-2` | 1M / 128K | 8 / 40 | 0.025x ($0.20) | high | adaptive, always on |
| Claude Mythos 5.2 (verified orgs) | `claude-mythos-5-2` | 1M / 128K | 8 / 40 | 0.025x | high | always on |
| Claude Opus 5.5 | `claude-opus-5-5` | 1M / 128K | 4 / 20 | 0.05x ($0.20) | **medium** | adaptive, always on |
| Claude Sonnet 5.5 | `claude-sonnet-5-5` | 1M / 128K | 2 / 10 | 0.05x ($0.10) | high | adaptive (on by default) |
| Claude Haiku 5.5 | `claude-haiku-5-5` | 1M / 128K | 0.10 / 0.50 (<=100K prompt), 0.50 / 2.50 above | 0.1x | **medium** | adaptive (on by default) |
| Claude Fable 5.1 / Mythos 5.1 | `claude-fable-5-1` / `claude-mythos-5-1` | 1M / 128K | 10 / 50 | 0.025x | high | always on |
| Claude Fable 5 / Mythos 5 | `claude-fable-5` / `claude-mythos-5` | 1M / 128K | 10 / 50 | $1 | high | always on |
| Claude Opus 5 | `claude-opus-5` | 1M / 128K | 5 / 25 | 0.1x | high | adaptive (on by default) |
| Claude Opus 4.8 / 4.7 / 4.6 | `claude-opus-4-8` / `-4-7` / `-4-6` | 1M / 128K | 5 / 25 | 0.1x | high | off unless `adaptive` sent |
| Claude Sonnet 5 | `claude-sonnet-5` | 1M / 128K | 2 / 10 | 0.1x | high | adaptive (on by default) |
| Claude Sonnet 4.6 | `claude-sonnet-4-6` | 1M / 128K | 3 / 15 | 0.1x | high | off unless sent |
| Claude Opus 4.5 (retires 2027-01-22) | `claude-opus-4-5-20251101` (alias `claude-opus-4-5`) | 200K / 64K | 5 / 25 | 0.1x | high | `budget_tokens` |
| Claude Haiku 4.5 | `claude-haiku-4-5-20251001` (alias `claude-haiku-4-5`) | 200K / 64K | 1 / 5 | 0.1x | (no effort) | `budget_tokens` |
| Claude Sonnet 4.5 | `claude-sonnet-4-5-20250929` | 200K / 64K | 3 / 15 | 0.1x | - | **retires on the Claude API 2026-11-30** |

Batch = 50% of every price. Cache writes: 5-minute 1.25x, 1-hour 2x base input.
Ids from the 4.6 generation on are dateless pinned snapshots - **never append a
date**. Full tables, fast mode, lifecycle and rate limits:
[references/models-and-pricing.md](references/models-and-pricing.md).

### The Models API is the source of truth

`GET /v1/models` (default lifecycle filter: `active` + `deprecated`; add
`lifecycle=retired` to see retired ones) returns per model: `id`,
`display_name`, `created_at`, `lifecycle`, `deprecated_at`, `retires_at`,
`line` (`opus`/`sonnet`/`haiku`/`fable`/`mythos`/null), `max_input_tokens`
(context), `max_tokens` (output cap), and `capabilities` with keys always
present:

```
batch.supported                      citations.supported
code_execution.supported   <- code run by the code-execution tool may call the
                              request's other tools: programmatic tool calling
                              and DYNAMIC FILTERING for web search/fetch
context_management.{clear_thinking_20251015, clear_tool_uses_20250919, compact_20260112, supported}
effort.{supported, low, medium, high, xhigh (may be null), max}
image_input.supported      pdf_input.supported     structured_outputs.supported
server_tools.{supported, web_search.supported, code_execution.supported}
thinking.{supported, types.{adaptive, enabled, disabled, between_tools}}
```

Added in 2026: `line` (10-01), `thinking.types.disabled` (10-05),
`server_tools` (10-06), `thinking.types.between_tools` (10-15). Example from
the docs: Haiku 4.5 reports `server_tools.code_execution.supported: true` but
`code_execution.supported: false` - it can run code but cannot dynamically
filter search. `allowed_fallback_models` appears only on the **beta** models
endpoint with a `server-side-fallback-*` header.

## 6. Thinking and effort, per model

| Model | Omit `thinking` | `disabled` | `enabled` + budget | `between_tools` | Effort levels |
|---|---|---|---|---|---|
| Fable 5.x / Mythos 5.x | adaptive (always on) | 400 | 400 | 400 | low-max, default high |
| Opus 5.5 | adaptive | **400 at every effort** | 400 | 400 | low-max, default **medium** |
| Opus 5 | adaptive | ok at effort <= high; 400 at xhigh/max | 400 | 400 | low-max, default high |
| Opus 4.8 / 4.7 | **no thinking** | ok | 400 | 400 | low-max |
| Sonnet 5.5 | adaptive | **400** | 400 | ok, effort <= high, no other field | low-max, default high (recalibrated) |
| Sonnet 5 | adaptive | ok | 400 | 400 | low-max |
| Haiku 5.5 | adaptive | ok at <= high | 400 | 400 | low-max, default **medium** |
| Opus 4.6 / Sonnet 4.6 | no thinking | ok | deprecated, works | 400 | low/medium/high/max |
| Haiku 4.5 | no thinking | ok | required (>= 1024, < max_tokens) | - | effort is an error |

- Effort lives at `output_config.effort` (GA, no header). Setting a model's
  default explicitly equals omitting it. **Changing** effort between requests
  invalidates the messages cache (and, on some models, tools/system too).
- Thinking `display` defaults to `"omitted"` (empty `thinking` text, still
  billed) on Fable/Mythos 5.x, Opus 5.5 / 5 / 4.8 / 4.7, Sonnet 5.5 / 5, Haiku
  5.5. `"summarized"` opts back in. `"updates"` (beta
  `thinking-display-updates-2026-08-18`) returns progress notes only.
- On Opus 5.5, Sonnet 5.5 and Fable 5.1+, text written between tool calls can
  come back as `thinking` blocks rather than `text`.
- Thinking blocks must be passed back **unchanged** in multi-turn work; on
  Opus 5.5 / Sonnet 5.5 / Haiku 5.5 / Fable 5.x they are bound to the
  conversation prefix and the account ("preserved thinking"; see
  references/features.md).

## 7. Prompt caching essentials

- `cache_control: {"type": "ephemeral"}` (5 min) or `{"type": "ephemeral", "ttl": "1h"}`
  on any content block; max **4** breakpoints (top-level automatic caching uses
  one slot). No beta header for 1h.
- Render order `tools` -> `system` -> `messages`; any byte change invalidates
  everything after it.
- Longer TTLs must come **before** shorter ones (a 1h entry before any 5m one).
- Minimum cacheable prefix (shorter silently does not cache):
  **512** Fable/Mythos 5.x, Opus 5.5, Opus 5, Sonnet 5.5, Haiku 5.5;
  **1024** Opus 4.8, Sonnet 5, Sonnet 4.6, Sonnet 4.5;
  **2048** Opus 4.7, Mythos Preview; **4096** Opus 4.6, Opus 4.5, Haiku 4.5.
- Each breakpoint looks back at most 20 positions.
- An entry becomes readable only once the first response starts streaming:
  parallel identical requests all pay the write.
- Cache reads do not count toward ITPM rate limits.
- Server tools (web search) add their own automatic 5m cache writes after
  tool results when the request already caches - expected, not an invalidator.

## 8. Message Batches essentials

- Body `{"requests": [{"custom_id": "...", "params": {<Messages body>}}]}`;
  `custom_id` must match `^[a-zA-Z0-9_-]{1,64}$` and be unique.
- Limit **100,000 requests or 256 MB** per batch (413 above). Whether 256 MB
  means 256x10^6 or 256x2^20 bytes is **[unverified]**.
- `params` are validated **asynchronously** - a bad body is accepted and comes
  back as an `errored` result when the batch ends.
- Not allowed in a batch item: `stream: true`, `speed`, **`fallbacks`**,
  `max_tokens: 0`. Most betas are allowed (send the `anthropic-beta` header on
  the create call), e.g. `output-300k-2026-03-24` for 300K output.
- `processing_status`: `in_progress` -> `canceling` -> `ended`. Batches expire
  24 h after creation (unfinished items `expired`, unbilled). Results
  downloadable for **29 days** from creation.
- Result types: `succeeded` | `errored` | `canceled` | `expired`. A refusal is
  `succeeded` with `stop_reason: "refusal"` (no `fallback_credit_token`).
  Results come in **any order** - key by `custom_id`.
- Results use the API version of the request that **created** the batch.
- Web search inside batches is throttled per org (retried automatically).
- Batch requests are not subject to ramp limits; queue size is tier-limited
  (200K / 300K / 500K items in processing for Start / Build / Scale).

## 9. Web search and server tools

| Tool type | Adds | Models |
|---|---|---|
| `web_search_20250305` | basic search; results go straight to context | every model with `server_tools.web_search` |
| `web_search_20260209` | dynamic filtering (model runs code over results first) | 4.6+ and Mythos Preview; needs `capabilities.code_execution.supported` |
| `web_search_20260318` | + `response_inclusion: "full"|"excluded"` | same as 20260209 |

- Optional fields: `max_uses`, `allowed_domains` **or** `blocked_domains`,
  `user_location {type: "approximate", city, region, country, timezone}`,
  `allowed_callers` (`["direct"]`, `["code_execution_20260120"]`).
- On 20260209+ `allowed_callers` defaults to the code-execution caller; models
  without programmatic tool calling **require** `allowed_callers: ["direct"]`
  (400 that says so otherwise). Dynamic filtering is **not ZDR-eligible**; a
  ZDR org must use basic or `allowed_callers: ["direct"]`.
- Do **not** also declare `code_execution`; the API provisions it. Code
  execution used this way is free.
- Org admins can disable web search in the Console: then a request with the
  tool is a **400** "web search is not enabled", not a tool error.
- Tool errors are HTTP 200 with `web_search_tool_result.content` an **object**
  `{type: "web_search_tool_result_error", error_code}` (`too_many_requests`,
  `invalid_tool_input`, `max_uses_exceeded`, `query_too_long`,
  `request_too_large`, `unavailable`); success is a **list**.
- Price: **$10 per 1,000 searches** + result tokens as input; failed searches
  unbilled. `usage.server_tool_use.web_search_requests` counts them.
- Only Google-managed Vertex and Foundry-on-Azure are limited to the basic tool.
- `pause_turn`: resend everything plus the paused content as an `assistant`
  turn, byte-identical (decode as objects so `{}` stays `{}`), same `tools`,
  and `container: <response.container.id>` when present. Keep every paused
  turn in order. Cap the number of continuations.

## 10. Refusals and server-side fallback

Models with safety classifiers: Fable 5.2 / 5.1 / 5, Mythos 5.2 / 5.1, Opus 5.5,
Opus 5, Sonnet 5.5, Haiku 5.5 (Mythos 5 has none).

```json
{"stop_reason": "refusal", "content": [],
 "stop_details": {"type": "refusal", "category": "cyber",
                  "explanation": "...", "recommended_model": null}}
```

- `category`: `cyber`, `bio`, `frontier_llm`, `reasoning_extraction`,
  `general_harms`, or `null` (a normal, permanent value). Open set.
- Billed before any output: `bio`, `frontier_llm`, `reasoning_extraction`
  (since 2026-09-24); not `cyber`, `general_harms`, `null`. Always counts
  against rate limits.
- `reasoning_extraction` = the prompt asks the model to write its reasoning
  into the answer ("show your reasoning", `<thinking>` or scratchpad sections,
  reasoning fields). No fallback is tried; change the prompt.
- **Server-side fallback** (beta, Claude API and Google Cloud Anthropic-managed):
  header `server-side-fallback-2026-07-01` + `"fallbacks": "default"`
  (Anthropic routes by category) or `"fallbacks": [{"model": "..."}]` (1-3,
  must be in the model's `allowed_fallback_models`). `-2026-06-01` takes only
  the array form; any other value is a 400.
- Triggers only on classifier declines - never on 429/529/5xx.
- Rejected in Batches (item errors). **Haiku 5.5 has no server-side
  fallback**: `"default"` is accepted and a decline stays declined; an array
  is a 400. Sonnet 5.5 `"default"` retries only `cyber` / `frontier_llm`
  (on Sonnet 5).
- A served fallback: top-level `model` is the serving model, `content` starts
  with `{"type": "fallback", "from": {...}, "to": {...}, "trigger": {...}}`, and
  `usage.iterations` has `message` entries for declining hops and a
  `fallback_message` entry for the server. A final `stop_reason: "refusal"`
  means the whole chain declined. Sticky routing (~1 h) can serve later turns
  straight from the fallback model (no `fallback` block; detect via
  `fallback_message`).
- `stop_details.recommended_model` is set only when the fallback attempt could
  not run (fallback model rate limited/overloaded).

## 11. Errors, rate limits, retries, timeouts

| HTTP | `error.type` | Retry? |
|---|---|---|
| 400 | `invalid_request_error` (also: a spend limit **you** set - message starts `You have reached your specified ... API usage limits`) | no |
| 401 | `authentication_error` | no |
| 402 | `billing_error` | no |
| 403 | `permission_error` | no |
| 404 | `not_found_error` (unknown, unavailable or retired model: message `model: <id>`) | no |
| 409 | `conflict_error` | yes |
| 413 | `request_too_large` (from Cloudflare) | no |
| 429 | `rate_limit_error`; `error.details.error_code` `enforced_spend_limit_reached` (tier cap, no `retry-after`, do not retry) or `ramp_limit_exceeded` | yes, honour `retry-after` |
| 500 | `api_error` (or `timeout_error`) | yes unless `x-should-retry: false` |
| 504 | `timeout_error` | stream or batch instead |
| 529 | `overloaded_error` | yes, back off |

Envelope: `{"type": "error", "error": {"type", "message", "details"?}, "request_id"}`.
Rate-limit headers: `retry-after`, `anthropic-ratelimit-{requests,tokens,input-tokens,output-tokens}-{limit,remaining,reset}`.
OTPM counts actual output, never `max_tokens`. Non-streaming requests over
~10 minutes risk idle-connection drops - set TCP keep-alive (CourseForge
does) or stream / batch.

## 12. API versions and beta headers

- `2026-10-21` changes for Messages / count_tokens / batch items: sampling
  params 400; a `document` block directly in an `assistant` message 400; a
  `text` block with non-empty `citations` in a `user` message 400. Admin and
  Enterprise Analytics API responses lose deprecated fields. Every other
  endpoint behaves as on `2023-06-01`.
- Betas live on 2026-11-30 that CourseForge might meet:
  `server-side-fallback-2026-07-01`, `fallback-credit-2026-07-01`,
  `output-300k-2026-03-24`, `thinking-display-updates-2026-08-18`,
  `thinking-binding-controls-2026-08-01`, `mid-conversation-output-config-2026-07-01`,
  `mid-conversation-system-clear-at-2026-08-21`, `mid-conversation-tool-changes-2026-07-01`,
  `inline-tools-2026-09-15`, `task-budgets-2026-03-13`, `compact-2026-01-12`,
  `compact-2026-09-04`, `context-management-2025-06-27`,
  `message-threads-2026-08-12`, `fast-mode-2026-02-01` (Opus 5 only now),
  `user-profiles-billing-2026-10-01`.
- No longer needed: `cache-diagnosis-2026-04-07` (GA 2026-09-23),
  `files-api-2025-04-14` and `skills-2025-10-02` (GA 2026-08-19),
  `context-1m-2025-08-07` (1M is the default; no effect),
  `extended-cache-ttl-2025-04-11` (1h TTL documented with no header),
  `fine-grained-tool-streaming-2025-05-14` (use `eager_input_streaming: true`),
  `fast-mode-2026-02-01` on Opus 5.5 (since 2026-10-15). Fast mode on Opus 4.8
  is removed 2026-11-30.
- Rule: send a beta only on the request that uses it. A stale beta is a 400
  the day it is withdrawn.

## 13. How CourseForge implements it (summary)

Files: `src/Ai/Provider/AnthropicProvider.php` (request bodies, reading
answers, model listing, live calls) and `src/Ai/Batch/Driver/AnthropicInlineBatch.php`
(queue protocol, streamed JSONL download). Plumbing: `HttpProvider`,
`Support/Http.php` (cURL, keep-alive, no redirects for providers),
`Support/HttpResult.php`. Full map: [references/courseforge-implementation.md](references/courseforge-implementation.md).

| Concern | Where | What it does |
|---|---|---|
| Version + auth | `VERSION`, `headers()` | `x-api-key`, `anthropic-version: 2026-10-21` on every call; `anthropic-beta` only while a request uses one |
| Body | `payload()` | `model`, `max_tokens` (`maxTokens()`: slot value or `app.anthropic_max_tokens`=16000, capped by the listing's `max_tokens`), `system`, one user message; never sampling, `thinking`, `output_config`, `tool_choice`, `stream` |
| Caching | `system()` | one `ephemeral` breakpoint behind each shared part (course map, chapter, system text) once the prefix is >= 2000 bytes; none on one-off requests; `ttl: "1h"` on queued requests |
| Search | `payload()`, `basicSearchTool()`, `filteredSearchTool()` | `web_search_20260318` + `response_inclusion: "excluded"` live when `capabilities.code_execution` is true; `web_search_20250305` queued or otherwise; none when `server_tools.web_search` is false; `max_uses` = searches per page |
| Fallback | `payload()`, `post()` | `fallbacks: "default"` + beta on live requests only |
| 400 downgrade | `post()` | a 400 mentioning `fallback` drops the field; on the opening request (never a resume) one mentioning `web_search`/`code_execution`/`allowed_callers` swaps to the basic tool; both remembered per account+model for the process (`$refused`) |
| Pause | `chat()`, `isPaused()`, `resumed()` | up to `MAX_RESUMES` = 4 continuations, content re-decoded as objects, `container` id carried |
| Reading | `readMessage()`, `extractText()`, `refusal()` | stop reason first; text after the last tool block; refusal / max_tokens / context-window / pause all raise with advice |
| Retired model | `assertModelServed()` | 404 `model: ...` explained |
| Models | `models()`, `fetchCatalogue()`, `distil()`, `record()`, `match()` | paginated listing cached a day per endpoint+key hash; alias <-> dated snapshot matching; offline `SEED` only when nothing answered |
| Batches | `submitBatch()` + `AnthropicInlineBatch` | inline JSON, size/custom-id checked locally, `processing_status` mapping, streamed JSONL results judged by `readMessage()` |

Invariants (break one and a test should fail; if none does, add one):

1. Never send `temperature` / `top_p` / `top_k` (400 on 2026-10-21) - the profile temperature does not apply to Claude.
2. Never send `fallbacks`, the filtering search tool or `max_tokens: 0` in a batch item.
3. Every text-producing path goes through `readMessage()`; the batch driver never reads `content` itself.
4. A refusal, `max_tokens`, `model_context_window_exceeded` or unresolved `pause_turn` is never stored as a page.
5. Gate on `/v1/models` capabilities, not on model-name lists; treat a missing flag (`null`) as "unknown, try", only `false` refuses.
6. Betas only on the request that uses them; nothing permanent in `headers()` but key and version.
7. Paused content goes back byte-faithful (objects, not arrays), with the same tools and container, in order.
8. Shared prompt parts stay byte-identical and ahead of anything per-page; at most 4 breakpoints; 1h before 5m.
9. Results keyed by `custom_id`, never by position; batch download never held as one PHP string.
10. PHP 8.1 floor; no SDK; no redirects with `x-api-key`.

## 14. Testing

`MSYS_NO_PATHCONV=1 docker run --rm -v "<project>:/app" -w /app cf-php:8.6 php -d memory_limit=2G tests/run.php [filter]`
(also `cf-php:8.1`). Claude coverage: `tests/anthropic-current.test.php`,
`tests/provider-wire.test.php` (real socket against
`tests/support/fake-provider.php`), `tests/course-context.test.php`
(breakpoints, version, sampling), `tests/adapters.test.php`,
`tests/batch-providers.test.php`, `tests/batch-deadlines.test.php`. Test
files share one PHP process: give helpers unique names, and each test file
that needs the fake provider starts its own (see the `AcWire` class).
Distinct random API keys isolate the per-account listing cache and the
`$refused` memo between tests.

## 15. Re-verifying next time

1. Fetch the release notes and read every entry since 2026-11-30:
   `https://platform.claude.com/docs/en/release-notes/overview.md`.
2. Check the version list: `https://platform.claude.com/docs/en/api/versioning.md`.
3. Models and fields: `https://platform.claude.com/docs/en/about-claude/models/overview.md`,
   `https://platform.claude.com/docs/en/api/models/list.md`, deprecations
   `https://platform.claude.com/docs/en/about-claude/model-deprecations.md`.
4. Re-read the pages behind each section (Sources below); `.md` URLs return
   Markdown. The bundled `claude-api` skill (if present) is a good second
   source but is a cache - check its date.
5. Update this file's date, the tables, and the invariants; run the suite on 8.6
   and 8.1.

## Sources (all checked 2026-11-30)

- Release notes - https://platform.claude.com/docs/en/release-notes/overview
- Models overview - https://platform.claude.com/docs/en/about-claude/models/overview
- List Models API - https://platform.claude.com/docs/en/api/models/list
- Pricing - https://platform.claude.com/docs/en/about-claude/pricing
- Migrating to 2026-10-21 - https://platform.claude.com/docs/en/api/migration-2026-10-21
- Errors - https://platform.claude.com/docs/en/api/errors
- Rate limits - https://platform.claude.com/docs/en/api/rate-limits
- Batch processing - https://platform.claude.com/docs/en/build-with-claude/batch-processing
- Prompt caching - https://platform.claude.com/docs/en/build-with-claude/prompt-caching
- Web search tool - https://platform.claude.com/docs/en/agents-and-tools/tool-use/web-search-tool
- Server tools (pause_turn, allowed_callers, ZDR) - https://platform.claude.com/docs/en/agents-and-tools/tool-use/server-tools
- Stop reasons - https://platform.claude.com/docs/en/build-with-claude/handling-stop-reasons
- Refusals and fallback - https://platform.claude.com/docs/en/build-with-claude/refusals-and-fallback
- Context windows (1M default, no beta) - https://platform.claude.com/docs/en/build-with-claude/context-windows
- Bundled `claude-api` skill, cache dated 2026-11-03 (shared/models.md, model-migration.md, api-version-migration.md, prompt-caching.md, tool-use-concepts.md, error-codes.md) - used for the thinking matrix, preserved thinking and per-model migration notes; where it disagreed with the live docs (cache diagnostics still beta, Messages size 32 MB), the live docs won.
