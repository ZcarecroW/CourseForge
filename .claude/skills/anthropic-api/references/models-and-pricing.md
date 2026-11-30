# Models, prices, lifecycle and rate limits (Claude API, checked 2026-11-30)

Sources: https://platform.claude.com/docs/en/about-claude/models/overview,
https://platform.claude.com/docs/en/about-claude/pricing,
https://platform.claude.com/docs/en/api/rate-limits,
https://platform.claude.com/docs/en/release-notes/overview. Retired-model dates
older than September 2026 come from the bundled `claude-api` skill's
`shared/models.md` (cache dated 2026-11-03).

Prices are USD per million tokens (MTok) on the first-party Claude API. They
also apply on Claude Platform on AWS and Microsoft Foundry (billed in Claude
Consumption Units, 100 CCU = $1). Amazon Bedrock and Google-managed Vertex set
their own prices.

## Current lineup

| | Fable 5.2 | Opus 5.5 | Sonnet 5.5 | Haiku 5.5 |
|---|---|---|---|---|
| API id (= alias) | `claude-fable-5-2` | `claude-opus-5-5` | `claude-sonnet-5-5` | `claude-haiku-5-5` |
| Released | 2026-11-09 | 2026-09-22 | 2026-09-28 | 2026-10-07 |
| Context / max output | 1M / 128K | 1M / 128K | 1M / 128K | 1M / 128K |
| Thinking | adaptive, always on | adaptive, always on | adaptive | adaptive |
| Default effort | high | medium | high | medium |
| Knowledge cutoff | Jun 2026 | Jun 2026 | Jun 2026 | Jun 2026 |
| Retirement, not sooner than | 2027-11-09 | 2027-09-22 | 2027-09-28 | 2027-10-07 |
| Bedrock id | `global.anthropic.claude-fable-5-2` | `anthropic.claude-opus-5-5` | `anthropic.claude-sonnet-5-5` | `anthropic.claude-haiku-5-5` |

Vertex (Google managed), Foundry, Claude Platform on AWS and Google Cloud
(Anthropic managed) use the bare Claude API id. Max output is the synchronous
limit; on Message Batches Opus 5.5, Opus 5, Sonnet 5.5, Sonnet 5, Haiku 5.5,
Opus 4.8, 4.7, 4.6 and Sonnet 4.6 go to 300K with `anthropic-beta:
output-300k-2026-03-24`.

Ids from the 4.6 generation on are dateless pinned snapshots. Older models have
a dated id and an alias that resolves to it (`claude-haiku-4-5` ->
`claude-haiku-4-5-20251001`). Never invent a date suffix.

## Standard prices

| Model | Input | 5m cache write | 1h cache write | Cache hit | Output |
|---|---|---|---|---|---|
| Fable 5.2 / Mythos 5.2 | $8 | $10 | $16 | $0.20 (0.025x) | $40 |
| Fable 5.1 / Mythos 5.1 | $10 | $12.50 | $20 | $0.25 (0.025x) | $50 |
| Fable 5 / Mythos 5 | $10 | $12.50 | $20 | $1 | $50 |
| Opus 5.5 | $4 | $5 | $8 | $0.20 (0.05x) | $20 |
| Opus 5, 4.8, 4.7, 4.6, 4.5 | $5 | $6.25 | $10 | $0.50 | $25 |
| Sonnet 5.5 | $2 | $2.50 | $4 | $0.10 (0.05x, cut from $0.20 on 2026-10-07) | $10 |
| Sonnet 5 | $2 | $2.50 | $4 | $0.20 | $10 |
| Sonnet 4.6, 4.5 | $3 | $3.75 | $6 | $0.30 | $15 |
| Haiku 5.5, prompt <= 100K tokens | $0.10 | $0.125 | $0.20 | $0.01 | $0.50 |
| Haiku 5.5, prompt > 100K tokens | $0.50 | $0.625 | $1 | $0.05 | $2.50 |
| Haiku 4.5 | $1 | $1.25 | $2 | $0.10 | $5 |

- Haiku 5.5's prompt length counts every input token, cache reads and writes
  included; each request is priced on its own.
