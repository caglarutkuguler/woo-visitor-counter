<?php
/**
 * Units sold in the period, from paid orders.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * One table of all products, rebuilt by WP-Cron every ten minutes and about a minute after an order changes.
 */
class Sales {

	const EVENT    = 'megv_vc_sales_refresh';
	const SOON     = 'megv_vc_sales_soon';
	const OUTDATED = 3600;
	const PAGES    = 20;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_order_refunded', 'woocommerce_refund_deleted', 'woocommerce_trash_order', 'woocommerce_delete_order', 'woocommerce_untrash_order', 'update_option_megv_vc_sales_period', 'update_option_megv_vc_sales' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'soon' ), 10, 0 );
		}

		add_filter( 'cron_schedules', array( $this, 'interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- ten minutes.
		add_action( self::EVENT, array( __CLASS__, 'refresh' ) );
		add_action( self::SOON, array( __CLASS__, 'refresh' ) );
	}

	/**
	 * Ten minute interval.
	 *
	 * @param array $schedules Intervals.
	 * @return array
	 */
	public function interval( $schedules ) {
		$schedules['megv_vc_ten_minutes'] = array(
			'interval' => 10 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every ten minutes', 'meg-visitor-counter' ),
		);

		return $schedules;
	}

	/**
	 * Something changed: rebuild in about a minute, in the background.
	 *
	 * @return void
	 */
	public static function soon() {
		if ( Settings::on( 'sales' ) && ! wp_next_scheduled( self::SOON ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SOON );
		}
	}

	/**
	 * Rebuild the table. Runs from WP-Cron only, never in a page view.
	 *
	 * @return void
	 */
	public static function refresh() {
		if ( ! Settings::on( 'sales' ) ) {
			return;
		}

		$days    = Settings::sales_days();
		$started = time();

		update_option(
			'megv_vc_sales_table',
			array(
				'at'   => $started,
				'days' => $days,
				'map'  => self::build( $days ),
			),
			false
		);
	}

	/**
	 * Units of one product. An outdated table, or one of another period, is not shown.
	 *
	 * @param int $product_id Product.
	 * @return int
	 */
	public static function units( $product_id ) {
		$data = get_option( 'megv_vc_sales_table' );

		if ( ! isset( $data['at'], $data['days'], $data['map'][ $product_id ] ) || Settings::sales_days() !== $data['days'] || time() - $data['at'] > self::OUTDATED ) {
			return 0;
		}

		return (int) $data['map'][ $product_id ];
	}

	/**
	 * Read the orders of the period through the order API, so both order storages work.
	 *
	 * Very busy shops: only the newest 2,000 orders are read, which can only lower the figure.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public static function build( $days ) {
		$since = '>' . ( time() - $days * DAY_IN_SECONDS );

		$refunded = array();
		foreach ( wc_get_orders(
			array(
				'type'         => 'shop_order_refund',
				'date_created' => $since,
				'limit'        => 2000,
			)
		) as $refund ) {
			$refunded[ $refund->get_parent_id() ] = true;
		}

		$lines = array();

		for ( $page = 1; $page <= self::PAGES; $page++ ) {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => wc_get_is_paid_statuses(),
					'date_created' => $since,
					'limit'        => 100,
					'paged'        => $page,
					'orderby'      => 'date',
					'order'        => 'DESC',
				)
			);

			foreach ( $orders as $order ) {
				foreach ( $order->get_items() as $item_id => $item ) {
					$back    = isset( $refunded[ $order->get_id() ] ) ? $order->get_qty_refunded_for_item( $item_id ) : 0;
					$lines[] = array( $item->get_product_id(), $item->get_quantity(), $back );
				}
			}

			if ( count( $orders ) < 100 ) {
				break;
			}
		}

		return Rules::units_sold( $lines );
	}
}
