# Setup guide

This guide takes you from a plain WordPress site to an MCP client that can work with it. The AccuWeaver WordPress MCP is a WordPress plugin that is itself the MCP server. Kiro, or any MCP client with OAuth support, connects to it directly as a remote HTTP MCP server. Nothing runs on your computer besides the client. Follow the steps in order. Each step says what you should see and how to check it.

The plugin is the successor to [wordpress-mcp-server](https://github.com/roboweaver/wordpress-mcp-server), the stdio Node server it replaces. If you used that server before, remove its entry from your MCP config: you no longer need Node, npx or any `WP_OAUTH_*` environment variable.

When setup is done, read the [user manual](user-manual.md) to sign in and stay signed in.

## What you are setting up

| Piece | Where it runs | What it does |
| --- | --- | --- |
| IndieAuth (bundled in the plugin below) | Your WordPress site | Runs the login and approval page and issues the tokens. |
| accuweaver-wp-mcp plugin (this repository) | Your WordPress site | Serves the MCP server and the 17 tools, tells IndieAuth which MCP clients may ask for a login, and sets a 4 hour default token lifetime. |
| Your MCP client (for example Kiro) | Your computer | Connects to the plugin at `/wp-json/accuweaver-mcp/v1/mcp` and handles the OAuth sign-in. |

You never type a WordPress password into the MCP client. WordPress asks you to sign in and approve in your browser.

## Step 1. Check the requirements

You need all of these:

- WordPress 6.5 or later, with PHP 7.4 or later. To use the 17 tools you need WordPress 6.9 or later; on older versions sign-in works but no tools are offered.
- A WordPress administrator account, to install plugins.
- Permalinks set to anything except **Plain** (Settings > Permalinks). The plugin's address starts with `/wp-json/`, which needs pretty permalinks.
- An MCP client that supports a remote HTTP MCP server with OAuth, such as Kiro.

## Step 2. IndieAuth (nothing to install)

The AccuWeaver WordPress MCP bundles the AccuWeaver build of IndieAuth (MIT licensed), so there is no separate plugin to install. If you already run a standalone IndieAuth plugin, it stays in use and the bundled copy is not loaded; Settings > MCP Setup shows which copy is in use.

Go on to step 3. Read the [notes on the bundled IndieAuth](../README.md#bundled-indieauth) if you want to know how it interacts with a standalone IndieAuth plugin.

## Step 3. Install accuweaver-wp-mcp

1. Download [accuweaver-wp-mcp.zip](https://github.com/roboweaver/accuweaver-wp-mcp/releases/latest/download/accuweaver-wp-mcp.zip). This link always points to the latest release. The [releases page](https://github.com/roboweaver/accuweaver-wp-mcp/releases/latest) also has versioned zips named `accuweaver-wp-mcp-X.Y.Z.zip`.
2. In wp-admin, go to **Plugins > Add New Plugin > Upload Plugin**.
3. Choose the zip and select **Install Now**.
4. Select **Activate Plugin**.

**Check:** Plugins shows AccuWeaver WordPress MCP as active. IndieAuth comes with it.

### Check the client document

The plugin publishes a small JSON file, the OAuth client document. Its address is the `clientId` you give your MCP client. Open this address in a browser, with your own site name:

```text
https://example.com/wp-json/accuweaver-mcp/v1/client
```

Or in a terminal:

```bash
curl -s https://example.com/wp-json/accuweaver-mcp/v1/client
```

**Check:** You see JSON that contains `client_id`, `client_name`, `client_uri` and a `redirect_uris` list with `http://127.0.0.1:53682/callback`. If you see a 404 or an HTML page, go to [Troubleshooting](#troubleshooting-setup-problems).

The published redirect URI does not limit your MCP client. The plugin accepts a loopback redirect on any port from 1024 to 65535 for MCP clients, with the path `/callback` or `/oauth/callback`.

## Step 4. Read the MCP Setup page

1. In wp-admin, go to **Settings > MCP Setup**. Only administrators see it.
2. Read the **Status** table.

**Check:** You should see these values.

| Row | What it should show |
| --- | --- |
| IndieAuth source | `Bundled with this plugin (5.1.0.4-accuweaver)` (or the installed plugin, if you run one) |
| Client document URL (client_id) | `https://example.com/wp-json/accuweaver-mcp/v1/client`, with your site name |
| Redirect URI | `http://127.0.0.1:53682/callback` |
| Token lifetime | `4 hours (14400 s)` with the source, such as "default of this plugin" |

The 4 hour value is the default for a site that has never saved a lifetime. On a real site, set 8 hours; see [Token lifetime](#token-lifetime).

The page makes no requests to other servers. It also still shows a config snippet, a login command and a download link for the superseded stdio server. Ignore them and use the entry in step 5. The Kiro remote entry on the page has no `oauth.clientId`; add it as shown below.

## Step 5. Add the site to Kiro

Add one entry per site to `~/.kiro/settings/mcp.json` (all workspaces) or `.kiro/settings/mcp.json` inside a workspace (that workspace only). If the file already has an `mcpServers` object, add the entry inside it. Do not paste a second `mcpServers` object.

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

- `url` is the MCP endpoint of the site.
- `oauth.clientId` is the client document URL from step 3.
- `oauth.redirectUri` is `http://127.0.0.1:<port>/callback`. Kiro takes the port from here and listens on it while you sign in, so use a different port for every site. The plugin accepts any loopback port from 1024 to 65535.
- `oauth.oauthScopes` lists the permissions to ask for. The `users` scope is not part of this list; see the [user manual](user-manual.md#the-users-scope).

Do not put a password or token in the config. There is none to add.

Other MCP clients that support a remote HTTP MCP server with OAuth can connect to the same URL. This guide does not list their config formats, because they differ by client and version.

## Step 6. First sign-in

1. Save the config. In Kiro, open the MCP settings and connect the server, then select **Authenticate**.
2. Kiro opens the WordPress sign-in in your browser. If WordPress asks you to sign in, sign in. Use a least-privilege account such as an Editor (see [the user manual](user-manual.md#which-wordpress-user-the-mcp-uses)). The plugin forces a fresh sign-in for each MCP authorization unless an administrator turned that off in Settings > MCP Setup.
3. On the approval page, check that the redirect address shown is the `127.0.0.1` address from your config. IndieAuth may also warn that the redirect URL does not match the domain of the client ID. For a loopback address that you set yourself, that warning is expected. The plugin replaces it with the note "Returns to the MCP server on this computer (127.0.0.1)." only when the redirect URI is exactly the one in the client document (port 53682, or the port set with the `accuweaver_mcp_redirect_port` filter). Then select **Approve**.
4. Return to Kiro. The server shows as connected.

**Check:** A tool call such as listing posts returns results. If a message about login or permissions appears, see the [user manual](user-manual.md#messages-you-may-see).

If Kiro opens two sign-in tabs for one click, complete the newest tab; it works. This is a Kiro behavior, tracked in [Kiro issue 12945](https://github.com/kirodotdev/Kiro/issues/12945). A page that says "Sign-in expired" belongs to an older tab. Close it.

## Kiro's built-in identity (optional)

By default the plugin accepts its own client document and Kiro's built-in identity, so Kiro can connect with a URL-only entry (no `oauth` block). To turn Kiro's built-in identity off, set the option `accuweaver_mcp_accept_kiro` to `0`, for example `wp option update accuweaver_mcp_accept_kiro 0`, or return false from the filter `accuweaver_mcp_accept_kiro`. Kiro's default scopes are then mapped to read, create, update and delete (never users). Check the app name "Kiro", the redirect and the scopes on the approval page. See the README section "Kiro's built-in identity".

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

## Token lifetime

When an administrator has never saved the IndieAuth option `indieauth_expires_in`, the plugin sets the access token lifetime to 4 hours (14400 s). This default applies to every IndieAuth client on the site. On a real site, set 8 hours so that a working day does not need a new sign-in:

```bash
wp option update indieauth_expires_in 28800
```

You can also change it in Settings > IndieAuth. The [README](../README.md#token-lifetime) lists the filters and the refresh token idle limit.

## Several sites

Add one entry per site, with a different name and a different `redirectUri` port for each, for example `accuweaver-prod` on 53682, `accuweaver-dev` on 53683 and `wordpress-local` on 53684. Each entry has its own `url` and `oauth.clientId`. Install the plugin on each site. Each site gets its own login.

Authenticate one server at a time. Finish or cancel a pending sign-in before you click Authenticate or Reauthenticate for another server, because Kiro listens on the port of the entry while it waits for the sign-in.

## Updating

| Piece | How to update |
| --- | --- |
| IndieAuth | Bundled: it updates with accuweaver-wp-mcp. A standalone IndieAuth plugin updates from the Plugins page as usual. |
| accuweaver-wp-mcp | Download the new zip, go to **Plugins > Add New Plugin > Upload Plugin**, and choose **Replace current with uploaded**. Reconnect the MCP client once afterwards to get a new session. |

If you copy the plugin files to a server by other means than the upload installer (`rsync -a`, `tar`, `docker cp`), the server may keep running the old code because the release zip stores fixed file times. Touch the files or reset opcache in that case.

## Uninstalling

1. Log out of WordPress in the browser. This revokes the MCP tokens of that user.
2. Remove the entry from your MCP config.
3. In wp-admin, deactivate and delete **AccuWeaver WordPress MCP**. The bundled IndieAuth goes with it. A standalone IndieAuth plugin, if you installed one, stays and can be deactivated on its own.

## Troubleshooting setup problems

| What you see | Likely cause | What to do |
| --- | --- | --- |
| WordPress says `The redirect_uri does not match the client_id and is not published by the client` | The plugin is inactive, the `clientId` in your config points to a different site, or the redirect URI is not a loopback address on `127.0.0.1` or `localhost` with the path `/callback` or `/oauth/callback`. | Activate accuweaver-wp-mcp. Check that `oauth.clientId` is the client document address of the same site as `url`, and that `oauth.redirectUri` is `http://127.0.0.1:<port>/callback` with a port from 1024 to 65535. |
| The client document address returns 404 | The plugin is inactive or permalinks are set to Plain. | Activate the plugin. Choose any permalink structure except Plain in Settings > Permalinks and save. Test `https://example.com/?rest_route=/accuweaver-mcp/v1/client` to see if the route exists. |
| Kiro cannot start the sign-in or the browser says the connection to `127.0.0.1` was refused | Another program or another pending sign-in holds the port, or the sign-in already timed out. | Use a different port per site in `oauth.redirectUri`. Finish or cancel the other pending sign-in, then click Authenticate again. |
| Two sign-in tabs open | Kiro sends the sign-in request twice ([Kiro issue 12945](https://github.com/kirodotdev/Kiro/issues/12945)). | Complete the newest tab. |
| The endpoint answers 405 to a browser visit | GET and DELETE are not supported on the endpoint; it has no event stream. | Nothing to do. An unauthenticated POST must answer 401 with a `WWW-Authenticate: Bearer resource_metadata=..., scope="read create update delete"` header. |
| Nothing opens, or a security plugin (such as Wordfence) or a CDN shows a block page | The firewall or CDN blocks `/wp-json/` or the login page for some requests. | Allow `/wp-json/accuweaver-mcp/v1/` and the IndieAuth endpoints (`/wp-json/indieauth/1.0/`) in the firewall, or add an exception for your own IP address. Do not turn the firewall off. |
| The plugin shows a notice that it could not load IndieAuth | The bundled copy is missing or unreadable and no IndieAuth plugin is active. | Reinstall the accuweaver-wp-mcp zip (step 3). |
| Kiro connects but lists no tools | WordPress is older than 6.9, so the Abilities API is missing. | Update WordPress. An admin notice says so. |

For problems after the first login, see the [user manual](user-manual.md#troubleshooting-login-problems).

## Optional: the Kiro power with its logo
The Kiro power `accuweaver-wp-sites` manages several site entries. Add the AccuWeaver registry (once). Kiro reads registries only from local files, so download the registry file once (re-run the same command to update it):
```bash
mkdir -p ~/.kiro/powers/registries && curl -fsSL https://raw.githubusercontent.com/roboweaver/accuweaver-wp-mcp/main/powers-registry.json -o ~/.kiro/powers/registries/accuweaver.json
```
Then restart Kiro or refresh the Powers panel; search for `accuweaver` and install the power from the AccuWeaver registry, and it shows its icon.
If you installed this power earlier by URL or from a folder (Add Custom Power), uninstall it first and then install it from the registry: a power installed that way stays linked to its old entry and shows no logo.