- Every other 4.6+ model bills the whole 1M window at the standard rate.
- `inference_geo: "us"` multiplies everything by 1.1 (4.6+ models only; earlier
  models 400 on the parameter).
- The 4.7+ tokenizer produces roughly 30% more tokens for the same text than
  Sonnet 4.6 and earlier (and Haiku 5.5 ~30% more than Haiku 4.5).

## Batch prices (50% of standard)

| Model | Batch input | Batch output |
|---|---|---|
| Fable 5.2 / Mythos 5.2 | $4 | $20 |
| Fable 5.1, 5 / Mythos 5.1, 5 | $5 | $25 |
| Opus 5.5 | $2 | $10 |
| Opus 5, 4.8, 4.7, 4.6, 4.5 | $2.50 | $12.50 |
| Sonnet 5.5, Sonnet 5 | $1 | $5 |
| Sonnet 4.6, 4.5 | $1.50 | $7.50 |
| Haiku 5.5 (<= 100K / > 100K) | $0.05 / $0.25 | $0.25 / $1.25 |
| Haiku 4.5 | $0.50 | $2.50 |

Cache multipliers stack with the batch discount.

## Tools and fast mode

- Web search: $10 per 1,000 searches plus result tokens as input; failed
  searches are not billed. Same price in batches.
- Web fetch: no charge beyond tokens.
- Code execution: free when `web_search_20260209+` or `web_fetch_20260209+` is
  in the request; otherwise 1,550 free hours/month per org, then $0.05 per
  container-hour (5-minute minimum).
- Tool-use system prompt overhead (auto/none): 286 tokens on Opus 5.5, Opus 5,
  Sonnet 5.5, Haiku 5.5; 290 Opus 4.8; 497 Opus 4.6 / Sonnet 4.6; 496 Haiku 4.5.
- Fast mode (`speed: "fast"`, never in batches): Fable 5.2 / Mythos 5.2 $16 /
  $80; Opus 5.5 $8 / $40 (no beta since 2026-10-15); Opus 5 $10 / $50 (research
  preview, `fast-mode-2026-02-01`); Opus 4.8 fast mode removed 2026-11-30.
  `usage.speed` reports which speed ran.

## Older and deprecated models

| Model | Id | Context / output | Status (Claude API) |
|---|---|---|---|
| Fable 5.1 / Mythos 5.1 | `claude-fable-5-1` / `claude-mythos-5-1` | 1M / 128K | active (released 2026-09-01) |
| Fable 5 / Mythos 5 | `claude-fable-5` / `claude-mythos-5` | 1M / 128K | active |
| Opus 5 | `claude-opus-5` | 1M / 128K | active |
| Opus 4.8, 4.7, 4.6 | `claude-opus-4-8`, `claude-opus-4-7`, `claude-opus-4-6` | 1M / 128K | active |
| Sonnet 5 | `claude-sonnet-5` | 1M / 128K | active |
| Sonnet 4.6 | `claude-sonnet-4-6` | 1M / 128K | active |
| Haiku 4.5 | `claude-haiku-4-5-20251001` | 200K / 64K | active |
| Opus 4.5 | `claude-opus-4-5-20251101` | 200K / 64K | deprecated 2026-11-23, retires 2027-01-22 |
| Sonnet 4.5 | `claude-sonnet-4-5-20250929` | 200K / 64K | deprecated 2026-09-30, **retires 2026-11-30** |
| Mythos Preview | `claude-mythos-preview` | - | deprecated, date TBA |
| Opus 4.1 | `claude-opus-4-1-20250805` | 200K / 32K | retired 2026-08-05 (bundled skill) |
| Sonnet 4, Opus 4 | `claude-sonnet-4-20250514`, `claude-opus-4-20250514` | 200K | retired 2026-06-15 (bundled skill) |
| Haiku 3 | `claude-3-haiku-20240307` | | retired 2026-04-20 (bundled skill) |
| Sonnet 3.7, Haiku 3.5 | | | retired 2026-02-19 (bundled skill) |

A retired model answers `404 not_found_error` with message `model: <id>` - the
same answer as a model that never existed or that the workspace may not use.
`GET /v1/models` hides retired models unless `lifecycle=retired` is asked for,
and reports `lifecycle`, `deprecated_at` and `retires_at` for the rest.

