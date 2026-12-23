<?php
/**
 * Loader for the IndieAuth copy bundled in lib/indieauth/ (the AccuWeaver fork, MIT). A standalone IndieAuth plugin
 * always wins: two copies cannot load together (classes, functions and constants would be declared twice), and both
 * use the same options, post type, taxonomy and tokens, so skipping the bundled copy is safe. This file never
 * refuses to run and never tries to change the standalone copy; it only reports which copy is in use.
 *
 * @package AccuWeaverMcpAuth
 */
namespace AccuWeaver\McpAuth;
defined( 'ABSPATH' ) || exit;
const BUNDLED_INDIEAUTH_REL = '/lib/indieauth/indieauth.php';
const SOURCE_BUNDLED        = 'bundled';
const SOURCE_STANDALONE     = 'standalone';
const SOURCE_NONE           = 'none';
/**
 * Path of the bundled IndieAuth main file.
 *
 * @return string
 */
function bundled_indieauth_file() {
	return dirname( __DIR__ ) . BUNDLED_INDIEAUTH_REL;
}
/**
 * Source of IndieAuth recorded for this request, or null when the loader has not run. Pass false to reset (tests).
 *
 * @param string|false|null $set New value, or false to reset.
 * @return string|null
 */
function indieauth_source_cache( $set = null ) {
	static $source = null;
	if ( false === $set ) {
		$source = null;
	} elseif ( null !== $set ) {
		$source = $set;
	}
	return $source;
}
/**
 * Load the bundled IndieAuth unless an IndieAuth class is already present. Runs on plugins_loaded priority 1, so
 * standalone plugins (loaded earlier) are seen first. Safe to call again: a recorded bundled or standalone result
 * is kept, because the bundled copy's own class would otherwise look like a standalone one on the second call.
 *
 * @param string|null $file Main file to load, for tests. Default: the bundled copy.
 * @return string One of the SOURCE_* constants.
 */
function load_bundled_indieauth( $file = null ) {
	$recorded = indieauth_source_cache();
	if ( SOURCE_BUNDLED === $recorded || SOURCE_STANDALONE === $recorded ) {
		return $recorded;
	}
	if ( class_exists( 'IndieAuth\IndieAuth', false ) ) {
		indieauth_source_cache( SOURCE_STANDALONE );
		return SOURCE_STANDALONE;
	}
	$file = null === $file ? bundled_indieauth_file() : (string) $file;
	if ( is_readable( $file ) ) {
		require_once $file;
		if ( class_exists( 'IndieAuth\IndieAuth', false ) ) {
			indieauth_source_cache( SOURCE_BUNDLED );
			add_action( 'init', __NAMESPACE__ . '\ensure_cleanup_scheduled' );
			return SOURCE_BUNDLED;
		}
	}
	indieauth_source_cache( SOURCE_NONE );
	return SOURCE_NONE;
}
/**
 * plugins_loaded callback. do_action() passes an empty string as the first argument, which load_bundled_indieauth()
 * would take as the file to load, so the hook calls it without arguments.
 */
