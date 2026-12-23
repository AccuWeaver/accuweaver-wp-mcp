# AccuWeaver MCP Auth

WordPress companion plugin for the login of [wordpress-mcp-server](https://github.com/roboweaver/wordpress-mcp-server). It serves the MCP client document, sets a short default token lifetime, grants the extra capabilities the MCP tools need, and revokes the MCP tokens when the user logs out of WordPress. See `accuweaver-mcp-auth/readme.txt` for details and the changelog.

## Requirements

- WordPress 6.5 or later, PHP 7.4 or later.
- The [IndieAuth](https://wordpress.org/plugins/indieauth/) plugin (5.1.0 or later). The plugin declares it as required, so WordPress blocks activation without it.

## Install
The [releases page](https://github.com/roboweaver/accuweaver-mcp-auth/releases/latest) has the plugin zip and the optional IndieAuth build; the MCP server runs from its own release with npx. Install in this order:
1. **IndieAuth.** Installing accuweaver-mcp-auth prompts you to install IndieAuth from WordPress.org (official 5.1.0). This is the recommended choice and works with the MCP server today.
2. **accuweaver-mcp-auth** (this plugin). Download [accuweaver-mcp-auth.zip](https://github.com/roboweaver/accuweaver-mcp-auth/releases/latest/download/accuweaver-mcp-auth.zip) (always the latest release), or a versioned `accuweaver-mcp-auth-X.Y.Z.zip` from the releases page. In wp-admin, go to Plugins > Add New > Upload Plugin, choose the zip, and activate it. To update, upload the new zip and choose "Replace current with uploaded". Installing by copying files with preserved timestamps (`rsync -a`, `tar`, `docker cp`) onto a server with opcache timestamp validation can keep serving the old code, because the release zip stores fixed file times; the WordPress upload installer is not affected, and in the copy case touch the files or reset opcache.
3. **The MCP server on your computer** (Node 20+): add the config snippet from Settings > MCP Setup; it runs the pinned release with npx. The snippet uses `"command": "npx"` and `"args": ["-y", "https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz"]`. To log in from a terminal, run `npx -y https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz login` with the same `WP_SITE_URL` and `WP_OAUTH_CLIENT_ID`. If your MCP client cannot find npx, use its absolute path as the command (`which npx`). Always use the full release URL: the name `wordpress-mcp-server` on the npm registry belongs to an unrelated package, so never run `npx wordpress-mcp-server` or `npm i wordpress-mcp-server`.

Settings > MCP Setup (administrators) shows the status of IndieAuth, the client document URL, the redirect URI, the token lifetime, the config snippet and the download links.

### Optional: the AccuWeaver IndieAuth build
Optional: the AccuWeaver IndieAuth build is an unofficial development build of IndieAuth plus fixes proposed upstream ([indieweb/wordpress-indieauth#389](https://github.com/indieweb/wordpress-indieauth/pull/389) token lookup recursion, [indieweb/wordpress-indieauth#390](https://github.com/indieweb/wordpress-indieauth/pull/390) redirect notice, and the legacy-token migration). Use it only to test those fixes.

- It shows the user's name on the consent screen and a softer loopback notice.
- It includes IndieAuth's unreleased post-based token storage and a per-request migration of existing tokens with known narrow race conditions.
- Turn off auto-updates for IndieAuth while using it.
- Switching back to the official 5.1.0 means tokens moved to the new storage are no longer seen, so MCP clients must log in again.
- This option will be removed once an upstream IndieAuth release includes the fixes.

## Contract with wordpress-mcp-server

The two projects share no code, only two facts. Change either one in both repositories and note it in both changelogs (a breaking change bumps the minor version).

- Client document route: `/wp-json/accuweaver-mcp/v1/client`. The server's `WP_OAUTH_CLIENT_ID` is set to this URL.
- Redirect URI: `http://127.0.0.1:53682/callback` (port 53682, the server's default `WP_OAUTH_REDIRECT_PORT`). The filter `accuweaver_mcp_redirect_port` changes the port. Only an integer from 1024 to 65535 is accepted; anything else falls back to 53682. The URI is always `http://127.0.0.1:<port>/callback`.

Add a mu-plugin (for example `wp-content/mu-plugins/accuweaver-mcp-port.php`) to change the port:

```php
<?php
add_filter( 'accuweaver_mcp_redirect_port', fn() => 54000 );
```

The MCP server's `WP_OAUTH_REDIRECT_PORT` must be set to the same port. The server checks this at login and fails early with a clear message when the two differ.

## Token lifetime
When the IndieAuth option `indieauth_expires_in` has not been saved, the plugin makes the default access token lifetime 4 hours (14400 s) instead of IndieAuth's 14 days. IndieAuth 5.1.0 has no per-client lifetime hook, so this default applies to **every IndieAuth client on the site**, including Micropub apps, not only the MCP server.

To change or disable it:

```php
<?php
// Replace the default (clamped to 300..1209600 seconds).
add_filter( 'accuweaver_mcp_default_lifetime', fn() => 12 * HOUR_IN_SECONDS );
// Or disable the plugin's default so IndieAuth's own 14-day default applies.
add_filter( 'accuweaver_mcp_default_lifetime', '__return_zero' );
```

Saving a value in Settings > IndieAuth (or `wp option update indieauth_expires_in <seconds>`) also overrides the default. Activation seeds the option with the default unless the filter disables it.

## Development

```bash
npm ci
npm test                  # vitest tests for the version scripts
php accuweaver-mcp-auth/tests/run.php
npm run plugin:check      # version consistency; compares with origin/main
```

The plugin lives in `accuweaver-mcp-auth/`; everything in it except `tests/` ships in the zip. `bundle.json` and the scripts stay in the repo.

## Versioning and release

The plugin version has one source: the `Version:` header in `accuweaver-mcp-auth/accuweaver-mcp-auth.php`. The `Stable tag:` in `readme.txt` is written from it and checked against it.

```bash
npm run plugin:bump -- patch        # or minor, major, or an explicit X.Y.Z
# edit the TODO line under == Changelog == in readme.txt, then open a PR
npm run plugin:zip                  # optional local build: dist/accuweaver-mcp-auth-<version>.zip
```

CI (`.github/workflows/ci.yml`) runs the tests, `php -l`, the PHP tests and `plugin:check` on pull requests and pushes to main. The check fails when the two version fields disagree, or when any shipped file (anything in `accuweaver-mcp-auth/` except `tests/`, including `readme.txt`) changed against the base branch without a higher version.

`bundle.json` pins the MCP server `.tgz` (run with npx) and the AccuWeaver IndieAuth zip (version, release URLs, sha256). After editing it, run `node scripts/bundle.mjs sync` to regenerate `accuweaver-mcp-auth/bundle-data.php`, which the MCP Setup page reads (no JSON parsing or network at runtime). CI fails when the two disagree (`node scripts/bundle.mjs check`).

To release, merge the bump PR, then tag and push:

```bash
git tag vX.Y.Z && git push origin vX.Y.Z
```

The release workflow (`.github/workflows/release.yml`) checks that the tag equals the `Version:` header and `Stable tag`, that `readme.txt` has a changelog entry for it, and that lint and tests pass. It also downloads every asset in `bundle.json` and checks that the sha256 matches. It then builds the zip and creates one GitHub release with `accuweaver-mcp-auth-X.Y.Z.zip`, a copy named `accuweaver-mcp-auth.zip`, a mirrored copy of the IndieAuth zip with a `.sha256` file (the MCP server is not mirrored, npx uses its own release), and release notes rendered from `.github/release-notes.tpl.md` (install order, the IndieAuth build text, and the changelog entry).

## Origin

Moved from `roboweaver/wordpress-mcp-server` at commit 2a3b7f6 (`wordpress-plugin/accuweaver-mcp-auth/` and the plugin scripts), without history. First release: v0.2.1.

## License

MIT, see `LICENSE`.
