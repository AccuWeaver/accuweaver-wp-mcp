## Install in this order

1. **IndieAuth.** Nothing to install: the AccuWeaver build of IndieAuth is bundled in the plugin (MIT). A standalone IndieAuth plugin is optional and, when active, is used instead.
2. **accuweaver-mcp-auth** (this plugin): [accuweaver-mcp-auth-{{VERSION}}.zip]({{PLUGIN_ZIP_URL}}). In wp-admin, go to Plugins > Add New > Upload Plugin, then activate it.
3. **The MCP server on your computer** (Node 20+): add the config snippet from Settings > MCP Setup; it runs the pinned release with npx. The snippet uses `"command": "npx"` and `"args": ["-y", "{{MCP_URL}}"]` ({{MCP_VERSION}}, sha256 `{{MCP_SHA256}}`, [release page]({{MCP_SOURCE_URL}})). To log in from a terminal, run `npx -y {{MCP_URL}} login`. If your MCP client cannot find npx, use its absolute path as the command (`which npx`). Always use the full release URL: the name `wordpress-mcp-server` on the npm registry belongs to an unrelated package, so never run `npx wordpress-mcp-server` or `npm i wordpress-mcp-server`.

## Standalone copy of the AccuWeaver IndieAuth build (optional)

[indieauth-{{FORK_VERSION}}.zip]({{FORK_URL}}) (sha256 `{{FORK_SHA256}}`, [source release]({{FORK_SOURCE_URL}})).

This is an unofficial development build of IndieAuth plus fixes proposed upstream ([indieweb/wordpress-indieauth#389](https://github.com/indieweb/wordpress-indieauth/pull/389) token lookup recursion, [indieweb/wordpress-indieauth#390](https://github.com/indieweb/wordpress-indieauth/pull/390) redirect notice, and the legacy-token migration). Use it only to test those fixes.

- It shows the user's name on the consent screen and a softer loopback notice.
- It includes IndieAuth's unreleased post-based token storage and a per-request migration of existing tokens with known narrow race conditions.
- Turn off auto-updates for IndieAuth while using it.
- Switching back to the official 5.1.0 means tokens moved to the new storage are no longer seen, so MCP clients must log in again.
- This option will be removed once an upstream IndieAuth release includes the fixes.

The IndieAuth zip on this page is a copy of the pinned release listed in `bundle.json`. Its sha256 file is attached. The MCP server is not mirrored: npx downloads it from its own release.

## Changes in {{VERSION}}

{{CHANGELOG}}
