---
title: Working from an AI app
nav: Working from an AI app
description: Let Claude, Codex, Cursor or another AI app write your courses in CourseForge - on the subscription you already pay for, without an API key.
for: everyone
---

> [!SHORT]
> You talk to the AI app you already use, and it does the work in CourseForge: *"Write the course on baking bread."* The app thinks and writes on its own subscription, and CourseForge stores, checks and publishes. You set the connection up once; it takes five minutes.

## What this is good for

| | You press buttons in CourseForge | You talk to an AI app |
|---|---|---|
| Who pays for the writing | you, by use, at an AI company | nobody extra; it is part of your subscription |
| Needs an [API key](ai-account.md) | yes | no |
| Goes on when you close everything | yes | no, the app has to stay open |
| Large courses | no problem | possible, but subscriptions have limits per day or week |

Both can be mixed. A course can be half written each way, and nobody will notice, because the app gets exactly the same instructions as an AI that CourseForge calls itself.

The common language behind this is called [[MCP]]. You do not have to know more about it than the name.

## Which app?

| App | Good for |
|---|---|
| **Claude** (desktop app or claude.ai) | Everybody who already uses Claude. CourseForge has to be on a public address with https |
| **Claude Code**, **Codex** | Large courses. They run in a terminal window, or in the desktop apps of the same name, and can work for a long time |
| **Cursor**, **VS Code**, **Gemini CLI** | People who have these open anyway |

## Connect it

Open **Connect** in CourseForge.

::shot connection | A new connection. Give it a name and decide what it may do.

<div class="steps">

1. **Name it** after the device or app: *Claude on my laptop*. If you lose the device, you will know which one to switch off.
2. **Decide how long it works.** *Never* means until you revoke it.
3. **Decide what it may do.** Everything is ticked at first. For writing courses, **Courses**, **Research**, **Outlines**, **Pages**, **Content details** and **Tags** are enough; add **Publishing** if the app should publish too. *Spends money* means that the group contains tools which use the AI account in your profile. If you have none there, nothing can be spent.
4. Click **Create connection**.

</div>

::shot connection-ready | The connection is ready. Choose your app, and copy what is shown for it.

The key in it is shown **only this once**. Now choose your app in the row of names, and do what it says there. For Claude, that is:

<div class="steps">

1. In Claude, open **Customize**, then **Connectors**, then **Add** and **Add custom connector**. In a company, an owner does this in the organisation's settings.
2. As the name, enter *CourseForge*. As the address, enter the one CourseForge shows.
3. If Claude offers **Request headers**, enter the two values CourseForge shows. If not, use the second address, the one that contains the key.
4. Start a new chat, and switch the connector on there.

</div>

## Say what you want

You do not need any commands. For example:

- *"What courses do I have in CourseForge?"*
- *"Create a course in CourseForge: first aid at work, for first aiders in an office who took their course a while ago. Show me the outline before you write anything."*
- *"Go on with the course on baking bread where we stopped."*
- *"Write chapter 3 of the course on baking bread."*
- *"Look for pages in this course that repeat each other, and suggest what to shorten."*
- *"Publish the course."*

The app asks CourseForge what to do next, so it also finds its way back into a course that you left weeks ago. For a long course, have it write one chapter per chat. It works better, and nothing is lost: everything is stored in CourseForge.

## Take the permission back

**Connect** lists all your connections with the time they were last used. **Revoke** ends one at once. The others go on working.

> [!WARNING]
> The key of a connection is as good as your password for everything you allowed it. Do not send it to anybody. If you think somebody has it, revoke the connection and make a new one.

## The details for each app

The **Connect** screen fills all of this in for you. It is repeated here for looking it up. Replace the address and token with the ones you were given. The address is whatever the installation reports (`mcp.public_url` if set), usually `https://your-install/api/mcp.php`.

### Claude Code

```bash
claude mcp add --transport http courseforge https://your-install/api/mcp.php \
  --header "Authorization: Bearer cf4_…"
```

