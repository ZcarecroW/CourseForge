# Request and response shapes (checked 2026-11-30)

Sources: https://developers.openai.com/api/reference/resources/responses/methods/create ,
https://developers.openai.com/api/reference/resources/chat/subresources/completions/methods/create ,
https://developers.openai.com/api/docs/guides/prompt-caching ,
https://developers.openai.com/api/docs/guides/tools-web-search ,
https://developers.openai.com/api/docs/guides/reasoning ,
https://developers.openai.com/api/docs/guides/latest-model ,
https://developers.openai.com/api/docs/guides/migrate-to-responses .
The reference pages are huge (the Responses one is ~560 KB as Markdown):
download the `.md` and grep rather than reading them through a summariser.

Examples marked "CourseForge" are exactly what `OpenAiProvider` sends today.

## Chat Completions - `POST /v1/chat/completions`

### CourseForge: a page on gpt-5.6+ with explicit cache points

```json
{
  "model": "gpt-6.2-sol",
  "messages": [
    {
      "role": "system",
      "content": [
        {"type": "text", "text": "Course: ...\nCourse map:\n1. ...", "prompt_cache_breakpoint": {"mode": "explicit"}},
        {"type": "text", "text": "Chapter 3 goal: ...", "prompt_cache_breakpoint": {"mode": "explicit"}},
        {"type": "text", "text": "You are an expert instructor ... Formatting rules ...", "prompt_cache_breakpoint": {"mode": "explicit"}}
      ]
    },
    {"role": "user", "content": "Write page 3.2 of the course map: ..."}
  ],
  "max_completion_tokens": 16000,
  "prompt_cache_key": "cf-3f9a...",
  "prompt_cache_options": {"mode": "explicit"}
}
```

- No `temperature`: every GPT-5.x/6.x model is treated as a reasoning model.
- `prompt_cache_breakpoint` is accepted on text parts of developer, system,
  user and tool messages (and image/audio/file parts); `ttl` may be
  `"30m"` or `"12h"` on a breakpoint, but request-level
  `prompt_cache_options.ttl` on Chat Completions takes `"30m"` only.
- Before gpt-5.6 the same request has a plain string system message, the
  `prompt_cache_key`, and no `prompt_cache_options`.
- Towards a non-OpenAI host none of the cache fields are sent and the cap
  is `max_tokens`.

### A non-reasoning model (gpt-4.1, gpt-4o snapshots, chat-latest)

```json
{
  "model": "gpt-4.1",
  "messages": [{"role": "system", "content": "..."}, {"role": "user", "content": "..."}],
  "temperature": 0.7,
  "max_completion_tokens": 4000
}
```

