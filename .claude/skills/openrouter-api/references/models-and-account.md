# OpenRouter catalogue and account endpoints (checked 2026-11-30)

Sources: https://openrouter.ai/docs/api_reference/models.md,
https://openrouter.ai/docs/guides/routing/model-variants/overview.md,
https://openrouter.ai/docs/api_reference/limits.md,
https://openrouter.ai/docs/api_reference/overview.md, and the live
`GET https://openrouter.ai/api/v1/models` (no key) on 2026-11-30.

## Catalogue endpoints

| Method | Path (`https://openrouter.ai/api/v1`) | Auth | Purpose |
| --- | --- | --- | --- |
| GET | `/models` | optional | Public catalogue with filtering, sorting, pagination |
| GET | `/models/user` | required | Catalogue as this key sees it (guardrails, provider prefs, privacy) |
| GET | `/model/{author}/{slug}` | optional | One model; resolves aliases and variants |
| GET | `/models/{author}/{slug}/endpoints` | optional | Per-provider endpoints: quantisation, pricing, context, status, `supported_parameters`, `native_tools` |
| GET | `/models/count` | optional | Count for an `output_modalities` filter |
| GET | `/endpoints/zdr` | optional | ZDR-capable endpoints |
| GET | `/embeddings/models`, `/images/models`, `/videos/models`, `/audio/speech/models` | optional | Dedicated catalogues |
| GET | `/tools`, `/tools/{name}` | key | Server-tool catalogue (unauthenticated → 401) |

### `GET /models` query parameters

`output_modalities` (default `text`; `all` for everything), `input_modalities`,
`endpoints` (e.g. `/api/v1/chat/completions` - excludes batch-only entries),
`supported_parameters` (e.g. `tools,reasoning`), `sort`
(`pricing-low-to-high`, `pricing-high-to-low`, `latency-low-to-high`,
`throughput-high-to-low`, `context-high-to-low`, `newest`, `most-popular`),
`min_price`/`max_price` ($/M prompt tokens), `context`, `zdr=true`,
`region=eu|us`, `q`, `offset`, `limit` (≤1000). With no `limit`/`offset` the
whole list comes back and `links.next` is `null`.

### Model object (live, 2026-11-30)

```json
{
  "id": "inclusionai/lingsante-3.1-air-vl",
  "canonical_slug": "inclusionai/lingsante-3.1-air-vl-20261126",
  "hugging_face_id": "inclusionAI/LingSante-3.1-air-VL",
  "name": "inclusionAI: LingSante 3.1 Air VL",
  "created": 1795705284,
  "description": "...",
  "context_length": 131072,
  "architecture": {"modality": "text+image->text", "input_modalities": ["text", "image"],
                   "output_modalities": ["text"], "tokenizer": "Other", "instruct_type": null},
  "pricing": {"prompt": "0.00000006", "completion": "0.00000018", "input_cache_read": "0.000000012"},
  "top_provider": {"context_length": 131072, "max_completion_tokens": 32768, "is_moderated": false},
  "per_request_limits": null,
  "supported_parameters": ["frequency_penalty", "include_reasoning", "logit_bias", "max_tokens", "min_p",
                           "presence_penalty", "reasoning", "repetition_penalty", "response_format", "seed",
                           "stop", "structured_outputs", "temperature", "tool_choice", "tools", "top_k", "top_p"],
  "default_parameters": [],
  "supported_voices": null,
  "knowledge_cutoff": null,
  "expiration_date": null,
  "links": {"details": "/api/v1/models/inclusionai/lingsante-3.1-air-vl-20261126/endpoints"},
  "endpoints": ["/api/v1/chat/completions", "/api/v1/completions", "/api/v1/messages", "/api/v1/responses"],
  "reasoning": {"mandatory": false, "default_enabled": true}
}
```

Keys present on all 475 entries: `id`, `canonical_slug`, `hugging_face_id`,
`name`, `created`, `description`, `context_length`, `architecture`,
`pricing`, `top_provider`, `per_request_limits`, `supported_parameters`,
`default_parameters`, `supported_voices`, `knowledge_cutoff`,
`expiration_date`, `links`, `endpoints`. On some: `reasoning` (356),
`benchmarks` (272), `alias_target` (19, the `~` aliases).

`pricing` keys seen: `prompt`, `completion` (all), `input_cache_read` (344),
`web_search` (198), `input_cache_write` (117), `overrides` (88), `audio`,
`image`, `input_audio_cache`, `internal_reasoning`, `input_cache_write_1h`
(36), `image_output`, `audio_output`. All are **strings in USD per single
token** (`"0.000005"` = $5 per million), except where the key says per
request/image. `web_search` on a `:batch` Gemini entry was `"0.014"` (per
search, provider-native).

Sentinels: `"-1"` = dynamic routers (`openrouter/auto`, `openrouter/auto-code`,
`openrouter/fusion`, `openrouter/pareto-code`, `openrouter/bodybuilder`,
`typesafe/jev-router`, `nvidia/switchyard`, `~unbiased/pareto-latest`...);
`"0"` = `:free` variants and some previews. Never sort naively by price.

