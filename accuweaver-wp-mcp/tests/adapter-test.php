<?php
/**
 * Regression test (0.6.2): the adapter class is autoloadable, but no separate adapter plugin is loaded. Required by
 * run.php before tools-test.php declares WP\MCP\Plugin, and shares check().
 */
namespace {
	use AccuWeaver\McpAuth\Tools as T;
	require_once dirname( __DIR__ ) . '/includes/tools/server.php';
	$GLOBALS['autoload_probe'] = array();
	spl_autoload_register(
		static function ( $class ) {
			if ( 'WP\MCP\Plugin' === $class ) {
				$GLOBALS['autoload_probe'][] = $class; // A Jetpack classmap would define it here.
			}
		}
	);
	check( 'adapter: vendored copy loads when the class is only autoloadable', true === T\load_vendored_adapter( __DIR__ . '/adapter-stub.php' ) && 1 === $GLOBALS['adapter_stub_loaded'] );
	check( 'adapter: the check does not trigger the autoloader', array() === $GLOBALS['autoload_probe'] );
}
