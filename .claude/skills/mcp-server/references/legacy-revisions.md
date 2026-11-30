# The legacy (handshake) revisions: 2024-11-05 to 2025-11-25

Checked 2026-11-30 against each revision's changelog and lifecycle page on
modelcontextprotocol.io. These are "legacy" in the 2026-07-28 vocabulary: the
connection starts with `initialize`. Most installed clients (Cursor, VS Code,
Gemini CLI, Codex by default, Claude chat connectors as far as anyone has
documented) still speak only these, so a server that wants them must keep this
path working.

## What each revision added or removed

| Revision | Changes that matter to a server |
|---|---|
| **2024-11-05** | First release. `initialize` handshake; tools, resources, prompts; sampling, roots, logging; stdio and the **HTTP+SSE** transport (GET opens an SSE stream whose first event names a POST endpoint). |
| **2025-03-26** | OAuth 2.1 authorization framework. **Streamable HTTP** replaces HTTP+SSE (one endpoint; POST; optional SSE; `Mcp-Session-Id` sessions; GET stream; resumability). **JSON-RPC batching added** - implementations "MUST support receiving JSON-RPC batches". Tool annotations (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`). Audio content, `completions` capability, `message` on progress. |
| **2025-06-18** | **Batching removed.** Structured tool output (`outputSchema`, `structuredContent` - an object). Servers are OAuth resource servers with Protected Resource Metadata (RFC 9728); clients MUST send RFC 8707 resource indicators. **Elicitation** (form only). Resource links in tool results. **`MCP-Protocol-Version` header required** on every HTTP request after initialization. `title` fields. `_meta` rules. Lifecycle SHOULD -> MUST. |
| **2025-11-25** | OpenID Connect Discovery for authorization servers. **Icons**. Incremental scope consent via `WWW-Authenticate`. Tool-name guidance (SEP-986). Titled/untitled single/multi-select enums in elicitation (SEP-1330), defaults (SEP-1034). **URL-mode elicitation** (SEP-1036) with `elicitationId` and `notifications/elicitation/complete`. Sampling with tools. **Client ID Metadata Documents** (SEP-991). **Experimental tasks** (SEP-1686). Input validation errors are tool execution errors, not protocol errors (SEP-1303). **403 for an invalid Origin**. SSE polling (SEP-1699). JSON Schema 2020-12 default (SEP-1613). `description` on `Implementation`. |
| **2026-07-28** | The modern revision; see spec-2026-07-28.md. |

## The handshake

```json
{"jsonrpc":"2.0","id":1,"method":"initialize","params":{
  "protocolVersion":"2025-11-25",
  "capabilities":{"elicitation":{"form":{},"url":{}}},
  "clientInfo":{"name":"ExampleClient","version":"1.0.0"}}}
```

```json
{"jsonrpc":"2.0","id":1,"result":{
  "protocolVersion":"2025-11-25",
  "capabilities":{"tools":{"listChanged":true},"prompts":{"listChanged":true}},
  "serverInfo":{"name":"ExampleServer","title":"Example Server","version":"1.0.0"},
  "instructions":"Optional instructions for the client"}}
```

then the client sends `{"jsonrpc":"2.0","method":"notifications/initialized"}`.

- If the server supports the requested version it MUST answer with the same
  one; otherwise it MUST answer with another it supports, SHOULD be its latest.
  The client disconnects if it cannot live with that.
- After initialization an HTTP client MUST send `MCP-Protocol-Version` on every
  request (2025-06-18+). An unsupported or invalid header value: 400.
- Legacy results have **no** `resultType`, `ttlMs`, `cacheScope`; `serverInfo`
  lives in the `initialize` result, not in `_meta`.
- `ping` exists (any time, either direction) and answers `{}` - an empty
  **object**; PHP's `[]` would encode as an array and strict clients reject it.

## Legacy Streamable HTTP (2025-03-26 .. 2025-11-25)

- Server MAY assign `Mcp-Session-Id` in the `initialize` response; the client
  then echoes it; DELETE ends it. **A server may be sessionless** - none of this
  is required.
- GET on the endpoint opens a standalone SSE stream for server-initiated
  messages; a server that offers none MUST answer **405**.
- Servers could send JSON-RPC requests (sampling, elicitation, roots) on SSE
  streams; resumability via `Last-Event-ID`.
- A notification or response-only POST is answered **202** with no body.
- Unknown method: an ordinary JSON-RPC error (`-32601`) - a legacy client reads
  any 4xx as a broken server, so a dual-era server answers legacy requests with
  HTTP 200 + the error.
- Origin: validate; 2025-11-25 made the invalid-Origin answer explicitly 403.

## Legacy tool-result shape

`structuredContent` is `{ [key: string]: unknown }` in 2025-06-18 and
2025-11-25 - an **object**. A JSON array there fails validation in strict
clients (the TypeScript SDK v1 validates results), losing the whole call. Send
a list only in the text block, or wrap it in an object.

## Known gap worth knowing about

2025-03-26 obliges servers to accept JSON-RPC batches; 2025-06-18 removed them.
A server that refuses batches (as CourseForge does, with -32600) is therefore
technically non-conformant for 2025-03-26 clients only. No mainstream client is
known to send batches **[unverified - no client documentation states it either
way]**.

## Sources (checked 2026-11-30)

- https://modelcontextprotocol.io/specification/2025-03-26/changelog
- https://modelcontextprotocol.io/specification/2025-03-26/basic/index (batching sentence)
- https://modelcontextprotocol.io/specification/2025-06-18/changelog
- https://modelcontextprotocol.io/specification/2025-11-25/changelog
- https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle
- https://modelcontextprotocol.io/specification/2025-11-25/basic/transports
- https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http (section "Earlier Streamable HTTP Revisions")
