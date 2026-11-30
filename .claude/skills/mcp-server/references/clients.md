# Client configuration for a remote Streamable-HTTP server with a static bearer token

Checked 2026-11-30 against each client's own documentation (and, where the
docs lag, its source). Placeholders: `URL` = the full endpoint
(`https://host/api/mcp.php`), `TOKEN` = `cf4_...`. Lines marked **[re-read]**
were confirmed by reading the page directly; the rest come from a research
pass the same day whose sources are listed per client.

The paste-ready versions live in `assets/js/core/mcpclients.js`
(`MCP_CLIENTS`), rendered by `assets/js/views/ConnectView.js`. The user-facing
copy is `docs/pages/mcp.md`. Keep all three in step.

## Which clients speak which revision (2026-11-30)

| Client | 2026-07-28 (stateless) | Notes |
|---|---|---|
| Claude Code | **yes**, v2 runtime (TS SDK 2.x) negotiates with HTTP servers that answer it; `MCP_SDK_GENERATION=v1|v2`, `MCP_PROTOCOL_NEGOTIATION=auto|legacy` **[re-read]** | declares `elicitation: {form:{}, url:{}}` on 2026-07-28 connections **[re-read]** |
| OpenAI Codex | behind feature `mcp_2026_07_28`, off by default (legacy mode prefers 2025-06-18) | source: codex-rs `protocol_mode.rs` |
| Cursor | no; supports 2024-11-05 .. 2025-11-25 ("No timeline", staff, Sept 2026) | forum.cursor.com thread 172536 |
| VS Code (Copilot) | no; microsoft/vscode#329848 open | |
| Gemini CLI | no (depends on `@modelcontextprotocol/sdk` 1.32.x) - inference | |
| Claude chat connectors (claude.ai/Desktop) | not documented; OAuth follows the 2025-03-26/06-18/11-25 auth specs | |

SDKs with 2026-07-28: TypeScript `@modelcontextprotocol/client`/`server` 2.0.0
(2026-07-27; 2.0's `connect()` still does the 2025 handshake unless
`mode: 'auto'`), Python `mcp` 2.0.0 (2026-07-28), Rust `rmcp` 3.0.0.

## Claude Code

```bash
claude mcp add --transport http courseforge URL --header "Authorization: Bearer TOKEN"
claude mcp add --scope user --transport http courseforge URL --header "Authorization: Bearer TOKEN"
```

- **[re-read]** Syntax as above (`-t`, `-H` aliases); scopes `local` (default,
  `~/.claude.json` under the project), `project` (`.mcp.json`), `user`
  (`~/.claude.json` top level).
- `.mcp.json` alternative with no secret in the file:
  `{"mcpServers":{"courseforge":{"type":"http","url":"URL","headers":{"Authorization":"Bearer ${COURSEFORGE_TOKEN}"}}}}`
  - `${VAR}` / `${VAR:-default}` expand in `url` and `headers`; an entry with
  `url` but no `type` is skipped. `headersHelper` runs a command that prints
  headers.
- Limits **[re-read]**: server instructions and up-front tool descriptions cut
  at **4,096** characters (2,048 before v2.1.296; override
  `CLAUDE_CODE_MAX_MCP_DESCRIPTION_LENGTH`); results over 25,000 tokens
  (`MAX_MCP_OUTPUT_TOKENS`) or 50,000 characters go to a file;
  `_meta["anthropic/maxResultSizeChars"]` on a tool in `tools/list` raises that
  tool's threshold up to 500,000; HTTP responses over 16 MiB fail; error text
  over ~11,000 characters is trimmed to first/last 5,000.
- Timeouts **[re-read]**: `MCP_TIMEOUT` (startup), `MCP_TOOL_TIMEOUT` (about 28
  hours unset; per-server `timeout` ms overrides); **idle timeout 5 minutes for
  HTTP** - a call with no response and no progress notification for that long
  aborts (`CLAUDE_CODE_MCP_TOOL_IDLE_TIMEOUT`); calls still running after 2
  minutes move to a background task (`CLAUDE_CODE_MCP_AUTO_BACKGROUND_MS`).
- Source: https://code.claude.com/docs/en/mcp

## Claude desktop app (and claude.ai)

`claude_desktop_config.json` (Settings > Developer > Edit Config) documents
**stdio servers only** (`command`/`args`/`env`). A remote server is a **custom
connector**:

- Pro/Max: **Customize > Connectors > + Add > Add custom connector**.
  Team/Enterprise: an Owner, **Organization settings > Connectors > Add >
  Custom > Web**. Free plans: one custom connector. **[re-read]**
- Fields: name, remote MCP URL; Authentication "Sign in now" / "Sign in when
  needed" / "No sign in"; OAuth client "Use Claude's published identity" /
  "Register automatically" / "Use your own OAuth client"; **Request headers**
  for fixed API keys (beta, limited organisations) **[re-read]**. For
  CourseForge: No sign in + header `authorization` = `Bearer TOKEN`, or without
  the beta the URL `URL?token=TOKEN`.
