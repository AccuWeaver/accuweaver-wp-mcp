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
 * Kiro remote server entry for this site: URL only. Kiro signs in with its built-in identity and picks its own
 * loopback port for each sign-in, so there is no oauth block and no pinned port.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @return array Entry.
 */
function kiro_url_entry( $mcp_url ) {
	return array(
		'type' => 'http',
		'url'  => (string) $mcp_url,
	);
}

/**
 * Suggested Kiro server name for this site, for example accuweaver-example-com.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @return string Name of 1 to 63 characters: lowercase letters, digits and hyphens.
 */
function kiro_server_name( $mcp_url ) {
	$parts = wp_parse_url( (string) $mcp_url );
	$host  = is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( $parts['host'] ) : 'site';
	$host  = preg_replace( '/^www\./', '', $host );
	if ( is_array( $parts ) && ! empty( $parts['port'] ) ) {
		$host .= '-' . (int) $parts['port'];
	}
	$label = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $host ), '-' );
	$name  = substr( 'accuweaver-' . ( '' === $label ? 'site' : $label ), 0, 63 );
	return rtrim( $name, '-' );
}

/**
 * Kiro snippet for the user MCP config: the URL-only entry for this site.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @param string $name    Server name.
 * @return string JSON.
 */
function kiro_url_snippet( $mcp_url, $name ) {
	$config = array( 'mcpServers' => array( $name => kiro_url_entry( $mcp_url ) ) );
	return wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
}

/**
 * URL of the GitHub docs section with the command that adds the AccuWeaver power registry to Kiro.
 *
 * @return string
 */
function kiro_registry_docs_url() {
	return 'https://github.com/roboweaver/accuweaver-wp-mcp/blob/main/docs/setup-guide.md#optional-the-kiro-power-with-its-logo';
}
/**
 * HTML of the registry paragraph and the link to the docs with the registry command on the setup page.
 *
 * @return string
 */
function kiro_registry_html() {
	return '<p>' . esc_html__( 'To add the AccuWeaver power registry to Kiro, run the terminal command from the setup guide (run it again to update), then restart Kiro and install the power from the registry. If you installed the power earlier by URL or from a folder, uninstall it first. The power shows its icon only when it is installed from the registry.', 'accuweaver-wp-mcp' ) . '</p><p><a href="' . esc_url( kiro_registry_docs_url() ) . '">' . esc_html__( 'Setup guide: the Kiro power with its logo', 'accuweaver-wp-mcp' ) . '</a></p>';
}
/**
 * kiro-cli command that adds this site to the user MCP config.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @param string $name    Server name.
 * @return string Shell command, values single-quoted.
 */
function kiro_cli_command( $mcp_url, $name ) {
	$q = static function ( $v ) {
		return "'" . str_replace( "'", "'\\''", (string) $v ) . "'";
	};
	return 'kiro-cli mcp add --name ' . $q( $name ) . ' --url ' . $q( $mcp_url ) . ' --scope global';
}
/**
 * GitHub Copilot entry for ~/.copilot/mcp-config.json: URL only, all tools. Copilot signs in with its built-in
 * identity and picks its own loopback port.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @return array Entry.
 */
function copilot_url_entry( $mcp_url ) {
	return array(
		'type'  => 'http',
		'url'   => (string) $mcp_url,
		'tools' => array( '*' ),
	);
}
/**
 * Snippet for ~/.copilot/mcp-config.json: the URL-only entry for this site.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @param string $name    Server name.
 * @return string JSON.
 */
function copilot_url_snippet( $mcp_url, $name ) {
	$config = array( 'mcpServers' => array( $name => copilot_url_entry( $mcp_url ) ) );
	return wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
}
/**
 * copilot command that adds this site to the user MCP config.
 *
 * @param string $mcp_url MCP endpoint URL.
 * @param string $name    Server name.
 * @return string Shell command, values single-quoted.
 */
