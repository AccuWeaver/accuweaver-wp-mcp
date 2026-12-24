# User manual: logging in and staying logged in

This manual is for people who have finished the [setup guide](setup-guide.md). It explains how to sign in, what the messages mean, and what to do when the login stops working.

## How login works

- **WordPress owns the login.** You sign in on your own WordPress site, in your browser. You never type a WordPress password into the MCP client or into a config file.
- **You approve the MCP server once.** WordPress shows an approval page. When you select **Approve**, WordPress gives the MCP server a token. The token is a long random string that lets the server act as you for a limited time.
- **The token stays on your Mac.** The MCP server stores it in the macOS Keychain. It is not in the MCP config, not in the chat and not in the log.
- **The token expires.** The default lifetime is 4 hours. While you keep working, the server renews the token silently. If you stop for longer than the lifetime, you approve again.
- **Nothing is typed into the MCP client.** The only action you take is to approve in the browser.

## Sign in the first time

1. Start or reconnect the `wordpress` server in your MCP client (**Reconnect** in its MCP settings). The server sees that there is no stored login and opens the WordPress approval page in your default browser. This works on macOS only.
2. If WordPress asks you to sign in, sign in with the account you want the MCP to act as (see [Which WordPress user the MCP uses](#which-wordpress-user-the-mcp-uses)).
3. Read the approval page (next section) and select **Approve**.
4. The browser shows "You can close this tab and return to the terminal." Close the tab. This is the normal text, even when you did not use a terminal.
5. Go back to your MCP client and retry the request that needed the login.

You do not need to restart the server after you approve. The next request works.

If no browser page opens, see [Messages you may see](#messages-you-may-see) and [Sign in from a terminal](#sign-in-from-a-terminal).

## The approval page

The approval page is WordPress's IndieAuth consent page. It shows:

- The name of the app that asks for access: **AccuWeaver WordPress MCP**.
- The WordPress user whose credentials the app will use. This is the account you are signed in as.
- A note that says "Returns to the MCP server on this computer (127.0.0.1)." and, below the form, the address you will be redirected to after approval: `http://127.0.0.1:53682/callback`. This address is on your own computer. If it shows a different host, do not approve.
- The permissions to grant (create, read, update, delete, media). Leave the defaults unless you know why you want fewer.
- How long the client has access, for example "The client will have access for 1 hour." The default is 4 hours. IndieAuth text can differ by version.
- **Cancel** and **Approve** buttons.

If you cancel, the server stores no login, and the next request starts a new login.

> The approval page comes from IndieAuth, which is bundled in the AccuWeaver WordPress MCP (MIT licensed). If a standalone IndieAuth plugin is active, that copy is used instead and its layout and wording can differ. The bundled AccuWeaver build also shows your user name.

## Day-to-day use

- **While you work.** The server renews the token before it fails. You see nothing.
- **Token lifetime.** The default is 4 hours. Settings > MCP Setup shows the lifetime in use and where it comes from. An administrator changes it in **Settings > IndieAuth**, or with `wp option update indieauth_expires_in <seconds>`. Values are limited to 5 minutes through 14 days. The plugin's default applies to every IndieAuth client on the site, not only the MCP server. See the [README](../README.md#token-lifetime) for the filters.
- **When you will sign in again.**
  - After you were idle for longer than the **refresh token idle limit**: 30 days by default, set by an administrator from 1 to 90 days in Settings > MCP Setup. Each silent renewal restarts the limit, so it counts idle time, not total session length. The limit applies with the bundled IndieAuth or a standalone AccuWeaver build 5.1.0.2 or later. With stock IndieAuth 5.1.0 or an older AccuWeaver build as a standalone plugin, the renewal code lasts only the token lifetime plus 5 minutes (4 hours 5 minutes at the default), and Settings > MCP Setup shows the setting disabled. If a standalone IndieAuth plugin is active, it is used instead of the bundled copy whatever its version; Settings > MCP Setup tells you which copy is in use.
  - After you log out of WordPress in the browser. This revokes the MCP tokens of that user.
  - After you run the `logout` command.
  - After an administrator revokes the token or removes the plugin.
  - When WordPress rejects the stored token for another reason.
- **When it happens.** The next request, or the next Reconnect, opens the approval page again. Approve it and retry.
- **Opening more than one login.** The server starts at most one login per site every 2 minutes. Retrying inside that window opens nothing new. Approve the page that is already open.

## Messages you may see

These are the texts the server returns. Your MCP client or the AI assistant shows them to you. Placeholders: `<command>` is the sign-in command in the form `npx -y https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz login` (see [Sign in from a terminal](#sign-in-from-a-terminal)), and `<log>` is the log file path.

| Message | Meaning | What to do |
| --- | --- | --- |
| `A WordPress login page was opened in your browser. Approve it, then retry this request.` | The login page opened. | Approve it in the browser, then retry. |
| `A WordPress login is being started. If a login page opens in your browser, approve it, then retry this request shortly.` | The server is starting a login. It takes a few seconds. | Wait, approve the page that opens, then retry. |
| `Another WordPress login is already in progress (started by another session). Approve it, then retry this request.` | Another login holds the local port (another MCP session, another site, or a terminal login). | Find the open approval tab, approve it, then retry. If you cannot find it, wait up to 5 minutes. The waiting login times out. |
| `A WordPress login request is waiting for the user to confirm it, so no login page has been opened yet. ...` | The client is showing you the confirmation question (see [The login tool](#the-login-tool)). | Answer the question. If you accept, the login page opens. |
| `A WordPress login was started a moment ago. Approve it and retry this request, or run: <command>` | The cooldown is active (see [Day-to-day use](#day-to-day-use)). | Approve the open page, or run the command in a terminal. |
| `A WordPress login is waiting, but no browser could be opened from this session. Run in a terminal: <command>` | No browser could be started, for example in an SSH session. | Run the command in a terminal on your Mac. |
| `You are logged in to WordPress now. Retry this request.` | You approved while the server was checking. | Retry the request. |
| `Already logged in to WordPress, so no login page was opened. Set force to true only if the user wants to log in again.` | A login exists, so the `login` tool opened nothing. | Nothing. Say that you want to log in again only if you do. |
| `Not logged in to WordPress, or the login expired. Run: <command>` | No usable token, and no automatic login is possible. | Run the command, or Reconnect. |
| `The user logged out of this WordPress site with the logout command, so the server will not open a login page by itself. Do not call the login tool to undo that. Ask the user whether they want to sign in again; they can run: <command>` | You ran `logout`, so automatic login is paused. | To sign in again, run `<command>`, or ask the assistant to log in and answer yes to the confirmation. |
| `The user turned automatic WordPress login off (WP_OAUTH_AUTO_LOGIN=false), so no login page was opened. Do not call the login tool to work around that. Ask the user whether they want to sign in; they can run: <command>` | The config has `WP_OAUTH_AUTO_LOGIN=false`. | Run `<command>`, or remove that setting. |
| `Automatic WordPress login only works on macOS, so no login page was opened. Run in a terminal: <command>` | The computer is not a Mac. | Use the terminal command. |
| `The user did not confirm the WordPress login, so no login page was opened. Stop calling the login tool until the user asks you to log in.` | You declined or cancelled the confirmation, or did not answer in 60 seconds. | Nothing opens. Ask the assistant to log in again, or run `<command>`. |
| `The WordPress login was not started and the user was not asked again, because a confirmation was shown a moment ago. Stop calling the login tool until the user asks you to log in.` | A question was shown less than 1 minute ago. | Wait a minute and ask again, or run `<command>`. |
| `The WordPress login was not started: this action needs the user's confirmation and the MCP client cannot ask for it. Do not retry. Tell the user to sign in themselves by running: <command>` | Your MCP client cannot show the confirmation question, so the server refuses to start the login. | Run `<command>` in a terminal. |
| `The WordPress login could not be started (see <log>). Try the login tool again, or run: <command>` | The login did not start. For example, the client document check failed or the site could not be reached. | Read the last lines of the log, fix the cause, then try again. See [Troubleshooting](#troubleshooting-login-problems). |
| `The WordPress login could not be started. See <log>.` | The login tool failed before it could start (an unexpected error). The log has the reason. | Read the last lines of the log, fix the cause, then try again. See [Troubleshooting](#troubleshooting-login-problems). |
| `Login is not needed: this server uses an application password (WP_AUTH_METHOD=app-password).` | The server uses the legacy application password mode. | Nothing. This manual does not cover that mode. |
| `... permission denied (...)` or `... not authorized (...)`, followed by `The logged-in WordPress user or the granted OAuth scope does not allow this action.` | You are signed in, but WordPress does not allow this action for this user or scope. | See [Which WordPress user the MCP uses](#which-wordpress-user-the-mcp-uses) and [The users scope](#the-users-scope). |

When `<command>` appears in a message, the server fills it in with the form that matches how it was started. With npx, the command is the full release URL form shown below.

## The login tool

The server offers a tool named `login`. Your AI assistant can call it. The assistant is told to call it only when you ask to log in, or when another tool says that login is required.

- The tool opens the approval page and returns at once. It does not wait for you. After you approve, the assistant retries the request.
- It never returns the login address to the assistant.
- If you are already logged in, it says so and opens nothing. The optional `force` argument logs in again. The server asks you first.
- The tool ignores the 2 minute cooldown, but not a 10 second minimum gap between launches.

### The confirmation question

When a login would override your earlier choice, the MCP client shows a question and nothing opens until you accept. It waits 60 seconds. There are two questions:

- `A tool asked to open the WordPress login page, although you logged out or turned automatic login off. Open it?` Shown after you ran `logout`, or when automatic login is off.
- `A tool asked to open the WordPress login page again although you are already logged in. Open it?` Shown when the assistant uses `force`.

Accept to open the login page. Decline or cancel to keep things as they are.

If your MCP client cannot show such a question (Kiro can), the server fails closed and tells you to run the terminal command. The setting `WP_MCP_LOGIN_NO_CONFIRM=true` removes the question. It is off by default. Do not use it unless your client cannot ask, because a manipulated assistant could then open an approval tab on your Mac after you logged out. It still cannot approve it or get a token.

## Sign in from a terminal

Use the terminal when no browser opens from the MCP client, after a logout, or when you want to sign in without the assistant. Run this with the same site settings as your MCP config, and with the full release URL:

```bash
WP_SITE_URL=https://example.com \
WP_OAUTH_CLIENT_ID=https://example.com/wp-json/accuweaver-mcp/v1/client \
  npx -y https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz login
```

What happens:

1. The command prints `Open this URL to log in to WordPress:` and the address, then opens your browser.
2. Sign in and approve.
3. The command stores the token and prints `Logged in to https://example.com`. It exits with code 0.

To print the address without opening a browser (for example when you copy it to another browser on the same Mac), add `--no-browser` at the end:

```bash
WP_SITE_URL=https://example.com \
WP_OAUTH_CLIENT_ID=https://example.com/wp-json/accuweaver-mcp/v1/client \
  npx -y https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz login --no-browser
```

The browser must run on the same computer, because WordPress sends the answer to `http://127.0.0.1:53682/callback` on that computer. The command waits up to 5 minutes. A terminal login ignores the cooldown, and it also removes the logout pause. Use the full path of npx if `npx` is not found. If you set `WP_OAUTH_REDIRECT_PORT` in your MCP config, set it here too.

The command prints the approval address to your terminal. Do not paste that address into chats or tickets.

## Sign out

Run the same command with `logout` at the end:

```bash
WP_SITE_URL=https://example.com \
WP_OAUTH_CLIENT_ID=https://example.com/wp-json/accuweaver-mcp/v1/client \
  npx -y https://github.com/roboweaver/wordpress-mcp-server/releases/download/v2.0.1/wordpress-mcp-server-2.0.1.tgz logout
```

- The command tells WordPress to revoke the refresh token and the access token, then removes the Keychain entry.
- Success prints `Logged out of https://example.com: tokens revoked at the server and removed locally.`
- If the server could not revoke the tokens, it prints `Logged out of https://example.com: tokens were removed locally only, because <reason>.` and exits with code 1. Ask a WordPress administrator to revoke the tokens, or log out of WordPress in the browser.
- If nothing was stored, it prints `No stored login for https://example.com; nothing to revoke.`
- After `logout`, the server does not open a login page by itself. Sign in again with the `login` command, or ask the assistant to log in and accept the question.

Logging out of WordPress in the browser also revokes the MCP tokens of that user. Tokens of other IndieAuth apps, such as Micropub apps, stay valid. The next MCP request needs a new approval.

## Which WordPress user the MCP uses

The MCP acts as the WordPress user who approves the login. WordPress limits what the token can do to what that user's role allows. The approval page shows the user name.

Use an account with the lowest role that covers your work:

- **Editor** is enough to work with posts, media and categories.
- Use an administrator only for tasks that need it, such as site stats or user management.

Create a separate Editor account for the MCP, sign in to WordPress as that user in the browser before you approve, and your administrator account stays out of reach of the assistant. If your browser is signed in as an administrator, WordPress shows the approval page for that administrator.

## The remote endpoint and its tools
Besides the local server above, the plugin itself is a remote MCP server at `/wp-json/accuweaver-mcp/v1/mcp` (WordPress 6.9 or later). Your MCP client signs in with the same browser sign-in; no local server or npx is needed. In Kiro, set `oauth.redirectUri` to `http://127.0.0.1:<port>/oauth/callback` with a different port for every site (recommended: 53682 `accuweaver-prod`, 53683 `accuweaver-dev`, 53684 `wordpress-local`, 53685 `wordpress-scratch`), so two sign-ins never wait on the same port. GET and DELETE on the endpoint answer 405; that is normal. Authenticate one MCP server at a time; a pending sign-in can hold the port another server needs. A "Sign-in expired" page means a sign-in tab was left over from an earlier attempt: close it and click Authenticate once more. The tool names start with `accuweaver-`:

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

- After an update, reconnect the client once. The remote endpoint keeps a session per connection (at most 32 per user, one day idle); clients handle this for you.
- A tool that needs a scope your token lacks fails with HTTP 403 `insufficient_scope`. The three user tools need the `users` scope: add `"users"` to `oauthScopes` in the remote entry of your MCP config and sign in again.
- Deleting users, deleting categories and permanently deleting posts (`force`) is off until the site owner enables it with the filter `accuweaver_mcp_allow_destructive`. Moving a post to the Trash always works with the delete scope.
- Login, logout and the stats tools exist only in the local server.
- On WordPress older than 6.9 no tools are offered and an admin notice explains why.

## The users scope

By default the server cannot create, change, promote or delete users, even for an administrator. This prevents a manipulated assistant from creating an administrator. The tools `create-user`, `update-user` and `delete-user` fail with a permission error. Listing users with extended details (`context=edit`) also needs it.

To turn it on:

1. Add `WP_OAUTH_SCOPE` to the `env` of your MCP config:

   ```json
   "WP_OAUTH_SCOPE": "read create update delete media users"
   ```

2. Run the `logout` command, then sign in again. The new approval page asks for the extra scope.

The user's role still applies. `delete-user` also needs `WP_ALLOW_DESTRUCTIVE=true`. Leave the `users` scope off unless you need it.

## The server log

When something fails, the log has the reason.

- Default location: `~/.wordpress-mcp/server.log`. Set `WP_MCP_LOG_FILE` to another path, or to `off` to turn the file off.
- Each line has a time, a process number, the site and a message.
- The file is private to you. It is limited to about 10 MB in total (it rotates at 5 MB to `server.log.1`).
- The log never contains tokens, authorization codes, the login address, or secrets. The server replaces URLs and token-like values before it writes a line.
- The `login` and `logout` terminal commands print to the terminal and do not write the log.

View the last lines:

```bash
tail -n 30 ~/.wordpress-mcp/server.log
```

## Troubleshooting login problems

| What you see | Likely cause | What to do |
| --- | --- | --- |
| Reconnect does nothing and no page opens | Cooldown (2 minutes), you logged out, automatic login is off, or you use a non-Mac or SSH session. | Read the message the assistant shows. Run the terminal `login` command. |
| Page opens but WordPress says `The redirect_uri does not match the client_id and is not published by the client` | The plugin is inactive, or the request went to a different server. | Check the client document address in the [setup guide](setup-guide.md#check-the-client-document). Check that `WP_SITE_URL` and `WP_OAUTH_CLIENT_ID` belong to the same site. |
| The browser shows a connection error at `127.0.0.1` after you approve | The local port was not listening. The login already timed out (5 minutes), or another program uses port 53682. | Run the terminal `login` command again and approve within 5 minutes. |
| `Port 53682 is busy: another login may be in progress or the port is in use.` | Another login is waiting. | Approve it, or wait up to 5 minutes. |
| `Login timed out waiting for the browser callback.` | You did not approve in 5 minutes. | Run `login` again. |
| `Authorization was denied or failed at WordPress.` | You selected Cancel, or WordPress refused the request. | Run `login` again and select Approve. |
| `The client document at WP_OAUTH_CLIENT_ID does not list the redirect URI for WP_OAUTH_REDIRECT_PORT ...` | The port in your config differs from the plugin's. | Set `WP_OAUTH_REDIRECT_PORT` to the port in Settings > MCP Setup, or remove it. |
| `Logged in, but the tokens could not be saved to the secure store; they were revoked. Try logging in again.` | The macOS Keychain refused the write. | Unlock the Keychain (open Keychain Access) and run `login` again. |
| Keychain asks for a password or times out | The login keychain is locked. | Unlock it. Each Keychain call times out after 10 seconds. |
| You are asked to sign in again every few minutes | The token lifetime is very short. | Check Settings > MCP Setup for the token lifetime. An administrator can raise it in Settings > IndieAuth. |
| `Token refresh is busy in another process; try again shortly.` | Two servers tried to renew the token at the same time. | Retry in a few seconds. |
| You are signed in but get `permission denied` | The role or scope does not allow the action. | See [Which WordPress user the MCP uses](#which-wordpress-user-the-mcp-uses). |

For setup problems (plugin, npx, client document), see the [setup guide](setup-guide.md#troubleshooting-setup-problems).

## FAQ

**Do I need to enter a password in the MCP client?**
No. You sign in on the WordPress page in your browser.

**Is my WordPress password stored anywhere?**
No. The server never sees it. It stores only the token that WordPress issues.

**Where is the token stored?**
In the macOS Keychain, under the service `wordpress-mcp-oauth`, with your site address as the account.

**Does it work on Windows or Linux?**
The Keychain storage and the automatic browser login need macOS. This manual does not cover other systems.

**Can I use more than one site?**
Yes. Add one entry per site to your MCP config. Each site has its own login. See the [setup guide](setup-guide.md#several-sites).

**Why does it ask me to sign in again after a break?**
The token lifetime is the idle timeout. The default is 4 hours.

**Can I make the login last longer?**
Yes. An administrator can raise the lifetime in Settings > IndieAuth. A longer lifetime is a longer window for a stolen token to work. It also applies to every IndieAuth app on the site.

**Does logging out of WordPress sign out the MCP?**
Yes. The plugin revokes the MCP tokens of that user. The next request needs a new approval.

**Why did my assistant ask me a question about logging in?**
You logged out, turned off automatic login, or the assistant asked to log in again while you were logged in. The question keeps the assistant from opening login pages on its own. See [The confirmation question](#the-confirmation-question).

**Can the assistant see my token or the login address?**
No. Tool replies never contain either.

**Why not run `npx wordpress-mcp-server`?**
That name on the npm registry belongs to an unrelated package. Always use the full release URL.
