<?php
/**
 * Child process for uninstall-test.php: runs ../uninstall.php with stubbed WordPress functions and prints a JSON log.
 * Usage: php uninstall-case.php guard|single|multi
 */
$scenario = $argv[1] ?? '';
$log      = array();
if ( 'guard' !== $scenario ) {
	define( 'WP_UNINSTALL_PLUGIN', 'accuweaver-wp-mcp/accuweaver-wp-mcp.php' );
}
function delete_option( $k ) { global $log; $log[] = 'delete:' . $k; return true; }
function is_multisite() { global $scenario; return 'multi' === $scenario; }
function get_sites( $args ) { global $log; $log[] = 'get_sites:' . wp_json_encode_stub( $args ); return array( 3, 5 ); }
function switch_to_blog( $id ) { global $log; $log[] = 'switch:' . $id; return true; }
function restore_current_blog() { global $log; $log[] = 'restore'; return true; }
function wp_json_encode_stub( $v ) { return json_encode( $v ); }
register_shutdown_function( function () { global $log; echo json_encode( $log ); } );
require dirname( __DIR__ ) . '/uninstall.php';
