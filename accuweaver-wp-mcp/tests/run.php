<?php
/**
 * Standalone checks, no WordPress needed: `php wordpress-plugin/accuweaver-wp-mcp/tests/run.php`.
 * WordPress and IndieAuth functions are stubbed. Exits 1 on failure.
 */
namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'WEEK_IN_SECONDS', 604800 );
	define( 'DAY_IN_SECONDS', 86400 );
	$GLOBALS['opts']     = array();
	$GLOBALS['current']  = '';
	$GLOBALS['filters']  = array();
	$GLOBALS['hooks']    = array();
	function add_action( $t, $cb, $prio = 10 ) { $GLOBALS['hooks'][ $t ][ $prio ][] = $cb; }
	function add_filter( $t, $cb, $prio = 10 ) { $GLOBALS['hooks'][ $t ][ $prio ][] = $cb; }
	function register_activation_hook() {}
	function register_deactivation_hook() {}
	function rest_url( $p = '' ) { return 'https://example.com/wp-json/' . $p; }
	function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
	function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
	function home_url( $p = '' ) { return 'https://example.com/'; }
	function site_url( $p = '' ) { return $GLOBALS['site'] ?? 'https://example.com'; }
	function sanitize_text_field( $s ) { return $s; }
	function wp_unslash( $s ) { return $s; }
	function map_deep( $v, $cb ) { return is_array( $v ) ? array_map( function ( $x ) use ( $cb ) { return map_deep( $x, $cb ); }, $v ) : call_user_func( $cb, $v ); }
	function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
	function apply_filters( $t, $v ) { return array_key_exists( $t, $GLOBALS['filters'] ) ? $GLOBALS['filters'][ $t ] : $v; }
	function __( $s ) { return $s; }
	function esc_url_raw( $s ) { return $s; }
	function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
	function is_user_logged_in() { return ! empty( $GLOBALS['logged_in'] ); }
	function wp_login_url( $redirect = '', $force = false ) { return 'https://example.com/wp-login.php' . ( $redirect ? '?redirect_to=' . rawurlencode( $redirect ) : '' ) . ( $force ? ( $redirect ? '&' : '?' ) . 'reauth=1' : '' ); }
	function add_query_arg( $args, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
	function wp_hash( $d ) { return hash_hmac( 'sha256', $d, 'test-salt' ); }
	function wp_verify_nonce( $n, $a ) { return 'good' === $n && 'indieauth_authorize' === $a; }
	function esc_html__( $s ) { return $s; }
	function wp_die( $msg = '', $title = '', $args = array() ) { $GLOBALS['died'] = array( 'msg' => $msg, 'title' => $title, 'args' => $args ); }
	function is_wp_error( $t ) { return $t instanceof WP_Error; }
	function wp_update_term( $id, $tax, $args ) { $GLOBALS['updated_terms'][] = array( $id, $tax, $args ); return array( 'term_id' => $id ); }
	function esc_url( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
	function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
	function get_bloginfo( $k = '' ) { return $GLOBALS['blogname'] ?? 'My Site'; }
	function plugins_url( $p = '', $f = '' ) { return 'https://example.com/wp-content/plugins/accuweaver-wp-mcp/' . $p; }
	function update_term_meta( $id, $k, $v ) { $GLOBALS['term_meta'][] = array( $id, $k, $v ); return true; }
	function wp_get_current_user() { return (object) array( 'ID' => 7, 'user_login' => 'admin' ); }
	class WP_Error {
		public $code;
		public $data;
		public $message;
		public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
	class WP_REST_Request {
		public $route;
		public $method = 'GET';
		public $body = '';
		public $query = array();
		public $post = array();
		public function __construct( $a = '', $b = null ) { if ( null === $b ) { $this->route = $a; } else { $this->method = $a; $this->route = $b; } }
		public function get_route() { return $this->route; }
		public function get_method() { return $this->method; }
		public function get_body() { return $this->body; }
		public function set_query_params( $p ) { $this->query = $p; }
		public function set_body_params( $p ) { $this->post = $p; }
		public $params = array();
		public function get_param( $k ) { return $this->params[ $k ] ?? ( $this->query[ $k ] ?? null ); }
		public function set_param( $k, $v ) { $this->params[ $k ] = $v; }
	}
}
namespace {
	class WP_REST_Response {
		public $headers;
		public $data;
		public $status;
		public function __construct( $d = null, $s = 200, $h = array() ) { $this->data = $d; $this->status = $s; $this->headers = $h; }
		public function get_status() { return $this->status; }
		public function get_data() { return $this->data; }
		public function header( $k, $v ) { $this->headers[ $k ] = $v; }
		public function is_error() { return $this->status >= 400; }
		public function as_error() { return new WP_Error( $this->data['code'] ?? 'error', $this->data['message'] ?? '', array( 'status' => $this->status ) ); }
	}
}
namespace IndieAuth {
	class IndieAuth {
		public static $calls = array();
		public static function activation() { self::$calls[] = 'activation'; }
		public static function deactivation() { self::$calls[] = 'deactivation'; }
		public static function schedule() { self::$calls[] = 'schedule'; }
	}
	function indieauth_get_client_id() { return $GLOBALS['current']; }
	function indieauth_get_scopes() { return $GLOBALS['scopes'] ?? array(); }
	function indieauth_get_issuer() { return 'https://example.com/wp-json/indieauth/1.0'; }
}
namespace IndieAuth\Token {
	class User {
		public static $data = array();
		public static $destroyed = array();
		public $prefix;
		public function __construct( $prefix, $uid ) { $this->prefix = $prefix; }
		public function get_all() { return self::$data[ $this->prefix ] ?? array(); }
		public function destroy( $k ) { self::$destroyed[] = $this->prefix . $k; }
	}
}
namespace {
	require dirname( __DIR__ ) . '/accuweaver-wp-mcp.php';
	use AccuWeaver\McpAuth as M;
	$fail = 0;
	function check( $name, $ok ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { $fail++; } }

	// Lifetime clamp.
	check( 'clamp 0 -> default', M\clamp_lifetime( 0 ) === 14400 );
	check( 'clamp junk -> default', M\clamp_lifetime( 'abc' ) === 14400 );
	check( 'clamp 60 -> 300', M\clamp_lifetime( 60 ) === 300 );
	check( 'clamp 99999999 -> 1209600', M\clamp_lifetime( 99999999 ) === 1209600 );
	check( 'clamp 3600 unchanged', M\clamp_lifetime( 3600 ) === 3600 );

	// Default lifetime filter.
	check( 'default lifetime is 4 hours', M\default_lifetime( false ) === 14400 );
	$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = 7200;
	check( 'filtered default lifetime', M\default_lifetime( false ) === 7200 );
	$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = 10;
	check( 'filtered default clamps up to 300', M\default_lifetime( false ) === 300 );
	$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = 99999999;
	check( 'filtered default clamps down to 1209600', M\default_lifetime( false ) === 1209600 );
	$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = 'junk';
	check( 'junk filtered default falls back to 4 hours', M\default_lifetime( false ) === 14400 );
	foreach ( array( 0, false, '0' ) as $off ) {
		$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = $off;
		check( 'disabled default (' . var_export( $off, true ) . ') passes IndieAuth default through', M\default_lifetime( 1209600 ) === 1209600 && null === M\configured_default_lifetime() );
	}
	unset( $GLOBALS['filters']['accuweaver_mcp_default_lifetime'] );
	// Default option filter priority: a competing priority-10 callback (what register_setting() adds) must not win.
	M\boot();
	$competing = function ( $d ) { return 1209600; };
	$GLOBALS['hooks']['default_option_indieauth_expires_in'][10][] = $competing;
	function run_default_option( $start ) {
		$cbs = $GLOBALS['hooks']['default_option_indieauth_expires_in'];
		ksort( $cbs );
		$v = $start;
		foreach ( $cbs as $list ) {
			foreach ( $list as $cb ) { $v = $cb( $v ); }
		}
		return $v;
	}
	check( 'default_option plugin filter runs after priority 10', isset( $GLOBALS['hooks']['default_option_indieauth_expires_in'][20] ) && ! isset( $GLOBALS['hooks']['default_option_indieauth_expires_in'][10][1] ) );
	check( 'plugin default wins over competing priority-10 default', run_default_option( false ) === 14400 );
	$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = 7200;
	check( 'filtered default wins over competing priority-10 default', run_default_option( false ) === 7200 );
	foreach ( array( 0, false ) as $off ) {
		$GLOBALS['filters']['accuweaver_mcp_default_lifetime'] = $off;
		check( 'disabled default (' . var_export( $off, true ) . ') yields the competing value', run_default_option( false ) === 1209600 );
	}
	unset( $GLOBALS['filters']['accuweaver_mcp_default_lifetime'] );
	// Redirect port filter.
	check( 'redirect uri default', M\redirect_uri() === 'http://127.0.0.1:53682/callback' );
	$GLOBALS['filters']['accuweaver_mcp_redirect_port'] = 54000;
	check( 'redirect uri filtered port', M\redirect_uri() === 'http://127.0.0.1:54000/callback' );
	check( 'client document uses filtered port', M\build_client_document()['redirect_uris'] === array( 'http://127.0.0.1:54000/callback' ) );
	check( 'published redirect follows filtered port', M\is_published_redirect( 'https://example.com/wp-json/accuweaver-mcp/v1/client', 'http://127.0.0.1:54000/callback' ) && ! M\is_published_redirect( 'https://example.com/wp-json/accuweaver-mcp/v1/client', 'http://127.0.0.1:53682/callback' ) );
	$GLOBALS['filters']['accuweaver_mcp_redirect_port'] = '54001';
	check( 'numeric string port accepted', M\redirect_port() === 54001 );
	foreach ( array( 80, 1023, 65536, 0, -5, 'abc', '8080/x', '1e4', 54000.5, null, false, array( 54000 ), '54000@evil.com' ) as $bad ) {
		$GLOBALS['filters']['accuweaver_mcp_redirect_port'] = $bad;
		check( 'invalid port ' . var_export( $bad, true ) . ' falls back', M\redirect_uri() === 'http://127.0.0.1:53682/callback' );
	}
	foreach ( array( 1024, 65535 ) as $edge ) {
		$GLOBALS['filters']['accuweaver_mcp_redirect_port'] = $edge;
		check( "edge port $edge accepted", M\redirect_port() === $edge );
	}
	unset( $GLOBALS['filters']['accuweaver_mcp_redirect_port'] );
	// Capabilities.
	$mcp = 'https://example.com/wp-json/accuweaver-mcp/v1/client';
	$GLOBALS['current'] = $mcp;
	$caps = M\allowed_caps( array( 'edit_posts' ), array( 'read', 'create', 'update', 'delete', 'media' ) );
	foreach ( array( 'list_users', 'manage_categories', 'edit_posts' ) as $c ) {
		check( "MCP client gets $c", in_array( $c, $caps, true ) );
	}
	foreach ( array( 'create_users', 'edit_users', 'promote_users', 'delete_users', 'edit_pages', 'publish_pages', 'delete_pages', 'moderate_comments' ) as $c ) {
		check( "default scope: MCP client does not get $c", ! in_array( $c, $caps, true ) );
	}
	$caps = M\allowed_caps( array(), array( 'read', 'users' ) );
	foreach ( array( 'create_users', 'edit_users', 'promote_users', 'delete_users' ) as $c ) {
		check( "users scope grants $c", in_array( $c, $caps, true ) );
	}
	$GLOBALS['current'] = 'https://micropub.example.org/';
	check( 'other client unchanged', M\allowed_caps( array( 'edit_posts' ), array( 'read', 'delete' ) ) === array( 'edit_posts' ) );
	$GLOBALS['current'] = 'https://evil.example.org/wp-json/accuweaver-mcp/v1/client';
	check( 'other host gets no caps', M\allowed_caps( array(), array( 'read', 'delete' ) ) === array() );

	// Client document host allowlist.
	$GLOBALS['opts']['accuweaver_mcp_client_ids'] = 'http://wp-web-pod:8090/wp-json/accuweaver-mcp/v1/client, http://wordpress/wp-json/accuweaver-mcp/v1/client';
	$canon = 'https://example.com/wp-json/accuweaver-mcp/v1/client';
	$_SERVER['HTTP_HOST'] = 'example.com';
	check( 'home host used', M\requested_client_url() === $canon );
	$_SERVER['HTTP_HOST'] = 'wp-web-pod:8090';
	check( 'option host with port allowed', M\requested_client_url() === 'https://wp-web-pod:8090/wp-json/accuweaver-mcp/v1/client' );
	$_SERVER['HTTP_HOST'] = 'wordpress';
	check( 'option host without port allowed', M\requested_client_url() === 'https://wordpress/wp-json/accuweaver-mcp/v1/client' );
	$_SERVER['HTTP_HOST'] = 'evil.example.org';
	check( 'forged host falls back to canonical', M\requested_client_url() === $canon );
	$_SERVER['HTTP_HOST'] = 'wordpress:9999';
	check( 'allowed host on another port falls back', M\requested_client_url() === $canon );
	$_SERVER['HTTP_HOST'] = 'evil.example.org/x';
	check( 'malformed host falls back', M\requested_client_url() === $canon );
	$_SERVER['HTTP_HOST'] = 'EXAMPLE.com';
	check( 'host compare is case-insensitive', M\requested_client_url() === $canon );
	unset( $_SERVER['HTTP_HOST'] );
	check( 'no host falls back', M\requested_client_url() === $canon );
	$GLOBALS['opts']['accuweaver_mcp_client_ids'] = '';
	// A host that only site_url() knows still gets caps.
	$GLOBALS['site']    = 'https://site.example.com';
	$GLOBALS['current'] = 'https://site.example.com/wp-json/accuweaver-mcp/v1/client';
	check( 'site_url host is an MCP client', M\is_mcp_client( $GLOBALS['current'] ) );
	check( 'site_url host gets caps', M\allowed_caps( array(), array( 'read', 'delete' ) ) !== array() );
	unset( $GLOBALS['site'] );
	$resp = M\client_document();
	check( 'client document is no-store', ( $resp->headers['Cache-Control'] ?? '' ) === 'no-store' && ( $resp->headers['Vary'] ?? '' ) === 'Host' );
	// Revocation scope.
	foreach ( array( '_indieauth_token_', '_indieauth_refresh_', '_indieauth_code_' ) as $p ) {
		IndieAuth\Token\User::$data[ $p ] = array(
			'a' => array( 'client_id' => $mcp ),
			'b' => array( 'client_id' => 'https://www.example.com/wp-json/accuweaver-mcp/v1/client' ),
			'c' => array( 'client_id' => 'https://micropub.example.org/' ),
			'd' => array( 'client_id' => 'https://example.com/other/wp-json/accuweaver-mcp/v1/client' ),
		);
	}
	M\revoke_on_logout( 5 );
	$d = IndieAuth\Token\User::$destroyed;
	check( 'revokes MCP token', in_array( '_indieauth_token_a', $d, true ) );
	check( 'revokes MCP token under another host', in_array( '_indieauth_token_b', $d, true ) );
	check( 'revokes refresh and code too', in_array( '_indieauth_refresh_a', $d, true ) && in_array( '_indieauth_code_b', $d, true ) );
	check( 'keeps other client token', ! in_array( '_indieauth_token_c', $d, true ) );
	check( 'keeps different path', ! in_array( '_indieauth_token_d', $d, true ) );
	// Post-based token store (IndieAuth\Tokens): access and refresh tokens are posts, codes stay in user meta.
	eval( 'namespace IndieAuth; class Tokens {
		public static $data = array();
		public static $revoked = array();
		public $type;
		public function __construct( $type, $uid ) { $this->type = $type; }
		public function get_all() { return self::$data[ $this->type ] ?? array(); }
		public function revoke( $k ) { self::$revoked[] = $this->type . ":" . $k; return true; }
	}' );
	IndieAuth\Token\User::$destroyed = array();
	IndieAuth\Tokens::$data = array(
		'access'  => array(
			'a' => array( 'client_id' => $mcp ),
			'b' => array( 'client_id' => 'https://www.example.com/wp-json/accuweaver-mcp/v1/client' ),
			'c' => array( 'client_id' => 'https://micropub.example.org/' ),
			'd' => array( 'client_id' => 'https://example.com/other/wp-json/accuweaver-mcp/v1/client' ),
		),
		'refresh' => array(
			'e' => array( 'client_id' => $mcp ),
			'f' => array( 'client_id' => 'https://micropub.example.org/' ),
		),
	);
	M\revoke_on_logout( 5 );
	$rv = IndieAuth\Tokens::$revoked;
	$d  = IndieAuth\Token\User::$destroyed;
	check( 'post store: revokes MCP access and refresh tokens', in_array( 'access:a', $rv, true ) && in_array( 'refresh:e', $rv, true ) );
	check( 'post store: revokes MCP token under another host', in_array( 'access:b', $rv, true ) );
	check( 'post store: keeps other client and different path', ! in_array( 'access:c', $rv, true ) && ! in_array( 'access:d', $rv, true ) && ! in_array( 'refresh:f', $rv, true ) );
	check( 'post store: auth codes still removed from user meta', in_array( '_indieauth_code_a', $d, true ) && in_array( '_indieauth_code_b', $d, true ) && ! in_array( '_indieauth_code_c', $d, true ) );
	check( 'post store: user-meta tokens and refresh are not touched', ! in_array( '_indieauth_token_a', $d, true ) && ! in_array( '_indieauth_refresh_a', $d, true ) );
	// Redirect warning note.
	$redir = 'http://127.0.0.1:53682/callback';
	check( 'note: MCP client + published redirect', M\is_published_redirect( $mcp, $redir ) );
	check( 'note: trailing-slash client id', M\is_published_redirect( $mcp . '/', $redir ) );
	check( 'note: other redirect port is not published', ! M\is_published_redirect( $mcp, 'http://127.0.0.1:1/callback' ) );
	check( 'note: other redirect path is not published', ! M\is_published_redirect( $mcp, 'http://127.0.0.1:53682/callback/x' ) );
	check( 'note: other redirect host is not published', ! M\is_published_redirect( $mcp, 'http://evil.example.org:53682/callback' ) );
	check( 'note: other client keeps warning', ! M\is_published_redirect( 'https://micropub.example.org/', $redir ) );
	check( 'note: empty or non-string redirect keeps warning', ! M\is_published_redirect( $mcp, '' ) && ! M\is_published_redirect( $mcp, null ) && ! M\is_published_redirect( $mcp, array( $redir ) ) );
	$css = M\redirect_note_css( $mcp, $redir );
	check( 'note css shows neutral note', false !== strpos( $css, 'Returns to the MCP server on this computer (127.0.0.1).' ) && false !== strpos( $css, 'display:none' ) );
	check( 'note css empty for non-match', '' === M\redirect_note_css( $mcp, 'http://evil.example.org/' ) );
	check( 'css_string escapes quotes, backslashes and tags', false === strpbrk( M\css_string( '"</style>\\' ), '"<>/' ) );
	// Setup page helpers.
	check( 'build: official', 'official' === M\indieauth_build( '5.1.0' ) );
	check( 'build: fork', 'fork' === M\indieauth_build( '5.1.0.1-accuweaver' ) );
	check( 'build: empty is unknown', 'unknown' === M\indieauth_build( '' ) );
	$plugins = array( 'indieauth/indieauth.php' => array( 'Version' => '5.1.0.1-accuweaver' ), 'other/other.php' => array( 'Version' => '1' ) );
	$st      = M\indieauth_status( $plugins, array( 'indieauth/indieauth.php' ) );
	check( 'status: installed active fork', $st['installed'] && $st['active'] && '5.1.0.1-accuweaver' === $st['version'] && 'fork' === $st['build'] );
	$st = M\indieauth_status( array( 'indieauth/indieauth.php' => array( 'Version' => '5.1.0' ) ), array() );
	check( 'status: installed inactive official', $st['installed'] && ! $st['active'] && 'official' === $st['build'] );
	$st = M\indieauth_status( array( 'other/other.php' => array( 'Version' => '1' ) ), array( 'other/other.php' ) );
	check( 'status: not installed', ! $st['installed'] && ! $st['active'] && '' === $st['version'] && 'unknown' === $st['build'] );
	check( 'lifetime source: saved', array( 'source' => 'saved', 'seconds' => 3600 ) === M\lifetime_info( '3600', 14400, 3600 ) );
	check( 'lifetime source: plugin default', 'plugin' === M\lifetime_info( null, 14400, 14400 )['source'] );
	check( 'lifetime source: IndieAuth default', 'indieauth' === M\lifetime_info( null, null, 1209600 )['source'] );
	check( 'format 4 hours', '4 hours (14400 s)' === M\format_seconds( 14400 ) );
	check( 'format 14 days', '14 days (1209600 s)' === M\format_seconds( 1209600 ) );
	check( 'format 1 minute / odd seconds', '1 minute (60 s)' === M\format_seconds( 60 ) && '61 s' === M\format_seconds( 61 ) );
	$snip = json_decode( M\mcp_config_snippet( 'https://example.com', 'https://example.com/wp-json/accuweaver-mcp/v1/client', 53682, 'https://example.com/s.tgz' ), true );
	$srv  = $snip['mcpServers']['wordpress'];
	check( 'snippet: command, args and env', 'npx' === $srv['command'] && array( '-y', 'https://example.com/s.tgz' ) === $srv['args'] && 'https://example.com' === $srv['env']['WP_SITE_URL'] && 'https://example.com/wp-json/accuweaver-mcp/v1/client' === $srv['env']['WP_OAUTH_CLIENT_ID'] );
	check( 'snippet: default port omitted', ! array_key_exists( 'WP_OAUTH_REDIRECT_PORT', $srv['env'] ) );
	$snip = json_decode( M\mcp_config_snippet( 'https://example.com', 'https://example.com/c', 54000, 'https://example.com/s.tgz' ), true );
	check( 'snippet: non-default port included as string', '54000' === $snip['mcpServers']['wordpress']['env']['WP_OAUTH_REDIRECT_PORT'] );
	check( 'snippet: slashes not escaped', false === strpos( M\mcp_config_snippet( 'https://example.com', 'https://example.com/c', 53682, 'https://example.com/s.tgz' ), '\\/' ) );
	$kurl = 'https://www.Dev.example.com:8443/wp-json/accuweaver-mcp/v1/mcp';
	check( 'kiro entry: url only', array( 'type' => 'http', 'url' => $kurl ) === M\kiro_url_entry( $kurl ) );
	check( 'kiro name: derived from host and port', 'accuweaver-dev-example-com-8443' === M\kiro_server_name( $kurl ) );
	check( 'kiro name: plain host', 'accuweaver-example-com' === M\kiro_server_name( 'https://example.com/wp-json/accuweaver-mcp/v1/mcp' ) );
	check( 'kiro snippet/command: no oauth, no redirect, no port', ! preg_match( '/oauth|redirect/i', M\kiro_url_snippet( $kurl, 'n' ) . M\kiro_cli_command( $kurl, 'n' ) ) );
	check( 'kiro command: quoted values, global scope', "kiro-cli mcp add --name 'n' --url 'https://example.com/m' --scope global" === M\kiro_cli_command( 'https://example.com/m', 'n' ) );
	check( 'copilot entry: url only with tools', array( 'type' => 'http', 'url' => $kurl, 'tools' => array( '*' ) ) === M\copilot_url_entry( $kurl ) );
	check( 'copilot command: quoted values, http transport', "copilot mcp add --transport http 'n' 'https://example.com/m'" === M\copilot_cli_command( 'https://example.com/m', 'n' ) );
	check( 'copilot command: quote in value is escaped', false !== strpos( M\copilot_cli_command( "https://e.com/'x", 'n' ), "'\\''" ) );
	check( 'copilot snippet: no oauth, no redirect, no port; entry under mcpServers', ! preg_match( '/oauth|redirect/i', M\copilot_url_snippet( $kurl, 'n' ) ) && array( 'mcpServers' => array( 'n' => array( 'type' => 'http', 'url' => $kurl, 'tools' => array( '*' ) ) ) ) === json_decode( M\copilot_url_snippet( $kurl, 'n' ), true ) );
	$rurl  = M\kiro_registry_docs_url();
	$rhtml = M\kiro_registry_html();
	check( 'registry docs url: setup guide section on GitHub', 'https://github.com/AccuWeaver/accuweaver-wp-mcp/blob/main/docs/setup-guide.md#optional-the-kiro-power-with-its-logo' === $rurl );
	check( 'registry html: links the docs, no remote command', false !== strpos( $rhtml, '<a href="' . $rurl . '">' ) && false === strpos( $rhtml, 'curl' ) && false === strpos( $rhtml, 'raw.githubusercontent.com' ) );
	check( 'kiro command: quote in value is escaped', false !== strpos( M\kiro_cli_command( "https://e.com/'x", 'n' ), "'\\''" ) );
	check( 'kiro snippet: server entry under mcpServers', array( 'mcpServers' => array( 'n' => array( 'type' => 'http', 'url' => $kurl ) ) ) === json_decode( M\kiro_url_snippet( $kurl, 'n' ), true ) );
	$bd = M\bundle_data();
	check( 'bundle: mcp server is the pinned versioned .tgz, never a bare npm name', 1 === preg_match( '#^https://github\\.com/roboweaver/wordpress-mcp-server/releases/download/v[0-9.]+/wordpress-mcp-server-[0-9.]+\\.tgz$#', $bd['mcp_server']['assetUrl'] ?? '' ) );
	check( 'bundle data has both entries with sha256', 64 === strlen( $bd['mcp_server']['sha256'] ?? '' ) && 64 === strlen( $bd['indieauth_fork']['sha256'] ?? '' ) && 'fork' === M\indieauth_build( $bd['indieauth_fork']['version'] ) );
	// Protected resource metadata and 401 challenge.
	$mcp_url = 'https://example.com/wp-json/accuweaver-mcp/v1/mcp';
	$prm     = 'https://example.com/.well-known/oauth-protected-resource/wp-json/accuweaver-mcp/v1/mcp';
	check( 'mcp route url', M\mcp_route_url() === $mcp_url );
	check( 'prm url', M\prm_url() === $prm );
	$doc = M\prm_document();
	check( 'prm document', $doc['resource'] === $mcp_url && $doc['authorization_servers'] === array( 'https://example.com/wp-json/indieauth/1.0' ) && in_array( 'read', $doc['scopes_supported'], true ) && $doc['bearer_methods_supported'] === array( 'header' ) );
	check( 'well-known path serves prm', M\well_known_document( '/.well-known/oauth-protected-resource/wp-json/accuweaver-mcp/v1/mcp' ) === $doc && M\well_known_document( '/.well-known/oauth-protected-resource/wp-json/accuweaver-mcp/v1/mcp/' ) === $doc );
	check( 'other well-known path ignored', null === M\well_known_document( '/.well-known/oauth-protected-resource' ) && null === M\well_known_document( '/x' ) );
	check( 'challenge header exact', M\challenge_header() === 'Bearer resource_metadata="' . $prm . '", scope="read create update delete"' );
	check( '401 challenge advertises the four scopes, 403 names the missing one', false !== strpos( M\challenge_header(), 'scope="read create update delete"' ) && false !== strpos( M\challenge_header( 'create' ), 'error="insufficient_scope", scope="create"' ) );
	$r = M\unauthorized_header( new WP_REST_Response( null, 401 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/mcp' ) );
	check( '401 on mcp route gets WWW-Authenticate', ( $r->headers['WWW-Authenticate'] ?? '' ) === M\challenge_header() );
	$r = M\unauthorized_header( new WP_REST_Response( null, 401 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/client' ) );
	check( '401 elsewhere gets no challenge', ! isset( $r->headers['WWW-Authenticate'] ) );
	$r = M\unauthorized_header( new WP_REST_Response( null, 403 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/mcp' ) );
	check( '403 gets no challenge', ! isset( $r->headers['WWW-Authenticate'] ) );
	// GET and DELETE on the MCP route: 405 without a challenge. POST without a token: 401 with the challenge.
	foreach ( array( 'GET', 'DELETE' ) as $verb ) {
		$r = M\method_not_allowed( null, null, new WP_REST_Request( $verb, '/accuweaver-mcp/v1/mcp' ) );
		check( "$verb on mcp route is 405 with Allow POST", $r instanceof WP_REST_Response && 405 === $r->get_status() && 'POST' === ( $r->headers['Allow'] ?? '' ) );
		$r = M\unauthorized_header( $r, null, new WP_REST_Request( $verb, '/accuweaver-mcp/v1/mcp' ) );
		check( "$verb 405 has no WWW-Authenticate", ! isset( $r->headers['WWW-Authenticate'] ) );
	}
	check( 'POST on mcp route is not short-circuited', null === M\method_not_allowed( null, null, new WP_REST_Request( 'POST', '/accuweaver-mcp/v1/mcp' ) ) );
	check( 'GET on another route is not short-circuited', null === M\method_not_allowed( null, null, new WP_REST_Request( 'GET', '/accuweaver-mcp/v1/client' ) ) );
	$GLOBALS['logged_in'] = false;
	$p = M\mcp_permission();
	$r = M\unauthorized_header( new WP_REST_Response( null, $p->data['status'] ), null, new WP_REST_Request( 'POST', '/accuweaver-mcp/v1/mcp' ) );
	check( 'POST without a token is 401 with the challenge', 401 === $r->get_status() && ( $r->headers['WWW-Authenticate'] ?? '' ) === M\challenge_header() );
	// Permission helper.
	$GLOBALS['logged_in'] = false;
	$p = M\mcp_permission();
	check( 'permission: no user is 401', $p instanceof WP_Error && 401 === $p->data['status'] );
	$GLOBALS['logged_in'] = true;
	$GLOBALS['current']   = 'https://micropub.example.org/';
	$GLOBALS['scopes']    = array( 'read' );
	$p = M\mcp_permission();
	check( 'permission: non-MCP client is 403', $p instanceof WP_Error && 403 === $p->data['status'] );
	$GLOBALS['current'] = $mcp;
	$GLOBALS['scopes']  = array( 'create' );
	$p = M\mcp_permission();
	check( 'permission: missing read scope is 403 insufficient_scope', $p instanceof WP_Error && 403 === $p->data['status'] && 'insufficient_scope' === $p->code );
	$GLOBALS['scopes'] = array( 'read', 'create' );
	check( 'permission: MCP client with read is allowed', true === M\mcp_permission() );
	// mcp_authorize and the insufficient_scope challenge.
	check( 'api version is 1', 1 === M\MCP_API_VERSION );
	$GLOBALS['logged_in'] = false;
	$a = M\mcp_authorize();
	check( 'authorize: no user is 401', $a instanceof WP_Error && 'unauthorized' === $a->code && 401 === $a->data['status'] );
	$GLOBALS['logged_in'] = true;
	$GLOBALS['current']   = 'https://micropub.example.org/';
	$GLOBALS['scopes']    = array( 'read' );
	$a = M\mcp_authorize();
	check( 'authorize: non-MCP client is 403 forbidden', $a instanceof WP_Error && 'forbidden' === $a->code && 403 === $a->data['status'] );
	$GLOBALS['current'] = $mcp;
	$GLOBALS['scopes']  = array( 'create' );
	$a = M\mcp_authorize( array( 'create' ) );
	check( 'authorize: read is always required', $a instanceof WP_Error && 'insufficient_scope' === $a->code && 'read' === $a->data['scope'] );
	$GLOBALS['scopes'] = array( 'read' );
	$a = M\mcp_authorize( array( 'read', 'create', 'users' ) );
	check( 'authorize: missing scopes listed with a space', $a instanceof WP_Error && 403 === $a->data['status'] && 'create users' === $a->data['scope'] );
	$hdr = M\unauthorized_header( new WP_REST_Response( null, 403 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/mcp' ) );
	check( 'insufficient_scope challenge form', ( $hdr->headers['WWW-Authenticate'] ?? '' ) === 'Bearer error="insufficient_scope", scope="create users", resource_metadata="' . $prm . '"' );
	$hdr = M\unauthorized_header( new WP_REST_Response( null, 403 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/mcp' ) );
	check( 'insufficient_scope state is cleared after use', ! isset( $hdr->headers['WWW-Authenticate'] ) );
	M\mcp_authorize( array( 'create' ) );
	$hdr = M\unauthorized_header( new WP_REST_Response( null, 403 ), null, new WP_REST_Request( '/accuweaver-mcp/v1/client' ) );
	check( 'insufficient_scope challenge only on the MCP route', ! isset( $hdr->headers['WWW-Authenticate'] ) );
	M\mcp_authorize( array( 'read' ) );
	check( 'authorize: success resets the state and returns true', true === M\mcp_authorize( array( 'read' ) ) && '' === M\insufficient_scope_state() );
	$GLOBALS['scopes'] = array( 'read', 'create' );
	check( 'authorize: all scopes present is true', true === M\mcp_authorize( array( 'read', 'create' ) ) );
	check( 'mcp_permission matches mcp_authorize', true === M\mcp_permission() );
	// Consent name seeding.
	$doc_name = 'AccuWeaver WP MCP';
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_GET = array( 'client_id' => $mcp );
	M\seed_client_name();
	check( 'seed: guard without IndieAuth\\Clients does nothing', array() === ( $GLOBALS['updated_terms'] ?? array() ) );
	eval( 'namespace IndieAuth; class Clients {
		public static $terms = array();
		public static $added = array();
		public static function generate_slug( $url ) { return "slug:" . $url; }
		public static function get_client( $url = null ) { return self::$terms[ $url ] ?? new \\WP_Error( "not_found" ); }
		public static function add_client( $url, $name = null ) { self::$added[] = array( $url, $name ); return array( "id" => 31, "name" => $name ); }
	}' );
	M\seed_client_name();
	check( 'seed: creates the client with the document name', IndieAuth\Clients::$added === array( array( $mcp, $doc_name ) ) );
	$logo = 'https://example.com/wp-content/plugins/accuweaver-wp-mcp/assets/logo/logo-badge-256.png';
	check( 'client document publishes logo_uri', M\build_client_document()['logo_uri'] === $logo );
	check( 'seed: new term gets the logo as its icon', array( array( 31, 'icon', $logo ) ) === $GLOBALS['term_meta'] );
	$GLOBALS['term_meta'] = array();
	IndieAuth\Clients::$added = array();
	IndieAuth\Clients::$terms[ $mcp ] = array( 'id' => 19, 'name' => 'slug:' . $mcp );
	M\seed_client_name();
	check( 'seed: replaces the fallback slug name', array( array( 19, 'indieauth_client', array( 'name' => $doc_name ) ) ) === $GLOBALS['updated_terms'] && array() === IndieAuth\Clients::$added );
	$GLOBALS['updated_terms'] = array();
	IndieAuth\Clients::$terms[ $mcp ]['name'] = 'WordPress MCP server';
	M\seed_client_name();
	check( 'seed: renames the legacy default name of an existing term', array( array( 19, 'indieauth_client', array( 'name' => $doc_name ) ) ) === $GLOBALS['updated_terms'] && array() === IndieAuth\Clients::$added );
	$GLOBALS['updated_terms'] = array();
	IndieAuth\Clients::$terms[ $mcp ]['name'] = 'AccuWeaver MCP plugin';
	M\seed_client_name();
	check( 'seed: renames the 0.6.4 name "AccuWeaver MCP plugin" of an existing term', array( array( 19, 'indieauth_client', array( 'name' => $doc_name ) ) ) === $GLOBALS['updated_terms'] && array() === IndieAuth\Clients::$added );
	$GLOBALS['updated_terms'] = array();
	IndieAuth\Clients::$terms[ $mcp ]['name'] = $doc_name;
	M\seed_client_name();
	check( 'seed: leaves a term that already has the new name', array() === $GLOBALS['updated_terms'] );
	IndieAuth\Clients::$terms[ $mcp ]['name'] = 'My custom name';
	$GLOBALS['term_meta'] = array();
	M\seed_client_name();
	check( 'seed: existing term without an icon gets the logo', array( array( 19, 'icon', $logo ) ) === $GLOBALS['term_meta'] );
	$GLOBALS['term_meta'] = array();
	IndieAuth\Clients::$terms[ $mcp ]['icon'] = 'https://example.org/own.png';
	M\seed_client_name();
	check( 'seed: keeps a stored icon', array() === $GLOBALS['term_meta'] );
	unset( IndieAuth\Clients::$terms[ $mcp ]['icon'] );
	check( 'seed: keeps a custom name', array() === $GLOBALS['updated_terms'] && array() === IndieAuth\Clients::$added );
	foreach ( array( 'AccuWeaver WordPress MCP', 'AccuWeaver MCP for WordPress' ) as $old_name ) {
		IndieAuth\Clients::$terms[ $mcp ]['name'] = $old_name;
		M\seed_client_name();
		check( 'seed: renames the stored name "' . $old_name . '" to "' . $doc_name . '"', array( array( 19, 'indieauth_client', array( 'name' => $doc_name ) ) ) === $GLOBALS['updated_terms'] && array() === IndieAuth\Clients::$added );
		$GLOBALS['updated_terms'] = array();
	}
	check( 'seed: new display name is AccuWeaver WP MCP', 'AccuWeaver WP MCP' === $doc_name );
	IndieAuth\Clients::$terms[ $mcp ]['name'] = 'My custom name';
	M\seed_client_name();
	check( 'seed: custom name still untouched after legacy migrations', array() === $GLOBALS['updated_terms'] );
	$GLOBALS['term_meta'] = array();
	IndieAuth\Clients::$terms = array();
	$_GET = array( 'client_id' => 'https://micropub.example.org/' );
	M\seed_client_name();
	check( 'seed: ignores a non-MCP client', array() === IndieAuth\Clients::$added );
	$_GET = array( 'client_id' => $mcp );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	M\seed_client_name();
	check( 'seed: GET only', array() === IndieAuth\Clients::$added );
	unset( $_SERVER['REQUEST_METHOD'] );
	$_GET = array();
	check( 'seed hook registered before force_reauth (priority 4)', isset( $GLOBALS['hooks']['login_form_indieauth'][4] ) );
	// Loopback redirect filter.
	check( 'redirect filter: pinned loopback', M\filter_redirect_uri( false, 'http://127.0.0.1:53682/callback', $mcp ) );
	check( 'redirect filter: localhost any port /oauth/callback', M\filter_redirect_uri( false, 'http://localhost:41234/oauth/callback', $mcp ) );
	foreach ( array( 'https://127.0.0.1:41234/callback', 'http://127.0.0.1:41234/callback?x=1', 'http://127.0.0.1:80/callback', 'http://127.0.0.1/callback', 'http://127.0.0.1:41234/evil', 'http://evil.example.org:41234/callback', 'http://127.0.0.1:41234/callback#f', 'http://u@127.0.0.1:41234/callback', 'http://127.0.0.1:70000/callback' ) as $bad ) {
		check( 'redirect filter rejects ' . $bad, false === M\filter_redirect_uri( false, $bad, $mcp ) );
	}
	check( 'redirect filter: non-MCP client rejected', false === M\filter_redirect_uri( false, 'http://127.0.0.1:53682/callback', 'https://micropub.example.org/' ) );
	check( 'redirect filter never lowers true', true === M\filter_redirect_uri( true, 'https://evil.example.org/', $mcp ) );
	// Kiro known client.
	$kiro = M\KIRO_CLIENT_ID;
	check( 'kiro: unset option follows ACCEPT_KIRO_DEFAULT', M\accept_kiro() === ( '1' === M\ACCEPT_KIRO_DEFAULT ) && M\is_mcp_client( $kiro ) === ( '1' === M\ACCEPT_KIRO_DEFAULT ) );
	check( 'kiro: default constant is on', '1' === M\ACCEPT_KIRO_DEFAULT );
	check( 'kiro: on by default accepts redirect', M\filter_redirect_uri( false, 'http://127.0.0.1:49321/oauth/callback', $kiro ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '1';
	// Redirect notice: hidden for accepted MCP loopback redirects only.
	check( 'notice: own client, accepted loopback on another port is hidden', '' === M\filter_redirect_notice( 'mismatch', 'http://127.0.0.1:53686/callback', $mcp ) );
	check( 'notice: kiro accepted loopback is hidden', '' === M\filter_redirect_notice( 'mismatch', 'http://127.0.0.1:49321/oauth/callback', $kiro ) );
	check( 'notice: kiro bad path keeps the notice', 'mismatch' === M\filter_redirect_notice( 'mismatch', 'http://127.0.0.1:49321/evil', $kiro ) );
	check( 'notice: own client non-loopback keeps the notice', 'mismatch' === M\filter_redirect_notice( 'mismatch', 'https://evil.example.org/callback', $mcp ) );
	check( 'notice: own client low port keeps the notice', 'mismatch' === M\filter_redirect_notice( 'mismatch', 'http://127.0.0.1:80/callback', $mcp ) );
	check( 'notice: non-MCP client keeps the notice', 'mismatch' === M\filter_redirect_notice( 'mismatch', 'http://127.0.0.1:53686/callback', 'https://micropub.example.org/' ) );
	check( 'notice: other notice names pass through', 'loopback' === M\filter_redirect_notice( 'loopback', 'http://127.0.0.1:53686/callback', $mcp ) );
	check( 'notice filter registered', isset( $GLOBALS['hooks']['indieauth_redirect_notice'] ) );
	// Kiro branding line on the consent page.
	$GLOBALS['blogname'] = 'Dev <b>Site</b> & Co';
	$html = M\kiro_branding_html( $kiro );
	check( 'branding: kiro gets the badge at 24 px', false !== strpos( $html, 'logo-badge-64.png' ) && false !== strpos( $html, 'width="24"' ) );
	check( 'branding: square badge, one-line flex layout', false !== strpos( $html, 'width:24px;height:24px' ) && false !== strpos( $html, 'object-fit:contain' ) && false !== strpos( $html, 'float:none' ) && false !== strpos( $html, 'display:flex' ) );
	check( 'branding: text names the plugin and the escaped site', false !== strpos( $html, 'Through AccuWeaver WP MCP on Dev &lt;b&gt;Site&lt;/b&gt; &amp; Co' ) && false === strpos( $html, '<b>' ) );
	check( 'branding: own client gets nothing', '' === M\kiro_branding_html( $mcp ) );
	check( 'branding: unknown client gets nothing', '' === M\kiro_branding_html( 'https://micropub.example.org/' ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '0';
	check( 'branding: kiro switched off gets nothing', '' === M\kiro_branding_html( $kiro ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '1';
	check( 'branding action registered', isset( $GLOBALS['hooks']['indieauth_authorization_client_info'] ) );
	unset( $GLOBALS['blogname'] );
	check( 'kiro: is MCP client by default', M\is_mcp_client( $kiro ) && M\is_known_client( $kiro ) && ! M\is_own_client_id( $kiro ) );
	check( 'kiro: other kiro.dev id rejected', ! M\is_mcp_client( 'https://kiro.dev/other.json' ) && ! M\is_mcp_client( 'https://evil.example/oauth/client-metadata.json' ) );
	check( 'kiro: own id is own', M\is_own_client_id( $mcp ) );
	foreach ( array( '/oauth/callback', '/kiro-mcp/oauth/callback' ) as $path ) {
		check( 'kiro redirect random port ' . $path, M\filter_redirect_uri( false, 'http://127.0.0.1:49321' . $path, $kiro ) && M\filter_redirect_uri( false, 'http://localhost:60000' . $path, $kiro ) );
	}
	foreach ( array( 'http://127.0.0.1:80/oauth/callback', 'http://127.0.0.1:1023/oauth/callback', 'http://127.0.0.1:49321/callback', 'https://127.0.0.1:49321/oauth/callback', 'http://evil.example.org:49321/oauth/callback', 'http://127.0.0.1:49321/oauth/callback?x=1',
		'http://127.0.0.1:49321@evil.example/oauth/callback', 'http://evil@127.0.0.1:49321/oauth/callback', 'http://u:p@127.0.0.1:49321/oauth/callback',
		'http://127.0.0.1:49321/oauth/callback#f', 'http://127.0.0.1:49321/oauth/callback?', 'http://127.0.0.1:49321/oauth/callback#',
		'http://127.0.0.1:49321/oauth%2fcallback', 'http://127.0.0.1:49321/oauth/callback/', 'http://127.0.0.1:49321/oauth/../oauth/callback',
		'HTTP://127.0.0.1:49321/oauth/callback', 'http://LOCALHOST:49321/oauth/callback', 'http://127.0.0.1/oauth/callback', 'http://127.0.0.1:/oauth/callback', '' ) as $bad ) {
		check( 'kiro redirect rejects ' . $bad, false === M\filter_redirect_uri( false, $bad, $kiro ) );
	}
	check( 'kiro published redirect accepted', M\is_published_redirect( $kiro, 'http://127.0.0.1:49321/oauth/callback' ) && ! M\is_published_redirect( $kiro, 'http://127.0.0.1:49321/x' ) );
	// GitHub Copilot and VS Code known clients.
	$cop = M\COPILOT_CLIENT_ID;
	$vsc = M\VSCODE_CLIENT_ID;
	check( 'copilot: default constant is on', '1' === M\ACCEPT_COPILOT_DEFAULT && M\accept_copilot() );
	check( 'copilot: allow-list has both ids, plus Kiro', array_diff( array( $cop, $vsc, $kiro ), M\known_client_ids() ) === array() );
	check( 'copilot: ids are the published documents', 'https://github.com/copilot/desktop/client-metadata.json' === $cop && 'https://vscode.dev/oauth/client-metadata.json' === $vsc );
	check( 'copilot: is MCP client, known, not own', M\is_mcp_client( $cop ) && M\is_known_client( $cop ) && M\is_mcp_client( $vsc ) && M\is_known_client( $vsc ) && ! M\is_own_client_id( $cop ) );
	check( 'copilot: other github.com / vscode.dev ids rejected', ! M\is_mcp_client( 'https://github.com/copilot/other.json' ) && ! M\is_mcp_client( 'https://vscode.dev/other.json' ) );
	foreach ( array( '/', '/callback' ) as $path ) {
		check( 'copilot redirect random port ' . $path, M\filter_redirect_uri( false, 'http://127.0.0.1:49321' . $path, $cop ) && M\filter_redirect_uri( false, 'http://localhost:60000' . $path, $cop ) );
	}
	check( 'vscode redirect random port /', M\filter_redirect_uri( false, 'http://127.0.0.1:33418/', $vsc ) && M\filter_redirect_uri( false, 'http://localhost:51000/', $vsc ) );
	check( 'vscode redirect rejects /callback and kiro paths', false === M\filter_redirect_uri( false, 'http://127.0.0.1:33418/callback', $vsc ) && false === M\filter_redirect_uri( false, 'http://127.0.0.1:33418/oauth/callback', $vsc ) );
	check( 'copilot redirect rejects kiro paths', false === M\filter_redirect_uri( false, 'http://127.0.0.1:49321/oauth/callback', $cop ) );
	check( 'kiro redirect rejects / and copilot paths', false === M\filter_redirect_uri( false, 'http://127.0.0.1:49321/', $kiro ) && false === M\filter_redirect_uri( false, 'http://127.0.0.1:49321/callback', $kiro ) );
	foreach ( array( $cop, $vsc ) as $cid ) {
		foreach ( array( 'http://127.0.0.1:80/', 'http://127.0.0.1:1023/', 'http://127.0.0.1/', 'https://127.0.0.1:49321/', 'http://evil.example.org:49321/', 'http://127.0.0.1:49321/?x=1', 'http://127.0.0.1:49321/#f', 'http://127.0.0.1:49321/?', 'http://u@127.0.0.1:49321/', 'http://127.0.0.1:49321@evil.example/', 'http://127.0.0.1:70000/', 'https://evil.example.org/', 'https://vscode.dev/redirect', 'github-app://oauth/callback', 'http://127.0.0.1:49321', '' ) as $bad ) {
			check( 'copilot/vscode redirect rejects ' . $bad . ' for ' . $cid, false === M\filter_redirect_uri( false, $bad, $cid ) );
		}
	}
	check( 'copilot: published exact redirects need no rule (never lowers true)', true === M\filter_redirect_uri( true, 'github-app://oauth/callback', $cop ) && true === M\filter_redirect_uri( true, 'https://vscode.dev/redirect', $vsc ) );
	check( 'known client without a path entry gets no loopback redirect', false === M\known_client_redirect_ok( 'http://127.0.0.1:49321/', 'https://other.example/c.json' ) );
	foreach ( array( $cop, $vsc ) as $cid ) {
		$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
		$req->set_query_params( array( 'client_id' => $cid, 'scope' => 'users read openid' ) );
		M\map_known_client_scope( null, null, $req );
		check( 'copilot/vscode scope: users dropped, read kept (' . $cid . ')', 'read' === $req->get_param( 'scope' ) );
		$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
		$req->set_query_params( array( 'client_id' => $cid, 'scope' => 'users' ) );
		M\map_known_client_scope( null, null, $req );
		check( 'copilot/vscode scope: only users gives the four, never users (' . $cid . ')', 'read create update delete' === $req->get_param( 'scope' ) );
		$_POST = array( 'client_id' => $cid, 'scope' => array( 'users', 'post', 'delete' ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		M\restrict_known_client_scope();
		unset( $_SERVER['REQUEST_METHOD'] );
		check( 'copilot/vscode consent POST: users dropped (' . $cid . ')', array( 'delete' ) === $_POST['scope'] );
		$_POST = array();
	}
	$html = M\kiro_branding_html( $cop );
	check( 'branding: copilot gets the AccuWeaver line and badge', false !== strpos( $html, 'Through AccuWeaver WP MCP on' ) && false !== strpos( $html, 'logo-badge-64.png' ) );
	check( 'branding: vscode gets the AccuWeaver line', false !== strpos( M\kiro_branding_html( $vsc ), 'Through AccuWeaver WP MCP on' ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_copilot'] = '0';
	check( 'copilot option 0: ids off, Kiro stays on', ! M\is_mcp_client( $cop ) && ! M\is_mcp_client( $vsc ) && M\is_mcp_client( $kiro ) );
	check( 'copilot option 0: no redirect, no branding', false === M\filter_redirect_uri( false, 'http://127.0.0.1:49321/callback', $cop ) && '' === M\kiro_branding_html( $cop ) && '' === M\kiro_branding_html( $vsc ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '0';
	check( 'kiro option 0 does not switch Copilot off', false === M\is_mcp_client( $kiro ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '1';
	unset( $GLOBALS['opts']['accuweaver_mcp_accept_copilot'] );
	check( 'copilot: unset option is on again', M\is_mcp_client( $cop ) );
	$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
	$req->set_query_params( array( 'client_id' => $kiro, 'scope' => 'openid email profile offline_access' ) );
	M\map_known_client_scope( null, null, $req );
	check( 'kiro scope: default set when none requested are granted', 'read create update delete' === $req->get_param( 'scope' ) );
	$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
	$req->set_query_params( array( 'client_id' => $kiro, 'scope' => 'read create update delete' ) );
	M\map_known_client_scope( null, null, $req );
	check( 'kiro scope: read create update delete requested gives those four', 'read create update delete' === $req->get_param( 'scope' ) );
	$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
	$req->set_query_params( array( 'client_id' => $kiro, 'scope' => 'read create' ) );
	M\map_known_client_scope( null, null, $req );
	check( 'kiro scope: a narrower request stays narrow', 'read create' === $req->get_param( 'scope' ) );
	check( 'prm scopes_supported matches challenge', $doc['scopes_supported'] === M\MCP_SCOPES );
	$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
	$req->set_query_params( array( 'client_id' => $kiro, 'scope' => 'openid read users' ) );
	M\map_known_client_scope( null, null, $req );
	check( 'kiro scope: users dropped, read kept', 'read' === $req->get_param( 'scope' ) );
	foreach ( array( array( 'read', 'x' ), 'users', null ) as $weird ) {
		$req = new WP_REST_Request( 'POST', '/indieauth/1.0/auth' );
		$req->set_query_params( array( 'client_id' => $kiro, 'scope' => $weird ) );
		M\map_known_client_scope( null, null, $req );
		check( 'kiro scope: odd input ' . json_encode( $weird ), is_string( $req->get_param( 'scope' ) ) && false === strpos( $req->get_param( 'scope' ), 'users' ) );
	}
	check( 'kiro scopes: array input falls back to the default set', array( 'read', 'create', 'update', 'delete' ) === M\known_client_scopes( array( 'users', array( 'read' ) ), true ) );
	check( 'kiro scopes: array scope kept without fallback', array( 'read' ) === M\known_client_scopes( array( 'users', 'read', 1 ), false ) && array() === M\known_client_scopes( array( 'users' ), false ) );
	check( 'kiro scope hook registered before re-auth', isset( $GLOBALS['hooks']['login_form_indieauth'][3] ) );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_GET = array( 'client_id' => $kiro, 'scope' => 'users read profile' );
	M\restrict_known_client_scope();
	check( 'kiro wp-login GET: users dropped', 'read' === $_GET['scope'] );
	$_GET = array( 'client_id' => $kiro, 'scope' => 'users' );
	M\restrict_known_client_scope();
	check( 'kiro wp-login GET: only users gives the default set', 'read create update delete' === $_GET['scope'] );
	$_GET = array( 'client_id' => $kiro );
	M\restrict_known_client_scope();
	check( 'kiro wp-login GET: no scope gives the default set', 'read create update delete' === $_GET['scope'] );
	$_GET = array( 'client_id' => $kiro, 'scope' => array( 'users' ) );
	M\restrict_known_client_scope();
	check( 'kiro wp-login GET: array scope gives the default set', 'read create update delete' === $_GET['scope'] );
	$_GET = array( 'client_id' => $mcp, 'scope' => 'users' );
	M\restrict_known_client_scope();
	check( 'kiro wp-login GET: own client untouched', 'users' === $_GET['scope'] );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array( 'client_id' => $kiro, 'scope' => array( 'users', 'post', 'delete' ) );
	M\restrict_known_client_scope();
	check( 'kiro consent POST: users and post dropped', array( 'delete' ) === $_POST['scope'] );
	$_POST = array( 'client_id' => $kiro );
	M\restrict_known_client_scope();
	check( 'kiro consent POST: no scope stays empty', array() === $_POST['scope'] );
	$_POST = array( 'client_id' => $kiro, 'scope' => 'users' );
	M\restrict_known_client_scope();
	check( 'kiro consent POST: string scope cannot grant users', array() === $_POST['scope'] );
	$_POST = array( 'client_id' => $mcp, 'scope' => array( 'users' ) );
	M\restrict_known_client_scope();
	check( 'kiro consent POST: own client untouched', array( 'users' ) === $_POST['scope'] );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '0';
	$_POST = array( 'client_id' => $kiro, 'scope' => array( 'users' ) );
	M\restrict_known_client_scope();
	check( 'kiro scope hook: inert when Kiro is off', array( 'users' ) === $_POST['scope'] );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '1';
	$_POST = array();
	$_GET = array();
	unset( $_SERVER['REQUEST_METHOD'] );
	$req = new WP_REST_Request( 'GET', '/indieauth/1.0/auth' );
	$req->set_query_params( array( 'client_id' => $mcp, 'scope' => 'email profile' ) );
	M\map_known_client_scope( null, null, $req );
	check( 'kiro scope: own client untouched', array() === $req->params );
	$req = new WP_REST_Request( 'GET', '/indieauth/1.0/token' );
	$req->set_query_params( array( 'client_id' => $kiro, 'scope' => 'x' ) );
	M\map_known_client_scope( null, null, $req );
	check( 'kiro scope: other routes untouched', array() === $req->params );
	IndieAuth\Clients::$added = array();
	M\seed_client_name_for( $kiro );
	check( 'kiro: name seeding skipped', array() === IndieAuth\Clients::$added );
	check( 'kiro: icon seeding skipped', array() === $GLOBALS['term_meta'] );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '0';
	check( 'kiro: option 0 switches it off', ! M\is_mcp_client( $kiro ) && false === M\filter_redirect_uri( false, 'http://127.0.0.1:49321/oauth/callback', $kiro ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '1';
	$GLOBALS['logged_in'] = true;
	$kq = array( 'client_id' => $kiro, 'redirect_to' => 'http://127.0.0.1:49321/oauth/callback', 'state' => 'st', 'scope' => 'read' );
	$ku = M\reauth_redirect_url( 'GET', $kq );
	check( 'kiro: forced re-auth applies', is_string( $ku ) && false !== strpos( $ku, 'reauth=1' ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '0';
	check( 'kiro: no forced re-auth when off', null === M\reauth_redirect_url( 'GET', $kq ) );
	$GLOBALS['opts']['accuweaver_mcp_accept_kiro'] = '1';
	$GLOBALS['filters']['accuweaver_mcp_accept_kiro'] = false;
	check( 'kiro: filter can switch it off', ! M\accept_kiro() && ! M\is_mcp_client( $kiro ) );
	unset( $GLOBALS['filters']['accuweaver_mcp_accept_kiro'] );
	$GLOBALS['filters']['accuweaver_mcp_known_client_ids'] = array();
	check( 'kiro: known-ids filter can empty the list', ! M\is_known_client( $kiro ) );
	unset( $GLOBALS['filters']['accuweaver_mcp_known_client_ids'] );
	unset( $GLOBALS['opts']['accuweaver_mcp_accept_kiro'] );
	check( 'boot registers scope mapping', isset( $GLOBALS['hooks']['rest_pre_dispatch'][5] ) );
	// Fresh token.
	$tok = M\fresh_token( $mcp, 'st', 1000 );
	check( 'fresh token valid', M\valid_fresh_token( $tok, $mcp, 'st', 1100 ) );
	check( 'fresh token expired', ! M\valid_fresh_token( $tok, $mcp, 'st', 1000 + 301 ) );
	check( 'fresh token tampered', ! M\valid_fresh_token( '9999999999.' . explode( '.', $tok )[1], $mcp, 'st', 1100 ) && ! M\valid_fresh_token( $tok . '0', $mcp, 'st', 1100 ) );
	check( 'fresh token other client', ! M\valid_fresh_token( $tok, 'https://other.example.org/c', 'st', 1100 ) );
	check( 'fresh token other state', ! M\valid_fresh_token( $tok, $mcp, 'other', 1100 ) );
	check( 'fresh token junk', ! M\valid_fresh_token( null, $mcp, 'st' ) && ! M\valid_fresh_token( 'abc', $mcp, 'st' ) && ! M\valid_fresh_token( array(), $mcp, 'st' ) );
	// Forced re-auth.
	$q = array( 'client_id' => $mcp, 'redirect_to' => 'http://127.0.0.1:53682/callback', 'state' => 'st', 'scope' => 'read' );
	$GLOBALS['logged_in'] = true;
	$url = M\reauth_redirect_url( 'GET', $q );
	check( 'reauth: logged-in MCP request goes to login with reauth=1', is_string( $url ) && false !== strpos( $url, 'reauth=1' ) && false !== strpos( $url, rawurlencode( 'awmcp_fresh=' ) ) );
	check( 'reauth: client-supplied fresh param is replaced', is_string( M\reauth_redirect_url( 'GET', $q + array( 'awmcp_fresh' => '1.abc' ) ) ) );
	$q2 = $q + array( 'awmcp_fresh' => M\fresh_token( $mcp, 'st' ) );
	check( 'reauth: valid fresh token continues', null === M\reauth_redirect_url( 'GET', $q2 ) );
	check( 'reauth: fresh token for another state does not continue', is_string( M\reauth_redirect_url( 'GET', array_merge( $q2, array( 'state' => 'zz' ) ) ) ) );
	check( 'reauth: POST is untouched', null === M\reauth_redirect_url( 'POST', $q ) );
	check( 'reauth: non-MCP client is untouched', null === M\reauth_redirect_url( 'GET', array_merge( $q, array( 'client_id' => 'https://micropub.example.org/' ) ) ) );
	check( 'reauth: missing client_id is untouched', null === M\reauth_redirect_url( 'GET', array( 'state' => 'st' ) ) );
	$GLOBALS['logged_in'] = false;
	$url = M\reauth_redirect_url( 'GET', $q );
	check( 'reauth: logged-out request signs in once, with the fresh param and no reauth flag', is_string( $url ) && false === strpos( $url, 'reauth=1' ) && false !== strpos( $url, rawurlencode( 'awmcp_fresh=' ) ) );
	$GLOBALS['logged_in'] = true;
	foreach ( array( '0', 0, false ) as $off ) {
		$GLOBALS['opts']['accuweaver_mcp_force_reauth'] = $off;
		check( 'reauth: setting off (' . var_export( $off, true ) . ') is untouched', null === M\reauth_redirect_url( 'GET', $q ) );
	}
	$GLOBALS['opts']['accuweaver_mcp_force_reauth'] = '1';
	check( 'reauth: setting on redirects', is_string( M\reauth_redirect_url( 'GET', $q ) ) );
	unset( $GLOBALS['opts']['accuweaver_mcp_force_reauth'] );
	check( 'reauth: unset setting is on', M\force_reauth_enabled() );
	$GLOBALS['filters']['accuweaver_mcp_force_reauth'] = false;
	check( 'reauth: filter can turn it off', null === M\reauth_redirect_url( 'GET', $q ) );
	unset( $GLOBALS['filters']['accuweaver_mcp_force_reauth'] );
	check( 'reauth: sanitize', 0 === M\sanitize_force_reauth( '0' ) && 0 === M\sanitize_force_reauth( '' ) && 1 === M\sanitize_force_reauth( '1' ) );
	// Consent nonce: a failed nonce gets a 403 page, a valid one falls through.
	$GLOBALS['logged_in'] = true;
	check( 'nonce: missing fails', M\consent_nonce_failed( 'POST', array() ) );
	check( 'nonce: invalid fails', M\consent_nonce_failed( 'POST', array( '_wpnonce' => 'bad' ) ) );
	check( 'nonce: valid passes', ! M\consent_nonce_failed( 'POST', array( '_wpnonce' => 'good' ) ) );
	check( 'nonce: GET is untouched', ! M\consent_nonce_failed( 'GET', array() ) );
	$GLOBALS['logged_in'] = false;
	check( 'nonce: logged out is left to IndieAuth', ! M\consent_nonce_failed( 'POST', array( '_wpnonce' => 'bad' ) ) );
	$GLOBALS['logged_in'] = true;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array( '_wpnonce' => 'bad' );
	M\consent_nonce_check();
	check( 'nonce: bad nonce dies with 403 and message', 403 === ( $GLOBALS['died']['args']['response'] ?? 0 ) && false !== strpos( $GLOBALS['died']['msg'] ?? '', 'expired' ) );
	$GLOBALS['died'] = null;
	$_POST = array( '_wpnonce' => 'good' );
	M\consent_nonce_check();
	check( 'nonce: good nonce does not die', null === $GLOBALS['died'] );
	unset( $_SERVER['REQUEST_METHOD'] );
	$_POST = array();
	$GLOBALS['logged_in'] = false;
	check( 'nonce hook registered at priority 5', isset( $GLOBALS['hooks']['login_form_indieauth'][5] ) && 2 === count( $GLOBALS['hooks']['login_form_indieauth'][5] ) );
	check( 'reauth hook registered before IndieAuth (priority 5)', isset( $GLOBALS['hooks']['login_form_indieauth'][5] ) );
	check( 'boot registers 401 filter and redirect filter', isset( $GLOBALS['hooks']['rest_post_dispatch'][10] ) && isset( $GLOBALS['hooks']['indieauth_verify_redirect_uri'][10] ) );
	// Adapter loading with an autoloadable but not loaded WP\MCP\Plugin (Jetpack Autoloader classmap case).
	require __DIR__ . '/adapter-test.php';
	// Tools module (registry, access, execute, server).
	require __DIR__ . '/tools-test.php';
	// Bundled IndieAuth loader, notices, refresh setting. Needs the stubs tools-test.php defines.
	require __DIR__ . '/loader-test.php';
	// Uninstall.
	require __DIR__ . '/uninstall-test.php';
	// Changelog, docs and setup page wording.
	require __DIR__ . '/docs-test.php';
	exit( $fail ? 1 : 0 );
}
