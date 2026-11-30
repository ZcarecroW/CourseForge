# Every gateway preset, verified 2026-11-30

Method: each gateway's own documentation (usually its `llms.txt` index and
the `.md` page versions) was read on 2026-11-30, and each hosted base URL was
probed without a key (`GET {base}/models`; 401/403 JSON = live route, 200 =
public list). A made-up path was probed too: every gateway answers it 404
except **DeepSeek and Z.ai, which answer 401 to every path** - on those two a
401 proves nothing about a route. "Table" = the row in
`src/Ai/Provider/Presets.php` after the 2026-11-30 update.

Legend for the batch column: **yes** = documented and OpenAI-shaped
(file upload + `/batches` + `output_file_id`); **probe** = maybe, per key;
**no** = absent, or present but not a shape `OpenAiFileBatch` can run.

## Summary table

| Key | Base URL (table) | Auth | Batch | Output cap field | Strip | Docs link (table) | Verified |
| --- | --- | --- | --- | --- | --- | --- | --- |
| groq | `https://api.groq.com/openai/v1` | Bearer | yes (24h-7d, `endpoint` field `/v1/chat/completions`) | `max_completion_tokens` | logprobs, top_logprobs, logit_bias, n | https://console.groq.com/docs/api-reference | yes |
| deepinfra | `https://api.deepinfra.com/v1/openai` | Bearer (models list needs none) | yes (24h, 20% off) | `max_tokens` | - | https://docs.deepinfra.com/ | yes |
| moonshot | `https://api.moonshot.ai/v1` | Bearer | yes (12h-7d, 100 MB, 40% off) | `max_completion_tokens` | temperature, top_p, presence_penalty, frequency_penalty, n | https://platform.kimi.ai/docs/api/overview | yes |
| cerebras | `https://api.cerebras.ai/v1` | Bearer (403 without) | probe (private preview) | `max_completion_tokens` | - | https://inference-docs.cerebras.ai/resources/openai | yes |
| nebius | `https://api.tokenfactory.nebius.com/v1` | Bearer | probe (docs removed) | `max_tokens` | - | https://docs.tokenfactory.nebius.com/ | yes |
| deepseek | `https://api.deepseek.com` | Bearer | no | `max_tokens` | - | https://api-docs.deepseek.com/ | yes |
| together | `https://api.together.ai/v1` | Bearer (401 text/plain) | no (native shape) | `max_tokens` | - | https://docs.together.ai/docs/inference/openai-compatibility | yes |
| fireworks | `https://api.fireworks.ai/inference/v1` | Bearer | no (paused) | `max_tokens` | - | https://docs.fireworks.ai/tools-sdks/openai-compatibility | yes |
| xai | `https://api.x.ai/v1` | Bearer | no (native shape) | `max_completion_tokens` | - | https://docs.x.ai/developers/rest-api-reference/inference | yes |
| mistral | `https://api.mistral.ai/v1` | Bearer | no (native `/v1/batch/jobs`) | `max_tokens` | - | https://docs.mistral.ai/api/ | yes |
| zai | `https://api.z.ai/api/paas/v4` | Bearer | no | `max_tokens` | - | https://docs.z.ai/api-reference/introduction | **no** (no documented /models) |
| ollama | `http://localhost:11434/v1` | none | no | `max_tokens` | - | https://docs.ollama.com/api/openai-compatibility | yes |
| lmstudio | `http://localhost:1234/v1` | none (optional token) | no | `max_tokens` | - | https://lmstudio.ai/docs/developer/openai-compat | yes |
| vllm | `http://localhost:8000/v1` | none (`--api-key`) | no | `max_tokens` | - | https://docs.vllm.ai/en/latest/serving/online_serving/ | yes |
| llamacpp | `http://localhost:8080/v1` | none (`--api-key`) | no | `max_tokens` | - | https://github.com/ggml-org/llama.cpp/tree/master/tools/server | yes |
| litellm | `http://localhost:4000/v1` | Bearer virtual/master key | probe | `max_tokens` | - | https://docs.litellm.ai/docs/simple_proxy | yes |
| custom | (typed) | Bearer if a key is given | probe | `max_tokens` | - | - | no |

## Per gateway

