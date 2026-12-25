# User manual: logging in and staying logged in

This manual is for people who have finished the [setup guide](setup-guide.md). It explains how to sign in, what to expect afterwards, and what to do when the login stops working.

The plugin is a remote MCP server. Your MCP client, for example Kiro, connects to `/wp-json/accuweaver-mcp/v1/mcp` on your site and signs in with OAuth. There is no local server, no command to run and no environment variable to set.

## How login works

- **WordPress owns the login.** You sign in on your own WordPress site, in your browser. You never type a WordPress password into the MCP client or into a config file.
- **You approve the MCP client once.** WordPress shows an approval page. When you select **Approve**, WordPress gives the MCP client a token. The token is a long random string that lets the client act as you for a limited time.
- **The MCP client keeps the token.** It is not in the MCP config. Where the client stores it depends on the client.
- **The token expires.** The default lifetime is 4 hours, and 8 hours is recommended on real sites (see [Day-to-day use](#day-to-day-use)). While you keep working, the client renews the token when WordPress answers 401. If you stop for longer than the refresh token idle limit, you approve again.
- **Nothing is typed into the MCP client.** The only action you take is to approve in the browser.

## Sign in the first time

1. In Kiro, open the MCP settings, connect the site's server and select **Authenticate**. Authenticate one server at a time.
2. Kiro opens the WordPress sign-in in your browser. If WordPress asks you to sign in, sign in with the account you want the MCP to act as (see [Which WordPress user the MCP uses](#which-wordpress-user-the-mcp-uses)). By default the plugin asks for a fresh WordPress sign-in on every MCP authorization, even if the browser is already signed in. An administrator can turn that off in Settings > MCP Setup.
3. Read the approval page (next section) and select **Approve**.
4. Go back to Kiro. The server shows as connected, and you can use its tools.

If Kiro opens two sign-in tabs for one click, complete the newest tab; it works. Kiro sends the sign-in request twice ([Kiro issue 12945](https://github.com/kirodotdev/Kiro/issues/12945)). A page that says "Sign-in expired" belongs to an older tab. Close it and, if the server is not connected, click Authenticate once more.

## The approval page

The approval page is WordPress's IndieAuth consent page. It shows:

- The name of the app that asks for access: **AccuWeaver MCP for WordPress**.
- The WordPress user whose credentials the app will use. This is the account you are signed in as.
- The address you will be redirected to after approval: `http://127.0.0.1:<port>/callback`, with the port from your `oauth.redirectUri`. This address is on your own computer. If it shows a different host, do not approve. When the address equals the one in the client document (`http://127.0.0.1:53682/callback` by default), the page also says "Returns to the MCP server on this computer (127.0.0.1)." For any other port, IndieAuth shows its own warning that the redirect URL does not match the domain of the client ID. For a loopback address that you configured, that warning is expected.
- The permissions to grant: the scopes your client asked for (`oauthScopes`). Leave the defaults unless you know why you want fewer.
- How long the client has access, for example "The client will have access for 4 hours." IndieAuth text can differ by version.
- **Cancel** and **Approve** buttons.

If you cancel, no login is stored.

> The approval page comes from IndieAuth, which is bundled in the AccuWeaver MCP for WordPress (MIT licensed). If a standalone IndieAuth plugin is active, that copy is used instead and its layout and wording can differ. The bundled AccuWeaver build also shows your user name.

## Day-to-day use

- **While you work.** The client renews the token after a 401. You see nothing.
- **Token lifetime.** The plugin sets a default of 4 hours (14400 s) for a site that has never saved a lifetime. On real sites an administrator should set 8 hours: `wp option update indieauth_expires_in 28800`, or **Settings > IndieAuth**. Settings > MCP Setup shows the lifetime in use and where it comes from. Values are limited to 5 minutes through 14 days. The setting applies to every IndieAuth client on the site, not only MCP clients. See the [README](../README.md#token-lifetime) for the filters.
- **When you will sign in again.**
  - After you were idle for longer than the **refresh token idle limit**: 30 days by default, set by an administrator from 1 to 90 days in Settings > MCP Setup. Each renewal restarts the limit, so it counts idle time, not total session length. The limit applies with the bundled IndieAuth or a standalone AccuWeaver build 5.1.0.2 or later. With stock IndieAuth 5.1.0 or an older AccuWeaver build as a standalone plugin, the renewal code lasts only the token lifetime plus 5 minutes, and Settings > MCP Setup shows the setting disabled. If a standalone IndieAuth plugin is active, it is used instead of the bundled copy whatever its version; Settings > MCP Setup tells you which copy is in use.
  - After you log out of WordPress in the browser. This revokes the MCP tokens of that user.
  - After an administrator revokes the token or removes the plugin.
  - When WordPress rejects the stored token for another reason.
- **When it happens.** The client shows the server as needing authentication. Select **Authenticate** (or **Reauthenticate**), approve the page and retry.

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
In the Copilot app, a connected server shows a green check under Customize > Installed > MCP Servers. After a full quit and reopen, it stays connected without a new sign-in.
Microsoft 365 Copilot and Copilot on github.com (cloud agent, code review) are not supported: they do not support OAuth remote servers. The optional plugin `powers/accuweaver-wp-sites` has a `manage-sites-copilot` skill that adds, lists, enables, disables and removes site entries through `copilot mcp` commands that you approve. To install it, use `/plugin install` in the Copilot CLI or Chat: Install Plugin from Source in VS Code with `https://github.com/roboweaver/accuweaver-wp-mcp` (installing this plugin from a repository subfolder is not tested; if it fails, copy `powers/accuweaver-wp-sites` to a folder and install from that). Without it, the command and entry above work.

## Sign out

Log out of WordPress in the browser. The plugin then deletes the user's access tokens, refresh tokens and unused authorization codes issued to MCP clients. Tokens of other IndieAuth apps, such as Micropub apps, stay valid. The next MCP request needs a new approval.

Removing the entry from your MCP config does not revoke the token on the site. Log out of WordPress to revoke it.

## Which WordPress user the MCP uses

The MCP acts as the WordPress user who approves the login. WordPress limits what the token can do to what that user's role allows. The approval page shows the user name.

Use an account with the lowest role that covers your work:

- **Editor** is enough to work with posts, comments and categories.
- Use an administrator only for tasks that need it, such as user management.

Create a separate Editor account for the MCP, sign in to WordPress as that user in the browser before you approve, and your administrator account stays out of reach of the assistant. If your browser is signed in as an administrator and the forced fresh sign-in is turned off, WordPress shows the approval page for that administrator.

## The tools

The tool names start with `accuweaver-`:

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

- These are the tools of wordpress-mcp-server, ported into the plugin, without its stats tools and its login and logout tools. The client signs in through OAuth, so no login tool is needed.
- After an update, reconnect the client once. The endpoint keeps a session per connection (at most 32 per user, one day idle); clients handle this for you.
- GET and DELETE on the endpoint answer 405. That is normal; the endpoint has no event stream.
- A tool that needs a scope your token lacks fails with HTTP 403 `insufficient_scope`. A missing WordPress capability also gives 403.
- Deleting users, deleting categories and permanently deleting posts (`force`) is off until the site owner enables it with the filter `accuweaver_mcp_allow_destructive`. Moving a post to the Trash always works with the delete scope.
- On WordPress older than 6.9 no tools are offered and an admin notice explains why.

## The users scope

By default the MCP client cannot create, change, promote or delete users, even for an administrator. This prevents a manipulated assistant from creating an administrator. The tools `create-user`, `update-user` and `delete-user` fail with HTTP 403 `insufficient_scope`.

To turn it on:

1. Add `"users"` to `oauthScopes` in the entry of your MCP config. In Kiro:

   ```json
   "oauthScopes": ["read", "create", "update", "delete", "users"]
   ```

2. Sign in again (select **Reauthenticate**). The new approval page asks for the extra scope.

The user's role still applies. `delete-user` also needs the filter `accuweaver_mcp_allow_destructive` to return true. Leave the `users` scope off unless you need it.

## Troubleshooting login problems

| What you see | Likely cause | What to do |
| --- | --- | --- |
| Authenticate does nothing and no page opens | Another pending sign-in holds the port from your `oauth.redirectUri`, or the sign-in timed out. | Finish or cancel the other sign-in, then click Authenticate again. Use a different port for every site. |
| Two sign-in tabs open | Kiro sends the request twice ([Kiro issue 12945](https://github.com/kirodotdev/Kiro/issues/12945)). | Complete the newest tab. |
| A "Sign-in expired" page | The tab is left over from an earlier sign-in. | Close it. Click Authenticate once more if the server is not connected. |
| Page opens but WordPress says `The redirect_uri does not match the client_id and is not published by the client` | The plugin is inactive, the `clientId` points to a different site than `url`, or the redirect is not `127.0.0.1` or `localhost` with the path `/callback` or `/oauth/callback`. | Check the client document address in the [setup guide](setup-guide.md#check-the-client-document) and your `oauth` entry. |
| The browser shows a connection error at `127.0.0.1` after you approve | Nothing listened on that port, for example because the sign-in had already ended. | Click Authenticate again and approve at once. |
| IndieAuth warns that the redirect URL does not match the domain of the client ID | The redirect port is not the one in the client document. | Expected for a loopback address you configured. Check that the address is `127.0.0.1` and your own port. |
| You are asked to sign in again every few minutes | The token lifetime is very short. | Check Settings > MCP Setup for the token lifetime. An administrator can raise it in Settings > IndieAuth. |
| You are signed in but get `permission denied` or HTTP 403 | The role or scope does not allow the action. | See [Which WordPress user the MCP uses](#which-wordpress-user-the-mcp-uses) and [The users scope](#the-users-scope). |

For setup problems (plugin, client document), see the [setup guide](setup-guide.md#troubleshooting-setup-problems).

## FAQ

**Do I need to enter a password in the MCP client?**
No. You sign in on the WordPress page in your browser.

**Is my WordPress password stored anywhere?**
No. The MCP client never sees it. It stores only the token that WordPress issues.

**Do I need Node, npx or environment variables?**
No. The plugin is the MCP server. That was only needed for the earlier stdio server, [wordpress-mcp-server](https://github.com/roboweaver/wordpress-mcp-server), which this plugin replaces.

**Can I use more than one site?**
Yes. Add one entry per site to your MCP config, each with its own port in `oauth.redirectUri`. Each site has its own login. See the [setup guide](setup-guide.md#several-sites).

**Why does it ask me to sign in again after a break?**
The token lifetime and the refresh token idle limit decide how long a login lasts. The default token lifetime is 4 hours, and 8 hours is recommended on real sites.

**Can I make the login last longer?**
Yes. An administrator can raise the lifetime in Settings > IndieAuth. A longer lifetime is a longer window for a stolen token to work. It also applies to every IndieAuth app on the site.

**Does logging out of WordPress sign out the MCP?**
Yes. The plugin revokes the MCP tokens of that user. The next request needs a new approval.
