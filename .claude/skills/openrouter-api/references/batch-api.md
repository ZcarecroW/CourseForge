# OpenRouter Batch API (checked 2026-11-30)

Sources: https://openrouter.ai/docs/guides/features/batch-api.md,
https://openrouter.ai/docs/batch-quickstart.md,
https://openrouter.ai/docs/api/api-reference/batch/create-a-batch.md (OpenAPI),
https://openrouter.ai/docs/changelog.md. All read 2026-11-30.

## History in one paragraph

The queue began as an undocumented beta under `https://openrouter.ai/api/beta/batches`
(that is what CourseForge 5.0-5.4 called). On **2026-09-25** the OpenAPI
changelog lists four *new endpoints* - `GET /batches`, `POST /batches`,
`GET /batches/{id}`, `DELETE /batches/{id}` - relative to `https://openrouter.ai/api/v1`.
On **2026-11-24** `GET /batches/{id}/results` was added. Later entries keep
adding union variants to the result schemas (e.g. tool-search output items on
2026-11-29), which is why the result reader must ignore what it does not know.
No current documentation page mentions `/api/beta`; unauthenticated it still
answers the same 401 JSON as `/api/v1/batches`, and whether it still works with
a key is UNVERIFIED.

## Endpoints

| Method and path (base `https://openrouter.ai/api/v1`) | Purpose |
| --- | --- |
| `POST /batches` | Create. `202` + batch object (`status: "validating"`). |
| `GET /batches/{id}` | Status, counts, usage; `results` inline once ended. |
| `GET /batches/{id}/results?limit=&cursor=` | Paged normalised result rows (finished batches). |
| `GET /batches?limit=&after=&status=&created_after=&created_before=` | List, newest first, metadata only (`results` always null). |
| `DELETE /batches/{id}` | Delete a finished batch and its stored requests/results. |

There is **no cancel endpoint** ("There is no cancel endpoint yet").

## Create body

