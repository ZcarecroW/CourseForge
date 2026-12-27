---
name: gemini-api
description: The Google Gemini Developer API as it stood on 2026-11-30, used from raw PHP/cURL with no SDK - the native `generateContent` surface on `v1beta` (now called "legacy" by Google but fully supported, and the only surface with the Batch API), the Interactions API and what it does and does not change, API keys (`x-goog-api-key`, `AQ.` auth keys, unrestricted standard keys refused, 401 ACCESS_TOKEN_TYPE_UNSUPPORTED reports), every current text model with context, output caps, thinking levels, prices and shutdown/routing dates (gemini-4-neon, gemini-4-hydrogen, gemini-4-carbon, gemini-4-argon, gemini-3.8-flash, gemini-3.6-flash, gemini-3.5-flash-lite, gemini-3.1-pro-preview, gemini-3.1-flash-lite, gemini-2.5-* routed away on 2026-12-01), long decode (`finishReason: CONTINUATION`, `continuationToken`, the 32K non-streaming cap on Carbon/Argon), `thinkingLevel` vs `thinkingBudget`, the deprecated sampling parameters, `store: false` and AI Studio logging (default-on since 2026-10-26), Google Search grounding (`google_search`, per-query billing, 30-day retention), URL context, implicit vs explicit caching, Batch Mode (`batchGenerateContent`, long-running Operations, JOB_STATE_/BATCH_STATE_, 48 h expiry with no results), the Files API, finishReason/blockReason/modelStatus/usageMetadata, error envelopes and retries, `models.list` - plus exactly how CourseForge's GeminiProvider and GeminiLroBatch implement each of these and which invariants they keep. Load it before touching src/Ai/Provider/GeminiProvider.php, src/Ai/Batch/Driver/GeminiLroBatch.php, tests/gemini-current.test.php, the Gemini half of tests/provider-wire.test.php or tests/adapters.test.php, the Gemini rows of docs/pages/providers.md, runs.md, research.md, token-economy.md or troubleshooting.md, and whenever a task mentions Gemini, Google AI Studio, generativelanguage.googleapis.com, gemini-4 / gemini-3.x model ids, generateContent, batchGenerateContent, thinkingLevel, thinkingBudget, continuationToken, long decode, google_search grounding, cachedContents, x-goog-api-key, AQ. keys, RECITATION or promptFeedback. Training data from before late 2026 is wrong about much of this; re-verify with the URLs in the Sources section.
---

# Gemini Developer API from raw PHP/cURL - state of 2026-11-30

Everything here was checked on **2026-11-30** against Google's own pages
(`aistudio.google.com/docs/...`, raw Markdown via the `.md` suffix) and the
live discovery document (`revision 20261126`). Anything marked
**[unverified]** was not stated on any official page read that day - treat it
as a working assumption and re-check before relying on it.

Long material lives in `references/`:

- `references/models-and-pricing.md` - every text model: ids, limits,
  thinking levels, caching, batch quota, prices, free tier, lifecycle.
- `references/wire-examples.md` - complete JSON for every call CourseForge
  makes (live, long decode, batch create/poll/results, errors, models.list),
  plus caching and Files API shapes it does not use.
- `references/schemas.md` - field lists of the REST resources, taken from the
  discovery document, with the enum values that matter.

## 0. Since 2026-11-30 (checked 2026-12-27 on aistudio.google.com/docs, .md pages)

- **`gemini-helium`** GA 2026-12-18, successor of `gemini-4-hydrogen`: 1,048,576
  unified window, 65,536 output per request by default (long decode beyond), thinking
  `minimal`/`low`/`medium`/`high` (default)/`xhigh`, implicit caching only
  (explicit is not supported), Google Search grounding, **Batch API supported**.
  $1.50 / $7.50 (cache $0.075); batch and flex $0.75 / $3.75. Tier-1 batch
  enqueued tokens 3,000,000 (= `BATCH_ENQUEUED_TOKENS`). Added to `BATCH_MODELS`
  2026-12-27; the payload needs nothing else (no `thinkingConfig` is sent).
  PDFs: only page images by default (`content_layers` adds text) - not used here.
- `gemini-4-argon`: since 2026-12-15 routed to `gemini-4-carbon` at Carbon
  rates; **new projects cannot call it**. Kept in `BATCH_MODELS` for old profiles.
- From 2027-01-12 cache writes on all Gemini 4 models cost 1.25x the base input
  rate, with a 5-minute minimum TTL for the 0.05x read. CourseForge only relies
  on implicit caching (shared parts first in `systemInstruction`).

## 1. Read this first: what stale training data gets wrong

1. **The docs moved.** `ai.google.dev/gemini-api/docs/*` and
   `ai.google.dev/api/*` now 301 to `aistudio.google.com/docs/*` and
   `aistudio.google.com/api-reference/*`. Every page has a raw Markdown twin
   (append `.md`), and pages exist in two flavours: unlabelled = Interactions
   API, `?generate-content=true` = the `generateContent` version. Read the
   right one - the unlabelled thinking page documents `thinking_level` in
   snake_case for Interactions, not `thinkingConfig.thinkingLevel`.
