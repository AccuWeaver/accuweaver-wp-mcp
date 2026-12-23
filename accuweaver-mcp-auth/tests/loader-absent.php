<?php
/**
 * Loader cases that need the IndieAuth class to be absent. Run as a child process by run.php (the parent already
 * declares IndieAuth\IndieAuth). Prints ok/FAIL lines and exits 1 on failure.
 */
namespace {
	define( 'ABSPATH', __DIR__ );
	$GLOBALS['hooks'] = array();
	$GLOBALS['loads'] = 0;
	$GLOBALS['calls'] = array();
	function add_action( $t, $cb, $prio = 10 ) { $GLOBALS['hooks'][ $t ][ $prio ][] = $cb; }
	function __( $s ) { return $s; }
	function get_file_data( $file, $headers ) {
		return preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', (string) file_get_contents( $file ), $m ) ? array( 'Version' => $m[1] ) : array( 'Version' => '' );
	}
	function wp_next_scheduled() { return $GLOBALS['next_scheduled'] ?? false; }
	$fail = 0;
	function check( $name, $ok ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { $fail++; } }
	require dirname( __DIR__ ) . '/includes/bundled-indieauth.php';
	$dir  = sys_get_temp_dir() . '/awmcp-absent-' . getmypid();
	mkdir( $dir );
	$stub = $dir . '/indieauth.php';
	file_put_contents(
		$stub,
		"<?php\n/**\n * Version: 5.1.0.2-accuweaver\n */\nnamespace IndieAuth;\n\$GLOBALS['loads']++;\n"
		. "define( 'INDIEAUTH_PLUGIN_VERSION', '5.1.0.2-accuweaver' );\n"
		. "class IndieAuth {\n\tpublic static function activation() { \$GLOBALS['calls'][] = 'activation'; }\n\tpublic static function deactivation() { \$GLOBALS['calls'][] = 'deactivation'; }\n\tpublic static function schedule() { \$GLOBALS['calls'][] = 'schedule'; }\n}\n"
		. "function indieauth_get_refresh_lifetime( \$e ) { return \$e + 300; }\n"
	);
	use AccuWeaver\McpAuth as M;
	// Unreadable file: none.
	check( 'absent: no IndieAuth class before the load', ! class_exists( 'IndieAuth\IndieAuth', false ) );
	check( 'absent: unreadable file gives none', M\SOURCE_NONE === M\load_bundled_indieauth( $dir . '/missing.php' ) && 0 === $GLOBALS['loads'] );
	M\indieauth_source_cache( false );
	check( 'absent: readable file gives bundled', M\SOURCE_BUNDLED === M\load_bundled_indieauth( $stub ) );
	check( 'absent: the bundled file was required once', 1 === $GLOBALS['loads'] );
	check( 'absent: a second call does not load again and stays bundled', M\SOURCE_BUNDLED === M\load_bundled_indieauth( $stub ) && 1 === $GLOBALS['loads'] );
	check( 'absent: loader hooks the cron self-heal on init', isset( $GLOBALS['hooks']['init'][10] ) );
	$info = M\indieauth_source();
	check( 'absent: source info shows bundled, versions and refresh support', M\SOURCE_BUNDLED === $info['source'] && '5.1.0.2-accuweaver' === $info['version'] && '' !== $info['bundled_version'] && true === $info['refresh_supported'] );
	M\activate_bundled_indieauth();
	check( 'absent: bundled activation calls IndieAuth activation', array( 'activation' ) === $GLOBALS['calls'] );
	M\deactivate_bundled_indieauth();
	check( 'absent: bundled deactivation calls IndieAuth deactivation', array( 'activation', 'deactivation' ) === $GLOBALS['calls'] );
	$GLOBALS['calls'] = array();
	M\ensure_cleanup_scheduled();
	check( 'absent: cron self-heal schedules a missing event', array( 'schedule' ) === $GLOBALS['calls'] );
	unlink( $stub );
	rmdir( $dir );
	exit( $fail ? 1 : 0 );
}
