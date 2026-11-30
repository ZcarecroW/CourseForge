# Batch API and Files API (checked 2026-11-30)

Sources: https://developers.openai.com/api/docs/guides/batch ,
https://developers.openai.com/api/reference/resources/batches ,
https://developers.openai.com/api/reference/resources/batches/methods/create ,
https://developers.openai.com/api/reference/resources/files ,
https://developers.openai.com/api/docs/guides/rate-limits ,
https://developers.openai.com/api/docs/guides/data-residency . All checked
2026-11-30.

## The flow

1. Build a `.jsonl` file, one request per line.
2. `POST /v1/files` (multipart) with `purpose=batch` -> `file-...` id.
3. `POST /v1/batches` with that id, the endpoint and `completion_window`.
4. Poll `GET /v1/batches/{id}` until a terminal status.
5. Download `GET /v1/files/{output_file_id}/content` and
   `GET /v1/files/{error_file_id}/content`.
6. Optionally `DELETE /v1/files/{id}` for the input (and results).

Cost: 50% of the synchronous price ("50% cost discount compared to
synchronous APIs"), including the cached-input and cache-write rates. Batch
jobs do not consume the normal per-model RPM/TPM limits.

## 1. Input file

```jsonl
{"custom_id": "cf-page-101", "method": "POST", "url": "/v1/chat/completions", "body": {"model": "gpt-6.2-sol", "messages": [{"role": "system", "content": "..."}, {"role": "user", "content": "..."}], "max_completion_tokens": 16000}}
{"custom_id": "cf-page-102", "method": "POST", "url": "/v1/chat/completions", "body": {"model": "gpt-6.2-sol", "messages": [...], "max_completion_tokens": 16000}}
```

Rules:
- `custom_id` unique per file - results come back in arbitrary order and
  this is the only key.
- `body` = exactly the body of the underlying endpoint.
- **One model per input file.**
- `url` must match the batch's `endpoint`.
- `stream: true` is rejected.
- Moderation lines must include `input`.
- Limits: 50,000 requests, 200 MB; embeddings batches 50,000 inputs total.
- A single malformed line fails the whole file at validation (status
  `failed`, nothing runs).

## 2. Upload (`POST /v1/files`, multipart/form-data)

Fields:
- `file` - the file contents with a filename.
- `purpose` - `assistants`, `batch`, `fine-tune`, `vision`, `user_data`,
  `evals`.
- `expires_after` (optional) - `anchor` = `created_at` (only value),
  `seconds` 3600..2592000. Multipart encoding:
  `expires_after[anchor]=created_at`, `expires_after[seconds]=86400`
  (bracket form is how the SDKs send nested multipart fields - exact
  server-side parsing **UNVERIFIED** from the raw reference).

Defaults and limits: files with `purpose=batch` **expire after 30 days**;
other files persist until deleted. Each file <= 512 MB (batch input <=
200 MB, `.jsonl`). Project storage up to 2.5 TB, no organisation-wide
limit. Uploads limited to 1,000 requests/minute per user.

File object: `id`, `object: "file"`, `bytes`, `created_at`, `expires_at`,
`filename`, `purpose` (results come back as `batch_output`), `status`
(`uploaded`|`processed`|`error`, deprecated), `status_details` (deprecated).

`DELETE /v1/files/{id}` -> `{"id", "object": "file", "deleted": true}`.
`GET /v1/files/{id}/content` -> the raw bytes.

## 3. Create (`POST /v1/batches`, JSON)

```json
{
  "input_file_id": "file-abc123",
  "endpoint": "/v1/chat/completions",
  "completion_window": "24h",
  "metadata": {"run": "42"},
  "output_expires_after": {"anchor": "created_at", "seconds": 604800}
}
```

- `endpoint`: `/v1/responses`, `/v1/chat/completions`, `/v1/embeddings`,
  `/v1/completions`, `/v1/moderations`, `/v1/images/generations`,
  `/v1/images/edits`.
- `completion_window`: `"24h"` is the only accepted value. (The 2h/8h
  windows of November 2026 are a Responses *background mode* feature, not
  Batch; they share the Batch/Background queued-token limit.)
- `metadata`: up to 16 pairs, keys <= 64 chars, values <= 512 chars.
- `output_expires_after`: anchor is the *result file's* creation time;
  1 hour to 30 days. Without it, output and error files expire 30 days
  after creation.
- Creation limit: 2,000 batches per hour.

## 4. The Batch object

```json
{
  "id": "batch_abc123",
  "object": "batch",
  "endpoint": "/v1/chat/completions",
  "model": "gpt-6.2-sol",
  "errors": null,
  "input_file_id": "file-abc123",
  "completion_window": "24h",
  "status": "in_progress",
  "output_file_id": null,
  "error_file_id": null,
  "created_at": 1764460800,
  "in_progress_at": 1764460830,
  "expires_at": 1764547200,
  "finalizing_at": null,
  "completed_at": null,
  "failed_at": null,
  "expired_at": null,
  "cancelling_at": null,
  "cancelled_at": null,
  "request_counts": {"total": 500, "completed": 120, "failed": 2},
  "usage": {"input_tokens": 0, "input_tokens_details": {"cached_tokens": 0},
            "output_tokens": 0, "output_tokens_details": {"reasoning_tokens": 0}, "total_tokens": 0},
  "metadata": {"run": "42"}
}
```

(Timestamps illustrative.) `usage` is populated only for batches created
after 2025-09-07. `model` is optional.

Statuses:

| status | meaning |
| --- | --- |
| `validating` | input file being validated |
| `failed` | input failed validation; reasons in `errors.data[]` (`code`, `line`, `message`, `param`); no result files |
| `in_progress` | running |
| `finalizing` | done, result files being written |
| `completed` | result files ready |
| `expired` | window ran out; unfinished requests cancelled; finished ones are in the output file and billed |
| `cancelling` | up to 10 minutes |
| `cancelled` | partial results, if any, in the output file |

`GET /v1/batches?limit=1..100&after=<id>` lists (`data`, `has_more`,
`first_id`, `last_id`). `POST /v1/batches/{id}/cancel` cancels.

## 5. Result files

Successes in `output_file_id`, failures in `error_file_id` (null when
nothing failed). Both JSONL, order unrelated to input.

```jsonl
{"id": "batch_req_1", "custom_id": "cf-page-101", "response": {"status_code": 200, "request_id": "req_1", "body": {"id": "chatcmpl-...", "choices": [{"finish_reason": "stop", "message": {"content": "..."}}], "usage": {...}}}, "error": null}
{"id": "batch_req_2", "custom_id": "cf-page-102", "response": {"status_code": 400, "request_id": "req_2", "body": {"error": {"message": "...", "type": "invalid_request_error", "param": "temperature", "code": "unsupported_value"}}}, "error": null}
{"id": "batch_req_3", "custom_id": "cf-page-103", "response": null, "error": {"code": "batch_expired", "message": "This request could not be executed before the completion window expired."}}
```

Three different failure shapes: top-level `error` (never ran -
`batch_expired` is the common one), a non-2xx `response.status_code` with
the API error in `response.body.error` (the download itself was a 200),
and a 200 body that still is not a usable answer (`finish_reason: length`
or `content_filter` with partial text; on `/v1/responses` lines,
`status: incomplete`). The second line above is an illustrative shape, not
copied from the docs.

## 6. Limits that bite

- Batch/Background queued-input-token limit per model (counted at
  submission, released when the batch completes); per-model values are on
  each model page, e.g. gpt-6-luna Build 20,000,000 / Launch
  1,000,000,000 / Grow 15,000,000,000 tokens.
- "The Batch API currently has no output-token limit."
- Data residency: `/v1/batches` and `/v1/files` work on all regional hosts
  (storage); regional *processing* for batches only in the US and EU, for
  the models listed in the data-residency guide (GPT-6.x, 5.6, dated
  snapshots of 5.x/4.x).

## 7. What Batch is not documented to support

- **Tools / web search**: neither the guide nor the reference says.
  Developer reports (community.openai.com, July and October 2025) show
  `web_search_unsupported` / "Web search is not supported in the Batch
  API" on every `/v1/responses` line that asked for `web_search`. Nothing
  official contradicts that as of 2026-11-30.
- Models: "Most models support the Batch API" - check each model page's
  Endpoints table. Not supported (2026-11-30): `chat-latest`,
  `gpt-5.2-pro`, `gpt-5.4-pro`, `gpt-5.3-codex`, `gpt-5.6-cyber`,
  `gpt-6-cyber`. Responses-only models that do batch (`gpt-5-pro`,
  `gpt-5.5-pro`, `o3-pro`) can only be queued with `/v1/responses` lines.

## 8. CourseForge's driver (src/Ai/Batch/Driver/OpenAiFileBatch.php)

- One run = one remote batch; `JsonlChunker` refuses a run that would need
  more than one file (byte ceiling = min(preset MB, memory_limit / 5),
  because five copies of the JSONL exist during the multipart upload).
- Lines are built by `OpenAiCompatibleProvider::batchBody()` = the same
  `payload()` the live path uses (Chat Completions shape, reasoning rules,
  cache fields, no tools). `url` and the create body's `endpoint` both come
  from `PresetSpec::batchEndpoint` (`/v1/chat/completions` for OpenAI).
- Upload: `Http::multipart` with `purpose` from the preset (`batch`), an
  extra `file_name` field (Together needs it; OpenAI ignores it - not
  separately verified), content type `application/jsonl`.
- `completion_window` sent only when the preset says so (`24h` for OpenAI).
  `output_expires_after` is never sent, so results live 30 days;
  `retentionDeadline()` = batch `created_at` + 30 days (conservative).
- Poll maps statuses to `BatchStatus` (validating -> PENDING, finalizing ->
  FINALIZING, completed -> DONE, expired, cancelled/cancelling, failed,
  anything else -> RUNNING) and surfaces the first three
  `errors.data[]` messages with line numbers.
- Fetch streams both files through `batchStream()` (cURL write callback
  into `php://temp/maxmemory:8MB`, only whole lines); a 404 on the error
  file means "nothing failed", a 404 on the output file is an error that
  leaves the run open.
- Cancel swallows 400/404/409 (already finished / unknown).
- Release deletes only the input file.
