<?php
/**
 * Auth module of the plugin. Auth glue for a remote MCP endpoint that MCP clients (Kiro, GitHub Copilot, VS Code) sign in to natively with
 * OAuth: protected resource metadata (RFC 9728), the 401 challenge, the MCP-client and scope check, the loopback
 * redirect filter and forced re-authentication. IndieAuth sits behind this file; a later own authorization
 * server replaces IndieAuth here and nowhere else. Code outside this file calls mcp_authorize() and never IndieAuth.
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth;

defined( 'ABSPATH' ) || exit;

const MCP_API_VERSION  = 1;
const MCP_ROUTE        = '/mcp';
const MCP_REQUIRED     = 'read';
const MCP_SCOPES       = array( 'read', 'create', 'update', 'delete' );
const FORCE_REAUTH_OPT = 'accuweaver_mcp_force_reauth';
const REFRESH_DAYS_OPT = 'accuweaver_mcp_refresh_days';
const DEFAULT_REFRESH_DAYS = 30;
const MIN_REFRESH_DAYS = 1;
const MAX_REFRESH_DAYS = 90;
const FRESH_PARAM      = 'awmcp_fresh';
const FRESH_LIFETIME   = 5 * MINUTE_IN_SECONDS;
const WELL_KNOWN_PRM   = '/.well-known/oauth-protected-resource';

/**
 * URL of the MCP endpoint.
 *
 * @return string
 */
function mcp_route_url() {
	return rest_url( trim( REST_NAMESPACE . MCP_ROUTE, '/' ) );
}

/**
 * Path of the MCP endpoint, for example /wp-json/accuweaver-mcp/v1/mcp.
 *
 * @return string
 */
function mcp_route_path() {
	$parts = wp_parse_url( mcp_route_url() );
	return is_array( $parts ) && ! empty( $parts['path'] ) ? $parts['path'] : '';
}

/**
 * URL of the protected resource metadata document (RFC 9728 well-known form).
 *
 * @return string
 */
function prm_url() {
	$parts = wp_parse_url( mcp_route_url() );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
		. WELL_KNOWN_PRM . mcp_route_path();
}

/**
 * The protected resource metadata document.
 *
 * @return array
 */
function prm_document() {
	return array(
		'resource'                 => mcp_route_url(),
		'authorization_servers'    => array( \IndieAuth\indieauth_get_issuer() ),
		'scopes_supported'         => MCP_SCOPES,
		'bearer_methods_supported' => array( 'header' ),
	);
}

/**
 * Document for a request path, or null when the path is not one of ours.
 *
 * @param string $path Request path without the query string.
 * @return array|null
 */
function well_known_document( $path ) {
	return untrailingslashit( (string) $path ) === untrailingslashit( WELL_KNOWN_PRM . mcp_route_path() ) ? prm_document() : null;
}

/**
 * Serve the well-known document early (init), so no rewrite rule or plugin redirect gets in the way.
 */
function serve_well_known() {
	if ( empty( $_SERVER['REQUEST_URI'] ) || ! indieauth_active() ) {
		return;
	}
	$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security -- Only compared with a fixed path.
	$doc  = is_string( $path ) ? well_known_document( $path ) : null;
	if ( null === $doc ) {
		return;
	}
	status_header( 200 );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	header( 'Access-Control-Allow-Origin: *' );
	echo wp_json_encode( $doc, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}

/**
 * Route returning the same metadata, for clients that cannot use the well-known path.
 *
 * @return \WP_REST_Response
 */
function prm_response() {
	return new \WP_REST_Response( prm_document(), 200, array( 'Cache-Control' => 'no-store' ) );
}

/**
 * Register the metadata route.
 */
function register_resource_routes() {
	register_rest_route(
		REST_NAMESPACE,
		'/resource-metadata',
		array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\prm_response',
			// Public by design: RFC 9728 protected resource metadata must be readable without a token.
			'permission_callback' => '__return_true',
		)
	);
}

/**
 * The WWW-Authenticate challenge value. With $missing set it is the insufficient_scope form (403).
 *
 * @param string $missing Missing scopes joined by a space, or '' for the 401 form.
 * @return string
 */
function challenge_header( $missing = '' ) {
	if ( '' !== $missing ) {
		return 'Bearer error="insufficient_scope", scope="' . $missing . '", resource_metadata="' . prm_url() . '"';
	}
	return 'Bearer resource_metadata="' . prm_url() . '", scope="' . implode( ' ', MCP_SCOPES ) . '"';
}
/**
 * Scopes missing for the current request, set by mcp_authorize() and read by unauthorized_header().
 *
 * @param string|null $set Value to store, or null to read.
 * @return string
 */
