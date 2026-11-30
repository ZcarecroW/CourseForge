---
name: mcp-server
description: The Model Context Protocol from a server implementer's view as it stood on 2026-11-30 - the current revision 2026-07-28 (stateless; no initialize, no sessions, per-request `_meta` envelope with protocolVersion and clientCapabilities, mandatory server/discover, resultType on every result, MCP-Protocol-Version / Mcp-Method / Mcp-Name headers with HeaderMismatch -32020, UnsupportedProtocolVersion -32022, MissingRequiredClientCapability -32021, 404 for unknown methods, ttlMs/cacheScope caching, MRTR input_required / inputRequests / inputResponses / requestState replacing server-initiated requests, form vs URL elicitation modes, subscriptions/listen, tasks moved to an extension, ping and logging/setLevel removed, Roots/Sampling/Logging/DCR deprecated) and the four legacy handshake revisions 2024-11-05, 2025-03-26, 2025-06-18, 2025-11-25 a dual-era server must still answer; Streamable HTTP, Origin/403, batching, OAuth 2.1 authorization (protected resource metadata, resource indicators, CIMD, no tokens in query strings), tools (structuredContent, outputSchema, annotations, unknown tool = -32602, isError for execution errors), security best practices; the current client configuration formats for Claude Code, the Claude desktop app / claude.ai custom connectors, OpenAI Codex, Cursor, VS Code (Copilot) and Gemini CLI; and exactly how CourseForge implements all of it with its invariants and how to add a tool so the parity tests stay green. Load it before touching src/Mcp/** (Server.php, Tools.php, Tool.php, Schema.php, Scopes.php, Prompts.php, Guide.php, Ask.php, NeedsInput.php, RequestState.php, Resolve.php, Args.php, Handlers/*), api/mcp.php, src/Domain/McpClients.php, src/Api/ConnectController.php, assets/js/core/mcpclients.js, assets/js/views/ConnectView.js, tests/mcp-current.test.php, tests/mcp-protocol.test.php, tests/mcp-parity.test.php, tests/mrtr.test.php, tests/scopes.test.php, docs/pages/mcp.md or mcp-tools.md, and whenever a task mentions MCP, Model Context Protocol, an MCP tool, tools/list, tools/call, server/discover, initialize, protocol version, 2026-07-28, 2025-11-25, MRTR, elicitation, requestState, resultType, Mcp-Session-Id, MCP-Protocol-Version, Streamable HTTP, SSE, connectors, `claude mcp add`, claude_desktop_config.json, .mcp.json, config.toml mcp_servers, .cursor/mcp.json, .vscode/mcp.json, ~/.copilot/mcp-config.json or Gemini settings.json mcpServers. Training data from before late 2026 is wrong about much of this; re-verify with the URLs in the Sources section.
---

# MCP for server implementers - state of 2026-11-30

Everything here was checked against modelcontextprotocol.io and the clients'
own documentation on **2026-11-30** unless marked **[unverified]**. Long
material lives in `references/`:

- [references/spec-2026-07-28.md](references/spec-2026-07-28.md) - the current
  revision in depth: envelope, errors, transport, headers, discovery, caching,
  tools, MRTR, elicitation, subscriptions, deprecations, with JSON.
- [references/legacy-revisions.md](references/legacy-revisions.md) - what each
  handshake revision added/removed, the `initialize` exchange, legacy
  Streamable HTTP, the batching gap.
- [references/authorization.md](references/authorization.md) - OAuth 2.1 for an
  MCP resource server, what Claude's client adds, CourseForge's token model.
- [references/clients.md](references/clients.md) - verified configuration for
  Claude Code, Claude desktop/claude.ai, Codex, Cursor, VS Code, Gemini CLI,
  and which clients speak 2026-07-28.
- [references/courseforge-implementation.md](references/courseforge-implementation.md) -
  file map, request pipeline in order, result shaping, MRTR internals, tool
  invariants, how to add a tool, tests, change log and open proposals.

---

## 1. If your training data is older than late 2026, these are wrong