function copilot_cli_command( $mcp_url, $name ) {
	$q = static function ( $v ) {
		return "'" . str_replace( "'", "'\\''", (string) $v ) . "'";
	};
	return 'copilot mcp add --transport http ' . $q( $name ) . ' ' . $q( $mcp_url );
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
		__( 'MCP Setup', 'accuweaver-wp-mcp' ),
		__( 'MCP Setup', 'accuweaver-wp-mcp' ),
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
	$unknown = __( 'unknown version', 'accuweaver-wp-mcp' );
	if ( SOURCE_BUNDLED === $info['source'] ) {
		/* translators: %s: IndieAuth version */
		return sprintf( __( 'Bundled with this plugin (%s)', 'accuweaver-wp-mcp' ), '' !== $info['version'] ? $info['version'] : $unknown );
	}
	if ( SOURCE_STANDALONE === $info['source'] ) {
		return sprintf(
			/* translators: 1: installed IndieAuth version, 2: bundled IndieAuth version */
			__( 'Installed IndieAuth plugin (%1$s); the bundled copy (%2$s) is not loaded', 'accuweaver-wp-mcp' ),
			'' !== $info['version'] ? $info['version'] : $unknown,
			'' !== $info['bundled_version'] ? $info['bundled_version'] : $unknown
		);
	}
	return __( 'None available', 'accuweaver-wp-mcp' );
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
		return __( 'Not supported by the active IndieAuth: a refresh token lasts the access token lifetime plus 5 minutes', 'accuweaver-wp-mcp' );
	}
	$seconds = null === $effective ? (int) $days * DAY_IN_SECONDS : (int) $effective;
	return format_seconds( $seconds ) . ', ' . __( 'setting of this plugin', 'accuweaver-wp-mcp' );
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
	$html .= '<p class="description">' . esc_html__( 'How long an MCP client may stay idle before it must sign in again in the browser (1 to 90 days, default 30). The limit renews each time the client refreshes its token, so it is an idle limit, not a session limit.', 'accuweaver-wp-mcp' ) . '</p>';
	if ( ! $supported ) {
		$html .= '<p class="description">' . esc_html__( 'This setting is inactive: the IndieAuth plugin in use does not support it. Deactivate the IndieAuth plugin to use the bundled copy, or install the AccuWeaver build 5.1.0.3 or later.', 'accuweaver-wp-mcp' ) . '</p>';
	} elseif ( null !== $saved && (int) $saved > 0 ) {
		$html .= '<p class="description">' . esc_html( sprintf(
			/* translators: %d: seconds saved in the IndieAuth setting */
			__( 'A saved IndieAuth value of %d seconds is ignored.', 'accuweaver-wp-mcp' ),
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
		. esc_html__( 'release page', 'accuweaver-wp-mcp' ) . '</a>)<br><code>sha256 ' . esc_html( $entry['sha256'] ) . '</code>';
}

/**
 * Render the page.
 */
function render_setup_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'accuweaver-wp-mcp' ), 403 );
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
		'official' => __( 'Official build (WordPress.org)', 'accuweaver-wp-mcp' ),
		'fork'     => __( 'AccuWeaver build (unofficial, development)', 'accuweaver-wp-mcp' ),
		'unknown'  => __( 'Unknown', 'accuweaver-wp-mcp' ),
	);
	$doc     = build_client_document();
	$uris    = isset( $doc['redirect_uris'] ) ? (array) $doc['redirect_uris'] : array();
	$port    = redirect_port();
	$saved   = saved_lifetime_option();
	$life    = lifetime_info( $saved, configured_default_lifetime(), get_option( 'indieauth_expires_in' ) );
	$sources = array(
		'saved'     => __( 'saved option (Settings > IndieAuth)', 'accuweaver-wp-mcp' ),
		'plugin'    => __( 'default of this plugin', 'accuweaver-wp-mcp' ),
		'indieauth' => __( 'IndieAuth default', 'accuweaver-wp-mcp' ),
	);
	$bundle  = bundle_data();
	$server  = isset( $bundle['mcp_server']['assetUrl'] ) ? (string) $bundle['mcp_server']['assetUrl'] : '';
	$snippet = mcp_config_snippet( untrailingslashit( home_url() ), client_url(), $port, $server );

	echo '<div class="wrap"><h1><img src="' . esc_url( plugins_url( 'assets/logo/logo-badge-128.png', dirname( __DIR__ ) . '/accuweaver-wp-mcp.php' ) ) . '" alt="" width="48" height="48" style="vertical-align:middle;margin-right:10px;" />' . esc_html__( 'MCP Setup', 'accuweaver-wp-mcp' ) . '</h1>';
	echo '<p>' . esc_html__( 'Apart from the sign-in setting, this page is read-only. It shows what the MCP server needs to log in to this site.', 'accuweaver-wp-mcp' ) . '</p>';

	echo '<h2>' . esc_html__( 'Status', 'accuweaver-wp-mcp' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	setup_row( __( 'IndieAuth source', 'accuweaver-wp-mcp' ), esc_html( indieauth_source_text( $src ) ) );
	if ( $ia['installed'] ) {
		$text = ( $ia['active'] || $ia_live ? __( 'Installed and active', 'accuweaver-wp-mcp' ) : __( 'Installed, not active', 'accuweaver-wp-mcp' ) );
		setup_row( __( 'IndieAuth', 'accuweaver-wp-mcp' ), esc_html( $text ) );
		setup_row( __( 'IndieAuth version', 'accuweaver-wp-mcp' ), esc_html( '' !== $ia['version'] ? $ia['version'] : __( 'unknown', 'accuweaver-wp-mcp' ) ) );
		setup_row( __( 'IndieAuth build', 'accuweaver-wp-mcp' ), esc_html( $builds[ $ia['build'] ] ) );
	}
	setup_row( __( 'Client document URL (client_id)', 'accuweaver-wp-mcp' ), '<code>' . esc_html( client_url() ) . '</code>' );
	$list = array();
	foreach ( $uris as $uri ) {
		$list[] = '<code>' . esc_html( (string) $uri ) . '</code>';
	}
	setup_row( __( 'Redirect URI', 'accuweaver-wp-mcp' ), implode( '<br>', $list ) );
	setup_row( __( 'Redirect port', 'accuweaver-wp-mcp' ), esc_html( (string) $port ) . ( REDIRECT_PORT === $port ? '' : ' ' . esc_html__( '(changed with the accuweaver_mcp_redirect_port filter; set the same WP_OAUTH_REDIRECT_PORT in the MCP server)', 'accuweaver-wp-mcp' ) ) );
	setup_row(
		__( 'Token lifetime', 'accuweaver-wp-mcp' ),
		esc_html( format_seconds( $life['seconds'] ) . ', ' . $sources[ $life['source'] ] )
	);
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'Sign-in', 'accuweaver-wp-mcp' ) . '</h2>';
	echo '<form method="post" action="options.php">';
	settings_fields( 'accuweaver_mcp_settings' );
	echo '<table class="form-table" role="presentation"><tbody>';
	setup_row(
		__( 'Force a fresh sign-in', 'accuweaver-wp-mcp' ),
		'<input type="hidden" name="' . esc_attr( FORCE_REAUTH_OPT ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( FORCE_REAUTH_OPT ) . '" value="1"' . checked( force_reauth_enabled(), true, false ) . '> '
		. esc_html__( 'MCP clients must sign in to WordPress again on every authorization, even if this browser is already signed in.', 'accuweaver-wp-mcp' ) . '</label>'
	);
	setup_row( __( 'Refresh token idle limit (days)', 'accuweaver-wp-mcp' ), refresh_days_field_html( refresh_days(), $src['refresh_supported'], get_option( 'indieauth_refresh_expires_in', null ) ) );
	echo '</tbody></table>';
	submit_button();
	echo '</form>';

	echo '<h2>' . esc_html__( 'Install order', 'accuweaver-wp-mcp' ) . '</h2><ol>';
	echo '<li><strong>' . esc_html__( 'IndieAuth (bundled)', 'accuweaver-wp-mcp' ) . '.</strong> ' . esc_html( install_text( 'indieauth' ) ) . '</li>';
	echo '<li><strong>accuweaver-wp-mcp.</strong> ' . esc_html( install_text( 'plugin' ) ) . '</li>';
	echo '<li><strong>' . esc_html__( 'The MCP server', 'accuweaver-wp-mcp' ) . '.</strong> ' . esc_html( install_text( 'server' ) ) . '</li></ol>';

	echo '<h2>' . esc_html__( 'MCP server configuration', 'accuweaver-wp-mcp' ) . '</h2>';
	echo '<p>' . esc_html__( 'Paste this into the MCP config of your client. It runs the pinned MCP server release with npx, so there is nothing to unpack. If your MCP client cannot find npx, replace "npx" with its absolute path (run which npx in a terminal).', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<textarea id="accuweaver-mcp-snippet" class="large-text code" rows="14" readonly>' . esc_textarea( (string) $snippet ) . '</textarea>';
	echo '<p><button type="button" class="button" id="accuweaver-mcp-copy" data-done="' . esc_attr__( 'Copied', 'accuweaver-wp-mcp' ) . '">' . esc_html__( 'Copy', 'accuweaver-wp-mcp' ) . '</button></p>';

	if ( '' !== $server ) {
		echo '<p>' . esc_html__( 'To log in from a terminal, set the same WP_SITE_URL and WP_OAUTH_CLIENT_ID and run:', 'accuweaver-wp-mcp' ) . '</p>';
		echo '<p><code>' . esc_html( 'npx -y ' . $server . ' login' ) . '</code></p>';
	}
	$kiro_url  = mcp_route_url();
	$kiro_name = kiro_server_name( $kiro_url );
	echo '<h2>' . esc_html__( 'Add this site to Kiro', 'accuweaver-wp-mcp' ) . '</h2>';
	echo '<p>' . esc_html__( 'The entry is only the URL of this site. There is no oauth block and no port: Kiro signs in with its built-in identity, once per site, and chooses its own loopback port. Use one of the two options below.', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<p>' . esc_html__( 'Option 1. Run this command in a terminal. It needs Kiro CLI installed and signed in (kiro-cli login):', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<p><code>' . esc_html( kiro_cli_command( $kiro_url, $kiro_name ) ) . '</code></p>';
	echo '<p>' . esc_html__( 'Option 2. Paste this under "mcpServers" in ~/.kiro/settings/mcp.json:', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<textarea class="large-text code" rows="8" readonly>' . esc_textarea( (string) kiro_url_snippet( $kiro_url, $kiro_name ) ) . '</textarea>';
	echo '<p>' . esc_html__( 'To manage several sites (add, list, enable, disable, remove), install the Kiro power AccuWeaver WordPress Sites from https://github.com/roboweaver/accuweaver-wp-mcp/tree/main/powers/accuweaver-wp-sites (Kiro: Powers > Add Custom Power > Import power from a repository URL). To show the power with its logo, add the AccuWeaver registry instead; the steps are in the repository README. If you already added the power as a custom power, uninstall it first. The power is optional; the entry above works without it.', 'accuweaver-wp-mcp' ) . '</p>';
	echo kiro_registry_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped inside kiro_registry_html().
	echo '<h2>' . esc_html__( 'Add this site to GitHub Copilot', 'accuweaver-wp-mcp' ) . '</h2>';
	echo '<p>' . esc_html__( 'For the GitHub Copilot app, the Copilot CLI and VS Code with Copilot. The entry is only the URL of this site; Copilot signs in with its built-in identity, once per site. Microsoft 365 Copilot and Copilot on github.com do not support this. Option 1. Run this command in a terminal (Copilot CLI installed):', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<p><code>' . esc_html( copilot_cli_command( $kiro_url, $kiro_name ) ) . '</code></p>';
	echo '<p>' . esc_html__( 'Option 2. Paste this under "mcpServers" in ~/.copilot/mcp-config.json:', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<textarea class="large-text code" rows="10" readonly>' . esc_textarea( (string) copilot_url_snippet( $kiro_url, $kiro_name ) ) . '</textarea>';
	echo '<p>' . esc_html__( 'To manage several sites from chat, install the AccuWeaver WordPress Sites plugin from https://github.com/roboweaver/accuweaver-wp-mcp (path powers/accuweaver-wp-sites) with its manage-sites-copilot skill. It is optional.', 'accuweaver-wp-mcp' ) . '</p>';
	echo '<h2>' . esc_html__( 'Downloads', 'accuweaver-wp-mcp' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	if ( isset( $bundle['mcp_server'] ) ) {
		setup_row( __( 'MCP server (Node 20+)', 'accuweaver-wp-mcp' ), download_html( $bundle['mcp_server'] ) );
	}
	echo '</tbody></table>';
	echo '<h3>' . esc_html__( 'About IndieAuth', 'accuweaver-wp-mcp' ) . '</h3><p>' . esc_html( install_text( 'fork' ) ) . '</p>';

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
			return __( 'Nothing to install. IndieAuth, the AccuWeaver build, is bundled in this plugin and loads by itself. A standalone IndieAuth plugin is optional: if one is active, it is used instead and the bundled copy stays unloaded.', 'accuweaver-wp-mcp' );
		case 'plugin':
			return __( 'This plugin. Upload the zip under Plugins > Add New > Upload Plugin and activate it.', 'accuweaver-wp-mcp' );
		case 'server':
			return __( 'The MCP server on your computer (Node 20+): add the config snippet below to your MCP client. It runs the pinned release with npx; nothing to unpack. Always use the full release URL from the snippet, never npx wordpress-mcp-server by name, because that name on the npm registry belongs to an unrelated package.', 'accuweaver-wp-mcp' );
		case 'fork':
			return __( 'The bundled IndieAuth is the AccuWeaver build: IndieAuth (MIT licensed, see lib/indieauth/LICENSE.md) plus fixes proposed upstream, post-based token storage, a softer loopback notice and the refresh token idle limit. It brings IndieAuth\'s full feature set, including its own settings page. If a standalone IndieAuth plugin is active, that copy wins whatever its version, and the idle limit setting only works when it is an AccuWeaver build 5.1.0.2 or later. To switch to a standalone copy, install and activate it; to switch back, deactivate it.', 'accuweaver-wp-mcp' );
	}
	return '';
}
