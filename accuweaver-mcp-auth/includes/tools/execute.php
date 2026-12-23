<?php
/**
 * Runs a tool: maps the input to an internal REST call, dispatches it as the current user and shapes the result.
 * Core REST controllers and IndieAuth's scope-to-capability filtering still apply.
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth\Tools;
defined( 'ABSPATH' ) || exit;
/**
 * Fill in the schema defaults the input lacks (core validates the input but does not apply per-property defaults).
 *
 * @param array $def   Definition.
 * @param array $input Input.
 * @return array
 */
function apply_defaults( array $def, array $input ) {
	foreach ( $def['input_schema']['properties'] as $field => $schema ) {
		if ( ! array_key_exists( $field, $input ) && array_key_exists( 'default', $schema ) ) {
			$input[ $field ] = $schema['default'];
		}
	}
	return $input;
}
/**
 * The internal REST request of a tool: method, route and params.
 *
 * @param array $def   Definition.
 * @param array $input Input with defaults applied.
 * @return array{method:string,route:string,params:array}
 */
function build_request( array $def, array $input ) {
	$route = preg_replace_callback(
		'/\{([A-Za-z]+)\}/',
		static function ( $m ) use ( $input ) {
			return rawurlencode( (string) ( $input[ $m[1] ] ?? '' ) );
		},
		$def['route']
	);
	$params = $def['fixed'] ?? array();
	foreach ( $def['map'] as $field => $spec ) {
		if ( ! array_key_exists( $field, $input ) || null === $input[ $field ] ) {
			continue;
		}
		list( $param, $mode ) = $spec;
		$value                = $input[ $field ];
		if ( 'truthy' === $mode && ! $value ) {
			continue;
		}
		$params[ $param ] = 'join' === $mode && is_array( $value ) ? implode( ',', $value ) : $value;
	}
	return array(
		'method' => $def['method'],
		'route'  => $route,
		'params' => $params,
	);
}
/**
 * Whether the destructive gate applies to this call.
 *
 * @param array $def   Definition.
 * @param array $input Input.
 * @return bool
 */
function is_destructive( array $def, array $input ) {
	return is_callable( $def['destructive'] ) ? (bool) call_user_func( $def['destructive'], $input ) : (bool) $def['destructive'];
}
/**
 * Message of the destructive gate, per tool.
 *
 * @param string $key Tool key.
 * @return string
 */
function destructive_message( $key ) {
	$what = array(
		'delete-user'     => 'Deleting a user is blocked.',
		'delete-category' => 'Deleting a category is blocked.',
		'delete-post'     => 'Force-deleting a post permanently bypasses the Trash and is blocked.',
	);
	$tail = 'delete-post' === $key ? ' You can still move the post to Trash by calling delete-post without force.' : '';
	return 'Destructive operations are disabled. ' . ( $what[ $key ] ?? 'This action is blocked.' )
		. ' To enable destructive operations, return true from the accuweaver_mcp_allow_destructive filter on the WordPress site.' . $tail;
}
/**
 * Execute a tool.
 *
 * @param string $key   Tool key.
 * @param mixed  $input Validated input.
 * @return array|\WP_Error Fields for the client, or a tool error.
 */
function execute( $key, $input = null ) {
	$defs = registry();
	if ( ! isset( $defs[ $key ] ) ) {
		return new \WP_Error( 'unknown_tool', __( 'Unknown tool.', 'accuweaver-mcp-auth' ), array( 'status' => 404 ) );
	}
	$def   = $defs[ $key ];
	$input = apply_defaults( $def, is_array( $input ) ? $input : array() );
	if ( is_destructive( $def, $input ) && ! apply_filters( 'accuweaver_mcp_allow_destructive', false, $key ) ) {
		return new \WP_Error( 'destructive_disabled', destructive_message( $key ), array( 'status' => 403 ) );
	}
	$req = build_request( $def, $input );
	if ( 'POST' === $req['method'] && ! $req['params'] ) {
		return new \WP_Error( 'no_update_data', __( 'No update data provided. Please specify at least one field to update.', 'accuweaver-mcp-auth' ), array( 'status' => 400 ) );
	}
	$request = new \WP_REST_Request( $req['method'], $req['route'] );
	if ( 'POST' === $req['method'] ) {
		$request->set_body_params( $req['params'] );
	} else {
		$request->set_query_params( $req['params'] );
	}
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		return rest_error_to_wp_error( $def['label'], $response );
	}
	return call_user_func( $def['shape'], $response->get_data(), $input );
}
/**
 * Turn a failed internal REST response into a tool error. 401 and 403 say that the user or the token's scope
 * does not allow the action. Only the sanitized message, status and code are used, never the response data.
 *
 * @param string            $label    Tool label.
 * @param \WP_REST_Response $response Error response.
 * @return \WP_Error
 */
function rest_error_to_wp_error( $label, $response ) {
	$error   = $response->as_error();
	$status  = (int) $response->get_status();
	$code    = (string) $error->get_error_code();
	$message = (string) $error->get_error_message();
	if ( in_array( $status, array( 401, 403 ), true ) ) {
		$text = sprintf( '%s: %s (status %d, %s). %s The logged-in WordPress user or the granted OAuth scope does not allow this action.', $label, 401 === $status ? 'not authorized' : 'permission denied', $status, $code, $message );
	} else {
		$text = sprintf( '%s: %s', $label, $message );
	}
	return new \WP_Error( 'tool_failed', $text, array( 'status' => $status ) );
}
