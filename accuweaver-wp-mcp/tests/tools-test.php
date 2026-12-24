<?php
/**
 * Tools module checks. Required by run.php before its final exit; shares check() and the failure count.
 * WordPress, the Abilities API and the adapter are stubbed.
 */
namespace WP\MCP {
	// A separately installed adapter: the module must not load the vendored copy.
	class Plugin {}
}
namespace {
	$GLOBALS['abilities']  = array();
	$GLOBALS['categories'] = array();
	$GLOBALS['rest_calls'] = array();
	$GLOBALS['rest_resp']  = new WP_REST_Response( array(), 200 );
	$GLOBALS['denied_cap'] = '';
	$GLOBALS['cap_checks'] = array();
	function wp_register_ability( $name, $args ) { $GLOBALS['abilities'][ $name ] = $args; }
	function wp_register_ability_category( $slug, $args ) { $GLOBALS['categories'][ $slug ] = $args; }
	function get_file_data( $file, $headers ) { return array( 'Version' => '9.9.9' ); }
	function get_current_user_id() { return 7; }
	function __return_false() { return false; }
	function current_user_can( ...$args ) {
		$GLOBALS['cap_checks'][] = $args;
		return $args[0] !== $GLOBALS['denied_cap'];
	}
	function rest_do_request( $request ) { $GLOBALS['rest_calls'][] = $request; return $GLOBALS['rest_resp']; }
	class Fake_Adapter {
		public $args = array();
		public function create_server( ...$args ) { $this->args = $args; return $this; }
	}
	function tt_request( $json ) {
		$r       = new WP_REST_Request( 'POST', '/accuweaver-mcp/v1/mcp' );
		$r->body = $json;
		return $r;
	}
	function tt_ksort( $a ) { if ( is_array( $a ) ) { ksort( $a ); } return $a; }
	function tt_session( $scopes, $client = null ) {
		global $mcp;
		$GLOBALS['logged_in'] = true;
		$GLOBALS['current']   = $client ?? $mcp;
		$GLOBALS['scopes']    = $scopes;
		$GLOBALS['denied_cap'] = '';
		$GLOBALS['rest_calls'] = array();
	}
	function tt_call( $key, $input ) {
		$cb = $GLOBALS['abilities'][ 'accuweaver/' . $key ]['execute_callback'];
		return $cb( $input );
	}
	function tt_perm( $key, $input ) {
		$cb = $GLOBALS['abilities'][ 'accuweaver/' . $key ]['permission_callback'];
		return $cb( $input );
	}
	use AccuWeaver\McpAuth\Tools as T;
	$mcp = 'https://example.com/wp-json/accuweaver-mcp/v1/client';

