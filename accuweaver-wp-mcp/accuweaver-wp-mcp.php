<?php
/**
 * Plugin Name:       AccuWeaver WP MCP
 * Description:       Lets LLMs and AI assistants work with your site securely. Adds an MCP server that signs users in with their normal WordPress login and OAuth 2 from the bundled IndieAuth, limits clients by WordPress capabilities and scopes, and revokes tokens at logout.
 * Version:           0.6.13
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       accuweaver-wp-mcp
 *
 * @package AccuWeaverMcpAuth
 */

namespace AccuWeaver\McpAuth;

use IndieAuth\Token\User as Token_User;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/setup-page.php';
require_once __DIR__ . '/includes/mcp-resource.php';
require_once __DIR__ . '/includes/bundled-indieauth.php';
require_once __DIR__ . '/includes/tools/registry.php';
require_once __DIR__ . '/includes/tools/access.php';
require_once __DIR__ . '/includes/tools/execute.php';
require_once __DIR__ . '/includes/tools/server.php';

const REST_NAMESPACE   = 'accuweaver-mcp/v1';
const REST_ROUTE       = '/client';
const DEFAULT_LIFETIME = 4 * HOUR_IN_SECONDS;
const MIN_LIFETIME     = 5 * MINUTE_IN_SECONDS;
const MAX_LIFETIME     = 2 * WEEK_IN_SECONDS;
const USER_ADMIN_SCOPE = 'users';
const REDIRECT_PORT    = 53682;
const REDIRECT_PATH    = '/callback';
// Client ID Kiro sends when an MCP entry has no oauth block, and the scopes its default scopes map to.
const KIRO_CLIENT_ID = 'https://kiro.dev/oauth/client-metadata.json';
const KIRO_SCOPES    = array( 'read', 'create', 'update', 'delete' );
// Default of the option accuweaver_mcp_accept_kiro when it is not stored: '1' accepts Kiro's built-in identity, '0' does not.
const ACCEPT_KIRO_DEFAULT = '1';
// Client IDs (metadata documents) of GitHub Copilot's desktop app and of VS Code, and the default of the option accuweaver_mcp_accept_copilot.
const COPILOT_CLIENT_ID         = 'https://github.com/copilot/desktop/client-metadata.json';
const VSCODE_CLIENT_ID          = 'https://vscode.dev/oauth/client-metadata.json';
const ACCEPT_COPILOT_DEFAULT    = '1';

/**
 * Loopback port of the published redirect URI, after the accuweaver_mcp_redirect_port filter. Anything that is
 * not an integer from 1024 to 65535 falls back to the default port.
 *
 * @return int
 */
function redirect_port() {
	/**
	 * Filters the port of the loopback redirect URI. Must match the MCP server's WP_OAUTH_REDIRECT_PORT.
	 *
	 * @param int $port Port, default 53682.
	 */
	$port = apply_filters( 'accuweaver_mcp_redirect_port', REDIRECT_PORT );
	if ( is_string( $port ) && preg_match( '/^[0-9]{1,5}$/', $port ) ) {
		$port = (int) $port;
	}
	if ( ! is_int( $port ) || $port < 1024 || $port > 65535 ) {
		return REDIRECT_PORT;
	}
	return $port;
}

/**
 * The one redirect URI the client document publishes: http, 127.0.0.1, validated port, path /callback.
 *
 * @return string
 */
function redirect_uri() {
	return 'http://127.0.0.1:' . redirect_port() . REDIRECT_PATH;
}

/**
 * Whether IndieAuth (the bundled copy or a standalone plugin) is loaded.
 *
 * @return bool
 */
function indieauth_active() {
	return class_exists( 'IndieAuth\IndieAuth' ) && class_exists( 'IndieAuth\Token\User' );
}

/**
 * URL of the client document. This is the OAuth client_id of the MCP server.
 *
 * @return string
 */
function client_url() {
	return rest_url( trim( REST_NAMESPACE . REST_ROUTE, '/' ) );
}

/**
 * Hosts (host[:port], lower case) the client document may be served under: the home and site URLs and the hosts of
 * the accuweaver_mcp_client_ids option, for container host names such as `wordpress` or `wp-web-pod:8090`.
 *
 * @return string[]
 */
