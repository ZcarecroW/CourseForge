# Wire examples (API version 2026-10-21, checked 2026-11-30)

Shapes copied from the docs pages listed in SKILL.md's Sources, trimmed to the
fields that matter. Ids and token counts are illustrative.

## 1. A page request and its answer

```http
POST /v1/messages HTTP/1.1
Host: api.anthropic.com
x-api-key: sk-ant-...
anthropic-version: 2026-10-21
anthropic-beta: server-side-fallback-2026-07-01
content-type: application/json
accept: application/json
```

```json
{
  "model": "claude-opus-5-5",
  "max_tokens": 16000,
  "system": [
    {"type": "text", "text": "COURSE MAP ...", "cache_control": {"type": "ephemeral"}},
    {"type": "text", "text": "CHAPTER ...", "cache_control": {"type": "ephemeral"}},
    {"type": "text", "text": "You write course pages ...", "cache_control": {"type": "ephemeral"}}
  ],
  "messages": [{"role": "user", "content": "Write the page \"Reactivity\" ..."}],
  "fallbacks": "default"
}
```

```json
{
  "id": "msg_01...", "type": "message", "role": "assistant", "model": "claude-opus-5-5",
  "content": [
    {"type": "thinking", "thinking": "", "signature": "EqQB..."},
    {"type": "text", "text": "# Reactivity\n\n..."}
  ],
  "stop_reason": "end_turn", "stop_sequence": null, "stop_details": null,
  "usage": {
    "input_tokens": 640, "output_tokens": 4211,
    "cache_creation_input_tokens": 0, "cache_read_input_tokens": 11980,
    "cache_creation": {"ephemeral_5m_input_tokens": 0, "ephemeral_1h_input_tokens": 0}
  }
}
```

## 2. Research: the filtering search tool, a pause, and the resume

Request tool entry (live, model with `capabilities.code_execution.supported`):

```json
"tools": [{"type": "web_search_20260318", "name": "web_search", "max_uses": 5, "response_inclusion": "excluded"}]
```

Basic tool (queued pages, older models, ZDR orgs, accounts with code execution
off):

```json
"tools": [{"type": "web_search_20250305", "name": "web_search", "max_uses": 5}]
```

A paused response:

```json
{
  "id": "msg_1", "model": "claude-opus-5-5", "stop_reason": "pause_turn",
  "container": {"id": "container_7", "expires_at": "2026-11-30T12:00:00Z"},
  "content": [
    {"type": "text", "text": "Looking that up."},
    {"type": "server_tool_use", "id": "srvtoolu_1", "name": "web_search", "input": {}}
  ]
}
```

The resume - the **same** request, the paused content appended verbatim as
an assistant turn, the container carried, no extra user message:

```json
{
  "model": "claude-opus-5-5", "max_tokens": 16000, "system": [ ...unchanged... ],
  "tools": [ ...unchanged... ], "fallbacks": "default",
  "messages": [
    {"role": "user", "content": "Write the page ..."},
    {"role": "assistant", "content": [
      {"type": "text", "text": "Looking that up."},
      {"type": "server_tool_use", "id": "srvtoolu_1", "name": "web_search", "input": {}}
    ]}
  ],
  "container": "container_7"
}
```

`"input": {}` must stay an object: PHP's `json_decode($raw, true)` turns it
into `[]`, which the API rejects as a modified block. Decode the paused body
with `json_decode($raw)` (objects) for the resend.

A finished searched answer (direct search shown; with dynamic filtering the
nested search pairs carry a `caller` field and code-execution result blocks
appear, and `response_inclusion: "excluded"` drops the consumed pairs):

```json
"content": [
  {"type": "text", "text": "I'll check the current release."},
  {"type": "server_tool_use", "id": "srvtoolu_1", "name": "web_search", "input": {"query": "vue 3.6 release"}},
  {"type": "web_search_tool_result", "tool_use_id": "srvtoolu_1", "content": [
    {"type": "web_search_result", "url": "https://...", "title": "...", "encrypted_content": "...", "page_age": "..."}
  ]},
  {"type": "text", "text": "# The page ...", "citations": [{"type": "web_search_result_location", "url": "https://...", "title": "...", "cited_text": "...", "encrypted_index": "..."}]},
  {"type": "text", "text": " continues here."}
],
"usage": {"input_tokens": 9000, "output_tokens": 3100, "server_tool_use": {"web_search_requests": 1}}
```

The page is the text **after** the last `server_tool_use` / `*_tool_result`
block, all `text` blocks joined.

A failed search is still HTTP 200:

