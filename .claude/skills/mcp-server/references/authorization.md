# MCP authorization (2026-07-28) for a server, and what CourseForge does instead

Checked 2026-11-30 against
https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization
and Anthropic's connector guidance
(https://claude.com/docs/connectors/building/authentication).

## The rules in one screen

- **Authorization is OPTIONAL.** When an HTTP server supports it, it SHOULD
  conform to this spec; stdio servers SHOULD NOT and take credentials from the
  environment. "Clients and servers MAY negotiate their own custom
  authentication and authorization strategies" (basic/index). A static bearer
  token issued by the application, as CourseForge does, is such a custom
  strategy.
- An OAuth-protected MCP server is an **OAuth 2.1 resource server**. It MUST
  implement **Protected Resource Metadata (RFC 9728)** and validate that each
  access token was issued **for it** (audience, RFC 8707). Invalid/expired
  token: **401**. Insufficient scope: **403** with
  `WWW-Authenticate: Bearer error="insufficient_scope", scope="...", resource_metadata="..."`.
- Tokens: client MUST use `Authorization: Bearer`, on every HTTP request;
  "Access tokens **MUST NOT** be included in the URI query string".
- **No token passthrough**: never accept tokens issued for something else, never
  forward the client's token downstream.
- Discovery: 401 with
  `WWW-Authenticate: Bearer resource_metadata="https://host/.well-known/oauth-protected-resource", scope="..."`;
  without the header, clients probe
  `/.well-known/oauth-protected-resource/<mcp-path>` then
  `/.well-known/oauth-protected-resource`. The PRM document's `resource` must
  equal the server URL exactly; `authorization_servers` lists the issuer(s).
  Authorization servers expose RFC 8414 or OpenID Connect discovery.
- Client registration, in priority order: **Client ID Metadata Documents**
  (CIMD; the client_id is an HTTPS URL the AS fetches; SHOULD support),
  pre-registration, **Dynamic Client Registration** (RFC 7591, **deprecated in
  2026-07-28**, kept for old authorization servers). DCR clients MUST send an
  `application_type` (SEP-837). Credentials are bound to the issuer that issued
  them (SEP-2352).
- PKCE S256 required; clients MUST send `resource` (RFC 8707) on authorization
  and token requests; the AS SHOULD return `iss` (RFC 9207) and clients MUST
  check a present `iss` against the recorded issuer (SEP-2468).
- Servers SHOULD NOT put `offline_access` in `scopes_supported` or challenges.
- `scopes_supported` should be the minimal set; ask for more with step-up
  challenges (see the security best-practices page, "Scope Minimization").

Minimal 401 for an OAuth-protected server:

```http
HTTP/1.1 401 Unauthorized
WWW-Authenticate: Bearer resource_metadata="https://mcp.example.com/.well-known/oauth-protected-resource", scope="files:read"
```

Minimal PRM document **[shape from RFC 9728; field set as used by Claude's docs]**:

```json
{"resource":"https://mcp.example.com/mcp",
 "authorization_servers":["https://auth.example.com"],
 "scopes_supported":["files:read"],
 "bearer_methods_supported":["header"]}
```

## What Claude (claude.ai, Desktop, mobile, Cowork, Claude Code) adds

From claude.com/docs/connectors/building/authentication (2026-11-30):

- Supported auth types: `oauth_dcr`, `oauth_cimd` (default), Anthropic-held
  client credentials, custom connection, **`static_headers` (beta, limited set
  of organisations)**, `none`.
- A **401** is required to start sign-in; a `WWW-Authenticate` on a 200 is
  ignored. Only the first `authorization_servers` entry is used. CIMD is chosen
  only when the AS metadata advertises `client_id_metadata_document_supported:
  true` and `none` in `token_endpoint_auth_methods_supported`; otherwise DCR.
- Redirect URIs: `https://claude.ai/api/mcp/auth_callback` for the hosted apps;
  Claude Code uses a loopback redirect on any port (`http://localhost/callback`
  and `http://127.0.0.1/callback` in its CIMD) - match port-agnostically.
- 10 s for discovery/registration/token endpoints, 30 s for refresh.
- Static credentials: standard header names (`authorization`, `x-api-key`,
  `x-auth-token`) work; Claude adds no `Bearer` prefix itself; up to four
  headers **[from the add-unlisted page via a sub-agent; not re-read]**.
  "**Never accept it in the URL**: don't read tokens from query parameters such
  as `?token=`".
- Traffic comes from `160.79.104.0/21`; custom connectors are reached from
  Anthropic's cloud, public HTTPS on port 443 only.

## CourseForge's model (src/Domain/McpClients.php, src/Mcp/Server.php)

- No OAuth, no PRM. A connection is created in the app (Connect screen or
  `create_my_connection`), a 32-byte random token `cf4_...` (legacy `cf3_...`
  still accepted) is shown once, and only its SHA-256 is stored (unique index;
  lookup by hash). Not a password hash on purpose: the token is high-entropy and
  must be found by value.
- Every request resolves token -> connection -> account; the account's **current**
  role, disabled flag and `password_reset_at` are read each time, so demotion,
  disabling or an administrator's password reset take effect on the next
  request. Expiry is per connection. Revocation follows `parent_id` lineage
  (connections minted by a connection die with it).
- Scopes are CourseForge tool groups, not OAuth scopes: they narrow, never
  widen; `admin` requires an admin account; `whoami` is always available.
- Unknown/expired/revoked token: **401** with `WWW-Authenticate: Bearer
  realm="CourseForge"` (no `resource_metadata`, because there is no OAuth). A
  client that reacts to 401 by starting OAuth discovery will fail - which is
  correct, the fix is a valid token.
- `?token=` is accepted as a fallback for Claude custom connectors without the
  request-headers beta. This contradicts the OAuth token rule and Anthropic's
  guidance and is a documented trade-off (history and logs). The header always
  wins. Removing the fallback is a product decision, not a protocol fix.
- Kill switch `mcp.enabled` (404 when off); browser `Origin` allow-list
  `mcp.allowed_origins` (403 otherwise; CORS headers only for allowed origins).

If OAuth is ever added: serve PRM at
`/.well-known/oauth-protected-resource/api/mcp.php` (path-suffixed form) or put
`resource_metadata` in the 401, make `resource` equal the configured
`mcp.public_url` exactly, validate audience, keep the static tokens working for
the CLI clients, and never forward tokens to BookStack or the AI providers.
