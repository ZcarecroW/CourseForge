# How CourseForge implements MCP (state of 2026-11-30)

## File map

| File | Role |
|---|---|
| `api/mcp.php` | The endpoint URL. Boots, calls `Server::handle()`, turns a boot failure into a JSON-RPC `-32603` 500. |
| `src/Mcp/Server.php` | The whole protocol: transport checks, era decision, envelope/header validation, version check, dispatch, tool-call wrapper, MRTR pause, result shaping, auth, Origin, CORS. |
| `src/Mcp/Tools.php` | Registry (`registry()`), filtered catalogue (`catalogue()`), `available()`, `unknown()`, `call()`, `scopes()` for the Connect screen. One visibility rule (`visible()`) used by list, availability and call. |
| `src/Mcp/Tool.php` | One tool: definition + handler closure; `describe()` produces the `tools/list` entry. |
| `src/Mcp/Schema.php` | JSON Schema helpers for tool arguments. |
| `src/Mcp/Scopes.php` | Tool groups (`courses research structure pages details tags runs profiles publish account admin`), `effective()`, per-call `using()`/`usingClient()`. |
| `src/Mcp/Handlers/*.php` | The tools, one class per area, each `tools(): array<Tool>`. |
| `src/Mcp/Prompts.php` | Three prompts (`build_a_course`, `continue_a_course`, `review_a_course`). |
| `src/Mcp/Guide.php` | `get_next_step` logic. |
| `src/Mcp/Ask.php`, `NeedsInput.php`, `RequestState.php` | MRTR: asking a form question, the exception that pauses a call, the signed single-use continuation. |
| `src/Mcp/Args.php`, `Resolve.php` | Argument parsing and course/ownership resolution for handlers. |
| `src/Domain/McpClients.php` | Connections: token issue (hash only), resolve, revoke (with lineage), rename. |
| `src/Api/ConnectController.php` | Browser API for the Connect screen; computes the endpoint URL (`mcp.public_url` or request host + base + `/api/mcp.php`, never `X-Forwarded-Host`). |
| `assets/js/core/mcpclients.js` | Paste-ready client recipes (`MCP_CLIENTS`). |
| `assets/js/views/ConnectView.js` | The Connect screen; shows the token once, the recipe, and the `?token=` URL. |
| `tools/docs-data.php` | Generates the tool reference data (`[[count:tools]]`, `::tool-groups`, `::tools`, `::mcp-prompts`) for `docs/pages/mcp*.md`. |

DB tables (created in `src/Support/Db.php`): `mcp_clients` (token_hash unique,
scopes CSV, expires_at, parent_id, last_used_at, uses) and
`mcp_continuations` (jti primary key, expires_at).

## Request pipeline (`Server::handle()`), in order

1. `Origin` present and not this host / `mcp.allowed_origins` -> **403**,
   JSON-RPC error with no id.
2. `OPTIONS` -> 200 (CORS preflight). Any method but POST -> **405**
   (`Allow: POST, OPTIONS`).
3. `authenticate()`: `mcp.enabled` false -> 404; token from `Authorization:
   Bearer` (also `REDIRECT_HTTP_AUTHORIZATION`, `apache_request_headers()`),
   else `?token=`; `McpClients::resolve()` null -> **401** `WWW-Authenticate:
   Bearer realm="CourseForge"`.
4. Body not a JSON object -> `-32700` 400. Body starting with `[` -> `-32600`
   400 (no batching).
5. **Notification** (no `id` member, or `id: null` on a `notifications/...`
   method) -> **202**, empty body, nothing run. (No method and no id -> 400.)
6. Request id not string/int -> `-32600` 400 (id null). No method -> `-32600`.
7. Era: modern if `server/discover`, or the requested version (`_meta` first,
   then `MCP-Protocol-Version` header) equals `2026-07-28`; `initialize` and
   `notifications/initialized` are always legacy.
8. Modern only - `assertModernEnvelope()`: `_meta` protocolVersion and
   clientCapabilities present (else `-32602` 400); `MCP-Protocol-Version`
   header present and equal to `_meta` (else `-32020` 400); `Mcp-Method`
   present; `Mcp-Name` present for `tools/call`/`prompts/get`/`resources/read`
   (else `-32020` 400).
9. `assertHeadersMatch()` (both eras, when the header is present):
   `Mcp-Method` == method, `Mcp-Name` == `params.name`/`uri`, base64 sentinel
   decoded, undecodable sentinel refused -> `-32020` 400.
10. `versionAccepted()`: empty (no version anywhere = 2025-03-26) or one of
    `SUPPORTED` -> else `-32022` 400 with `supported` and `requested`.
11. `dispatch()`. `HttpException` -> `-32602` (HTTP 200); other `Throwable` ->
    logged, `-32603` (200). Unknown method -> `-32601`, **404 modern / 200
    legacy**.