```json
{"type": "web_search_tool_result", "tool_use_id": "srvtoolu_2",
 "content": {"type": "web_search_tool_result_error", "error_code": "max_uses_exceeded"}}
```

## 3. Refusals and fallbacks

Refused, no fallback configured (or the whole chain declined):

```json
{
  "model": "claude-opus-5-5", "content": [], "stop_reason": "refusal",
  "stop_details": {"type": "refusal", "category": "bio",
                   "explanation": "This request was declined because ...",
                   "recommended_model": null},
  "usage": {"input_tokens": 412, "output_tokens": 0}
}
```

Served by the fallback model:

```json
{
  "model": "claude-opus-4-8",
  "content": [
    {"type": "fallback", "from": {"model": "claude-opus-5-5"}, "to": {"model": "claude-opus-4-8"},
     "trigger": {"type": "refusal", "category": "cyber"}},
    {"type": "text", "text": "# Securing a web server ..."}
  ],
  "stop_reason": "end_turn", "stop_details": null,
  "usage": {
    "input_tokens": 412, "output_tokens": 2640,
    "iterations": [
      {"type": "message", "model": "claude-opus-5-5", "input_tokens": 535, "output_tokens": 0},
      {"type": "fallback_message", "model": "claude-opus-4-8", "input_tokens": 412, "output_tokens": 2640}
    ]
  }
}
```

The array form, for comparison: `"fallbacks": [{"model": "claude-opus-4-8"}]`
(1-3 entries, each in the requested model's `allowed_fallback_models`, each may
override `max_tokens`, `thinking`, `output_config`, `speed`).

## 4. Errors

```json
{"type": "error",
 "error": {"type": "invalid_request_error", "message": "temperature: Extra inputs are not permitted"},
 "request_id": "req_011C..."}
```

(The message text above is illustrative; only the envelope is documented.)
Documented messages worth recognising:

- ``Unexpected value(s) `<beta>` for the `anthropic-beta` header.`` - unknown or not-enabled beta (400).
- `model: claude-sonnet-4-5-20250929` - unknown, unavailable or retired model (404 `not_found_error`).
- `"thinking.type.disabled" is not supported for this model. Use "thinking.type.adaptive" and "output_config.effort" to control thinking behavior.` - Opus 5.5.
- `tool_choice: type "tool" and "any" are not supported for this model.` - Opus 5.5, Sonnet 5.5, Fable 5.2 / 5.1.
- `You have reached your API usage limits: ...` + `"details": {"error_code": "enforced_spend_limit_reached"}` - tier spend cap (429, no retry-after).
- `You have reached your specified API usage limits ...` - a spend limit the org set (400).
- `prompt is too long` - input over the context window (400).

## 5. Model listing

```http
GET /v1/models?limit=1000 HTTP/1.1
x-api-key: sk-ant-...
anthropic-version: 2026-10-21
```

```json
{
  "data": [{
    "type": "model", "id": "claude-opus-5-5", "display_name": "Claude Opus 5.5",
    "created_at": "2026-09-21T00:00:00Z", "lifecycle": "active",
    "deprecated_at": null, "retires_at": null, "line": "opus",
    "max_input_tokens": 1000000, "max_tokens": 128000,
    "capabilities": {
      "batch": {"supported": true}, "citations": {"supported": true},
      "code_execution": {"supported": true},
      "context_management": {"clear_thinking_20251015": {"supported": true}, "clear_tool_uses_20250919": {"supported": true}, "compact_20260112": {"supported": true}, "supported": true},
      "effort": {"low": {"supported": true}, "medium": {"supported": true}, "high": {"supported": true}, "xhigh": {"supported": true}, "max": {"supported": true}, "supported": true},
      "image_input": {"supported": true}, "pdf_input": {"supported": true},
      "server_tools": {"supported": true, "web_search": {"supported": true}, "code_execution": {"supported": true}},
      "structured_outputs": {"supported": true},
      "thinking": {"supported": true, "types": {"adaptive": {"supported": true}, "enabled": {"supported": false}, "disabled": {"supported": false}, "between_tools": {"supported": false}}}
    }
  }],
  "first_id": "claude-fable-5-2", "last_id": "claude-haiku-4-5-20251001", "has_more": false
}
```

The docs' own example shows placeholder values (`max_tokens: 0`,
`disabled.supported: true`); the values above are what the prose says Opus 5.5
reports. `capabilities` may be `null`; `max_tokens` / `max_input_tokens` may
be `null`. Paginate with `after_id=<last_id>` while `has_more` is true; newest
models come first. That the listing carries the dated id (not the alias) for
pre-4.6 models is how it has always behaved **[not stated on the page]**.

