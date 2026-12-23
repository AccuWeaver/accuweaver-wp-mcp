<?php
/**
 * Auth glue for a remote MCP endpoint that MCP clients (Kiro) sign in to natively with OAuth:
 * protected resource metadata (RFC 9728), the 401 challenge, the MCP-client and scope check, the loopback
 * redirect filter and forced re-authentication.
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth;

defined( 'ABSPATH' ) || exit;

const MCP_ROUTE        = '/mcp';
const MCP_REQUIRED     = 'read';
const FORCE_REAUTH_OPT = 'accuweaver_mcp_force_reauth';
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
		'scopes_supported'         => array( 'read', 'create', 'update', 'delete' ),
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
			'permission_callback' => '__return_true',
		)
	);
}

/**
 * The WWW-Authenticate challenge value.
 *
 * @return string
 */
function challenge_header() {
	return 'Bearer resource_metadata="' . prm_url() . '", scope="' . MCP_REQUIRED . '"';
}

/**
 * rest_post_dispatch filter: add the challenge to every 401 on the MCP route, including the errors IndieAuth
 * raises for a bad or expired token before the permission callback runs.
 *
 * @param mixed            $result  Response.
 * @param \WP_REST_Server  $server  Server.
 * @param \WP_REST_Request $request Request.
 * @return mixed
 */
function unauthorized_header( $result, $server, $request ) {
	if ( is_object( $result ) && method_exists( $result, 'get_status' ) && 401 === (int) $result->get_status()
		&& is_object( $request ) && '/' . REST_NAMESPACE . MCP_ROUTE === $request->get_route() ) {
		$result->header( 'WWW-Authenticate', challenge_header() );
		$result->header( 'Cache-Control', 'no-store' );
	}
	return $result;
}

/**
 * Permission check for the MCP route: 401 without a user, 403 for a token of a non-MCP client or without the
 * read scope.
 *
 * @param \WP_REST_Request $request Request.
 * @return true|\WP_Error
 */
function mcp_permission( $request = null ) {
	if ( ! is_user_logged_in() ) {
		return new \WP_Error( 'unauthorized', __( 'Authentication required.', 'accuweaver-mcp-auth' ), array( 'status' => 401 ) );
	}
	if ( ! is_mcp_client_any_host( \IndieAuth\indieauth_get_client_id() ) ) {
		return new \WP_Error( 'forbidden', __( 'This endpoint accepts tokens of the MCP client only.', 'accuweaver-mcp-auth' ), array( 'status' => 403 ) );
	}
	if ( ! in_array( MCP_REQUIRED, (array) \IndieAuth\indieauth_get_scopes(), true ) ) {
		return new \WP_Error( 'insufficient_scope', __( 'The token needs the read scope.', 'accuweaver-mcp-auth' ), array( 'status' => 403 ) );
	}
	return true;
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
	$parts = wp_parse_url( $redirect_uri );
	if ( ! is_array( $parts ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return $valid;
	}
	$port = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
	if ( 'http' === ( $parts['scheme'] ?? '' ) && in_array( $parts['host'] ?? '', array( '127.0.0.1', 'localhost' ), true )
		&& $port >= 1024 && $port <= 65535 && in_array( $parts['path'] ?? '', array( '/callback', '/oauth/callback' ), true ) ) {
		return true;
	}
	return $valid;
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
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';
	$url    = reauth_redirect_url( $method, (array) wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification -- The hint is HMAC protected and grants nothing.
	if ( null !== $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
