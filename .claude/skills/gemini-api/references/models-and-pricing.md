# Gemini text models, limits and prices - 2026-11-30

Sources: the per-model pages under https://aistudio.google.com/docs/models/ ,
https://aistudio.google.com/docs/pricing , https://aistudio.google.com/docs/deprecations ,
https://aistudio.google.com/docs/thinking?generate-content=true ,
https://aistudio.google.com/docs/rate-limits , https://aistudio.google.com/docs/caching?generate-content=true .
All checked 2026-11-30. Prices are USD per 1M tokens, paid tier, Standard
tier unless stated; output prices include thinking tokens.

## Lifecycle

| Model id | Released | Status on 2026-11-30 | Shutdown / routing |
| :--- | :--- | :--- | :--- |
| `gemini-4-neon` | 2026-11-18 | GA | none announced |
| `gemini-4-hydrogen` | 2026-11-12 | GA (default model of the Antigravity agent) | none announced |
| `gemini-4-carbon` | 2026-11-10 | GA, introductory price until 2026-11-30 | none announced |
| `gemini-4-argon` | 2026-10-13 | GA | none announced |
| `gemini-3.8-flash` | 2026-09-02 | GA | none announced |
| `gemini-3.7-flash` | 2026-08-13 | deprecated 2026-10-08 | endpoint stays, already routes to `gemini-3.8-flash` |
| `gemini-3.6-flash` | 2026-07-21 | GA ("previous generation Flash") | none announced |
| `gemini-3.5-flash-lite` | 2026-07-21 | GA | none announced |
| `gemini-3.5-flash` | 2026-05-19 | deprecated 2026-10-08 | endpoint stays, already routes to `gemini-3.6-flash` |
| `gemini-3.1-flash-lite` | 2026-05-07 | GA, deprecated | earliest shutdown 2027-05-07 -> `gemini-3.5-flash-lite` |
| `gemini-3.1-pro-preview` (+ `-customtools`) | 2026-02-19 | preview | none announced, no replacement listed |
| `gemini-3-flash-preview` | 2025-12-17 | preview ("legacy Flash") | none announced -> `gemini-3.6-flash` |
| `gemini-3-pro-preview` | 2025-11-18 | shut down 2026-03-09 | `gemini-3.1-pro-preview` |
| `gemini-3.1-flash-lite-preview` | 2026-03-03 | shut down 2026-05-25 | `gemini-3.1-flash-lite` |
| `gemini-2.5-pro` | 2025-06-17 | deprecated 2026-11-02; only for existing users since 2026-09-18 | **routes to `gemini-3.8-flash` from 2026-12-01**, billed at 3.8 Flash rates |
| `gemini-2.5-flash` | 2025-06-17 | deprecated 2026-11-02 | **routes to `gemini-3.5-flash-lite` from 2026-12-01** |
| `gemini-2.5-flash-lite` | 2025-07-22 | not deprecated | "served until further notice" |
| `gemini-2.0-flash*`, `-lite*` | 2025 | shut down 2026-06-01 | 3.6 Flash / 3.1 Flash-Lite |

The 2.5 routing notice lists breaking changes that come with it: function
calling and `thought_signature` validation, `thinking_level` replacing
`thinking_budget`, removed sampling parameters, no prefilled model turns.

Alias pattern: `gemini-flash-latest` style aliases are hot-swapped with two
weeks' email notice. Preview models are deprecated with at least two weeks'
notice.

## Limits and capabilities

| Model | Input | Output per request (REST non-streaming) | Long decode | Thinking default / allowed | Explicit cache | Implicit min |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| gemini-4-neon | 1,048,576 unified | 65,536 | to 1M - input | high / low, medium, high, xhigh | no (error) | 4,096 |
| gemini-4-hydrogen | 1,048,576 unified | 65,536 | to 1M - input | high / low, medium, high, xhigh | no (error) | 4,096 |
| gemini-4-carbon | 1,048,576 unified | **32,768** (65,536 streaming/SDK) | to 1M - input | medium / low, medium, high | no (error) | 4,096 |
| gemini-4-argon | 1,048,576 unified | **32,768** (65,536 streaming/SDK) | to 1M - input | medium / low, medium, high | no (error) | 4,096 |
| gemini-3.8-flash | 1,048,576 | 65,536 | no | medium / low, medium, high (minimal = error) | yes | 4,096 |
| gemini-3.6-flash | 1,048,576 | 65,536 | no | medium / minimal, low, medium, high | yes | 4,096 |
| gemini-3.5-flash-lite | 1,048,576 | 65,536 | no | minimal / minimal, low, medium, high | yes | [unverified] |
| gemini-3.1-pro-preview | 1,048,576 | 65,536 | no | high / low, medium, high | yes | 4,096 |
| gemini-3.1-flash-lite | 1,048,576 | 65,536 | no | minimal / minimal, low, medium, high | yes | [unverified] |
| gemini-3-flash-preview | [unverified] | [unverified] | no | high / minimal, low, medium, high | yes | [unverified] |
| gemini-2.5-pro | 1,048,576 | 65,536 | no | on / `thinkingBudget` only | yes | 2,048 |
| gemini-2.5-flash-lite | 1,048,576 | 65,536 | no | off / `thinkingBudget` only | yes | [unverified] |

All of the above take text, image, video, audio and PDF input and return
text. All support Google Search grounding, URL context, function calling,
structured output and code execution; the Gemini 4 models, 3.8 and 3.6 Flash
also list computer use, file search and tool retrieval (preview). Gemini 4
pages say "context caching (implicit only)".

