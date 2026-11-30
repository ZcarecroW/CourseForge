# Gemini wire examples - 2026-11-30

Shapes checked against the v1beta discovery document (revision 20261126) and
the REST examples in the generateContent-flavoured guides. Values such as
token counts and ids are illustrative. Where a field's exact value was not
shown in any official example it is marked [unverified].

## 1. A live CourseForge page

What `GeminiProvider::payload()` sends for a page with web research on and a
"Max tokens" of 32,768 (headers are exactly these two plus Content-Type,
rebuilt for every request, never an `Authorization` header):

```http
POST /v1beta/models/gemini-4-carbon:generateContent HTTP/1.1
Host: generativelanguage.googleapis.com
x-goog-api-key: AQ.xxxxxxxx
Accept: application/json
Content-Type: application/json
```

```json
{
  "contents": [
    {"role": "user", "parts": [{"text": "Write the page \"Recursion\" ..."}]}
  ],
  "store": false,
  "systemInstruction": {"parts": [
    {"text": "COURSE MAP ... (byte-identical for every page of the course)"},
    {"text": "CHAPTER ... (byte-identical for every page of the chapter)"},
    {"text": "You are a technical author ... formatting rules ..."}
  ]},
  "generationConfig": {"maxOutputTokens": 32768},
  "tools": [{"google_search": {}}]
}
```

No `temperature`, `topP`, `topK`, `candidateCount`, `safetySettings` or
`thinkingConfig` - each is ignored, deprecated or an error on some current
model, and the per-model thinking default is right for prose.

## 2. A normal answer

```json
{
  "candidates": [{
    "content": {"role": "model", "parts": [{"text": "## Why recursion\n\n..."}]},
    "finishReason": "STOP",
    "index": 0,
    "groundingMetadata": {
      "webSearchQueries": ["python recursion limit default"],
      "searchEntryPoint": {"renderedContent": "<style>...</style><div>...</div>"},
      "groundingChunks": [{"web": {"uri": "https://vertexaisearch.cloud.google.com/grounding-api-redirect/...", "title": "docs.python.org"}}],
      "groundingSupports": [{"segment": {"startIndex": 0, "endIndex": 85, "text": "..."}, "groundingChunkIndices": [0]}]
    }
  }],
  "usageMetadata": {
    "promptTokenCount": 11840,
    "cachedContentTokenCount": 10240,
    "candidatesTokenCount": 2650,
    "thoughtsTokenCount": 4100,
    "toolUsePromptTokenCount": 380,
    "totalTokenCount": 18970,
    "promptTokensDetails": [{"modality": "TEXT", "tokenCount": 11840}],
    "serviceTier": "standard"
  },
  "modelVersion": "gemini-4-carbon",
  "responseId": "a1b2c3",
  "modelStatus": {"modelStage": "STABLE"}
}
```

The grounding chunk URIs are Google redirect URLs, not the source URLs
[the redirect host is unverified for 2026; it was this host in 2025].

## 3. Failures that arrive as HTTP 200

Blocked prompt - no `candidates` key at all:

```json
{"promptFeedback": {"blockReason": "PROHIBITED_CONTENT", "safetyRatings": []},
 "usageMetadata": {"promptTokenCount": 900, "totalTokenCount": 900}, "modelVersion": "gemini-3.8-flash"}
```

Output cap reached while thinking:

```json
{"candidates": [{"content": {"role": "model", "parts": [{"text": ""}]}, "finishReason": "MAX_TOKENS"}],
 "usageMetadata": {"promptTokenCount": 9000, "candidatesTokenCount": 0, "thoughtsTokenCount": 8192, "totalTokenCount": 17192}}
```

Recitation:

```json
{"candidates": [{"content": {"parts": [{"text": "The first half of a paragraph that"}]},
  "finishReason": "RECITATION", "citationMetadata": {"citationSources": [{"startIndex": 0, "endIndex": 120, "uri": "..."}]}}]}
```

A deprecation signal on an otherwise fine answer:

```json
"modelStatus": {"modelStage": "DEPRECATED", "retirementTime": "2026-12-01T00:00:00Z",
  "message": "Requests will be routed to gemini-3.8-flash."}
```

(The stage values are from the enum; this particular message text is
illustrative.)

## 4. Long decode (Gemini 4, `maxOutputTokens` above the per-request cap)

Hop 1 request - the normal body with, say, `"maxOutputTokens": 131072`.
Hop 1 response (a hop spent entirely on thinking, verbatim from the
long-decode guide):

