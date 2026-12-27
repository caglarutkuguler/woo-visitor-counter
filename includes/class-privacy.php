<?php
/**
 * Personal data export and erasure.
 *
 * Visitor codes cannot be looked up by e-mail address. Cart counting rows of a customer with an account
 * can: the random cart number is kept in the WooCommerce session of that account.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * Exporter and eraser.
 */
class Privacy {

	const PER_PAGE = 50;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
	}

	/**
	 * Add the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function exporters( $exporters ) {
		$exporters['meg-visitor-counter'] = array(
			'exporter_friendly_name' => __( 'Shopping cart counting', 'meg-visitor-counter' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function erasers( $erasers ) {
		$erasers['meg-visitor-counter'] = array(
			'eraser_friendly_name' => __( 'Shopping cart counting', 'meg-visitor-counter' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * The cart number of the account with this address, or ''.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private function token( $email ) {
		$user = get_user_by( 'email', $email );

		if ( ! $user || ! class_exists( 'WC_Session_Handler' ) ) {
			return '';
		}

		$session = ( new \WC_Session_Handler() )->get_session( (string) $user->ID, array() );
		$token   = isset( $session['megv_vc_token'] ) ? maybe_unserialize( $session['megv_vc_token'] ) : '';

		return is_string( $token ) && preg_match( '/^[a-f0-9]{20}$/D', $token ) ? $token : '';
	}

	/**
	 * Products this customer's cart is counted for.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$token = $this->token( $email );
		$rows  = '' === $token ? array() : Store::of( $token, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$data  = array();

		foreach ( $rows as $row ) {
			$id     = (int) substr( $row['list'], strlen( 'cart-' ) );
			$data[] = array(
				'group_id'    => 'megv-vc-carts',
				'group_label' => __( 'Shopping cart counting', 'meg-visitor-counter' ),
				'item_id'     => 'megv-vc-' . $row['list'],
				'data'        => array(
					array(
						'name'  => __( 'Product', 'meg-visitor-counter' ),
						'value' => sprintf( '#%1$d %2$s', $id, get_the_title( $id ) ),
					),
					array(
						'name'  => __( 'Last cart change', 'meg-visitor-counter' ),
						'value' => wp_date( 'Y-m-d H:i', (int) $row['seen'] ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Remove this customer's cart from the counting table.
	 *
	 * @param string $email Address.
	 * @return array
	 */
	public function erase( $email ) {
		$token = $this->token( $email );
		$rows  = '' === $token ? array() : Store::of( $token, 0, self::PER_PAGE );
		// Always from the start: the rows of the earlier pages are gone.
		$removed = Store::forget( $token, wp_list_pluck( $rows, 'list' ) );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $rows ) < self::PER_PAGE || ! $removed,
		);
	}
}