Dispatch table: `server/discover`, `initialize`, `ping` (both eras; removed in
2026-07-28 but harmless), `tools/list`, `tools/call`, `prompts/list`,
`prompts/get`. Capabilities: `tools` and `prompts`, `listChanged: false`. No
resources, subscriptions, logging, completions or tasks - deliberately: every
answer is one JSON object, no stream is ever held open.

## Result shaping

- `complete()`: modern -> adds `resultType: "complete"` unless present, and
  merges `_meta["io.modelcontextprotocol/serverInfo"]`; legacy -> strips
  `resultType`, `inputRequests`, `requestState`.
- `cacheHints()`: modern only, `ttlMs: 600000`, `cacheScope: "private"` (the
  list depends on account and scopes) on `server/discover`, `tools/list`,
  `prompts/list`.
- `initialize` answers the client's revision if it is in `LEGACY`, else
  `2025-11-25`; result has `protocolVersion`, `capabilities`, `serverInfo`
  (`name: courseforge`, `title`, `version`), `instructions`.
- `instructions()`: short, useful part first (Claude Code cuts at 4,096
  chars); a password-change-due account gets only the "change your password"
  text.
- `toolResult()`: one text block + `isError`; `structuredContent` only when the
  data is a **non-empty associative array** (a JSON object) - legacy revisions
  type it as an object.
- `bounded()`: text cut at the tool's `maxResultChars` (max 500,000) or
  120,000, with a note; `structuredContent` dropped when cut.

## `tools/call` (`Server::callTool()`), in order

1. No name -> `-32602`. Not `Tools::available()` (unknown, or hidden by
   role/scope) -> `-32602` with `Tools::unknown()` text. (Protocol errors, per
   the tools spec.)
2. Password-change gate: only `whoami`, `get_my_account`,
   `change_my_password` until the account picks its own password -> `isError`.
3. `requestState` present -> `RequestState::redeem()` (verify HMAC before
   decoding, version, expiry, connection id + username, tool, argument digest,
   then burn the jti) -> failure is `isError` with a sentence.
4. `Ask::begin(inputResponses, canElicit, covers)`; `Runtime::beginLongRequest()`;
   `Scopes::usingClient()`.
5. `Tools::call()` -> `bounded()` -> `toolResult(false)`.
   `NeedsInput` -> `pause()`; `HttpException` -> `isError` (tool execution
   error); other `Throwable` -> logged, `isError`.

`pause()`: if the question was already settled (declined/cancelled) or the
client cannot show a form -> `isError` with `insteadSay` (names the argument,
e.g. `confirm_removals`). Otherwise `resultType: input_required`,
`inputRequests: {key: {method: elicitation/create, params: {mode: form,
message, requestedSchema}}}`, `requestState` signed with `covers` (fingerprint
of what the question is about).

`canElicit` = modern request **and** `clientCapabilities.elicitation` is an
object that includes form: `{}`, `{form:{}}`, `{form:{}, url:{}}` yes;
`{url:{}}` no.

## MRTR details

- Only `apply_structure` asks today (`Ask::confirm('apply_structure_removals',
  ...)`) before deleting pages that have text. The check happens first, the
  question second, the deletion only on the retry with `confirm: true`.
- `RequestState`: payload `{v:1, jti, cid, sub, tool, arg: sha256(sorted
  args), exp: now+900, carry}`, base64url body + `.` + base64url HMAC-SHA256.
  Secret in `Meta` key `mcp.request_state_secret` (per installation, created on
  first use, never in files). Single use via `mcp_continuations` primary key.
- `covers` mismatch on the retry (the world changed) -> ask again, not refuse.
- Decline -> settled, "do not ask again"; cancel -> settled, "dismissed".

## Tool definition invariants (`Tool::describe()`)

- `inputSchema`: `type: object`, `properties` (a `stdClass` when empty, never
  `[]`), `required`, `additionalProperties: false`.
- `annotations`: every hint stated explicitly (`title`, `readOnlyHint`,
  `destructiveHint`, `idempotentHint`, `openWorldHint` = `openWorld ??
  spends`), because the protocol defaults are pessimistic.
- A tool that `spends` gets " This spends credit on the account's own AI
  provider." appended to its description.
- `maxResultChars > 0` adds `_meta: {"anthropic/maxResultSizeChars": min(n,
  500000)}` and raises the server-side cut to the same number.
- No `outputSchema` is declared (so structured content is not validated by
  clients); no `icons`; no `x-mcp-header`.
- Names are snake_case ASCII; order is registry order (deterministic).

## How to add a tool without breaking anything

1. Pick the handler class for the area in `src/Mcp/Handlers/` (or add one and
   list it in `Tools::registry()` - order there is the order of `tools/list`).
2. Add a `new Tool(...)` with: a unique snake_case `name`; a `scope` from
   `Scopes::*` (every group must keep at least one tool -
   `tests/scopes.test.php`); a `title`; a description written for a model
   (what, when, what it costs); `properties` via `Schema::*` and `required`;
   a `handler` closure `static fn(Actor $actor, array $args): array =>
   ...`; honest `readOnly` / `destructive` / `idempotent` / `spends` /
   `openWorld`; `admin: true` for administrator tools; `maxResultChars` only if
   it can legitimately return a lot.