	// 1. Registry, registration, server creation.
	$names = array( 'get-users', 'get-user', 'create-user', 'update-user', 'delete-user', 'list-posts', 'get-post', 'create-post', 'update-post', 'delete-post', 'get-comments', 'create-comment', 'list-categories', 'get-category', 'create-category', 'update-category', 'delete-category' );
	check( 'registry has exactly the 17 tools', array_keys( T\registry() ) === $names && 17 === count( $names ) );
	T\boot();
	check( 'separately active adapter: load_vendored_adapter() skips the vendored file', false === T\load_vendored_adapter( __DIR__ . '/adapter-stub.php' ) && 1 === $GLOBALS['adapter_stub_loaded'] );
	check( 'a separately installed adapter wins: the vendored copy is not loaded', ! in_array( realpath( dirname( __DIR__ ) . '/lib/mcp-adapter/mcp-adapter.php' ), get_included_files(), true ) );
	check( 'vendored adapter is pinned: VERSION.txt names v0.7.4 and the zip sha256', 1 === preg_match( '/Version: 0\.7\.4/', file_get_contents( dirname( __DIR__ ) . '/lib/mcp-adapter/VERSION.txt' ) ) && 1 === preg_match( '/SHA-256: [0-9a-f]{64}/', file_get_contents( dirname( __DIR__ ) . '/lib/mcp-adapter/VERSION.txt' ) ) );
	check( 'boot registers the ability, adapter and category hooks', isset( $GLOBALS['hooks']['wp_abilities_api_init'][10] ) && isset( $GLOBALS['hooks']['wp_abilities_api_categories_init'][10] ) && isset( $GLOBALS['hooks']['mcp_adapter_init'][10] ) );
	check( 'boot disables the adapter default server', in_array( '__return_false', $GLOBALS['hooks']['mcp_adapter_create_default_server'][10] ?? array(), true ) );
	T\register_category();
	T\register_abilities();
	check( 'category registered', isset( $GLOBALS['categories']['accuweaver']['label'] ) );
	check( '17 abilities registered', 17 === count( $GLOBALS['abilities'] ) );
	foreach ( $names as $k ) {
		$a = $GLOBALS['abilities'][ 'accuweaver/' . $k ] ?? null;
		check( "ability accuweaver/$k: object schema, mcp public, not in REST, category", is_array( $a ) && 'object' === $a['input_schema']['type'] && true === $a['meta']['mcp']['public'] && false === $a['meta']['show_in_rest'] && 'accuweaver' === $a['category'] && is_callable( $a['execute_callback'] ) && is_callable( $a['permission_callback'] ) && '' !== $a['description'] && is_bool( $a['meta']['annotations']['destructive'] ) );
	}
	check( 'read tools are annotated read-only, deletes destructive', true === $GLOBALS['abilities']['accuweaver/get-users']['meta']['annotations']['readonly'] && true === $GLOBALS['abilities']['accuweaver/delete-user']['meta']['annotations']['destructive'] && false === $GLOBALS['abilities']['accuweaver/create-post']['meta']['annotations']['destructive'] );
	$adapter = new Fake_Adapter();
	T\create_server( $adapter );
	$ca = $adapter->args;
	check( 'create_server: id, namespace, route unchanged', 'accuweaver-mcp' === $ca[0] && 'accuweaver-mcp/v1' === $ca[1] && 'mcp' === $ca[2] );
	check( 'create_server: HttpTransport and a handler class', array( 'WP\MCP\Transport\HttpTransport' ) === $ca[6] && is_string( $ca[7] ) );
	check( 'create_server: the 17 ability names', array_map( function ( $k ) { return 'accuweaver/' . $k; }, $names ) === $ca[9] );
	check( 'create_server: transport permission callback is the 13th argument', 13 === count( $ca ) && 'AccuWeaver\McpAuth\Tools\transport_permission' === $ca[12] && is_callable( $ca[12] ) );
	check( 'server and plugin URL: route is the one the auth module protects', '/' . $ca[1] . '/' . $ca[2] === '/accuweaver-mcp/v1' . AccuWeaver\McpAuth\MCP_ROUTE );