Field order matters: the body is stream-parsed. Put `endpoint`, `model`,
`provider`, `completion_window` and `callback_url` **before** `requests`; if
`requests` comes first the submit returns **400**. (OpenAPI: "`requests` must
be the last field in the request body.")

| Field | Required | Notes |
| --- | --- | --- |
| `endpoint` | yes | `/v1/chat/completions`, `/v1/responses`, `/v1/messages`, `/v1/embeddings` (the spec also lists `/v1/audio/speech`). One per batch. |
| `model` | yes | The **plain** slug (e.g. `anthropic/claude-haiku-5.5`); the API resolves the `:batch` catalogue entry. A model with no batch variant → 400. A body's own `model`, if set, must match. |
| `requests` | yes unless `input` | Non-empty array of `{custom_id, body}`; `custom_id` unique within the batch; `body` is the sync request body for `endpoint`. |
| `input` | no | `{"uri": "gs://..."}` or `{"uri": "bq://..."}` - Vertex BYOK only, allowlisted accounts ("not enabled for any account yet"). |
| `callback_url` | no | Public HTTPS URL for a webhook; private/unresolvable host → 400. |
| `provider` | no | Only `only` and `allow_fallbacks`; `order`, `sort` and every other preference are rejected. A `provider` inside a request body does **not** pin the batch. |
| `completion_window` | no | `"24h"`, the default and only accepted value. |

Output limit used for the cost estimate: `max_completion_tokens` (or the older
`max_tokens`) on Chat Completions, `max_output_tokens` on Responses,
`max_tokens` on Messages; 1,024 tokens per request if omitted.

Chat Completions batch example (what CourseForge sends, minus the real prompts):

```json
{
  "endpoint": "/v1/chat/completions",
  "model": "anthropic/claude-sonnet-5.5",
  "requests": [
    {
      "custom_id": "cf-page-412",
      "body": {
        "messages": [
          {"role": "system", "content": [
            {"type": "text", "text": "<course map>", "cache_control": {"type": "ephemeral", "ttl": "1h"}},
            {"type": "text", "text": "<chapter>", "cache_control": {"type": "ephemeral", "ttl": "1h"}},
            {"type": "text", "text": "<page rules>", "cache_control": {"type": "ephemeral", "ttl": "1h"}}
          ]},
          {"role": "user", "content": "Write page 3.2 ..."}
        ],
        "temperature": 0.7,
        "max_completion_tokens": 16000,
        "prompt_cache_key": "cf-..."
      }
    }
  ]
}
```

Pinning example (from the quickstart):

```json
{
  "endpoint": "/v1/chat/completions",
  "model": "google/gemini-3.8-flash",
  "provider": {"only": ["google-vertex"], "allow_fallbacks": false},
  "requests": [{"custom_id": "ticket-1", "body": {"messages": [{"role": "user", "content": "..."}]}}]
}
```

## What a batch refuses (fails at submit with 4xx, or moves the batch to `failed`)

| Not supported | Instead |
| --- | --- |
| OpenRouter web search: `:online`, the `web` plugin, `web_search_options` | The provider's own search tool (OpenAI `web_search` on `/v1/responses`, Anthropic `web_search_20250305` on `/v1/messages`); Google Vertex rejects web search tools. A web search tool with an `engine` other than `auto`/`native` is refused. |
| `:online` model variant | 422 at submit. |
| Image or audio output (`modalities`, `audio`, `image_config`) | Sync API. |
| Base64 images (allowlist only), inline file bytes, provider file ids, audio input, video other than YouTube | Public URLs; sync API. |
| `stream: true`, `speed`, `deferred_tools`, Anthropic beta features | Remove. |
| Zero Data Retention | Sync API (batch keeps data 30 days). |
| `provider.order`, `provider.sort` | `provider.only`. |
| Regional data residency (`eu.`/`us.` hosts) | Global `openrouter.ai`; batch runs on US infrastructure. |
| A request with no input, or an output cap below 1 | Fix it. |

Unknown parameters are dropped before reaching the provider, as on the sync API.

## The batch object

```json
{
  "id": "batch-1794949632-xDGJGOegxjgSVABzTiky",
  "object": "batch",
  "endpoint": "/v1/chat/completions",
  "model": "anthropic/claude-haiku-5.5-20261007",
  "completion_window": "24h",
  "status": "validating",
  "created_at": 1794949632,
  "finalized_at": null,
  "provider": "Anthropic",
  "expires_at": 1795036032,
  "request_counts": {"total": 1, "completed": 0, "failed": 0},
  "usage": null,
  "results": null,
  "error": null
}
```

- Ids: the doc examples use both `batch_123` and `batch-<unix>-<random>`; treat as opaque and URL-encode.
- `model` in responses is the resolved, dated slug.
- `provider`: the provider OpenRouter assigned (cheapest batch provider your settings allow; BYOK keys first). It can change while the batch has not started (capacity move), and so can `expires_at`.
- `expires_at`: when the assigned provider stops working on unfinished requests, counted from `created_at`: most providers 24 h, Google AI Studio 48 h, Google Vertex up to 96 h. `null` = the provider documents no hard expiry.
- `usage` (once finished): `prompt_tokens`, `completion_tokens`, `total_tokens`, `cost`, `is_byok`, `cost_details.upstream_inference_cost` (BYOK), cache and reasoning details, `server_tool_use`.
- `error`: `{message}` - set when the batch failed (validation, provider rejection).
- `output`: only for `input`-file Vertex batches.

## Statuses

`validating → in_progress → finalizing → completed`; plus `failed` (a check
failed or the provider rejected it), `expired` (provider did not finish
before `expires_at`), `cancelling`/`cancelled` (the **provider** cancelled it).
`completed` can still contain failed requests: check `request_counts.failed`.
Counts are an estimate while running (may lag, may drop back to 0) and final
once ended. If an ended batch has fewer reported requests than were accepted,
`total` is the accepted number and the missing ones count as `failed`.

Polling: once a minute is enough; back off on 429. The docs suggest a webhook
plus a slow poll as backup.

## Results

Inline, on `GET /batches/{id}` once ended:

```json
{
  "id": "batch_123", "object": "batch", "status": "completed", "provider": "Anthropic",
  "request_counts": {"total": 2, "completed": 1, "failed": 1},
  "usage": {"prompt_tokens": 40, "completion_tokens": 12, "total_tokens": 52, "cost": 0.000005, "is_byok": false},
  "results": [
    {"id": "batch_req_1", "custom_id": "review-1",
     "response": {"status_code": 200, "request_id": "request_1",
                  "body": {"id": "gen-batch-...", "object": "chat.completion", "choices": [...], "usage": {...}}},
     "error": null},
    {"id": "batch_req_2", "custom_id": "review-2", "response": null,
     "error": {"type": "invalid_request_error", "message": "max_tokens is greater than the model limit",
               "param": "max_tokens", "error_type": "invalid_request"}}
  ],
  "error": null
}
```

- Each row has **either** `response` **or** `error`. `response.body` is exactly the sync response (so a 200 body can still carry an in-body error or a `length` finish - read it with the same failure check as live).
- Order is **not** preserved; match on `custom_id`.
- A failed batch: `results: null`, `error: {message: "Batch request 'review-2' contains unsupported 'input_audio' content."}`.

Paged, on `GET /batches/{id}/results`:

| Query | Default | Notes |
| --- | --- | --- |
| `limit` | 500 | 1-1000 rows. |
| `cursor` | none | Opaque `next_cursor` from the previous page; bound to the batch; stable across retries for 30 days. |

```json
{"object": "list", "data": [ {"id": "batch_req_1", "custom_id": "review-1", "response": {...}, "error": null} ],
 "has_more": true, "next_cursor": "djE6YmF0Y2hfYWJjMTIzOjUxMg"}
```

- Pages stop before 4 MiB of row bytes even if fewer than `limit` rows - keep paging while `has_more` and `next_cursor` is non-null.
- Right after a 202, a short bounded retry on 404 is allowed (job row not visible yet).
- 409 = still running/finalizing/settling; a failed/expired/cancelled batch with no output answers `200` with `data: []` - then read `GET /batches/{id}` for `status` and `error`.
- 400 = bad `limit`/`cursor`, cursor from another batch, `/v1/audio/speech` batch or legacy Vertex batch; 402 = results withheld (payment gating); 410 = artifact expired; 413 = one row over 4 MiB (read it inline instead); 429 = back off and retry the same cursor.
- The docs recommend polling the first `/results` page instead of `GET /batches/{id}` for large batches, so the inline array is never downloaded.

## List

`GET /batches?status=validating&status=in_progress&limit=100` →
`{object: "list", data: [...metadata...], first_id, last_id, has_more}`.
`limit` 1-100 (default 20); page with `after=<last_id>` only (no offset, no
`before`); `status` repeatable but `finalizing`/`cancelling` not accepted;
`created_after`/`created_before` take Unix seconds or ISO 8601 with offset.
Every key in a workspace sees the workspace's batches (except keys of members
restricted to their own activity, or of people who left).

