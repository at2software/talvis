# TALVIS MCP server

A [Model Context Protocol](https://modelcontextprotocol.io) server that lets an AI assistant such as
Claude Desktop maintain companies, contacts, projects and quotes in TALVIS **as the logged-in user**.
Every request carries the user's own OpenID Connect access token, so TALVIS applies exactly the
roles the user has in the browser (`project_manager`, `invoicing`, …). There is no business logic
and no database access here; each tool calls the regular TALVIS REST API.

## Build

```bash
cd mcp-talvis
npm ci
npm run build
```

Requires Node.js 20 or newer.

## Configuration

| Variable | Meaning |
|---|---|
| `TALVIS_URL` | API base URL including `/backend/api`, e.g. `https://talvis.example.com/backend/api` |
| `TALVIS_OIDC_ISSUER` | Keycloak realm URL, e.g. `https://auth.example.com/realms/example` |
| `TALVIS_OIDC_CLIENT_ID` | Client the tokens are issued for; default `talvis` (the TALVIS web client) |

### Identity provider

The server logs in with the OAuth 2.0 Device Authorization Grant and keeps an offline refresh
token. In Keycloak, enable **OAuth 2.0 Device Authorization Grant** in the client's *Capability
config*. Users need the realm role `offline_access` (part of the default roles). Revoke a login
under *Users → … → Sessions → Offline sessions* or in the user's account console.

Using the web client keeps the access tokens identical to the browser's, so a reverse proxy that
accepts the browser's bearer tokens (e.g. oauth2-proxy with `skip_jwt_bearer_tokens`) accepts these too.

## Login

```bash
TALVIS_URL=… TALVIS_OIDC_ISSUER=… node dist/index.js login
```

Open the printed URL, confirm the code, done. Credentials are stored per issuer and client in
`~/.talvis-mcp/` and refreshed automatically. `node dist/index.js logout` deletes them.

Without a valid login, a tool call starts the device login itself and answers with the link and
code, so the user can confirm it straight from the chat; the server keeps polling in the background
and the next tool call after the confirmation works. The terminal login is only needed for setups
without a chat to show the link in.

## Claude Desktop

`claude_desktop_config.json` (Windows: `%APPDATA%\Claude\`, Microsoft Store version:
`%LOCALAPPDATA%\Claude-Data\claude_<package id>\`, macOS: `~/Library/Application Support/Claude/`):

```json
{
    "mcpServers": {
        "talvis": {
            "command": "node",
            "args": ["C:/path/to/backend/mcp-talvis/dist/index.js"],
            "env": {
                "TALVIS_URL": "https://talvis.example.com/backend/api",
                "TALVIS_OIDC_ISSUER": "https://auth.example.com/realms/example"
            }
        }
    }
}
```

Run `login` once in a terminal with the same environment before starting Claude Desktop.

## Tools

| Tool | REST calls |
|---|---|
| `talvis_search` | `POST search`, `POST marketing-suppressions/status` |
| `talvis_check_marketing_address` | `GET marketing-suppressions/check` |
| `talvis_get_company` | `GET companies/{id}`, `GET companies/{id}/projects` |
| `talvis_create_company` | `POST companies`, `PUT companies/{id}`, `POST marketing-suppressions/status` |
| `talvis_update_company` | `GET` + `PUT companies/{id}` (vCard merged: address replaced, website/e-mail/phone only added) |
| `talvis_add_contact` | `POST companies/{id}/employees`, `PUT company_contacts/{id}` |
| `talvis_create_project` | `POST companies/{id}/projects`, `PUT projects/{id}` |
| `talvis_update_project` | `PUT projects/{id}` |
| `talvis_list_products` | `GET products` |
| `talvis_get_quote` | `GET projects/{id}`, `GET projects/{id}/params/PROJECT_PREFIX`, `GET projects/{id}/invoice-items` |
| `talvis_set_quote_prefix` | `PUT projects/{id}/params/PROJECT_PREFIX` |
| `talvis_add_quote_items` | `POST invoice_items` (stage 0, appended) |
| `talvis_update_quote_item` | `PUT invoice_items/{id}` |
| `talvis_delete_quote_item` | `DELETE invoice_items/{id}` (open quote items only) |
| `talvis_reorder_quote_items` | `PUT invoice_items/reorder` |
| `talvis_list_milestones` | `GET projects/{id}`, `GET projects/{id}/milestones` |
| `talvis_add_milestones` | `POST projects/{id}/milestones` (appended), `PUT milestones/{id}` for description and assignee; on failure `DELETE` of the ones already created |
| `talvis_update_milestone` | `PUT milestones/{id}` |
| `talvis_delete_milestone` | `GET` + `DELETE milestones/{id}` |
| `talvis_get_estimates` | `GET projects/{id}`, `GET projects/{id}/invoice-items/estimation`, `GET projects/{id}/invoice-items/stats` |
| `talvis_get_estimation_accuracy` | `GET stats/prediction-accuracy` |

Required roles: `project_manager` or `marketing` for companies and contacts, `project_manager` for
project updates, `invoicing` or `project_manager` for quote items. Milestones need no role, like on
the project's milestone board. Estimates need no role either, like the project's planning page;
estimation accuracy needs `hr` or `project_manager`.

Milestone dates are returned as calendar days in Europe/Berlin (the API serializes them as UTC
midnight-of-the-previous-day timestamps). `description` maps to the milestone's plain-text
`comments`, `workload_hours` is the planned effort in hours.

## Prompt

`prepare_in_talvis` transfers the result of a conversation into TALVIS: it collects company,
contacts, project and quote from the chat, checks for existing records, shows a plan and writes
only after the user's go.