	// 2. Mapping, table driven.
	$rest_user = array( 'id' => 3, 'name' => 'Bob', 'slug' => 'bob', 'roles' => array( 'editor' ), 'email' => 'bob@example.com', 'capabilities' => array( 'x' => true ) );
	$rest_post = array( 'id' => 4, 'title' => array( 'rendered' => 'Hello' ), 'date' => '2026-01-01T00:00:00', 'status' => 'publish', 'author' => 1, 'excerpt' => array( 'rendered' => 'Ex' ), 'content' => array( 'rendered' => 'Body' ), 'link' => 'https://example.com/?p=4' );
	$rest_cat  = array( 'id' => 3, 'name' => 'News', 'slug' => 'news', 'description' => 'd', 'parent' => 0, 'count' => 2, 'link' => 'https://example.com/c' );
	$cases     = array(
		array( 'get-users', array(), 'GET', '/wp/v2/users', 'q', array( 'context' => 'view', 'page' => 1, 'per_page' => 10, 'order' => 'asc', 'orderby' => 'name' ), array( $rest_user ), array( 'users' => array( array( 'id' => 3, 'name' => 'Bob', 'slug' => 'bob', 'roles' => array( 'editor' ) ) ) ) ),
		array( 'get-users', array( 'search' => 'bob', 'exclude' => array( 1, 2 ), 'include' => array( 3 ), 'roles' => array( 'editor', 'author' ), 'slug' => array( 'a', 'b' ), 'capabilities' => array( 'x' ), 'who' => 'authors', 'hasPublishedPosts' => true, 'perPage' => 5, 'offset' => 2 ), 'GET', '/wp/v2/users', 'q', array( 'context' => 'view', 'page' => 1, 'per_page' => 5, 'order' => 'asc', 'orderby' => 'name', 'search' => 'bob', 'exclude' => '1,2', 'include' => '3', 'roles' => 'editor,author', 'slug' => 'a,b', 'capabilities' => 'x', 'who' => 'authors', 'has_published_posts' => true, 'offset' => 2 ), array(), array( 'users' => array() ) ),
		array( 'get-user', array( 'userId' => 'me' ), 'GET', '/wp/v2/users/me', 'q', array( 'context' => 'view' ), $rest_user, array( 'id' => 3, 'name' => 'Bob', 'slug' => 'bob', 'roles' => array( 'editor' ) ) ),
		array( 'create-user', array( 'newUsername' => 'bob', 'email' => 'bob@example.com', 'newPassword' => 'secret-pw', 'firstName' => 'B', 'roles' => array( 'editor' ) ), 'POST', '/wp/v2/users', 'b', array( 'username' => 'bob', 'email' => 'bob@example.com', 'password' => 'secret-pw', 'first_name' => 'B', 'roles' => array( 'editor' ) ), $rest_user, array( 'id' => 3, 'username' => 'bob', 'email' => 'bob@example.com' ) ),
		array( 'update-user', array( 'userId' => 5, 'name' => 'N', 'email' => 'n@example.com', 'newUsername' => 'nn', 'lastName' => 'L' ), 'POST', '/wp/v2/users/5', 'b', array( 'name' => 'N', 'email' => 'n@example.com', 'username' => 'nn', 'last_name' => 'L' ), $rest_user, array( 'id' => 3, 'name' => 'Bob', 'slug' => 'bob', 'roles' => array( 'editor' ) ) ),
		array( 'delete-user', array( 'userId' => '5', 'reassignId' => 2 ), 'DELETE', '/wp/v2/users/5', 'q', array( 'force' => true, 'reassign' => 2 ), array( 'deleted' => true ), array( 'deleted' => true, 'userId' => '5', 'reassignId' => 2 ) ),
		array( 'list-posts', array(), 'GET', '/wp/v2/posts', 'q', array( 'context' => 'view', 'page' => 1, 'per_page' => 10, 'order' => 'desc', 'orderby' => 'date', 'status' => 'publish' ), array( $rest_post ), array( 'posts' => array( array( 'id' => 4, 'title' => 'Hello', 'date' => '2026-01-01T00:00:00', 'status' => 'publish', 'author' => 1, 'excerpt' => 'Ex' ) ) ) ),
		array( 'list-posts', array( 'status' => array( 'publish', 'draft' ), 'author' => array( 1, 2 ), 'authorExclude' => array( 3 ), 'modifiedAfter' => '2026-01-01', 'searchColumns' => array( 'post_title' ), 'taxRelation' => 'AND', 'categories' => array( 5, 6 ), 'tagsExclude' => array( 7 ), 'sticky' => false, 'search' => 's' ), 'GET', '/wp/v2/posts', 'q', array( 'context' => 'view', 'page' => 1, 'per_page' => 10, 'order' => 'desc', 'orderby' => 'date', 'status' => 'publish,draft', 'author' => '1,2', 'author_exclude' => '3', 'modified_after' => '2026-01-01', 'search_columns' => 'post_title', 'tax_relation' => 'AND', 'categories' => '5,6', 'tags_exclude' => '7', 'sticky' => false, 'search' => 's' ), array(), array( 'posts' => array() ) ),
		array( 'get-post', array( 'postId' => 4, 'postPassword' => 'pw' ), 'GET', '/wp/v2/posts/4', 'q', array( 'context' => 'view', 'password' => 'pw' ), $rest_post, array( 'id' => 4, 'title' => 'Hello', 'date' => '2026-01-01T00:00:00', 'status' => 'publish', 'author' => 1, 'excerpt' => 'Ex', 'content' => 'Body' ) ),
		array( 'create-post', array( 'title' => 'T', 'content' => 'C', 'categories' => array( 1, 2 ), 'sticky' => true ), 'POST', '/wp/v2/posts', 'b', array( 'title' => 'T', 'content' => 'C', 'status' => 'draft', 'comment_status' => 'open', 'ping_status' => 'open', 'format' => 'standard', 'categories' => array( 1, 2 ), 'sticky' => true ), $rest_post, array( 'id' => 4, 'title' => 'Hello', 'status' => 'publish' ) ),
		array( 'update-post', array( 'postId' => 4, 'title' => 'T2', 'sticky' => false, 'commentStatus' => 'closed', 'featuredMedia' => 9 ), 'POST', '/wp/v2/posts/4', 'b', array( 'title' => 'T2', 'sticky' => false, 'comment_status' => 'closed', 'featured_media' => 9 ), $rest_post, array( 'id' => 4, 'title' => 'Hello', 'status' => 'publish' ) ),
		array( 'delete-post', array( 'postId' => 4 ), 'DELETE', '/wp/v2/posts/4', 'q', array( 'force' => false ), $rest_post, array( 'deleted' => true, 'postId' => 4, 'trashed' => true ) ),
		array( 'delete-post', array( 'postId' => 4, 'force' => true ), 'DELETE', '/wp/v2/posts/4', 'q', array( 'force' => true ), array( 'deleted' => true ), array( 'deleted' => true, 'postId' => 4, 'trashed' => false ), true ),
		array( 'get-comments', array( 'postId' => 4 ), 'GET', '/wp/v2/comments', 'q', array( 'per_page' => 10, 'page' => 1, 'post' => 4 ), array( array( 'id' => 8, 'author_name' => 'Ann', 'content' => array( 'rendered' => 'Hi' ), 'post' => 4, 'date' => '2026-01-02', 'author_email' => 'a@example.com' ) ), array( 'comments' => array( array( 'id' => 8, 'author_name' => 'Ann', 'content' => 'Hi', 'post' => 4, 'date' => '2026-01-02' ) ) ) ),
		array( 'create-comment', array( 'postId' => 4, 'content' => 'c', 'author_name' => 'Ann', 'author_email' => 'a@example.com' ), 'POST', '/wp/v2/comments', 'b', array( 'post' => 4, 'content' => 'c', 'author_name' => 'Ann', 'author_email' => 'a@example.com' ), array( 'id' => 8 ), array( 'id' => 8, 'post' => 4 ) ),
		array( 'list-categories', array(), 'GET', '/wp/v2/categories', 'q', array( 'context' => 'view', 'page' => 1, 'per_page' => 10, 'order' => 'asc', 'orderby' => 'name' ), array( $rest_cat ), array( 'categories' => array( array( 'id' => 3, 'name' => 'News', 'slug' => 'news', 'description' => 'd', 'parent' => 0, 'count' => 2 ) ) ) ),
		array( 'list-categories', array( 'hideEmpty' => true, 'parent' => 3, 'post' => 4, 'slug' => array( 'a', 'b' ), 'include' => array( 1 ) ), 'GET', '/wp/v2/categories', 'q', array( 'context' => 'view', 'page' => 1, 'per_page' => 10, 'order' => 'asc', 'orderby' => 'name', 'hide_empty' => true, 'parent' => 3, 'post' => 4, 'slug' => 'a,b', 'include' => '1' ), array(), array( 'categories' => array() ) ),
		array( 'get-category', array( 'categoryId' => 3 ), 'GET', '/wp/v2/categories/3', 'q', array( 'context' => 'view' ), $rest_cat, array( 'id' => 3, 'name' => 'News', 'slug' => 'news', 'description' => 'd', 'parent' => 0, 'count' => 2 ) ),
		array( 'create-category', array( 'name' => 'N', 'parent' => 2, 'description' => 'd', 'slug' => 's' ), 'POST', '/wp/v2/categories', 'b', array( 'name' => 'N', 'parent' => 2, 'description' => 'd', 'slug' => 's' ), $rest_cat, array( 'id' => 3, 'name' => 'News', 'slug' => 'news' ) ),
		array( 'update-category', array( 'categoryId' => 3, 'name' => 'N2' ), 'POST', '/wp/v2/categories/3', 'b', array( 'name' => 'N2' ), $rest_cat, array( 'id' => 3, 'name' => 'News', 'slug' => 'news' ) ),
		array( 'delete-category', array( 'categoryId' => 3 ), 'DELETE', '/wp/v2/categories/3', 'q', array( 'force' => true ), array( 'deleted' => true ), array( 'deleted' => true, 'categoryId' => 3 ), true ),
	);
	$covered = array();
	foreach ( $cases as $n => $c ) {
		list( $key, $input, $method, $route, $where, $params, $data, $expected ) = $c;
		$covered[ $key ] = true;
		tt_session( array( 'read', 'create', 'update', 'delete', 'users' ) );
		$GLOBALS['filters']['accuweaver_mcp_allow_destructive'] = true;
		$GLOBALS['rest_resp'] = new WP_REST_Response( $data, 200 );
		$out                  = tt_call( $key, $input );
		$req                  = $GLOBALS['rest_calls'][0] ?? null;
		$got                  = $req ? ( 'q' === $where ? $req->query : $req->post ) : null;
		check( "map #$n $key: $method $route", $req && $method === $req->method && $route === $req->route && 1 === count( $GLOBALS['rest_calls'] ) && tt_ksort( $params ) === tt_ksort( $got ) );
		check( "shape #$n $key: expected fields only", $out === $expected );
	}
	unset( $GLOBALS['filters']['accuweaver_mcp_allow_destructive'] );
	check( 'mapping covers all 17 tools', array_keys( $covered ) === $names );
	check( 'create-user result never contains the password', false === strpos( json_encode( tt_call( 'create-user', array( 'newUsername' => 'bob', 'email' => 'b@example.com', 'newPassword' => 'secret-pw' ) ) ), 'secret-pw' ) );
	tt_session( array( 'read', 'update', 'users' ) );
	check( 'update-user me resolves to the current user for the pre-flight', true === tt_perm( 'update-user', array( 'userId' => 'me', 'name' => 'x' ) ) && array( 'edit_user', 7 ) === end( $GLOBALS['cap_checks'] ) );

