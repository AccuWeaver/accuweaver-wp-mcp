# AccuWeaver WordPress Sites
Manages which WordPress sites Kiro connects to. Each site runs the [accuweaver-wp-mcp](https://github.com/AccuWeaver/accuweaver-wp-mcp) plugin, which provides the tools (17 of them: users, posts, comments, categories). This power only manages the Kiro entries. It has no MCP server of its own and no site URL built in.

## What a site entry is
One user-level entry in `~/.kiro/settings/mcp.json`, under `mcpServers`:

```json
{ "type": "http", "url": "https://<site>/wp-json/accuweaver-mcp/v1/mcp" }
```

There is no `oauth` block and no pinned port. Kiro signs in with its built-in identity and picks a free loopback port for each sign-in. You sign in once per site, and the first connection to a new host asks you to trust the domain. The same entry typed by hand works without this power.

## Skill
| Skill | Use it for |
|-------|-----------|
| `manage-sites` | Add, list, enable, disable or remove a WordPress site in Kiro |
| `manage-sites-copilot` | The same for GitHub Copilot (`~/.copilot/mcp-config.json`, `copilot mcp` commands) |

## Guarantees
- The agent never writes `~/.kiro/settings`. Every change goes through your confirmation in Kiro, or through a command you approve.
- A site is added only after you confirm the URL the agent states back to you.
- Tokens and secrets are never printed.
- Only user scope (all workspaces) is supported.

## Requirements
Node 20 or later for the helper script `scripts/sites.mjs` (it only reads and prints). `kiro-cli` is optional.
## Logo
Kiro shows a power's logo only for powers installed from a registry. Add the AccuWeaver registry (once). Kiro reads registries only from local files, so download the registry file once (re-run the same command to update it):
```bash
mkdir -p ~/.kiro/powers/registries && curl -fsSL https://raw.githubusercontent.com/AccuWeaver/accuweaver-wp-mcp/main/powers-registry.json -o ~/.kiro/powers/registries/accuweaver.json
```
Then restart Kiro or refresh the Powers panel; search for `accuweaver` and install the power from the AccuWeaver registry, and it shows its icon.
If you installed this power earlier by URL or from a folder (Add Custom Power), uninstall it first and then install it from the registry: a power installed that way stays linked to its old entry and shows no logo.
