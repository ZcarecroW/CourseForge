# Features in depth (checked 2026-11-30)

The details behind SKILL.md sections 6-10, for when a change goes beyond what
CourseForge does today.

## Prompt caching

Source: https://platform.claude.com/docs/en/build-with-claude/prompt-caching

- **Two ways in.** Explicit `cache_control` on content blocks (system text
  blocks, tool definitions, message blocks: `text`, `image`, `tool_use`,
  `tool_result`, `document`), or a top-level `cache_control` on the request
  ("automatic caching"), which places one breakpoint on the last cacheable block
  and moves it forward as a conversation grows. They combine; the automatic one
  takes one of the 4 slots. Two documented 400s: all 4 slots already explicit,
  and an explicit marker on the last block with a different TTL from the
  top-level one.
- **Automatic caching is the wrong tool** when the prompt ends in per-request
  content (the write lands after the unique tail and is never read) - exactly
  CourseForge's shape, which is why it uses explicit breakpoints at the end of
  each shared part.
- **TTL.** 5 minutes default, `"ttl": "1h"` for an hour; a read refreshes the
  timer free of charge. Lifetime runs from the **start** of the request that
  wrote or read the entry, so generation time counts against it. Longer TTLs
  must precede shorter ones in the prompt. Break-even: 5m after one read, 1h
  after two.
- **Isolation.** Per workspace on the Claude API, Claude Platform on AWS and
  Foundry; per organisation on Bedrock and Google Cloud. Model-scoped: a
  fallback or model switch starts cold.
- **What invalidates what.** Tool definition changes and model switches
  invalidate everything; system prompt changes invalidate system + messages;
  `tool_choice`, images, thinking or effort *changes* invalidate the messages
  cache (thinking/effort also tools+system on models that render them first).
  Setting effort explicitly to the model default is the same as omitting it.
- **Silent invalidators.** Timestamps, request ids, unsorted JSON, per-user
  strings or conditional sections ahead of a breakpoint.
- **Verify** with `usage.cache_read_input_tokens` on a second identical
  request; `cache_creation` splits writes into `ephemeral_5m_input_tokens` and
  `ephemeral_1h_input_tokens`. Cache diagnostics (send `diagnostics:
  {previous_message_id: ...}` on every request) is GA since 2026-09-23 and needs
  no header any more.
- **Pre-warming**: `max_tokens: 0` returns `content: []`, `stop_reason:
  "max_tokens"` and bills only the write. Rejected with `stream: true`,
  `thinking.type: "enabled"`, `output_config.format`, forced `tool_choice`, the
  top-level `compaction` parameter, and inside a batch.

## Message Batches

Source: https://platform.claude.com/docs/en/build-with-claude/batch-processing

- 100,000 requests or 256 MB per batch, whichever first; 413
  `request_too_large` above (returned by Cloudflare before the API).
- Most batches end within an hour. Results are available once every request
  has finished or after 24 hours; unfinished requests then expire (`expired`,
  not billed).
- Results downloadable for 29 days after **creation**; the batch object stays
  listable afterwards.
- Batches are scoped to the workspace; may overshoot a workspace spend limit
  slightly.
- Every active model supports batches; "almost any" Messages request can be
  batched - vision, tool use including every server tool, system messages,
  multi-turn, thinking, "most beta features". Not allowed: `stream: true`,
  `speed`, `fallbacks`, `max_tokens: 0` (each a per-item validation error).
- `params` validation is asynchronous - errors appear as `errored` results when
  the whole batch has ended.
- `errored` (invalid request or server error) and `canceled` / `expired` are
  not billed.
- Prompt caching works best-effort (30-98% hit rates quoted); use the 1-hour
  TTL for shared context because a batch can run longer than 5 minutes.
- Server tools run their agentic loop in batches with a higher iteration limit;
  hitting it still yields `pause_turn`, continued only by a follow-up request.
- `output-300k-2026-03-24` beta raises `max_tokens` to 300,000 for Opus 5.5,
  Opus 5, Opus 4.8, 4.7, 4.6, Sonnet 5.5, Sonnet 5, Sonnet 4.6, Haiku 5.5 (a
  300K generation can take over an hour).
- In the preserved-thinking world, the batch API's *unset* default for
  `prefix_mismatch_behavior` drops failing thinking blocks rather than erroring
  the item (bundled skill, `error-codes.md`).

## Web search, dynamic filtering and pause_turn

Sources: https://platform.claude.com/docs/en/agents-and-tools/tool-use/web-search-tool,
https://platform.claude.com/docs/en/agents-and-tools/tool-use/server-tools

- Versions: `web_search_20250305` (basic), `web_search_20260209` (dynamic
  filtering), `web_search_20260318` (adds `response_inclusion`; added
  2026-06-11 per the release notes). Web fetch has `web_fetch_20250910` and
  `web_fetch_20260209`.
- Dynamic filtering runs the search from inside code execution
  (`allowed_callers` defaults to `["code_execution_20260120"]` on 20260209+).
  The API provisions the container; do not declare `code_execution` yourself
  (if you do, it must be `code_execution_20260120` or later). Available on
  Claude 4.6 and later models and Mythos Preview. Read
  `capabilities.code_execution.supported` to know in advance.
- `allowed_callers: ["direct"]` turns dynamic filtering off on 20260209+. It is
  **required** on models without programmatic tool calling (validation error
  otherwise) and is the way to use 20260209+ in a ZDR organisation.