function insufficient_scope_state( $set = null ) {
	static $missing = '';
	if ( null !== $set ) {
		$missing = $set;
	}
	return $missing;
}
/**
 * rest_post_dispatch filter: add the challenge to every 401 on the MCP route, including the errors IndieAuth
 * raises for a bad or expired token before the permission callback runs. A 403 for missing scopes gets the
 * insufficient_scope form.
 *
 * @param mixed            $result  Response.
 * @param \WP_REST_Server  $server  Server.
 * @param \WP_REST_Request $request Request.
 * @return mixed
 */
function unauthorized_header( $result, $server, $request ) {
	if ( ! is_object( $result ) || ! method_exists( $result, 'get_status' ) || ! is_object( $request )
		|| '/' . REST_NAMESPACE . MCP_ROUTE !== $request->get_route() ) {
		return $result;
	}
	$status = (int) $result->get_status();
	if ( 401 === $status ) {
		$result->header( 'WWW-Authenticate', challenge_header() );
		$result->header( 'Cache-Control', 'no-store' );
	} elseif ( 403 === $status && '' !== insufficient_scope_state() ) {
		$result->header( 'WWW-Authenticate', challenge_header( insufficient_scope_state() ) );
		$result->header( 'Cache-Control', 'no-store' );
		insufficient_scope_state( '' );
	}
	return $result;
}
/**
 * rest_pre_dispatch filter: answer GET and DELETE on the MCP route with 405 and Allow: POST, before any auth check.
 * The endpoint is stateless request/response and offers no SSE stream (MCP Streamable HTTP allows 405 for that), so a
 * client probing for a stream is not sent a 401 challenge that could start a second OAuth flow.
 *
 * @param mixed            $result  Result so far (null to continue).
 * @param \WP_REST_Server  $server  Server.
 * @param \WP_REST_Request $request Request.
 * @return mixed
 */
function method_not_allowed( $result, $server = null, $request = null ) {
	if ( null !== $result || ! is_object( $request ) || '/' . REST_NAMESPACE . MCP_ROUTE !== $request->get_route()
		|| ! in_array( strtoupper( (string) $request->get_method() ), array( 'GET', 'DELETE' ), true ) ) {
		return $result;
	}
	return new \WP_REST_Response(
		array(
			'code'    => 'method_not_allowed',
			'message' => __( 'This endpoint accepts POST only.', 'accuweaver-wp-mcp' ),
		),
		405,
		array(
			'Allow'         => 'POST',
			'Cache-Control' => 'no-store',
		)
	);
}
/**
 * Authorize the current request: 401 without a user, 403 for a token of a non-MCP client, 403 insufficient_scope
 * when the token lacks one of the scopes (read is always required). Returns true when allowed.
 *
 * @param string[] $scopes Required scopes.
 * @return true|\WP_Error
 */
function mcp_authorize( array $scopes = array( 'read' ) ) {
	insufficient_scope_state( '' );
	if ( ! is_user_logged_in() ) {
		return new \WP_Error( 'unauthorized', __( 'Authentication required.', 'accuweaver-wp-mcp' ), array( 'status' => 401 ) );
	}
	if ( ! is_mcp_client_any_host( \IndieAuth\indieauth_get_client_id() ) ) {
		return new \WP_Error( 'forbidden', __( 'This endpoint accepts tokens of the MCP client only.', 'accuweaver-wp-mcp' ), array( 'status' => 403 ) );
	}
	$needed  = array_values( array_unique( array_merge( array( MCP_REQUIRED ), $scopes ) ) );
	$missing = array_values( array_diff( $needed, (array) \IndieAuth\indieauth_get_scopes() ) );
	if ( $missing ) {
		$list = implode( ' ', $missing );
		insufficient_scope_state( $list );
		return new \WP_Error(
			'insufficient_scope',
			__( 'The token lacks a required scope.', 'accuweaver-wp-mcp' ),
			array(
				'status' => 403,
				'scope'  => $list,
			)
		);
	}
	return true;
}
/**
 * Permission check for the MCP route.
 *
 * @param \WP_REST_Request $request Request.
 * @return true|\WP_Error
 */
