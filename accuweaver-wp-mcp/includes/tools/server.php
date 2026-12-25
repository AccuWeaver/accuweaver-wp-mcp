<?php
/**
 * Tools module: loads the vendored WordPress/mcp-adapter, registers the abilities and creates the MCP server on the
 * same URL the auth module protects. Needs WordPress 6.9 or later (Abilities API). Below that the module stays off
 * and an admin notice says so; sign-in keeps working.
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth\Tools;
defined( 'ABSPATH' ) || exit;
const SERVER_ID = 'accuweaver-mcp';
/**
 * Admin notice shown while WordPress lacks the Abilities API.
 */
function unsupported_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>'
		. esc_html__( 'AccuWeaver WP MCP serves its WordPress tools on WordPress 6.9 or later. Sign-in works, but no tools are offered until WordPress is updated.', 'accuweaver-wp-mcp' )
		. '</p></div>';
}
/**
 * Load the vendored adapter unless a separately installed one is already loaded. The check must not autoload: the
 * vendored copy registers a Jetpack Autoloader classmap, and Jetpack caches plugin paths in a transient, so on some
 * requests an autoloading class_exists() would load WP\MCP\Plugin from our own copy and skip the load below, and
 * the MCP route would vanish.
 *
 * @param string|null $file Adapter main file, for tests. Default: the vendored copy.
 * @return bool Whether the vendored copy was loaded by this call.
 */
function load_vendored_adapter( $file = null ) {
	if ( class_exists( 'WP\MCP\Plugin', false ) ) {
		return false;
	}
	$file = null === $file ? dirname( __DIR__, 2 ) . '/lib/mcp-adapter/mcp-adapter.php' : (string) $file;
	if ( ! is_readable( $file ) ) {
		return false;
	}
	require_once $file;
	return true;
}
/**
 * Boot the module (called from the plugin's boot() after the IndieAuth check).
 */
function boot() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\unsupported_notice' );
		add_action( 'network_admin_notices', __NAMESPACE__ . '\unsupported_notice' );
		return;
	}
	// The adapter's own default server would expose the public abilities on /wp-json/mcp/ without our MCP-client check.
	add_filter( 'mcp_adapter_create_default_server', '__return_false' );
	load_vendored_adapter();
	add_action( 'wp_abilities_api_categories_init', __NAMESPACE__ . '\register_category' );
	add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\register_abilities' );
	add_action( 'mcp_adapter_init', __NAMESPACE__ . '\create_server' );
}
/**
 * Register the ability category.
 */
function register_category() {
	wp_register_ability_category(
		ABILITY_CATEGORY,
		array(
			'label'       => __( 'AccuWeaver WP MCP', 'accuweaver-wp-mcp' ),
			'description' => __( 'WordPress users, posts, comments and categories for MCP clients.', 'accuweaver-wp-mcp' ),
		)
	);
}
/**
 * Ability arguments of one tool.
 *
 * @param string $key Tool key.
 * @param array  $def Definition.
 * @return array
 */
function ability_args( $key, array $def ) {
	$annotations = array(
		'readonly'    => (bool) $def['readonly'],
		'destructive' => (bool) $def['destructive'] || is_callable( $def['destructive'] ),
		'idempotent'  => (bool) $def['readonly'] || 'DELETE' === $def['method'] || 0 === strpos( $key, 'update-' ),
	);
	return array(
		'label'               => $def['label'],
		'description'         => $def['description'],
		'category'            => ABILITY_CATEGORY,
		'input_schema'        => $def['input_schema'],
		'execute_callback'    => static function ( $input = null ) use ( $key ) {
			return execute( $key, $input );
		},
		'permission_callback' => static function ( $input = null ) use ( $key ) {
			return access( $key, $input );
		},
		'meta'                => array(
			'show_in_rest' => false,
			'mcp'          => array( 'public' => true ),
			'annotations'  => $annotations,
		),
	);
}
/**
 * Register the 17 abilities.
 */
function register_abilities() {
	foreach ( registry() as $key => $def ) {
		wp_register_ability( ABILITY_NAMESPACE . '/' . $key, ability_args( $key, $def ) );
	}
}
/**
 * Ability names of all tools.
 *
 * @return string[]
 */
function ability_names() {
	return array_map(
		static function ( $key ) {
			return ABILITY_NAMESPACE . '/' . $key;
		},
		array_keys( registry() )
	);
}
/**
 * mcp_adapter_init callback: create the server at the auth module's URL. The transport permission callback is the
 * 13th argument.
 *
 * @param object $adapter The adapter.
 */
function create_server( $adapter ) {
	$file = dirname( __DIR__, 2 ) . '/accuweaver-wp-mcp.php';
	$data = get_file_data( $file, array( 'Version' => 'Version' ) );
	$adapter->create_server(
		SERVER_ID,
		\AccuWeaver\McpAuth\REST_NAMESPACE,
		trim( \AccuWeaver\McpAuth\MCP_ROUTE, '/' ),
		'AccuWeaver WP MCP',
		'WordPress users, posts, comments and categories for MCP clients that sign in with IndieAuth.',
		(string) $data['Version'],
		array( \WP\MCP\Transport\HttpTransport::class ),
		\WP\MCP\Infrastructure\ErrorHandling\NullMcpErrorHandler::class,
		null,
		ability_names(),
		array(),
		array(),
		__NAMESPACE__ . '\transport_permission'
	);
}