- `response_inclusion: "excluded"` drops the nested `server_tool_use` +
  `web_search_tool_result` pairs that a **completed** code-execution call
  consumed; token usage is unchanged. Results from direct calls, and from code
  execution that paused before finishing, are always returned in full so they
  can be sent back.
- `max_uses` caps searches per turn; failed searches count. A turn can span
  requests (a `pause_turn` resume or a tool-result continuation) and earlier
  searches count against the cap, except those run from code execution.
- Domain filters: `allowed_domains` **or** `blocked_domains`, bare domains with
  an optional path (`example.com/blog`), subdomains included, wildcards only in
  the path, ASCII only (homograph risk). Request lists must fit inside the
  organisation's Console lists.
- `user_location`: `type: "approximate"` plus any of `city`, `region`,
  `country` (ISO 3166-1 alpha-2), `timezone` (IANA).
- Results carry `encrypted_content`; citations carry `encrypted_index`. Send
  both back untouched in multi-turn conversations (a modified one is a 400).
  Citation fields `cited_text`, `title`, `url` are not billed as tokens.
- Displaying API output to end users requires citing sources (docs note);
  CourseForge's prompt asks the model for a `## Sources` list instead of using
  the structured citations, which are discarded when text blocks are joined.
- `pause_turn` (server loop limit, 10 iterations per request by default): send
  the paused content back unchanged as an `assistant` turn with the same tools
  (a paused turn can end on a `server_tool_use` whose tool must still be
  declared) and the `container` id; keep every paused response in order. A
  response mixing a server tool with a client tool ends `tool_use` instead.
- Batches: web search is allowed and priced the same, but throttled per
  organisation.
- ZDR: basic web search / web fetch are ZDR-eligible; the dynamic-filtering
  versions are not unless `allowed_callers: ["direct"]`.

## Refusals and server-side fallback

Source: https://platform.claude.com/docs/en/build-with-claude/refusals-and-fallback

- Classifier models: Fable 5.2 / 5.1 / 5, Mythos 5.2 / 5.1, Opus 5.5, Opus 5,
  Sonnet 5.5, Haiku 5.5. A decline can come before any output (empty
  `content`) or mid-stream (discard the partial).
- Branch on `stop_reason == "refusal"` (or `stop_details.type`), never on
  `content` or the inner `stop_details` fields, which can be `null`.
- Server-side fallback: beta on the Claude API and Google Cloud (Anthropic
  managed); not on Bedrock, Vertex or Foundry (use the SDK middleware or a
  manual retry there). Header `server-side-fallback-2026-07-01` supports
  `"default"` and the list; `-2026-06-01` only the list; anything else 400s
  the parameter.
- `"default"` routes by refusal category to Anthropic's recommended model; for
  a category with no recommendation the refusal stands. The routing is not
  published on the Models API.
- Under `-2026-07-01`, the request's `speed`, `output_config.effort`,
  `output_config.task_budget` and `thinking` type fall back to the fallback
  model's defaults where it does not support them; everything else must be
  valid on every model named or the request is rejected up front.
- A rate limit, overload or 5xx on the requested model is returned as-is; if
  the fallback model is rate limited or overloaded, the refusal comes back
  with `stop_details.recommended_model` set.
- Billing: each attempt at its own model's rates; a pre-output decline only in
  the billed categories (`bio`, `frontier_llm`, `reasoning_extraction`);
  `usage.iterations` is the per-attempt record; top-level `usage` is only the
  serving attempt.
- Non-streaming mid-output declines drop the declined partial; the fallback
  answers from scratch with the `fallback` block first.
- Sticky routing sends later turns of a fallen-back conversation straight to
  the fallback model for about an hour (org-scoped content hash; not for ZDR).
- Echoing a fallen-back turn: keep `fallback` blocks in place; drop `thinking`,
  `redacted_thinking`, `connector_text` and unpaired tool blocks before the
  final `fallback` block.
- Message Batches: no server-side fallback (item errors); refusals arrive as
  `succeeded` + `stop_reason: "refusal"`, without fallback credit tokens.
  Resubmit refused items on another model.
- Fallback credit (`fallback-credit-2026-07-01`) reprices a hand-built retry so
  the new model's cache write is not paid twice; the retry body must match the
  refused one exactly. Haiku 5.5 refusals carry no credit.

## Preserved thinking (only relevant to multi-turn or resumed turns)

Source: bundled `claude-api` skill, `shared/model-migration.md` (2026-11-03),
and https://platform.claude.com/docs/en/build-with-claude/preserved-thinking

- Thinking blocks from Opus 5.5, Sonnet 5.5, Haiku 5.5, Fable 5.1 / 5.2 and the
  Mythos counterparts are bound to the model, the account and the conversation
  prefix (`system`, `tools`, every earlier message). Replaying one after an edit
  to that prefix is a 400 (`Invalid signature in thinking block ... bound to a
  different conversation`) for accounts created on or after 2026-08-31 and for
  every account on Fable / Mythos 5.2; older accounts opt in with
  `thinking.block_binding.prefix_mismatch_behavior` under
  `thinking-binding-controls-2026-08-01`.
- Blocks a target model cannot read are dropped unbilled, not rejected.
- CourseForge only ever replays thinking blocks when resuming a `pause_turn`,
  and it changes nothing before them (the resume appends; `container` is not
  part of the checked prefix), so it is safe as long as `post()` never alters
  `system`, `tools` or `messages` between a paused response and its resume.