- Claude connects **from Anthropic's cloud**, not the user's machine: public
  internet, HTTPS on **port 443** only ("Claude can't connect to a URL that
  specifies another port"); private networks/VPNs/localhost need a tunnel;
  egress `160.79.104.0/21`. **[re-read]**
- Limits for claude.ai and Desktop: ~150,000 characters per tool result, **240
  seconds per tool call**. No resource subscriptions, no sampling. **[re-read]**
- The desktop app's Code tab runs Claude Code and reads `~/.claude.json` /
  `.mcp.json`, so the Claude Code recipe applies there.
- Sources: https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp ,
  https://claude.com/docs/connectors/building/authentication ,
  https://claude.com/docs/connectors/building/index ,
  https://claude.com/docs/connectors/custom/add-unlisted.md ,
  https://code.claude.com/docs/en/desktop.md

## OpenAI Codex (CLI and IDE extension)

```toml
# ~/.codex/config.toml, or .codex/config.toml in a TRUSTED project
[mcp_servers.courseforge]
url = "URL"
bearer_token_env_var = "COURSEFORGE_TOKEN"
tool_timeout_sec = 1800
```

- Keys: `url`, `bearer_token_env_var`, `http_headers` (static),
  `env_http_headers` (header -> env var name), `startup_timeout_sec` (default
  10), `tool_timeout_sec` (default 60), `enabled`, `required`,
  `enabled_tools`, `disabled_tools`.
- CLI: `codex mcp add courseforge --url URL --bearer-token-env-var COURSEFORGE_TOKEN`
  (in source; the docs page shows only `--url`). No `--header` flag.
- Project `.codex/` layers load only for trusted projects.
- Sources: https://developers.openai.com/codex/mcp (redirects to
  learn.chatgpt.com/docs/extend/mcp), https://learn.chatgpt.com/docs/config-file/config-reference ,
  https://github.com/openai/codex (codex-rs/cli/src/mcp_cmd.rs)

## Cursor

```json
{"mcpServers":{"courseforge":{"url":"URL","headers":{"Authorization":"Bearer ${env:COURSEFORGE_TOKEN}"}}}}
```

- `.cursor/mcp.json` (project) or `~/.cursor/mcp.json` (global). `${env:NAME}`,
  `${userHome}`, `${workspaceFolder}` interpolate in `url` and `headers`. `type`
  is only needed for stdio.
- Source: https://cursor.com/docs/context/mcp

## VS Code (GitHub Copilot)

New setups **[re-read]**: "For new Copilot configurations, use these native
destinations, not `.vscode/mcp.json` or profile `mcp.json`" -
`~/.copilot/mcp-config.json` (personal) or `.mcp.json` at the workspace root
(team):

```json
{"mcpServers":{"courseforge":{"type":"http","url":"URL","headers":{"Authorization":"Bearer ${COURSEFORGE_TOKEN}"},"tools":["*"]}}}
```

- Portable env syntax `${NAME}` / `${NAME:-default}` (bare `$NAME` is literal).
  `tools` appears in every official example; whether it is required is not
  stated (Copilot CLI's `/mcp add` defaults it to `*`).
- The editor-managed format (`.vscode/mcp.json`, top-level **`servers`**,
  `"type":"http"`, `inputs` with `promptString`/`password: true` and
  `${input:id}`, `${env:NAME}`) still works but belongs to the **Local harness,
  "deprecated and will be removed in February 2027"** **[re-read]**. Configs
  using `${input:...}` are not forwarded to Copilot harness sessions.
- Sources: https://code.visualstudio.com/docs/copilot/reference/mcp-configuration ,
  https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers

## Gemini CLI

```json
{"mcpServers":{"courseforge":{"httpUrl":"URL","headers":{"Authorization":"Bearer $COURSEFORGE_TOKEN"}}}}
```

- `~/.gemini/settings.json` or `.gemini/settings.json` (project; needs a
  trusted folder). **[re-read]** The docs still say `url` = SSE and `httpUrl` =
  streamable HTTP; the source says `'httpUrl' is deprecated in favor of 'url' +
  'type'` and, with `type` omitted, auto-detects. `httpUrl` works on every
  version, so it remains the safest key; `{"type":"http","url":"URL"}` is the
  newer spelling. CLI: `gemini mcp add --transport http --header
  "Authorization: Bearer TOKEN" courseforge URL` (writes `url` + `type`).
- `$VAR`, `${VAR}`, `${VAR:-default}` expand in any string of `settings.json`
  **[re-read]**. Avoid underscores in server aliases (policy parsing).
  Default `timeout` 600,000 ms.
- Sources: https://github.com/google-gemini/gemini-cli/blob/main/docs/tools/mcp-server.md ,
  https://github.com/google-gemini/gemini-cli/blob/main/docs/reference/configuration.md ,
  https://github.com/google-gemini/gemini-cli/blob/main/packages/core/src/config/config.ts

## Anything else / smoke test

```bash
curl -sS 'URL' -H 'Authorization: Bearer TOKEN' -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

A request with no version anywhere is served as 2025-03-26 (legacy). A modern
probe needs the full envelope:

```bash
curl -sS 'URL' -H 'Authorization: Bearer TOKEN' -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H 'MCP-Protocol-Version: 2026-07-28' -H 'Mcp-Method: server/discover' \
  -d '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}'
```

## Unverified as of 2026-11-30

- Whether Claude custom connectors keep a `?token=` query string intact on every
  request (CourseForge relies on it for organisations without request headers).
- Whether `claude_desktop_config.json` actively rejects `"type":"http"` entries
  or silently ignores them (only third-party reports).
- Whether Cursor tolerates a `type` field on remote entries.
- Whether `tools` is required in the Copilot portable format.
