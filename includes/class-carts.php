<?php
/**
 * Which carts hold a product, updated only when a cart changes.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * Each cart is known by a random number inside its own WooCommerce session.
 */
class Carts {

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( array( 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_cart_item_restored', 'woocommerce_after_cart_item_quantity_update', 'woocommerce_cart_emptied' ) as $hook ) {
			add_action( $hook, array( $this, 'sync' ), 20, 0 );
		}

		// An order was placed: the products are no longer waiting in the cart.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'ordered' ), 20, 0 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'ordered' ), 20, 0 );
	}

	/**
	 * Record the cart as it is now.
	 *
	 * @return void
	 */
	public function sync() {
		if ( ! Settings::on( 'carts' ) || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return;
		}

		$products = array();

		foreach ( WC()->cart->cart_contents as $item ) {
			if ( ! empty( $item['product_id'] ) ) {
				$products[ (int) $item['product_id'] ] = (int) $item['product_id'];
			}
		}

		$this->store( array_values( $products ) );
	}

	/**
	 * Forget this cart after an order.
	 *
	 * @return void
	 */
	public function ordered() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$this->store( array() );
		}
	}

	/**
	 * Write the difference.
	 *
	 * @param int[] $products Products in the cart.
	 * @return void
	 */
	private function store( array $products ) {
		$before = array_map( 'intval', (array) WC()->session->get( 'megv_vc_products', array() ) );
		$token  = (string) WC()->session->get( 'megv_vc_token', '' );

		// Programs and staff are not shoppers. Adding by a plain link (GET) is what crawlers do.
		if ( Rules::is_bot( Visitor::server( 'HTTP_USER_AGENT' ) ) || Visitor::is_staff() ) {
			$products = array();
		} elseif ( 'POST' !== Visitor::server( 'REQUEST_METHOD' ) ) {
			$products = array_values( array_intersect( $products, $before ) );
		}

		if ( ! $before && ! $products ) {
			return;
		}

		if ( '' === $token ) {
			$token = bin2hex( random_bytes( 10 ) );
			WC()->session->set( 'megv_vc_token', $token );
		}

		$gone = array();
		foreach ( array_diff( $before, $products ) as $product_id ) {
			$gone[] = 'cart-' . $product_id;
		}
		Store::forget( $token, $gone );

		if ( $products ) {
			$now    = time();
			$source = Visitor::source( Visitor::salt( $now ) );
			$limit  = Visitor::per_source();
			$since  = array();
			foreach ( $products as $product_id ) {
				$since[ 'cart-' . $product_id ] = $now - Settings::cart_hours() * HOUR_IN_SECONDS;
			}
			$stats = Store::stats( $since, $token, '', $source );
			$rows  = array();
			foreach ( array_keys( $since ) as $list ) {
				$have = isset( $stats[ $list ] ) ? $stats[ $list ] : array(
					'total' => 0,
					'same'  => 0,
					'mine'  => 0,
				);
				// A cart change always moves the time forward.
				if ( $have['mine'] || Rules::admit( 0, $now, $have['total'], $have['same'], Rules::MAX_LIST, $limit ) ) {
					$rows[] = array( $list, $token, $source, $now, 0 );
				}
			}
			Store::put( $rows );
		}

		WC()->session->set( 'megv_vc_products', $products );
	}
}
