<?php
/**
 * Access rules of the tools. Auth is asked only through \AccuWeaver\McpAuth\mcp_authorize().
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth\Tools;
defined( 'ABSPATH' ) || exit;
/**
 * Whether a tool may run for the current request: authorization and scopes first, then the pre-flight capability.
 * A denial that only WordPress knows after dispatch is a tool error, not a 403.
 *
 * @param string $key   Tool key, for example get-users.
 * @param mixed  $input Tool input (not yet validated when called from the transport).
 * @return true|\WP_Error
 */
function access( $key, $input = null ) {
	$defs = registry();
	if ( ! isset( $defs[ $key ] ) ) {
		return new \WP_Error( 'unknown_tool', __( 'Unknown tool.', 'accuweaver-mcp-auth' ), array( 'status' => 404 ) );
	}
	$def  = $defs[ $key ];
	$auth = \AccuWeaver\McpAuth\mcp_authorize( $def['scopes'] );
	if ( is_wp_error( $auth ) ) {
		return $auth;
	}
	if ( is_callable( $def['cap'] ) ) {
		$cap = call_user_func( $def['cap'], is_array( $input ) ? $input : array() );
		if ( is_array( $cap ) && ! current_user_can( ...$cap ) ) {
			return new \WP_Error( 'forbidden', __( 'Your WordPress user may not do this.', 'accuweaver-mcp-auth' ), array( 'status' => 403 ) );
		}
	}
	return true;
}
/**
 * Tool key of an MCP tool name (accuweaver-get-users gives get-users), or '' for a name that is not ours.
 *
 * @param mixed $name Tool name from a tools/call request.
 * @return string
 */
function key_from_tool_name( $name ) {
	$prefix = ABILITY_NAMESPACE . '-';
	if ( ! is_string( $name ) || 0 !== strpos( $name, $prefix ) ) {
		return '';
	}
	$key = substr( $name, strlen( $prefix ) );
	return isset( registry()[ $key ] ) ? $key : '';
}
/**
 * Transport permission callback (13th argument of create_server). Runs on every request: the MCP-client and read
 * check, then for each tools/call in the body (single or batch) the scope and capability check of that tool. Any
 * WP_Error is returned; the adapter turns it into false and WordPress answers 401 or 403, and the
 * rest_post_dispatch filter adds the insufficient_scope challenge. Unknown tool names pass, the adapter answers them.
 *
 * @param \WP_REST_Request|null $request Request.
 * @return true|\WP_Error
 */
function transport_permission( $request = null ) {
	$auth = \AccuWeaver\McpAuth\mcp_permission( $request );
	if ( is_wp_error( $auth ) ) {
		return $auth;
	}
	$body = is_object( $request ) && method_exists( $request, 'get_body' ) ? json_decode( (string) $request->get_body(), true ) : null;
	if ( ! is_array( $body ) ) {
		return true;
	}
	$messages = isset( $body['method'] ) ? array( $body ) : $body;
	foreach ( $messages as $message ) {
		if ( ! is_array( $message ) || 'tools/call' !== ( $message['method'] ?? '' ) || ! is_array( $message['params'] ?? null ) ) {
			continue;
		}
		$key = key_from_tool_name( $message['params']['name'] ?? null );
		if ( '' === $key ) {
			continue;
		}
		$args   = $message['params']['arguments'] ?? array();
		$result = access( $key, is_array( $args ) ? $args : array() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	return true;
}