	// 3. Scope denial per tool, no dispatch.
	foreach ( T\registry() as $key => $def ) {
		$granted = array_slice( array_unique( array_merge( array( 'read' ), $def['scopes'] ) ), 0, -1 );
		$missing = end( $def['scopes'] );
		tt_session( $granted );
		$r = tt_perm( $key, array() );
		check( "scope denial $key: 403 insufficient_scope naming $missing", $r instanceof WP_Error && 'insufficient_scope' === $r->code && 403 === $r->data['status'] && $missing === $r->data['scope'] && array() === $GLOBALS['rest_calls'] );
	}
	tt_session( array( 'read', 'create', 'update', 'delete' ) );
	$r = tt_perm( 'create-user', array( 'newUsername' => 'a', 'email' => 'a@example.com', 'newPassword' => 'p' ) );
	check( 'user tools need the opt-in users scope', $r instanceof WP_Error && 'users' === $r->data['scope'] );

	// 4. Capability denial per tool with a pre-flight capability, no dispatch.
	$caps = array(
		'create-user' => array( 'create_users', array( 'newUsername' => 'a', 'email' => 'a@example.com', 'newPassword' => 'p' ) ),
		'update-user' => array( 'edit_user', array( 'userId' => 5, 'name' => 'x' ) ),
		'delete-user' => array( 'delete_user', array( 'userId' => 5, 'reassignId' => 2 ) ),
		'create-post' => array( 'edit_posts', array( 'title' => 'a', 'content' => 'b' ) ),
		'update-post' => array( 'edit_post', array( 'postId' => 4, 'title' => 'x' ) ),
		'delete-post' => array( 'delete_post', array( 'postId' => 4 ) ),
		'create-category' => array( 'manage_categories', array( 'name' => 'a' ) ),
		'update-category' => array( 'edit_term', array( 'categoryId' => 3, 'name' => 'x' ) ),
		'delete-category' => array( 'delete_term', array( 'categoryId' => 3 ) ),
	);
	foreach ( $caps as $key => $c ) {
		tt_session( array( 'read', 'create', 'update', 'delete', 'users' ) );
		check( "capability allowed $key", true === tt_perm( $key, $c[1] ) );
		$GLOBALS['denied_cap'] = $c[0];
		$r                     = tt_perm( $key, $c[1] );
		check( "capability denial $key ({$c[0]}): 403 forbidden, no dispatch", $r instanceof WP_Error && 'forbidden' === $r->code && 403 === $r->data['status'] && array() === $GLOBALS['rest_calls'] );
	}
	tt_session( array( 'read', 'update' ) );
	$before = count( $GLOBALS['cap_checks'] );
	check( 'no pre-flight when the id is not valid (schema reports it)', true === tt_perm( 'update-post', array( 'postId' => 'x' ) ) && $before === count( $GLOBALS['cap_checks'] ) );
	foreach ( array( 'get-users', 'get-user', 'list-posts', 'get-post', 'get-comments', 'create-comment', 'list-categories', 'get-category' ) as $key ) {
		check( "no pre-flight capability for $key", null === T\registry()[ $key ]['cap'] );
	}