function mcp_permission( $request = null ) {
	return mcp_authorize( array( MCP_REQUIRED ) );
}
/**
 * indieauth_verify_redirect_uri filter: for MCP clients also accept a loopback redirect on any port from 1024
 * (RFC 8252 section 7.3), path /callback or /oauth/callback, no query or fragment. Only raises false to true.
 *
 * @param bool   $valid        Result so far.
 * @param string $redirect_uri Redirect URI.
 * @param string $client_id    Client ID.
 * @return bool
 */
function filter_redirect_uri( $valid, $redirect_uri = '', $client_id = '' ) {
	if ( $valid || ! is_string( $redirect_uri ) || ! is_mcp_client( $client_id ) ) {
		return $valid;
	}
	if ( is_known_client( $client_id ) ) {
		return known_client_redirect_ok( $redirect_uri, $client_id );
	}
	return loopback_redirect_ok( $redirect_uri, array( '/callback', '/oauth/callback' ) );
}
/**
 * Whether a redirect URI is an http loopback URI on a port 1024-65535 with one of the paths, no query or fragment.
 *
 * @param string   $redirect_uri Redirect URI.
 * @param string[] $paths        Allowed paths.
 * @return bool
 */
function loopback_redirect_ok( $redirect_uri, array $paths ) {
	// A bare "?" or "#" sets no query or fragment key on PHP 7.4, so check the raw string too.
	if ( false !== strpbrk( $redirect_uri, '?#' ) ) {
		return false;
	}
	$parts = wp_parse_url( $redirect_uri );
	if ( ! is_array( $parts ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return false;
	}
	$port = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
	return 'http' === ( $parts['scheme'] ?? '' ) && in_array( $parts['host'] ?? '', array( '127.0.0.1', 'localhost' ), true )
		&& $port >= 1024 && $port <= 65535 && in_array( $parts['path'] ?? '', $paths, true );
}
/**
 * Loopback redirect paths per known client. Published exact redirects (github-app://oauth/callback,
 * https://vscode.dev/redirect) are accepted by IndieAuth itself and need no entry here.
 *
 * @return array<string,string[]>
 */
function known_client_redirect_paths() {
	return array(
		KIRO_CLIENT_ID    => array( '/oauth/callback', '/kiro-mcp/oauth/callback' ),
		VSCODE_CLIENT_ID  => array( '/' ),
		COPILOT_CLIENT_ID => array( '/', '/callback' ),
	);
}
/**
 * Redirect check for known third-party clients: loopback, port 1024-65535, the paths listed for that client. A known
 * client without an entry (added through the filter) gets no loopback redirects from this rule.
 *
 * @param string $redirect_uri Redirect URI.
 * @param string $client_id    Client ID.
 * @return bool
 */
function known_client_redirect_ok( $redirect_uri, $client_id = '' ) {
	$map   = known_client_redirect_paths();
	$paths = $map[ normalize_client_id( $client_id ) ] ?? array();
	return $paths && loopback_redirect_ok( (string) $redirect_uri, $paths );
}
/**
 * The scopes a known client may be granted: the requested ones that are in KIRO_SCOPES. Never users. Input that is
 * not a string or a list of strings counts as nothing requested.
 *
 * @param mixed $requested Space-separated string, or list of scopes.
 * @param bool  $fallback  Use all of KIRO_SCOPES when none of the requested scopes remain.
 * @return string[]
 */
function known_client_scopes( $requested, $fallback ) {
	if ( is_string( $requested ) ) {
		$requested = explode( ' ', $requested );
	} elseif ( ! is_array( $requested ) ) {
		$requested = array();
	}
	$kept = array_values( array_intersect( KIRO_SCOPES, array_filter( $requested, 'is_string' ) ) );
	return $kept || ! $fallback ? $kept : KIRO_SCOPES;
}
/**
 * login_form_indieauth hook (priority 3, before the re-auth redirect copies the query): apply the Kiro scope set on
 * the wp-login consent step, which reads scope from the request without passing through the REST route. GET offers
 * (all four when none remain), the consent POST grants (only what is in the set).
 */
function restrict_known_client_scope() {
	// phpcs:disable WordPress.Security.NonceVerification -- Only narrows the scope; the consent nonce is checked by IndieAuth.
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( 'GET' === $method && isset( $_GET['client_id'] ) && is_string( $_GET['client_id'] ) && is_known_client( esc_url_raw( wp_unslash( $_GET['client_id'] ) ) ) ) {
		$_GET['scope'] = implode( ' ', known_client_scopes( isset( $_GET['scope'] ) ? sanitize_text_field( wp_unslash( $_GET['scope'] ) ) : '', true ) );
	} elseif ( 'POST' === $method && isset( $_POST['client_id'] ) && is_string( $_POST['client_id'] ) && is_known_client( esc_url_raw( wp_unslash( $_POST['client_id'] ) ) ) ) {
		$_POST['scope'] = known_client_scopes( isset( $_POST['scope'] ) ? map_deep( wp_unslash( $_POST['scope'] ), 'sanitize_text_field' ) : array(), false );
	}
	// phpcs:enable
}
/**
 * rest_pre_dispatch filter: for a known client on the IndieAuth authorize route, keep the requested scopes this
 * plugin grants (read create update delete) and replace everything else with that default set. Never grants users.
 *
 * @param mixed            $result  Pre-dispatch result.
 * @param \WP_REST_Server  $server  Server.
 * @param \WP_REST_Request $request Request.
 * @return mixed
 */
function map_known_client_scope( $result, $server = null, $request = null ) {
	if ( ! is_object( $request ) || '/indieauth/1.0/auth' !== $request->get_route() || ! is_known_client( $request->get_param( 'client_id' ) ) ) {
		return $result;
	}
	$request->set_param( 'scope', implode( ' ', known_client_scopes( $request->get_param( 'scope' ), true ) ) );
	return $result;
}
/**
 * Whether sign-in is forced for MCP clients. On unless the option is 0 (or the filter says no).
 *
 * @return bool
 */
function force_reauth_enabled() {
	$value = get_option( FORCE_REAUTH_OPT, '1' );
	$on    = ! in_array( $value, array( '0', 0, false, '' ), true );
	/**
	 * Filters whether an MCP client authorize request forces a fresh WordPress sign-in.
	 *
	 * @param bool $on Default true.
	 */
	return (bool) apply_filters( 'accuweaver_mcp_force_reauth', $on );
}

/**
 * Sanitize callback of the setting.
 *
 * @param mixed $value Posted value.
 * @return int
 */
function sanitize_force_reauth( $value ) {
	return empty( $value ) || '0' === $value ? 0 : 1;
}

/**
 * Register the setting.
 */
function register_reauth_setting() {
	register_setting(
		'accuweaver_mcp_settings',
		FORCE_REAUTH_OPT,
		array(
			'type'              => 'integer',
			'default'           => 1,
			'sanitize_callback' => __NAMESPACE__ . '\sanitize_force_reauth',
		)
	);
}

/**
 * Clamp a number of days to the allowed range. Anything that is not a number gives the default.
 *
 * @param mixed $value Days.
 * @return int
 */
function clamp_refresh_days( $value ) {
	if ( ! is_numeric( $value ) ) {
		return DEFAULT_REFRESH_DAYS;
	}
	return max( MIN_REFRESH_DAYS, min( MAX_REFRESH_DAYS, (int) $value ) );
}
/**
 * The refresh token idle limit in days: the saved setting, or 30, always within 1 to 90.
 *
 * @return int
 */
function refresh_days() {
	return clamp_refresh_days( get_option( REFRESH_DAYS_OPT, DEFAULT_REFRESH_DAYS ) );
}
/**
 * Sanitize callback of the refresh days setting.
 *
 * @param mixed $value Posted value.
 * @return int
 */
function sanitize_refresh_days( $value ) {
	return clamp_refresh_days( $value );
}
/**
 * Register the refresh days setting.
 */
function register_refresh_days_setting() {
	register_setting(
		'accuweaver_mcp_settings',
		REFRESH_DAYS_OPT,
		array(
			'type'              => 'integer',
			'default'           => DEFAULT_REFRESH_DAYS,
			'sanitize_callback' => __NAMESPACE__ . '\sanitize_refresh_days',
		)
	);
}
/**
 * Filter callback for indieauth_refresh_expires_in: the setting of this plugin in seconds, whatever was saved in the
 * IndieAuth option. IndieAuth then keeps the result between the access lifetime plus 5 minutes and 90 days.
 *
 * @param mixed $value      Value so far (ignored).
 * @param int   $expires_in Access token lifetime (unused).
 * @return int
 */
function managed_refresh_expires_in( $value = 0, $expires_in = 0 ) {
	return refresh_days() * DAY_IN_SECONDS;
}
/**
 * Filter callback for indieauth_refresh_expires_in_managed: locks the IndieAuth settings field and says why.
 *
 * @param string|false $message Message so far (ignored).
 * @return string
 */
function refresh_managed_message( $message = false ) {
	return sprintf(
		/* translators: %d: refresh idle limit in days */
		__( 'Managed by AccuWeaver WP MCP: set under Settings, MCP Setup (currently %d days). A value saved here is ignored.', 'accuweaver-wp-mcp' ),
		refresh_days()
	);
}
/**
 * Hint that an authorize request already went through a fresh sign-in: expiry.hmac. It grants nothing else.
 *
 * @param string   $client_id Client ID of the request.
 * @param string   $state     State of the request.
 * @param int|null $now       Time, for tests.
 * @return string
 */
function fresh_token( $client_id, $state, $now = null ) {
	$expiry = ( null === $now ? time() : $now ) + FRESH_LIFETIME;
	return $expiry . '.' . wp_hash( $client_id . '|' . $state . '|' . $expiry );
}

/**
 * Whether a fresh token is valid for this request.
 *
 * @param mixed    $token     Value of the parameter.
 * @param string   $client_id Client ID of the request.
 * @param string   $state     State of the request.
 * @param int|null $now       Time, for tests.
 * @return bool
 */
function valid_fresh_token( $token, $client_id, $state, $now = null ) {
	if ( ! is_string( $token ) || ! preg_match( '/^([0-9]{1,12})\.([0-9a-f]+)$/', $token, $m ) ) {
		return false;
	}
	if ( (int) $m[1] < ( null === $now ? time() : $now ) ) {
		return false;
	}
	return hash_equals( wp_hash( $client_id . '|' . $state . '|' . $m[1] ), $m[2] );
}

/**
 * Where to send an MCP authorize request that has no fresh sign-in yet, or null when it may continue.
 * A logged-out user is sent to the login form with the fresh parameter too, so one sign-in is enough.
 *
 * @param string $method HTTP method.
 * @param array  $query  Query parameters (unslashed).
 * @return string|null
 */
function reauth_redirect_url( $method, array $query ) {
	if ( 'GET' !== $method || ! force_reauth_enabled() || empty( $query['client_id'] ) || ! is_string( $query['client_id'] ) ) {
		return null;
	}
	$client_id = esc_url_raw( $query['client_id'] );
	if ( ! is_mcp_client( $client_id ) ) {
		return null;
	}
	$state = isset( $query['state'] ) && is_string( $query['state'] ) ? $query['state'] : '';
	if ( valid_fresh_token( $query[ FRESH_PARAM ] ?? null, $client_id, $state ) ) {
		return null;
	}
	unset( $query[ FRESH_PARAM ] );
	$query[ FRESH_PARAM ] = fresh_token( $client_id, $state );
	$return               = add_query_arg( $query, wp_login_url() );
	return wp_login_url( $return, is_user_logged_in() );
}

/**
 * login_form_indieauth hook (priority 5, before IndieAuth's handler): force a fresh sign-in for MCP clients.
 */
function force_reauth() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	$url    = reauth_redirect_url( $method, (array) wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification -- The hint is HMAC protected and grants nothing.
	if ( null !== $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
/**
 * Whether a consent POST carries a missing or invalid IndieAuth nonce. Only a logged-in POST counts: a logged-out
 * request is sent to the login form by IndieAuth.
 *
 * @param string $method HTTP method.
 * @param array  $post   POST parameters (unslashed).
 * @return bool
 */
function consent_nonce_failed( $method, array $post ) {
	if ( 'POST' !== $method || ! is_user_logged_in() ) {
		return false;
	}
	$nonce = isset( $post['_wpnonce'] ) && is_string( $post['_wpnonce'] ) ? sanitize_text_field( $post['_wpnonce'] ) : '';
	return '' === $nonce || ! wp_verify_nonce( $nonce, 'indieauth_authorize' );
}
/**
 * login_form_indieauth hook (priority 5, before IndieAuth's handler): answer a failed consent nonce with a 403 page.
 * IndieAuth answers it with a 500, which a CDN can replace with a maintenance page. Two sign-in tabs trigger it,
 * because the second sign-in replaces the session the first tab's form was made for.
 */
function consent_nonce_check() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	if ( consent_nonce_failed( $method, (array) wp_unslash( $_POST ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- This is the nonce check.
		wp_die(
			esc_html__( 'This sign-in page has expired, most likely because the sign-in was started twice or you signed in again in another tab. Close this tab and click Authenticate in your MCP client once more.', 'accuweaver-wp-mcp' ),
			esc_html__( 'Sign-in expired', 'accuweaver-wp-mcp' ),
			array( 'response' => 403 )
		);
	}
}
