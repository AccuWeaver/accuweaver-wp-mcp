<?php
/**
 * Tests uninstall.php in child processes (it declares a function and runs at include time). Required by run.php.
 */
namespace {
	function uninstall_run( $scenario ) {
		$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/uninstall-case.php' ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1' );
		$log = json_decode( (string) $out, true );
		return is_array( $log ) ? $log : array( 'raw:' . $out );
	}
	$uninstall_opts = array( 'accuweaver_mcp_force_reauth', 'accuweaver_mcp_refresh_days', 'accuweaver_mcp_accept_kiro', 'accuweaver_mcp_accept_copilot', 'accuweaver_mcp_client_ids' );
	$uninstall_del  = static function ( $opts ) { return array_map( static function ( $o ) { return 'delete:' . $o; }, $opts ); };

	$log = uninstall_run( 'guard' );
	check( 'uninstall: without WP_UNINSTALL_PLUGIN nothing is deleted', array() === $log );

	$log = uninstall_run( 'single' );
	check( 'uninstall: single site deletes exactly the five plugin options', $uninstall_del( $uninstall_opts ) === $log );
	check( 'uninstall: indieauth_* options and tokens are not deleted', array() === preg_grep( '/indieauth|token|client_(?!ids)/', $log ) );

	$log      = uninstall_run( 'multi' );
	$expected = array( 'get_sites:{"fields":"ids","number":0}' );
	foreach ( array( 3, 5 ) as $site ) {
		$expected = array_merge( $expected, array( 'switch:' . $site ), $uninstall_del( $uninstall_opts ), array( 'restore' ) );
	}
	check( 'uninstall: multisite visits every site, deletes the options and restores each blog', $expected === $log );
}
