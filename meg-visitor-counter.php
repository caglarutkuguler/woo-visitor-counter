<?php
/**
 * Plugin Name:          MEG Live Visitor Counter for WooCommerce
 * Description:          Shows real figures on product pages: recent visitors, units sold and shopping carts. No invented numbers, no tracking cookie, works with page caches.
 * Version:              1.0.0
 * Requires at least:    7.1
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               MEG Venture
 * Author URI:           https://megventure.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          meg-visitor-counter
 * Domain Path:          /languages
 * WC requires at least: 10.0
 * WC tested up to:      11.4
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

define( 'MEGV_VC_VERSION', '1.0.0' );
define( 'MEGV_VC_FILE', __FILE__ );
define( 'MEGV_VC_PATH', plugin_dir_path( __FILE__ ) );

require_once MEGV_VC_PATH . 'includes/class-rules.php';
require_once MEGV_VC_PATH . 'includes/class-settings.php';
require_once MEGV_VC_PATH . 'includes/class-store.php';
require_once MEGV_VC_PATH . 'includes/class-visitor.php';
require_once MEGV_VC_PATH . 'includes/class-sales.php';
require_once MEGV_VC_PATH . 'includes/class-carts.php';
require_once MEGV_VC_PATH . 'includes/class-endpoint.php';
require_once MEGV_VC_PATH . 'includes/class-storefront.php';
require_once MEGV_VC_PATH . 'includes/class-privacy.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MEGV_VC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MEGV_VC_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', __NAMESPACE__ . '\\missing_woocommerce_notice' );
			return;
		}

		add_action( 'megv_vc_sweep', array( Store::class, 'sweep' ) );
		add_action(
			'init',
			static function () {
				// Both options are loaded with all the others, so this costs no query.
				if ( Store::SCHEMA !== get_option( 'megv_vc_db' ) ) {
					Store::install();
				}
				if ( ! wp_next_scheduled( 'megv_vc_sweep' ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'megv_vc_sweep' );
				}
				if ( ! wp_next_scheduled( Sales::EVENT ) ) {
					wp_schedule_event( time(), 'megv_vc_ten_minutes', Sales::EVENT );
				}
			}
		);

		( new Settings() )->register();
		( new Sales() )->register();
		( new Carts() )->register();
		( new Endpoint() )->register();
		( new Storefront() )->register();
		( new Privacy() )->register();
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		// Saved options are loaded with the others; a missing one costs a query on every page.
		foreach ( Settings::DEFAULTS as $key => $value ) {
			add_option( 'megv_vc_' . $key, $value );
		}
		Store::install();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'megv_vc_sweep' );
		wp_clear_scheduled_hook( Sales::EVENT );
		wp_clear_scheduled_hook( Sales::SOON );
	}
);

/**
 * Version of a style or script: the plugin version and the time the file last changed, so that a
 * reinstalled file is not served from a browser or CDN cache.
 *
 * @param string $path File, relative to the plugin folder.
 * @return string
 */
function asset_version( $path ) {
	$file = MEGV_VC_PATH . $path;

	return file_exists( $file ) ? MEGV_VC_VERSION . '.' . filemtime( $file ) : MEGV_VC_VERSION;
}

/**
 * Tell administrators that WooCommerce is needed.
 *
 * @return void
 */
function missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'MEG Live Visitor Counter for WooCommerce needs WooCommerce to be installed and active.', 'meg-visitor-counter' )
	);
}
