<?php
/**
 * Bundled IndieAuth loader, notices and refresh idle limit checks. Required by run.php after tools-test.php; shares
 * check(). The cases that need the IndieAuth class to be absent run in a child process (loader-absent.php), because
 * run.php already declares class IndieAuth\IndieAuth.
 */
namespace {
	use AccuWeaver\McpAuth as M;
	if ( ! function_exists( 'add_option' ) ) {
		function add_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
	}
	if ( ! function_exists( 'wp_next_scheduled' ) ) {
		function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['next_scheduled'] ?? false; }
	}
	if ( ! function_exists( 'esc_attr' ) ) {
		function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	}
	if ( ! function_exists( 'esc_html' ) ) {
		function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	}
	if ( ! function_exists( 'esc_html__' ) ) {
		function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
	}
	$GLOBALS['denied_cap'] = '';
	// Standalone: an IndieAuth class is present (run.php stub), so the bundled file must not be required.
	$marker = sys_get_temp_dir() . '/awmcp-loader-marker-' . getmypid() . '.php';
	file_put_contents( $marker, '<?php $GLOBALS["marker_loaded"] = true;' );
	M\indieauth_source_cache( false );
	check( 'loader: class present gives standalone', M\SOURCE_STANDALONE === M\load_bundled_indieauth( $marker ) );
	check( 'loader: standalone does not require the bundled file', empty( $GLOBALS['marker_loaded'] ) );
	check( 'loader: standalone result is kept on a second call', M\SOURCE_STANDALONE === M\load_bundled_indieauth( $marker ) && empty( $GLOBALS['marker_loaded'] ) );
	unlink( $marker );
	check( 'loader: runs on plugins_loaded priority 1', isset( $GLOBALS['hooks']['plugins_loaded'][1] ) );
	check( 'loader: plugins_loaded calls the no-argument wrapper', in_array( 'AccuWeaver\McpAuth\boot_bundled_indieauth', $GLOBALS['hooks']['plugins_loaded'][1] ?? array(), true ) );
	// activate() and deactivate() call IndieAuth only for the bundled source.
	IndieAuth\IndieAuth::$calls = array();
	M\activate();
	M\deactivate();
	check( 'standalone: activate and deactivate leave IndieAuth alone', array() === IndieAuth\IndieAuth::$calls );
	M\indieauth_source_cache( M\SOURCE_BUNDLED );
	IndieAuth\IndieAuth::$calls = array();
	M\activate();
	check( 'bundled: activate runs IndieAuth activation once', array( 'activation' ) === IndieAuth\IndieAuth::$calls );
	M\deactivate();
	check( 'bundled: deactivate runs IndieAuth deactivation', array( 'activation', 'deactivation' ) === IndieAuth\IndieAuth::$calls );
	// Cron self-heal.
	IndieAuth\IndieAuth::$calls = array();
	$GLOBALS['next_scheduled'] = false;
	M\ensure_cleanup_scheduled();
	check( 'cron: bundled and missing event is scheduled', array( 'schedule' ) === IndieAuth\IndieAuth::$calls );
	IndieAuth\IndieAuth::$calls = array();
	$GLOBALS['next_scheduled'] = 1700000000;
	M\ensure_cleanup_scheduled();
	check( 'cron: existing event is left alone', array() === IndieAuth\IndieAuth::$calls );
	$GLOBALS['next_scheduled'] = false;
	M\indieauth_source_cache( M\SOURCE_STANDALONE );
	M\ensure_cleanup_scheduled();
	check( 'cron: standalone source never schedules', array() === IndieAuth\IndieAuth::$calls );
	// Source info.
	$info = M\indieauth_source();
	check( 'source: standalone with bundled version and no refresh support', M\SOURCE_STANDALONE === $info['source'] && '9.9.9' === $info['bundled_version'] && false === $info['refresh_supported'] );
	M\indieauth_source_cache( false );
	check( 'source: before the loader runs it is none', M\SOURCE_NONE === M\indieauth_source()['source'] );
	// Notices.
	$mk = function ( $source, $version, $bundled = '5.1.0.3-accuweaver', $supported = true ) {
		return array( 'source' => $source, 'version' => $version, 'bundled_version' => $bundled, 'refresh_supported' => $supported );
	};
	$n = M\indieauth_notice( $mk( 'bundled', '5.1.0.3-accuweaver' ) );
	check( 'notice: bundled is info and names the version', 'info' === $n['level'] && false !== strpos( $n['text'], 'bundled IndieAuth 5.1.0.3-accuweaver' ) );
	$n = M\indieauth_notice( $mk( 'bundled', '5.1.0.3-accuweaver', '5.1.0.3-accuweaver', false ) );
	check( 'notice: bundled source stays info when refresh_supported is false', 'info' === $n['level'] && false !== strpos( $n['text'], 'bundled IndieAuth' ) );
	$n = M\indieauth_notice( $mk( 'standalone', '5.1.0.3-accuweaver' ) );
	check( 'notice: standalone fork of the same version is info', 'info' === $n['level'] && false !== strpos( $n['text'], 'installed IndieAuth plugin 5.1.0.3-accuweaver' ) && false !== strpos( $n['text'], 'bundled copy 5.1.0.3-accuweaver is not loaded' ) );
	$n = M\indieauth_notice( $mk( 'standalone', '5.2.0.0-accuweaver' ) );
	check( 'notice: standalone newer fork is info', 'info' === $n['level'] );
	$n = M\indieauth_notice( $mk( 'standalone', '5.1.0', '5.1.0.3-accuweaver', false ) );
	check( 'notice: stock 5.1.0 without refresh support is a warning about the idle limit', 'warning' === $n['level'] && false !== strpos( $n['text'], 'has no effect' ) );
	$n = M\indieauth_notice( $mk( 'standalone', '5.1.0.2-accuweaver', '5.1.0.3-accuweaver', false ) );
	check( 'notice: fork-looking version without refresh support is a warning, has no effect', 'warning' === $n['level'] && false !== strpos( $n['text'], 'has no effect' ) );
	$n = M\indieauth_notice( $mk( 'standalone', '5.1.0.2-accuweaver' ) );
	check( 'notice: older supported copy is a warning that the setting works', 'warning' === $n['level'] && false !== strpos( $n['text'], 'setting works' ) && false !== strpos( $n['text'], 'older than the bundled one' ) && false !== strpos( $n['text'], '5.1.0.2-accuweaver' ) && false !== strpos( $n['text'], '5.1.0.3-accuweaver' ) && false === strpos( $n['text'], 'has no effect' ) );
	$n = M\indieauth_notice( $mk( 'standalone', '' ) );
	check( 'notice: unknown version with refresh support is info', 'info' === $n['level'] );
	$n = M\indieauth_notice( $mk( 'standalone', '5.1.0' ) );
	check( 'notice: non-fork version string with refresh support (newer capability) is not "no effect"', false === strpos( $n['text'], 'has no effect' ) );
	$n = M\indieauth_notice( $mk( 'standalone', '5.9.0' ) );
	check( 'notice: non-fork version with refresh support, not older, is info', 'info' === $n['level'] );
	check( 'notice: none gives no notice (the missing notice covers it)', null === M\indieauth_notice( $mk( 'none', '' ) ) );
	check( 'source text: bundled, standalone, none', false !== strpos( M\indieauth_source_text( $mk( 'bundled', '5.1.0.3-accuweaver' ) ), 'Bundled with this plugin (5.1.0.3-accuweaver)' ) && false !== strpos( M\indieauth_source_text( $mk( 'standalone', '5.1.0', '5.1.0.3-accuweaver', false ) ), 'bundled copy (5.1.0.3-accuweaver) is not loaded' ) && 'None available' === M\indieauth_source_text( $mk( 'none', '' ) ) );
	// Refresh days setting.
	check( 'refresh: default is 30 days in seconds', 30 === M\DEFAULT_REFRESH_DAYS && 2592000 === M\managed_refresh_expires_in( 12345 ) );
	foreach ( array( 5 => 5, '7' => 7, 0 => 1, -3 => 1, 500 => 90, 91 => 90, 90 => 90, 1 => 1 ) as $in => $want ) {
		$GLOBALS['opts']['accuweaver_mcp_refresh_days'] = $in;
		check( 'refresh: saved ' . $in . ' gives ' . $want . ' days', $want === M\refresh_days() && $want * 86400 === M\managed_refresh_expires_in( 12345, 14400 ) );
	}
	$GLOBALS['opts']['accuweaver_mcp_refresh_days'] = 'abc';
	check( 'refresh: junk saved value gives the default', 30 === M\refresh_days() && 2592000 === M\managed_refresh_expires_in( 12345 ) );
	unset( $GLOBALS['opts']['accuweaver_mcp_refresh_days'] );
	check( 'refresh: sanitize clamps to 1..90 and junk gives 30', 1 === M\sanitize_refresh_days( '0' ) && 90 === M\sanitize_refresh_days( '1000' ) && 45 === M\sanitize_refresh_days( '45' ) && 30 === M\sanitize_refresh_days( 'x' ) && 30 === M\sanitize_refresh_days( null ) );
	$main = (string) file_get_contents( dirname( __DIR__ ) . '/accuweaver-mcp-auth.php' );
	check( 'refresh: indieauth_refresh_expires_in filter registered at priority 20', isset( $GLOBALS['hooks']['indieauth_refresh_expires_in'][20] ) && in_array( 'AccuWeaver\McpAuth\managed_refresh_expires_in', $GLOBALS['hooks']['indieauth_refresh_expires_in'][20], true ) );
	check( 'refresh: filter takes 2 arguments', false !== strpos( $main, "'indieauth_refresh_expires_in', __NAMESPACE__ . '\\managed_refresh_expires_in', 20, 2 )" ) );
	check( 'refresh: default_option filter is not registered', ! isset( $GLOBALS['hooks']['default_option_indieauth_refresh_expires_in'] ) );
	check( 'refresh: managed filter registered', isset( $GLOBALS['hooks']['indieauth_refresh_expires_in_managed'] ) );
	$GLOBALS['opts']['accuweaver_mcp_refresh_days'] = 45;
	check( 'refresh: managed value for 45 days ignores the incoming value', 3888000 === M\managed_refresh_expires_in( 12345 ) );
	$GLOBALS['opts']['accuweaver_mcp_refresh_days'] = 1000;
	check( 'refresh: managed value for 1000 is 90 days', 7776000 === M\managed_refresh_expires_in( 12345 ) );
	$msg = M\refresh_managed_message( false );
	check( 'refresh: managed message is non-empty and names the days', '' !== $msg && false !== strpos( $msg, '90 days' ) );
	unset( $GLOBALS['opts']['accuweaver_mcp_refresh_days'] );
	check( 'refresh: setting registered on admin_init', isset( $GLOBALS['hooks']['admin_init'][10] ) && in_array( 'AccuWeaver\McpAuth\register_refresh_days_setting', $GLOBALS['hooks']['admin_init'][10], true ) );
	$off = M\refresh_days_field_html( 30, false );
	$on  = M\refresh_days_field_html( 30, true );
	check( 'field: disabled with an explanation when the IndieAuth in use lacks support', false !== strpos( $off, ' disabled>' ) && false !== strpos( $off, 'This setting is inactive' ) );
	check( 'field: enabled when supported, with min 1 and max 90', false === strpos( $on, 'disabled' ) && false !== strpos( $on, 'min="1"' ) && false !== strpos( $on, 'max="90"' ) && false !== strpos( $on, 'value="30"' ) );
	check( 'limit text: unsupported says so', false !== strpos( M\refresh_limit_text( false, 30, null ), 'Not supported' ) );
	check( 'limit text: plugin setting', '30 days (2592000 s), setting of this plugin' === M\refresh_limit_text( true, 30, 2592000 ) );
	check( 'limit text: never mentions a saved option', false === strpos( M\refresh_limit_text( true, 30, 86400 ), 'saved option' ) );
	check( 'field: ignored saved value note shown when supported and saved above 0', false !== strpos( M\refresh_days_field_html( 30, true, '86400' ), 'A saved IndieAuth value of 86400 seconds is ignored.' ) );
	check( 'field: no ignored note when saved is 0, null or unsupported', false === strpos( M\refresh_days_field_html( 30, true, '0' ), 'ignored' ) && false === strpos( M\refresh_days_field_html( 30, true, null ), 'ignored' ) && false === strpos( M\refresh_days_field_html( 30, false, '86400' ), 'is ignored' ) );
	// Header: no Requires Plugins line.
	$head = (string) file_get_contents( dirname( __DIR__ ) . '/accuweaver-mcp-auth.php', false, null, 0, 2000 );
	check( 'header: no Requires Plugins', false === stripos( $head, 'Requires Plugins' ) );
	// Child process: class absent.
	$out = array();
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/loader-absent.php' ) . ' 2>&1', $out, $code );
	echo implode( "\n", $out ) . "\n";
	check( 'loader-absent.php (class-absent cases in a child process) exits 0', 0 === $code );
}
