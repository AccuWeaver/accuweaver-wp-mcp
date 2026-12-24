# Setup guide

This guide takes you from a plain WordPress site to an MCP client that can work with it. It has three parts: two WordPress plugins and one server that runs on your computer. Follow the steps in order. Each step says what you should see and how to check it.

When setup is done, read the [user manual](user-manual.md) to sign in and stay signed in.

## What you are setting up

| Piece | Where it runs | What it does |
| --- | --- | --- |
| IndieAuth (bundled in the plugin below) | Your WordPress site | Runs the login and approval page and issues the tokens. |
| accuweaver-mcp-auth plugin (this repository) | Your WordPress site | Tells IndieAuth which MCP server is allowed to ask for a login, and sets a 4 hour default token lifetime. |
| [wordpress-mcp-server](https://github.com/roboweaver/wordpress-mcp-server) | Your computer, started by your MCP client | Lets the MCP client work with the site. Stores the login tokens in the macOS Keychain. |

You never type a WordPress password into the MCP client. WordPress asks you to sign in and approve in your browser.

## Step 1. Check the requirements

You need all of these:

- WordPress 6.5 or later, with PHP 7.4 or later. To use the remote MCP endpoint and its 17 tools you need WordPress 6.9 or later; on older versions sign-in works but no tools are offered.
- A site that uses HTTPS. The MCP server refuses plain `http:` sites unless you turn on a local-development override.
- A WordPress administrator account, to install plugins.
- Permalinks set to anything except **Plain** (Settings > Permalinks). The plugin's address starts with `/wp-json/`, which needs pretty permalinks.
- Node.js 20 or later on the computer where your MCP client runs.
- macOS on that computer. The server stores tokens in the macOS Keychain, and the automatic browser login only works on macOS.

Check Node on your computer:

```bash
node --version
```

You should see `v20.` or higher.

## Step 2. IndieAuth (nothing to install)

The AccuWeaver MCP plugin bundles the AccuWeaver build of IndieAuth (MIT licensed), so there is no separate plugin to install. If you already run a standalone IndieAuth plugin, it stays in use and the bundled copy is not loaded; Settings > MCP Setup shows which copy is in use.

Go on to step 3. Read the [notes on the bundled IndieAuth](../README.md#bundled-indieauth) if you want to know how it interacts with a standalone IndieAuth plugin.

## Step 3. Install accuweaver-mcp-auth

1. Download [accuweaver-mcp-auth.zip](https://github.com/roboweaver/accuweaver-mcp-auth/releases/latest/download/accuweaver-mcp-auth.zip). This link always points to the latest release. The [releases page](https://github.com/roboweaver/accuweaver-mcp-auth/releases/latest) also has versioned zips named `accuweaver-mcp-auth-X.Y.Z.zip`.
2. In wp-admin, go to **Plugins > Add New Plugin > Upload Plugin**.
3. Choose the zip and select **Install Now**.
4. Select **Activate Plugin**.

**Check:** Plugins shows AccuWeaver MCP Auth as active. IndieAuth comes with it.

### Check the client document

The plugin publishes a small JSON file that tells IndieAuth which redirect address the MCP server uses. Open this address in a browser, with your own site name:

```text
https://example.com/wp-json/accuweaver-mcp/v1/client
```

Or in a terminal:

```bash
curl -s https://example.com/wp-json/accuweaver-mcp/v1/client
```

**Check:** You see JSON that contains `client_id`, `client_name`, `client_uri` and a `redirect_uris` list with `http://127.0.0.1:53682/callback`. If you see a 404 or an HTML page, go to [Troubleshooting](#troubleshooting-setup-problems).

## Step 4. Read the MCP Setup page

1. In wp-admin, go to **Settings > MCP Setup**. Only administrators see it.
2. Read the **Status** table.

**Check:** You should see these values.

| Row | What it should show |
| --- | --- |
| IndieAuth source | `Bundled with this plugin (5.1.0.3-accuweaver)` (or the installed plugin, if you run one) |
| Client document URL (client_id) | `https://example.com/wp-json/accuweaver-mcp/v1/client`, with your site name |
| Redirect URI | `http://127.0.0.1:53682/callback` |
| Token lifetime | `4 hours (14400 s)` with the source, such as "default of this plugin" |

The page is read-only and makes no requests to other servers. It also shows a ready-to-paste MCP config snippet (next step) and the pinned download links.

## Step 5. Add the server to your MCP client

The MCP client starts the server for you with `npx`. Nothing is installed by hand.

1. Find the full path of `npx`. GUI apps such as Kiro often do not see the PATH of your terminal, so the full path is safer:

   ```bash
   which npx
   ```

   Typical results are `/opt/homebrew/bin/npx` and `/usr/local/bin/npx`.

2. Copy the snippet from **Settings > MCP Setup** (the **Copy** button), or use this one with your own site name. It already has the pinned server release (2.0.1):

   ```json
   {
     "mcpServers": {
       "wordpress": {
         "command": "npx",
         "args": [
           "-y",
           "https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz"
         ],
         "env": {
           "WP_SITE_URL": "https://example.com",
           "WP_OAUTH_CLIENT_ID": "https://example.com/wp-json/accuweaver-mcp/v1/client"
         }
       }
     }
   }
   ```

3. Replace `"command": "npx"` with the full path from `which npx` if your client cannot find `npx`. For example: `"command": "/opt/homebrew/bin/npx"`.
4. Add the snippet to the MCP config of your client:
   - **Kiro:** `~/.kiro/settings/mcp.json` applies to all workspaces. `.kiro/settings/mcp.json` inside a workspace applies to that workspace only. If the file already has an `mcpServers` object, add the `wordpress` entry inside it. Do not paste a second `mcpServers` object.
   - **Other MCP clients** (for example Copilot or Claude Desktop): the snippet uses the common `mcpServers` format with `command`, `args` and `env`. Check your client's documentation for where its config file lives and whether it uses the same format. This guide does not list those locations, because they differ by client and version.
5. Do not put a password or token in the config. There is none to add. The `env` section holds only the site address and the client document address.

Always use the full release URL in `args`. The name `wordpress-mcp-server` on the npm registry belongs to an unrelated package, so never run `npx wordpress-mcp-server` or `npm i wordpress-mcp-server`.

Do not add `WP_OAUTH_REDIRECT_PORT` unless you changed the port. If you change the port with the `accuweaver_mcp_redirect_port` filter (see the [README](../README.md#contract-with-wordpress-mcp-server)), set the same `WP_OAUTH_REDIRECT_PORT` in `env`. The MCP Setup snippet then includes it for you.

## Step 6. First start and first login

1. Save the config. Restart your MCP client, or reconnect the `wordpress` server from its MCP settings. The first start downloads the server, so it takes longer than later starts.
2. The server starts. Because you have no stored login, it opens the WordPress approval page in your browser by itself.
3. If WordPress asks you to sign in, sign in. Use a least-privilege account such as an Editor (see [the user manual](user-manual.md#which-wordpress-user-the-mcp-uses)).
4. On the approval page, check that the note says "Returns to the MCP server on this computer (127.0.0.1)." and that the line "You will be redirected to ... after approving this application." shows `http://127.0.0.1:53682/callback`. Then select **Approve**.
5. The browser shows a page that says: "You can close this tab and return to the terminal." That is the normal message, even when you started the login from an MCP client. Close the tab, go back to your MCP client and repeat your request.

**Check:** A tool call such as listing posts returns results, with no login message. If a message about login appears, see the [user manual](user-manual.md#messages-you-may-see).

You can also check the stored login on a Mac: Keychain Access shows an item with the service `wordpress-mcp-oauth` and your site address as the account. Do not copy or share its contents.

## Optional: the remote MCP endpoint
Once the plugin is active on WordPress 6.9 or later, the site is also a remote MCP server at `https://your-site.example/wp-json/accuweaver-mcp/v1/mcp`. Add that URL as a remote server in your MCP client. For Kiro, give every site its own loopback port in `oauth.redirectUri`, because Kiro listens on that port while you sign in. Recommended ports:

| Kiro server name | Site | Port |
|---|---|---|
| `accuweaver-prod` | production site | 53682 |
| `accuweaver-dev` | dev site | 53683 |
| `wordpress-local` | `http://localhost:8090` | 53684 |
| `wordpress-scratch` | `http://localhost:8089` | 53685 |

Example entry (change the name, URL and port per site; add `"users"` to `oauthScopes` for the user tools):

```json
"accuweaver-dev": {
  "url": "https://dev.example.com/wp-json/accuweaver-mcp/v1/mcp",
  "oauth": {
    "redirectUri": "http://127.0.0.1:53683/oauth/callback",
    "oauthScopes": ["read", "create", "update", "delete"]
  }
}
```

The plugin accepts any loopback port from 1024 to 65535 with the path `/callback` or `/oauth/callback`; a redirect that is not on 127.0.0.1 or localhost is refused with 400. GET and DELETE on the endpoint answer 405, which is expected: the endpoint has no event stream. The client opens the browser to sign in. The tools are listed in the user manual. Check with an unauthenticated request: it must answer 401 with a `WWW-Authenticate: Bearer resource_metadata=...` header. The tools use the prefix `accuweaver-`. The vendored mcp-adapter (GPL-2.0-or-later) ships inside the plugin; nothing else needs installing.

## Several sites

Add one entry per site, with a different name for each, for example `wordpress-blog` and `wordpress-shop`. Each entry has its own `WP_SITE_URL` and `WP_OAUTH_CLIENT_ID`. Install both plugins on each site. Each site gets its own login and its own Keychain item.

The local MCP server (npx) of all sites uses the same local port, 53682, for the login callback. Only one login runs at a time, so approve one site before you start another. Kiro remote entries are different: give each its own port (see the remote endpoint section above). If a second login starts while the first is open, the server says another login is in progress. Authenticate one MCP server at a time: finish or cancel a pending sign-in before you click Authenticate or Reauthenticate for another server, because pending sign-ins can hold the same port (53682). If Kiro opens two sign-in tabs for one click, that is Kiro sending the request twice; use the tab you need and close the other. A page that says "Sign-in expired" means a tab was left over from an earlier sign-in; close it and click Authenticate once more.

## Updating

| Piece | How to update |
| --- | --- |
| IndieAuth | Bundled: it updates with accuweaver-mcp-auth. A standalone IndieAuth plugin updates from the Plugins page as usual. |
| accuweaver-mcp-auth | Download the new zip, go to **Plugins > Add New Plugin > Upload Plugin**, and choose **Replace current with uploaded**. |
| MCP server | The release URL is the version. Change both the tag (`v2.0.1`) and the file name (`2.0.1`) in `args` to the new version, then restart the server in your MCP client. Settings > MCP Setup shows the URL of the pinned release for the plugin version you installed. |

If you copy the plugin files to a server by other means than the upload installer (`rsync -a`, `tar`, `docker cp`), the server may keep running the old code because the release zip stores fixed file times. Touch the files or reset opcache in that case.

## Uninstalling

1. Sign out first so the tokens are revoked. In a terminal, run the logout command with the same site settings as your config:

   ```bash
   WP_SITE_URL=https://example.com \
   WP_OAUTH_CLIENT_ID=https://example.com/wp-json/accuweaver-mcp/v1/client \
     npx -y https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz logout
   ```

   It prints `Logged out of https://example.com: tokens revoked at the server and removed locally.`
2. Remove the `wordpress` entry from your MCP config.
3. In wp-admin, deactivate and delete **AccuWeaver MCP Auth**. The bundled IndieAuth goes with it. A standalone IndieAuth plugin, if you installed one, stays and can be deactivated on its own.
4. Optional: delete the server log folder `~/.wordpress-mcp` on your computer.

Because the server runs with `npx`, there is no separate server install to remove.

## Troubleshooting setup problems

| What you see | Likely cause | What to do |
| --- | --- | --- |
| WordPress says `The redirect_uri does not match the client_id and is not published by the client` | The plugin is inactive, or the request reached a different server than the one with the plugin (for example a staging copy, or a different site address). | Activate accuweaver-mcp-auth. Check that `WP_SITE_URL` and `WP_OAUTH_CLIENT_ID` use the same site, and open the client document address (step 3) to see the redirect URI it lists. |
| The client document address returns 404 | The plugin is inactive or permalinks are set to Plain. | Activate the plugin. Choose any permalink structure except Plain in Settings > Permalinks and save. Test `https://example.com/?rest_route=/accuweaver-mcp/v1/client` to see if the route exists. |
| The server says the client document does not list the redirect URI for `WP_OAUTH_REDIRECT_PORT` | The port in your MCP config differs from the port the plugin publishes. | Set `WP_OAUTH_REDIRECT_PORT` to the port shown in Settings > MCP Setup, or remove it to use 53682. |
| The server says `Port 53682 is busy: another login may be in progress or the port is in use.` | Another login is waiting, or another program uses the port. | Finish or wait out the other login (it times out after 5 minutes). If another program owns the port, change the port in both places (see step 5). |
| The MCP client shows that the server did not start, or `npx: command not found` | A GUI app does not see your shell PATH. | Use the full path from `which npx` as `command`. Check that `node --version` shows 20 or higher. |
| Nothing opens, or a security plugin (such as Wordfence) or a CDN shows a block page | The firewall or CDN blocks `/wp-json/` or the login page for some requests. | Allow `/wp-json/accuweaver-mcp/v1/client` and the IndieAuth endpoints (`/wp-json/indieauth/1.0/`) in the firewall, or add an exception for your own IP address. Do not turn the firewall off. |
| The plugin shows a notice that it could not load IndieAuth | The bundled copy is missing or unreadable and no IndieAuth plugin is active. | Reinstall the accuweaver-mcp-auth zip (step 3). |
| You expected to create an application password | This setup does not use application passwords. | Nothing to do. WordPress owns the login. The server only supports application passwords as a separate legacy option that this guide does not use. |

For problems after the first login, see the [user manual](user-manual.md#troubleshooting-login-problems).