2. **`generateContent` is "legacy", not deprecated.** `llms.txt` tells agents
   to default to the Interactions API; `generateContent` "is still supported
   for existing integrations". The **Batch API exists only on
   `generateContent`** ("This feature is currently only available with the
   generateContent API" - batch guide). That is why CourseForge stays on it.
3. **Gemini 4 exists** (all GA, all paid-tier except Hydrogen):
   `gemini-4-argon` (2026-10-13), `gemini-4-carbon` (2026-11-10),
   `gemini-4-hydrogen` (2026-11-12), `gemini-4-neon` (2026-11-18). One
   **unified 1,048,576-token window** for input + thinking + output.
4. **Long decode.** A Gemini 4 request is capped per hop: **32,768** tokens on
   Carbon/Argon over *direct non-streaming REST* (also the REST default),
   65,536 elsewhere. With `maxOutputTokens` above the cap, a hop that reaches
   it ends with `finishReason: "CONTINUATION"` and
   `candidates[0].continuationToken`; resend the **identical** body plus
   top-level `"continuationToken"`. SDKs do this automatically; raw REST does
   not. A hop may be all thinking and carry empty text.
5. **Sampling is dead.** `temperature`, `topP`, `topK` deprecated 2026-07-21:
   silently ignored (with deprecation warning headers) on Gemini 3.6+ and 4,
   "will return 400 errors in a future release"; out-of-range values are a 400
   on Gemini 4 already. `candidateCount` unsupported on Gemini 3 and 4.
6. **Thinking:** `thinkingLevel` (MINIMAL/LOW/MEDIUM/HIGH/XHIGH) for Gemini 3
   and 4. `minimal` is an **error** on Gemini 4 and 3.8 Flash; `xhigh` exists
   only on Neon and Hydrogen. `thinkingBudget` is deprecated on Gemini 4 (maps
   to the nearest level with a warning; sent together with `thinkingLevel` it
   is a 400). Gemini 2.5 takes only `thinkingBudget`. Thinking cannot be turned
   off on Gemini 4.
7. **Logging is on by default** for paid projects created on/after
   **2026-10-26** (`generateContent`, `streamGenerateContent`,
   `batchGenerateContent`). Opt out per request with top-level
   `"store": false`. Logs are kept up to 55 days.
8. **Explicit caching is not supported on any Gemini 4 model** (it returns an
   error). Implicit caching: automatic, min **4,096** tokens on Gemini 4 /
   3.8 / 3.6 / 3.1 Pro, 95% discount on Gemini 4 hits.
9. **Gemini 2.5 Pro and Flash are being routed away on 2026-12-01** - to
   `gemini-3.8-flash` and `gemini-3.5-flash-lite` respectively, billed at the
   new model's rates. `gemini-3.5-flash` and `gemini-3.7-flash` already route
   to 3.6 and 3.8 Flash. Gemini 2.0 shut down 2026-06-01.
10. **Keys:** since 2026-05-28 AI Studio only issues `AQ.`-prefixed
    service-account-bound "auth keys"; unrestricted standard (`AIza`) keys are
    rejected (dormant ones blocked since 2026-05-07); restricted standard keys
    still work. Both go in `x-goog-api-key`.
11. **`Api-Revision: 2026-05-20`** appears in REST examples - it is an
    **Interactions API** schema selector (the May 2026 `outputs` -> `steps`
    change). It does nothing you need for `generateContent`.
12. **SDK default flipped to `v1`** in the November 2026 SDK majors. Raw REST
    is unaffected; keep `v1beta` (explicit caching, every guide example).

## 2. Surfaces, versions, hosts

| Thing | Value |
| :--- | :--- |
| Host | `https://generativelanguage.googleapis.com` |
| Version | `v1beta` (what CourseForge uses). `v1` is the stable line; the Batch API now has a `v1` reference too, explicit caching, Live and Agents are `v1beta`-only. |
| Generate | `POST /v1beta/models/{model}:generateContent` |
| Stream | `POST /v1beta/models/{model}:streamGenerateContent?alt=sse` |
| Batch | `POST /v1beta/models/{model}:batchGenerateContent` -> Operation `batches/{id}` |
| Operation | `GET /v1beta/batches/{id}`, `POST /v1beta/batches/{id}:cancel`, `DELETE /v1beta/batches/{id}`, `GET /v1beta/batches` |
| Models | `GET /v1beta/models?pageSize=1000&pageToken=...` (default 50, max 1000 per page), `GET /v1beta/models/{model}` |
| Files | `POST /upload/v1beta/files` (resumable), `GET/DELETE /v1beta/files/{id}`, download `GET /download/v1beta/files/{id}:download?alt=media` |
| Caches | `/v1beta/cachedContents` (create/list/get/patch/delete) |
| Interactions | `POST /v1beta/interactions` (snake_case body, `input`, `steps[]`, `store` default true) |
| OpenAI compat | `/v1beta/openai/` - chat/completions, batches (no file upload/download), no long decode |

The model id is a **path segment** (`models/gemini-4-carbon:generateContent`),
not a body field. `models.list` returns names as `models/gemini-x`; strip the
prefix before putting it in a path.

## 3. Authentication

- Header `x-goog-api-key: <key>`. `?key=` still routes (keep it out of logs).
- **Never send `Authorization: Bearer`** alongside: the gateway parses it as
  OAuth and answers 401 `ACCESS_TOKEN_TYPE_UNSUPPORTED` even with a valid
  `x-goog-api-key`. Build a fresh header list per request.
- Key forms: `AQ.` auth key (bound to a service account, restricted to the
  Gemini API by default, all AI Studio keys since 2026-05-28); `AIza`
  standard key (works only with explicit API restrictions).
- A key Google does not recognise is **400 INVALID_ARGUMENT** with
  `details[].reason = "API_KEY_INVALID"`, not 401.
- Community threads through November 2026 still report valid-looking `AQ.`
  keys answering 401 `ACCESS_TOKEN_TYPE_UNSUPPORTED` on `generateContent`
  while `AIza` keys on the same account work. No official statement; show the
  operator Google's envelope verbatim.
- Do not follow redirects: cURL re-sends custom headers (the key) to the new
  host; it only strips `Authorization`.

## 4. Models (summary - full table in references/models-and-pricing.md)

| Model id | Status 2026-11-30 | Per-request output (REST, non-streaming) | Thinking default / levels | Batch |
| :--- | :--- | :--- | :--- | :--- |
| `gemini-4-neon` | GA 2026-11-18, paid only | 65,536 | high / low, medium, high, xhigh | yes |
| `gemini-4-hydrogen` | GA 2026-11-12, free tier too | 65,536 | high / low, medium, high, xhigh | yes |
| `gemini-4-carbon` | GA 2026-11-10, paid only | **32,768** | medium / low, medium, high | yes |
| `gemini-4-argon` | GA 2026-10-13, paid only | **32,768** | medium / low, medium, high | yes |
| `gemini-3.8-flash` | GA 2026-09-02 | 65,536 | medium / low, medium, high | yes |
| `gemini-3.6-flash` | GA 2026-07-21 | 65,536 | medium / minimal..high | yes |
| `gemini-3.5-flash-lite` | GA 2026-07-21 | 65,536 | minimal / minimal..high | yes |
| `gemini-3.1-pro-preview` | preview, no shutdown date | 65,536 | high / low, medium, high | yes |
| `gemini-3.1-flash-lite` | GA, shutdown 2027-05-07 -> 3.5 Flash-Lite | 65,536 | minimal / minimal..high | yes |
| `gemini-2.5-flash-lite` | not deprecated | 65,536 | off / budget | yes |
| `gemini-2.5-pro` | deprecated 2026-11-02, routes to 3.8 Flash 2026-12-01 | 65,536 | budget | yes |
| `gemini-2.5-flash` | deprecated 2026-11-02, routes to 3.5 Flash-Lite 2026-12-01 | 65,536 | budget | - |
| `gemini-3.7-flash` | deprecated 2026-10-08, already routes to 3.8 Flash | - | - | - |
| `gemini-3.5-flash` | deprecated 2026-10-08, already routes to 3.6 Flash | - | - | - |

Gemini 4 input windows are the unified 1,048,576; Gemini 3.x and 2.5 have
1,048,576 input and 65,536 output. Gemini 4 Carbon and Argon list prices
**double on 2026-12-01** (introductory $2/$10 per 1M -> $4/$20). 3.6 and 3.8
Flash prices double on 2027-01-01.

Every response carries `modelStatus` (`modelStage`: EXPERIMENTAL, PREVIEW,
STABLE, LEGACY, DEPRECATED, RETIRED, ...; `retirementTime`; `message`) and
`modelVersion` - the cheapest deprecation telemetry there is.

`models.list` gives `name`, `baseModelId`, `version`, `displayName`,
`inputTokenLimit`, `outputTokenLimit`, `supportedGenerationMethods` (the REST
name - SDKs call it `supported_actions`), `thinking`, `temperature`... It says
**nothing about batch, grounding or caching support** - those live only on the
per-model pages, so any allowlist is hand-kept.

## 5. generateContent request

```json
{
  "contents": [{"role": "user", "parts": [{"text": "Write the page."}]}],
  "systemInstruction": {"parts": [{"text": "course map"}, {"text": "rules"}]},
  "generationConfig": {
    "maxOutputTokens": 32768,
    "thinkingConfig": {"thinkingLevel": "medium", "includeThoughts": false}
  },
  "tools": [{"google_search": {}}],
  "store": false
}
```

- Top-level fields (discovery document): `contents` (required), `model`,
  `systemInstruction`, `generationConfig`, `tools`, `toolConfig`,
  `safetySettings`, `cachedContent`, `labels`, `serviceTier`
  (`standard`|`flex`|`priority`), `store`, `continuationToken`. Anything else
  is a 400.
- `store` is **top-level** in REST. SDK samples put it in `config`, which the
  SDK maps; do not copy that placement into a raw body.
- Roles are `user` and `model`; there is **no system role** -
  `systemInstruction` is a Content object (parts, no role needed, text only).
- A request whose last non-empty turn is `model` (prefill) is a **400** on
  Gemini 3.6+ (and on 2.5 once routed).
- `safetySettings`: default threshold is **OFF** for 2.5 and later; sending
  them only makes filtering stricter.
- REST field names are camelCase (`maxOutputTokens`); snake_case is also
  accepted by the JSON mapping and appears in some guides [unverified for
  every field - stick to camelCase].

## 6. Response, and the failures that arrive as HTTP 200

```json
{
  "candidates": [{
    "content": {"role": "model", "parts": [
      {"text": "summary of reasoning", "thought": true},
      {"text": "## The answer"}
    ]},
    "finishReason": "STOP",
    "finishMessage": "...",
    "safetyRatings": [],
    "groundingMetadata": {},
    "continuationToken": "..."
  }],
  "promptFeedback": {"blockReason": "SAFETY", "safetyRatings": []},
  "usageMetadata": {"promptTokenCount": 9000, "cachedContentTokenCount": 8200,
    "candidatesTokenCount": 2100, "thoughtsTokenCount": 3000,
    "toolUsePromptTokenCount": 400, "totalTokenCount": 14500, "serviceTier": "standard"},
  "modelVersion": "gemini-4-carbon",
  "responseId": "...",
  "modelStatus": {"modelStage": "STABLE"}
}
```

- **Blocked prompt:** no `candidates` key at all, `promptFeedback.blockReason`
  in BLOCK_REASON_UNSPECIFIED | SAFETY | OTHER | BLOCKLIST |
  PROHIBITED_CONTENT | IMAGE_SAFETY. Not billed.
- **finishReason** (full enum): STOP, MAX_TOKENS, SAFETY, RECITATION,
  LANGUAGE, OTHER, BLOCKLIST, PROHIBITED_CONTENT, SPII,
  MALFORMED_FUNCTION_CALL, IMAGE_SAFETY, IMAGE_PROHIBITED_CONTENT,
  IMAGE_OTHER, NO_IMAGE, IMAGE_RECITATION, UNEXPECTED_TOOL_CALL,
  TOO_MANY_TOOL_CALLS, MISSING_THOUGHT_SIGNATURE, MALFORMED_RESPONSE,
  ESCALATION, PUP_LIMITED_DISABLED, **CONTINUATION**. There is no
  `STOP_SEQUENCE` (a stop sequence ends with STOP).
- `finishMessage` is populated only alongside a finishReason - quote it.
- **RECITATION** is frequent for long educational prose. Google's advice:
  make the prompt/context more unique (temperature is no longer a lever).
- **MAX_TOKENS** with empty text = the budget was spent thinking. Google
  advises at least 32,768 on Gemini 4 and lowering `thinkingLevel` rather than
  `maxOutputTokens`. On Gemini 4 a MAX_TOKENS response also carries a
  `continuationToken`; resuming needs a *higher* `maxOutputTokens` (else 400).
- **Thought parts** carry `"thought": true` and come first; with
  `includeThoughts` unset they are normally absent, but skip them anyway.
  Parts without `text` (function calls, inline data) must be skipped too.
- `usageMetadata`: `promptTokenCount` includes cached tokens;
  `totalTokenCount` = prompt + tool-use prompt + thoughts + candidates.
  Output is billed as candidates + thoughts.

## 7. Output limits and long decode (Gemini 4)

| Call | Per-request cap = default |
| :--- | :--- |
| Neon, Hydrogen (any call) | 65,536 |
| Carbon, Argon streaming or SDK | 65,536 |
| Carbon, Argon **direct non-streaming REST** | **32,768** |

- `maxOutputTokens` is the **total** across all hops (thinking + output).
- Above the cap: hop ends `CONTINUATION` + `continuationToken`. Next request:
  same `contents`, `systemInstruction`, `tools`, `generationConfig` (same
  `maxOutputTokens`), plus top-level `"continuationToken"`. Never append the
  partial output; send only the latest token; join all hops' text at the end.
- Long-decode guide: "Setting `max_output_tokens` greater than 32,768 on a
  non-streaming REST call to Carbon or Argon without a `continuation_token`
  returns a `400` error" - yet the same page's REST loop example sends
  262,144 on hop 1 to Carbon. **[unverified/ambiguous]**: the likely reading
  is that 32,769-65,536 is refused and > 65,536 turns long decode on. Verify
  with one real call before depending on either.
- Server closes non-streaming calls after **10 minutes**, streams after 20.
  Google says set client read timeouts to 20 minutes.
- Each REST hop's `usageMetadata` covers only that hop; sum for cost, keep
  hop 1's `promptTokenCount` as the prompt size. Repeated hop input gets the
  95% implicit-cache discount if hops are < 15-20 minutes apart.
- A failed non-streaming hop costs nothing.
- Long decode is not available on the OpenAI compatibility endpoint.
- Whether batch lines can return CONTINUATION, and what the per-request cap
  is inside the Batch API, is **[unverified]** - the batch guide does not say.

## 8. Thinking

- `generationConfig.thinkingConfig`: `thinkingLevel` (enum string),
  `thinkingBudget` (int; 0 = off and -1 = dynamic on 2.5), `includeThoughts`
  (bool, returns thought *summaries*).
- Defaults: medium on Carbon, Argon, 3.8 Flash, 3.6 Flash; high on Neon,
  Hydrogen, 3.1 Pro; minimal on 3.5/3.1 Flash-Lite. Omitting the field uses
  the default and is never refused - the safest choice for a generic client.
- Errors to avoid: `minimal` on Gemini 4 or 3.8 Flash; `xhigh` outside Neon
  and Hydrogen; `thinkingLevel` on 2.5; `thinkingBudget` + `thinkingLevel`
  together on Gemini 4; any `thinkingConfig` on a model without thinking.
- Multi-turn/function calling: return thought signatures unchanged
  (`MISSING_THOUGHT_SIGNATURE` otherwise). Not relevant to single-turn use.

## 9. Grounding with Google Search, URL context

- Tool: `"tools": [{"google_search": {}}]` (REST; JS SDK spells it
  `googleSearch`). `google_search_retrieval` is the 1.5-era tool - do not use.
- Result: `candidates[0].groundingMetadata` with `webSearchQueries`,
  `searchEntryPoint.renderedContent` (HTML/CSS for the Search Suggestions the
  Terms require you to display), `groundingChunks[]` (`web.uri`, `web.title`),
  `groundingSupports[]` (`segment` + `groundingChunkIndices`).
- Billing: Gemini 3 and newer - **per search query the model executes**
  (including uncited ones; `webSearchQueries` can undercount), 5,000 free per
  month shared across Gemini 3+, then **$14 per 1,000**, default cap **1,500
  requests/day per project**. Gemini 2.5 - per grounded prompt ($35/1,000
  after 1,500 RPD free). Not available on the free tier for Gemini 3+.
- **Privacy:** Google stores prompts, context and output of grounded requests
  for **30 days**, with no way to disable it - `store: false` does not cover
  it (zero-data-retention page).
- Supported in batch requests (batch guide: put `google_search` in the
  request's tools).
- URL context: `"tools": [{"url_context": {}}]`, up to 20 URLs per request,
  34 MB per URL, public URLs only; `candidates[0].urlContextMetadata`.
  Charged as input tokens. Combinable with `google_search`.

## 10. Caching

- **Implicit** (default on 2.5+): put the large shared content first, send
  similar prefixes close together. Minimum 4,096 tokens (Gemini 4, 3.8, 3.6,
  3.1 Pro), 2,048 (2.5 Flash/Pro). Hits show as
  `usageMetadata.cachedContentTokenCount`. Gemini 4: 95% discount; in-memory,
  project-isolated, up to 24 h TTL. The `systemInstruction` precedes
  `contents`, so shared text belongs in the first system parts.
- **Explicit** (`v1beta` only): `POST /v1beta/cachedContents` with `model`,
  `contents`, `systemInstruction`, `ttl` (default 1 h); reference with
  top-level `"cachedContent": "cachedContents/..."`. **Not supported on any
  Gemini 4 model** (error). Billed for cached tokens plus storage per hour.
  An explicit cache disables implicit caching for that request.

## 11. Batch Mode

- Create: `POST /v1beta/models/{model}:batchGenerateContent` with
  `{"batch": {"display_name": "...", "input_config": {"requests": {"requests": [{"request": {GenerateContentRequest}, "metadata": {"key": "page-1"}}]}}}}`
  (inline, keep the body **under 20 MB**) or
  `"input_config": {"file_name": "files/..."}` (JSONL of
  `{"key": ..., "request": {...}}`, up to 2 GB, uploaded via the Files API).
  One model per batch (it is in the URL). Creation is **not idempotent**.
- Returns a long-running Operation named `batches/{id}`; poll
  `GET /v1beta/batches/{id}`. State is at `metadata.state` (the guide's REST
  examples; one image example reads `.state`). The guide spells
  `JOB_STATE_PENDING|RUNNING|SUCCEEDED|FAILED|CANCELLED|EXPIRED`; the
  reference enum is `BATCH_STATE_*`. Match on the suffix. `done: true` ends it.
- `metadata.batchStats`: `requestCount`, `successfulRequestCount`,
  `failedRequestCount`, `pendingRequestCount` - **int64 as JSON strings**.
- Results: `response.inlinedResponses.inlinedResponses[]` (doubled nesting;
  each has `metadata.key` and `response` or `error`), or
  `response.responsesFile` -> `GET /download/v1beta/{file}:download?alt=media`
  (JSONL; each line a GenerateContentResponse or a status object, keyed by
  `key`). The batch resource also has `output` of the same type
  (`metadata.output`). Results are "in the same order as the input" - match
  by key anyway.
- A job can SUCCEED with individual requests failed; judge every line.
- **Expiry: a job pending or running for more than 48 hours becomes EXPIRED
  and has no results at all.** Target turnaround 24 h.
- Result retention after completion: not stated in the current guide;
  "six weeks" is quoted by developers from an older version **[unverified]**.
  Batch output files are Files API objects (20 GB project storage, uploaded
  files auto-delete after 48 h - whether output files follow that rule is
  **[unverified]**).
- Cancel `POST batches/{id}:cancel` (stops new requests); delete
  `DELETE batches/{id}` (stops and removes from the list).
- Limits: 100 concurrent batch jobs; enqueued-token quota per model summed
  over active jobs (Tier 1: 3M Hydrogen/3.8/3.6 Flash, 5M Carbon/Argon/Neon/
  3.1 Pro, 10M 3.5 Flash-Lite; Tier 2 400-500M; Tier 3 1B).
- Price: 50% of standard. Free tier: not available on most models; the 3.1 and
  3.5 Flash-Lite pricing tables list batch as free of charge on the free tier.
- Supports `cachedContent` and `google_search` per request; `store` applies to
  `batchGenerateContent` per the logging page (whether a per-request `store`
  inside an inline request is honoured is **[unverified]**).
- Webhooks (`batch.succeeded`, `batch.failed`) exist since 2026-05-04 as an
  alternative to polling (v1beta).
- Developers have reported finished jobs whose GET returned 503/504, or 200
  with only `name` and `done`, while the results became readable later.

## 12. Files API

Resumable upload: `POST /upload/v1beta/files` with
`X-Goog-Upload-Protocol: resumable`, `X-Goog-Upload-Command: start`,
`X-Goog-Upload-Header-Content-Length`, `X-Goog-Upload-Header-Content-Type`;
the upload URL comes back in the **response header** `x-goog-upload-url`;
then send bytes with `X-Goog-Upload-Command: upload, finalize`. 2 GB per file,
20 GB per project, files stored 48 h, user uploads cannot be downloaded (model
outputs can). CourseForge's Support\Http does not expose response headers,
which is why the batch file input lane is not built.

## 13. Errors, retries, timeouts, limits

Error envelope (google.rpc.Status):

```json
{"error": {"code": 429, "message": "...", "status": "RESOURCE_EXHAUSTED",
  "details": [{"@type": "type.googleapis.com/google.rpc.ErrorInfo", "reason": "...", "domain": "googleapis.com"}]}}
```

(The Interactions API uses a different envelope: `code` is a snake_case
string. Do not mix them up.)

| HTTP | status | Meaning / action |
| :--- | :--- | :--- |
| 400 | INVALID_ARGUMENT | bad body, unknown field, bad key (`API_KEY_INVALID`), continuation misuse |
| 400 | FAILED_PRECONDITION | free tier unavailable in region / billing needed |
| 402 | RESOURCE_EXHAUSTED | Prepay credits depleted - do not retry |
| 403 | PERMISSION_DENIED | wrong/blocked/leaked key, project restricted, verification needed (`FREE_TIER_VERIFICATION_REQUIRED`) |
| 404 | NOT_FOUND | model or resource not found |
| 429 | RESOURCE_EXHAUSTED | rate limit (RPM/TPM/RPD/spend) - back off |
| 499 | CANCELLED | client closed the connection |
| 500 | INTERNAL | retry; sometimes input too long |
| 503 | UNAVAILABLE | overloaded - back off |
| 504 | DEADLINE_EXCEEDED | raise the client timeout |

Retry only 408/429/5xx, exponential backoff with jitter (SDK: 4 retries,
~1 s initial, 60 s max). Tiers: Free; Tier 1 (billing linked, $250 cap);
Tier 2 ($100 spent + 3 days, $2,000); Tier 3 ($1,000 + 30 days).

## 14. Data retention

- AI Studio logs: on by default for paid projects created >= 2026-10-26
  (generate/stream/batch) and always for Interactions; request-level `store`
  overrides the project setting; retention 55 days by default (7/14/28/55
  configurable); datasets never expire. Logging is unsupported for inputs with
  video/GIF/PDF.
- Paid services: prompts are not used for training, but are logged "for a
  limited period" for abuse monitoring (no number published).
- Grounding with Google Search / Maps: 30 days, cannot be disabled.
- Implicit cache: RAM only, 24 h TTL, "does not violate zero data retention".
- Contributor Tier (invite-only, Argon and Hydrogen): cheaper tokens in
  exchange for data use.

## 15. How CourseForge implements it

Files: `src/Ai/Provider/GeminiProvider.php` (live, models, wire body, failure
reading, shared helpers), `src/Ai/Batch/Driver/GeminiLroBatch.php` (Operation
lifecycle), tests in `tests/gemini-current.test.php`,
`tests/provider-wire.test.php` (Gemini section), `tests/adapters.test.php`,
`tests/course-context.test.php`, `tests/batch-deadlines.test.php`.

| Concern | Where / how |
| :--- | :--- |
| Base URL | `normaliseBaseUrl()` strips any `/v1`, `/v1beta`, `/v1betaN` and appends exactly `/v1beta`. Default `https://generativelanguage.googleapis.com/v1beta`. |
| Auth | `authHeaders()`: only `x-goog-api-key` + `Accept`, rebuilt per request; never `Authorization`; `follow: false` on every call. |
| Body | `payload()` - one builder for live and batch (byte-identical). `contents` single user turn; `systemInstruction.parts` = `AiRequest::systemParts()` (course map, chapter, system text - the cache prefix); `store: false`; `generationConfig.maxOutputTokens` only when the slot sets > 0; `tools: [{google_search: {}}]` when `research`. Never sends temperature, topP, topK, candidateCount, safetySettings, thinkingConfig. |
| Long decode | `chat()` loops while `continuationOf()` finds `finishReason: CONTINUATION` + token: same payload + `continuationToken`, text joined untrimmed via `rawText()`, at most `MAX_HOPS` = 40. MAX_TOKENS tokens are **not** followed. |
| 200-failures | `rejection($response, $prior)` - shared by live and batch: no candidates -> blockReason message; any finishReason other than STOP -> specific message (MAX_TOKENS, CONTINUATION, RECITATION, safety set, LANGUAGE, default quotes `finishMessage` + snippet); empty text (including prior hops) -> failure. |
| Text | `readText()` = trimmed `rawText()`: first candidate, parts with string `text` and no `thought`. |
| HTTP failures | `describeFailure()` (static, used by both classes): status, code, `details[].reason`, message, a 401/403 key note keyed on the key's prefix, then the **re-encoded `error` object only** - never the raw body (base URL is user-typed; quoting an arbitrary host's body is an SSRF read). Key and `?key=` redacted. |
| Deprecation telemetry | `noteModelStatus()` logs non-STABLE `modelStage`/`retirementTime` once per model/stage/date per process (live hop 1 and every batch line). |
| Models | `models()` pages `GET /models?pageSize=1000` (<= 20 pages), keeps ids whose `supportedGenerationMethods` has `generateContent`, strips `models/`. |
| Batch allowlist | `BATCH_MODELS` (hand-kept from model pages), prefix match, `NOT_TEXT` regex excludes -tts/-image/-live/-transcribe/... variants; intersected with the listing after `models()`. |
| Batch limits | `BatchLimits(2500 requests (derived), 20 MB inline, 3,000,000 enqueued tokens, '24h', 42 days)`. |
| Submit | `submitBatch()`: ids `^[A-Za-z0-9_-]{1,64}$`, unique, one model per batch; `GeminiLroBatch::submit()` builds `batch.display_name` (`courseforge-<UTC>-<hex>`) + `input_config.requests.requests[{request, metadata.key}]`, measures the encoded bytes against 20 MB before sending, handle `expiresAt` = createTime + 48 h. |
| Poll | `mapState()` on suffix (JOB_/BATCH_/OPERATION_STATE_), unknown -> `done`; Operation `error` -> FAILED; counters cast from strings; `responsesFile` (from `response` or `metadata.output`) written into the handle ref. |
| Fetch | Reads `response` or `metadata.output`; file -> `/download/v1beta/...:download?alt=media` JSONL by offset; inline -> doubled nesting, also a plain list; key from `metadata.key` or top-level `key`; each line judged by `rejection()`. A SUCCEEDED job with answered counters but no answers **throws** so the run stays open (`assertNothingWasAnswered()`). |
| Cancel / release | cancel POSTs `{}` to `:cancel`, tolerates 400/404/409; release deletes only a results **file**, never the batch (inline answers live only on the job). |
| Search note | `searchNote()`: per-query billing, 1,500/day, not on free tier, 30-day grounding retention. |

**Invariants - do not break:**

1. Live and batch bodies come from the same `payload()`.
2. Nothing that is not a complete answer is ever returned or stored: every
   non-STOP finishReason, empty text and missing candidates throw/fail.
3. No `Authorization` header and no redirects on any Gemini call.
4. Never quote a non-Google response body back to the user.
5. Never send sampling parameters or `thinkingConfig` (each is an error on
   some current model); never send `candidateCount`.
6. The continuation request is the original body plus `continuationToken`
   and nothing else.
7. Batch results are matched by key, never by position; an empty result set
   from a SUCCEEDED job with answered counters is an error, not "no answers".
8. Keep PHP 8.1 compatible (no typed class constants, no `readonly` classes,
   no `json_validate`).

## 16. Pitfalls checklist

- Reading `candidates[0]` without checking it exists (blocked prompts).
- Treating `parts[0].text` as the answer (it may be a thought).
- Trimming each long-decode hop before joining (words fuse).
- Following MAX_TOKENS's continuation token silently (spends money the limit
  was meant to cap; also needs a higher limit or it 400s).