function allowed_client_hosts() {
	$urls = array( home_url(), site_url() );
	$opt  = get_option( 'accuweaver_mcp_client_ids', '' );
	if ( is_string( $opt ) && '' !== $opt ) {
		$urls = array_merge( $urls, explode( ',', $opt ) );
	}
	$hosts = array();
	foreach ( $urls as $url ) {
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
			$hosts[] = strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		}
	}
	return array_values( array_unique( $hosts ) );
}
/**
 * The client document URL as the requester reached it. IndieAuth requires the client_id in the document to equal
 * the URL it was fetched from, so the request host is used, but only when it is on the allowlist. Anything else
 * (a forged Host header) gets the canonical URL.
 *
 * @return string
 */
function requested_client_url() {
	$url  = client_url();
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
	if ( '' === $host || ! preg_match( '/^[a-z0-9.\-]+(:[0-9]{1,5})?$/', $host ) || ! in_array( $host, allowed_client_hosts(), true ) ) {
		return $url;
	}
	$parts = wp_parse_url( $url );
	if ( empty( $parts['scheme'] ) ) {
		return $url;
	}
	return $parts['scheme'] . '://' . $host . ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
}
/**
 * Admin notice shown while IndieAuth is missing. The plugin registers nothing else in that case.
 */
function missing_indieauth_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>'
		. esc_html__( 'AccuWeaver WP MCP could not load IndieAuth: the bundled copy is missing or unreadable and no IndieAuth plugin is active. It does nothing until then. Reinstall the plugin or install the IndieAuth plugin.', 'accuweaver-wp-mcp' )
		. '</p></div>';
}

/**
 * Bootstrap once all plugins are loaded.
 */
