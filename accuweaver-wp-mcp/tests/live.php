<?php
/**
 * Live check inside WordPress: `wp eval-file wp-content/plugins/accuweaver-wp-mcp/tests/live.php`.
 * Runs the full MCP protocol in-process through the REST server (no HTTP, no real token): initialize, session,
 * tools/list, every tool against real WordPress, and the 401/403 cases. IndieAuth's response and scope filters are
 * faked for the MCP client id. Temporary users, posts, comments and categories are removed at the end. Prints only
 * PASS/FAIL lines.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
// wp eval-file runs this file inside a function, so bind the shared state to the global scope.
global $live_fail, $live_client, $live_scopes, $live_cleanup;
$live_fail    = 0;
$live_client  = '';
$live_scopes  = array();
$live_cleanup = array(
	'users'      => array(),
	'posts'      => array(),
	'categories' => array(),
);
function live_check( $name, $ok ) {
	global $live_fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	if ( ! $ok ) {
		++$live_fail;
	}
}
add_filter(
	'indieauth_response',
	static function ( $r ) {
		global $live_client;
		return '' === $live_client ? $r : array( 'client_id' => $live_client );
	},
	99
);
add_filter(
	'indieauth_scopes',
	static function ( $s ) {
		global $live_client, $live_scopes;
		return '' === $live_client ? $s : $live_scopes;
	},
	99
);
/**
 * Send one JSON-RPC message to the MCP route. Returns status, headers and the decoded body.
 */
function live_rpc( $method, $params = null, $session = '', $id = 1 ) {
	$body = array(
		'jsonrpc' => '2.0',
		'method'  => $method,
	);
	if ( null !== $id ) {
		$body['id'] = $id;
	}
	if ( null !== $params ) {
		$body['params'] = $params;
	}
	$req = new WP_REST_Request( 'POST', '/accuweaver-mcp/v1/mcp' );
	$req->set_header( 'Content-Type', 'application/json' );
	if ( '' !== $session ) {
		$req->set_header( 'Mcp-Session-Id', $session );
	}
	$req->set_body( wp_json_encode( $body ) );
	$server = rest_get_server();
	$resp   = $server->dispatch( $req );
	$resp   = apply_filters( 'rest_post_dispatch', rest_ensure_response( $resp ), $server, $req );
	return array(
		'status'  => $resp->get_status(),
		'headers' => $resp->get_headers(),
		'body'    => json_decode( wp_json_encode( $resp->get_data() ), true ),
	);
}
function live_session() {
	$r = live_rpc(
		'initialize',
		array(
			'protocolVersion' => '2025-06-18',
			'capabilities'    => new stdClass(),
			'clientInfo'      => array(
				'name'    => 'live',
				'version' => '1',
			),
		)
	);
	$sid = (string) ( $r['headers']['Mcp-Session-Id'] ?? '' );
	live_rpc( 'notifications/initialized', null, $sid, null );
	return array( $r, $sid );
}
/**
 * Call a tool. Returns array( isError, payload ), payload being structuredContent or the decoded text.
 */
