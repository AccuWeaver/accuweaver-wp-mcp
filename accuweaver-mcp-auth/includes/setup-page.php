<?php
/**
 * Settings > MCP Setup: a read-only page with the install order, the status of IndieAuth, the client document and
 * redirect URI, the token lifetime, a config snippet for the MCP server, and the pinned download links.
 * It makes no remote requests and shows no secrets.
 *
 * @package AccuWeaverMcpAuth
 */

namespace AccuWeaver\McpAuth;

defined( 'ABSPATH' ) || exit;

const SETUP_SLUG        = 'accuweaver-mcp-setup';
const SNIPPET_SERVER    = 'wordpress';

/**
 * Whether an IndieAuth version string is the AccuWeaver fork build.
 *
 * @param string $version Plugin version.
 * @return string 'fork', 'official' or 'unknown'.
 */
function indieauth_build( $version ) {
	$version = trim( (string) $version );
	if ( '' === $version ) {
		return 'unknown';
	}
	return false !== stripos( $version, 'accuweaver' ) ? 'fork' : 'official';
}

/**
 * Status of the IndieAuth plugin from the list of installed plugins (as get_plugins() returns it).
 *
 * @param array    $plugins Installed plugins, keyed by plugin file.
 * @param string[] $active  Active plugin files.
 * @return array{installed:bool,active:bool,version:string,file:string,build:string}
 */
function indieauth_status( array $plugins, array $active ) {
	$status = array(
		'installed' => false,
		'active'    => false,
		'version'   => '',
		'file'      => '',
		'build'     => 'unknown',
	);
	foreach ( $plugins as $file => $data ) {
		if ( 'indieauth/indieauth.php' !== $file ) {
			continue;
		}
		$status['installed'] = true;
		$status['file']      = $file;
		$status['version']   = is_array( $data ) && isset( $data['Version'] ) ? (string) $data['Version'] : '';
		$status['active']    = in_array( $file, $active, true );
		$status['build']     = indieauth_build( $status['version'] );
		break;
	}
	return $status;
}

/**
 * Where the effective token lifetime comes from.
 *
 * @param mixed    $saved           Value saved in indieauth_expires_in, or null when the option is not saved.
 * @param int|null $plugin_default  configured_default_lifetime().
 * @param int      $effective       Value get_option() returns now.
 * @return array{source:string,seconds:int}
 */
function lifetime_info( $saved, $plugin_default, $effective ) {
	if ( null !== $saved ) {
		$source = 'saved';
	} elseif ( null !== $plugin_default ) {
		$source = 'plugin';
	} else {
		$source = 'indieauth';
	}
	return array(
		'source'  => $source,
		'seconds' => (int) $effective,
	);
}

/**
 * Seconds as a short text, such as "4 hours (14400 s)".
 *
 * @param int $seconds Seconds.
 * @return string
 */
function format_seconds( $seconds ) {
	$seconds = (int) $seconds;
	if ( $seconds > 0 && 0 === $seconds % 86400 ) {
		$n = (int) ( $seconds / 86400 );
		return $n . ( 1 === $n ? ' day' : ' days' ) . ' (' . $seconds . ' s)';
	}
	if ( $seconds > 0 && 0 === $seconds % 3600 ) {
		$n = (int) ( $seconds / 3600 );
		return $n . ( 1 === $n ? ' hour' : ' hours' ) . ' (' . $seconds . ' s)';
	}
	if ( $seconds > 0 && 0 === $seconds % 60 ) {
		$n = (int) ( $seconds / 60 );
		return $n . ( 1 === $n ? ' minute' : ' minutes' ) . ' (' . $seconds . ' s)';
	}
	return $seconds . ' s';
}

/**
 * MCP client config JSON for this site. WP_OAUTH_REDIRECT_PORT is only included when it is not the default.
 *
 * @param string $site_url  Site URL (WP_SITE_URL).
 * @param string $client_id Client document URL (WP_OAUTH_CLIENT_ID).
 * @param int    $port      Redirect port.
 * @param string $server_url Pinned URL of the MCP server release .tgz (run with npx).
 * @return string JSON.
 */
