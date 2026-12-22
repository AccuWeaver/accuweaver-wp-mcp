# AccuWeaver MCP Auth

WordPress companion plugin for the login of [wordpress-mcp-server](https://github.com/roboweaver/wordpress-mcp-server). It serves the MCP client document, sets a short default token lifetime, grants the extra capabilities the MCP tools need, and revokes the MCP tokens when the user logs out of WordPress. See `accuweaver-mcp-auth/readme.txt` for details and the changelog.

## Requirements

- WordPress 6.5 or later, PHP 7.4 or later.
- The [IndieAuth](https://wordpress.org/plugins/indieauth/) plugin (5.1.0 or later). The plugin declares it as required, so WordPress blocks activation without it.

## Install

1. Download [accuweaver-mcp-auth.zip](https://github.com/roboweaver/accuweaver-mcp-auth/releases/latest/download/accuweaver-mcp-auth.zip) (always the latest release), or a versioned `accuweaver-mcp-auth-X.Y.Z.zip` from the [releases page](https://github.com/roboweaver/accuweaver-mcp-auth/releases).
2. In wp-admin, go to Plugins > Add New > Upload Plugin, choose the zip, and activate it. To update, upload the new zip and choose "Replace current with uploaded".

## Contract with wordpress-mcp-server

The two projects share no code, only two facts. Change either one in both repositories and note it in both changelogs (a breaking change bumps the minor version).

- Client document route: `/wp-json/accuweaver-mcp/v1/client`. The server's `WP_OAUTH_CLIENT_ID` is set to this URL.
- Redirect URI: `http://127.0.0.1:53682/callback` (port 53682, the server's default `WP_OAUTH_REDIRECT_PORT`).

## Development

```bash
npm ci
npm test                  # vitest tests for the version scripts
php accuweaver-mcp-auth/tests/run.php
npm run plugin:check      # version consistency; compares with origin/main
```

The plugin lives in `accuweaver-mcp-auth/`; everything in it except `tests/` ships in the zip.

## Versioning and release

The plugin version has one source: the `Version:` header in `accuweaver-mcp-auth/accuweaver-mcp-auth.php`. The `Stable tag:` in `readme.txt` is written from it and checked against it.

```bash
npm run plugin:bump -- patch        # or minor, major, or an explicit X.Y.Z
# edit the TODO line under == Changelog == in readme.txt, then open a PR
npm run plugin:zip                  # optional local build: dist/accuweaver-mcp-auth-<version>.zip
```

CI (`.github/workflows/ci.yml`) runs the tests, `php -l`, the PHP tests and `plugin:check` on pull requests and pushes to main. The check fails when the two version fields disagree, or when any shipped file (anything in `accuweaver-mcp-auth/` except `tests/`, including `readme.txt`) changed against the base branch without a higher version.

To release, merge the bump PR, then tag and push:

```bash
git tag vX.Y.Z && git push origin vX.Y.Z
```

The release workflow (`.github/workflows/release.yml`) checks that the tag equals the `Version:` header and `Stable tag`, that `readme.txt` has a changelog entry for it, and that lint and tests pass. It then builds the zip and creates the GitHub release with `accuweaver-mcp-auth-X.Y.Z.zip` and a copy named `accuweaver-mcp-auth.zip`. The changelog entry becomes the release notes.

## Origin

Moved from `roboweaver/wordpress-mcp-server` at commit 2a3b7f6 (`wordpress-plugin/accuweaver-mcp-auth/` and the plugin scripts), without history. First release: v0.2.1.

## License

MIT, see `LICENSE`.
