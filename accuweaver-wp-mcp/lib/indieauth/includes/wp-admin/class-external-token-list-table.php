<?php
/**
 * External Token Table class file.
 *
 * @package IndieAuth
 */

namespace IndieAuth\WP_Admin;

use IndieAuth\Ticket\External_User_Token;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! \class_exists( 'WP_List_Table' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class for displaying external tokens in a WP_List_Table.
 */
class External_Token_List_Table extends \WP_List_Table {
	/**
	 * Get columns for the table.
	 *
	 * @return array Column headers.
	 */
	public function get_columns() {
		return array(
			'cb'            => '<input type="checkbox" />',
			'resource'      => \__( 'Resource', 'accuweaver-wp-mcp' ),
			'refresh_token' => \__( 'Refresh Token', 'accuweaver-wp-mcp' ),
			'issued_at'     => \__( 'Issue Date', 'accuweaver-wp-mcp' ),
			'expiration'    => \__( 'Expires', 'accuweaver-wp-mcp' ),
		);
	}

	/**
	 * Get bulk actions for the table.
	 *
	 * @return array Bulk actions.
	 */
	public function get_bulk_actions() {
		return array(
			'revoke' => \__( 'Revoke', 'accuweaver-wp-mcp' ),
			'verify' => \__( 'Verify', 'accuweaver-wp-mcp' ),
		);
	}

	/**
	 * Get sortable columns for the table.
	 *
	 * @return array Sortable columns.
	 */
	public function get_sortable_columns() {
		return array();
	}

	/**
	 * Prepare the items for the table.
	 */
	public function prepare_items() {
		$columns = $this->get_columns();
		$hidden  = array();
		$this->process_action();
		$this->_column_headers = array( $columns, $hidden, $this->get_sortable_columns() );
		$tokens                = new External_User_Token();
		$tokens                = $tokens->get_all();
		if ( empty( $tokens ) ) {
			return;
		}

		$this->items = array();
		$this->set_pagination_args(
			array(
				'total_items' => count( $tokens ),
				'total_pages' => 1,
				'per_page'    => count( $tokens ),
			)
		);
		foreach ( $tokens as $value ) {
			$this->items[] = $value;
		}
	}

	/**
	 * Default column handler.
	 *
	 * @param array  $item        The current item.
	 * @param string $column_name The column name.
	 * @return string Column value.
	 */
	public function column_default( $item, $column_name ) {
		if ( ! array_key_exists( $column_name, $item ) ) {
			return \__( 'None', 'accuweaver-wp-mcp' );
		}
		return $item[ $column_name ];
	}

	/**
	 * Checkbox column handler.
	 *
	 * @param array $item The current item.
	 * @return string Checkbox HTML.
	 */
	public function column_cb( $item ) {
		return \sprintf( '<input type="checkbox" name="tokens[]" value="%s" />', \esc_attr( $item['access_token'] ) );
	}

	/**
	 * Process bulk actions.
	 */
	public function process_action() {
		$t      = isset( $_REQUEST['tokens'] ) ? \array_map( 'sanitize_text_field', \wp_unslash( $_REQUEST['tokens'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tokens = new External_User_Token();
		switch ( $this->current_action() ) {
			case 'revoke':
				$tokens->destroy( $t );
				break;
			case 'verify':
				foreach ( $t as $token ) {
					$item = $tokens->get( $token );
					if ( ! $item ) {
						continue;
					}

					if ( $tokens->verify( $token ) ) {
						$type = 'success';
						// translators: Host of the resource the token is for.
						$message = \__( 'The token for %s is valid.', 'accuweaver-wp-mcp' );
					} else {
						$type = 'error';
						// translators: Host of the resource the token is for.
						$message = \__( 'The token for %s could not be verified.', 'accuweaver-wp-mcp' );
					}

					\printf(
						'<div class="notice notice-%1$s"><p>%2$s</p></div>',
						\esc_attr( $type ),
						\esc_html( \sprintf( $message, $this->column_resource( $item ) ) )
					);
				}
				break;
			default:
		}
	}

	/**
	 * Expiration column handler.
	 *
	 * @param array $item The current item.
	 * @return string Expiration display.
	 */
	public function column_expiration( $item ) {
		if ( ! isset( $item['expiration'] ) ) {
			return \__( 'Never', 'accuweaver-wp-mcp' );
		}
		$time      = (int) $item['expiration'];
		$time_diff = time() - $time;
		if ( $time_diff > 0 && $time_diff < DAY_IN_SECONDS ) {
			// translators: Human time difference ago.
			return \sprintf( \__( '%s ago', 'accuweaver-wp-mcp' ), \human_time_diff( $time ) );
		}
		return \wp_date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $time );
	}

	/**
	 * Issued at column handler.
	 *
	 * @param array $item The current item.
	 * @return string Issue date display.
	 */
	public function column_issued_at( $item ) {
		if ( ! array_key_exists( 'iat', $item ) ) {
			return \__( 'None', 'accuweaver-wp-mcp' );
		}

		return \wp_date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $item['iat'] );
	}

	/**
	 * Refresh token column handler.
	 *
	 * @param array $item The current item.
	 * @return string Refresh token status.
	 */
	public function column_refresh_token( $item ) {
		if ( ! array_key_exists( 'refresh_token', $item ) ) {
			return \__( 'None', 'accuweaver-wp-mcp' );
		}

		return \__( 'Set', 'accuweaver-wp-mcp' );
	}

	/**
	 * Resource column handler.
	 *
	 * @param array $item The current item.
	 * @return string Resource host.
	 */
	public function column_resource( $item ) {
		if ( ! array_key_exists( 'resource', $item ) ) {
			return \__( 'None', 'accuweaver-wp-mcp' );
		}
		return \wp_parse_url( $item['resource'], PHP_URL_HOST );
	}
}