| You may remember | True on 2026-11-30 |
|---|---|
| Latest revision is 2025-06-18 or 2025-11-25 | **2026-07-28** is current; a draft accumulates on top (no release yet). |
| Every connection starts with `initialize` / `notifications/initialized` | Removed in 2026-07-28. Every request carries `_meta` with `io.modelcontextprotocol/protocolVersion` and `io.modelcontextprotocol/clientCapabilities` (both required). |
| Servers mint `Mcp-Session-Id`; DELETE ends a session | Sessions are gone. Never mint or echo one; GET and DELETE get 405. |
| GET opens a server-to-client SSE stream | Gone; long-lived notifications use `subscriptions/listen` (a POST whose response is an SSE stream). |
| Servers send `elicitation/create` / `sampling/createMessage` requests | Gone; **MRTR**: the server returns `resultType: "input_required"` with `inputRequests`, the client retries with `inputResponses` and `requestState`. |
| Results are free-form objects | Every result has **`resultType`** (`"complete"` / `"input_required"`). |
| `ping`, `logging/setLevel` exist | Removed. Log level is per request (`io.modelcontextprotocol/logLevel`); Logging, Roots, Sampling are deprecated. |
| Unknown method is a JSON-RPC error with HTTP 200 | Modern: **HTTP 404** + JSON-RPC `-32601`. |
| Version mismatch is negotiated in `initialize` | `UnsupportedProtocolVersionError` **-32022**, HTTP 400, `data.supported` / `data.requested`; `server/discover` (mandatory for servers) lists versions up front. |
| Error codes -32001/-32003/-32004 for header/capability/version | Renumbered: **-32020** HeaderMismatch, **-32021** MissingRequiredClientCapability, **-32022** UnsupportedProtocolVersion. `-32002` (resource not found) is now `-32602`. |
| Headers are optional apart from the session | `MCP-Protocol-Version`, `Mcp-Method`, and `Mcp-Name` (for `tools/call`, `resources/read`, `prompts/get`) are **required** on modern requests; mismatch or absence = 400 `-32020`. |
| Lists are fetched fresh every time | `server/discover`, `tools/list`, `prompts/list`, `resources/*` MUST carry `ttlMs` and `cacheScope` (`public`/`private`). |
| Tasks are an experimental core feature | Moved to the official extension `io.modelcontextprotocol/tasks` (polling `tasks/get`, `tasks/update`, no `tasks/list`). |
| `structuredContent` must be an object | Any JSON value in 2026-07-28; still an **object** in 2025-06-18/2025-11-25. |
| URL elicitation uses `elicitationId` + `notifications/elicitation/complete` | Both removed; correlate through `requestState`. |
| Dynamic Client Registration is the way clients register | **Deprecated**; Client ID Metadata Documents preferred. |
| Claude Code cuts server instructions at 2 KB | **4,096** characters since v2.1.296. |
| `claude_desktop_config.json` takes remote servers | It documents stdio servers only; remote = **custom connector** (Customize > Connectors), reached from Anthropic's cloud. |
| VS Code MCP config is `.vscode/mcp.json` with `servers` | Still works, but that "Local harness" is deprecated (removal February 2027); new setups use `~/.copilot/mcp-config.json` or workspace `.mcp.json` with `mcpServers`. |
| No client speaks the stateless revision | Claude Code does (v2 runtime); Codex behind a flag; Cursor, VS Code, Gemini CLI do not. Keep the legacy path. |

## 2. Revision timeline

| Revision | Status | Headline for a server |
|---|---|---|
| 2024-11-05 | Final | `initialize`; HTTP+SSE transport (now Deprecated). |
| 2025-03-26 | Final | Streamable HTTP, OAuth 2.1, batching (MUST receive), tool annotations. |
| 2025-06-18 | Final | Batching removed; `structuredContent`/`outputSchema`; elicitation; PRM + resource indicators; `MCP-Protocol-Version` header. |
| 2025-11-25 | Final | Icons, URL elicitation, CIMD, experimental tasks, input validation = tool error, 403 for bad Origin, JSON Schema 2020-12 default. |
| **2026-07-28** | **Current** | Stateless, `server/discover`, `resultType`, MRTR, required headers, caching hints, `subscriptions/listen`, error code allocation, deprecations. |

Version strings are dates of the last backwards-incompatible change; a revision
can receive compatible changes without a new string.

## 3. A modern exchange, end to end

```http
POST /mcp HTTP/1.1
Content-Type: application/json
Accept: application/json, text/event-stream
Authorization: Bearer <token>
MCP-Protocol-Version: 2026-07-28
Mcp-Method: tools/call
Mcp-Name: get_weather

{"jsonrpc":"2.0","id":7,"method":"tools/call","params":{
  "name":"get_weather","arguments":{"location":"Leeds"},
  "_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28",
           "io.modelcontextprotocol/clientInfo":{"name":"ExampleClient","version":"1.0.0"},
           "io.modelcontextprotocol/clientCapabilities":{"elicitation":{"form":{}}}}}}
```

