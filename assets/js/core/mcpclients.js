/**
 * How to point an MCP client at this installation.
 *
 * CourseForge serves one endpoint over streamable HTTP with a bearer token, and
 * that is the whole of what a client needs. What differs between clients is only
 * where the configuration lives and what the keys are called — and they disagree
 * about all of it: the URL field is `url` everywhere except Gemini CLI, where
 * the documented key is `httpUrl`; Codex uses TOML rather than JSON; and the
 * Claude desktop app takes a remote server through a form, not a file.
 *
 * Every recipe below was read off that client's own current documentation
 * rather than remembered (last checked 2026-11-30; the sources are listed in
 * .claude/skills/mcp-server/references/clients.md). A setup line that is 95%
 * right is worse than none at all: it fails with an error about the client's
 * config format rather than about CourseForge, so whoever is following it has
 * no reason to look here.
 *
 * Two rules the endpoint imposes, and they are why the recipes look like this:
 *
 * - The URL is whatever the installation says it is. `mcp.public_url` is a
 *   complete address, not a prefix, so behind a proxy the path may be `/mcp` or
 *   anything else. No recipe may build the URL out of a host and a known suffix.
 * - The token goes in an `Authorization: Bearer` header. Where a client can read
 *   it from the environment instead of holding it in the file, the recipe says
 *   so, because these files get committed.
 */

