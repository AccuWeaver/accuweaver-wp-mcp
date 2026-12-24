=== AccuWeaver WordPress MCP ===
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.6.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lets AI assistants work with your site securely. Sign in with your WordPress login and OAuth 2 from IndieAuth; WordPress permissions still apply.

== Description ==

Why use it: it lets LLMs and AI assistants interact with your WordPress site securely. The plugin runs an MCP server at a REST route on your site. People sign in through their normal WordPress login, using OAuth 2 from the bundled IndieAuth. WordPress capabilities and OAuth scopes limit what an AI client can do, and its tokens are revoked when the user logs out.

This plugin is the successor to wordpress-mcp-server (https://github.com/roboweaver/wordpress-mcp-server), the stdio Node server it replaces: the same tool set rebuilt as a WordPress plugin, without the stats tools and the login and logout tools. Kiro, or any MCP client with OAuth support, connects to the plugin directly as a remote HTTP MCP server. No local Node server and no WP_OAUTH_* environment variables are needed.

Technical details:

* Serves the MCP client document at /wp-json/accuweaver-mcp/v1/client. That URL is the OAuth client_id. It lists the loopback redirect URI http://127.0.0.1:53682/callback. The filter `accuweaver_mcp_redirect_port` (integer 1024 to 65535, otherwise 53682) changes only the port in that published redirect URI, for example in a mu-plugin: `add_filter( 'accuweaver_mcp_redirect_port', fn() => 54000 );`. It does not limit MCP clients, because the plugin accepts any loopback port for them (see below). The neutral redirect note on the approval page (see the last item) shows only when the redirect URI equals the published one, so a Kiro entry on another port shows IndieAuth's original warning. Kiro takes its redirect port from oauth.redirectUri in mcp.json.
* Sets the default token lifetime to 4 hours (14400 s) when the IndieAuth option `indieauth_expires_in` has never been saved. This is a default for unconfigured sites; on real sites set 8 hours (see below). IndieAuth 5.1.0 has no per-client lifetime hook, so this default applies to every IndieAuth client on the site, including Micropub apps, not only MCP clients. To change it, use the filter `accuweaver_mcp_default_lifetime` (seconds, clamped to 300 to 1209600). To opt out, return 0 or false from the filter (IndieAuth's own 14-day default then applies), or save a value in Settings > IndieAuth. Activation seeds the option with the default unless the filter disables it. Change it in Settings > IndieAuth or with `wp option update indieauth_expires_in <seconds>`. Values are clamped to 300 to 1209600 seconds. 0 is not allowed, because IndieAuth issues no refresh token then. The MCP client refreshes only after a 401 and the refresh token rotates on use. The refresh token idle limit is 30 days by default (adjustable from 1 to 90 days in Settings > MCP Setup). It renews each time the client refreshes its token, so it limits idle time, not total session length. It works only with the bundled IndieAuth or an AccuWeaver build 5.1.0.2 or later; with stock IndieAuth 5.1.0 or an older AccuWeaver build the refresh token lasts the access lifetime plus 5 minutes. On real sites, set an 8-hour (28800 s) access lifetime: `wp option update indieauth_expires_in 28800`.
* Grants MCP clients only (not other IndieAuth clients) the capabilities the MCP tools need beyond the IndieAuth scopes: list_users (read scope); manage_categories (create, update or delete scope); create_users, edit_users, promote_users, delete_users only with the opt-in `users` scope, which the plugin does not list among its supported scopes (read, create, update, delete), so a default login cannot create or promote administrators. To enable the user tools, add "users" to the client's oauthScopes (Kiro: oauth.oauthScopes) and sign in again. No page or comment-moderation caps are granted. The client document is served with Cache-Control: no-store and uses the request host only if it is the home or site host or listed in the accuweaver_mcp_client_ids option; other hosts get the canonical URL.
* On WordPress logout, deletes the user's access tokens, refresh tokens and unused authorization codes issued to MCP clients (including the post-based token storage of newer IndieAuth builds). Other IndieAuth clients keep their tokens. A token counts as MCP when its client_id equals this plugin's client URL, or has the same path on any host (the client document echoes the request host), or is listed in the option. MCP clients are this plugin's client URL under every allowed host (home, site and option hosts) plus the option `accuweaver_mcp_client_ids` (comma list) and the filter `accuweaver_mcp_client_ids`.
* Serves protected resource metadata (RFC 9728) for the MCP endpoint at /.well-known/oauth-protected-resource/wp-json/accuweaver-mcp/v1/mcp and /wp-json/accuweaver-mcp/v1/resource-metadata, and adds a `WWW-Authenticate: Bearer resource_metadata=...` challenge to every 401 on the MCP endpoint, so MCP clients such as Kiro can sign in natively with OAuth.
* Recommended Kiro entry (mcp.json): "type": "http", "url": "https://example.com/wp-json/accuweaver-mcp/v1/mcp", and under "oauth": "clientId" set to the client document URL (https://example.com/wp-json/accuweaver-mcp/v1/client), "redirectUri" set to http://127.0.0.1:<port>/callback with a different port for every site (any port 1024 to 65535; path /callback or /oauth/callback), and "oauthScopes" ["read", "create", "update", "delete"]. Authenticate one server at a time. If Kiro opens two sign-in tabs, completing the newest tab works (https://github.com/kirodotdev/Kiro/issues/12945).
* Serves 17 WordPress tools as a remote MCP server at POST /wp-json/accuweaver-mcp/v1/mcp (the same URL as the 0.4.0 preview), built on the vendored WordPress mcp-adapter v0.7.4. Tool names carry the prefix `accuweaver-`: accuweaver-get-users, accuweaver-get-user, accuweaver-create-user, accuweaver-update-user, accuweaver-delete-user, accuweaver-list-posts, accuweaver-get-post, accuweaver-create-post, accuweaver-update-post, accuweaver-delete-post, accuweaver-get-comments, accuweaver-create-comment, accuweaver-list-categories, accuweaver-get-category, accuweaver-create-category, accuweaver-update-category, accuweaver-delete-category. It needs WordPress 6.9 or later (Abilities API); on older versions no tools are offered and an admin notice says so. It accepts tokens of MCP clients only. Each call needs the read scope plus create, update or delete as the tool requires, and the user-management tools also need the opt-in `users` scope (see above). A missing scope gives 403 with a `WWW-Authenticate` insufficient_scope challenge; the WordPress user's own capabilities still apply. The adapter keeps MCP sessions (Mcp-Session-Id) in user meta, at most 32 per user, one day idle. delete-user, delete-category and delete-post with force are disabled until the site returns true from the filter `accuweaver_mcp_allow_destructive`. Moving a post to the Trash needs no filter.
* License note: the vendored adapter in lib/mcp-adapter/ is GPL-2.0-or-later (see its LICENSE.md and VERSION.txt for the version and download checksum); the plugin as distributed is GPL-2.0-or-later, and AccuWeaver's own files may remain MIT-licensed within that combined work (see license.txt). A separately installed MCP Adapter plugin is used instead of the vendored copy when present, and the adapter's own default server is turned off.
* Forces a fresh WordPress sign-in on every MCP client authorization (Reauthenticate in the MCP client), even when the browser is signed in. Turn it off in Settings > MCP Setup or with the filter `accuweaver_mcp_force_reauth`.
* For MCP clients, also accepts a loopback redirect URI on any port from 1024 (http, 127.0.0.1 or localhost, path /callback or /oauth/callback).
* Bundles the AccuWeaver build of IndieAuth in lib/indieauth/ (MIT, license file lib/indieauth/LICENSE.md, listed in THIRD-PARTY-NOTICES.txt) and loads it at plugins_loaded priority 1 when no IndieAuth plugin is active. A standalone IndieAuth plugin always wins, whatever its version: two copies cannot load together, and both use the same options and tokens, so the bundled copy simply stays unloaded. The plugin never refuses to run or changes the standalone copy; it shows an admin notice on the Plugins screen and Settings > MCP Setup saying which copy is in use, as a warning when the installed copy is stock or older than the bundled one. To switch to a standalone copy, install and activate it; to go back, deactivate it. The bundled copy brings IndieAuth's full feature set (settings page, FedCM, Web Sign-In, discovery headers). Activating the plugin runs IndieAuth's activation (cron event, rewrite rules) and deactivating it runs IndieAuth's deactivation, only when the bundled copy is in use; a missing cleanup cron event is re-created on init.
* Shows an admin notice and does nothing else while no IndieAuth (bundled or standalone) can be loaded.
* Adds Settings > MCP Setup (administrators, no remote requests): IndieAuth source (bundled or installed) and version, client document URL, redirect URI, token lifetime and where it comes from, and the refresh token idle limit setting. The page still shows a config snippet, a login command and a download link for the superseded stdio server; ignore them. Its Kiro remote entry has no oauth.clientId; add it as described above.

* On the IndieAuth approval page, hides IndieAuth's "redirect URL does not match the domain of the client ID" warning and shows "Returns to the MCP server on this computer (127.0.0.1)." instead, only when the client_id is an MCP client and the redirect URI exactly matches one in the client document. It is a login_head stylesheet that restyles the notice (IndieAuth has no template filter). If IndieAuth changes its markup, the warning shows again. Every other client or redirect keeps the warning.
== Installation ==
Install in this order:
1. IndieAuth: nothing to install. It is bundled in this plugin. A standalone IndieAuth plugin is optional and, when active, is used instead.
2. accuweaver-wp-mcp (this plugin): upload the zip under Plugins > Add New > Upload Plugin and activate it.
3. Your MCP client: add the site as a remote HTTP server, as described in the Kiro entry above. Nothing runs on your computer besides the client.
The release page https://github.com/roboweaver/accuweaver-wp-mcp/releases has the plugin zip and the install text. Settings > MCP Setup shows the status of IndieAuth, the client document URL, the redirect URI and the token lifetime.
= The bundled IndieAuth =
The bundled AccuWeaver IndieAuth build is an unofficial development build of IndieAuth plus fixes proposed upstream (indieweb/wordpress-indieauth#389 token lookup recursion, indieweb/wordpress-indieauth#390 redirect notice, and the legacy-token migration). 
* It shows the user's name on the consent screen and a softer loopback notice.
* It includes IndieAuth's unreleased post-based token storage and a per-request migration of existing tokens with known narrow race conditions.
* Switching to the official 5.1.0 as a standalone plugin means tokens moved to the new storage are no longer seen, so MCP clients must log in again.
* The bundle will move to an upstream release once one includes the fixes.
== Third-party notices ==
Full text in THIRD-PARTY-NOTICES.txt, shipped in the plugin. All are GPL-2.0-compatible.
* WordPress mcp-adapter 0.7.4: GPL-2.0-or-later (lib/mcp-adapter/LICENSE.md)
* automattic/jetpack-autoloader 6.0.4: GPL-2.0-or-later (lib/mcp-adapter/vendor/automattic/jetpack-autoloader/LICENSE.txt)
* wordpress/php-mcp-schema 0.2.0: GPL-2.0-or-later (lib/mcp-adapter/vendor/wordpress/php-mcp-schema/LICENSE.md)
* Composer runtime: MIT (lib/mcp-adapter/vendor/composer/LICENSE)
* IndieAuth, AccuWeaver fork 5.1.0.3-accuweaver: MIT (lib/indieauth/LICENSE.md)
* php-mf2 (inside IndieAuth): CC0 (lib/indieauth/lib/mf2/LICENSE.md)
== Follow-ups ==
* Upstream: the redirect-notice change is tracked as indieweb/wordpress-indieauth #390. Once an upstream IndieAuth release includes it, remove the redirect-note stylesheet from this plugin.
== Changelog ==
= 0.6.5 =
* Docs: updated for the remote plugin design. The plugin is the successor to wordpress-mcp-server, not a companion. The docs no longer tell users to run the stdio server, use npx or set WP_OAUTH_* variables. They describe the Kiro entry (type http, clientId, redirectUri, oauthScopes), the 4 hour default and 8 hour recommended token lifetime, and the opt-in `users` scope through oauthScopes. The redirect port filter is documented as changing only the published redirect URI. The older entries below are unchanged and describe the stdio server era.
* Docs: clearer description. The readme and README now start with the business reason: letting LLMs and AI assistants interact with the site securely.
* Rename: the plugin is shown as "AccuWeaver WordPress MCP" everywhere: plugin header Plugin Name, readme title, README title, setup guide, user manual and the consent page (client_name, was "AccuWeaver MCP plugin"). The slug, Text Domain and REST namespace are unchanged.
* Upgrade: a stored client name "AccuWeaver MCP plugin" (0.6.4) is renamed to "AccuWeaver WordPress MCP" on the next sign-in. Custom names are kept.

= 0.6.4 =
* Rename: the plugin is now "AccuWeaver MCP plugin", and the repository, plugin folder, main file and zip are named accuweaver-wp-mcp (was accuweaver-mcp-auth). The sign-in page now shows "AccuWeaver MCP plugin" as the app name, and a stored client name of "WordPress MCP server" is renamed on the next sign-in page load.
* Upgrade: this is a new plugin folder, so WordPress does not update in place. Deactivate accuweaver-mcp-auth first, then install and activate accuweaver-wp-mcp. Settings, clients and tokens are kept. The endpoint URLs are unchanged.
= 0.6.3 =
* Fix: a consent page whose security check fails (for example when two sign-in tabs are open and the second sign-in replaced the first tab's session) now answers 403 with a "Sign-in expired" page asking you to retry, instead of IndieAuth's 500, which a CDN can show as a maintenance page.
* Hardening: GET and DELETE on the MCP route (/wp-json/accuweaver-mcp/v1/mcp) now answer 405 Method Not Allowed (Allow: POST) without a WWW-Authenticate challenge, as 0.4.0 did. The endpoint offers no event stream. POST without a token still answers 401 with the challenge. This is not a fix for the double Kiro sign-in prompt: server logs show that Kiro itself sends a second unauthenticated POST.
* Docs: each site's Kiro entry now uses its own loopback port in `oauth.redirectUri` (for example 53682, 53683, 53684) instead of one shared port. MCP Setup shows a Kiro remote entry with a port derived from the site URL.
= 0.6.2 =
* Fix: the MCP route (/wp-json/accuweaver-mcp/v1/mcp) no longer disappears on every other request on sites running Jetpack. The check for a separately installed MCP Adapter autoloaded the class from the bundled copy's Jetpack Autoloader classmap, so the bundled adapter was skipped and no server was registered. The check no longer autoloads.
= 0.6.1 =
* Bundled IndieAuth is now 5.1.0.3-accuweaver. It caps the refresh token lifetime at 90 days (when saved and when read; the access lifetime plus 5 minutes still wins if it is longer) and lets this plugin lock the IndieAuth settings field.
* Behavior change: the "Refresh token idle limit (days)" setting of this plugin is now the only one in effect. A value saved in Settings > IndieAuth (`indieauth_refresh_expires_in`) is ignored, not deleted; the IndieAuth field is disabled and says so, and the next save of that page resets it to 0. Another plugin can still override by filtering `indieauth_refresh_expires_in` at a priority above 20. Tokens already issued keep their expiry; the new value applies to new refresh tokens.
* The IndieAuth notice now depends on whether the installed IndieAuth supports the refresh limit, not on its version string. Without support it says the setting has no effect; an older build that supports it gets a note about the 90 day cap and the field lock.
* bundle.json pins the 5.1.0.3-accuweaver zip (built locally from the pinned commit). Nothing is released yet, so its release URL does not resolve until that release is published.
= 0.6.0 =
* Bundles the AccuWeaver build of IndieAuth (5.1.0.2-accuweaver, MIT, pinned commit in lib/indieauth/VERSION.txt), so this one plugin works without the standalone IndieAuth plugin. The `Requires Plugins: indieauth` header is removed. A standalone IndieAuth plugin, when active, is used instead of the bundled copy whatever its version; the plugin only tells you which copy is in use.
* New setting "Refresh token idle limit (days)" in Settings > MCP Setup: default 30 days, 1 to 90. Before, a refresh token lasted the access lifetime plus 5 minutes (4 h 5 min at the default), so a longer gap forced a browser sign-in. The setting only works with the bundled IndieAuth or an AccuWeaver build 5.1.0.2 or later (5.1.0.3 also caps it at 90 days), and is shown disabled otherwise.
* Activation and deactivation run IndieAuth's own activation and deactivation only when the bundled copy is in use. A missing IndieAuth cleanup cron event is re-created.
* Settings > MCP Setup shows the IndieAuth source and version and the refresh idle limit. The page no longer offers the optional IndieAuth build download.
* Third-party notices list IndieAuth (MIT) and php-mf2 (CC0).
= 0.5.0 =
* License is now GPL-2.0-or-later because the vendored mcp-adapter is GPL-2.0-or-later. AccuWeaver's own files may remain MIT-licensed within the combined work. Adds license.txt and THIRD-PARTY-NOTICES.txt.
* Serves 17 WordPress tools (users, posts, comments, categories) over MCP at the existing endpoint URL, using the vendored WordPress mcp-adapter v0.7.4. This replaces the earlier preview endpoint with its single `whoami` tool. Tool names carry the prefix `accuweaver-`. Needs WordPress 6.9 or later for the tools.
* Fix: logging out of WordPress now revokes the MCP access and refresh tokens stored as posts by newer IndieAuth builds. Before, only user-meta tokens were removed, so those tokens survived logout.
* Adds the auth API `mcp_authorize( $scopes )` (API version 1) with a 403 `insufficient_scope` result and the matching `WWW-Authenticate: Bearer error="insufficient_scope", scope="...", resource_metadata="..."` challenge. The 401 challenge is unchanged.
* The consent page now shows "WordPress MCP server" instead of the URL-based name when the site runs on localhost or an IP address.
* The plugin is now named AccuWeaver MCP.
* Documents the refresh idle limit (lifetime plus 5 minutes) and recommends `indieauth_expires_in` 28800 on real sites.
= 0.4.0 =
* Kiro-native MCP OAuth spike: protected resource metadata (RFC 9728), a `WWW-Authenticate` challenge on every 401 of the MCP endpoint, a stub MCP endpoint with a `whoami` tool (spike, replaced by the accuweaver-mcp plugin), a setting to force a fresh WordPress sign-in for MCP client authorizations (default on), and a loopback redirect filter for MCP clients (any port from 1024).

= 0.3.1 =
* The MCP Setup page, README and release notes now install the MCP server with npx: the config snippet uses `"command": "npx"` with the pinned MCP server 2.0.1 `.tgz` release URL, and the page shows the `login` command in the same form plus a note about using the absolute npx path. Nothing to unpack.
* Pins the MCP server 2.0.1 `.tgz` in bundle.json. The release page no longer mirrors the MCP server; it still mirrors the IndieAuth zip.
* The docs warn never to run `npx wordpress-mcp-server` or `npm i wordpress-mcp-server` by bare name: that npm registry name belongs to an unrelated package.
= 0.3.0 =
* Adds Settings > MCP Setup: a read-only page (capability manage_options, no remote requests on page load) with the IndieAuth status (installed, active, version, official or AccuWeaver build), the client document URL, the redirect URI and port, the token lifetime and its source, an MCP config snippet with a copy button, and the install steps and download links.
* Adds a pinned bundle manifest (bundle.json) with the MCP server 2.0.0 tarball and the AccuWeaver IndieAuth 5.1.0.1-accuweaver zip, each with its sha256. The release workflow checks the URLs and hashes, and publishes one release page with this plugin zip, copies of both downloads with sha256 files, and the install order.
* Documents the install order and the optional AccuWeaver IndieAuth build.
* Adds the filter `accuweaver_mcp_redirect_port` to change the loopback redirect port (integer 1024 to 65535, default 53682, invalid values fall back). The client document and the redirect-note check use the same value. The MCP server's WP_OAUTH_REDIRECT_PORT must match.
* Adds the filter `accuweaver_mcp_default_lifetime` to replace the 4-hour default token lifetime, or disable it (0 or false) so IndieAuth's 14-day default applies. Documents that the default applies to every IndieAuth client on the site.
* Registers the default-lifetime fallback at `default_option` priority 20, after the priority-10 default that IndieAuth's `register_setting()` adds on `init`. Before, the unset-option fallback (4 hours or the filtered value) was replaced by IndieAuth's 14 days at runtime; only activation seeding worked.
= 0.2.1 =
* Declares IndieAuth as a required plugin (`Requires Plugins: indieauth`, WordPress 6.5+). WordPress now blocks activating this plugin without IndieAuth and stops IndieAuth being deactivated or deleted while this plugin is active, so the MCP plugin cannot run, or be kept, without IndieAuth. The "IndieAuth missing" admin notice stays as a fallback for older WordPress.
= 0.2.0 =
* Replaces IndieAuth's "redirect URL does not match the domain of the client ID" warning with a neutral note for MCP clients whose redirect URI exactly matches the client document (login_head stylesheet; other clients keep the warning).
* Builds the client document through one function and checks redirect URIs against it.
* Adds a readme follow-up for the upstream IndieAuth change.
* Version is now bumped with `npm run plugin:bump` in the repo and checked in CI.
= 0.1.0 =
Initial release.