## Per-model API behaviour worth knowing

- **Opus 5.5**: thinking cannot be disabled (400 at any effort); forced
  `tool_choice` 400; default effort medium; computer use only via
  `computer_toolset_20260801` on the Claude API and Google Cloud; classifiers
  `cyber`, `bio`, `reasoning_extraction`; server-side fallback available.
- **Sonnet 5.5**: `disabled` thinking 400 -> `between_tools` (effort <= high);
  forced `tool_choice` 400; effort levels recalibrated (default high);
  classifiers `cyber`, `bio`, `frontier_llm`, `reasoning_extraction`,
  `general_harms`; `fallbacks: "default"` retries only `cyber` and
  `frontier_llm` (on Sonnet 5).
- **Haiku 5.5**: adaptive thinking on by default, `disabled` only at effort <=
  high; prefill and any sampling param 400; accepts forced `tool_choice` (the
  response then has no thinking block); classifiers `cyber`, `bio`,
  `frontier_llm`, `general_harms`; **no server-side fallback** and no fallback
  credit.
- **Fable 5.2 / Mythos 5.2**: thinking always on; 30-day data retention
  required (ZDR orgs get 400 `invalid_request_error`); the preserved-thinking
  prefix check is enforced for every account; thinking blocks account-bound;
  forced `tool_choice` 400; no Priority Tier.
- **Opus 4.8 / 4.7**: omitting `thinking` means no thinking; `budget_tokens`
  and sampling removed; `disabled` accepted.
- **Opus 4.6 / Sonnet 4.6**: `budget_tokens` deprecated but works; sampling
  params accepted only on `2023-06-01`.
- **Haiku 4.5**: manual `budget_tokens` thinking (>= 1024, < `max_tokens`);
  `effort` is an error; 4,096-token cache minimum; prefill accepted with
  thinking off.

## Rate limits (standard tiers, per model row)

| Model row | Start RPM / ITPM / OTPM | Build | Scale |
|---|---|---|---|
| Fable 5.2 | 4,000 / 500K / 100K | 10,000 / 1.5M / 300K | 13,000 / 4M / 800K |
| Fable 5.1 + Fable 5 (shared) | 4,000 / 500K / 100K | 10,000 / 1.5M / 300K | 13,000 / 4M / 800K |
| Opus 5.5 | 4,000 / 2M / 400K | 10,000 / 5M / 1M | 13,000 / 10M / 2M |
| Opus 5 | 1,000 / 2M / 400K | 5,000 / 5M / 1M | 10,000 / 10M / 2M |
| Opus 4.x (4.8, 4.7, 4.6, 4.5 shared) | 1,000 / 2M / 400K | 5,000 / 5M / 1M | 10,000 / 10M / 2M |
| Sonnet 5.5 | 4,000 / 2M / 400K | 10,000 / 5M / 1M | 13,000 / 10M / 2M |
| Sonnet 5 | 1,000 / 2M / 400K | 5,000 / 5M / 1M | 10,000 / 10M / 2M |
| Sonnet 4.x (4.6, 4.5 shared) | 1,000 / 2M / 400K | 5,000 / 5M / 1M | 10,000 / 10M / 2M |
| Haiku 5.5 | 4,000 / 2M / 400K | 10,000 / 5M / 1M | 13,000 / 10M / 2M |
| Haiku 4.5 | 1,000 / 2M / 400K | 5,000 / 5M / 1M | 10,000 / 10M / 2M |

Mythos 5.2 / 5.1 / 5 share one separate limit. Monthly spend caps: Start $500,
Build $1,000, Scale $200,000; at the cap requests get 429 with
`error.details.error_code: "enforced_spend_limit_reached"` and no
`retry-after` until 00:00 UTC on the 1st. ITPM counts `input_tokens +
cache_creation_input_tokens` (cache reads are free of ITPM). OTPM counts actual
output, never `max_tokens`. Ramp limits (429, `ramp_limit_exceeded`) cap how
fast usage on a model may grow; batches are exempt.

Message Batches limits (all models together): Start 1,000 RPM / 200,000 queued
batch items; Build 2,000 / 300,000; Scale 4,000 / 500,000; 100,000 items per
batch on every tier.
