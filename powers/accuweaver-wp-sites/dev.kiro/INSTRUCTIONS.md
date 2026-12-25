# AccuWeaver WordPress Sites
Manages which WordPress sites Kiro connects to. Each site runs the [accuweaver-wp-mcp](https://github.com/roboweaver/accuweaver-wp-mcp) plugin, which provides the tools (17 of them: users, posts, comments, categories). This power only manages the Kiro entries. It has no MCP server of its own and no site URL built in.

## What a site entry is
One user-level entry in `~/.kiro/settings/mcp.json`, under `mcpServers`:

```json
{ "type": "http", "url": "https://<site>/wp-json/accuweaver-mcp/v1/mcp" }
```

There is no `oauth` block and no pinned port. Kiro signs in with its built-in identity and picks a free loopback port for each sign-in. You sign in once per site, and the first connection to a new host asks you to trust the domain. The same entry typed by hand works without this power.

## Skill
| Skill | Use it for |
|-------|-----------|
| `manage-sites` | Add, list, enable, disable or remove a WordPress site |

## Guarantees
- The agent never writes `~/.kiro/settings`. Every change goes through your confirmation in Kiro, or through a command you approve.
- A site is added only after you confirm the URL the agent states back to you.
- Tokens and secrets are never printed.
- Only user scope (all workspaces) is supported.

## Requirements
Node 20 or later for the helper script `scripts/sites.mjs` (it only reads and prints). `kiro-cli` is optional.
## Logo
Kiro shows a power's logo only for powers installed from a registry. Add the AccuWeaver registry (once): save this as `~/.kiro/powers/registries/accuweaver.json`, then restart Kiro or refresh the Powers panel:
```json
{"name":"accuweaver","type":"repo","repoUrl":"https://github.com/roboweaver/accuweaver-wp-mcp.git","pathInRepo":"powers-registry.json"}
```
Or create the file with one command in a terminal:
```bash
mkdir -p ~/.kiro/powers/registries && printf '%s\n' '{"name":"accuweaver","type":"repo","repoUrl":"https://github.com/roboweaver/accuweaver-wp-mcp.git","pathInRepo":"powers-registry.json"}' > ~/.kiro/powers/registries/accuweaver.json
```
Then restart Kiro; the power appears in the Powers panel with its icon.
The registry file is `powers-registry.json` in this repository and lists the power with its icon. If you earlier used Add Custom Power for this power, remove that entry first: a custom entry with the same name shadows the registry power and shows no logo.