- Sending `maxOutputTokens` 8,192 to a Gemini 4 model (it can spend it all
  thinking and return no text).
- Comparing batch states against one prefix only.
- `"1200" > 999` with string counters in PHP.
- Assuming an EXPIRED Gemini batch has partial results (it has none).
- Using `supported_actions` (SDK) instead of `supportedGenerationMethods`.
- Copying SDK `config.store` placement into REST (it is top-level).
- Expecting `store: false` to stop the 30-day grounding copy.
- Using `?key=` in URLs that end up in logs or error messages.
- Following the SDK's `v1` default in a raw client that needs `v1beta`.
- Taking `ai.google.dev` URLs from memory - they redirect; fetch the
  `aistudio.google.com/docs/...md?generate-content=true` page instead.

## 17. How to re-verify

```bash
# Field lists and enums, straight from the API (no key needed):
curl -s "https://generativelanguage.googleapis.com/\$discovery/rest?version=v1beta" -o v1beta.json
node -e 'const d=require("./v1beta.json");console.log(d.revision);for(const n of ["GenerateContentRequest","GenerationConfig","ThinkingConfig","Candidate","UsageMetadata","GenerateContentBatch","BatchStats"]){console.log(n,Object.keys(d.schemas[n].properties).join(", "))}'
node -e 'const d=require("./v1beta.json");console.log(d.schemas.Candidate.properties.finishReason.enum.join(" "))'

# Docs as raw Markdown (generateContent flavour):
curl -s "https://aistudio.google.com/llms.txt"
curl -s "https://aistudio.google.com/docs/changelog.md"
curl -s "https://aistudio.google.com/docs/deprecations.md"
curl -s "https://aistudio.google.com/docs/long-decode.md?generate-content=true"
curl -s "https://aistudio.google.com/docs/batch-api.md?generate-content=true"
```

