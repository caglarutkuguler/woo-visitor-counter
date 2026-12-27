<?php
/**
 * Removes visitor and cart codes; the settings and the visit total only when the shop asked for it.
 *
 * @package Megventure\Woo\VisitorCounter
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

wp_clear_scheduled_hook( 'megv_vc_sweep' );
wp_clear_scheduled_hook( 'megv_vc_sales_refresh' );
wp_clear_scheduled_hook( 'megv_vc_sales_soon' );
delete_option( 'megv_vc_sales_table' );

$megv_vc_table = $wpdb->prefix . 'megv_vc_hits';

// phpcs:disable WordPress.DB.DirectDatabaseQuery
if ( 'yes' !== get_option( 'megv_vc_delete_data' ) ) {
	// Codes are temporary and always removed.
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE list <> 'total'", $megv_vc_table ) );
	return;
}

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $megv_vc_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
// phpcs:enable

foreach ( array( 'views', 'sales', 'carts', 'stock', 'store', 'auto', 'loop', 'view_window', 'sales_period', 'cart_hours', 'min_views', 'min_sales', 'min_carts', 'start_total', 'delete_data', 'db' ) as $megv_vc_key ) {
	delete_option( 'megv_vc_' . $megv_vc_key );
}