```json
{
  "candidates": [{
    "content": {"role": "model", "parts": [{"text": ""}]},
    "finishReason": "CONTINUATION",
    "continuationToken": "CiQ4ZmQ3..."
  }],
  "usageMetadata": {
    "promptTokenCount": 142,
    "candidatesTokenCount": 0,
    "thoughtsTokenCount": 32768,
    "totalTokenCount": 32910
  }
}
```

Hop 2 request - the *same* body, nothing appended to `contents`, plus:

```json
{
  "contents": [{"role": "user", "parts": [{"text": "...the same prompt..."}]}],
  "generationConfig": {"maxOutputTokens": 131072},
  "continuationToken": "CiQ4ZmQ3..."
}
```

Repeat while `finishReason` is `CONTINUATION`; join the text of every hop
(untrimmed) when a hop ends with anything else. `MAX_TOKENS` at the end also
carries a token: resuming from it needs a higher `maxOutputTokens`
(otherwise 400 "Continuation token has already used output tokens...").

## 5. Batch: create

```http
POST /v1beta/models/gemini-3.8-flash:batchGenerateContent
```

```json
{
  "batch": {
    "display_name": "courseforge-20261130-101500-a1b2c3",
    "input_config": {
      "requests": {
        "requests": [
          {"request": {"contents": [{"role": "user", "parts": [{"text": "..."}]}], "store": false,
                       "systemInstruction": {"parts": [{"text": "..."}]}},
           "metadata": {"key": "p-101"}},
          {"request": {"...": "..."}, "metadata": {"key": "p-102"}}
        ]
      }
    }
  }
}
```

File lane instead: `"input_config": {"file_name": "files/abc123"}` where the
uploaded JSONL has one `{"key": "p-101", "request": {...}}` per line.

The response is a long-running Operation:

```json
{
  "name": "batches/123456789",
  "metadata": {
    "@type": "type.googleapis.com/google.ai.generativelanguage.v1beta.GenerateContentBatch",
    "model": "models/gemini-3.8-flash",
    "displayName": "courseforge-20261130-101500-a1b2c3",
    "createTime": "2026-11-30T10:15:01.123Z",
    "state": "BATCH_STATE_PENDING",
    "batchStats": {"requestCount": "2", "pendingRequestCount": "2"}
  }
}
```

[The `@type` string is unverified; read nothing from it. `createTime`,
`state` and `batchStats` are GenerateContentBatch fields.]

## 6. Batch: poll and results

```http
GET /v1beta/batches/123456789
```

Finished, inline answers:

```json
{
  "name": "batches/123456789",
  "done": true,
  "metadata": {
    "state": "BATCH_STATE_SUCCEEDED",
    "batchStats": {"requestCount": "2", "successfulRequestCount": "1", "failedRequestCount": "1"}
  },
  "response": {
    "inlinedResponses": {
      "inlinedResponses": [
        {"metadata": {"key": "p-101"}, "response": {"candidates": [{"content": {"parts": [{"text": "..."}]}, "finishReason": "STOP"}], "usageMetadata": {}}},
        {"metadata": {"key": "p-102"}, "error": {"code": 400, "message": "...", "status": "INVALID_ARGUMENT"}}
      ]
    }
  }
}
```

States as the guide spells them: `JOB_STATE_PENDING`, `JOB_STATE_RUNNING`,
`JOB_STATE_SUCCEEDED`, `JOB_STATE_FAILED`, `JOB_STATE_CANCELLED`,
`JOB_STATE_EXPIRED`; the reference enum: `BATCH_STATE_UNSPECIFIED`,
`BATCH_STATE_PENDING`, `BATCH_STATE_RUNNING`, `BATCH_STATE_SUCCEEDED`,
`BATCH_STATE_FAILED`, `BATCH_STATE_CANCELLED`, `BATCH_STATE_EXPIRED`.

Finished, file answers: `"response": {"responsesFile": "files/batch-out-xyz"}`,
then:

```http
GET /download/v1beta/files/batch-out-xyz:download?alt=media
```

JSONL, one line per request:

```json
{"key": "p-101", "response": {"candidates": [{"content": {"parts": [{"text": "..."}]}, "finishReason": "STOP"}]}}
{"key": "p-102", "error": {"code": 429, "message": "...", "status": "RESOURCE_EXHAUSTED"}}
```

[The guide says each output is "annotated with the same key name" but its
examples do not show the key; CourseForge accepts `key` or `metadata.key`.]