/** A shell-safe single-quoted value, for the two recipes that are commands. */
const shq = (value) => `'${String(value).replace(/'/g, `'\\''`)}'`;

/**
 * Every client, in the order somebody is likely to want them.
 *
 * `build(url, token, name)` returns the text to paste. `note` is the sentence
 * under it, and `where` says which file (or, for the desktop app, which form)
 * it goes in — omitted for the two that are commands and write the file
 * themselves.
 */
export const MCP_CLIENTS = [
  {
    key: 'claude-code',
    label: 'Claude Code',
    kind: 'shell',
    note: 'Run it in any directory. Add --scope user to make the connection available everywhere '
      + 'rather than in that project alone. Claude Code drops an HTTP tool call that stays silent for '
      + 'five minutes; if generate_page or generate_structure take longer than that on your provider, '
      + 'raise CLAUDE_CODE_MCP_TOOL_IDLE_TIMEOUT (milliseconds).',
    build: (url, token, name) =>
      `claude mcp add --transport http ${name} ${url} \\\n  --header "Authorization: Bearer ${token}"`,
  },
  {
    // claude_desktop_config.json holds local (stdio) servers only. A remote
    // server is a custom connector, added through a form and reached from
    // Anthropic's cloud rather than from the user's machine.
    key: 'claude-desktop',
    label: 'Claude desktop app',
    kind: 'text',
    where: 'Customize ▸ Connectors ▸ Add ▸ Add custom connector (Team and Enterprise: an Owner, under '
      + 'Organization settings ▸ Connectors ▸ Add ▸ Custom ▸ Web)',
    note: 'Claude reaches a custom connector from Anthropic\'s cloud, not from your computer, so the '
      + 'address must be public HTTPS on port 443 - a CourseForge on localhost, a LAN or a VPN needs a '
      + 'tunnel. Request headers are a beta some organisations do not have yet; without them, paste the '
      + 'address with the token in it from below as the URL. A chat tool call is cut off after 240 '
      + 'seconds, so leave long writing to start_run. The desktop app\'s Code tab reads Claude Code\'s '
      + 'configuration instead: use the Claude Code recipe there.',
    build: (url, token) =>
      'Name             CourseForge\n'
      + `Remote MCP URL   ${url}\n`
      + 'Authentication   No sign in\n'
      + 'Request headers  (if your organisation has them)\n'
      + '  Header name    authorization\n'
      + `  Value          Bearer ${token}`,
  },
  {
    key: 'codex',
    label: 'OpenAI Codex CLI',
    kind: 'toml',
    where: '~/.codex/config.toml, or .codex/config.toml beside a project',
    note: 'bearer_token_env_var names an environment variable rather than holding the token, so '
      + 'this file stays safe to commit. Export COURSEFORGE_TOKEN in your shell profile.',
    build: (url, token, name) =>
      `[mcp_servers.${name}]\n`
      + `url = "${url}"\n`
      + 'bearer_token_env_var = "COURSEFORGE_TOKEN"\n'
      + '# A page can take minutes to write, and the default is sixty seconds.\n'
      + 'tool_timeout_sec = 1800\n\n'
      + `# then, in your shell profile:\n# export COURSEFORGE_TOKEN=${token}`,
  },
  {
    key: 'cursor',
    label: 'Cursor',
    kind: 'json',
    where: '.cursor/mcp.json in a project, or ~/.cursor/mcp.json for all of them',
    note: 'Cursor expands ${env:NAME} in this file, so the token can stay out of it — put '
      + 'COURSEFORGE_TOKEN in your shell profile and write "Bearer ${env:COURSEFORGE_TOKEN}" in place '
      + 'of the token above.',
    build: (url, token, name) => JSON.stringify({
      mcpServers: { [name]: { url, headers: { Authorization: `Bearer ${token}` } } },
    }, null, 2),
  },
  {
    // The Copilot "portable" format VS Code now recommends for new setups. The
    // editor-managed .vscode/mcp.json (top-level `servers`) belongs to the
    // Local harness, which VS Code says will be removed in February 2027.
    key: 'vscode',
    label: 'VS Code (Copilot)',
    kind: 'json',
    where: '~/.copilot/mcp-config.json for yourself, or .mcp.json at the workspace root',
    note: 'Write "Bearer ${COURSEFORGE_TOKEN}" in place of the token to read it from the environment - '
      + 'do that before committing a workspace .mcp.json. An older VS Code reads .vscode/mcp.json '
      + 'instead, with servers in place of mcpServers and without the tools line.',
    build: (url, token, name) => JSON.stringify({
      mcpServers: {
        [name]: { type: 'http', url, headers: { Authorization: `Bearer ${token}` }, tools: ['*'] },
      },
    }, null, 2),
  },
  {
    key: 'gemini-cli',
    label: 'Gemini CLI',
    kind: 'json',
    where: '~/.gemini/settings.json, or .gemini/settings.json beside a project',
    note: 'httpUrl is the streamable-HTTP key the Gemini CLI documentation gives, and every version '
      + 'reads it. Newer versions also take url with "type": "http"; a bare url is read as SSE by '
      + 'older ones. $COURSEFORGE_TOKEN in place of the token reads it from the environment.',
    build: (url, token, name) => JSON.stringify({
      mcpServers: { [name]: { httpUrl: url, headers: { Authorization: `Bearer ${token}` } } },
    }, null, 2),
  },
  {
    key: 'other',
    label: 'Anything else',
    kind: 'text',
    note: 'The whole contract. Any client that speaks streamable HTTP and can send one header '
      + 'can drive this installation; there is nothing else to configure.',
    build: (url, token) =>
      `Transport   streamable HTTP (POST JSON-RPC)\n`
      + `Revisions   2026-07-28, and 2025-11-25 back to 2024-11-05 through initialize\n`
      + `Endpoint    ${url}\n`
      + `Header      Authorization: Bearer ${token}\n\n`
      + `# a request you can paste into a terminal to check the token works:\n`
      + `curl -sS ${shq(url)} \\\n`
      + `  -H ${shq(`Authorization: Bearer ${token}`)} \\\n`
      + `  -H 'Content-Type: application/json' \\\n`
      + `  -H 'Accept: application/json, text/event-stream' \\\n`
      + `  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'`,
  },
];

/** The language to colour a recipe as, for the block that shows it. */
export const RECIPE_LANGUAGE = { shell: 'bash', json: 'json', toml: 'toml', text: 'text' };