## Delete

`DELETE /batches/{id}` - only in a terminal status (`completed`, `failed`,
`expired`, `cancelled`); a running batch → **409**; a finished BYOK batch
whose provider key is disabled → 409.

```json
{"id": "batch_123", "object": "batch",
 "deletion": {"openrouter": "deleted", "upstream": {"provider": "Anthropic", "status": "deleted"}}}
```

`upstream.status`: `deleted` (Anthropic, Fireworks, Google AI Studio, Vertex,
Mistral), `unsupported`, `not_applicable` (never reached a provider);
`upstream` omitted when no provider was assigned. Provider-side files are
deleted regardless. A 5xx means cleanup stopped part-way: repeat the call. A
later GET returns 404. Deleting does not refund; billing and audit records
stay. The changelog lists a 503 response for DELETE as well.

## Webhooks

`callback_url` on the batch, or a workspace "Default batch webhook URL".
One `POST` per final status: `batch.completed`, `batch.failed`,
`batch.expired`, `batch.cancelled`; body
`{"id": "evt_...", "object": "event", "type": "batch.completed", "created_at": ..., "data": {"id": "batch_123"}}`.
Headers: `X-OpenRouter-Signature: t=<unix>,v1=<hex HMAC-SHA256>` (only with a
workspace signing secret) and `X-OpenRouter-Idempotency-Key: <batch id>-<status>`.
Verify against the raw body; the GET can lag the webhook by seconds; return
non-2xx to get a retry. CourseForge does not use webhooks (self-hosted
installs are often not publicly reachable); it polls from cron.