Cancel: `POST /v1beta/batches/123456789:cancel` (body `{}`), returns `{}`.
Delete: `DELETE /v1beta/batches/123456789`.
Delete a results file: `DELETE /v1beta/files/batch-out-xyz`.

## 7. Errors

Verbatim from the API errors page (generateContent flavour):

```json
{
  "error": {
    "code": 400,
    "message": "API key not valid. Please pass a valid API key.",
    "status": "INVALID_ARGUMENT",
    "details": [
      {
        "@type": "type.googleapis.com/google.rpc.ErrorInfo",
        "reason": "API_KEY_INVALID",
        "domain": "googleapis.com",
        "metadata": {"service": "generativelanguage.googleapis.com"}
      },
      {
        "@type": "type.googleapis.com/google.rpc.LocalizedMessage",
        "locale": "en-US",
        "message": "API key not valid. Please pass a valid API key."
      }
    ]
  }
}
```

The `AQ.` key problem as developers report it - the status and reason are
what the forum threads name; the message text here is illustrative, not
quoted from Google's docs:

```json
{"error": {"code": 401, "message": "Request had invalid authentication credentials. Expected OAuth 2 access token, login cookie or other valid authentication credential. ...",
  "status": "UNAUTHENTICATED",
  "details": [{"@type": "type.googleapis.com/google.rpc.ErrorInfo", "reason": "ACCESS_TOKEN_TYPE_UNSUPPORTED"}]}}
```

What CourseForge shows for it (`describeFailure()`):

```
Google Gemini: the completion failed (HTTP 401 UNAUTHENTICATED, code 401, reason ACCESS_TOKEN_TYPE_UNSUPPORTED)
(https://.../v1beta/models/gemini-4-carbon:generateContent). Request had invalid ... Google refuses unrestricted
standard keys, and the auth keys AI Studio issues now have been reported answering exactly this way on
generateContent. The account holds one of the new service-account-bound auth keys. Read the reply below ...
Google's reply, word for word: {"error":{...the error object, re-encoded...}}
```

A non-Google body (wrong base URL) is described, never quoted:
`... The answer was an HTML page (5123 bytes), which is not what a provider sends - check the address.`

## 8. models.list

```http
GET /v1beta/models?pageSize=1000
```

```json
{
  "models": [
    {
      "name": "models/gemini-4-carbon",
      "baseModelId": "gemini-4-carbon",
      "version": "4",
      "displayName": "Gemini 4 Carbon",
      "description": "...",
      "inputTokenLimit": 1048576,
      "outputTokenLimit": 65536,
      "supportedGenerationMethods": ["generateContent", "countTokens", "batchGenerateContent"],
      "thinking": true
    }
  ],
  "nextPageToken": "..."
}
```

[Field names are from the discovery schema; the values, and whether
`batchGenerateContent` appears in `supportedGenerationMethods`, are
unverified - CourseForge does not rely on it.]

## 9. Shapes CourseForge does not use

Explicit cache (v1beta only; not on Gemini 4):

```json
POST /v1beta/cachedContents
{"model": "models/gemini-3.8-flash",
 "contents": [{"role": "user", "parts": [{"text": "...large shared text..."}]}],
 "systemInstruction": {"parts": [{"text": "..."}]},
 "ttl": "3600s"}
```

-> `{"name": "cachedContents/abc", "usageMetadata": {"totalTokenCount": 52000}, "expireTime": "..."}`;
use with top-level `"cachedContent": "cachedContents/abc"`.

Thinking control (only where the level is valid for the model):

```json
"generationConfig": {"thinkingConfig": {"thinkingLevel": "low", "includeThoughts": true}}
```

Streaming: `POST /v1beta/models/{model}:streamGenerateContent?alt=sse` -
SSE `data:` lines, each a partial GenerateContentResponse; usage is
cumulative within a stream.

Resumable upload (needs the `x-goog-upload-url` *response header*):

```http
POST /upload/v1beta/files
x-goog-api-key: ...
X-Goog-Upload-Protocol: resumable
X-Goog-Upload-Command: start
X-Goog-Upload-Header-Content-Length: 123456
X-Goog-Upload-Header-Content-Type: application/jsonl
Content-Type: application/json

{"file": {"display_name": "batch-input"}}
```

then `POST <x-goog-upload-url>` with `X-Goog-Upload-Offset: 0`,
`X-Goog-Upload-Command: upload, finalize` and the bytes; the reply's
`file.name` (`files/...`) is what `input_config.file_name` takes.
