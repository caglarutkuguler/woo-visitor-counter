<?php
/**
 * Decisions without WordPress: bots, time windows, thresholds and sales arithmetic.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * Pure rules, covered by tests/RulesTest.php.
 */
class Rules {

	const MAX_LIST  = 1000;
	const MAX_START = 999999999;

	/**
	 * Fragments of browser names that are not shoppers.
	 */
	const BOTS = array(
		'bot',
		'crawl',
		'spider',
		'slurp',
		'mediapartners',
		'facebookexternalhit',
		'bingpreview',
		'headless',
		'phantomjs',
		'lighthouse',
		'pagespeed',
		'gtmetrix',
		'pingdom',
		'uptime',
		'monitor',
		'curl/',
		'wget/',
		'python',
		'go-http-client',
		'java/',
		'libwww',
		'httpclient',
		'okhttp',
		'scrapy',
		'semrush',
		'ahrefs',
		'wordpress/',
		'ia_archiver',
		'whatsapp',
		'google-inspectiontool',
		'feedfetcher',
		'archive.org',
	);

	/**
	 * Whether a browser name belongs to a program. An empty name counts as a program.
	 *
	 * @param string $agent User agent.
	 * @return bool
	 */
	public static function is_bot( $agent ) {
		$agent = strtolower( trim( (string) $agent ) );

		if ( '' === $agent ) {
			return true;
		}

		foreach ( self::BOTS as $needle ) {
			if ( false !== strpos( $agent, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What to do with a visitor who is on a page. New visitors are refused when the list is full or when
	 * one network address already holds $per_source places; both only lower the figure.
	 *
	 * @param int $seen       When this visitor was last listed, 0 when not listed within the window.
	 * @param int $now        Time.
	 * @param int $total      Visitors in the list.
	 * @param int $same       Visitors in the list with the same network address.
	 * @param int $max        Largest list.
	 * @param int $per_source Places per address, 0 for no limit.
	 * @return string 'new', 'refresh' or '' when nothing is to be written.
	 */
	public static function admit( $seen, $now, $total, $same, $max, $per_source ) {
		if ( $seen > 0 ) {
			// A visitor seen in the last minute needs no new write.
			return $seen > $now - 60 ? '' : 'refresh';
		}

		if ( $total >= $max || ( $per_source > 0 && $same >= $per_source ) ) {
			return '';
		}

		return 'new';
	}

	/**
	 * A whole number typed or stored: digits only, inside the limits. Signs, decimals, exponents,
	 * INF, NAN, words and arrays give null.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Smallest.
	 * @param int   $max   Largest.
	 * @return int|null
	 */
	public static function whole( $value, $min, $max ) {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}

		if ( ! is_string( $value ) || ! preg_match( '/^[0-9]{1,9}$/D', trim( $value ) ) ) {
			return null;
		}

		$number = (int) trim( $value );

		return $number >= $min && $number <= $max ? $number : null;
	}

	/**
	 * The visit total as shown: visits counted here plus what the shop carried over from an earlier
	 * counter. Only this cumulative figure takes a starting value.
	 *
	 * @param int $counted Visits counted by the plugin.
	 * @param int $start   Starting value.
	 * @return int
	 */
	public static function total( $counted, $start ) {
		return max( 0, (int) $counted ) + max( 0, (int) $start );
	}

	/**
	 * Whether a real figure is high enough to be shown. A figure is never raised to reach it.
	 *
	 * @param int $count   Real figure.
	 * @param int $minimum Threshold of the shop.
	 * @return bool
	 */
	public static function visible( $count, $minimum ) {
		return (int) $count >= max( 1, (int) $minimum );
	}

	/**
	 * Units sold per product: ordered quantity less returned quantity.
	 *
	 * @param array $lines Rows of array( product id, quantity, refunded quantity (either sign) ).
	 * @return array product id => units.
	 */
	public static function units_sold( array $lines ) {
		$map = array();

		foreach ( $lines as $line ) {
			$id    = (int) $line[0];
			$units = max( 0, (int) floor( (float) $line[1] - abs( (float) $line[2] ) ) );

			if ( $id > 0 && $units > 0 ) {
				$map[ $id ] = ( isset( $map[ $id ] ) ? $map[ $id ] : 0 ) + $units;
			}
		}

		return $map;
	}

	/**
	 * A value from a fixed list.
	 *
	 * @param mixed $value    Stored value.
	 * @param array $allowed  Allowed integers.
	 * @param int   $fallback Default.
	 * @return int
	 */
	public static function choice( $value, array $allowed, $fallback ) {
		$number = self::whole( $value, 0, 999999999 );

		return in_array( $number, $allowed, true ) ? $number : $fallback;
	}

	/**
	 * Product numbers of a request: positive, unique, at most $max.
	 *
	 * @param mixed $ids List.
	 * @param int   $max Largest list.
	 * @return int[]
	 */
	public static function ids( $ids, $max ) {
		$clean = array();

		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			if ( is_scalar( $id ) && preg_match( '/^[0-9]{1,10}$/D', (string) $id ) && (int) $id > 0 ) {
				$clean[ (int) $id ] = (int) $id;
			}
		}

		return array_slice( array_values( $clean ), 0, $max );
	}

	/**
	 * Whether the browser's own request headers describe a visit by a person on this shop.
	 *
	 * @param string $fetch_site  Sec-Fetch-Site, or ''.
	 * @param string $purpose     Sec-Purpose or Purpose, or ''.
	 * @param string $origin_host Host of the Origin header, or ''.
	 * @param string $shop_host   Host of the shop.
	 * @return bool
	 */
	public static function from_shop_page( $fetch_site, $purpose, $origin_host, $shop_host ) {
		if ( '' !== $fetch_site && 'same-origin' !== $fetch_site ) {
			return false;
		}

		if ( false !== stripos( $purpose, 'prefetch' ) || false !== stripos( $purpose, 'prerender' ) ) {
			return false;
		}

		return '' === $origin_host || 0 === strcasecmp( $origin_host, $shop_host );
	}
}
