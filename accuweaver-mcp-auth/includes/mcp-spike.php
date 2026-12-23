<?php
/**
 * SPIKE ONLY, replaced by the accuweaver-mcp plugin: a stub MCP endpoint (minimal JSON-RPC over POST) with one
 * tool, so the Kiro-native OAuth flow can be tested end to end. Auth is in mcp-resource.php.
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Register the stub MCP route.
 */
function register_spike_route() {
	register_rest_route(
		REST_NAMESPACE,
		MCP_ROUTE,
		array(
			array(
				'methods'             => 'POST',
				'callback'            => __NAMESPACE__ . '\spike_post',
				'permission_callback' => __NAMESPACE__ . '\mcp_permission',
			),
			array(
				'methods'             => 'GET',
				'callback'            => __NAMESPACE__ . '\spike_get',
				'permission_callback' => __NAMESPACE__ . '\mcp_permission',
			),
		)
	);
}

/**
 * GET is not supported (no SSE stream).
 *
 * @return \WP_Error
 */
function spike_get() {
	return new \WP_Error( 'method_not_allowed', 'Use POST.', array( 'status' => 405 ) );
}

/**
 * POST handler.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response
 */
function spike_post( $request ) {
	$out = rpc_handle( (string) $request->get_body() );
	return new \WP_REST_Response( $out['body'], $out['status'], array( 'Cache-Control' => 'no-store' ) );
}

/**
 * The whoami tool result: who the token maps to. Never includes the token.
 *
 * @return array
 */
function tool_whoami() {
	$user = wp_get_current_user();
	return array(
		'user_login' => (string) $user->user_login,
		'user_id'    => (int) $user->ID,
		'scopes'     => array_values( (array) \IndieAuth\indieauth_get_scopes() ),
	);
}

/**
 * JSON-RPC error body.
 *
 * @param mixed  $id      Request id.
 * @param int    $code    Error code.
 * @param string $message Message.
 * @return array
 */
function rpc_error( $id, $code, $message ) {
	return array(
		'jsonrpc' => '2.0',
		'id'      => $id,
		'error'   => array(
			'code'    => $code,
			'message' => $message,
		),
	);
}

/**
 * Handle one JSON-RPC message.
 *
 * @param string $raw Request body.
 * @return array{status:int,body:mixed} Body is null for a notification.
 */
function rpc_handle( $raw ) {
	$msg = json_decode( $raw, true );
	if ( ! is_array( $msg ) || isset( $msg[0] ) || ! isset( $msg['method'] ) || ! is_string( $msg['method'] ) ) {
		return array(
			'status' => 200,
			'body'   => rpc_error( is_array( $msg ) && isset( $msg['id'] ) ? $msg['id'] : null, null === $msg ? -32700 : -32600, null === $msg ? 'Parse error' : 'Invalid request' ),
		);
	}
	$id     = $msg['id'] ?? null;
	$method = $msg['method'];
	if ( 0 === strpos( $method, 'notifications/' ) ) {
		return array(
			'status' => 202,
			'body'   => null,
		);
	}
	$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();
	switch ( $method ) {
		case 'initialize':
			$asked  = isset( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';
			$result = array(
				'protocolVersion' => in_array( $asked, array( '2025-06-18', '2025-11-25' ), true ) ? $asked : '2025-06-18',
				'capabilities'    => array( 'tools' => new \stdClass() ),
				'serverInfo'      => array(
					'name'    => 'accuweaver-mcp-spike',
					'version' => '0.4.0',
				),
			);
			break;
		case 'ping':
			$result = new \stdClass();
			break;
		case 'tools/list':
			$result = array(
				'tools' => array(
					array(
						'name'        => 'whoami',
						'description' => 'Returns the WordPress user the access token maps to, and the token scopes.',
						'inputSchema' => array(
							'type'       => 'object',
							'properties' => new \stdClass(),
						),
					),
				),
			);
			break;
		case 'tools/call':
			if ( 'whoami' !== ( $params['name'] ?? '' ) ) {
				return array(
					'status' => 200,
					'body'   => rpc_error( $id, -32602, 'Unknown tool' ),
				);
			}
			$result = array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => wp_json_encode( tool_whoami() ),
					),
				),
			);
			break;
		default:
			return array(
				'status' => 200,
				'body'   => rpc_error( $id, -32601, 'Method not found' ),
			);
	}
	return array(
		'status' => 200,
		'body'   => array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		),
	);
}
