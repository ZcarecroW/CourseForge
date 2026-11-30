---
name: openai-compatible-gateways
description: The OpenAI-compatible gateways CourseForge drives through one adapter and a table, as their own documentation described them on 2026-11-30 - Groq, DeepInfra, Moonshot/Kimi, Cerebras, Nebius Token Factory, DeepSeek, Together AI, Fireworks AI, xAI/SpaceXSI, Mistral, Z.ai (GLM), and the local or self-hosted Ollama, LM Studio, vLLM, llama.cpp server and LiteLLM proxy, plus the custom escape hatch - with each one's base URL, auth, model-list quirks, parameters it rejects instead of ignoring, output-cap field (max_tokens vs max_completion_tokens), batch queue (OpenAI-shaped or not, upload path, purpose, window, limits, discount), caching, search and reasoning notes, and documentation links; what changed in 2026 (Fireworks batch paused, Together's batch envelope, DeepSeek's base without /v1, Kimi's fixed temperature, xAI's native batch, Mistral's /openai/v1 preview, DeepInfra and Kimi batch confirmed, Nebius batch docs removed); and exactly how Presets.php, PresetSpec.php, OpenAiCompatibleProvider.php, Probe.php and OpenAiFileBatch.php model and run them, how the capability probe decides, and how to add or fix a preset. Load it before touching src/Ai/Provider/Presets.php, src/Ai/Provider/PresetSpec.php, src/Ai/Provider/OpenAiCompatibleProvider.php, src/Ai/Provider/Probe.php, src/Ai/Batch/Driver/OpenAiFileBatch.php (preset side), the presets section of docs/pages/providers.md or tools/docs-data.php, and whenever a task mentions a gateway or preset by name, preset_key, oai-compat, base_url, "OpenAI-compatible", batch probe, files_upload_path, file_purpose, batch_endpoint, strip, max_tokens_field, local models, Ollama num_ctx or LiteLLM. Training data before late 2026 is wrong about several of these; re-verify with the URLs in references/presets.md.
---

# OpenAI-compatible gateways (state of 2026-11-30)

Every row in `src/Ai/Provider/Presets.php` was re-read against its gateway's
own documentation on **2026-11-30** (mostly the `llms.txt` index and the
`.md` page versions), and every hosted base URL was probed without a key.
Anything not confirmed that day is marked **UNVERIFIED**. The row-by-row
evidence, with every URL, is in `references/presets.md`.

| File | What is in it |
| --- | --- |
| `references/presets.md` | One section per preset: base URL, auth, model list, rejected parameters, batch shape and limits, caching/search/reasoning notes, deprecations, docs links; the gateways seen but not in the table; the full source list |

## The idea

"OpenAI-compatible" is a claim about the **chat body** and only about the
chat body. Around it everything differs, and the differences are
configuration: where the API hangs (Groq `/openai/v1`, DeepInfra
`/v1/openai`, Z.ai `/api/paas/v4`, DeepSeek no version segment), which
parameters 400 instead of being ignored (Groq `logprobs`, Kimi any
non-default `temperature`), what the output cap is called, whether a key is
needed, and whether there is a batch queue in OpenAI's exact shape. So it is
**one class and a table**: `OpenAiCompatibleProvider` driven by a
`PresetSpec` built from a `Presets::all()` row. `OpenAiProvider` (OpenAI
itself) and `OpenRouterProvider` extend the same class with their own
specs, which keeps the preset lane exercised by the most-used providers.

## What changed in 2026 (stale-training-data traps)