### groq - Groq (GroqCloud)
- Base `https://api.groq.com/openai/v1` (probe 401 JSON `invalid_api_key`). OpenAI-compat page: https://console.groq.com/docs/openai
- `/models` adds `active`, `context_window`, `public_apps` (a `max_completion_tokens` field per model is **UNVERIFIED**; it is not in the documented example).
- Rejects with 400: `logprobs`, `logit_bias`, `top_logprobs`, `messages[].name`; `n` must be 1. `max_tokens` is "Deprecated in favor of `max_completion_tokens`".
- Batch: OpenAI-shaped. Upload `/files` purpose `batch`; create `/batches` with `endpoint: "/v1/chat/completions"` (no `/openai` prefix - the reason `batch_endpoint` is its own field), `completion_window` `24h`-`7d` (docs recommend the longer); results `/files/{id}/content`. 50,000 lines, 200 MB. 50% off, not stacked with the cache discount.
- Caching automatic (50% off cached tokens, 2 h idle expiry). Web search: `{"type":"browser_search"}` tool on GPT-OSS models (groq/compound and compound-mini decommissioned 2026-09-21). `reasoning_effort`, `reasoning_format`, `include_reasoning` on reasoning models.
- Deprecations: `llama-3.1-8b-instant` and `llama-3.3-70b-versatile` retired 2026-08-16 for free and developer tiers (enterprise unaffected); Llama 4 Scout 2026-07-17, Maverick 2026-03-09.

### deepinfra - DeepInfra
- Base `https://api.deepinfra.com/v1/openai`; `GET /models` answers **200 without a key** (176 models), each with `metadata{description, context_length, max_tokens, pricing{input_tokens, output_tokens, cache_read_tokens}}`; includes non-chat models.
- Batch: "OpenAI-compatible file upload, batch, and results workflow". `/files` purpose `batch`; `/batches` with `endpoint` and `completion_window: "24h"`; endpoints chat/completions, completions, embeddings (images, moderations, responses, videos "not yet"); one model and one endpoint per file; 50,000 lines, 200 MB; **20%** off.
- `max_tokens` (cap usually 16,384); `n` supported. Caching automatic with `prompt_cache_key`, paid retention 5 m or 1 h. `reasoning_effort` supported.

### moonshot - Moonshot (Kimi API Platform)
- Base `https://api.moonshot.ai/v1` (also Responses; Anthropic shape at `/anthropic`). platform.moonshot.ai redirects to platform.kimi.ai.
- `/models` adds `context_length`, `supports_image_in`, `supports_video_in`, `supports_reasoning`.
- **Fixed parameters** on every current model (K3 series, K2.7 Code, K2.6): `temperature` (1.0, or 0.6 with thinking off on K2.6), `top_p` 0.95, `n` 1, penalties 0 - "passing any other value returns an error". Hence the `strip` list. `tool_choice: "required"` errors on K2.x. `max_tokens` deprecated → `max_completion_tokens`. K3: `reasoning_effort` low/high/max (default max).
- Batch: OpenAI-shaped. Files purpose `batch`; `/batches` with `input_file_id`, `endpoint: "/v1/chat/completions"`, `completion_window` **required** (12h minimum, 7d maximum; docs examples use `24h`); output/error file ids. 100 MB per file, up to 1,000 batch files per organisation. 40% off.
- Caching automatic (5 min default, 1 h via `prompt_cache_options`; writes billed). Web search via separate `/v1/tools/search` endpoints, not a chat tool.

### cerebras - Cerebras
- Base `https://api.cerebras.ai/v1`; without a key **403** `{"detail":"Not authenticated"}` (not 401). `/models` plain (`id, object, created, owned_by`).
- Only `n: 1`. `max_tokens` is an alias of `max_completion_tokens` - never send both. `gpt-oss-120b` rejects `tools` with `response_format`.
- Batch: OpenAI-shaped but **Private Preview** (access on request, no SDK support yet): purpose `batch`, `endpoint: "/v1/chat/completions"`, `completion_window: "24h"`, 200 MB, 10-50,000 requests, 1 MB per line, one model per file. Discount UNVERIFIED. The probe answers it per key.
- Caching automatic (5 min guaranteed, up to 1 h) with `prompt_cache_key`.

### nebius - Nebius Token Factory
- Base `https://api.tokenfactory.nebius.com/v1` (the old `api.studio.nebius.com` still answers). `/models` takes `verbose`.
- Batch: **UNVERIFIED**. Files purposes `batch`/`fine-tune` exist and `/v1/batches/{id}` answers 401 (a made-up path answers 404), but every former batch documentation page returns 404 since November 2026. Keep `probe`.
- `max_tokens`; `logprobs` over 20 is an error. Implicit caching, cached-input price per model.

