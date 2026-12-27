<?php
/**
 * WooCommerce > Settings > Products > Live visitor counter.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and their defaults.
 */
class Settings {

	const SECTION = 'megv_vc';

	const DEFAULTS = array(
		'views'        => 'yes',
		'sales'        => 'yes',
		'carts'        => 'yes',
		'stock'        => 'no',
		'store'        => 'no',
		'auto'         => 'yes',
		'loop'         => 'no',
		'view_window'  => '30',
		'sales_period' => '1',
		'cart_hours'   => '6',
		'min_views'    => '3',
		'min_sales'    => '2',
		'min_carts'    => '2',
		'start_total'  => '0',
		'delete_data'  => 'no',
	);

	const VIEW_WINDOWS = array( 15, 30, 60 );
	const SALES_DAYS   = array( 1, 7, 30 );
	const CART_HOURS   = array( 1, 6, 24, 48 );

	/**
	 * One setting.
	 *
	 * @param string $key Key without prefix.
	 * @return string
	 */
	public static function get( $key ) {
		return (string) get_option( 'megv_vc_' . $key, self::DEFAULTS[ $key ] );
	}

	/**
	 * A threshold. A stored value that is not a whole number from 1 to 1000 falls back to the default.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	public static function threshold( $key ) {
		$number = Rules::whole( self::get( $key ), 1, 1000 );

		return null === $number ? (int) self::DEFAULTS[ $key ] : $number;
	}

	/**
	 * Visits carried over from a previous counter. Anything invalid counts as none.
	 *
	 * @return int
	 */
	public static function start_total() {
		return (int) Rules::whole( self::get( 'start_total' ), 0, Rules::MAX_START );
	}

	/**
	 * A yes/no setting.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Minutes a visit is counted.
	 *
	 * @return int
	 */
	public static function view_window() {
		return Rules::choice( self::get( 'view_window' ), self::VIEW_WINDOWS, 30 );
	}

	/**
	 * Days of the sales figure.
	 *
	 * @return int
	 */
	public static function sales_days() {
		return Rules::choice( self::get( 'sales_period' ), self::SALES_DAYS, 1 );
	}