function boot_bundled_indieauth() {
	load_bundled_indieauth();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\boot_bundled_indieauth', 1 );
/**
 * Which IndieAuth is in use.
 *
 * @return array{source:string,version:string,bundled_version:string,refresh_supported:bool}
 */
function indieauth_source() {
	$source = indieauth_source_cache();
	if ( null === $source ) {
		$source = SOURCE_NONE;
	}
	$bundled = '';
	$file    = bundled_indieauth_file();
	if ( is_readable( $file ) ) {
		$data    = get_file_data( $file, array( 'Version' => 'Version' ) );
		$bundled = isset( $data['Version'] ) ? (string) $data['Version'] : '';
	}
	return array(
		'source'            => $source,
		'version'           => defined( 'INDIEAUTH_PLUGIN_VERSION' ) ? (string) INDIEAUTH_PLUGIN_VERSION : '',
		'bundled_version'   => $bundled,
		'refresh_supported' => function_exists( 'IndieAuth\indieauth_get_refresh_lifetime' ),
	);
}
/**
 * Re-create the IndieAuth cleanup cron event when it is missing. Only hooked for the bundled copy, whose plugin
 * activation hook never runs (it is not a plugin of its own), so an event lost to a cron reset would stay lost.
 */
function ensure_cleanup_scheduled() {
	if ( SOURCE_BUNDLED === indieauth_source_cache() && class_exists( 'IndieAuth\IndieAuth', false ) && ! wp_next_scheduled( 'indieauth_cleanup', array( false ) ) ) {
		\IndieAuth\IndieAuth::schedule();
	}
}
/**
 * Plugin activation: load the bundled copy (plugins_loaded has already run in this request) and run IndieAuth's
 * own activation (cron event, rewrite rules) only when the bundled copy is the one in use.
 */
function activate_bundled_indieauth() {
	if ( SOURCE_BUNDLED === load_bundled_indieauth() ) {
		\IndieAuth\IndieAuth::activation();
	}
}
/**
 * Plugin deactivation: run IndieAuth's deactivation (cancel cron, drop stored rewrite rules) only when the bundled
 * copy is in use. A standalone copy keeps its cron event and rules.
 */
function deactivate_bundled_indieauth() {
	if ( SOURCE_BUNDLED === load_bundled_indieauth() ) {
		\IndieAuth\IndieAuth::deactivation();
	}
}
/**
 * The admin notice for the IndieAuth in use.
 *
 * @param array $info Result of indieauth_source().
 * @return array{level:string,text:string}|null Null when nothing needs saying (no IndieAuth at all).
 */
function indieauth_notice( array $info ) {
	if ( SOURCE_BUNDLED === $info['source'] ) {
		return array(
			'level' => 'info',
			/* translators: %s: IndieAuth version */
			'text'  => sprintf( __( 'AccuWeaver MCP is using the bundled IndieAuth %s.', 'accuweaver-mcp-auth' ), $info['version'] ),
		);
	}
	if ( SOURCE_STANDALONE !== $info['source'] ) {
		return null;
	}
	$older = '' !== $info['bundled_version'] && '' !== $info['version'] && version_compare( $info['version'], $info['bundled_version'], '<' );
	$text  = sprintf(
		/* translators: 1: installed IndieAuth version, 2: bundled IndieAuth version */
		__( 'AccuWeaver MCP is using the installed IndieAuth plugin %1$s. The bundled copy %2$s is not loaded.', 'accuweaver-mcp-auth' ),
		'' !== $info['version'] ? $info['version'] : __( '(unknown version)', 'accuweaver-mcp-auth' ),
		'' !== $info['bundled_version'] ? $info['bundled_version'] : __( '(unknown version)', 'accuweaver-mcp-auth' )
	);
	// What counts is whether the installed copy supports the refresh lifetime, not what its version string says.
	if ( empty( $info['refresh_supported'] ) ) {
		return array(
			'level' => 'warning',
			'text'  => $text . ' ' . __( 'This copy does not support the refresh token idle limit, so that setting has no effect. Deactivate the IndieAuth plugin to use the bundled copy.', 'accuweaver-mcp-auth' ),
		);
	}
	if ( $older ) {
		return array(
			'level' => 'warning',
			'text'  => $text . ' ' . __( 'The refresh token idle limit setting works, but this copy is older than the bundled one and may lack the 90 day cap and the settings page lock.', 'accuweaver-mcp-auth' ),
		);
	}
	return array(
		'level' => 'info',
		'text'  => $text,
	);
}
/**
 * admin_notices callback: shown on the Plugins screen and the MCP Setup page, to administrators.
 */
function render_indieauth_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$id     = is_object( $screen ) && isset( $screen->id ) ? (string) $screen->id : '';
	if ( 'plugins' !== $id && 'settings_page_' . SETUP_SLUG !== $id ) {
		return;
	}
	$notice = indieauth_notice( indieauth_source() );
	if ( null === $notice ) {
		return;
	}
	echo '<div class="notice notice-' . esc_attr( $notice['level'] ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
}
add_action( 'admin_notices', __NAMESPACE__ . '\render_indieauth_notice' );
