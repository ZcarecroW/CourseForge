# OpenRouter requests and responses (checked 2026-11-30)

Sources: https://openrouter.ai/docs/api/api-reference/chat/create-a-chat-completion.md,
https://openrouter.ai/docs/api_reference/overview.md,
https://openrouter.ai/docs/api_reference/errors-and-debugging.md,
https://openrouter.ai/docs/guides/best-practices/prompt-caching.md,
https://openrouter.ai/docs/guides/features/plugins/web-search.md,
https://openrouter.ai/docs/guides/features/server-tools/web-search.md,
https://openrouter.ai/docs/guides/best-practices/reasoning-tokens.md,
https://openrouter.ai/docs/cookbook/administration/usage-accounting.md.

## Raw PHP/cURL

```php
$ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $key,           // sk-or-v1-...
        'Content-Type: application/json',
        'Accept: application/json',
        'HTTP-Referer: https://courses.example.org', // optional; creates the app page
        'X-OpenRouter-Title: CourseForge',           // optional; X-Title still accepted
    ],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,   // never replay the key at a redirect target
    CURLOPT_TIMEOUT => 1800,           // long pages; status 200 arrives before the first token
]);
$raw = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$body = json_decode((string)$raw, true);
// Read error first, finish_reason second, content last - even when $status is 200.
```

## ChatRequest fields (OpenAPI, 2026-11-30)

| Field | Type / values | Notes |
| --- | --- | --- |
| `model` | string | `vendor/model`, optional variant suffixes. |
| `models` | string[] | Fallback list tried in order. |
| `messages` | array (required) | Content may be a string or an array of parts (`text`, `image_url`, `file`, `input_audio`, ...). |
| `max_completion_tokens` | int | Current name. |
| `max_tokens` | int | **Deprecated** ("use max_completion_tokens"); some providers enforce a minimum of 16. |
| `temperature` 0-2, `top_p`, `top_k`, `min_p`, `top_a`, `frequency_penalty`, `presence_penalty`, `repetition_penalty`, `seed`, `stop` (≤4), `logit_bias`, `logprobs`, `top_logprobs` | | Unsupported ones are dropped per provider unless `provider.require_parameters`. |
| `reasoning` | `{effort, max_tokens, exclude, enabled, summary, mode, context}` | `effort` ∈ max, xhigh, high, medium, low, minimal, none. `effort` and `max_tokens` are mutually exclusive. |
| `reasoning_effort` | same enum | Shorthand. |
| `response_format` | `text`, `json_object`, `json_schema`, `grammar`, `python` | |
| `tools`, `tool_choice`, `parallel_tool_calls` | | `tools` accepts function tools **and** `openrouter:*` server tools (web_search, web_fetch, datetime, image_generation, advisor, subagent, fusion, files, bash, search_models) and the `web_search_preview` shorthand. |
| `max_tool_calls`, `stop_server_tools_when` | | Server-tool loop budget (default/max 30 steps). |
| `plugins` | array | `web`, `web-fetch`, `file-parser`, `response-healing`, `moderation`, `context-compression`, routers, `alignment`, `armor`, ... |
| `provider` | object | Routing preferences (see SKILL.md). |
| `prompt_cache_key` | string | Sticky-routing fallback key; OpenAI cache key. |
| `prompt_cache_options` | `{mode: "explicit", ttl: "30m"|"12h"}` | OpenAI only. |
| `cache_control` | `{type: "ephemeral", ttl?}` | Top level = Anthropic automatic caching. |
| `session_id` | string ≤256 | Sticky routing key and Logs grouping (also `x-session-id` header). |
| `service_tier` | auto, default, flex, priority, scale, fast (= priority), ultrafast | |
| `modalities`, `image_config`, `prediction`, `metadata` (≤16 pairs), `user`, `trace`, `debug`, `stream`, `stream_options`, `route` (deprecated), `deferred_tools` | | |

There is **no** `usage` request field any more: `usage: {include: true}` and
`stream_options: {include_usage: true}` are deprecated and have no effect.

## Response