### deepseek - DeepSeek
- Documented OpenAI base_url: `https://api.deepseek.com` (no `/v1`); `/v1` still answers. Anthropic shape at `/anthropic`.
- `/models` is rich: `name`, `context_window`, `max_output_tokens`, modalities, `effort.supported_levels/default_level`, `api_capabilities`. Models on 2026-11-30: `deepseek-flash`, `deepseek-v4-pro`.
- Batch: **none documented** (Files API purposes are `user_data`, `text_recognition`, `rich_layout_recognition`). Every path answers 401 without a key, so a probe cannot tell a route from a wall → `batch: false`.
- `max_tokens` (1-393,216); `max_completion_tokens` not documented; `logprobs`/`top_logprobs` supported. Thinking mode: `required`/named `tool_choice` → 400. `reasoning_effort` none/low/high/max plus a `thinking` object.
- Pricing: off-peak = half of peak. Peak 01:00-04:00 and 06:00-10:00 UTC Mon-Fri (excluding Chinese public holidays); everything else off-peak (effective 2026-08-16). Disk context cache on by default. Server-side search/fetch tool calls stopped being billed on 2026-11-18 (results billed as tokens); they use non-OpenAI tool types `deepseek_web_search`/`deepseek_read_url`.

### together - Together AI
- Base `https://api.together.ai/v1` (`api.together.xyz` also answers; a US-only `https://us-api.together.ai/v1` at 1.25× price). Without a key: 401 **text/plain** "Missing API key".
- Compatibility table: "`batches.*` (OpenAI shape) - Not supported - Use the Together-native batch API".
- Native batch: upload `POST /v1/files/upload` (multipart, purpose `batch-api`, plus `file_name`); create `POST /v1/batches` with `endpoint` and `input_file_id` (window "defaults to 24h and cannot be changed"). **The create answers `201 {"job": {...}, "warning": "..."}`**, not a batch object; statuses are UPPERCASE (VALIDATING, IN_PROGRESS, COMPLETED, FAILED, EXPIRED, CANCELLED); results via `output_file_id`/`error_file_id` at `/v1/files/{id}/content`. 50,000 requests, 100 MB per file, 10 MB per line; 50% off on selected models.
- Why `batch: false`: `OpenAiFileBatch::submit()` reads `id` at the top level, finds none in `{job: ...}`, throws "accepted the batch but returned no id" - **after** Together created and started billing the batch. The upload fields stay in the row so re-enabling is a one-line change once the driver unwraps `job` (it already lower-cases statuses).
- `n` works on most models; `logit_bias` unsupported on most; caching automatic (~1 h, `prompt_cache_key`); `reasoning_effort` on GPT-OSS, DeepSeek V4 and others.

### fireworks - Fireworks AI
- Base `https://api.fireworks.ai/inference/v1` (401 JSON). Model ids `accounts/fireworks/models/...` - never URL-encode into a path. Native list: `GET /v1/accounts/{account_id}/models`.
- Batch: "**Batch is paused.** ... New Batch jobs are no longer accepted, dataset uploads return an error" (501) - and it was a native dataset design, never OpenAI-shaped (`/inference/v1/batches` → 404). → `batch: false`.
- `max_tokens` silently lowered when over the context (`context_length_exceeded_behavior`: truncate/error). Caching automatic (50% default), session affinity via `x-session-affinity` or `prompt_cache_key`. `reasoning_effort` supported.

### xai - xAI / SpaceXSI (Grok)
- Docs are titled "SpaceXSI API Documentation" ("Official SpaceXSI (xAI) developer documentation ... served at https://api.x.ai"); hosts unchanged. A rename announcement was not found (UNVERIFIED beyond the branding).
- Base `https://api.x.ai/v1`. `/models` adds `aliases`, `context_length`, `capabilities.reasoning_effort`, `default_reasoning_effort`, `*_token_price` (USD cents per 100M tokens); also `/v1/language-models`.
- `max_tokens` "[DEPRECATED] ... in favor of `max_completion_tokens`". `logprobs` ignored on grok-4.20+. Penalties and `stop` not supported by reasoning models (error vs ignored UNVERIFIED).
- Batch: native, not OpenAI-shaped: `POST /v1/batches {name}` (no `endpoint`/`completion_window`), requests added inline (`POST /v1/batches/{id}/requests`) or from an uploaded file, results paged at `/v1/batches/{id}/results`, cancel at `POST /v1/batches/{id}:cancel`. → `batch: false`.
- Caching automatic (`prompt_cache_key`, `x-grok-conv-id`); web search via the `web_search` tool on the Responses API.