```json
{"jsonrpc":"2.0","id":7,"result":{
  "resultType":"complete",
  "content":[{"type":"text","text":"{\"temp_c\":11}"}],
  "structuredContent":{"temp_c":11},
  "isError":false,
  "_meta":{"io.modelcontextprotocol/serverInfo":{"name":"example","version":"1.0.0"}}}}
```

Discovery (servers MUST implement; clients MAY skip it):

```json
{"jsonrpc":"2.0","id":1,"result":{"resultType":"complete",
  "supportedVersions":["2026-07-28","2025-11-25"],
  "capabilities":{"tools":{"listChanged":false}},
  "instructions":"...",
  "_meta":{"io.modelcontextprotocol/serverInfo":{"name":"example","version":"1.0.0"}},
  "ttlMs":600000,"cacheScope":"private"}}
```

## 4. Transport rules a server must get right (Streamable HTTP)

- One endpoint, POST. Body = one request or one notification. No batches.
- Notification accepted -> **202, empty body**. A message without `id` is a
  notification whatever its method; never run it as a request.
- Request ids are strings or integers, never `null`.
- Answer `application/json` or a per-request `text/event-stream` (progress /
  log notifications, then the response; no server requests on it; add
  `X-Accel-Buffering: no`). No resumability.
- Validate `Origin` on every request; present and invalid -> **403** (body may
  be a JSON-RPC error with no `id`).
- Status map: unknown method 404 (+`-32601`), unsupported version 400
  (`-32022`), header problems 400 (`-32020`), missing `_meta` fields 400
  (`-32602`), required capability missing 400 (`-32021`), GET/DELETE 405.
- Decode `=?base64?...?=` header values before comparing with the body.
- A request with no version header and no `_meta` MAY be treated as
  2025-03-26 (only if you support pre-2025-06-18 clients).
- Closing the SSE response stream = cancellation; stop work, send nothing more.

## 5. Dual-era design (what CourseForge does)

A server that wants today's clients must answer both:

- **Legacy request** (an `initialize`, or no modern `_meta`): answer as the
  negotiated legacy revision. `initialize` echoes the client's version if
  supported, else your newest legacy one. No `resultType`, no caching hints,
  `serverInfo` in the `initialize` result, unknown method as HTTP 200 + error
  (a legacy client reads any 4xx as a dead server), `ping` -> `{}`.
- **Modern request** (`_meta` protocolVersion = 2026-07-28, or
  `server/discover`): require the envelope and headers, add `resultType` and
  `_meta.serverInfo`, caching hints on lists, 404 for unknown methods.
