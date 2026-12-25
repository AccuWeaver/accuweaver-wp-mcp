<?php
/**
 * Text checks for the changelog, docs and setup page wording (review issues 9, 10, 11).
 * Read from the repository checkout: docs/ is not part of the plugin zip.
 *
 * @package AccuWeaver\MCP
 */

$plugin_dir = dirname( __DIR__ );
$repo_dir   = dirname( $plugin_dir );
$readme     = (string) file_get_contents( $plugin_dir . '/readme.txt' );
$changelog  = (string) substr( $readme, (int) strpos( $readme, '== Changelog ==' ) );
$current    = (string) substr( $changelog, (int) strpos( $changelog, '= 0.6.13 =' ), (int) strpos( $changelog, '= 0.6.10 =' ) - (int) strpos( $changelog, '= 0.6.13 =' ) );

check( 'changelog 0.6.13: names the display name change', false !== strpos( $current, 'named "AccuWeaver WP MCP"' ) );
check( 'changelog 0.6.13: stored client name migration', false !== strpos( $current, 'stored client name "AccuWeaver WordPress MCP" or "AccuWeaver MCP for WordPress" is renamed' ) );
check( 'changelog 0.6.13: new logo', false !== strpos( $current, 'New logo' ) );
check( 'changelog: no entries for unreleased 0.6.11 or 0.6.12', false === strpos( $changelog, '= 0.6.11 =' ) && false === strpos( $changelog, '= 0.6.12 =' ) );
check( 'changelog 0.6.13: no stale old name outside quoted legacy names', false === strpos( preg_replace( '/"AccuWeaver (WordPress MCP|MCP for WordPress)"/', '', $current ), 'MCP for WordPress' ) );

$guide  = (string) file_get_contents( $repo_dir . '/docs/setup-guide.md' );
$manual = (string) file_get_contents( $repo_dir . '/docs/user-manual.md' );
check( 'docs: no pre-6.9 behavior described', false === stripos( $guide, 'older than 6.9' ) && false === stripos( $manual, 'no tools are offered' ) );
check( 'docs: user manual says 6.9 is required and older sites stay on 0.6.10', false !== strpos( $manual, 'WordPress 6.9 or later is required' ) && false !== strpos( $manual, 'stay on 0.6.10' ) );

$setup = (string) file_get_contents( $plugin_dir . '/includes/setup-page.php' );
check( 'setup page: Kiro paragraph points at the setup guide, not the README', false === strpos( $setup, 'repository README' ) && false !== strpos( $setup, 'the steps are in the setup guide' ) );