### mistral - Mistral AI
- Base `https://api.mistral.ai/v1` = the native API, which takes OpenAI's chat body. New: an OpenAI-compatible **preview** at `https://api.mistral.ai/openai/v1` serving `/chat/completions` only (`/models`, `/files`, `/batches` 404) - not usable as the preset base.
- `/models` adds `capabilities`, `max_context_length`, `aliases`, `deprecation`, `default_model_temperature`.
- Batch: native `/v1/batch/jobs` with `input_files` (list) or inline `requests` (<10k), `model`, `endpoint`, `timeout_hours`; 50% off. Not OpenAI's `/v1/batches` (a 401 there is a prefix match - `/v1/batchxyz` also 401s). → `batch: false`.
- `prompt_cache_key`, cached tokens 10% of input; `reasoning_effort`; web search only in Agents/Conversations.

### zai - Z.ai (GLM)
- Base `https://api.z.ai/api/paas/v4` (no `/v1`). The GLM Coding Plan is a different base, `https://api.z.ai/api/coding/paas/v4`, with separate keys since 2026-10-16.
- `/models`: **UNVERIFIED** - not in the documentation, and the host answers 401 on every path, so the probe cannot show it. The row stays `verified: false`; the picker must allow free text.
- Batch: none documented → `batch: false`. `max_tokens` (≤131,072); `thinking` + `reasoning_effort` (default max on GLM-5.2+). Implicit caching. Web search is a non-OpenAI `web_search` tool type.

### ollama - Ollama (local)
- `http://localhost:11434/v1`, no key (the UI pre-fills "ollama"). Best page: https://docs.ollama.com/api/openai-compatibility
- "The OpenAI API does not have a way of setting the context size" → Modelfile `num_ctx` or `OLLAMA_CONTEXT_LENGTH`. Default context depends on VRAM (4k under 24 GiB, 32k for 24-48 GiB, 256k at 48+), though the FAQ still says 4096. What happens to an over-long prompt is not stated (truncation is the long-standing behaviour, UNVERIFIED on current versions).
- `/v1/models` thin (`created` = last modified, `owned_by` "library"); native `/api/tags` has size, digest, family, parameter size, quantisation; context from `/api/show`. `logprobs` and `n` listed unsupported.

### lmstudio - LM Studio (local)
- `http://localhost:1234/v1`; endpoints `/v1/models`, `/v1/responses`, `/v1/chat/completions`, `/v1/embeddings`, `/v1/completions` (+ `/v1/decisions`). No batch.
- No auth by default; an optional Bearer API token can be switched on in Server Settings. Native `/api/v1/*` and `/api/v0/models` add `max_context_length` and loaded state.

### vllm - vLLM (self-hosted)
- `http://localhost:8000/v1`; `--api-key` enables Bearer. The old docs URL now redirects to https://docs.vllm.ai/en/latest/serving/online_serving/
- No `/v1/batches`, no `/v1/files`; `run-batch` is offline ("**not** the complete Batch (REST) API"). The served-API list now also names a "Chat Completions batch API (`/v1/chat/completions/batch`)" - undocumented beyond the name, not an OpenAI queue.
- `/v1/models` = exactly the served model(s); ids must match `--served-model-name`.

### llamacpp - llama.cpp server (local)
- `http://localhost:8080/v1`; optional `--api-key`. `/v1/models` always one element with `architecture` and `meta` (`n_ctx_train`, `n_params`, `size`); router mode adds `GET /models`; runtime `n_ctx` in `/props`. `--ctx-size 0` = the model's own size. `reasoning_effort: "none"` disables thinking. No batch.

### litellm - LiteLLM proxy (self-hosted)
- Docs use base `http://localhost:4000` with `/v1/...` paths; `http://localhost:4000/v1` works. Bearer virtual key or master key.
- `/v1/files` (purpose `batch`) and `/v1/batches` are proxied only for the listed providers: OpenAI, Azure, Vertex, Bedrock, Mistral, vLLM, xAI (for vLLM LiteLLM runs the batch itself when the server has no Files API). Others (Groq, Together, DeepInfra via `openai/` with `api_base`) UNVERIFIED. Hence `probe`.

