# Errors, rate limits and retries (checked 2026-11-30)

Sources: https://developers.openai.com/api/docs/guides/error-codes ,
https://developers.openai.com/api/docs/guides/rate-limits ,
https://developers.openai.com/api/docs/changelog (2026-07-22 spend limits,
2026-09-02 slow_down / server_is_overloaded, 2026-10-06 usage tiers). All
checked 2026-11-30.

## Error body

```json
{"error": {"message": "Unsupported parameter: 'temperature' ...", "type": "invalid_request_error", "param": "temperature", "code": "unsupported_parameter"}}
```

(The message/code text above is illustrative; the shape - `message`,
`type`, `param`, `code` - is the documented one.) For billing errors read
`error.code`; `error.type` can still be `insufficient_quota`.

## HTTP status table (error-codes guide)

| Status | Code / cause | What to do |
| --- | --- | --- |
| 400 | Invalid request; also "Invalid `service_tier` argument" when the tier is not allowed for the project | Fix the request; the message names the parameter |
| 401 | Invalid authentication / incorrect API key / not a member of an organisation / **IP not authorized** (project or org IP allowlist) | Check key, org, allowlist |
| 403 | Country, region or territory not supported; also missing trusted access (Daybreak cyber programmes) | Not retryable |
| 429 | Rate limit reached for requests (`rate_limit_exceeded`) | Retry after `Retry-After`, else backoff |
| 429 | `slow_down` (`type: rate_limit_error`) - traffic ramped up too fast, can happen under your RPM/TPM | Retry after `Retry-After`; ramp gradually (above 1M TPM, at most +50% per 15 minutes) |
| 429 | `credit_balance_exhausted` | Human: add credits. Do not retry |
| 429 | `organization_spend_limit_exceeded`, `project_spend_limit_exceeded` (hard monthly caps since 2026-07-22) | Human: raise the limit. Do not retry |
| 429 | `organization_usage_limit_exceeded` | Human: request a higher approved limit |
| 500 | Server error | Retry after a short wait |
| 503 | `server_is_overloaded` (`type: service_unavailable_error`) | Retry after `Retry-After`, increasing delay |

Since 2026-09-02: rapid traffic increases return 429 `slow_down` (they used
to be 503 `slow_down` on some endpoints); overload is 503
`server_is_overloaded`. Handle both statuses and inspect `error.code`.

Streaming: these HTTP errors arrive before the stream starts; an error
after streaming begins arrives as a stream event - do not blindly replay a
request whose output you already consumed.

## Retry policy

- Honour `Retry-After` (seconds) when present: "wait at least as long as
  it specifies". Otherwise exponential backoff with jitter and a retry
  limit.
- Retry: 429 `rate_limit_exceeded` / `slow_down`, 500, 503.
- Never retry: 400 (except to drop a parameter the message names), 401,
  403, spend/credit/usage-limit 429s.

## Rate-limit headers

| Header | Example |
| --- | --- |
| `Retry-After` | `56` (seconds, when present) |
| `x-ratelimit-limit-requests` | `60` |
| `x-ratelimit-limit-tokens` | `150000` |
| `x-ratelimit-remaining-requests` | `59` |
| `x-ratelimit-remaining-tokens` | `149984` |
| `x-ratelimit-reset-requests` | `1s` |
| `x-ratelimit-reset-tokens` | `6m0s` |
| `x-ratelimit-limit-project-tokens` | `60000` |
| `x-ratelimit-remaining-project-tokens` | `57000` |

## Limits model

- Metrics: RPM, RPD, TPM, TPD, IPM. Limits are per organisation and per
  project, per model; some families share a limit; long-context requests
  have their own limit on some models.
- **Batch/Background queued-token limit**: total input tokens queued per
  model for Batch jobs and 2h/8h background requests, counted at
  submission.
- Usage tiers (since 2026-10-06, three paid tiers):

| Tier | Qualification | Monthly usage limit |
| --- | --- | --- |
| Free | allowed geography | $100 |
| Build | $5 credit purchases | $500 |
| Launch | $100 | $5,000 |
| Grow | $500 | $200,000 |

- Example per-model limits (gpt-6.2-astra Standard): Build 5,000 RPM /
  1M TPM; Launch 10,000 / 4M; Grow 15,000 / 40M. gpt-6-luna: Build 5,000 /
  2M (batch queue 20M); Launch 10,000 / 10M (1B); Grow 30,000 / 180M (15B).
- A model missing from your key's `/v1/models` is an access problem, not a
  rate limit: compare organisation, project and key (`OpenAI-Organization`,
  `OpenAI-Project` headers).

## How CourseForge handles failures

- `HttpProvider::assertOk()` turns every non-2xx into one readable error:
  401/403 "check the API key", 429 "rate limited", 3xx "the endpoint
  redirected" (redirects are never followed with a key), anything else
  with the API's message.
- `OpenAiCompatibleProvider::retryWithoutRejectedParams()` (Chat
  Completions) and `OpenAiProvider::retryResponse()` (Responses) retry a
  400 once without the parameter it names (temperature, top_p, penalties,
  max_tool_calls, prompt-cache fields; `max_tokens` -> `max_completion_tokens`).
- Responses: a 400 that blames `web_search`/tools falls back to writing the
  page without search.
- `Retry-After` is not read. The run drivers (`src/Ai/Run/LiveDriver.php`,
  `BatchDriver.php`) record a failed page and try it again later, up to its
  attempt limit.
- A 200 that is not a page (`finish_reason` length/content_filter/error,
  `status: incomplete`, refusal, empty text) is raised, never stored:
  `batchFailure()` / `readCompletion()` / `readResponse()`.