`max_tokens` still works on these but is deprecated ("deprecated in favor
of `max_completion_tokens`, and is not compatible with o-series models").

### Search model (Chat Completions' only way to search)

```json
{
  "model": "gpt-5-search-api",
  "messages": [{"role": "user", "content": "..."}],
  "web_search_options": {}
}
```

`web_search_options` takes `search_context_size` (`low`|`medium`|`high`)
and `user_location` (`{"type": "approximate", "approximate": {country,
city, region, timezone}}`). In PHP, encode an empty one as
`new \stdClass()` - `[]` becomes a JSON list and is wrong. Search models
"always search before responding".

### Other parameters (current reference)

`reasoning_effort` (`none`|`minimal`|`low`|`medium`|`high`|`xhigh`|`max`,
default `medium`, model-dependent), `verbosity` (`low`|`medium`|`high`),
`service_tier` (`auto`, `default`, `flex`, `scale`, `priority`, `fast`),
`store` (default **false**), `metadata`, `safety_identifier` (<=128 chars,
replaces `user`), `prompt_cache_retention` (deprecated), `moderation`
(`{model, policy: {input, output}}`, each `score`|`block`, added
2026-06-04), `response_format`, `tools`, `tool_choice`,
`parallel_tool_calls`, `n` ("Newer models reject an explicit `n`, even
`n=1`"), `stop` (not on o3), `seed`, `logprobs`/`top_logprobs`,
`logit_bias`, penalties.

### Response

```json
{
  "id": "chatcmpl-...",
  "object": "chat.completion",
  "model": "gpt-6.2-sol",
  "choices": [
    {"index": 0, "finish_reason": "stop", "message": {"role": "assistant", "content": "## Overview\n..."}}
  ],
  "usage": {
    "prompt_tokens": 12045,
    "completion_tokens": 3120,
    "total_tokens": 15165,
    "prompt_tokens_details": {"cached_tokens": 11008, "cache_write_tokens": 0},
    "completion_tokens_details": {"reasoning_tokens": 960}
  }
}
```

(Numbers illustrative.) `finish_reason`: `stop`, `length`, `content_filter`,
`tool_calls`, `function_call` (deprecated). `length` and `content_filter`
arrive WITH partial text.

## Responses - `POST /v1/responses`

### CourseForge: a live page that researches

```json
{
  "model": "gpt-6.1-sol",
  "input": [
    {
      "role": "developer",
      "content": [
        {"type": "input_text", "text": "The course map ...", "prompt_cache_breakpoint": {"mode": "explicit"}},
        {"type": "input_text", "text": "The chapter ...", "prompt_cache_breakpoint": {"mode": "explicit"}},
        {"type": "input_text", "text": "Rules ...", "prompt_cache_breakpoint": {"mode": "explicit"}}
      ]
    },
    {"role": "user", "content": [{"type": "input_text", "text": "The brief ..."}]}
  ],
  "store": false,
  "tools": [{"type": "web_search"}],
  "max_tool_calls": 4,
  "max_output_tokens": 9000,
  "prompt_cache_key": "cf-...",
  "prompt_cache_options": {"mode": "explicit"}
}
```

### CourseForge: a Responses-only model (gpt-5.5-pro), no research

Same shape without `tools` and `max_tool_calls`. `-pro` models can take
"several minutes"; OpenAI suggests background mode to avoid timeouts.
CourseForge relies on its long `app.ai_timeout_seconds` (default 1800 s).

### Parameters worth knowing

- `store` (default **true**: response kept >= 30 days; ZDR orgs are
  treated as false).
- `instructions`: a system/developer message inserted into context. Cannot
  carry a cache breakpoint; from GPT-6.2 it is appended after `input` and
  billed uncached on every request. Not carried over with
  `previous_response_id`.
- `max_output_tokens` (min 16) includes reasoning tokens.
- `max_tool_calls`: "maximum number of total calls to built-in tools ...
  across all built-in tool calls ... further attempts ... will be ignored".
- `reasoning`: `effort`, `mode` (`standard`|`pro`), `summary`
  (`auto`|`concise`|`detailed`), `context` (`auto`|`current_turn`|`all_turns`).
- `text`: `format` (`text`, `json_schema`, `json_object`), `verbosity`.
- `tool_choice`: `auto`, `required`, `none`, or a specific tool.
- `include`: `web_search_call.action.sources`, `web_search_call.results`,
  `reasoning.encrypted_content`, `message.output_text.logprobs`,
  `file_search_call.results`, `code_interpreter_call.outputs`,
  `message.input_image.image_url`, `computer_call_output.output.image_url`.
- `background` + `background_options.completion_window`: `soonest`
  (default), `2h`, `8h` (the last two need `background: true`, Standard
  processing, no streaming; beta since 2026-11-17).
- `service_tier`: adds `ultrafast` beyond the Chat Completions list.
- `prompt_cache_options`: `mode`, `ttl` (`30m`|`12h`), `prewarm` (true =
  only warm the cache, generate nothing), `comparison_response_id`
  (diagnostics).
- `previous_response_id` / `conversation` for multi-turn state;
  `context_management: [{"type": "compaction", "compact_threshold": N}]`.
- `access_programs.cyber`: `standard`|`daybreak_blue`|`daybreak_red`
  (403 if the needed access is missing).
- `safety_identifier`, `metadata`, `parallel_tool_calls`, `truncation`.

### Response (with web search)

```json
{
  "id": "resp_...",
  "object": "response",
  "status": "completed",
  "error": null,
  "incomplete_details": null,
  "output": [
    {"type": "reasoning", "id": "rs_...", "summary": []},
    {"type": "web_search_call", "id": "ws_...", "status": "completed",
     "action": {"type": "search", "query": "..."}},
    {"type": "message", "id": "msg_...", "status": "completed", "role": "assistant",
     "phase": "final_answer",
     "content": [
       {"type": "output_text", "text": "On March 6 ...",
        "annotations": [
          {"type": "url_citation", "start_index": 2606, "end_index": 2758, "url": "https://...", "title": "..."}
        ]}
     ]}
  ],
  "usage": {
    "input_tokens": 15210,
    "input_tokens_details": {"cached_tokens": 11008, "cache_write_tokens": 2048,
      "cache_write_tokens_details": {"ttl_30m_tokens": 2048, "ttl_12h_tokens": 0}},
    "output_tokens": 4100,
    "output_tokens_details": {"reasoning_tokens": 1024},
    "total_tokens": 19310
  }
}
```

(Numbers illustrative.) Reading rules:
- `status` is one of `completed`, `failed`, `in_progress`, `cancelled`,
  `queued`, `incomplete`. Only `completed` is a finished answer.
- `incomplete_details.reason`: `max_output_tokens`, `max_messages`,
  `content_filter`, `steered`. The cap can be hit before any visible text.
- `error` object: `code`, `message`, `param`, `type` (codes include
  `server_error`, `rate_limit_exceeded`, `invalid_prompt`, `bio_policy`).
- Message content parts: `output_text` (`text`, `annotations`, `logprobs`)
  or `refusal` (`refusal`).
- With tools the model may emit commentary messages between tool calls
  (`phase: "commentary"`); the answer is the last `message` /
  `phase: "final_answer"`.
- Ordinary input = `input_tokens - cached_tokens - cache_write_tokens`.

### Web search tool options

```json
{"type": "web_search",
 "search_context_size": "medium",
 "filters": {"allowed_domains": ["developers.openai.com"]},
 "user_location": {"type": "approximate", "country": "GB", "city": "London", "region": "London", "timezone": "Europe/London"},
 "external_web_access": true,
 "return_token_budget": "default"}
```

`web_search_preview` is legacy and lacks `filters`, `external_web_access`,
`return_token_budget`. Search context is capped at 128k tokens. Price: $10
per 1,000 calls plus search content tokens at the model's input rate.

## Prompt caching rules in one place

GPT-5.6 and later:
- `prompt_cache_options.mode`: `implicit` (default; one automatic
  breakpoint at the end of the latest eligible message - user messages,
  the last tool response of a group, the last developer message of the
  initial group - plus up to 3 explicit writes) or `explicit` (only your
  breakpoints, latest 4 written; none -> no caching, no writes).
- Write 1.25x (30m) / 2.5x (12h, Responses only); read 0.1x (0.05x on
  6.2 Astra/Sol, 6.1 Sol/Terra). Minimum 1,024 visible tokens. Up to four
  cache writes per request.
- Lookup boundaries: first 2 and latest 50 explicit breakpoints (+ the
  implicit and up to 20 earlier message endings in implicit mode).
- Gotchas from the guide: a shared prefix is not a cached prefix unless a
  breakpoint sits right after it; switching implicit -> explicit can miss
  an earlier implicit write; extending a message moves its end and loses
  the cached boundary; `additional_tools` items take no breakpoint.
- Caches are per machine and never shared across organisations or regions.

Earlier models: implicit only (gpt-5.5: every 2,048 tokens), no write
charge, cached tokens rounded down to multiples of 128,
`prompt_cache_retention` `in_memory`|`24h` (gpt-5.5: `24h` only; non-ZDR
default `24h` since 2026-05-29), `prompt_cache_key` for routing (~15
requests/minute per key before overflow).

## Raw PHP/cURL skeleton

```php
$ch = curl_init('https://api.openai.com/v1/responses');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        // 'OpenAI-Organization: org_...', 'OpenAI-Project: proj_...' when needed
    ],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,   // never replay the key to another host
    CURLOPT_TIMEOUT => 1800,           // reasoning and -pro models can be slow
    CURLOPT_HEADER => true,            // to read Retry-After / x-ratelimit-*
]);
```

CourseForge wraps this in `CourseForge\Support\Http::json()` (via
`HttpProvider::send()`) and `Http::multipart()` for uploads; batch results
are streamed by `OpenAiCompatibleProvider::batchStream()`.