function mcp_config_snippet( $site_url, $client_id, $port, $server_url ) {
	$env = array(
		'WP_SITE_URL'        => (string) $site_url,
		'WP_OAUTH_CLIENT_ID' => (string) $client_id,
	);
	if ( (int) $port !== REDIRECT_PORT ) {
		$env['WP_OAUTH_REDIRECT_PORT'] = (string) (int) $port;
	}
	$config = array(
		'mcpServers' => array(
			SNIPPET_SERVER => array(
				'command' => 'npx',
				'args'    => array( '-y', (string) $server_url ),
				'env'     => $env,
			),
		),
	);
	return wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
}

/**
 * Pinned bundle data (generated from bundle.json at build time), or an empty array.
 *
 * @return array
 */
function bundle_data() {
	$file = __DIR__ . '/../bundle-data.php';
	if ( ! is_readable( $file ) ) {
		return array();
	}
	$data = include $file;
	return is_array( $data ) ? $data : array();
}

/**
 * Register the page under Settings.
 */
function register_setup_page() {
	add_options_page(
		__( 'MCP Setup', 'accuweaver-mcp-auth' ),
		__( 'MCP Setup', 'accuweaver-mcp-auth' ),
		'manage_options',
		SETUP_SLUG,
		__NAMESPACE__ . '\render_setup_page'
	);
}

/**
 * The lifetime option as saved in the database, without filters. Null when it has never been saved.
 *
 * @return string|null
 */
function saved_lifetime_option() {
	global $wpdb;
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'indieauth_expires_in' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return null === $value ? null : (string) $value;
}

/**
 * Print one "label, value" row.
 *
 * @param string $label Label (plain text).
 * @param string $html  Value, already escaped.
 */
function setup_row( $label, $html ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Callers escape.
}

/**
 * Download link with its sha256, escaped.
 *
 * @param array $entry Entry of bundle_data().
 * @return string
 */
function download_html( array $entry ) {
	return '<a href="' . esc_url( $entry['assetUrl'] ) . '" rel="noopener">' . esc_html( $entry['file'] ) . '</a> '
		. '(' . esc_html( $entry['version'] ) . ', <a href="' . esc_url( $entry['releaseUrl'] ) . '" rel="noopener">'
		. esc_html__( 'release page', 'accuweaver-mcp-auth' ) . '</a>)<br><code>sha256 ' . esc_html( $entry['sha256'] ) . '</code>';
}

/**
 * Render the page.
 */
