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
 * Suggested Kiro loopback port for this site: stable, derived from the site URL, in 53690-53789, so different sites
 * get different values. Replace it with any free port 1024 to 65535 (for example 53682 to 53685).
 *
 * @return int Port.
 */
function kiro_site_port() {
	return 53690 + ( abs( crc32( untrailingslashit( home_url() ) ) ) % 100 );
}

/**
 * Kiro remote server entry for this site. oauth.redirectUri pins the loopback port; use a different port for every
 * site, because Kiro listens on that port during sign-in.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @param int    $port    Loopback port for this site.
 * @return string JSON.
 */
function kiro_remote_snippet( $mcp_url, $port ) {
	$config = array(
		'mcpServers' => array(
			'wordpress' => array(
				'url'   => (string) $mcp_url,
				'oauth' => array(
					'redirectUri' => 'http://127.0.0.1:' . (int) $port . '/oauth/callback',
					'oauthScopes' => array( 'read', 'create', 'update', 'delete' ),
				),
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
	return saved_option( 'indieauth_expires_in' );
}
/**
 * An option as saved in the database, without filters. Null when it has never been saved.
 *
 * @param string $name Option name.
 * @return string|null
 */
function saved_option( $name ) {
	global $wpdb;
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return null === $value ? null : (string) $value;
}
/**
 * Text for the "IndieAuth source" status row.
 *
 * @param array $info Result of indieauth_source().
 * @return string
 */
function indieauth_source_text( array $info ) {
	$unknown = __( 'unknown version', 'accuweaver-mcp-auth' );
	if ( SOURCE_BUNDLED === $info['source'] ) {
		/* translators: %s: IndieAuth version */
		return sprintf( __( 'Bundled with this plugin (%s)', 'accuweaver-mcp-auth' ), '' !== $info['version'] ? $info['version'] : $unknown );
	}
	if ( SOURCE_STANDALONE === $info['source'] ) {
		return sprintf(
			/* translators: 1: installed IndieAuth version, 2: bundled IndieAuth version */
			__( 'Installed IndieAuth plugin (%1$s); the bundled copy (%2$s) is not loaded', 'accuweaver-mcp-auth' ),
			'' !== $info['version'] ? $info['version'] : $unknown,
			'' !== $info['bundled_version'] ? $info['bundled_version'] : $unknown
		);
	}
	return __( 'None available', 'accuweaver-mcp-auth' );
}
/**
 * Where the refresh token idle limit comes from, and its value.
 *
 * @param bool        $supported  Whether the active IndieAuth has indieauth_get_refresh_lifetime().
 * @param int         $days       The plugin setting in days.
 * @param int|null    $effective  Effective refresh lifetime in seconds (supported builds only).
 * @return string
 */
function refresh_limit_text( $supported, $days, $effective ) {
	if ( ! $supported ) {
		return __( 'Not supported by the active IndieAuth: a refresh token lasts the access token lifetime plus 5 minutes', 'accuweaver-mcp-auth' );
	}
	$seconds = null === $effective ? (int) $days * DAY_IN_SECONDS : (int) $effective;
	return format_seconds( $seconds ) . ', ' . __( 'setting of this plugin', 'accuweaver-mcp-auth' );
}
/**
 * The refresh days input, shown disabled with an explanation when the active IndieAuth ignores the setting.
 *
 * @param int  $days      Current value.
 * @param bool $supported Whether the active IndieAuth has indieauth_get_refresh_lifetime().
 * @param mixed $saved    Saved indieauth_refresh_expires_in (ignored by this plugin), or null when never saved.
 * @return string HTML, escaped.
 */
function refresh_days_field_html( $days, $supported, $saved = null ) {
	$html = '<input type="number" class="small-text" min="' . (int) MIN_REFRESH_DAYS . '" max="' . (int) MAX_REFRESH_DAYS . '" step="1" name="' . esc_attr( REFRESH_DAYS_OPT ) . '" value="' . esc_attr( (string) (int) $days ) . '"' . ( $supported ? '' : ' disabled' ) . '>';
	$html .= '<p class="description">' . esc_html__( 'How long an MCP client may stay idle before it must sign in again in the browser (1 to 90 days, default 30). The limit renews each time the client refreshes its token, so it is an idle limit, not a session limit.', 'accuweaver-mcp-auth' ) . '</p>';
	if ( ! $supported ) {
		$html .= '<p class="description">' . esc_html__( 'This setting is inactive: the IndieAuth plugin in use does not support it. Deactivate the IndieAuth plugin to use the bundled copy, or install the AccuWeaver build 5.1.0.3 or later.', 'accuweaver-mcp-auth' ) . '</p>';
	} elseif ( null !== $saved && (int) $saved > 0 ) {
		$html .= '<p class="description">' . esc_html( sprintf(
			/* translators: %d: seconds saved in the IndieAuth setting */
			__( 'A saved IndieAuth value of %d seconds is ignored.', 'accuweaver-mcp-auth' ),
			(int) $saved
		) ) . '</p>';
	}
	return $html;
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
	$src     = indieauth_source();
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
	setup_row( __( 'IndieAuth source', 'accuweaver-mcp-auth' ), esc_html( indieauth_source_text( $src ) ) );
	if ( $ia['installed'] ) {
		$text = ( $ia['active'] || $ia_live ? __( 'Installed and active', 'accuweaver-mcp-auth' ) : __( 'Installed, not active', 'accuweaver-mcp-auth' ) );
		setup_row( __( 'IndieAuth', 'accuweaver-mcp-auth' ), esc_html( $text ) );
		setup_row( __( 'IndieAuth version', 'accuweaver-mcp-auth' ), esc_html( '' !== $ia['version'] ? $ia['version'] : __( 'unknown', 'accuweaver-mcp-auth' ) ) );
		setup_row( __( 'IndieAuth build', 'accuweaver-mcp-auth' ), esc_html( $builds[ $ia['build'] ] ) );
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
	setup_row( __( 'Refresh token idle limit (days)', 'accuweaver-mcp-auth' ), refresh_days_field_html( refresh_days(), $src['refresh_supported'], get_option( 'indieauth_refresh_expires_in', null ) ) );
	echo '</tbody></table>';
	submit_button();
	echo '</form>';

	echo '<h2>' . esc_html__( 'Install order', 'accuweaver-mcp-auth' ) . '</h2><ol>';
	echo '<li><strong>' . esc_html__( 'IndieAuth (bundled)', 'accuweaver-mcp-auth' ) . '.</strong> ' . esc_html( install_text( 'indieauth' ) ) . '</li>';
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
	echo '<h2>' . esc_html__( 'Kiro remote entry', 'accuweaver-mcp-auth' ) . '</h2>';
	echo '<p>' . esc_html__( 'For Kiro, add this entry to ~/.kiro/settings/mcp.json (rename "wordpress" for each site). Use a different port in redirectUri for every site (1024 to 65535; the port shown is derived from the site URL), because Kiro listens on that port while you sign in. Add "users" to oauthScopes for the user tools.', 'accuweaver-mcp-auth' ) . '</p>';
	echo '<textarea class="large-text code" rows="12" readonly>' . esc_textarea( (string) kiro_remote_snippet( mcp_route_url(), kiro_site_port() ) ) . '</textarea>';
	echo '<h2>' . esc_html__( 'Downloads', 'accuweaver-mcp-auth' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	if ( isset( $bundle['mcp_server'] ) ) {
		setup_row( __( 'MCP server (Node 20+)', 'accuweaver-mcp-auth' ), download_html( $bundle['mcp_server'] ) );
	}
	echo '</tbody></table>';
	echo '<h3>' . esc_html__( 'About IndieAuth', 'accuweaver-mcp-auth' ) . '</h3><p>' . esc_html( install_text( 'fork' ) ) . '</p>';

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
			return __( 'Nothing to install. IndieAuth, the AccuWeaver build, is bundled in this plugin and loads by itself. A standalone IndieAuth plugin is optional: if one is active, it is used instead and the bundled copy stays unloaded.', 'accuweaver-mcp-auth' );
		case 'plugin':
			return __( 'This plugin. Upload the zip under Plugins > Add New > Upload Plugin and activate it.', 'accuweaver-mcp-auth' );
		case 'server':
			return __( 'The MCP server on your computer (Node 20+): add the config snippet below to your MCP client. It runs the pinned release with npx; nothing to unpack. Always use the full release URL from the snippet, never npx wordpress-mcp-server by name, because that name on the npm registry belongs to an unrelated package.', 'accuweaver-mcp-auth' );
		case 'fork':
			return __( 'The bundled IndieAuth is the AccuWeaver build: IndieAuth (MIT licensed, see lib/indieauth/LICENSE.md) plus fixes proposed upstream, post-based token storage, a softer loopback notice and the refresh token idle limit. It brings IndieAuth\'s full feature set, including its own settings page. If a standalone IndieAuth plugin is active, that copy wins whatever its version, and the idle limit setting only works when it is an AccuWeaver build 5.1.0.2 or later. To switch to a standalone copy, install and activate it; to switch back, deactivate it.', 'accuweaver-mcp-auth' );
	}
	return '';
}