## Gateways seen but not in the table (2026-11-30)

| Gateway | Base URL (verified in its docs and by probe) | Notes |
| --- | --- | --- |
| OpenRouter | `https://openrouter.ai/api/v1` | Has its own adapter (`OpenRouterProvider`), not a preset. |
| Hugging Face Inference Providers | `https://router.huggingface.co/v1` | `/models` 200 without a key. Batch not checked. |
| Vercel AI Gateway | `https://ai-gateway.vercel.sh/v1` | `/models` 200 without a key. Batch not checked. |

SambaNova (`api.sambanova.ai/v1/models` 200 with `context_length` and
`max_completion_tokens`), DashScope international and MiniMax answered
probes, but their base URLs were not confirmed in their docs (UNVERIFIED).

## Sources (all fetched 2026-11-30)

console.groq.com/llms.txt, /docs/api-reference, /docs/openai.md, /docs/batch.md,
/docs/deprecations.md, /docs/models.md, /docs/prompt-caching.md,
/docs/reasoning.md, /docs/tool-use/built-in-tools/browser-search.md ·
api-docs.deepseek.com/, /quick_start/your_first_api_call.md,
/quick_start/pricing.md, /api/create-chat-completion.md, /api/list-models.md,
/api/create-file.md, /guides/files_api.md, /guides/kv_cache.md, /updates.md ·
docs.together.ai/llms.txt, /docs/inference/batch/tutorial.md,
/docs/inference/batch/overview.md, /docs/inference/batch/manage.md,
/reference/batch-create.md, /docs/inference/openai-compatibility.md,
/docs/inference/chat/prompt-caching.md, /docs/inference/chat/reasoning.md ·
docs.fireworks.ai/llms.txt, /api-reference/introduction.md,
/tools-sdks/openai-compatibility.md, /guides/batch-inference.md,
/guides/prompt-caching.md, /guides/reasoning.md, /api-reference/list-models.md ·
docs.x.ai/llms.txt, /developers/rest-api-reference (→ /inference),
/developers/advanced-api-usage/batch-api.md,
/developers/rest-api-reference/inference/batches.md, .../models.md,
.../chat-completions.md, /developers/advanced-api-usage/prompt-caching.md,
/developers/tools/web-search.md, /developers/release-notes.md ·
docs.mistral.ai/llms.txt, /api/, /llms/api/endpoint/batch/llms.txt,
/llms/inference/batch-processing/llms.txt, /llms/api/endpoint/models/llms.txt,
/llms/inference/conversations/chat-completion/llms.txt,
/llms/inference/conversations/advanced/prompt-caching/llms.txt ·
inference-docs.cerebras.ai/llms.txt, /capabilities/batch.md,
/resources/openai.md, /capabilities/prompt-caching.md,
/api-reference/models/list-models.md, /api-reference/batch/create-batch.md ·
docs.deepinfra.com/llms.txt, /batch/introduction.md,
/batch/batch-endpoints.md, /batch/file-endpoints.md, /chat/overview.md,
/chat/prompt-caching.md, /chat/reasoning.md ·
docs.tokenfactory.nebius.com/llms.txt, /quickstart.md, /cached-tokens.md,
/api-reference/files/upload-file.md, /api-reference/models/list-models.md
(and the former batch pages, now 404) ·
platform.kimi.ai/docs/llms.txt, /docs/guide/use-batch-api.md,
/docs/api/batch-create.md, /docs/api/overview.md, /docs/api/list-models.md,
/docs/api/chat.md, /docs/api/models-overview.md,
/docs/guide/context-caching.md ·
docs.z.ai/llms.txt, /llms-full.txt, /guides/develop/openai/python.md,
/api-reference/introduction.md, /api-reference/llm/chat-completion.md,
/guides/capabilities/cache.md ·
docs.ollama.com/llms.txt, /api/openai-compatibility.md, /context-length.md,
/faq.md, /api/tags.md · lmstudio.ai/docs/developer/openai-compat,
/docs/developer/core/authentication · docs.vllm.ai/en/latest/serving/online_serving/,
/examples/features/openai_batch/ ·
raw.githubusercontent.com/ggml-org/llama.cpp/master/tools/server/README.md ·
docs.litellm.ai/docs/simple_proxy, /docs/batches.md ·
huggingface.co/docs/inference-providers/index.md ·
vercel.com/docs/ai-gateway/sdks-and-apis/openai-compat.