Thinking cannot be disabled on Gemini 4. `minimal` is "near-off" on the
Flash/Flash-Lite 3.x models. Gemini 2.5: `thinkingBudget` 0 = off, -1 =
dynamic.

## Prices (Standard / Batch, per 1M tokens)

| Model | Input | Output | Cache read | Batch in / out | Free tier |
| :--- | :--- | :--- | :--- | :--- | :--- |
| gemini-4-neon | $3.00 | $15.00 | $0.15 | $1.50 / $7.50 | no |
| gemini-4-hydrogen | $1.50 | $7.50 | $0.075 | $0.75 / $3.75 | yes (Standard, Priority); batch not free |
| gemini-4-carbon | $2.00 -> **$4.00 from 2026-12-01** | $10.00 -> **$20.00** | $0.10 -> $0.20 | $1.00/$5.00 -> $2.00/$10.00 | no |
| gemini-4-argon | $2.00 -> **$4.00 from 2026-12-01** | $10.00 -> **$20.00** | $0.10 -> $0.20 | $1.00/$5.00 -> $2.00/$10.00 | no |
| gemini-3.8-flash | $0.75 (-> $1.50 on 2027-01-01) | $3.75 (-> $7.50) | $0.075 + $0.50/1M/h storage | $0.375 / $1.875 | yes (Standard); batch not free |
| gemini-3.6-flash | $0.75 (-> $1.50 on 2027-01-01) | $3.75 (-> $7.50) | $0.075 + $0.50/1M/h | $0.375 / $1.875 | yes (Standard); batch not free |
| gemini-3.5-flash-lite | $0.30 | $2.50 | $0.03 + $1.00/1M/h | $0.15 / $1.25 | yes, **batch included** |
| gemini-3.1-flash-lite | $0.25 text ($0.50 audio) | $1.50 | $0.025 + $1.00/1M/h | $0.125 / $0.75 | yes, **batch included** |
| gemini-3.1-pro-preview | $2.00 (<=200k) / $4.00 | $12.00 / $18.00 | $0.20 / $0.40 + $4.50/1M/h | $1.00/$6.00 (<=200k), $2.00/$9.00 | no |
| gemini-3-flash-preview | $0.50 | $3.00 | $0.05 + $1.00/1M/h | $0.25 / $1.50 | yes (Standard) |
| gemini-2.5-pro | $1.25 (<=200k) / $2.50 | $10.00 / $15.00 | $0.125 / $0.25 + $4.50/1M/h | $0.625/$5.00 (<=200k) | yes (Standard) |
| gemini-2.5-flash | $0.30 | $2.50 | $0.03 | $0.15 / $1.25 | yes (Standard) |
| gemini-2.5-flash-lite | $0.10 | $0.40 | $0.01 | $0.05 / $0.20 | yes (Standard) |

Flex inference costs the same as Batch; Priority about 1.8x Standard
(`serviceTier: "flex" | "priority"`). Every Gemini 4 page notes that every
token is billed, including thinking tokens and the internal tool instructions
and function declarations added when grounding is used.

Contributor Tier (invite-only private preview): about half price on
`gemini-4-argon` and `gemini-4-hydrogen` in exchange for data use.

## Tools

| Tool | Gemini 3 and newer | Gemini 2.5 |
| :--- | :--- | :--- |
| Google Search | 5,000 search *requests*/month free (shared across Gemini 3+), then $14 per 1,000; billed per query the model runs; default cap 1,500 RPD per project; not on the free tier | 1,500 RPD free (Flash + Flash-Lite shared), then $35 per 1,000 grounded prompts; free tier 500 RPD |
| Google Maps | 5,000/month free, then $14 per 1,000 | 1,500 RPD free (10,000 for Pro), then $25 per 1,000 |
| URL context | input tokens | input tokens |
| Code execution | tokens | tokens |

## Batch enqueued-token quota (summed across active jobs, per model)

| Model | Tier 1 | Tier 2 | Tier 3 |
| :--- | :--- | :--- | :--- |
| Gemini 4 Carbon / Argon / Neon | 5,000,000 | 500,000,000 | 1,000,000,000 |
| Gemini 4 Hydrogen | 3,000,000 | 400,000,000 | 1,000,000,000 |
| Gemini 3.8 Flash / 3.6 Flash | 3,000,000 | 400,000,000 | 1,000,000,000 |
| Gemini 3.5 Flash-Lite | 10,000,000 | 500,000,000 | 1,000,000,000 |
| Gemini 3.1 Pro Preview | 5,000,000 | 500,000,000 | 1,000,000,000 |

Other batch limits: 100 concurrent batch jobs, 2 GB input file, 20 GB File
API storage per project, 20 MB recommended ceiling for an inline request.

Tiers: Free (active project; some need verification); Tier 1 (billing
linked, $250 cap); Tier 2 ($100 paid + 3 days, $2,000); Tier 3 ($1,000 paid
+ 30 days, $20,000-$100,000+).

## What CourseForge's allowlist says

`GeminiProvider::BATCH_MODELS` (2026-11-30): gemini-4-neon,
gemini-4-hydrogen, gemini-4-carbon, gemini-4-argon, gemini-3.8-flash,
gemini-3.7-flash (routed), gemini-3.5-flash (routed), gemini-3.6-flash,
gemini-3.5-flash-lite, gemini-3.1-flash-lite, gemini-3.1-pro-preview,
gemini-2.5-pro (routed from 2026-12-01). Every one is marked "Batch API:
supported" on its model page. When a model is added, check its page's
"Consumption options" block and add it here and in `tests/gemini-current.test.php`.