function boot() {
	add_action( 'admin_menu', __NAMESPACE__ . '\register_setup_page' );
	if ( ! indieauth_active() ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\missing_indieauth_notice' );
		add_action( 'network_admin_notices', __NAMESPACE__ . '\missing_indieauth_notice' );
		return;
	}
	add_action( 'rest_api_init', __NAMESPACE__ . '\register_routes' );
	add_action( 'rest_api_init', __NAMESPACE__ . '\register_resource_routes' );
	add_action( 'init', __NAMESPACE__ . '\serve_well_known', 1 );
	add_filter( 'rest_pre_dispatch', __NAMESPACE__ . '\map_known_client_scope', 5, 3 );
	add_filter( 'rest_pre_dispatch', __NAMESPACE__ . '\method_not_allowed', 10, 3 );
	add_filter( 'rest_post_dispatch', __NAMESPACE__ . '\unauthorized_header', 10, 3 );
	add_filter( 'indieauth_verify_redirect_uri', __NAMESPACE__ . '\filter_redirect_uri', 10, 3 );
	add_filter( 'indieauth_redirect_notice', __NAMESPACE__ . '\filter_redirect_notice', 10, 3 );
	add_action( 'indieauth_authorization_client_info', __NAMESPACE__ . '\print_kiro_branding', 10, 1 );
	add_action( 'login_form_indieauth', __NAMESPACE__ . '\restrict_known_client_scope', 3 );
	add_action( 'login_form_indieauth', __NAMESPACE__ . '\seed_client_name', 4 );
	add_action( 'login_form_indieauth', __NAMESPACE__ . '\force_reauth', 5 );
	add_action( 'login_form_indieauth', __NAMESPACE__ . '\consent_nonce_check', 5 );
	add_action( 'admin_init', __NAMESPACE__ . '\register_reauth_setting' );
	add_action( 'admin_init', __NAMESPACE__ . '\register_refresh_days_setting' );
	// Priority 20: IndieAuth's register_setting() (on init) adds WordPress's filter_default_option at priority 10,
	// which would otherwise replace our value with IndieAuth's 14-day default. Run after it.
	add_filter( 'default_option_indieauth_expires_in', __NAMESPACE__ . '\default_lifetime', 20 );
	add_filter( 'option_indieauth_expires_in', __NAMESPACE__ . '\clamp_lifetime' );
	// The refresh idle limit of this plugin is the only one in effect: it replaces the IndieAuth option (a saved
	// value is ignored), then IndieAuth applies its floor and 90 day cap. Another plugin can still win by filtering
	// at a priority above 20. Only a build with indieauth_get_refresh_lifetime() runs this filter.
	add_filter( 'indieauth_refresh_expires_in', __NAMESPACE__ . '\managed_refresh_expires_in', 20, 2 );
	add_filter( 'indieauth_refresh_expires_in_managed', __NAMESPACE__ . '\refresh_managed_message' );
	add_filter( 'indieauth_allowed_caps', __NAMESPACE__ . '\allowed_caps', 10, 2 );
	add_action( 'wp_logout', __NAMESPACE__ . '\revoke_on_logout', 10, 1 );
	add_action( 'login_head', __NAMESPACE__ . '\redirect_note_styles' );
	Tools\boot();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\boot' );

/**
 * Seed the lifetime option on activation, only if it has never been saved.
 */
function activate() {
	activate_bundled_indieauth();
	$default = configured_default_lifetime();
	if ( null !== $default && false === get_option( 'indieauth_expires_in', false ) ) {
		add_option( 'indieauth_expires_in', $default );
	}
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );
/**
 * Plugin deactivation: undo IndieAuth's activation work, only when the bundled copy is the one in use.
 */
function deactivate() {
	deactivate_bundled_indieauth();
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\deactivate' );

/**
 * The plugin's default lifetime after the accuweaver_mcp_default_lifetime filter: 4 hours unless replaced.
 * Positive values are clamped to 300..1209600. 0 or false disables the default (returns null), so IndieAuth's
 * own default applies. Other values fall back to 4 hours.
 *
 * @return int|null Seconds, or null when disabled.
 */
function configured_default_lifetime() {
	/**
	 * Filters the default access token lifetime, in seconds, used when indieauth_expires_in has not been saved.
	 * This applies to every IndieAuth client on the site. Return 0 or false to disable the plugin's default.
	 *
	 * @param int $seconds Default, 14400.
	 */
	$value = apply_filters( 'accuweaver_mcp_default_lifetime', DEFAULT_LIFETIME );
	if ( false === $value || 0 === $value || '0' === $value ) {
		return null;
	}
	if ( ! is_numeric( $value ) || (int) $value <= 0 ) {
		return DEFAULT_LIFETIME;
	}
	return max( MIN_LIFETIME, min( MAX_LIFETIME, (int) $value ) );
}

/**
 * Default lifetime when the option has never been saved. When disabled, the incoming default is returned
 * unchanged, so IndieAuth's own default applies.
 *
 * @param mixed $default Default passed by get_option.
 * @return mixed
 */
function default_lifetime( $default = false ) {
	$value = configured_default_lifetime();
	return null === $value ? $default : $value;
}

/**
 * Clamp the lifetime. IndieAuth issues no refresh token for 0, so 0 and junk fall back to the default.
 *
 * @param mixed $value Stored option value.
 * @return int
 */
function clamp_lifetime( $value ) {
	$value = (int) $value;
	if ( $value <= 0 ) {
		return DEFAULT_LIFETIME;
	}
	return max( MIN_LIFETIME, min( MAX_LIFETIME, $value ) );
}

/**
 * Register the public client document route.
 */
function register_routes() {
	register_rest_route(
		REST_NAMESPACE,
		REST_ROUTE,
		array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\client_document',
			// Public by design: the OAuth client document (the client_id URL) must be readable without a token.
			'permission_callback' => '__return_true',
		)
	);
}

/**
 * Client document served at the client_id URL.
 *
 * @return \WP_REST_Response
 */
function client_document() {
	return new \WP_REST_Response(
		build_client_document(),
		200,
		array(
			'Content-Type'  => 'application/json',
			'Cache-Control' => 'no-store',
			'Vary'          => 'Host',
		)
	);
}
/**
 * indieauth_redirect_notice filter: drop the "redirect URL does not match the client ID" notice for an MCP client whose
 * redirect URI this plugin accepts (a valid loopback address). Other notices, other clients and redirects that are not
 * accepted keep the notice.
 *
 * @param string $notice       Notice name.
 * @param string $redirect_uri Redirect URI.
 * @param string $client_id    Client ID.
 * @return string
 */
function filter_redirect_notice( $notice, $redirect_uri = '', $client_id = '' ) {
	if ( 'mismatch' === $notice && is_string( $redirect_uri ) && is_mcp_client( $client_id ) && filter_redirect_uri( false, $redirect_uri, $client_id ) ) {
		return '';
	}
	return $notice;
}
/**
 * indieauth_authorization_client_info action: a secondary line on the consent page of a known-client (Kiro, GitHub
 * Copilot, VS Code) sign-in, naming this plugin and the site. The client stays the named requester. Nothing is printed for other clients.
 *
 * @param string $client_id Client ID.
 */
function print_kiro_branding( $client_id = '' ) {
	echo kiro_branding_html( $client_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped inside kiro_branding_html().
}
/**
 * HTML of the secondary consent line for a known-client sign-in, or '' for any other client.
 *
 * @param string $client_id Client ID.
 * @return string
 */
function kiro_branding_html( $client_id ) {
	if ( ! is_known_client( $client_id ) ) {
		return '';
	}
	$text = sprintf(
		/* translators: %s: site name */
		__( 'Through AccuWeaver WP MCP on %s', 'accuweaver-wp-mcp' ),
		(string) get_bloginfo( 'name' )
	);
	// Inline styles override IndieAuth's ".client-info img" rule (48 px wide, float left, padding) for this element only.
	$img_style = 'display:block;float:none;flex:none;width:24px;height:24px;margin:0;padding:0;border-radius:4px;object-fit:contain;';
	return '<p class="accuweaver-mcp-branding" style="clear:both;display:flex;align-items:center;gap:6px;margin:8px 0 0;font-size:12px;color:#646970;"><img src="' . esc_url( plugins_url( 'assets/logo/logo-badge-64.png', __FILE__ ) ) . '" alt="" width="24" height="24" style="' . $img_style . '" /><span>' . esc_html( $text ) . '</span></p>';
}
/**
 * URL of the plugin logo served from this plugin (the badge without text, shown on the consent page).
 *
 * @return string
 */
function logo_url() {
	return plugins_url( 'assets/logo/logo-badge-256.png', __FILE__ );
}
/**
 * The client document data, after the accuweaver_mcp_client_document filter.
 *
 * @return array
 */
function build_client_document() {
	$document = array(
		'client_id'     => requested_client_url(),
		'client_name'   => 'AccuWeaver WP MCP',
		'client_uri'    => home_url( '/' ),
		'logo_uri'      => logo_url(),
		'redirect_uris' => array( redirect_uri() ),
	);
	/**
	 * Filters the client document.
	 *
	 * @param array $document Client document.
	 */
	return apply_filters( 'accuweaver_mcp_client_document', $document );
}

/**
 * Whether Kiro's built-in client identity is accepted: the option accuweaver_mcp_accept_kiro ('1' or '0', default
 * ACCEPT_KIRO_DEFAULT), then the filter accuweaver_mcp_accept_kiro.
 *
 * @return bool
 */
function accept_kiro() {
	$value = (string) get_option( 'accuweaver_mcp_accept_kiro', ACCEPT_KIRO_DEFAULT );
	/**
	 * Filters whether Kiro's built-in client identity is accepted.
	 *
	 * @param bool $accept Whether it is accepted.
	 */
	return (bool) apply_filters( 'accuweaver_mcp_accept_kiro', '1' === $value );
}

/**
 * Whether the GitHub Copilot and VS Code client identities are accepted: the option accuweaver_mcp_accept_copilot
 * ('1' or '0', default ACCEPT_COPILOT_DEFAULT), then the filter accuweaver_mcp_accept_copilot.
 *
 * @return bool
 */
function accept_copilot() {
	$value = (string) get_option( 'accuweaver_mcp_accept_copilot', ACCEPT_COPILOT_DEFAULT );
	/**
	 * Filters whether the GitHub Copilot and VS Code client identities are accepted.
	 *
	 * @param bool $accept Whether they are accepted.
	 */
	return (bool) apply_filters( 'accuweaver_mcp_accept_copilot', '1' === $value );
}
/**
 * Known third-party client IDs treated as MCP clients (allow-list): Kiro when accept_kiro() is true, GitHub Copilot
 * and VS Code when accept_copilot() is true. The filter accuweaver_mcp_known_client_ids can add or remove IDs.
 *
 * @return string[]
 */
function known_client_ids() {
	$ids = accept_kiro() ? array( KIRO_CLIENT_ID ) : array();
	if ( accept_copilot() ) {
		$ids[] = COPILOT_CLIENT_ID;
		$ids[] = VSCODE_CLIENT_ID;
	}
	/**
	 * Filters the allow-list of known third-party MCP client IDs.
	 *
	 * @param string[] $ids Client IDs.
	 */
	return array_values( array_filter( array_map( __NAMESPACE__ . '\normalize_client_id', (array) apply_filters( 'accuweaver_mcp_known_client_ids', $ids ) ) ) );
}

/**
 * Whether a client ID is on the known-client allow-list.
 *
 * @param mixed $client_id Client ID.
 * @return bool
 */
function is_known_client( $client_id ) {
	$client_id = normalize_client_id( $client_id );
	return '' !== $client_id && in_array( $client_id, known_client_ids(), true );
}
/**
 * Whether a client ID is this plugin's own client document (any allowed host).
 *
 * @param mixed $client_id Client ID.
 * @return bool
 */
function is_own_client_id( $client_id ) {
	$client_id = normalize_client_id( $client_id );
	return '' !== $client_id && ! is_known_client( $client_id ) && is_mcp_client( $client_id );
}
/**
 * Client IDs treated as the MCP server: this plugin's own URL under every allowed host, the option (comma list)
 * and the filter.
 *
 * @return string[]
 */
function mcp_client_ids() {
	$ids = array( client_url() );
	// The client document is served under every allowed host, so each of them is an MCP client id.
	$parts = wp_parse_url( client_url() );
	if ( is_array( $parts ) && ! empty( $parts['scheme'] ) ) {
		foreach ( allowed_client_hosts() as $host ) {
			$ids[] = $parts['scheme'] . '://' . $host . ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		}
	}
	$opt = get_option( 'accuweaver_mcp_client_ids', '' );
	if ( is_string( $opt ) && '' !== $opt ) {
		$ids = array_merge( $ids, explode( ',', $opt ) );
	}
	/**
	 * Filters the client IDs treated as the MCP server.
	 *
	 * @param string[] $ids Client IDs.
	 */
	$ids = apply_filters( 'accuweaver_mcp_client_ids', $ids );
	$ids = array_merge( (array) $ids, known_client_ids() );
	return array_values( array_filter( array_map( __NAMESPACE__ . '\normalize_client_id', (array) $ids ) ) );
}

/**
 * Normalize a client ID for comparison.
 *
 * @param mixed $id Client ID.
 * @return string
 */
function normalize_client_id( $id ) {
	return is_string( $id ) ? untrailingslashit( trim( $id ) ) : '';
}

/**
 * Whether a client ID is an MCP client.
 *
 * @param mixed $client_id Client ID.
 * @return bool
 */
function is_mcp_client( $client_id ) {
	$client_id = normalize_client_id( $client_id );
	return '' !== $client_id && in_array( $client_id, mcp_client_ids(), true );
}
/**
 * Path and query of a URL, without scheme and host.
 *
 * @param string $url URL.
 * @return string
 */
function document_path( $url ) {
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
		return '';
	}
	return untrailingslashit( $parts['path'] ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
}
/**
 * Whether a stored client ID is an MCP client, ignoring the host. The client document echoes the request host,
 * so tokens issued under another host name (www vs apex, origin vs CDN) carry a different client_id. Used only
 * to revoke tokens on logout, never to grant capabilities.
 *
 * @param mixed $client_id Client ID.
 * @return bool
 */
function is_mcp_client_any_host( $client_id ) {
	if ( is_mcp_client( $client_id ) ) {
		return true;
	}
	$client_id = normalize_client_id( $client_id );
	return '' !== $client_id && document_path( $client_id ) === document_path( client_url() );
}

/**
 * Capabilities the MCP tools need that no IndieAuth scope grants. Each group needs one of the listed
 * scopes on the token. The user's real role still limits them.
 *
 * Only what the tools in src/index.ts use: users (list, create, update, delete) and categories. Posts and
 * comments need no extra caps. The user-management caps (create, edit, promote, delete users) are NOT part of
 * the default scope: they need the opt-in `users` scope (set WP_OAUTH_SCOPE to include it), so a default login
 * cannot be used to create or promote administrators.
 *
 * @return array<int,array{scopes:string[],caps:string[]}>
 */
function cap_groups() {
	return array(
		array(
			'scopes' => array( 'read' ),
			'caps'   => array( 'list_users' ),
		),
		array(
			'scopes' => array( 'create', 'update', 'delete' ),
			'caps'   => array( 'manage_categories' ),
		),
		array(
			'scopes' => array( USER_ADMIN_SCOPE ),
			'caps'   => array( 'create_users', 'edit_users', 'promote_users', 'delete_users' ),
		),
	);
}

/**
 * Filter for indieauth_allowed_caps. Only applies to MCP clients.
 *
 * @param string[] $allowed Allowed caps.
 * @param string[] $scopes  Token scopes.
 * @return string[]
 */
function allowed_caps( $allowed, $scopes ) {
	if ( ! function_exists( 'IndieAuth\indieauth_get_client_id' ) || ! is_mcp_client( \IndieAuth\indieauth_get_client_id() ) ) {
		return $allowed;
	}
	$scopes = (array) $scopes;
	foreach ( cap_groups() as $group ) {
		if ( array_intersect( $group['scopes'], $scopes ) ) {
			$allowed = array_merge( (array) $allowed, $group['caps'] );
		}
	}
	return array_values( array_unique( (array) $allowed ) );
}

/**
 * Delete the user's access tokens, refresh tokens and unused auth codes issued to MCP clients.
 * Tokens of other IndieAuth clients stay. Access and refresh tokens live as posts in IndieAuth builds that have
 * \IndieAuth\Tokens; auth codes (and all tokens in stock builds) live in user meta.
 *
 * @param int $user_id User being logged out.
 */
function revoke_on_logout( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 || ! indieauth_active() ) {
		return;
	}
	$prefixes = array( '_indieauth_code_' );
	if ( class_exists( '\IndieAuth\Tokens' ) ) {
		foreach ( array( 'access', 'refresh' ) as $type ) {
			$tokens = new \IndieAuth\Tokens( $type, $user_id );
			foreach ( $tokens->get_all() as $key => $info ) {
				if ( is_array( $info ) && isset( $info['client_id'] ) && is_mcp_client_any_host( $info['client_id'] ) ) {
					$tokens->revoke( $key );
				}
			}
		}
	} else {
		$prefixes = array( '_indieauth_token_', '_indieauth_refresh_', '_indieauth_code_' );
	}
	foreach ( $prefixes as $prefix ) {
		$store = new Token_User( $prefix, $user_id );
		foreach ( $store->get_all() as $key => $info ) {
			if ( is_array( $info ) && isset( $info['client_id'] ) && is_mcp_client_any_host( $info['client_id'] ) ) {
				$store->destroy( $key );
			}
		}
	}
}
/**
 * login_form_indieauth hook (priority 4): make the consent page show the client name. IndieAuth never fetches
 * the client document for localhost or an IP, so it would name the client after its URL. Names the client term
 * from the client document unless it already has a custom name. GET only, MCP clients only.
 */
function seed_client_name() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( 'GET' !== $method || empty( $_GET['client_id'] ) || ! is_string( $_GET['client_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Read-only naming of a client term.
		return;
	}
	seed_client_name_for( esc_url_raw( wp_unslash( $_GET['client_id'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
}
/**
 * Client names used before the current one ("WordPress MCP server" before 0.6.4, "AccuWeaver MCP plugin" in 0.6.4, "AccuWeaver WordPress MCP" up to 0.6.12, "AccuWeaver MCP for WordPress" in the unreleased 0.6.13 branch). A stored term with exactly one of these names is renamed; any other custom name is kept.
 */
const LEGACY_CLIENT_NAMES = array( 'WordPress MCP server', 'AccuWeaver MCP plugin', 'AccuWeaver WordPress MCP', 'AccuWeaver MCP for WordPress' );
/**
 * Create the client term with the document name, or replace the fallback URL-slug name or the legacy default name.
 *
 * @param string $client_id Client ID.
 */
function seed_client_name_for( $client_id ) {
	if ( ! class_exists( '\IndieAuth\Clients' ) || ! is_own_client_id( $client_id ) ) {
		return;
	}
	$doc    = build_client_document();
	$name   = (string) $doc['client_name'];
	$logo   = isset( $doc['logo_uri'] ) ? (string) $doc['logo_uri'] : '';
	$url    = untrailingslashit( $client_id );
	$client = \IndieAuth\Clients::get_client( $url );
	if ( is_wp_error( $client ) ) {
		if ( 'not_found' === $client->get_error_code() ) {
			seed_client_icon( \IndieAuth\Clients::add_client( $url, $name ), $logo );
		}
		return;
	}
	if ( is_array( $client ) && isset( $client['id'], $client['name'] ) && $name !== $client['name'] && ( \IndieAuth\Clients::generate_slug( $url ) === $client['name'] || in_array( $client['name'], LEGACY_CLIENT_NAMES, true ) ) ) {
		wp_update_term( (int) $client['id'], 'indieauth_client', array( 'name' => $name ) );
	}
	seed_client_icon( $client, $logo );
}
/**
 * Store the logo as the client term's icon when the term has none. A stored icon (custom or fetched) is kept.
 * Only called for this plugin's own client, never for Kiro's.
 *
 * @param mixed  $client Client data from IndieAuth\Clients (array with id and icon) or anything else.
 * @param string $logo   Logo URL.
 */
function seed_client_icon( $client, $logo ) {
	if ( '' === $logo || ! is_array( $client ) || empty( $client['id'] ) || ! empty( $client['icon'] ) ) {
		return;
	}
	update_term_meta( (int) $client['id'], 'icon', esc_url_raw( $logo ) );
}
/**
 * Whether an approval request is for an MCP client and returns to a redirect URI its client document publishes.
 * The redirect URI must match one published URI exactly.
 *
 * @param mixed $client_id    client_id of the request.
 * @param mixed $redirect_uri redirect URI of the request.
 * @return bool
 */
function is_published_redirect( $client_id, $redirect_uri ) {
	if ( ! is_string( $redirect_uri ) || '' === $redirect_uri || ! is_mcp_client( $client_id ) ) {
		return false;
	}
	if ( is_known_client( $client_id ) ) {
		return known_client_redirect_ok( $redirect_uri, $client_id );
	}
	$document = build_client_document();
	$uris     = isset( $document['redirect_uris'] ) ? (array) $document['redirect_uris'] : array();
	return in_array( $redirect_uri, $uris, true );
}
/**
 * Escape a string for use inside a double-quoted CSS string.
 *
 * @param string $text Text.
 * @return string
 */
function css_string( $text ) {
	return preg_replace_callback(
		'/[^A-Za-z0-9 .,()]/',
		static function ( $m ) {
			return '\\' . dechex( ord( $m[0] ) ) . ' ';
		},
		$text
	);
}
/**
 * CSS that replaces IndieAuth's "redirect URL does not match the client ID" warning with a neutral note. IndieAuth
 * has no filter for that template, so the warning is restyled instead of removed. It only applies on the IndieAuth
 * approval page, for an MCP client whose redirect URI the client document publishes. If IndieAuth changes its markup the
 * selector stops matching and the original warning shows again.
 *
 * @param string $client_id    client_id of the request.
 * @param string $redirect_uri redirect URI of the request.
 * @return string CSS, or '' when the warning must stay.
 */
function redirect_note_css( $client_id, $redirect_uri ) {
	if ( ! is_published_redirect( $client_id, $redirect_uri ) ) {
		return '';
	}
	$host = wp_parse_url( $redirect_uri, PHP_URL_HOST );
	$note = sprintf(
		/* translators: %s: host name of the redirect URI, such as 127.0.0.1 */
		__( 'Returns to the MCP server on this computer (%s).', 'accuweaver-wp-mcp' ),
		is_string( $host ) ? $host : ''
	);
	return '.notices > p.notice.redirect > strong{display:none}'
		. '.notices > p.notice.redirect{border-left-color:#72aee6}'
		. '.notices > p.notice.redirect::after{content:"' . css_string( $note ) . '"}';
}
/**
 * login_head callback: print the note CSS on the IndieAuth approval page only.
 */
function redirect_note_styles() {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( ! isset( $_GET['action'], $_GET['client_id'], $_GET['redirect_to'] ) || 'indieauth' !== $_GET['action'] ) {
		return;
	}
	$css = redirect_note_css(
		esc_url_raw( wp_unslash( $_GET['client_id'] ) ),
		wp_unslash( $_GET['redirect_to'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared exactly with the published redirect URIs in redirect_note_css(); sanitizing could change the URL.
	);
	// phpcs:enable
	if ( '' !== $css ) {
		echo '<style id="accuweaver-mcp-redirect-note">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Built from fixed selectors and a CSS-escaped string.
	}
}