| Gateway | Old belief | 2026-11-30 |
| --- | --- | --- |
| Fireworks | batch might work | **Batch is paused**: new jobs refused, dataset uploads 501. Never OpenAI-shaped anyway. `batch: false`. |
| Together | OpenAI-shaped queue at `/files/upload` + `batch-api` | Its compatibility table says OpenAI-shape `batches.*` "Not supported"; the native create answers **`{job: {...}, warning}`** and UPPERCASE statuses. The file driver reads `id` at the top level → would orphan a paid batch. `batch: false` until `OpenAiFileBatch` unwraps `job`. |
| DeepSeek | base `https://api.deepseek.com/v1`, queue unknown | Documented base is **`https://api.deepseek.com`** (`/v1` still answers). No batch API documented; every path 401s without a key, so probing proves nothing. `batch: false`. Off-peak hours changed (2026-08-16). |
| Moonshot / Kimi | queue unknown; temperature fine | OpenAI-shaped batch (window 12h-7d, 100 MB, 40% off) → `batch: true`. Every current model **fixes** `temperature`, `top_p`, `n`, penalties and errors on other values → stripped. `max_tokens` deprecated. |
| DeepInfra | queue unknown | Documented OpenAI-compatible batch (24h, 50k lines, 200 MB, **20%** off) → `batch: true`. `/models` answers without a key. |
| xAI | "xAI (Grok)", queue unknown | Docs branded **SpaceXSI (xAI)**; hosts unchanged. Native batch (created with a `name`, inline requests, paged results) → `batch: false`. `max_tokens` deprecated. |
| Mistral | sync only | Still: native `/v1/batch/jobs` is not OpenAI-shaped. New OpenAI-compatible **preview** at `https://api.mistral.ai/openai/v1` serves chat only (no `/models`) - not the preset base. |
| Cerebras | queue unknown | OpenAI-shaped batch exists as a **private preview** (per account) → stays `probe`. Without a key: 403, not 401. |
| Nebius | AI Studio | Token Factory (`api.tokenfactory.nebius.com`); batch pages **removed** from the docs in Nov 2026 though the routes still answer → stays `probe`. |
| Groq | Llama models gone | Llama 3.x left free/developer tiers 2026-08-16 (enterprise keeps them). `max_tokens` deprecated; `logit_bias` also 400s. |
| vLLM | docs at `/serving/openai_compatible_server/` | That URL redirects to `/serving/online_serving/`. Still no `/v1/batches` or `/v1/files`. |
| Ollama | default context 2048 | Default depends on VRAM (4k/32k/256k); the OpenAI API still cannot set `num_ctx`. |
| Z.ai | `/models` maybe | Not documented; host 401s on every path. Row stays unverified; free-text model entry. Separate Coding Plan base and keys. |

## The PresetSpec fields (what each one does at runtime)