	// 5. Transport permission callback and ability permission callbacks.
	$GLOBALS['logged_in'] = false;
	$p = T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":1,"method":"initialize"}' ) );
	check( 'transport: no user is 401', $p instanceof WP_Error && 401 === $p->data['status'] );
	tt_session( array( 'read' ), 'https://micropub.example.org/' );
	$p = T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":1,"method":"initialize"}' ) );
	check( 'transport: non-MCP client is 403', $p instanceof WP_Error && 'forbidden' === $p->code && 403 === $p->data['status'] );
	$r = tt_perm( 'get-users', array() );
	check( 'ability permission callback refuses a non-MCP token', $r instanceof WP_Error && 403 === $r->data['status'] );
	$GLOBALS['logged_in'] = false;
	$r = tt_perm( 'get-users', array() );
	check( 'ability permission callback refuses no user (401)', $r instanceof WP_Error && 401 === $r->data['status'] );
	tt_session( array( 'read' ) );
	check( 'transport: initialize passes with read', true === T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":1,"method":"initialize"}' ) ) );
	check( 'transport: tools/list passes with read', true === T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' ) ) );
	check( 'transport: read tool call passes with read', true === T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"accuweaver-get-users","arguments":{}}}' ) ) );
	check( 'transport: unknown tool and junk bodies pass (the adapter answers)', true === T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"other-tool"}}' ) ) && true === T\transport_permission( tt_request( 'not json' ) ) && true === T\transport_permission( tt_request( '' ) ) && true === T\transport_permission() );
	$p = T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"accuweaver-create-post","arguments":{"title":"a","content":"b"}}}' ) );
	check( 'transport: tools/call missing a scope is 403 insufficient_scope', $p instanceof WP_Error && 'insufficient_scope' === $p->code && 403 === $p->data['status'] && 'create' === $p->data['scope'] );
	$hdr = AccuWeaver\McpAuth\unauthorized_header( new WP_REST_Response( null, 403 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/mcp' ) );
	check( 'transport: the challenge names the missing scope', false !== strpos( $hdr->headers['WWW-Authenticate'] ?? '', 'error="insufficient_scope", scope="create"' ) );
	$p = T\transport_permission( tt_request( '[{"jsonrpc":"2.0","id":5,"method":"tools/list"},{"jsonrpc":"2.0","id":6,"method":"tools/call","params":{"name":"accuweaver-delete-category","arguments":{"categoryId":3}}}]' ) );
	check( 'transport: a batch is checked per call', $p instanceof WP_Error && 'insufficient_scope' === $p->code && 'delete' === $p->data['scope'] );
	tt_session( array( 'read', 'update' ) );
	$GLOBALS['denied_cap'] = 'edit_post';
	$p = T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":7,"method":"tools/call","params":{"name":"accuweaver-update-post","arguments":{"postId":4,"title":"x"}}}' ) );
	check( 'transport: capability denial is 403 forbidden', $p instanceof WP_Error && 'forbidden' === $p->code && 403 === $p->data['status'] );
	$p = T\transport_permission( tt_request( '{"jsonrpc":"2.0","id":8,"method":"tools/call","params":{"name":"accuweaver-update-post","arguments":"junk"}}' ) );
	check( 'transport: non-object arguments do not break the check', true === $p || $p instanceof WP_Error );

	// 7. Destructive gate, invalid input, inner REST errors.
	tt_session( array( 'read', 'create', 'update', 'delete', 'users' ) );
	$GLOBALS['rest_resp'] = new WP_REST_Response( array( 'deleted' => true ), 200 );
	unset( $GLOBALS['filters']['accuweaver_mcp_allow_destructive'] );
	foreach ( array( array( 'delete-user', array( 'userId' => 5, 'reassignId' => 2 ) ), array( 'delete-category', array( 'categoryId' => 3 ) ), array( 'delete-post', array( 'postId' => 4, 'force' => true ) ) ) as $d ) {
		$r = tt_call( $d[0], $d[1] );
		check( "destructive gate off: {$d[0]} refused, no dispatch", $r instanceof WP_Error && 'destructive_disabled' === $r->code && false !== strpos( $r->message, 'accuweaver_mcp_allow_destructive' ) && array() === $GLOBALS['rest_calls'] );
	}
	$r = tt_call( 'delete-post', array( 'postId' => 4 ) );
	check( 'destructive gate: delete-post without force (trash) needs no filter', ! is_wp_error( $r ) && 1 === count( $GLOBALS['rest_calls'] ) );
	$GLOBALS['rest_calls'] = array();
	$GLOBALS['filters']['accuweaver_mcp_allow_destructive'] = true;
	$r = tt_call( 'delete-user', array( 'userId' => 5, 'reassignId' => 2 ) );
	check( 'destructive gate on via the filter dispatches', ! is_wp_error( $r ) && 1 === count( $GLOBALS['rest_calls'] ) );
	unset( $GLOBALS['filters']['accuweaver_mcp_allow_destructive'] );
	$u = T\registry()['get-user']['input_schema']['properties']['userId'];
	check( 'schema: userId pattern accepts me and digits', 1 === preg_match( '/' . $u['pattern'] . '/', 'me' ) && 1 === preg_match( '/' . $u['pattern'] . '/', '12' ) );
	foreach ( array( '1/../x', '../me', '1?x=1', 'me/x', '', '-1', '1 ' ) as $bad ) {
		check( 'schema: userId pattern rejects ' . var_export( $bad, true ), 1 !== preg_match( '/' . $u['pattern'] . '/D', $bad ) );
	}
	$props = T\registry()['get-users']['input_schema']['properties'];
	check( 'schema: bad enum and out-of-range values are outside the schema', ! in_array( 'bogus', $props['orderby']['enum'], true ) && ! in_array( 'bogus', $props['order']['enum'], true ) && 100 === $props['perPage']['maximum'] && 1 === $props['perPage']['minimum'] );
	check( 'schema: required fields', array( 'userId' ) === T\registry()['update-user']['input_schema']['required'] && array( 'newUsername', 'email', 'newPassword' ) === T\registry()['create-user']['input_schema']['required'] && array( 'title', 'content' ) === T\registry()['create-post']['input_schema']['required'] );
	$GLOBALS['rest_calls'] = array();
	$GLOBALS['rest_resp']  = new WP_REST_Response( array(), 200 );
	tt_call( 'get-user', array( 'userId' => '1/../x' ) );
	check( 'input cannot alter the internal route even if validation were skipped', '/wp/v2/users/1%2F..%2Fx' === $GLOBALS['rest_calls'][0]->route );
	$GLOBALS['rest_calls'] = array();
	$r = tt_call( 'update-user', array( 'userId' => 5 ) );
	check( 'update with no fields is a tool error, no dispatch', $r instanceof WP_Error && 'no_update_data' === $r->code && array() === $GLOBALS['rest_calls'] );
	$GLOBALS['rest_resp'] = new WP_REST_Response( array( 'code' => 'rest_cannot_create', 'message' => 'Sorry, you are not allowed to create posts.' ), 403 );
	$r = tt_call( 'create-post', array( 'title' => 'a', 'content' => 'b' ) );
	check( 'inner 403 becomes a tool error naming status, code and scope hint', $r instanceof WP_Error && 'tool_failed' === $r->code && false !== strpos( $r->message, 'permission denied (status 403, rest_cannot_create)' ) && false !== strpos( $r->message, 'granted OAuth scope' ) );
	$GLOBALS['rest_resp'] = new WP_REST_Response( array( 'code' => 'rest_post_invalid_id', 'message' => 'Invalid post ID.' ), 404 );
	$r = tt_call( 'get-post', array( 'postId' => 99 ) );
	check( 'inner 404 becomes a tool error with the message', $r instanceof WP_Error && 'Get post: Invalid post ID.' === $r->message );
	check( 'destructive message names the filter and the trash alternative', false !== strpos( T\destructive_message( 'delete-post' ), 'without force' ) );
}
