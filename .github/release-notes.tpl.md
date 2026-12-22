## Install in this order

1. **IndieAuth.** Installing accuweaver-mcp-auth prompts you to install IndieAuth from WordPress.org (official 5.1.0). This is the recommended choice and works with the MCP server today.
2. **accuweaver-mcp-auth** (this plugin): [accuweaver-mcp-auth-{{VERSION}}.zip]({{PLUGIN_ZIP_URL}}). In wp-admin, go to Plugins > Add New > Upload Plugin, then activate it.
3. **The MCP server on your computer** (Node 20+): [{{MCP_VERSION}} tarball]({{MCP_URL}}) (sha256 `{{MCP_SHA256}}`, [source release]({{MCP_SOURCE_URL}})). Configure it with the snippet from Settings > MCP Setup.

## Optional: the AccuWeaver IndieAuth build

[indieauth-{{FORK_VERSION}}.zip]({{FORK_URL}}) (sha256 `{{FORK_SHA256}}`, [source release]({{FORK_SOURCE_URL}})).

This is an unofficial development build of IndieAuth plus fixes proposed upstream ([indieweb/wordpress-indieauth#389](https://github.com/indieweb/wordpress-indieauth/pull/389) token lookup recursion, [indieweb/wordpress-indieauth#390](https://github.com/indieweb/wordpress-indieauth/pull/390) redirect notice, and the legacy-token migration). Use it only to test those fixes.

- It shows the user's name on the consent screen and a softer loopback notice.
- It includes IndieAuth's unreleased post-based token storage and a per-request migration of existing tokens with known narrow race conditions.
- Turn off auto-updates for IndieAuth while using it.
- Switching back to the official 5.1.0 means tokens moved to the new storage are no longer seen, so MCP clients must log in again.
- This option will be removed once an upstream IndieAuth release includes the fixes.

The IndieAuth zip and the MCP server tarball on this page are copies of the pinned releases listed in `bundle.json`. Their sha256 files are attached.

## Changes in {{VERSION}}

{{CHANGELOG}}