function live_tool( $sid, $name, $args = array() ) {
	$r   = live_rpc(
		'tools/call',
		array(
			'name'      => 'accuweaver-' . $name,
			'arguments' => (object) $args,
		),
		$sid
	);
	$res = $r['body']['result'] ?? array();
	$out = $res['structuredContent'] ?? json_decode( (string) ( $res['content'][0]['text'] ?? '' ), true );
	if ( null === $out ) {
		$out = (string) ( $res['content'][0]['text'] ?? ( $r['body']['error']['message'] ?? '' ) );
	}
	return array( ! empty( $res['isError'] ) || isset( $r['body']['error'] ), $out, $r );
}
$suffix = wp_generate_password( 6, false, false );
$admin  = wp_insert_user(
	array(
		'user_login' => 'awmcp_live_admin_' . $suffix,
		'user_pass'  => wp_generate_password( 24 ),
		'user_email' => 'awmcp-live-admin-' . $suffix . '@example.invalid',
		'role'       => 'administrator',
	)
);
$sub    = wp_insert_user(
	array(
		'user_login' => 'awmcp_live_sub_' . $suffix,
		'user_pass'  => wp_generate_password( 24 ),
		'user_email' => 'awmcp-live-sub-' . $suffix . '@example.invalid',
		'role'       => 'subscriber',
	)
);
if ( is_wp_error( $admin ) || is_wp_error( $sub ) ) {
	echo "FAIL setup: could not create test users\n";
	exit( 1 );
}
$live_cleanup['users'] = array( $admin, $sub );
$all_scopes            = array( 'read', 'create', 'update', 'delete', 'users' );
$mcp_client            = \AccuWeaver\McpAuth\client_url();
$prm                   = \AccuWeaver\McpAuth\prm_url();
try {
	// Unauthenticated, non-MCP client.
	wp_set_current_user( 0 );
	$live_client = '';
	$r           = live_rpc( 'initialize', array( 'protocolVersion' => '2025-06-18' ) );
	live_check( 'unauthenticated: 401', 401 === $r['status'] );
	live_check( 'unauthenticated: challenge with resource_metadata and scope="read create update delete"', 'Bearer resource_metadata="' . $prm . '", scope="read create update delete"' === (string) ( $r['headers']['WWW-Authenticate'] ?? '' ) );
	wp_set_current_user( $admin );
	$live_client = 'https://micropub.example.org/';
	$live_scopes = $all_scopes;
	$r           = live_rpc( 'initialize', array( 'protocolVersion' => '2025-06-18' ) );
	live_check( 'non-MCP client: 403', 403 === $r['status'] );

	// Protocol.
	$live_client = $mcp_client;
	list( $init, $sid ) = live_session();
	live_check( 'initialize: 200 with a session id', 200 === $init['status'] && '' !== $sid );
	$list  = live_rpc( 'tools/list', null, $sid, 2 );
	$names = array_map(
		static function ( $t ) {
			return $t['name'];
		},
		$list['body']['result']['tools'] ?? array()
	);
	live_check( 'tools/list: 17 accuweaver-* tools', 17 === count( $names ) && 17 === count( preg_grep( '/^accuweaver-/', $names ) ) );
	$default = rest_do_request( new WP_REST_Request( 'POST', '/mcp/mcp-adapter-default-server' ) );
	live_check( 'default adapter server is not routed', 404 === $default->get_status() );

	// Tools against real WordPress.
	list( $err, $cat ) = live_tool( $sid, 'create-category', array( 'name' => 'awmcp live ' . $suffix ) );
	$cat_id            = (int) ( $cat['id'] ?? 0 );
	$live_cleanup['categories'][] = $cat_id;
	live_check( 'create-category', ! $err && $cat_id > 0 );
	list( $err, $g ) = live_tool( $sid, 'get-category', array( 'categoryId' => $cat_id ) );
	live_check( 'get-category', ! $err && $cat_id === (int) ( $g['id'] ?? 0 ) );
	list( $err, $g ) = live_tool( $sid, 'list-categories', array( 'search' => 'awmcp live ' . $suffix ) );
	live_check( 'list-categories', ! $err && 1 <= count( $g['categories'] ?? array() ) );
	list( $err, $g ) = live_tool( $sid, 'update-category', array( 'categoryId' => $cat_id, 'description' => 'updated' ) );
	live_check( 'update-category', ! $err && $cat_id === (int) ( $g['id'] ?? 0 ) && 'updated' === get_term( $cat_id )->description );
	list( $err, $post ) = live_tool( $sid, 'create-post', array( 'title' => 'awmcp live ' . $suffix, 'content' => 'body', 'status' => 'publish', 'categories' => array( $cat_id ) ) );
	$post_id            = (int) ( $post['id'] ?? 0 );
	$live_cleanup['posts'][] = $post_id;
	live_check( 'create-post', ! $err && $post_id > 0 );
	list( $err, $g ) = live_tool( $sid, 'get-post', array( 'postId' => $post_id ) );
	live_check( 'get-post', ! $err && $post_id === (int) ( $g['id'] ?? 0 ) && false !== strpos( (string) ( $g['content'] ?? '' ), 'body' ) );
	list( $err, $g ) = live_tool( $sid, 'list-posts', array( 'search' => 'awmcp live ' . $suffix ) );
	live_check( 'list-posts', ! $err && 1 <= count( $g['posts'] ?? array() ) );
	list( $err, $g ) = live_tool( $sid, 'update-post', array( 'postId' => $post_id, 'title' => 'awmcp live updated ' . $suffix ) );
	live_check( 'update-post', ! $err && 'awmcp live updated ' . $suffix === get_post( $post_id )->post_title );
	list( $err, $g ) = live_tool( $sid, 'create-comment', array( 'postId' => $post_id, 'content' => 'live comment' ) );
	live_check( 'create-comment', ! $err && (int) ( $g['id'] ?? 0 ) > 0 );
	list( $err, $g ) = live_tool( $sid, 'get-comments', array( 'postId' => $post_id ) );
	live_check( 'get-comments', ! $err && 1 <= count( $g['comments'] ?? array() ) );
	list( $err, $g ) = live_tool( $sid, 'get-users', array( 'search' => $suffix ) );
	live_check( 'get-users', ! $err && 1 <= count( $g['users'] ?? array() ) );
	list( $err, $g ) = live_tool( $sid, 'get-user', array( 'userId' => 'me' ) );
	live_check( 'get-user me', ! $err && $admin === (int) ( $g['id'] ?? 0 ) );
	list( $err, $new ) = live_tool( $sid, 'create-user', array( 'newUsername' => 'awmcp_live_new_' . $suffix, 'email' => 'awmcp-live-new-' . $suffix . '@example.invalid', 'newPassword' => wp_generate_password( 24 ), 'roles' => array( 'subscriber' ) ) );
	$new_id             = (int) ( $new['id'] ?? 0 );
	$live_cleanup['users'][] = $new_id;
	live_check( 'create-user', ! $err && $new_id > 0 );
	list( $err, $g ) = live_tool( $sid, 'update-user', array( 'userId' => $new_id, 'name' => 'Live Updated' ) );
	live_check( 'update-user', ! $err && 'Live Updated' === get_userdata( $new_id )->display_name );

	// Destructive gate, then on.
	list( $err, $g ) = live_tool( $sid, 'delete-category', array( 'categoryId' => $cat_id ) );
	live_check( 'delete-category refused while the filter is off', $err && false !== strpos( (string) $g, 'accuweaver_mcp_allow_destructive' ) && term_exists( $cat_id, 'category' ) );
	list( $err, $g ) = live_tool( $sid, 'delete-post', array( 'postId' => $post_id ) );
	live_check( 'delete-post without force moves to trash', ! $err && 'trash' === get_post_status( $post_id ) );
	add_filter( 'accuweaver_mcp_allow_destructive', '__return_true' );
	list( $err, $g ) = live_tool( $sid, 'delete-post', array( 'postId' => $post_id, 'force' => true ) );
	live_check( 'delete-post force with the filter on', ! $err && null === get_post( $post_id ) );
	list( $err, $g ) = live_tool( $sid, 'delete-user', array( 'userId' => $new_id, 'reassignId' => $admin ) );
	live_check( 'delete-user with the filter on', ! $err && false === get_userdata( $new_id ) );
	list( $err, $g ) = live_tool( $sid, 'delete-category', array( 'categoryId' => $cat_id ) );
	live_check( 'delete-category with the filter on', ! $err && ! term_exists( $cat_id, 'category' ) );
	remove_filter( 'accuweaver_mcp_allow_destructive', '__return_true' );

	// Invalid input is rejected before anything runs.
	list( $err, $g ) = live_tool( $sid, 'get-user', array( 'userId' => '1/../x' ) );
	live_check( 'invalid userId is rejected', $err );
	list( $err, $g ) = live_tool( $sid, 'get-users', array( 'orderby' => 'bogus' ) );
	live_check( 'invalid enum is rejected', $err );

	// Scope denial: 403 with the insufficient_scope challenge.
	$live_scopes = array( 'read' );
	$r           = live_rpc( 'tools/call', array( 'name' => 'accuweaver-create-category', 'arguments' => array( 'name' => 'x' ) ), $sid, 9 );
	live_check( 'scope denial: 403', 403 === $r['status'] );
	live_check( 'scope denial: insufficient_scope challenge naming create', false !== strpos( (string) ( $r['headers']['WWW-Authenticate'] ?? '' ), 'error="insufficient_scope", scope="create"' ) );
	$r = live_rpc( 'tools/list', null, $sid, 10 );
	live_check( 'read scope still lists tools', 200 === $r['status'] );

	// Capability denial: a subscriber with every scope.
	wp_set_current_user( $sub );
	$live_scopes = $all_scopes;
	list( , $sub_sid ) = live_session();
	$r = live_rpc( 'tools/call', array( 'name' => 'accuweaver-create-category', 'arguments' => array( 'name' => 'x' ) ), $sub_sid, 11 );
	live_check( 'capability denial (subscriber): 403', 403 === $r['status'] );
	// IndieAuth source and refresh lifetime (expects the bundled copy, the cutover state).
	$ia = \AccuWeaver\McpAuth\indieauth_source();
	live_check( 'indieauth source is bundled', 'bundled' === $ia['source'] );
	live_check( 'INDIEAUTH_PLUGIN_DIR is under lib/indieauth/', defined( 'INDIEAUTH_PLUGIN_DIR' ) && false !== strpos( INDIEAUTH_PLUGIN_DIR, 'accuweaver-wp-mcp/lib/indieauth' ) );
	live_check( 'indieauth_cleanup is scheduled', false !== wp_next_scheduled( 'indieauth_cleanup', array( false ) ) );
	live_check( 'refresh lifetime function exists', function_exists( 'IndieAuth\\indieauth_get_refresh_lifetime' ) );
	if ( function_exists( 'IndieAuth\\indieauth_get_refresh_lifetime' ) ) {
		$saved = get_option( 'indieauth_refresh_expires_in', null );
		delete_option( 'indieauth_refresh_expires_in' );
		$saved_days = get_option( 'accuweaver_mcp_refresh_days', null );
		live_check( 'refresh lifetime default for 14400 is 2592000', 2592000 === \IndieAuth\indieauth_get_refresh_lifetime( 14400 ) );
		// A saved IndieAuth option no longer shadows the plugin setting.
		update_option( 'indieauth_refresh_expires_in', 60 );
		live_check( 'saved IndieAuth option 60 is ignored', 2592000 === \IndieAuth\indieauth_get_refresh_lifetime( 14400 ) );
		update_option( 'indieauth_refresh_expires_in', 1000000000 );
		live_check( 'saved IndieAuth option 1000000000 is ignored', 2592000 === \IndieAuth\indieauth_get_refresh_lifetime( 14400 ) );
		update_option( 'accuweaver_mcp_refresh_days', 90 );
		live_check( 'setting of 90 days gives 7776000', 7776000 === \IndieAuth\indieauth_get_refresh_lifetime( 14400 ) );
		live_check( 'floor holds against a huge access lifetime (8000000 + 300)', 8000300 === \IndieAuth\indieauth_get_refresh_lifetime( 8000000 ) );
		if ( class_exists( 'IndieAuth\\WP_Admin\\Settings_Fields' ) ) {
			ob_start();
			\IndieAuth\WP_Admin\Settings_Fields::render_refresh_expires_in_field();
			$field = ob_get_clean();
			live_check( 'IndieAuth settings field is disabled and managed', false !== strpos( $field, 'id="indieauth_refresh_expires_in"' ) && false !== strpos( $field, 'disabled' ) && false !== strpos( $field, 'Managed by AccuWeaver WP MCP' ) );
		}
		if ( null === $saved_days || false === $saved_days ) {
			delete_option( 'accuweaver_mcp_refresh_days' );
		} else {
			update_option( 'accuweaver_mcp_refresh_days', $saved_days );
		}
		delete_option( 'indieauth_refresh_expires_in' );
		if ( null !== $saved && false !== $saved ) {
			update_option( 'indieauth_refresh_expires_in', $saved );
		}
	}
} finally {
	wp_set_current_user( $admin );
	$live_client = '';
	foreach ( $live_cleanup['posts'] as $id ) {
		if ( $id ) {
			wp_delete_post( $id, true );
		}
	}
	foreach ( $live_cleanup['categories'] as $id ) {
		if ( $id ) {
			wp_delete_term( $id, 'category' );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array_reverse( $live_cleanup['users'] ) as $id ) {
		if ( $id ) {
			delete_user_meta( $id, 'mcp_adapter_sessions' );
			wp_delete_user( $id );
		}
	}
}
echo $live_fail ? "RESULT FAIL ($live_fail)\n" : "RESULT PASS\n";
exit( $live_fail ? 1 : 0 );