Run it in any directory; add `--scope user` to make the connection available in every project. Claude Code connects from your own machine, so this also works for a CourseForge on `localhost`. It aborts an HTTP tool call that stays silent for five minutes (`CLAUDE_CODE_MCP_TOOL_IDLE_TIMEOUT`), so leave long writing to `start_run`.

### Claude desktop app

A remote server is a **custom connector**: *Customize › Connectors › Add › Add custom connector* - on Team and Enterprise an Owner adds it under *Organization settings › Connectors › Add › Custom › Web*. `claude_desktop_config.json` holds local (stdio) servers only and is not the place for this one.

```text
Name             CourseForge
Remote MCP URL   https://your-install/api/mcp.php
Authentication   No sign in
Request headers  (if your organisation has them)
  Header name    authorization
  Value          Bearer cf4_…
```

Request headers are a beta some organisations do not have yet. Without them, paste the address with the token in it, which the Connect screen also offers:

```text
https://your-install/api/mcp.php?token=cf4_…
```

That form puts a secret into browser history and server logs; prefer the header wherever you can. Claude reaches a custom connector **from Anthropic's cloud, not from your computer**, so the address must be public HTTPS on port 443 - a CourseForge on `localhost`, a LAN or a VPN needs a tunnel. A chat tool call is cut off after 240 seconds and about 150,000 characters, so leave long writing to `start_run`. The desktop app's *Code* tab reads Claude Code's configuration instead: use the Claude Code command there.

### OpenAI Codex CLI

In `~/.codex/config.toml`, or `.codex/config.toml` beside a project:

```toml
[mcp_servers.courseforge]
url = "https://your-install/api/mcp.php"
bearer_token_env_var = "COURSEFORGE_TOKEN"
# A page can take minutes to write, and the default is sixty seconds.
tool_timeout_sec = 1800
```

Then `export COURSEFORGE_TOKEN=cf4_…` in your shell profile. The file holds no secret and is safe to commit.

### Cursor

In `.cursor/mcp.json` in a project, or `~/.cursor/mcp.json` for all of them:

```json
{
  "mcpServers": {
    "courseforge": {
      "url": "https://your-install/api/mcp.php",
      "headers": { "Authorization": "Bearer cf4_…" }
    }
  }
}
```

Cursor expands `${env:NAME}`, so you can write `"Bearer ${env:COURSEFORGE_TOKEN}"` and keep the token out of the file.

### VS Code (Copilot)

In `~/.copilot/mcp-config.json` for yourself, or `.mcp.json` at the workspace root - the portable format VS Code recommends for new setups:

```json
{
  "mcpServers": {
    "courseforge": {
      "type": "http",
      "url": "https://your-install/api/mcp.php",
      "headers": { "Authorization": "Bearer cf4_…" },
      "tools": ["*"]
    }
  }
}
```

Write `"Bearer ${COURSEFORGE_TOKEN}"` to read the token from the environment, and do that before committing a workspace `.mcp.json`. An older VS Code reads `.vscode/mcp.json` instead, with `servers` in place of `mcpServers` and without the `tools` line; VS Code says that format goes away in February 2027.

### Gemini CLI

In `~/.gemini/settings.json`, or `.gemini/settings.json` beside a project. Gemini CLI's documented key for streamable HTTP is `httpUrl`, which every version reads; newer versions also accept `"type": "http"` with `url`, while a bare `url` is read as SSE by older ones:

```json
{
  "mcpServers": {
    "courseforge": {
      "httpUrl": "https://your-install/api/mcp.php",
      "headers": { "Authorization": "Bearer cf4_…" }
    }
  }
}
```

### Anything else

Any client that speaks streamable HTTP and can send one header can drive CourseForge. To check a token from a terminal:

