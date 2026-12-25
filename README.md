# AccuWeaver WordPress MCP
![AccuWeaver MCP logo](accuweaver-wp-mcp/assets/logo/logo-full-512.png)


The business reason: this plugin lets LLMs and AI assistants interact with your WordPress site securely. People sign in through their normal WordPress login, using OAuth 2 from the bundled IndieAuth. WordPress capabilities and OAuth scopes limit what an AI client can do, and its tokens are revoked when the user logs out.

Technically, it is a WordPress plugin that serves 17 WordPress tools (users, posts, comments, categories) as a remote MCP server at `/wp-json/accuweaver-mcp/v1/mcp`, signed in with IndieAuth. It is the successor to [wordpress-mcp-server](https://github.com/roboweaver/wordpress-mcp-server), the stdio Node server that this plugin replaces: the same tool set rebuilt as a WordPress plugin, without the stats tools and the login and logout tools. The tools were ported from that server's `src/index.ts`. Kiro, or any MCP client that supports OAuth, connects to the plugin directly as a remote HTTP MCP server. No local Node server, npx command or `WP_OAUTH_*` environment variable is involved. The plugin serves the MCP client document, sets a default token lifetime of 4 hours, grants the extra capabilities the MCP tools need, and revokes the MCP tokens when the user logs out of WordPress. See `accuweaver-wp-mcp/readme.txt` for details and the changelog.

## Documentation
- [Setup guide](docs/setup-guide.md): step by step, from requirements to the first login.
- [User manual](docs/user-manual.md): how to log in and stay logged in, what each message means, signing out, and troubleshooting.
This README keeps the technical reference: the endpoint and tools, the Kiro entry, token lifetime, development and releases.
## Requirements

- WordPress 6.5 or later, PHP 7.4 or later. The remote tools need WordPress 6.9 or later (the Abilities API). On older versions sign-in works, no tools are offered, and an admin notice says so.
- Nothing else to install. IndieAuth is bundled in the plugin (the AccuWeaver build, MIT). A standalone IndieAuth plugin is optional; see [Bundled IndieAuth](#bundled-indieauth).

## Install
For the full step-by-step instructions with checks, use the [setup guide](docs/setup-guide.md). To sign in after setup, use the [user manual](docs/user-manual.md). In short, install in this order (the [releases page](https://github.com/roboweaver/accuweaver-wp-mcp/releases/latest) has the downloads):
1. **IndieAuth.** Nothing to install: it is bundled in this plugin. A standalone IndieAuth plugin is optional and, when active, is used instead.
2. **accuweaver-wp-mcp** (this plugin). Upload [accuweaver-wp-mcp.zip](https://github.com/roboweaver/accuweaver-wp-mcp/releases/latest/download/accuweaver-wp-mcp.zip) under Plugins > Add New > Upload Plugin and activate it. To update, choose "Replace current with uploaded".
3. **Your MCP client.** Add the site as a remote server; see [Connect Kiro](#connect-kiro). Nothing runs on your computer besides the client.
Settings > MCP Setup (administrators) shows the IndieAuth source and version, the client document URL, the redirect URI, the token lifetime and the refresh idle limit. The page still shows a config snippet, a login command and a download link for the superseded stdio server; ignore them. Its Kiro remote entry has no `oauth.clientId`; add it as shown below.
### Bundled IndieAuth
The plugin ships the AccuWeaver build of IndieAuth in `accuweaver-wp-mcp/lib/indieauth/` (version and pinned commit in `VERSION.txt`, refreshed with `npm run vendor:indieauth`). IndieAuth is MIT licensed; its `LICENSE.md` is kept in that folder and it is listed in `THIRD-PARTY-NOTICES.txt` (its `lib/mf2` parser is CC0). The bundle brings IndieAuth's full feature set: its settings page, FedCM, Web Sign-In and discovery headers.
- **A standalone IndieAuth plugin always wins**, whatever its version. Two copies cannot load together (classes, functions and constants would be declared twice), and both use the same options, tokens and rewrite rules, so the bundled copy stays unloaded. The plugin never refuses to run and never changes the standalone copy. It shows a notice on the Plugins screen and Settings > MCP Setup saying which copy is in use, as a warning when the installed copy is stock IndieAuth or older than the bundled one (the refresh idle limit then has no effect).
- To switch to a standalone copy, install and activate it. To go back, deactivate it. Activation and deactivation of this plugin run IndieAuth's own activation and deactivation only when the bundled copy is in use.

The AccuWeaver build is an unofficial development build of IndieAuth plus fixes proposed upstream ([indieweb/wordpress-indieauth#389](https://github.com/indieweb/wordpress-indieauth/pull/389) token lookup recursion, [indieweb/wordpress-indieauth#390](https://github.com/indieweb/wordpress-indieauth/pull/390) redirect notice, and the legacy-token migration). Its changes over stock IndieAuth:

- It shows the user's name on the consent screen and a softer loopback notice.
- It includes IndieAuth's unreleased post-based token storage and a per-request migration of existing tokens with known narrow race conditions.
- Switching to the official 5.1.0 as a standalone plugin means tokens moved to the new storage are no longer seen, so MCP clients must log in again.
- The bundle will move to an upstream release once one includes the fixes.

## Remote MCP endpoint and tools
The plugin serves a remote MCP server (Streamable HTTP) at `/wp-json/accuweaver-mcp/v1/mcp`. The URL is the same one the earlier 0.4.0 preview used, so existing MCP client entries keep working; reconnect the client once to get a new session. It is built on the WordPress [mcp-adapter](https://github.com/WordPress/mcp-adapter) v0.7.4, vendored in `accuweaver-wp-mcp/lib/mcp-adapter/` (release zip, sha256 in `VERSION.txt`). The adapter is GPL-2.0-or-later (its `LICENSE.md` is kept in that folder); the plugin as distributed is therefore GPL-2.0-or-later, and AccuWeaver's own files may remain MIT-licensed within that combined work. If the adapter plugin is installed separately, that copy is used and the vendored one is not loaded.

Tool names carry the prefix `accuweaver-` (the adapter names a tool after its ability, `accuweaver/get-users`), so they differ from the bare names of the superseded stdio server:

| Tool | What it does | Scopes (besides read) |
|---|---|---|
| `accuweaver-get-users`, `accuweaver-get-user` | List users, get one user or `me` | none |
| `accuweaver-create-user`, `accuweaver-update-user` | Create or update a user | create or update, and `users` |
| `accuweaver-delete-user` | Delete a user and reassign their posts (destructive) | delete and `users` |
| `accuweaver-list-posts`, `accuweaver-get-post` | List posts, get one post | none |
| `accuweaver-create-post`, `accuweaver-update-post` | Create or update a post | create or update |
| `accuweaver-delete-post` | Move a post to the Trash; with `force` delete it permanently (destructive) | delete |
| `accuweaver-get-comments`, `accuweaver-create-comment` | List comments, add a comment | create (for adding) |
| `accuweaver-list-categories`, `accuweaver-get-category` | List categories, get one category | none |
| `accuweaver-create-category`, `accuweaver-update-category` | Create or update a category | create or update |
| `accuweaver-delete-category` | Delete a category (destructive) | delete |

- **Sessions.** The adapter requires an `Mcp-Session-Id` after `initialize`. Sessions live in user meta (at most 32 per user, one day idle). MCP clients such as Kiro handle this themselves.
- **Scopes and capabilities.** Every call needs the `read` scope plus the scopes in the table, and the WordPress user must hold the capability (for example `edit_post`). A missing scope gives HTTP 403 with `WWW-Authenticate: Bearer error="insufficient_scope", scope="..."`; a missing capability gives 403. Anything WordPress itself refuses after that is returned as a tool error.
- **Users scope is opt-in.** The three user-management tools need the `users` scope. The plugin lists `read`, `create`, `update` and `delete` as its supported scopes, so a client that asks for those four cannot create or promote users. To enable the user tools, add `"users"` to `oauthScopes` in the client's MCP entry (Kiro: `oauth.oauthScopes`) and sign in again.
- **Destructive tools are off by default.** `delete-user`, `delete-category` and `delete-post` with `force` return an error until the site owner turns them on: `add_filter( 'accuweaver_mcp_allow_destructive', '__return_true' );` (the filter also receives the tool key). Moving a post to the Trash needs no filter.
- **Not ported:** the stats, clicks and referrer-spam tools and the login and logout tools of wordpress-mcp-server. The MCP client signs in through OAuth, so the plugin needs no login or logout tool.
- The adapter's own default server (`/wp-json/mcp/mcp-adapter-default-server`) is turned off, because it would expose these tools without the MCP-client check.

## Connect Kiro
The simplest entry is the site URL and nothing else. Kiro signs in with its built-in identity (see [Kiro's built-in identity](#kiros-built-in-identity)), once per site, and picks its own loopback port for each sign-in. Add it to `~/.kiro/settings/mcp.json`:
```json
{
  "mcpServers": {
    "accuweaver-example-com": {
      "type": "http",
      "url": "https://example.com/wp-json/accuweaver-mcp/v1/mcp"
    }
  }
}
```
The first connection to a new host asks you once to trust the domain.

### AccuWeaver WordPress Sites power (optional)
The Kiro power `accuweaver-wp-sites` adds, lists, enables, disables and removes site entries for you. It has no site URL built in, so it works for any site that runs this plugin. Entries are the plain entry above; they work the same without the power.

Install: in Kiro, open Powers > Add Custom Power > Import power from a repository URL, and use
`https://github.com/roboweaver/accuweaver-wp-mcp/tree/main/powers/accuweaver-wp-sites`
(or "Import power from a folder" with a local copy of `powers/accuweaver-wp-sites`). Update it with "Check for updates". Then ask Kiro, for example, "add the WordPress site https://example.com". Kiro shows its own confirmation before it writes the entry. The power needs Node 20 or later for its helper script. It supports user scope (all workspaces) only. Powers of this kind appear under `mcpServers` in your user `mcp.json`, not under `powers`.

Show the power with its logo by adding the AccuWeaver registry (once). Kiro reads registries only from local files, so download the registry file once (re-run the same command to update it):
```bash
mkdir -p ~/.kiro/powers/registries && curl -fsSL https://raw.githubusercontent.com/roboweaver/accuweaver-wp-mcp/main/powers-registry.json -o ~/.kiro/powers/registries/accuweaver.json
```
Then restart Kiro or refresh the Powers panel; search for `accuweaver` and install the power from the AccuWeaver registry, and it shows its icon.
If you installed this power earlier by URL or from a folder (Add Custom Power), uninstall it first and then install it from the registry: a power installed that way stays linked to its old entry and shows no logo.

Without the power, Settings > MCP Setup on each site shows the `kiro-cli mcp add` command (needs Kiro CLI installed and signed in with `kiro-cli login`) and, as the second option, the entry to paste into `~/.kiro/settings/mcp.json`.

### Fixed client entry (advanced)
Use this only when you want the site's own client document and a fixed redirect port instead of Kiro's built-in identity.

Add one entry per site to `~/.kiro/settings/mcp.json` (all workspaces) or `.kiro/settings/mcp.json` (one workspace):

```json
{
  "mcpServers": {
    "accuweaver-dev": {
      "type": "http",
      "url": "https://dev.example.com/wp-json/accuweaver-mcp/v1/mcp",
      "oauth": {
        "clientId": "https://dev.example.com/wp-json/accuweaver-mcp/v1/client",
        "redirectUri": "http://127.0.0.1:53683/callback",
        "oauthScopes": ["read", "create", "update", "delete"]
      }
    }
  }
}
```

- `oauth.clientId` is the client document URL of that site (`/wp-json/accuweaver-mcp/v1/client`).
- `oauth.redirectUri` is `http://127.0.0.1:<port>/callback`. Use a different port for every site (for example 53682, 53683, 53684), because Kiro listens on that port while you sign in. The plugin accepts any loopback port from 1024 to 65535 for MCP clients, with the path `/callback` or `/oauth/callback`, on `127.0.0.1` or `localhost`. Kiro takes the port from `oauth.redirectUri`; the plugin does not check it against a fixed value.
- Add `"users"` to `oauthScopes` only if you want the user tools (see above).
- Authenticate one server at a time. Finish or cancel a pending sign-in before you start another one.
- If Kiro opens two sign-in tabs for one click, complete the newest tab; it works. Kiro sends the sign-in request twice ([Kiro issue 12945](https://github.com/kirodotdev/Kiro/issues/12945)).

## GitHub Copilot
The GitHub Copilot app, the Copilot CLI and VS Code with Copilot connect with a URL-only entry in `~/.copilot/mcp-config.json` (no `oauth` block, no port). Copilot signs in with its built-in identity, once per site, on a random loopback port. This needs plugin 0.6.11 or later on each site; the option `accuweaver_mcp_accept_copilot` is on by default (set it to `0` to turn it off). Tested with the GitHub Copilot app 1.8.0.
Add a site with `copilot mcp add --transport http wpLocal http://localhost:8089/wp-json/accuweaver-mcp/v1/mcp` (Settings > MCP Setup on each site prints this command and the entry for that site), or paste the entry into the file. For several sites, add one entry per site with a unique name; each site has its own sign-in:
```json
{
  "mcpServers": {
    "wpLocal": { "type": "http", "url": "http://localhost:8089/wp-json/accuweaver-mcp/v1/mcp", "tools": ["*"] },
    "wpDev":   { "type": "http", "url": "https://dev.example.com/wp-json/accuweaver-mcp/v1/mcp", "tools": ["*"] }
  }
}
```
Microsoft 365 Copilot and Copilot on github.com (cloud agent, code review) are not supported: they do not support OAuth remote servers. The optional plugin `powers/accuweaver-wp-sites` has a `manage-sites-copilot` skill that adds, lists, enables, disables and removes site entries through `copilot mcp` commands that you approve. To install it, add the marketplace and install the plugin: in the Copilot app use Customize > Add plugin > `accuweaver-wp-sites@accuweaver` (after adding the marketplace `roboweaver/accuweaver-wp-mcp` from the Add plugin dropdown), or in the CLI run `copilot plugin marketplace add roboweaver/accuweaver-wp-mcp` then `copilot plugin install accuweaver-wp-sites@accuweaver`. The marketplace manifest is `.github/plugin/marketplace.json`. Until this is merged, add the branch with `copilot plugin marketplace add roboweaver/accuweaver-wp-mcp#feat/copilot-mcp`. Without it, the command and entry above work.

## Client document and redirect URI

The client document at `/wp-json/accuweaver-mcp/v1/client` is the OAuth `client_id`. It lists one redirect URI, `http://127.0.0.1:53682/callback`. This published URI is not what limits Kiro: for MCP clients the plugin also accepts a loopback redirect on any port from 1024 (see above), so a Kiro `redirectUri` on another port works without changes on the site.

The filter `accuweaver_mcp_redirect_port` changes only the port in that published `redirect_uris` entry. Only an integer from 1024 to 65535 is accepted; anything else falls back to 53682. It has one visible effect: on the IndieAuth approval page, the plugin replaces IndieAuth's "redirect URL does not match the domain of the client ID" warning with a neutral note only when the redirect URI equals the published one exactly. A Kiro entry on any other port still works, but the approval page then shows IndieAuth's original warning. If a site has one Kiro entry, setting the filter to that entry's port shows the note. Most setups do not need it:

```php
<?php
add_filter( 'accuweaver_mcp_redirect_port', fn() => 54000 );
```

## Kiro's built-in identity
Kiro can connect with a URL-only entry (no `oauth` block). It then identifies itself with the client ID `https://kiro.dev/oauth/client-metadata.json` and a loopback redirect. This is on by default. To turn it off, set the option `accuweaver_mcp_accept_kiro` to `0` (WP-CLI: `wp option update accuweaver_mcp_accept_kiro 0`), or return false from the filter `accuweaver_mcp_accept_kiro`. The plugin treats that one client ID as an MCP client (forced sign-in, logout revocation, capability limits and PKCE still apply), accepts http redirects on 127.0.0.1 or localhost, ports 1024 to 65535, paths `/oauth/callback` and `/kiro-mcp/oauth/callback`, and maps Kiro's default scopes (`openid email profile offline_access`) to `read create update delete`, never `users`. The approval page names the client "Kiro". Any local program can send that client ID, so check the redirect and scopes on the approval page. The site must be able to reach kiro.dev. The filter `accuweaver_mcp_known_client_ids` changes the allow-list.

## Token lifetime
When the IndieAuth option `indieauth_expires_in` has not been saved, the plugin sets the default access token lifetime to 4 hours (14400 s, the `DEFAULT_LIFETIME` constant) instead of IndieAuth's 14 days. This is a default for unconfigured sites, not a recommendation: on real sites set 8 hours (see below). IndieAuth 5.1.0 has no per-client lifetime hook, so the default applies to **every IndieAuth client on the site**, including Micropub apps, not only MCP clients.

To change or disable it:

```php
<?php
// Replace the default (clamped to 300..1209600 seconds).
add_filter( 'accuweaver_mcp_default_lifetime', fn() => 12 * HOUR_IN_SECONDS );
// Or disable the plugin's default so IndieAuth's own 14-day default applies.
add_filter( 'accuweaver_mcp_default_lifetime', '__return_zero' );
```

The MCP client refreshes only after a 401, and each refresh issues a new refresh token. The **refresh token idle limit** is 30 days by default, adjustable from 1 to 90 days in Settings > MCP Setup (option `accuweaver_mcp_refresh_days`). It renews on every refresh, so it limits idle time, not total session length. It works only with the bundled IndieAuth or an AccuWeaver build 5.1.0.2 or later, 5.1.0.3 for the 90 day cap and the field lock (function `\IndieAuth\indieauth_get_refresh_lifetime()`); with stock IndieAuth 5.1.0 or an older AccuWeaver build a refresh token lasts the access lifetime plus 5 minutes (`expires_in + 300`, 4 h 5 min at the 14400 default), and the setting is shown disabled. The plugin setting is the only knob: this plugin filters `indieauth_refresh_expires_in` (priority 20) and a value saved in the IndieAuth option of that name, or on Settings > IndieAuth (where the field is locked), is ignored. IndieAuth keeps the result between `expires_in + 300` and 90 days. On real sites, set an access lifetime of 8 hours (28800 s): `wp option update indieauth_expires_in 28800`.

Saving a value in Settings > IndieAuth (or `wp option update indieauth_expires_in <seconds>`) also overrides the default. Activation seeds the option with the default unless the filter disables it.

## Development

```bash
npm ci
npm test                  # vitest tests for the version scripts
php accuweaver-wp-mcp/tests/run.php
npm run plugin:check      # version consistency; compares with origin/main
```

`tests/live.php` runs inside WordPress (`wp eval-file`) and exercises the full protocol and all 17 tools in-process; it is not part of CI.

The plugin lives in `accuweaver-wp-mcp/`; everything in it except `tests/` ships in the zip, including the vendored `lib/mcp-adapter/`. `bundle.json` and the scripts stay in the repo.

## Versioning and release

The plugin version has one source: the `Version:` header in `accuweaver-wp-mcp/accuweaver-wp-mcp.php`. The `Stable tag:` in `readme.txt` is written from it and checked against it.

```bash
npm run plugin:bump -- patch        # or minor, major, or an explicit X.Y.Z
# edit the TODO line under == Changelog == in readme.txt, then open a PR
npm run plugin:zip                  # optional local build: dist/accuweaver-wp-mcp-<version>.zip
```

CI (`.github/workflows/ci.yml`) runs the tests, `php -l`, the PHP tests and `plugin:check` on pull requests and pushes to main. The check fails when the two version fields disagree, or when any shipped file (anything in `accuweaver-wp-mcp/` except `tests/`, including `readme.txt`) changed against the base branch without a higher version.

`bundle.json` pins the AccuWeaver IndieAuth zip and still pins the `.tgz` of the superseded wordpress-mcp-server (version, release URLs, sha256), which the MCP Setup page and the release notes still mention. After editing it, run `node scripts/bundle.mjs sync` to regenerate `accuweaver-wp-mcp/bundle-data.php`, which the MCP Setup page reads (no JSON parsing or network at runtime). CI fails when the two disagree (`node scripts/bundle.mjs check`).

To release, merge the bump PR, then tag and push:

```bash
git tag vX.Y.Z && git push origin vX.Y.Z
```

The release workflow (`.github/workflows/release.yml`) checks that the tag equals the `Version:` header and `Stable tag`, that `readme.txt` has a changelog entry for it, and that lint and tests pass. It also downloads every asset in `bundle.json` and checks that the sha256 matches. It then builds the zip and creates one GitHub release with `accuweaver-wp-mcp-X.Y.Z.zip`, a copy named `accuweaver-wp-mcp.zip`, a mirrored copy of the IndieAuth zip with a `.sha256` file (the superseded MCP server is not mirrored), and release notes rendered from `.github/release-notes.tpl.md` (install order, the IndieAuth build text, and the changelog entry).

## Origin

The plugin began as the login companion inside `roboweaver/wordpress-mcp-server`, was moved out at commit 2a3b7f6 (`wordpress-plugin/accuweaver-mcp-auth/` and the plugin scripts) without history (first release v0.2.1), and since 0.5.0 serves the tools itself as a remote MCP server. It is now the successor to wordpress-mcp-server, whose last stdio release is superseded.

## License

GPL-2.0-or-later (the plugin bundles a GPL-2.0-or-later adapter); AccuWeaver's own files may remain MIT-licensed within the combined work. See `LICENSE` and the third-party notices below.

## Third-party notices
Also shipped in the plugin as `THIRD-PARTY-NOTICES.txt`; each component keeps its license file.

| Component | Version | License | Path |
|---|---|---|---|
| WordPress mcp-adapter | 0.7.4 | GPL-2.0-or-later | `lib/mcp-adapter/` |
| automattic/jetpack-autoloader | 6.0.4 | GPL-2.0-or-later | `lib/mcp-adapter/vendor/automattic/jetpack-autoloader/` |
| wordpress/php-mcp-schema | 0.2.0 | GPL-2.0-or-later | `lib/mcp-adapter/vendor/wordpress/php-mcp-schema/` |
| Composer runtime | n/a | MIT | `lib/mcp-adapter/vendor/composer/` |
| IndieAuth (AccuWeaver fork) | 5.1.0.3-accuweaver | MIT | `lib/indieauth/` |
| php-mf2 (inside IndieAuth) | n/a | CC0 | `lib/indieauth/lib/mf2/` |

All are GPL-2.0-compatible.