Then run `tests/run.php gemini` and `tests/run.php provider-wire` in the
`cf-php:8.6` and `cf-php:8.1` images. A live smoke test needs a real key:
one `generateContent` on `gemini-4-carbon` with `maxOutputTokens` 40000 would
settle the ambiguity in section 7.

## Sources (all checked 2026-11-30)

- Docs index for agents: https://aistudio.google.com/llms.txt
- Changelog: https://aistudio.google.com/docs/changelog (was ai.google.dev/gemini-api/docs/changelog)
- Deprecations: https://aistudio.google.com/docs/deprecations
- Models overview: https://aistudio.google.com/docs/models
- Model pages: https://aistudio.google.com/docs/models/gemini-4-carbon , .../gemini-4-argon , .../gemini-4-neon , .../gemini-4-hydrogen , .../gemini-3.8-flash , .../gemini-3.6-flash , .../gemini-3.5-flash-lite , .../gemini-3.1-pro-preview , .../gemini-3.1-flash-lite , .../gemini-2.5-pro , .../gemini-2.5-flash-lite
- What's new (generateContent): https://aistudio.google.com/docs/whats-new-gemini-4-carbon?generate-content=true (and -argon, -neon, -hydrogen, whats-new-gemini-3.8, whats-new-gemini-3.6)
- Long decode: https://aistudio.google.com/docs/long-decode?generate-content=true
- Thinking: https://aistudio.google.com/docs/thinking?generate-content=true
- Text generation: https://aistudio.google.com/docs/text-generation?generate-content=true
- Batch API guide: https://aistudio.google.com/docs/batch-api?generate-content=true
- Batch API reference: https://aistudio.google.com/api-reference/batch-api , https://aistudio.google.com/api-reference/batch-api/get-batch
- generateContent reference: https://aistudio.google.com/api-reference/generate-content
- API versions: https://aistudio.google.com/api-reference/api-versions
- Caching: https://aistudio.google.com/docs/caching?generate-content=true
- Google Search grounding: https://aistudio.google.com/docs/google-search?generate-content=true
- URL context: https://aistudio.google.com/docs/url-context?generate-content=true
- Files API: https://aistudio.google.com/docs/files?generate-content=true
- Safety settings: https://aistudio.google.com/docs/safety-settings?generate-content=true
- API keys: https://aistudio.google.com/docs/api-key?generate-content=true
- Logs and datasets: https://aistudio.google.com/docs/logs-datasets
- Data logging and sharing: https://aistudio.google.com/docs/logs-policy
- Zero data retention: https://aistudio.google.com/docs/zdr
- Pricing: https://aistudio.google.com/docs/pricing
- Rate limits: https://aistudio.google.com/docs/rate-limits
- API errors (generateContent): https://aistudio.google.com/docs/api-errors?generate-content=true
- Troubleshooting: https://aistudio.google.com/docs/troubleshooting?generate-content=true
- OpenAI compatibility: https://aistudio.google.com/docs/openai
- Discovery document: https://generativelanguage.googleapis.com/$discovery/rest?version=v1beta (revision 20261126)
- Interactions breaking changes (Api-Revision header): https://ai.google.dev/gemini-api/docs/interactions-breaking-changes-may-2026
- Community, AQ. key 401 reports (not official): https://discuss.ai.google.dev/t/aq-key-returns-401-access-token-type-unsupported-on-generatecontent/179102 , https://discuss.ai.google.dev/t/aq-api-key-returns-401-access-token-type-unsupported-on-gemini-3-6-flash/184806
- Community, batch retention "6 weeks" and missing results (not official): https://discuss.ai.google.dev/t/retention-period-and-storage-region-of-input-output-data-in-gemini-api-batch-mode/112404 , https://discuss.ai.google.dev/t/completed-gemini-image-batch-334-results-inaccessible-503-504-or-http-200-with-only-name-and-done/189658