- List legacy versions in `supportedVersions` / `data.supported` after the
  modern one (the spec's own example does).
- Decide the era **per request**, never remember it.
- Dual-era clients probe with a modern request and fall back to `initialize`
  only when a 4xx body is *not* a recognised modern error; 401/403/5xx are
  never era evidence (TS SDK v2).

## 6. Tools

- `tools/list`: deterministic order; may vary by the request's authorization
  (scopes), never by connection; paginate with `cursor`/`nextCursor` if large.
- Definition: `name` (1-128 of `A-Za-z0-9_.-`), `title`, `description`,
  `inputSchema` (object schema, never null; empty =
  `{"type":"object","additionalProperties":false}`), optional `outputSchema`,
  `annotations` (`readOnlyHint`, `destructiveHint`, `idempotentHint`,
  `openWorldHint`, `title`), `icons`, `_meta`.
- PHP pitfall: an empty `properties` array encodes as `[]`; use `new
  stdClass()`. Same for an empty result object (`ping` -> `{}`).
- **Unknown tool or malformed call = JSON-RPC error `-32602`.** Bad argument
  values, failed upstream calls and business-rule refusals = a result with
  `isError: true` and a sentence the model can act on.
- With `outputSchema`, `structuredContent` MUST conform. Without it, send
  structured content **as an object** if any legacy client may read it, and
  always mirror it in a text block.
- Annotations are hints, untrusted by clients; enforce access in the handler.
- Cross-call state: an opaque, unguessable handle in a tool argument, checked
  against the caller every time.

## 7. MRTR and elicitation

- Only `tools/call`, `prompts/get`, `resources/read` may return
  `input_required`. Include `inputRequests` and/or `requestState`.
- Only ask for what the client declared: `elicitation: {}` = form only;
  `{form:{}}` / `{form:{}, url:{}}` include form; `{url:{}}` = **no forms**.
  No `elicitation` = no `elicitation/create` at all.
- Form schemas: flat object of string/number/integer/boolean/enum (single or
  multi-select), with `title`/`description`/`default`. **Never** passwords,
  API keys, tokens or payment data in a form - use URL mode.
- `requestState` is attacker-controlled: HMAC/AEAD it, bind principal, expiry,
  method and a digest of the arguments, and burn it server-side if it must be
  single-use (a TTL is not single use).
- Retries have a new JSON-RPC id, the same params, plus `inputResponses`
  (`{key: {action: accept|decline|cancel, content?}}`) and `requestState`.
  Respect `decline`; `cancel` may be re-asked later; missing answers -> ask
  again rather than error. Never do the irreversible thing before the answer.

## 8. Caching

`ttlMs` (>= 0, a freshness hint) and `cacheScope` on discover/list/read
results; `private` whenever the result depends on the caller's credentials
(per-account tool lists are private). Never on `input_required` or MRTR
retries.

## 9. Authorization in one paragraph

Optional. If you do OAuth: you are an OAuth 2.1 resource server; implement
RFC 9728 Protected Resource Metadata; answer 401 with `WWW-Authenticate:
Bearer resource_metadata="...", scope="..."`; validate audience (RFC 8707); 403
`insufficient_scope` for step-up; never accept or forward tokens issued for
something else; tokens only in the `Authorization` header, **never in the query
string**; prefer CIMD over the now-deprecated DCR. Custom schemes (a static
application token, like CourseForge's) are allowed by the base spec. Details
and Claude's specific requirements: references/authorization.md.

## 10. Security checklist for a server

- Origin validation (403), authentication on every request, bind locally to
  127.0.0.1 when local.
- Treat every field of the request - including `requestState`, headers,
  `clientInfo` - as untrusted; never use `clientInfo`/`serverInfo` for
  security decisions.
- Validate tool inputs, enforce access control in handlers, rate-limit,
  sanitise outputs, cap result sizes on the server (clients' limits are not
  your bound).
- No token passthrough; no secrets in elicitation forms or URL-mode URLs; URL
  elicitation must verify that the opener is the requesting user.
- Bind state handles to the authenticated principal; unguessable, expiring.
- Never mark secrets with `x-mcp-header` (headers are visible to proxies).
- `$ref` to network URIs must not be auto-dereferenced; bound schema
  composition depth.
- Source: https://modelcontextprotocol.io/docs/2026-07-28/tutorials/security/security_best_practices

## 11. Client configuration at a glance (details: references/clients.md)

| Client | Where | Shape |
|---|---|---|
| Claude Code | `claude mcp add --transport http NAME URL --header "Authorization: Bearer TOKEN"` (`--scope user` for everywhere); or `.mcp.json` | `{"mcpServers":{"n":{"type":"http","url":...,"headers":{...}}}}`, `${VAR}` expands |
| Claude desktop / claude.ai | Customize > Connectors > Add custom connector (Team/Enterprise: Owner, Organization settings > Connectors) | URL + "No sign in" + Request headers (beta) or OAuth; public HTTPS on 443, from Anthropic's cloud; 240 s per call |
| OpenAI Codex | `~/.codex/config.toml` (or trusted project `.codex/config.toml`) | `[mcp_servers.n]` `url`, `bearer_token_env_var`, `tool_timeout_sec` (default 60) |
| Cursor | `.cursor/mcp.json` / `~/.cursor/mcp.json` | `{"mcpServers":{"n":{"url":...,"headers":{...}}}}`, `${env:NAME}` |
| VS Code (Copilot) | `~/.copilot/mcp-config.json` or workspace `.mcp.json` (old: `.vscode/mcp.json` with `servers`) | `{"mcpServers":{"n":{"type":"http","url":...,"headers":{...},"tools":["*"]}}}`, `${NAME}` |
| Gemini CLI | `~/.gemini/settings.json` / `.gemini/settings.json` | `{"mcpServers":{"n":{"httpUrl":...,"headers":{...}}}}` (newer: `type: "http"` + `url`), `$VAR` expands |

## 12. How CourseForge maps onto all this

Endpoint `api/mcp.php` -> `CourseForge\Mcp\Server::handle()`. Dual-era,
stateless, JSON responses only (never SSE, never a held stream). Constants in
`Server`: `MODERN = '2026-07-28'`, `LEGACY = [2025-11-25, 2025-06-18,
2025-03-26, 2024-11-05]`, `SUPPORTED = MODERN + LEGACY`, `LIST_TTL_MS = 600000`.

Invariants that tests hold (break one and a test fails):

1. Era is decided per request (`isModern()`): `server/discover` or requested
   version `2026-07-28` -> modern; `initialize` -> legacy.
2. Modern requests without `_meta` protocolVersion + clientCapabilities ->
   `-32602` 400; without matching `MCP-Protocol-Version`, `Mcp-Method`,
   `Mcp-Name` -> `-32020` 400 (`assertModernEnvelope()`). Legacy requests are
   never asked for headers, but a header that *is* sent must match
   (`assertHeadersMatch()`).
3. Notifications (no `id`) -> 202 before any check that could produce an
   error.
4. Unknown method -> `-32601` with HTTP 404 (modern) / 200 (legacy).
5. Modern results: `resultType` + `_meta.serverInfo`; lists carry `ttlMs:
   600000`, `cacheScope: private`. Legacy results carry none of these.
6. Unknown or hidden tool -> `-32602` (`Tools::available()` checked in
   `callTool()` first); handler `HttpException` -> `isError` result.
7. `structuredContent` only for non-empty associative arrays; results cut on
   the server at the tool's `maxResultChars` (<= 500,000) or 120,000 chars.
8. Elicitation only when modern **and** form declared; otherwise the plain
   refusal naming the argument (`insteadSay`). Only `apply_structure` asks.
9. `requestState`: HMAC-SHA256 with a per-installation secret, bound to
   connection id, username, tool, argument digest; 15-minute expiry;
   single-use via `mcp_continuations`.
10. Tokens: `cf4_` + 32 random bytes, SHA-256 at rest, role/disabled/reset read
    per request; header first, `?token=` fallback (documented trade-off);
    scopes narrow and never widen; `whoami` always visible; `admin` needs an
    admin account; password-change-due accounts reach three tools only.
11. Tool definitions: explicit annotations, `additionalProperties: false`,
    empty properties as `{}`, spend warning appended, deterministic registry
    order, `anthropic/maxResultSizeChars` in `_meta` when declared.
12. Every browser capability has a tool (`tests/mcp-parity.test.php`); every
    scope group holds a tool (`tests/scopes.test.php`).

Adding a tool, step by step, and the full pipeline order:
references/courseforge-implementation.md.

## 13. Pitfalls seen in this codebase or common in PHP servers

- `json_decode(..., true)` turns `{}` and `[]` into the same `[]`: decide
  "is this a batch?" from the raw text (`[` first), and "is this an object?"
  is unanswerable after decoding - send `new stdClass()` for empty objects.
- `(string)` on request data that might be an array logs a warning and yields
  `"Array"`; use a `text()` helper that returns `''` for non-strings.
- PHP's `+` keeps the **left** operand: `['resultType' => 'complete'] +
  $result` would not overwrite an existing `input_required`, which is the
  point; the reverse order would relabel a question as an answer.
- `Server::send()` calls `exit`, so `handle()` cannot be unit-tested in
  process; the end-to-end test runs `php -S` and talks over a raw socket
  (`$http_response_header` is deprecated in PHP 8.5; do not use it).
- Apache CGI/FastCGI drops `Authorization` unless re-exposed (`.htaccess`
  rule); the server also reads `REDIRECT_HTTP_AUTHORIZATION`.
- A tool that blocks for minutes: Claude Code aborts an HTTP call silent for 5
  minutes (`CLAUDE_CODE_MCP_TOOL_IDLE_TIMEOUT`); Claude chat connectors stop at
  240 s; Codex defaults to 60 s (`tool_timeout_sec`). Prefer queued work
  (`start_run`) for long jobs.
- Proxies that strip unknown headers break modern requests (`-32020`); the
  error names the missing header.
- A client that declares `elicitation: {url: {}}` only must not get a form -
  easy to miss because `{}` (form only) is far more common.

## 14. How to re-verify (do this when the date has moved on)

1. Current revision and its changelog:
   - https://modelcontextprotocol.io/specification/versioning (look for
     "The current protocol version is")
   - https://modelcontextprotocol.io/specification/latest/changelog
   - https://modelcontextprotocol.io/specification/draft/changelog (what is
     coming)
   Append `.md` to any spec URL for raw Markdown.
2. If a revision newer than 2026-07-28 exists: read its changelog, then
   `basic/versioning`, `basic/index`, `basic/transports/streamable-http`,
   `server/tools`, `basic/patterns/mrtr`, `client/elicitation`; add it to
   `Server::SUPPORTED` only once every MUST in its changelog is handled, and
   decide whether `MODERN` becomes a list.
3. Schema source of truth:
   https://github.com/modelcontextprotocol/modelcontextprotocol/blob/main/schema/2026-07-28/schema.ts
4. Clients: the URLs in references/clients.md; for which revision a client
   speaks, its release notes or source (Codex `protocol_mode.rs`, Gemini
   `packages/core/package.json`, VS Code issue #329848, the Cursor forum).
5. Live probe of an installation (replace URL/TOKEN): the two `curl`
   commands at the end of references/clients.md - one legacy `tools/list`,
   one modern `server/discover` with the full envelope.
6. Tests: `MSYS_NO_PATHCONV=1 docker run --rm -v "<project>:/app" -w /app cf-php:8.6 php -d memory_limit=2G tests/run.php mcp`
   (also `mrtr`, `scopes`, then the full suite on `cf-php:8.6` and
   `cf-php:8.1`).

## Sources (all checked 2026-11-30)

Specification (modelcontextprotocol.io):
- https://modelcontextprotocol.io/specification/versioning
- https://modelcontextprotocol.io/specification/latest/changelog (2026-07-28 key changes)
- https://modelcontextprotocol.io/specification/draft/changelog
- https://modelcontextprotocol.io/specification/2026-07-28/basic/index
- https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning
- https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http
- https://modelcontextprotocol.io/specification/2026-07-28/basic/patterns/mrtr
- https://modelcontextprotocol.io/specification/2026-07-28/basic/patterns/subscriptions
- https://modelcontextprotocol.io/specification/2026-07-28/server/discover
- https://modelcontextprotocol.io/specification/2026-07-28/server/utilities/caching
- https://modelcontextprotocol.io/specification/2026-07-28/server/tools
- https://modelcontextprotocol.io/specification/2026-07-28/client/elicitation
- https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization
- https://modelcontextprotocol.io/specification/2026-07-28/deprecated
- https://modelcontextprotocol.io/docs/2026-07-28/tutorials/security/security_best_practices
- https://raw.githubusercontent.com/modelcontextprotocol/modelcontextprotocol/main/schema/2026-07-28/schema.ts
- https://modelcontextprotocol.io/specification/2025-11-25/changelog
- https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle
- https://modelcontextprotocol.io/specification/2025-06-18/changelog
- https://modelcontextprotocol.io/specification/2025-03-26/changelog
- https://modelcontextprotocol.io/specification/2025-03-26/basic/index

SDKs:
- https://ts.sdk.modelcontextprotocol.io/v2/migration/support-2026-07-28 (headers sent by the v2 client, server refusals, era probing)
- https://github.com/modelcontextprotocol/typescript-sdk/releases , https://github.com/modelcontextprotocol/python-sdk/releases , https://github.com/modelcontextprotocol/rust-sdk/releases (2026-07-28 support; via a research pass)

Clients:
- https://code.claude.com/docs/en/mcp (syntax, scopes, limits, timeouts, runtimes, elicitation modes)
- https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp
- https://claude.com/docs/connectors/building/authentication
- https://claude.com/docs/connectors/building/index (150k chars, 240 s)
- https://claude.com/docs/connectors/custom/add-unlisted.md (via a research pass)
- https://developers.openai.com/codex/mcp and https://learn.chatgpt.com/docs/config-file/config-reference (via a research pass)
- https://cursor.com/docs/context/mcp (via a research pass)
- https://code.visualstudio.com/docs/copilot/reference/mcp-configuration
- https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers
- https://github.com/google-gemini/gemini-cli/blob/main/docs/tools/mcp-server.md
- https://github.com/google-gemini/gemini-cli/blob/main/docs/reference/configuration.md
- https://github.com/google-gemini/gemini-cli/blob/main/packages/core/src/config/config.ts
