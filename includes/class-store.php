<?php
/**
 * Short lived counting data in one small table, through the database connection WordPress already has.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

// The plugin's own table: nothing else reads it and object caching would give stale figures.
// phpcs:disable WordPress.DB.DirectDatabaseQuery
// The only text put into the statements below is a repeated group of placeholders.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * One row per list and visitor: "view-12", "store", "cart-12". The row "total" holds the visit total.
 */
class Store {

	const SCHEMA = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'megv_vc_hits';
	}

	/**
	 * Create the table when it is missing or old.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = self::table();

		dbDelta(
			"CREATE TABLE $table (
				list varchar(40) NOT NULL,
				visitor char(20) NOT NULL,
				source char(12) NOT NULL DEFAULT '',
				seen bigint(20) unsigned NOT NULL DEFAULT 0,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (list,visitor),
				KEY age (list,seen)
			) {$wpdb->get_charset_collate()};"
		);

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( 'megv_vc_db', self::SCHEMA, true );
		}
	}

	/**
	 * Placeholders and values for "one of these lists, seen after its own limit".
	 *
	 * @param array $since list => oldest time that still counts.
	 * @return array array( SQL with placeholders, values )
	 */
	private static function where( array $since ) {
		$values = array();

		foreach ( $since as $list => $time ) {
			array_push( $values, $list, $time );
		}

		return array( implode( ' OR ', array_fill( 0, count( $since ), '(list = %s AND seen > %d)' ) ), $values );
	}

	/**
	 * What one visitor needs to know before being added, in one read.
	 *
	 * @param array  $since  list => oldest time that still counts.
	 * @param string $key    Visitor key.
	 * @param string $old    The same visitor's key of yesterday, or ''.
	 * @param string $source Keyed hash of the network address.
	 * @return array list => array( total, same, mine, old )
	 */
	public static function stats( array $since, $key, $old, $source ) {
		global $wpdb;

		if ( ! $since ) {
			return array();
		}

		list( $where, $values ) = self::where( $since );

		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT list, COUNT(*) AS total, SUM(source = %s) AS same, MAX(IF(visitor = %s, seen, 0)) AS mine, MAX(IF(visitor = %s, seen, 0)) AS old FROM %i WHERE $where GROUP BY list",
				array_merge( array( $source, $key, '' === $old ? '-' : $old, self::table() ), $values )
			),
			ARRAY_A
		);
		$stats = array();

		foreach ( (array) $rows as $row ) {
			$stats[ $row['list'] ] = array_map( 'intval', array_diff_key( $row, array( 'list' => 1 ) ) );
		}

		return $stats;
	}

	/**
	 * Add or refresh rows in one statement. "hits" are added up, which only the total row uses.
	 *
	 * @param array $rows Rows of array( list, visitor, source, seen, hits ).
	 * @return void
	 */
	public static function put( array $rows ) {
		global $wpdb;

		if ( ! $rows ) {
			return;
		}

		// The same order in every request keeps concurrent statements from deadlocking.
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( $a[0] . $a[1], $b[0] . $b[1] );
			}
		);

		$values = array( self::table() );

		foreach ( $rows as $row ) {
			array_push( $values, ...$row );
		}

		$groups = implode( ',', array_fill( 0, count( $rows ), '(%s, %s, %s, %d, %d)' ) );

		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (list, visitor, source, seen, hits) VALUES $groups ON DUPLICATE KEY UPDATE source = VALUES(source), seen = VALUES(seen), hits = hits + VALUES(hits)", $values ) );
	}

	/**
	 * Visitors in several lists, in one read.
	 *
	 * @param array $since list => oldest time that still counts.
	 * @return array list => count
	 */
	public static function counts( array $since ) {
		global $wpdb;

		if ( ! $since ) {
			return array();
		}

		list( $where, $values ) = self::where( $since );

		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT list, COUNT(*) AS total FROM %i WHERE $where GROUP BY list", array_merge( array( self::table() ), $values ) ), ARRAY_A );
		$found = array();

		foreach ( (array) $rows as $row ) {
			$found[ $row['list'] ] = (int) $row['total'];
		}

		return $found;
	}

	/**
	 * Visits counted by this plugin since it was installed.
	 *
	 * @return int
	 */
	public static function total() {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT hits FROM %i WHERE list = 'total' AND visitor = '-'", self::table() ) );
	}

	/**
	 * Lists a visitor or cart key is in.
	 *
	 * @param string $key   Key.
	 * @param int    $from  Rows to skip.
	 * @param int    $limit Most rows.
	 * @return array Rows of array( list, seen ).
	 */
	public static function of( $key, $from, $limit ) {
		global $wpdb;

		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT list, seen FROM %i WHERE visitor = %s AND list LIKE %s ORDER BY list LIMIT %d, %d', self::table(), $key, 'cart-%', $from, $limit ), ARRAY_A );
	}

	/**
	 * Take a cart out of lists.
	 *
	 * @param string   $key   Cart key.
	 * @param string[] $lists Lists.
	 * @return int Rows removed.
	 */
	public static function forget( $key, array $lists ) {
		global $wpdb;

		if ( ! $lists ) {
			return 0;
		}

		$in = implode( ',', array_fill( 0, count( $lists ), '%s' ) );

		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE visitor = %s AND list IN ($in)", array_merge( array( self::table(), $key ), $lists ) ) );
	}

	/**
	 * Delete rows that can no longer count, so that no visitor code is kept. Visitor lists last at most
	 * an hour, cart lists two days. The total stays.
	 *
	 * @return void
	 */
	public static function sweep() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE (list LIKE %s OR list = 'store') AND seen < %d", self::table(), 'view-%', time() - HOUR_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE list LIKE %s AND seen < %d', self::table(), 'cart-%', time() - 2 * DAY_IN_SECONDS ) );
	}
}
