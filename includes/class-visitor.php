<?php
/**
 * Who is asking: a person or a program, and under which short lived code.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * Request facts. Nothing here is stored as it arrives.
 */
class Visitor {

	/**
	 * A request header.
	 *
	 * @param string $name Server key.
	 * @return string
	 */
	public static function server( $name ) {
		return isset( $_SERVER[ $name ] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ), 0, 500 ) : '';
	}

	/**
	 * Network address. Proxy headers are not trusted unless the site adds the filter.
	 *
	 * @return string
	 */
	public static function address() {
		/**
		 * Visitor address, for sites behind a proxy that hides it.
		 *
		 * @param string $address REMOTE_ADDR.
		 */
		return (string) apply_filters( 'megv_vc_client_ip', self::server( 'REMOTE_ADDR' ) );
	}

	/**
	 * Whether a member of the shop staff is signed in in this browser. Their visits are not counted.
	 *
	 * @return bool
	 */
	public static function is_staff() {
		$user = get_current_user_id();

		// REST requests without a nonce run signed out, so the cookie is checked directly.
		if ( ! $user ) {
			$user = (int) wp_validate_auth_cookie( '', 'logged_in' );
		}

		return $user && user_can( $user, 'edit_products' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
	}

	/**
	 * Key of one day, made from the secret keys of the site, so that nothing has to be written.
	 *
	 * @param int $time Time.
	 * @return string
	 */
	public static function salt( $time ) {
		return hash_hmac( 'sha256', 'megv-vc|' . gmdate( 'Y-m-d', $time ), wp_salt( 'nonce' ) );
	}

	/**
	 * Network address as a keyed code.
	 *
	 * @param string $salt Key.
	 * @return string
	 */
	public static function source( $salt ) {
		return substr( hash_hmac( 'sha256', self::address(), $salt ), 0, 12 );
	}

	/**
	 * Visitor as a keyed code.
	 *
	 * @param string $salt Key.
	 * @return string
	 */
	public static function key( $salt ) {
		return substr( hash_hmac( 'sha256', self::address() . '|' . self::server( 'HTTP_USER_AGENT' ), $salt ), 0, 20 );
	}

	/**
	 * Most visitors or carts one network address can add to a list.
	 *
	 * @return int
	 */
	public static function per_source() {
		/**
		 * Most visitors one network address can add to a list. 0 removes the limit.
		 *
		 * @param int $limit Limit.
		 */
		return (int) apply_filters( 'megv_vc_per_source_limit', 50 );
	}

	/**
	 * Count this visitor: at most one read and one write, whatever the number of lists.
	 *
	 * @param array $ttls list => seconds a visit counts. The list "store" also feeds the visit total.
	 * @return void
	 */
	public static function record( array $ttls ) {
		if ( ! $ttls ) {
			return;
		}

		$now    = time();
		$salt   = self::salt( $now );
		$key    = self::key( $salt );
		$old    = self::key( self::salt( $now - DAY_IN_SECONDS ) );
		$source = self::source( $salt );
		$limit  = self::per_source();
		$since  = array();

		foreach ( $ttls as $list => $ttl ) {
			$since[ $list ] = $now - $ttl;
		}

		$stats = Store::stats( $since, $key, $old, $source );
		$rows  = array();

		foreach ( array_keys( $ttls ) as $list ) {
			$have = isset( $stats[ $list ] ) ? $stats[ $list ] : array(
				'total' => 0,
				'same'  => 0,
				'mine'  => 0,
				'old'   => 0,
			);
			// Someone already listed under yesterday's key keeps it, so nobody counts twice at midnight.
			$as   = ! $have['mine'] && $have['old'] ? $old : $key;
			$seen = $have['mine'] ? $have['mine'] : $have['old'];
			$what = Rules::admit( $seen, $now, $have['total'], $have['same'], Rules::MAX_LIST, $limit );

			if ( '' === $what ) {
				continue;
			}

			$rows[] = array( $list, $as, $source, $now, 0 );

			if ( 'store' === $list && 'new' === $what ) {
				$rows[] = array( 'total', '-', '', $now, 1 );
			}
		}

		Store::put( $rows );
	}
}
