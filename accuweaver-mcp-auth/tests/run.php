<?php
/**
 * Standalone checks, no WordPress needed: `php wordpress-plugin/accuweaver-mcp-auth/tests/run.php`.
 * WordPress and IndieAuth functions are stubbed. Exits 1 on failure.
 */
namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'WEEK_IN_SECONDS', 604800 );
	$GLOBALS['opts']     = array();
	$GLOBALS['current']  = '';
	$GLOBALS['filters']  = array();
	$GLOBALS['hooks']    = array();
	function add_action() {}
	function add_filter( $t, $cb, $prio = 10 ) { $GLOBALS['hooks'][ $t ][ $prio ][] = $cb; }
	function register_activation_hook() {}
	function rest_url( $p = '' ) { return 'https://example.com/wp-json/' . $p; }
	function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
	function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
	function home_url( $p = '' ) { return 'https://example.com/'; }
	function site_url( $p = '' ) { return $GLOBALS['site'] ?? 'https://example.com'; }
	function sanitize_text_field( $s ) { return $s; }
	function wp_unslash( $s ) { return $s; }
	function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
	function apply_filters( $t, $v ) { return array_key_exists( $t, $GLOBALS['filters'] ) ? $GLOBALS['filters'][ $t ] : $v; }
	function __( $s ) { return $s; }
	function esc_url_raw( $s ) { return $s; }
	function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
}
namespace {
	class WP_REST_Response {
		public $headers;
		public $data;
		public function __construct( $d = null, $s = 200, $h = array() ) { $this->data = $d; $this->headers = $h; }
	}
}
namespace IndieAuth {
	class IndieAuth {}
	function indieauth_get_client_id() { return $GLOBALS['current']; }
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
	require dirname( __DIR__ ) . '/accuweaver-mcp-auth.php';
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
	$bd = M\bundle_data();
	check( 'bundle: mcp server is the pinned versioned .tgz, never a bare npm name', 1 === preg_match( '#^https://github\\.com/roboweaver/wordpress-mcp-server/releases/download/v[0-9.]+/wordpress-mcp-server-[0-9.]+\\.tgz$#', $bd['mcp_server']['assetUrl'] ?? '' ) );
	check( 'bundle data has both entries with sha256', 64 === strlen( $bd['mcp_server']['sha256'] ?? '' ) && 64 === strlen( $bd['indieauth_fork']['sha256'] ?? '' ) && 'fork' === M\indieauth_build( $bd['indieauth_fork']['version'] ) );
	exit( $fail ? 1 : 0 );
}