	/**
	 * Hours after the last cart change during which a cart is counted.
	 *
	 * @return int
	 */
	public static function cart_hours() {
		return Rules::choice( self::get( 'cart_hours' ), self::CART_HOURS, 6 );
	}

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_get_sections_products', array( $this, 'section' ) );
		add_filter( 'woocommerce_get_settings_products', array( $this, 'settings' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MEGV_VC_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_init', array( $this, 'privacy_text' ) );

		foreach ( array( 'min_views', 'min_sales', 'min_carts', 'start_total' ) as $key ) {
			add_filter( 'woocommerce_admin_settings_sanitize_option_megv_vc_' . $key, array( __CLASS__, 'clean_number' ), 10, 3 );
		}
	}

	/**
	 * Add the section.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public function section( $sections ) {
		$sections[ self::SECTION ] = __( 'Live visitor counter', 'meg-visitor-counter' );

		return $sections;
	}

	/**
	 * Fields of the section.
	 *
	 * @param array  $settings Fields.
	 * @param string $section  Current section.
	 * @return array
	 */
	public function settings( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		$intro = __( 'Every figure is counted from real visits, orders and carts. A figure below its threshold is hidden; it is never rounded up, padded or invented.', 'meg-visitor-counter' );

		return array(
			array(
				'title' => __( 'Live visitor counter', 'meg-visitor-counter' ),
				'type'  => 'title',
				'desc'  => $intro,
				'id'    => 'megv_vc_title',
			),
			$this->checkbox( 'views', __( 'Recent visitors', 'meg-visitor-counter' ), __( 'Show how many visitors opened the product recently', 'meg-visitor-counter' ) ),
			$this->select(
				'view_window',
				__( 'Visitor time window', 'meg-visitor-counter' ),
				array(
					'15' => __( '15 minutes', 'meg-visitor-counter' ),
					'30' => __( '30 minutes', 'meg-visitor-counter' ),
					'60' => __( '60 minutes', 'meg-visitor-counter' ),
				)
			),
			$this->number( 'min_views', __( 'Show visitors from', 'meg-visitor-counter' ), __( 'Hidden while the real number is lower. The number includes the person reading the page.', 'meg-visitor-counter' ) ),
			$this->checkbox( 'sales', __( 'Units sold', 'meg-visitor-counter' ), __( 'Show how many units were sold recently (paid orders, returned units removed)', 'meg-visitor-counter' ) ),
			$this->select(
				'sales_period',
				__( 'Sales period', 'meg-visitor-counter' ),
				array(
					'1'  => __( '24 hours', 'meg-visitor-counter' ),
					'7'  => __( '7 days', 'meg-visitor-counter' ),
					'30' => __( '30 days', 'meg-visitor-counter' ),
				)
			),
			$this->number( 'min_sales', __( 'Show sales from', 'meg-visitor-counter' ), __( 'Hidden while the real number is lower.', 'meg-visitor-counter' ) ),
			$this->checkbox( 'carts', __( 'Shopping carts', 'meg-visitor-counter' ), __( 'Show in how many carts the product is', 'meg-visitor-counter' ) ),
			$this->select(
				'cart_hours',
				__( 'Count carts changed within', 'meg-visitor-counter' ),
				array(
					'1'  => __( '1 hour', 'meg-visitor-counter' ),
					'6'  => __( '6 hours', 'meg-visitor-counter' ),
					'24' => __( '24 hours', 'meg-visitor-counter' ),
					'48' => __( '48 hours', 'meg-visitor-counter' ),
				)
			),
			$this->number( 'min_carts', __( 'Show carts from', 'meg-visitor-counter' ), __( 'Hidden while the real number is lower.', 'meg-visitor-counter' ) ),
			$this->checkbox( 'stock', __( 'Low stock', 'meg-visitor-counter' ), __( 'Show the units left when stock is at or below the low stock threshold. WooCommerce can already print the stock level (Products > Inventory); do not show it twice.', 'meg-visitor-counter' ) ),
			$this->checkbox( 'auto', __( 'Product page', 'meg-visitor-counter' ), __( 'Add the figures to the product summary, next to the add to cart form. Turn off to place them with the block or the [megv_social_proof] shortcode.', 'meg-visitor-counter' ) ),
			$this->checkbox( 'loop', __( 'Product lists', 'meg-visitor-counter' ), __( 'Also show the figures in shop and category lists', 'meg-visitor-counter' ) ),
			$this->checkbox( 'store', __( 'Store-wide counter', 'meg-visitor-counter' ), __( 'Count visitors on all pages for the [megv_store_visitors] and [megv_total_visits] shortcodes. Adds one small request to every page view.', 'meg-visitor-counter' ) ),
			array(
				'id'                => 'megv_vc_start_total',
				'type'              => 'number',
				'title'             => __( 'Starting value carried over from a previous counter', 'meg-visitor-counter' ),
				'desc'              => sprintf(
					/* translators: %s: number of visits. */
					__( 'Added to the visit total of [megv_total_visits] only, never to recent visitors, sales or carts. Leave at 0 if you had no counter before. Visits counted by this plugin so far: %s.', 'meg-visitor-counter' ),
					number_format_i18n( Store::total() )
				),
				'default'           => self::DEFAULTS['start_total'],
				'css'               => 'width:140px;',
				'custom_attributes' => array(
					'min'  => '0',
					'max'  => (string) Rules::MAX_START,
					'step' => '1',
				),
			),
			$this->checkbox( 'delete_data', __( 'Uninstall', 'meg-visitor-counter' ), __( 'Delete the settings and the visit total when the plugin is deleted', 'meg-visitor-counter' ) ),
			array(
				'type' => 'sectionend',
				'id'   => 'megv_vc_title',
			),
		);
	}

	/**
	 * A checkbox field.
	 *
	 * @param string $key   Key.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @return array
	 */
	private function checkbox( $key, $title, $desc ) {
		return array(
			'id'      => 'megv_vc_' . $key,
			'type'    => 'checkbox',
			'title'   => $title,
			'desc'    => $desc,
			'default' => self::DEFAULTS[ $key ],
		);
	}

	/**
	 * A select field.
	 *
	 * @param string $key     Key.
	 * @param string $title   Title.
	 * @param array  $options Options.
	 * @return array
	 */
	private function select( $key, $title, $options ) {
		return array(
			'id'      => 'megv_vc_' . $key,
			'type'    => 'select',
			'class'   => 'wc-enhanced-select',
			'title'   => $title,
			'options' => $options,
			'default' => self::DEFAULTS[ $key ],
		);
	}

	/**
	 * A threshold field.
	 *
	 * @param string $key   Key.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @return array
	 */
	private function number( $key, $title, $desc ) {
		return array(
			'id'                => 'megv_vc_' . $key,
			'type'              => 'number',
			'title'             => $title,
			'desc'              => $desc,
			'default'           => self::DEFAULTS[ $key ],
			'css'               => 'width:90px;',
			'custom_attributes' => array(
				'min'  => '1',
				'max'  => '1000',
				'step' => '1',
			),
		);
	}

	/**
	 * Refuse anything that is not a whole number inside the limits and keep the saved value.
	 *
	 * @param mixed $value  Cleaned value.
	 * @param array $option Field.
	 * @param mixed $raw    Posted value.
	 * @return string
	 */
	public static function clean_number( $value, $option, $raw ) {
		$key    = substr( $option['id'], strlen( 'megv_vc_' ) );
		$start  = 'start_total' === $key;
		$number = Rules::whole( $raw, $start ? 0 : 1, $start ? Rules::MAX_START : 1000 );

		if ( null !== $number ) {
			return (string) $number;
		}

		if ( class_exists( 'WC_Admin_Settings' ) ) {
			\WC_Admin_Settings::add_error(
				sprintf(
					/* translators: %s: name of the setting. */
					__( '"%s" was not saved: enter a whole number inside the allowed range.', 'meg-visitor-counter' ),
					$option['title']
				)
			);
		}

		return self::get( $key );
	}

	/**
	 * Settings link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION ) ),
				esc_html__( 'Settings', 'meg-visitor-counter' )
			)
		);

		return $links;
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			'MEG Live Visitor Counter for WooCommerce',
			wp_kses_post( wpautop( __( 'To show how many visitors looked at a product, the shop turns the network address and browser name into a one-way code with a key that changes every day. The address itself is not stored and nothing is saved in your browser for this. Visitor codes are removed within about two hours. When you change your shopping cart, a random number kept in your cart session is used to count carts; it is removed from the counting table within about two days after the last change.', 'meg-visitor-counter' ) ) )
		);
	}
}