```json
{
  "id": "gen-1795000000-abc",
  "object": "chat.completion",
  "created": 1795000000,
  "model": "anthropic/claude-opus-5.5",
  "system_fingerprint": null,
  "choices": [{
    "index": 0,
    "finish_reason": "stop",
    "native_finish_reason": "end_turn",
    "message": {
      "role": "assistant",
      "content": "## Heading\n...",
      "reasoning": null,
      "annotations": [
        {"type": "url_citation", "url_citation": {"url": "https://...", "title": "...", "content": "...", "start_index": 100, "end_index": 200}}
      ]
    }
  }],
  "usage": {
    "prompt_tokens": 10339,
    "completion_tokens": 1200,
    "total_tokens": 11539,
    "prompt_tokens_details": {"cached_tokens": 10318, "cache_write_tokens": 0, "audio_tokens": 0},
    "completion_tokens_details": {"reasoning_tokens": 0},
    "cost": 0.0123,
    "is_byok": false,
    "cost_details": {"upstream_inference_cost": null, "upstream_inference_prompt_cost": 0.01, "upstream_inference_completions_cost": 0.0023},
    "server_tool_use_details": {"tool_calls_requested": 2, "tool_calls_executed": 2, "web_search_requests": 2}
  }
}
```

- Top-level fields in the OpenAPI `ChatResult`: `id`, `object`, `created`, `model`, `choices`, `usage`, `system_fingerprint`, `service_tier`, `openrouter_metadata` (opt-in via `X-OpenRouter-Metadata`), `alignment`, `safeguard_results`. (Some doc examples also show a `provider` name on chunks; the schema does not list it, so do not depend on it.)
- `finish_reason` ∈ `tool_calls`, `stop`, `length`, `content_filter`, `error`; raw value in `native_finish_reason`.
- A provider refusal returned as output: `message.refusal` + `finish_reason: "content_filter"`. A refusal returned as an error by the provider: error with `error_type: "refusal"` (403).
- `server_tool_use_details` is omitted when no server tool ran; `annotations` appear when web search ran.
- Reasoning: `message.reasoning` (string) and `message.reasoning_details` (array of typed blocks; pass back unchanged in multi-turn tool loops).

## Errors

Envelope (non-2xx, before generation):

```json
{"error": {"code": 402, "message": "Insufficient credits...", "metadata": {"limit_source": "..."}}}
```

In a **200** (after the provider accepted the request):

```json
{"id": "gen-...", "error": {"code": 429, "message": "Rate limit exceeded",
  "metadata": {"error_type": "rate_limit_exceeded", "provider_code": "rate_limited"}},
 "choices": [{"index": 0, "finish_reason": "error", "message": {"content": "partial..."},
              "error": {"code": 502, "message": "...", "metadata": {"error_type": "provider_unavailable"}}}]}
```

Read `body.error` **or** `body.choices[0].error`. On a 500 the message is a
generic string and `provider_code`/`openrouter_metadata` are omitted; the
`error_type` is still there (`server`). Routing context comes back in
`openrouter_metadata` only when the request sets `X-OpenRouter-Metadata`.

HTTP statuses: 400 bad request; 401 credentials; 402 credits (a 402 with
`error.metadata.limit_source = "openrouter_in_flight_budget"` may carry
`Retry-After`); 403 permissions, guardrail, moderation; 408 timeout; 429 rate
limit (`Retry-After`); 502 model down / invalid upstream response; 503 no
provider meets the routing requirements (`Retry-After`).

Typed `error_type` vocabulary (stable across skins; Chat: `error.metadata.error_type`,
Messages: `error.error_type`, Responses: top-level `error_type`, batch rows:
`error.error_type`):

| error_type | HTTP | Meaning |
| --- | --- | --- |
| `context_length_exceeded` | 400 | Input + output exceed the window |
| `max_tokens_exceeded` | 400 | Output cap reached |
| `token_limit_exceeded` | 400 | An OpenRouter token budget |
| `string_too_long` | 400 | One field over the provider's character limit |
| `authentication` | 401 | Key missing/invalid/revoked |
| `permission_denied` | 403 | Permission or guardrail |
| `payment_required` | 402 | Credits |
| `rate_limit_exceeded` | 429 | Rate limit |
| `provider_overloaded` | 503 | Upstream overloaded |
| `provider_unavailable` | 502 | Invalid/empty upstream response |
| `invalid_request` | 400 | Malformed/missing parameter |
| `invalid_prompt` | 400 | A message is invalid |
| `not_found` | 404 | Model, file, ... |
| `precondition_failed` | 412 | |
| `payload_too_large` | 413 | Body too big |
| `unprocessable` | 422 | |
| `content_policy_violation` | 403 | A filter outside the model |
| `refusal` | 403 | Provider reported a refusal as an error |
| `invalid_image`, `image_too_large`, `image_too_small`, `unsupported_image_format`, `image_download_failed` | 400 | |
| `image_not_found` | 404 | |
| `server` | 500 | Masked internal error |
| `timeout` | 504 | Provider timed out |
| `unmapped` | 500 | See `provider_code` |