function render_setup_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'accuweaver-mcp-auth' ), 403 );
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	$ia      = indieauth_status( get_plugins(), $active );
	$ia_live = indieauth_active();
	$builds  = array(
		'official' => __( 'Official build (WordPress.org)', 'accuweaver-mcp-auth' ),
		'fork'     => __( 'AccuWeaver build (unofficial, development)', 'accuweaver-mcp-auth' ),
		'unknown'  => __( 'Unknown', 'accuweaver-mcp-auth' ),
	);
	$doc     = build_client_document();
	$uris    = isset( $doc['redirect_uris'] ) ? (array) $doc['redirect_uris'] : array();
	$port    = redirect_port();
	$saved   = saved_lifetime_option();
	$life    = lifetime_info( $saved, configured_default_lifetime(), get_option( 'indieauth_expires_in' ) );
	$sources = array(
		'saved'     => __( 'saved option (Settings > IndieAuth)', 'accuweaver-mcp-auth' ),
		'plugin'    => __( 'default of this plugin', 'accuweaver-mcp-auth' ),
		'indieauth' => __( 'IndieAuth default', 'accuweaver-mcp-auth' ),
	);
	$bundle  = bundle_data();
	$server  = isset( $bundle['mcp_server']['assetUrl'] ) ? (string) $bundle['mcp_server']['assetUrl'] : '';
	$snippet = mcp_config_snippet( untrailingslashit( home_url() ), client_url(), $port, $server );

	echo '<div class="wrap"><h1>' . esc_html__( 'MCP Setup', 'accuweaver-mcp-auth' ) . '</h1>';
	echo '<p>' . esc_html__( 'Apart from the sign-in setting, this page is read-only. It shows what the MCP server needs to log in to this site.', 'accuweaver-mcp-auth' ) . '</p>';

	echo '<h2>' . esc_html__( 'Status', 'accuweaver-mcp-auth' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	if ( $ia['installed'] ) {
		$text = ( $ia['active'] || $ia_live ? __( 'Installed and active', 'accuweaver-mcp-auth' ) : __( 'Installed, not active', 'accuweaver-mcp-auth' ) );
		setup_row( __( 'IndieAuth', 'accuweaver-mcp-auth' ), esc_html( $text ) );
		setup_row( __( 'IndieAuth version', 'accuweaver-mcp-auth' ), esc_html( '' !== $ia['version'] ? $ia['version'] : __( 'unknown', 'accuweaver-mcp-auth' ) ) );
		setup_row( __( 'IndieAuth build', 'accuweaver-mcp-auth' ), esc_html( $builds[ $ia['build'] ] ) );
	} else {
		setup_row( __( 'IndieAuth', 'accuweaver-mcp-auth' ), esc_html__( 'Not installed', 'accuweaver-mcp-auth' ) );
	}
	setup_row( __( 'Client document URL (client_id)', 'accuweaver-mcp-auth' ), '<code>' . esc_html( client_url() ) . '</code>' );
	$list = array();
	foreach ( $uris as $uri ) {
		$list[] = '<code>' . esc_html( (string) $uri ) . '</code>';
	}
	setup_row( __( 'Redirect URI', 'accuweaver-mcp-auth' ), implode( '<br>', $list ) );
	setup_row( __( 'Redirect port', 'accuweaver-mcp-auth' ), esc_html( (string) $port ) . ( REDIRECT_PORT === $port ? '' : ' ' . esc_html__( '(changed with the accuweaver_mcp_redirect_port filter; set the same WP_OAUTH_REDIRECT_PORT in the MCP server)', 'accuweaver-mcp-auth' ) ) );
	setup_row(
		__( 'Token lifetime', 'accuweaver-mcp-auth' ),
		esc_html( format_seconds( $life['seconds'] ) . ', ' . $sources[ $life['source'] ] )
	);
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'Sign-in', 'accuweaver-mcp-auth' ) . '</h2>';
	echo '<form method="post" action="options.php">';
	settings_fields( 'accuweaver_mcp_settings' );
	echo '<table class="form-table" role="presentation"><tbody>';
	setup_row(
		__( 'Force a fresh sign-in', 'accuweaver-mcp-auth' ),
		'<input type="hidden" name="' . esc_attr( FORCE_REAUTH_OPT ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( FORCE_REAUTH_OPT ) . '" value="1"' . checked( force_reauth_enabled(), true, false ) . '> '
		. esc_html__( 'MCP clients must sign in to WordPress again on every authorization, even if this browser is already signed in.', 'accuweaver-mcp-auth' ) . '</label>'
	);
	echo '</tbody></table>';
	submit_button();
	echo '</form>';

	echo '<h2>' . esc_html__( 'Install order', 'accuweaver-mcp-auth' ) . '</h2><ol>';
	echo '<li><strong>IndieAuth.</strong> ' . esc_html( install_text( 'indieauth' ) ) . '</li>';
	echo '<li><strong>accuweaver-mcp-auth.</strong> ' . esc_html( install_text( 'plugin' ) ) . '</li>';
	echo '<li><strong>' . esc_html__( 'The MCP server', 'accuweaver-mcp-auth' ) . '.</strong> ' . esc_html( install_text( 'server' ) ) . '</li></ol>';

	echo '<h2>' . esc_html__( 'MCP server configuration', 'accuweaver-mcp-auth' ) . '</h2>';
	echo '<p>' . esc_html__( 'Paste this into the MCP config of your client. It runs the pinned MCP server release with npx, so there is nothing to unpack. If your MCP client cannot find npx, replace "npx" with its absolute path (run which npx in a terminal).', 'accuweaver-mcp-auth' ) . '</p>';
	echo '<textarea id="accuweaver-mcp-snippet" class="large-text code" rows="14" readonly>' . esc_textarea( (string) $snippet ) . '</textarea>';
	echo '<p><button type="button" class="button" id="accuweaver-mcp-copy" data-done="' . esc_attr__( 'Copied', 'accuweaver-mcp-auth' ) . '">' . esc_html__( 'Copy', 'accuweaver-mcp-auth' ) . '</button></p>';

	if ( '' !== $server ) {
		echo '<p>' . esc_html__( 'To log in from a terminal, set the same WP_SITE_URL and WP_OAUTH_CLIENT_ID and run:', 'accuweaver-mcp-auth' ) . '</p>';
		echo '<p><code>' . esc_html( 'npx -y ' . $server . ' login' ) . '</code></p>';
	}
	echo '<h2>' . esc_html__( 'Downloads', 'accuweaver-mcp-auth' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	if ( isset( $bundle['mcp_server'] ) ) {
		setup_row( __( 'MCP server (Node 20+)', 'accuweaver-mcp-auth' ), download_html( $bundle['mcp_server'] ) );
	}
	if ( isset( $bundle['indieauth_fork'] ) ) {
		setup_row( __( 'AccuWeaver IndieAuth build (optional)', 'accuweaver-mcp-auth' ), download_html( $bundle['indieauth_fork'] ) );
	}
	echo '</tbody></table>';
	echo '<h3>' . esc_html__( 'About the AccuWeaver IndieAuth build', 'accuweaver-mcp-auth' ) . '</h3><p>' . esc_html( install_text( 'fork' ) ) . '</p>';

	wp_print_inline_script_tag(
		"document.getElementById('accuweaver-mcp-copy').addEventListener('click',function(e){var b=e.target,t=document.getElementById('accuweaver-mcp-snippet');t.select();if(navigator.clipboard){navigator.clipboard.writeText(t.value).then(function(){b.textContent=b.dataset.done;});}else{document.execCommand('copy');b.textContent=b.dataset.done;}});"
	);
	echo '</div>';
}

/**
 * The install text shown on the page. The same wording is in README.md, readme.txt and the release notes.
 *
 * @param string $part indieauth, plugin, server or fork.
 * @return string
 */
function install_text( $part ) {
	switch ( $part ) {
		case 'indieauth':
			return __( 'Installing accuweaver-mcp-auth prompts you to install IndieAuth from WordPress.org (official 5.1.0). This is the recommended choice and works with the MCP server today.', 'accuweaver-mcp-auth' );
		case 'plugin':
			return __( 'This plugin. Upload the zip under Plugins > Add New > Upload Plugin and activate it.', 'accuweaver-mcp-auth' );
		case 'server':
			return __( 'The MCP server on your computer (Node 20+): add the config snippet below to your MCP client. It runs the pinned release with npx; nothing to unpack. Always use the full release URL from the snippet, never npx wordpress-mcp-server by name, because that name on the npm registry belongs to an unrelated package.', 'accuweaver-mcp-auth' );
		case 'fork':
			return __( 'Optional: the AccuWeaver IndieAuth build is an unofficial development build of IndieAuth plus fixes proposed upstream (indieweb/wordpress-indieauth#389 token lookup recursion, indieweb/wordpress-indieauth#390 redirect notice, and the legacy-token migration). Use it only to test those fixes. It shows the user\'s name on the consent screen and a softer loopback notice. It includes IndieAuth\'s unreleased post-based token storage and a per-request migration of existing tokens with known narrow race conditions. Turn off auto-updates for IndieAuth while using it. Switching back to the official 5.1.0 means tokens moved to the new storage are no longer seen, so MCP clients must log in again. This option will be removed once an upstream IndieAuth release includes the fixes.', 'accuweaver-mcp-auth' );
	}
	return '';
}