| Row key | Default | Used by | Meaning |
| --- | --- | --- | --- |
| `label` | key | UI, errors | Display name. |
| `base_url` | `''` | `normaliseBaseUrl()` | Used when the account has no base URL of its own; `withBaseUrl()` keeps the quirks when a local server lives elsewhere. |
| `batch` | `'probe'` | `supportsBatch()`, `Providers::presetBatchNote()`, `group()` | `true` documented + OpenAI-shaped; `false` absent or a shape the file driver cannot run; `'probe'` ask the endpoint with the user's key. Any other value reads as probe. |
| `auth_header` / `auth_prefix` | `Authorization` / `Bearer ` | `authHeaders()` | **No header at all** when the key is empty (local servers reject a bare `Bearer `). |
| `chat_path` | `/chat/completions` | `post()` | |
| `models_path` | `/models` | `fetchModelRows()`, `Probe` | Accepts `{data:[]}`, `{models:[]}` or a bare array; ids from `id`/`model`/`slug`/`name`. |
| `files_path` | `/files` | file driver (download `{files}/{id}/content`, delete `{files}/{id}`), `Probe` | |
| `files_upload_path` | `''` (= files_path) | `uploadPath()` | Where the multipart upload goes (Together: `/files/upload`). |
| `file_purpose` | `batch` | upload, `Probe` | The multipart `purpose` (Together: `batch-api`). |
| `batches_path` | `/batches` | file driver, `Probe`, `queueRouteExists()` | |
| `batch_endpoint` | `/v1/chat/completions` | file driver | The value of the **`endpoint` field** in the create body and of `url` in each JSONL line - not a URL. Groq's real URL has `/openai`, the field must not. |
| `window` | `24h` | create body, `BatchLimits` | Groq recommends `7d`. |
| `sends_window` | `true` | create body | Together publishes no `completion_window` field. |
| `max_batch_requests` / `max_batch_megabytes` | 50000 / 200 | `batchLimits()` | OpenAI's numbers as the default; rows that publish others override (Together 100 MB, Kimi 100 MB). The byte ceiling is then lowered to `memory_limit / 5` (`uploadBytes()`), because the upload is built in memory. |
| `max_tokens_field` | `max_tokens` | `payload()` | `max_completion_tokens` on Groq, Kimi, xAI, Cerebras (and OpenRouter's baked-in spec). |
| `strip` | `[]` | `stripUnsupported()` (last step of `payload()`) | Parameters the gateway **400s on** instead of ignoring. Applied to live bodies and batch lines alike. |
| `local` | false | `supportsBatch()` (never), UI group | Local servers have no queue; no network call to find out. |
| `requires_key` | true | `assertConfigured()`, `supportsBatch()` | False for local servers and LiteLLM. |
| `verified` | false | UI badge, docs site | Base URL and quirks read off live docs (last 2026-11-30). |
| `models_quirk`, `docs`, `hint` | `''` | UI, docs site (`tools/docs-data.php`) | Text only. |

`PresetSpec::group()`: `custom` for the escape hatch, `local` for local rows,
`sync` for `batch: false`, `queue` otherwise. The picker shows rows in table
order (custom first).

## How OpenAiCompatibleProvider runs a request

1. **Spec resolution** (`resolveSpec`): an inline `preset` array on the account wins (how a custom endpoint remembers what was discovered), then a known `preset_key` (with the account's base URL swapped in if it has one), else `PresetSpec::forBaseUrl()` = the `custom` row.
2. **assertConfigured:** base URL present and `http(s)://`; key required only when `requires_key`.
3. **payload():** `model`, `messages` (system parts joined into one string - the shared course context first, which is the order an automatic prefix cache needs), `temperature`, the output cap under `max_tokens_field` when > 0, then `tuneForModel()` (identity here; OpenAI's reasoning-model rules live in `OpenAiProvider`), then `stripUnsupported()` **last**, so a row's blanket rejection wins.
4. **post + one retry:** `retryWithoutRejectedParams()` retries once on a 400 whose message names `temperature`, `top_p`, a penalty, `max_completion_tokens` (swaps the field) or `prompt_cache*` (drops the cache fields and re-joins system parts). Rows with known rejections should strip instead - a batch line has no retry.
5. **Checks:** `assertOk` (unreachable, truncated, 3xx = misconfigured base URL since redirects are never followed with a key, 401/403, 429, other non-2xx), `assertJson`, then `assertBodyOk()` → `batchFailure()`.
6. **batchFailure()** - the 200 that is not a page: a top-level or `choices[0]` `error`; `finish_reason` `error`, `length` (half a page) or `content_filter` → exception, never stored. Shared verbatim with the batch lane.
7. **extractContent():** `choices[0].message.content` as a string, or as parts where only text parts that are not `thinking`/`reasoning`/`thought` are kept.

## Batch: probe, flags and the file lane

`supportsBatch()` order: no base URL or missing required key → false; `local`
or `batch: false` → false (since 2026-11-30 the table's `false` wins over a
stored verdict, because it can mean "a shape the driver cannot run", which
no probe overturns); a stored probe result for this account (`batch_probe`,
keyed by a fingerprint of base URL + key, re-taken after 30 days or when
either changes) → that; `batch: true` → true; otherwise one cheap
`GET {batches}?limit=1` cached per instance.

`Probe::run()` (never on page render; on account save and the re-check
button), free and creating nothing:

1. `GET {models}` must be 2xx, else **unknown**.
2. `GET {batches}?limit=1`: 200 with a `data` list → continue; 400 JSON → ambiguous, continue; 401/403 → **forbidden** (queue exists, key may not use it - e.g. a paid tier); 404/405 → **no**; 200 without `data` → **no** (not OpenAI-shaped); anything else → unknown.
3. `GET {files}?purpose=<file_purpose>&limit=1`: 404/405 → **no_upload_lane** (Gemini's compat layer is the reason this exists); 401/403 → forbidden; unreachable → unknown.
4. `POST {batches}` with `{}`: a 4xx validation error confirms (and may name the window); an ambiguous queue that does not confirm → unknown; else **yes**.

`Probe::VERSION` (4) invalidates older stored verdicts; bump it whenever the
logic changes.

The file lane (`OpenAiFileBatch`, shared with OpenAI): JSONL lines
`{custom_id, method: "POST", url: <batch_endpoint>, body: batchBody()}` →
multipart upload to `uploadPath()` with `purpose` and `file_name` → create
`{input_file_id, endpoint: <batch_endpoint>, completion_window?}` at
`batches_path` → poll (statuses lower-cased) → stream `output_file_id` and
`error_file_id` from `{files}/{id}/content` line by line (`batchStream()`,
spooled through `php://temp`, `CURLOPT_ENCODING` limited to `gzip, deflate`)
→ judge each line with `batchFailure()` → delete the input file. A queue
that differs in any of these steps must be `batch: false` or get driver
support first.

## Gateway quick reference (details and sources in references/presets.md)

| Key | Base URL | Batch | Watch out for |
| --- | --- | --- | --- |
| groq | `https://api.groq.com/openai/v1` | yes, 24h-7d, 50% | `endpoint` field without `/openai`; 400 on logprobs/logit_bias/top_logprobs/n>1; model ids churn |
| deepinfra | `https://api.deepinfra.com/v1/openai` | yes, 24h, 20% | `/models` lists non-chat models too |
| moonshot | `https://api.moonshot.ai/v1` | yes, 12h-7d, 100 MB, 40% | fixed temperature/top_p/n/penalties (stripped); `tool_choice: required` errors on K2.x |
| cerebras | `https://api.cerebras.ai/v1` | probe (private preview) | 403 without key; never send both `max_tokens` and `max_completion_tokens` |
| nebius | `https://api.tokenfactory.nebius.com/v1` | probe | batch docs gone; old `api.studio.nebius.com` still answers |
| deepseek | `https://api.deepseek.com` | no | 401 on every path; thinking mode refuses forced tool_choice |
| together | `https://api.together.ai/v1` | no (native `{job}` envelope) | 401 body is text/plain; upload fields kept for later |
| fireworks | `https://api.fireworks.ai/inference/v1` | no (paused) | model ids contain slashes; `max_tokens` silently lowered |
| xai | `https://api.x.ai/v1` | no (native) | vendor now branded SpaceXSI |
| mistral | `https://api.mistral.ai/v1` | no (native jobs) | `/openai/v1` preview has no `/models` |
| zai | `https://api.z.ai/api/paas/v4` | no | no documented `/models`; Coding Plan uses another base |
| ollama | `http://localhost:11434/v1` | no | OpenAI API cannot set `num_ctx`: raise `OLLAMA_CONTEXT_LENGTH` |
| lmstudio | `http://localhost:1234/v1` | no | ids are local file names; optional API token |
| vllm | `http://localhost:8000/v1` | no | id must equal `--served-model-name` |
| llamacpp | `http://localhost:8080/v1` | no | one model, often a placeholder id |
| litellm | `http://localhost:4000/v1` | probe | batches only for the backends LiteLLM lists |

## How an account names its gateway

An AI account of kind `oai-compat` (the constant
`OpenAiCompatibleProvider::KIND`; `Providers` also accepts the legacy
spelling `oai_compat`) carries:

| Account field | Meaning |
| --- | --- |
| `preset_key` | A `Presets::all()` key, or `custom`. An unknown key reads as `custom` in `Providers::presetKeyOf()`, but `Presets::spec()` throws for it - a vanished preset must not silently become an empty base URL. |
| `base_url` | Optional for a preset (the row's address is used), required for `custom`. Trailing slash trimmed. |
| `api_key` | Optional where `requires_key` is false. Trimmed; an empty key sends no auth header. |
| `preset` | An inline row (same keys as `Presets::DEFAULTS`) - a custom endpoint that remembers its shape. Wins over `preset_key`. |
| `batch_probe` | The stored probe verdict (`Probe::stored()` shape), scoped by `Probe::fingerprint(base_url, api_key)`. |

An account stored before the kind field existed is classified by host in
`Providers::inferKind()`: `openrouter.ai`, `anthropic.com` and
`generativelanguage.googleapis.com` get their native adapters and every other
host - including every host that now has a preset - stays `openai`. Nothing
is moved onto the preset lane automatically; a user who wants a preset picks
it. A row that names a preset but has lost its kind belongs to the preset
lane (`Providers::canonicalKind()`, aliases `oai_compat` → `oai-compat`).

## Raw PHP/cURL against a gateway (what the adapter does for you)

```php
$spec = Presets::spec('groq');                              // or PresetSpec::forBaseUrl($typed)
$url  = rtrim($account['base_url'] ?: $spec->baseUrl, '/') . '/' . ltrim($spec->chatPath, '/');
$headers = $spec->authHeaders($apiKey);                     // [] when the key is empty
$body = $spec->stripUnsupported([
    'model' => $model,
    'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
    'temperature' => 0.7,
    $spec->maxTokensField => 16000,
]);
// POST JSON, CURLOPT_FOLLOWLOCATION false (the key would be replayed), long timeout,
// then: non-2xx -> error; 2xx -> check body.error / choices[0].error / finish_reason
// (error, length, content_filter) BEFORE reading choices[0].message.content.
```

## Pitfalls

- **A 401 is not proof of a route** on DeepSeek and Z.ai: both answer 401 to any path without a key. Cerebras answers 403 instead of 401. Together's 401 body is text/plain, so JSON decoding fails on it.
- **"OpenAI-compatible batch" claims are about the JSONL lines**, rarely about the whole flow. Check the create response (`id` at the top level?), the statuses, and where results live before setting `batch: true`.
- **Never let the probe decide where the docs are clear.** A queue in a foreign shape can answer `GET /batches` with a 200 list and earn a YES the driver cannot honour (Together). Decide `true`/`false` in the row.
- **Fixed sampling parameters** (Kimi; OpenAI's reasoning models in `OpenAiProvider`) must be stripped, not retried: a batch line cannot retry.
- **Do not send both** `max_tokens` and `max_completion_tokens` (Cerebras treats them as aliases and rejects both).
- **`batch_endpoint` is a body field, not a URL.** Groq is the proof.
- **Local servers:** never require a key; never send `Authorization: Bearer ` with nothing after it; let the user type a model id (lists are advisory: vLLM's served name, LM Studio's file ids, llama.cpp's placeholder, LiteLLM's aliases); first requests can block while weights load, so keep the long timeout; Ollama's context is set on the server, not in the request.
- **Response compression:** the results stream accepts `gzip, deflate` only (`CURLOPT_ENCODING`), never every encoding libcurl was built with - the address is user-typed and Brotli decoding was the subject of CVE-2026-111497 (flagged by the project's PHP-version audit).
- **Docs links rot.** `tests/provider-wire.test.php` only checks the scheme; re-fetch them when touching a row (vLLM's moved in 2026, Together's batch tutorial is not where batches are explained any more).

## How to add or fix a preset

1. **Read the gateway's own docs** (try `https://<docs-host>/llms.txt`, then the `.md` page versions). Find: the base URL the docs give the OpenAI SDK, the model list route and shape, the auth header, the parameters it rejects, the output-cap field, and the batch flow end to end.
2. **Probe the base URL without a key:** `curl -s -o /dev/null -w "%{http_code}\n" {base}/models` (401/403 JSON = live; 200 = public list) and a made-up path (`{base}/nonexistent-xyz`) - if that also answers 401, the host 401s everything and a probe can never decide its queue: set `batch` to `true` or `false` from the docs.
3. **Decide `batch` honestly:** `true` only if every step of the file lane above matches (upload to `/files` or a known `files_upload_path`, `purpose`, create with `input_file_id` + `endpoint` (+ `completion_window` unless `sends_window: false`), top-level `id`, `output_file_id`/`error_file_id`, `{files}/{id}/content`). If the queue exists but differs anywhere, `false` with a comment saying what differs; if it is per-account or undocumented, `'probe'`.
4. **Write the row** in the right group of `Presets::all()` (table order is picker order): only the keys that differ from `Presets::DEFAULTS`, a comment on every non-obvious value, `docs` = an `https://` page that exists, `verified => true` only for what you read today.
5. **Strip what 400s.** Anything the gateway rejects that CourseForge sends (`temperature`, `top_p`, penalties, `n`, `logprobs`) goes in `strip`; the retry path is a fallback for the live lane only.
6. **Tests:** `tests/openrouter-current.test.php` pins the 2026-11-30 flags; `tests/batch-providers.test.php` pins Together's upload fields; `tests/provider-wire.test.php` checks Nebius' base and that every preset has an `https://` docs link. Add an assertion for whatever you changed, run `tests/run.php` on `cf-php:8.6` and `cf-php:8.1`.
7. **Docs:** `docs/pages/providers.md` (the `::presets` block is generated from the table by `tools/docs-data.php`; the prose around it names counts and examples) and the README "What is new" section.

A gateway that needs more than configuration (a different chat body, a
different auth scheme such as AWS SigV4) does not belong in the table:
Bedrock, Vertex and Azure are reached through a LiteLLM proxy instead.

## Open proposals (outside the gateway files, as of 2026-11-30)

- `OpenAiFileBatch::submit()` should read `$data['job']` when present (Together's native create envelope); then Together's row can go back to `'probe'`.
- `docs/pages/providers.md` still says "Only the Groq row was verified against live documentation"; its "sixteen presets" count is still right (16 rows plus `custom`). Update the prose together with this table.
- Candidates not in the table, verified base URLs only: Hugging Face router `https://router.huggingface.co/v1`, Vercel AI Gateway `https://ai-gateway.vercel.sh/v1` (batch support not checked).

## How to re-verify

```bash
# Live or not, without a key (401/403 JSON = route exists)
for u in https://api.groq.com/openai/v1 https://api.deepinfra.com/v1/openai https://api.moonshot.ai/v1 \
         https://api.cerebras.ai/v1 https://api.tokenfactory.nebius.com/v1 https://api.deepseek.com \
         https://api.together.ai/v1 https://api.fireworks.ai/inference/v1 https://api.x.ai/v1 \
         https://api.mistral.ai/v1 https://api.z.ai/api/paas/v4; do
  printf '%s %s\n' "$(curl -s -o /dev/null -w '%{http_code}' "$u/models")" "$u"; done
# The documentation indexes
curl -s https://console.groq.com/llms.txt | head; curl -s https://docs.deepinfra.com/llms.txt | head
curl -s https://platform.kimi.ai/docs/llms.txt | head; curl -s https://docs.together.ai/llms.txt | head
curl -s https://docs.x.ai/llms.txt | head; curl -s https://docs.mistral.ai/llms.txt | head
```

Then check the batch pages named in `references/presets.md` for each row
whose `batch` value you rely on, and the Sources list there for the rest.

## Sources

The full list, one line per gateway, is at the end of
`references/presets.md` (all fetched 2026-11-30). The key pages:
https://console.groq.com/docs/batch ·
https://docs.deepinfra.com/batch/introduction ·
https://platform.kimi.ai/docs/guide/use-batch-api ·
https://platform.kimi.ai/docs/api/models-overview ·
https://inference-docs.cerebras.ai/capabilities/batch ·
https://api-docs.deepseek.com/quick_start/your_first_api_call ·
https://docs.together.ai/docs/inference/openai-compatibility ·
https://docs.together.ai/reference/batch-create ·
https://docs.fireworks.ai/guides/batch-inference ·
https://docs.x.ai/developers/rest-api-reference/inference/batches ·
https://docs.mistral.ai/api/ ·
https://docs.tokenfactory.nebius.com/ ·
https://docs.z.ai/api-reference/introduction ·
https://docs.ollama.com/api/openai-compatibility ·
https://docs.vllm.ai/en/latest/serving/online_serving/ ·
https://docs.litellm.ai/docs/batches - all checked 2026-11-30.