No content generated: cold start, scaling, or a reasoning model that spent the
whole output budget reasoning (`finish_reason: "length"`, empty `content`,
`reasoning_tokens ≈ completion_tokens`; retrying does not help).

## Caching examples

Anthropic, explicit (≤4 breakpoints; `ttl` "5m" default or "1h"):

```json
{"model": "anthropic/claude-sonnet-5.5", "messages": [
  {"role": "system", "content": [
    {"type": "text", "text": "HUGE SHARED TEXT", "cache_control": {"type": "ephemeral", "ttl": "1h"}},
    {"type": "text", "text": "small per-request rules"}]},
  {"role": "user", "content": "..."}]}
```

Anthropic, automatic (Anthropic, Vertex, Azure, Bedrock, Claude Platform on AWS):

```json
{"model": "~anthropic/claude-sonnet-latest", "cache_control": {"type": "ephemeral"}, "messages": [...]}
```

Gemini: same block syntax; only the **last** breakpoint is used; a
`cache_control` inside the first system message caches that whole message
(move dynamic text to a later user message). Cache writes cost input price +
5 minutes of storage; reads 0.25×; minimum usually 4,096 tokens (1,024 on
2.5 Flash).

OpenAI GPT-5.6+, explicit:

```json
{"model": "openai/gpt-6.2-sol", "prompt_cache_key": "k", "prompt_cache_options": {"mode": "explicit", "ttl": "30m"},
 "messages": [{"role": "system", "content": [
   {"type": "text", "text": "<SHARED>", "prompt_cache_breakpoint": {"mode": "explicit", "ttl": "12h"}}]},
   {"role": "user", "content": "..."}]}
```

`prompt_cache_options: {mode: "explicit"}` with no breakpoint = caching off
for that request (no 1.25× write on a one-off prompt). A `cache_control` block
becomes a `prompt_cache_breakpoint` toward a supporting OpenAI model; TTLs are
not translated.

Prices per vendor as documented: Anthropic writes 1.25× (5 min) / 2× (1 h),
reads 0.1×; OpenAI writes free before GPT-5.6, 1.25× from GPT-5.6 (12 h
explicit TTL 2.5×), reads 0.25-0.5×; Grok, Moonshot writes free, reads 0.25×;
Groq reads 0.5× (Kimi K2 only); Alibaba Qwen explicit writes 1.25×, reads 0.1×.

## Web search

Plugin (deprecated, still served):

```json
{"model": "anthropic/claude-opus-5.5", "messages": [...],
 "plugins": [{"id": "web", "max_uses": 4, "max_results": 5, "engine": "exa",
              "search_prompt": "Some relevant web results:", "include_domains": ["example.com"]}]}
```

Plugin fields (OpenAPI `WebSearchPlugin`): `id: "web"`, `enabled`, `engine`
(native, exa, firecrawl, parallel, perplexity), `mode`, `max_results`
(results per search, default 5), `max_uses` (searches per turn, passed to
native providers such as Anthropic), `search_prompt`, `include_domains`,
`exclude_domains`, `user_location`, `x_search` (SpaceXSI only, opt-in since
X Search became per-item billed on 2026-09-21).

Server tool (recommended, beta):

```json
{"model": "openai/gpt-6.2-sol", "messages": [...],
 "tools": [{"type": "openrouter:web_search",
            "parameters": {"engine": "auto", "max_uses": 4, "max_results": 5, "max_total_results": 20,
                           "search_context_size": "medium", "allowed_domains": ["example.com"]}}]}
```

`WebSearchConfig`: `engine` (auto, native, exa, firecrawl, parallel,
perplexity), `mode`, `max_results` (1-25 per call, ignored by native),
`max_uses` (searches per request; native: forwarded to Anthropic only),
`max_total_results` (default 50), `search_context_size` (low/medium/high),
`max_characters`, `user_location`, `allowed_domains`/`excluded_domains`
(mutually exclusive on several engines), `x_search`. If a `web` plugin and the
server tool are both present, the tool's parameters override the plugin's for
native search - use one surface per request.

Where it runs: `us.openrouter.ai` allows only Exa; `eu.openrouter.ai` has no
search engine (403 for the tool, 400 for the plugin). Firecrawl is refused
under ZDR.

## Usage accounting

Every response carries the full `usage` object above; `cost` is in credits
(USD). `cost_details.upstream_inference_cost` is what the upstream charged
(BYOK). For the Responses API the field names are `input_tokens`,
`output_tokens`, `input_tokens_details`, `output_tokens_details`. A finished
generation can be audited later with `GET /api/v1/generation?id=<gen id>`.