`expiration_date` non-null = scheduled removal (19 entries on 2026-11-30,
e.g. `openai/gpt-5-image-mini` on 2026-12-01).

## Variants (the documented rule)

| Kind | Suffixes | In `/models`? | Meaning |
| --- | --- | --- | --- |
| Catalogue variant | `:free` (active), `:batch` (active), `:thinking` (deprecated), `:extended` (deprecated, no model offers it) | yes, own entry with own price/context/endpoints | `:batch` describes the Batch API price and endpoints; the Batch API takes the base slug |
| Routing variant | `:nitro` (throughput + priority tier), `:floor` (price + flex tier), `:exacto` (tool-calling quality), `:online` (deprecated web search) | no | Changes provider ordering only; metadata = base model |

- A model id carries at most one catalogue variant and any number of routing variants, in any order (`poolside/laguna-s-2.1:free:nitro`); with several sort variants the last one wins.
- A catalogue suffix on a model without that entry does **not** fall back: lookups 404, inference fails.
- To find metadata: split on `:`, keep a catalogue variant, drop routing variants. `/model/{author}/{slug}` and `/models/.../endpoints` apply this rule server-side.
- **Do not strip every suffix**: stripping `:free` resolves to the paid entry.
- Rolling aliases: `~vendor/family-latest` (e.g. `~anthropic/claude-sonnet-latest`, `~openai/gpt-sol-latest`, `~deepseek/deepseek-pro-latest`) follow the newest stable version; `alias_target: {name, slug}` names the current target.
- `canonical_slug` is the permanent dated checkpoint; `id` is the routable slug.

## Live snapshot (2026-11-30, `GET /api/v1/models`, no key)

- 475 entries (text output only, the default filter).
- 96 `:batch` entries, every one with `endpoints: ["/api/v1/batches"]`; 3 of them (`openai/o4-mini:batch`, `openai/o3-mini:batch`, `openai/gpt-4-turbo:batch`) had no plain sibling in the list.
- Batch price ratio (twin completion ÷ live completion) for the 93 with a sibling: 73 exactly 0.5; others 0.145, 0.2, 0.248, 0.265, 0.373, 0.455, 0.533, 0.544, 0.575, 0.634, 0.713, 0.719, 0.733, 0.8 (×5), 0.892, 1.02.
- 10 `:free`, 19 `~` aliases, 9 entries priced `-1`.
- Anthropic slugs: `anthropic/claude-fable-5.2`, `claude-haiku-5.5`, `claude-sonnet-5.5`, `claude-opus-5.5`, `claude-fable-5.1`, `claude-opus-5`, `claude-sonnet-5`, `claude-fable-5`, `claude-opus-4.8`, `claude-opus-4.7`, `claude-sonnet-4.6`, `claude-opus-4.6`, `claude-opus-4.5`, `claude-haiku-4.5`, `claude-sonnet-4.5`, `claude-opus-4.1`, each with a `:batch` twin. Note the **dot** (`claude-opus-5.5`), unlike Anthropic's own `claude-opus-5-5`.

Re-take the snapshot with the command in SKILL.md before trusting any number here.

## Account endpoints

| Endpoint | Key | Returns |
| --- | --- | --- |
| `GET /api/v1/key` | any API key | `data{label, is_management_key, is_provisioning_key, limit, limit_reset, limit_remaining, include_byok_in_limit, budgets[], effective_budget, usage, usage_daily/weekly/monthly, byok_usage..., is_free_tier, expires_at, creator_user_id, organization_id, workspace_id, allowed_data_regions, free_model_daily_requests{used,limit,remaining}}` (`rate_limit` is a deprecated object) |
| `GET /api/v1/credits` | **management key** | Total credits purchased and used |
| `GET /api/v1/generation?id=gen-...` | API key | Request and usage metadata for one generation (tokens, cost, provider) |

Credit limits are checked on `GET /api/v1/key` (`limit_remaining`) and
reported on errors in `error.metadata.limit_source`. Rate limits apply to
free models, key management and per-IP bursts (`X-RateLimit-*` headers on
those errors); extra keys or accounts do not raise them.

## What CourseForge reads

`OpenRouterProvider::annotate()` keeps, per id: `base`, `variant`, `chat`
(endpoints include chat completions or the field is missing), `name`,
`context` (`context_length`), `max_output` (`top_provider.max_completion_tokens`),
`prompt_usd` / `completion_usd` (floats from the price strings), and on a
plain slug with a `:batch` twin: `batch`, `batch_prompt_usd`,
`batch_completion_usd`, `batch_context`, `batch_ratio`; plus `expires`
(`expiration_date`). `models()` returns plain, chat-capable ids;
`batchModels()` returns plain ids with a twin. It does not read
`supported_parameters`, `reasoning`, `pricing.input_cache_*` or
`alias_target` today.
