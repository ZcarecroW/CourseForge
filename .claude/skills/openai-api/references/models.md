# OpenAI models, prices and shutdowns (checked 2026-11-30)

Sources: https://developers.openai.com/api/docs/models ,
https://developers.openai.com/api/docs/models/all , the per-model pages
`https://developers.openai.com/api/docs/models/<id>` (append `.md` for raw
text), https://developers.openai.com/api/docs/pricing ,
https://developers.openai.com/api/docs/deprecations ,
https://developers.openai.com/api/docs/changelog . All checked 2026-11-30.

## Recommended defaults (models page)

"If you're unsure where to start": `gpt-6.2-astra` (flagship, complex
reasoning and coding). Balance of intelligence and cost: `gpt-6.2-sol`.
Cost-sensitive, high volume: `gpt-6-luna`. The four "flagship" cards on the
models page are gpt-6.2-astra, gpt-6.2-sol, gpt-6.1-terra, gpt-6-luna. All
take text + image input, text output, and are available through Responses.

Tier words, most to least capable: **Astra > Sol > Terra > Luna**. From
gpt-5.6 on there are no `-mini` / `-nano` / `-pro` model ids: "pro" is
`reasoning.mode: "pro"` (Responses, GPT-5.6 and GPT-6 models; billed at the
model's normal token rates but does more work).

## Current text models

Prices USD per 1M tokens, Standard tier, short context (<= 272K input).
"30m write" / "12h write" are cache-write rates (GPT-5.6+ only; 12h is a
Responses-only option). Long context (> 272K input) on the 1.05M models: 2x
input/cache rates and 1.5x output for the whole request.

| Model id | Input | Cached | 30m write | 12h write | Output | Context | Max out | Knowledge cutoff |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `gpt-6.2-astra` | 8.00 | 0.40 | 10.00 | 20.00 | 40.00 | 1,050,000 (max input 922K) | 128,000 | 2026-05-18 |
| `gpt-6.2-sol` | 2.00 | 0.10 | 2.50 | 5.00 | 10.00 | 1,050,000 | 128,000 | 2026-06-01 |
| `gpt-6.1-terra` | 1.00 | 0.05 | 1.25 | 2.50 | 5.00 | 1,050,000 | 128,000 | 2026-06-01 |
| `gpt-6.1-sol` | 2.00 | 0.10 | 2.50 | 5.00 | 10.00 | 1,050,000 | 128,000 | 2026-04-30 |
| `gpt-6-astra` | 10.00 | 1.00 | 12.50 | 25.00 | 50.00 | 1,050,000 | 128,000 | 2026-04-30 |
| `gpt-6-sol` | 2.00 | 0.20 | 2.50 | 5.00 | 10.00 | 1,050,000 | 128,000 | 2026-04-20 |
| `gpt-6-luna` | 0.10 | 0.01 | 0.125 | 0.25 | 0.50 | 1,050,000 (max input 922K) | 128,000 | 2026-05-18 |
| `gpt-5.6-sol` (alias `gpt-5.6`) | 4.00 | 0.40 | 5.00 | 10.00 | 20.00 | 1,050,000 | 128,000 | 2026-02-16 |
| `gpt-5.6-terra` | 2.00 | 0.20 | 2.50 | 5.00 | 12.00 | 1,050,000 | 128,000 | 2026-02-16 |
| `gpt-5.6-luna` | 0.20 | 0.02 | 0.25 | 0.50 | 1.20 | 1,050,000 | 128,000 | 2026-02-16 |
| `gpt-5.5` (snapshot `gpt-5.5-2026-04-23`) | 5.00 | 0.50 | - | - | 30.00 | 1,050,000 | 128,000 | 2025-12-01 |
| `gpt-5.5-pro` | 30.00 | - | - | - | 180.00 | 1,050,000 | 128,000 | 2025-12-01 |
| `gpt-5.4` (snapshot `gpt-5.4-2026-03-05`) | 2.50 | 0.25 | - | - | 15.00 | 1,050,000 | 128,000 | 2025-08-31 |
| `gpt-5.4-pro` | 30.00 | - | - | - | 180.00 | 1,050,000 | - | - |
| `gpt-5.4-mini` | 0.75 | 0.075 | - | - | 4.50 | 400,000 | 128,000 | 2025-08-31 |
| `gpt-5.2` (snapshot `gpt-5.2-2025-12-11`) | 1.75 | 0.175 | - | - | 14.00 | 400,000 | 128,000 | 2025-08-31 |
| `gpt-5.2-pro` | 21.00 | - | - | - | 168.00 | 400,000 | - | - |
| `chat-latest` | 5.00 | 0.50 | - | - | 30.00 | 400,000 (max input 272K) | 128,000 | 2026-04-20 |
| `gpt-5-search-api` | 1.25 | 0.125 | - | - | 10.00 | 200k (web search guide) | - | - |

Notes:
- Cache reads are 0.1x input on GPT-5.6+ except 0.05x on gpt-6.2-astra,
  gpt-6.2-sol, gpt-6.1-sol, gpt-6.1-terra (prompt-caching guide). The table
  above is the pricing page's numbers, which agree.
- GPT-5.6 Sol's $4/$20 is "promotional pricing" announced 2026-08-21 to run
  "at least through November 21, 2026" (changelog). The pricing page still
  showed $4/$20 on 2026-11-30.
- Batch = 50% of Standard for every model listed with batch rates. Fast
  (formerly Priority) = 2x Standard. Flex = 50% of Standard but "will not be
  added to new models"; not offered on gpt-6.2-astra/sol.
- Background mode with 2h / 8h windows (beta since 2026-11-17): 30% / 40%
  below Standard on gpt-6.2-astra, gpt-6.2-sol, gpt-6.1-terra, gpt-6-luna.
- Regional processing (data residency) endpoints: +10% for models released
  on or after 2026-03-05.
- The pricing page lists Batch rates for gpt-5.2-pro and gpt-5.4-pro while
  their model pages say Batch "Not supported" - the docs contradict each
  other; CourseForge never queues them.
- `chat-latest`: "points to the latest Instant model currently used in
  ChatGPT", "regularly updated", listed under "ChatGPT models, not
  recommended for API use". Its page lists no reasoning row.

## Reasoning effort support (model pages + reasoning guide)

Values: `none`, `minimal`, `low`, `medium`, `high`, `xhigh`, `max`.

| Model | Accepted | Default |
| --- | --- | --- |
| gpt-6.2-astra, gpt-6.2-sol | low, medium, high, xhigh, max (`none` rejected) | not stated on the page; guide says "Start with `medium`" |
| gpt-6-astra | low, medium, high, xhigh, max (`none` = HTTP 400) | not stated |
| gpt-6.1-sol | low, medium, high, xhigh, max (no `none`/`minimal`) | medium |
| gpt-6.1-terra, gpt-6-sol, gpt-6-luna | none, low, medium, high, xhigh, max | medium |
| gpt-5.6-sol/terra/luna | none, low, medium, high, xhigh, max | medium |
| gpt-5.5 | none, low, medium, high, xhigh | medium |
| gpt-5.5-pro | medium, high, xhigh | high |
| gpt-5.4, gpt-5.4-mini, gpt-5.2 | none, low, medium, high, xhigh | **none** |

GPT-6.2 migration guidance: "If you currently use `none` or `minimal`, use
`low` instead."

Sampling parameters: the GPT-6.2 guide says omit `temperature`, `top_p`,
`logprobs`, `top_logprobs` (Chat Completions) / `temperature`, `top_p`,
`top_logprobs` (Responses), with no exception documented. The GPT-6 Astra
release note: no `none` effort, no custom `temperature`/`top_p`, no
logprobs. Other model pages do not say. Treat them as unsupported on every
GPT-5.x, GPT-6.x and o-series model.

Function calling: Chat Completions supports function calling on gpt-6-sol and
gpt-6-luna only with `reasoning_effort: "none"`; GPT-6.2 requires Responses
for tool calling; GPT-6 Astra and GPT-6.1 Sol have no function calling on
Chat Completions.

## Endpoint support matrix (from each model page's "Endpoints" table)

| Model | Chat Completions | Responses | Batch |
| --- | --- | --- | --- |
| gpt-6.2-astra, gpt-6.2-sol, gpt-6.1-terra, gpt-6.1-sol, gpt-6-sol, gpt-6-astra, gpt-6-luna | yes | yes | yes |
| gpt-5.6-sol, gpt-5.6-terra, gpt-5.6-luna | yes | yes | yes |
| gpt-5.5, gpt-5.4, gpt-5.4-mini, gpt-5.2, gpt-5.1, gpt-5, gpt-5-mini, gpt-5-nano | yes | yes | yes |
| gpt-4.1, gpt-4.1-mini, gpt-4o, gpt-4o-mini, o3 | yes | yes | yes |
| **chat-latest** | yes | yes | **no** |
| **gpt-5.5-pro, gpt-5-pro, o3-pro** | **no** | yes | yes (so only via `/v1/responses` lines) |
| **gpt-5.4-pro, gpt-5.2-pro, gpt-5.3-codex, gpt-5.6-cyber** | **no** | yes | **no** |
| gpt-6-cyber | yes | yes | **no** |
| gpt-oss-120b (on OpenAI's API) | **no** | yes | yes |
| gpt-5-search-api | yes (search model) | page 404s | **UNVERIFIED** |

Cyber models (`gpt-6-cyber`, `gpt-5.6-cyber`, `gpt-5.5-cyber-preview`) need
Daybreak trusted access; a request without it returns 403 (Responses
reference, `access_programs`).

## Model listing

`GET /v1/models` -> `{"object": "list", "data": [{"id", "object":
"model", "created", "owned_by", "shutdown_date"}]}`. `shutdown_date` is a
date string or null. Nothing else: no capabilities, context or modality.
`GET /v1/models/{id}` returns the same object.

## Deprecation and shutdown timeline

Shutdown dates as listed on the deprecations page (announcement date in
brackets). Fine-tuned models follow their base model's schedule.

Already shut down by 2026-11-30 (selection relevant to text generation):
- 2025-07-14 `gpt-4.5-preview`; 2025-07-28 `o1-preview`; 2025-10-27
  `o1-mini`, text-moderation models.
- 2026-02-12 `codex-mini-latest`; 2026-02-17 `chatgpt-4o-latest`.
- 2026-03-26 `gpt-4-0314`, `gpt-4-0125-preview`, `gpt-4-turbo-preview`.
- 2026-05-07 gpt-4o realtime/audio previews; 2026-05-12 DALL-E 2/3,
  Realtime beta header.
- 2026-07-23 `gpt-4o-search-preview(-2025-03-11)`,
  `gpt-4o-mini-search-preview(-2025-03-11)`, `computer-use-preview`,
  `gpt-5-chat-latest`, `gpt-5.1-chat-latest`, `gpt-5-codex`,
  `gpt-5.1-codex`, `gpt-5.1-codex-max`, `gpt-5.1-codex-mini`,
  `gpt-5.2-codex`, `o3-deep-research`, `o4-mini-deep-research` (+ snapshots).
- 2026-08-10 `gpt-5.2-chat-latest`, `gpt-5.3-chat-latest`.
- 2026-08-26 **Assistants API**.
- 2026-09-24 Videos API and sora-2 models.
- 2026-09-28 `gpt-3.5-turbo-instruct`, `babbage-002`, `davinci-002`,
  `gpt-3.5-turbo-1106`.
- 2026-10-01 `gpt-5.4-cyber`.
- 2026-10-23 `gpt-3.5-turbo(-0125)`, `gpt-4(-0613)`, `gpt-4-turbo(-2024-04-09)`,
  `gpt-4-1106-preview`, `gpt-4o-2024-05-13`, `gpt-4.1-nano(-2025-04-14)`,
  `o1(-2024-12-17)`, `o1-pro`, `o3-mini(-2025-01-31)`, `o4-mini(-2025-04-16)`,
  `gpt-image-1`.
- 2026-11-30 (scheduled, the day of checking) `/v1/prompts`, Evals
  platform, Agent Builder.

Upcoming:
- 2026-12-01 `gpt-image-1-mini`, `gpt-image-1.5`, `chatgpt-image-latest`.
- 2026-12-11 `gpt-5(-2025-08-07)` -> gpt-6.1-sol; `gpt-5-mini` ->
  gpt-6.1-terra; `gpt-5-nano` -> gpt-6-luna; `gpt-5-pro`, `o3-pro` ->
  gpt-6.1-sol with `reasoning.mode: pro`; `o3(-2025-04-16)` -> gpt-6.1-sol.
- 2026-12-15 self-serve fine-tuning job creation.
- 2027-01-06 tts-1, tts-1-hd, gpt-4o-mini-tts.
- 2027-01-11 GPT-5.2/5.4/5.4 mini with EU residency on `fast`/`priority`.
- 2027-01-14 `gpt-4o-2024-08-06`, `gpt-4o-2024-11-20`,
  `gpt-4o-mini-2024-07-18`, `gpt-4.1-2025-04-14`,
  `gpt-4.1-mini-2025-04-14` -> gpt-6-luna.
- 2027-01-20 gpt-realtime, gpt-realtime-mini, gpt-audio(-mini) families.
- 2027-02-01 `gpt-5.5-cyber-preview`; 2027-02-10 `gpt-image-2`.
- 2027-02-26 whisper-1, gpt-4o-transcribe family, `/v1/audio/translations`.
- 2027-04-01 `gpt-5.1(-2025-11-13)`, `gpt-5.3-codex` -> gpt-6-sol;
  `gpt-5.4-nano(-2026-03-17)` -> gpt-6-luna.

## Release history worth knowing (changelog)

- 2026-03-05 GPT-5.4 / 5.4 Pro (1M context). 2026-03-17 5.4 mini / nano.
- 2026-04-24 GPT-5.5 (default effort medium) and 5.5 Pro (Responses only).
- 2026-05-05/28 `chat-latest` snapshots (the bare alias).
- 2026-07-09 GPT-5.6 family (Sol/Terra/Luna): explicit prompt caching,
  `max` effort, Pro mode, persisted reasoning.
- 2026-07-30 Priority renamed Fast; 5.6 Luna -80%, Terra -20%.
- 2026-09-03 GPT-6 Astra. 2026-09-22 GPT-6 Sol and Luna. 2026-09-29
  GPT-6.1 Sol. 2026-10-26 GPT-6.1 Terra.
- 2026-10-20 12-hour prompt caching (writes 2.5x).
- 2026-11-17 GPT-6.2 Astra and Sol (instructions appended after input;
  reasoning dropped after prefix edits); background 2h/8h windows beta.