3. In the handler: resolve ownership through `Resolve::course()` (never trust
   ids), parse arguments with `Args`, throw `HttpException::unprocessable()`
   with a sentence the model can act on for bad input (it becomes an `isError`
   result), return an **associative array** (it becomes `structuredContent` and
   the pretty-printed text). Never return a bare list.
4. Irreversible? Compute what would be lost first, then `Ask::confirm()` with a
   `covers` fingerprint, and keep a plain boolean argument as the fallback for
   clients that cannot be asked. Never put secrets in an elicitation form.
5. If the browser has the capability, the tool must too: add it to `PARITY`
   (and any argument to the `$expected` list) in `tests/mcp-parity.test.php`.
6. Run `php tests/run.php mcp`, `scopes`, `mrtr`, then the full suite on 8.6
   and 8.1. The tool reference regenerates from the registry
   (`tools/docs-data.php`).

## Tests

| File | Covers |
|---|---|
| `tests/mcp-current.test.php` | End to end over a real socket (`php -S`): legacy handshake/202/no session; modern discover, resultType, serverInfo, caching; envelope and header refusals (-32602/-32020); -32022; 404 vs 200 for unknown methods; unknown tool -32602; 405/401/403/batch/null id; MRTR pause, retry, replay, URL-only and legacy refusals; elicitation-mode and structuredContent decisions; `set_details` numeric values (no `(int)` warning on 1e20, fractions refused). |
| `tests/mcp-protocol.test.php` | `requestedVersion()` and `routingHeader()` decisions by reflection. |
| `tests/mrtr.test.php` | `RequestState` forgery/replay/re-aim/expiry, `Ask` behaviour, prompts. |
| `tests/scopes.test.php` | Scope narrowing, admin gating, non-empty groups. |
| `tests/mcp-parity.test.php` | Browser-equivalent tools and arguments exist. |
| `tests/connection-revocation.test.php` | Password reset revokes older connections; the three-tool gate via `callTool`. |

## Change log - 2026-11-30 review against 2026-07-28

- Modern requests now must carry the envelope: missing `_meta`
  protocolVersion/clientCapabilities -> `-32602` 400; missing or disagreeing
  `MCP-Protocol-Version`, missing `Mcp-Method`, missing `Mcp-Name` -> `-32020`
  400 (spec: basic/index, transports/streamable-http "Server Validation").
  Legacy requests unchanged.
- Form elicitation is only offered when the client declared form (`{}` or
  `form`); a URL-only client gets the plain refusal (client/elicitation:
  "MUST NOT send elicitation requests with modes that are not supported").
- Every modern result carries `_meta["io.modelcontextprotocol/serverInfo"]`.
- `structuredContent` only for JSON objects (legacy schema).
- Unknown tool / missing tool name -> JSON-RPC `-32602` instead of `isError`
  (server/tools "Error Handling").
- JSON-RPC hygiene: id-less messages are notifications (202, not run); null or
  non-scalar ids and missing methods -> `-32600` 400; 403 body is a JSON-RPC
  error without id.
- `set_details` (`DetailTools::readValues()`): a numeric value is judged as a
  float (finite, whole, inside the range) before the single `(int)` cast;
  `(int)1e20` warns on PHP 8.5+ and produced a garbage number, and a fraction
  used to be truncated silently.
- Comments: Claude Code instruction limit 4,096; result-size behaviour; client
  adoption of 2026-07-28; the `?token=` rationale (request-headers beta).
- Client recipes: Claude desktop is now a custom-connector recipe (the config
  file holds stdio servers only); VS Code uses the portable `mcpServers`
  format; Gemini note corrected; Claude Code note mentions the 5-minute idle
  timeout; curl sends `Accept`.

## Open proposals (not done; need a decision)

- **Long tool calls vs client timeouts**: Claude Code aborts an HTTP call silent
  for 5 minutes; Claude chat connectors cut tool calls at 240 s. Blocking tools
  (`generate_page`, `generate_structure`) could answer with
  `text/event-stream` and send `notifications/progress` when the request has a
  `progressToken`, which resets Claude Code's idle timer. Needs output
  buffering/flush handling in PHP and proxies (`X-Accel-Buffering: no`).
- **`?token=`**: contradicts the MCP OAuth token rule and Anthropic's guidance;
  kept for organisations without the request-headers beta. Could become an
  opt-in setting.
- **`outputSchema`** for the most-used read tools would let clients validate
  `structuredContent`; must then always conform.
- **2025-03-26 batches**: that revision requires accepting them; CourseForge
  refuses all batches.
- **`cacheScope` for prompts/list** could be `public` (identical for everyone);
  `private` is merely conservative.