```bash
curl -sS 'https://your-install/api/mcp.php' \
  -H 'Authorization: Bearer cf4_…' \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

## How the app knows what to do

The rest of this page is for the technically curious.

### `get_next_step`

It reads the database and says which single call moves a course forward, why, and with what arguments. Because it works the answer out every time, it is right after a restart, a lost context window or a change of client - there is nothing to remember and nothing to resume. While a run is writing the course, it says `running` instead of sending the client into the same pages. A client that cannot search the web is told how to go on without. `whoami` is the other first call: who the connection belongs to, its role, and whether the scheduler is running.

### Guided prompts

Three prompts start a whole job without anybody having to explain the order. In Claude Code they appear as slash commands:

::mcp-prompts

Each tells the client to call `get_next_step` and do what it says, rather than reciting steps - which is right in every state, including a course somebody abandoned three weeks ago.

### Arguments are taken seriously

A tool refuses an argument it does not know, or one it cannot read, and says which. A misspelt `chapter` where `chapter_id` was meant is an error, not a page written in the wrong place.

`get_page` and the briefs come with a `content_hash`. Hand it back to `write_page` or `update_page`, and a page that somebody changed in the meantime is not overwritten; the call is refused and says so.

## Two ways to write a course

This is the one decision a model cannot work out from a tool description, which is why the server states it in its own instructions.

**You write it, a chapter at a time.** `get_chapter_brief` hands the client the *same* prompts CourseForge would send a model for the pages of one chapter: the researched facts, the course map with what every page owns, the chapter and its plan, the persona and the formatting rules, and a brief per page. If the course plans its chapters and this one has no plan, the client is handed the planning first and stores it with `store_chapter_plan`. It then writes the pages in order and stores each with `write_page`. **This spends nothing on the server**: the work happens in the client, on your own plan, and CourseForge never holds a credential. A page written this way follows exactly the same rules as one written by the API, so a course can be half written each way and stay coherent.

Every chapter stands on its own. That is on purpose: a course does not fit one conversation, and a client that compacts its context half way loses the facts it was given at the start. Give each chapter to a fresh context or a subagent - in Claude Code, *"write this course, one subagent per chapter"* is enough. For a single page, or to rewrite one, there is `get_page_brief`.

When everything is written, `find_overlaps` lists the passages two pages share. It costs nothing on either side but reading them.

**CourseForge writes it.** `start_run` queues every unwritten page against the course's own AI account and keeps going after the client disconnects - in the background, or through the provider's batch queue at about half price. This spends real money on somebody's provider account, at scale: five hundred pages is five hundred requests. Call `estimate_run` first.

`generate_page` and `generate_structure` sit between the two: one call each, billed to the profile, blocking while the model works.

## Building a course with no AI provider at all

CourseForge needs an AI account only if you want *CourseForge* to do the writing (`generate_structure`, `generate_page`, `start_run`), and a profile only for publishing (which needs BookStack credentials). Everything else - the outline, every page, the content details, the tags - can be done by the client with a handful of tools that need no model, no credential and no profile:

```text
get_structure_brief  →  the client designs the outline  →  apply_structure
get_chapter_brief    →  the client plans the chapter    →  store_chapter_plan
get_chapter_brief    →  the client writes the pages     →  write_page
```

On an installation that will never have an AI account, leave **Profiles** empty.

## Scopes: narrowing a connection

A connection may be narrowed to some of the tool groups, so a token that only writes pages cannot delete a course or read your settings.

::tool-groups

- **Scopes narrow, they never widen.** Every tool runs as the account the token belongs to, through the same access checks as the browser. A connection with no groups chosen gets everything its account is allowed.
- **`admin` is gated on the account, not the token.** A normal account's connection cannot have it.
- **`whoami` is never narrowed away.** Every connection can ask what it is connected as. The rest of the `account` group - your password, your other connections - is narrowed like any other.
- **The role is read on every request**, so demoting or disabling an account takes effect on its connections at once.
- **A connection can create another** (`create_my_connection`), but never a wider one than itself: an omitted scope list means "the same as mine", and asking for a group the calling connection lacks is refused by name. It never outlives the one that made it: revoke that one, or let it expire, and the ones it created end with it.

A tool the connection cannot see is reported as **unknown** rather than forbidden: the model needs to stop trying, not learn what exists.

Narrowing is worth doing even for a connection you trust completely: every tool's name, description and schema is context the model pays for. A page-writing connection with `courses`, `research` and `pages` puts about two dozen tools in front of the model instead of all [[count:tools]].

## Confirming before anything is lost

One thing on this surface is irreversible: **applying an outline that would delete pages that already have text**. `apply_structure` works out what would be lost first and refuses unless the client confirms with `confirm_removals`. `preview_structure` with a `course_id` reports the same beforehand: what is kept, created and deleted.

A client on protocol revision **2026-07-28** that can ask its user a question gets the question instead: the call pauses (`resultType: "input_required"`), the client asks you, and repeats the call with the answer. The continuation is signed with HMAC-SHA256, bound to the connection, the account, the tool and a digest of the arguments, expires after fifteen minutes and can be redeemed once - a confirmation for deleting three pages cannot be reused for fifty. Older clients get the refusal naming `confirm_removals`, as they always did.

## Protocol details

CourseForge answers **both eras of MCP on one URL**: the stateless 2026-07-28 revision (`server/discover`, `resultType`, cacheable lists with `ttlMs`) and the four legacy revisions (`initialize`, session-style; JSON-RPC batches are refused). Which era a request belongs to is read from the request itself and never remembered. The transport is plain HTTP POST; `GET` and `DELETE` answer 405.

Two client limits it works around:

- **Claude Code truncates a server's instructions at 4,096 characters**, so CourseForge's instructions put the useful part first and stay short.
- **Claude Code moves a tool result over 25,000 tokens or 50,000 characters into a file** by default, so tools that can return a lot declare a larger ceiling in the `_meta` slot the protocol reserves for it. Every answer is also bounded by CourseForge itself: a long course comes in parts, and the answer says how to ask for the next one.

A request on the 2026-07-28 revision has to carry its `_meta` envelope (`protocolVersion`, `clientCapabilities`) and the three headers `MCP-Protocol-Version`, `Mcp-Method` and `Mcp-Name`; without them it is refused with HTTP 400 (`-32602`, or `-32020` when a header disagrees with the body). An unknown tool is the protocol error `-32602`, not a tool result. A message without an `id` is a notification: 202, and nothing runs.

## Security

- The endpoint has no session and no cookie: a bearer token, checked on every request, and 401 for an unknown one. An installation with no connections has no way in at all.
- A request carrying a browser `Origin` that is neither this host nor listed in **Settings › MCP › allowed origins** is refused with 403 - a defence against DNS rebinding. Claude Code, the desktop app and other command-line clients send no `Origin` and are unaffected. Add an origin only when you really have a browser-based client.
- **Settings › MCP** can switch the endpoint off entirely.
- Signing in, redeeming an invite and first-run setup have no MCP equivalent: they create the credential a tool call needs. `revoke_my_connection` is the nearest thing to signing out, and it is permanent.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| Every request is 401 on Apache | Apache drops the `Authorization` header under CGI/FastCGI. The shipped `.htaccess` re-exposes it; check it is in place. Or use `?token=`. |
| 403 "origin not allowed" | A browser-based client: add its exact origin to `mcp.allowed_origins`. |
| Tool calls time out while a page is written | Raise the client's tool timeout (Codex: `tool_timeout_sec`) and your server's own limit. |
| The client sees fewer tools than expected | The connection is narrowed, or the account is not an administrator. `list_scopes` shows the ceiling. |
| The Claude desktop app cannot reach a local install | Custom connectors connect from Anthropic's cloud. Use a public HTTPS hostname on port 443 or a tunnel - or use Claude Code (or the desktop app's Code tab), which connects from your machine. |
| 400 with `-32020` | A proxy strips the `Mcp-Method`, `Mcp-Name` or `MCP-Protocol-Version` header. Let them through. |

The full list of tools, with every argument, is in the [MCP tool reference](mcp-tools.md).