## 6. Message Batches

Create:

```json
POST /v1/messages/batches
{"requests": [
  {"custom_id": "page-123", "params": {"model": "claude-opus-5-5", "max_tokens": 16000,
    "system": [{"type": "text", "text": "COURSE MAP ...", "cache_control": {"type": "ephemeral", "ttl": "1h"}}],
    "messages": [{"role": "user", "content": "Write the page ..."}]}}
]}
```

Response / poll (`GET /v1/messages/batches/{id}`):

```json
{"id": "msgbatch_01...", "type": "message_batch", "processing_status": "in_progress",
 "request_counts": {"processing": 1, "succeeded": 0, "errored": 0, "canceled": 0, "expired": 0},
 "created_at": "2026-11-30T09:00:00Z", "expires_at": "2026-12-01T09:00:00Z",
 "ended_at": null, "cancel_initiated_at": null, "results_url": null}
```

Results (`GET /v1/messages/batches/{id}/results`, JSONL, any order):

```json
{"custom_id":"page-123","result":{"type":"succeeded","message":{"id":"msg_...","type":"message","role":"assistant","model":"claude-opus-5-5","content":[{"type":"text","text":"# ..."}],"stop_reason":"end_turn","usage":{"input_tokens":11,"output_tokens":36}}}}
{"custom_id":"page-124","result":{"type":"errored","error":{"type":"error","error":{"type":"invalid_request_error","message":"..."}}}}
{"custom_id":"page-125","result":{"type":"expired"}}
{"custom_id":"page-126","result":{"type":"canceled"}}
```

Cancel: `POST /v1/messages/batches/{id}/cancel` -> `processing_status:
"canceling"`, later `ended` with partial results. Delete (only after it has
ended): `DELETE /v1/messages/batches/{id}` -> `{"id": "...", "type":
"message_batch_deleted"}`.

## 7. PHP 8.1 cURL, no SDK

```php
<?php
declare(strict_types=1);

/** @param array<string,mixed> $body @param string[] $betas */
function claudePost(string $apiKey, array $body, array $betas = [], int $timeout = 1800): array
{
    $headers = [
        'x-api-key: ' . $apiKey,
        'anthropic-version: 2026-10-21',
        'content-type: application/json',
        'accept: application/json',
    ];
    if ($betas !== []) {
        $headers[] = 'anthropic-beta: ' . implode(',', $betas);
    }

    $responseHeaders = [];
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,   // x-api-key would be replayed to the new host
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_TCP_KEEPALIVE => 1,        // long non-streaming generations
        CURLOPT_TCP_KEEPIDLE => 60,
        CURLOPT_TCP_KEEPINTVL => 30,
        CURLOPT_ENCODING => '',
        // retry-after, request-id and the rate-limit headers are only visible this way
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        },
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    unset($ch); // curl_close() is deprecated from PHP 8.5

    return [
        'status' => $status,
        'errno' => $errno,               // non-zero with status 200 = truncated body: not a success
        'headers' => $responseHeaders,
        'data' => is_string($raw) ? json_decode($raw, true) : null,
        'raw' => is_string($raw) ? $raw : '',
    ];
}

/** The page text, or an exception that says why there is none. */
function claudeText(array $message): string
{
    $stop = (string)($message['stop_reason'] ?? '');
    if ($stop === 'refusal') {
        throw new RuntimeException('declined: ' . json_encode($message['stop_details'] ?? null));
    }
    $blocks = (array)($message['content'] ?? []);
    $lastTool = -1;
    foreach ($blocks as $i => $block) {
        $type = (string)($block['type'] ?? '');
        if ($type === 'server_tool_use' || str_ends_with($type, '_tool_result')) {
            $lastTool = $i;
        }
    }
    $text = '';
    foreach ($blocks as $i => $block) {
        if ($i > $lastTool && ($block['type'] ?? '') === 'text') {
            $text .= (string)($block['text'] ?? '');
        }
    }
    if (in_array($stop, ['max_tokens', 'model_context_window_exceeded', 'pause_turn'], true)) {
        throw new RuntimeException('incomplete answer: stop_reason=' . $stop);
    }
    return trim($text);
}
```

CourseForge's real implementation is spread over `Support/Http.php`,
`HttpProvider::send()` and `AnthropicProvider::post()` / `readMessage()`; the
shared `Http` wrapper does not capture response headers, which is why no code
in CourseForge reads `retry-after`.
