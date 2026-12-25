<?php
/**
 * Uninstall: removes this plugin's own options. IndieAuth data (tokens, clients, indieauth_* options) is left in
 * place, because a standalone IndieAuth plugin or other IndieAuth clients may still use it.
 *
 * @package AccuWeaver\McpAuth
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the plugin options of the current site.
 */
function accuweaver_mcp_uninstall_site() {
	foreach ( array( 'accuweaver_mcp_force_reauth', 'accuweaver_mcp_refresh_days', 'accuweaver_mcp_accept_kiro', 'accuweaver_mcp_accept_copilot', 'accuweaver_mcp_client_ids' ) as $accuweaver_mcp_option ) {
		delete_option( $accuweaver_mcp_option );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $accuweaver_mcp_site_id ) {
		switch_to_blog( $accuweaver_mcp_site_id );
		accuweaver_mcp_uninstall_site();
		restore_current_blog();
	}
} else {
	accuweaver_mcp_uninstall_site();
}