## Pricing, credits, limits

- Typically 50% of the sync per-token price; the `:batch` catalogue entry is the truth (on 2026-11-30, 73 of 93 twins with a live sibling were exactly 0.5; the rest ranged from 0.145 to 1.02 of the live completion price). Web search calls bill at standard rates; caching rates vary by model. `usage.cost` on a completed batch is what was charged.
- Submit estimates the cost against your balance → **402** if it does not fit (BYOK and invoiced accounts skip the check). With BYOK the provider bills inference and OpenRouter charges the BYOK fee.
- Limits follow the upstream providers, differ per account and are not published as numbers; the error message states the current value:

| Limit | Status |
| --- | --- |
| Requests per batch | 413 |
| Request body size (200 MB) | 413 |
| Batches in progress per account | 429 |
| Requests in progress per account | 429 |
| Requests submitted per minute per account | 429 |

## Caching inside a batch

`cache_control` works on Anthropic batch endpoints as on sync, but lines run
concurrently and in any order, so a cache written by one line is not
guaranteed visible to the others. Use `"ttl": "1h"` on a shared prefix and
reuse it across successive batches (or warm it with one sync request). The
batch does not group generations by `session_id`.

## Errors at submit (from the quickstart table and the OpenAPI responses)

| Status | Cause |
| --- | --- |
| 400 | Bad input; `requests` before other fields; private `callback_url`; model with no batch variant; `input` without a Vertex BYOK endpoint; invalid key characters (BYOK) |
| 401 | Missing/invalid key |
| 402 | Estimated cost exceeds balance |
| 403 | Endpoint blocked by account policy; `input` not enabled |
| 404 | No provider in `provider.only` / allowlist / guardrails serves the model in batch mode, or only BYOK endpoints and no eligible key |
| 413 | Over the per-batch request cap or 200 MB |
| 422 | `:online` variant, or a feature batch rejects at submit |
| 429 | Too many submits, or too many batches/requests in progress |
| 500 / 502 | Ingress or upstream batch service failure |

After a 202, image screening can still fail the batch with
"This request contains prohibited content." (terminal - do not retry the
same content).

## CourseForge mapping (OpenRouterInlineBatch)

| API fact | Code |
| --- | --- |
| Key order | `body()` literal; `tests/openrouter-body.test.php` asserts on the encoded JSON |
| Plain slug, body model must match | `OpenRouterProvider::submitBatch()` sends `plainSlug()`, one model per run; `encode()` removes `model` from each body |
| No batch variant → 400 | `OpenRouterProvider::assertQueueModel()` refuses first, from the catalogue |
| 413 / `payload_too_large` | `create()` halves a chunk once |
| Unknown status words | `state()` maps them to running |
| `expires_at` | Handle deadline = max(created + 96 h, reported); latest reported value in `ref.expires_at` |
| Results inline | `poll()` keeps a single finished batch object for `fetch()` |
| `results: null` on a finished batch with answers | `fetch()` pages `/results` |
| Row `error.error_type` | `itemStatus()` and `OpenRouterProvider::failureText()` |
| 402 / 409 / 410 / 429 | `assertQueue()` messages |
| Delete after collecting | `release()`; 404 = done |
| No cancel | `OpenRouterProvider::canCancel()` false |
| No web search in a batch | `OpenRouterProvider::batchBody()` strips `plugins`/`web_search_options` |
| 1 h cache in a batch | `OpenRouterProvider::batchBody()` adds `ttl: "1h"` to Claude markers |
