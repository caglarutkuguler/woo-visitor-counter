<?php
/**
 * Empty, cacheable containers and the script that fills them.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * No figure is ever printed into the page.
 */
class Storefront {

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'assets_and_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'wp_footer', array( $this, 'config' ), 5 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'summary' ), 31 );
		add_action( 'woocommerce_after_shop_loop_item_title', array( $this, 'loop' ), 15 );
		add_shortcode( 'megv_social_proof', array( $this, 'shortcode' ) );
		add_shortcode( 'megv_store_visitors', array( $this, 'store_shortcode' ) );
		add_shortcode( 'megv_total_visits', array( $this, 'total_shortcode' ) );
	}

	/**
	 * Register script, style and block.
	 *
	 * @return void
	 */
	public function assets_and_block() {
		wp_register_script( 'megv-vc', plugins_url( 'assets/js/indicators.js', MEGV_VC_FILE ), array(), asset_version( 'assets/js/indicators.js' ), array( 'in_footer' => true ) );
		wp_register_style( 'megv-vc', plugins_url( 'assets/css/indicators.css', MEGV_VC_FILE ), array(), asset_version( 'assets/css/indicators.css' ) );
		wp_register_script( 'megv-vc-editor', plugins_url( 'blocks/indicators/editor.js', MEGV_VC_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), asset_version( 'blocks/indicators/editor.js' ), true );
		wp_set_script_translations( 'megv-vc-editor', 'meg-visitor-counter', MEGV_VC_PATH . 'languages' );

		register_block_type(
			MEGV_VC_PATH . 'blocks/indicators',
			array( 'render_callback' => array( $this, 'block' ) )
		);
	}

	/**
	 * Product pages count visits even when the figures are placed elsewhere; the store counter needs all pages.
	 *
	 * @return void
	 */
	public function maybe_enqueue() {
		if ( is_product() || Settings::on( 'store' ) ) {
			$this->enqueue();
		}
	}

	/**
	 * Load the script and style.
	 *
	 * @return void
	 */
	private function enqueue() {
		wp_enqueue_script( 'megv-vc' );
		wp_enqueue_style( 'megv-vc' );
	}

	/**
	 * Tell the script which page this is. Identical for every visitor, so safe to cache.
	 *
	 * @return void
	 */
	public function config() {
		if ( ! wp_script_is( 'megv-vc', 'enqueued' ) ) {
			return;
		}

		$preview = is_preview() || is_customize_preview();

		wp_add_inline_script(
			'megv-vc',
			'window.megvVc=' . wp_json_encode(
				array(
					'url'   => esc_url_raw( rest_url( 'megv-vc/v1/pulse' ) ),
					'view'  => ! $preview && is_product() ? (int) get_queried_object_id() : 0,
					'store' => Settings::on( 'store' ),
					'count' => ! $preview,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The container of one product.
	 *
	 * @param int    $product_id Product.
	 * @param string $place      auto, loop or manual.
	 * @return string
	 */
	private function container( $product_id, $place ) {
		$this->enqueue();

		return sprintf(
			'<div class="megv-vc megv-vc--%1$s" data-megv-vc-product="%2$d" hidden></div>',
			esc_attr( $place ),
			(int) $product_id
		);
	}

	/**
	 * Product page.
	 *
	 * @return void
	 */
	public function summary() {
		global $product;

		if ( Settings::on( 'auto' ) && $product instanceof \WC_Product ) {
			echo $this->container( $product->get_id(), 'auto' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in container().
		}
	}

	/**
	 * Product lists.
	 *
	 * @return void
	 */
	public function loop() {
		global $product;

		if ( Settings::on( 'loop' ) && $product instanceof \WC_Product ) {
			echo $this->container( $product->get_id(), 'loop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in container().
		}
	}

	/**
	 * [megv_social_proof id="12"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'megv_social_proof' );
		$id   = absint( $atts['id'] );

		if ( ! $id && 'product' === get_post_type() ) {
			$id = (int) get_the_ID();
		}

		return $id ? $this->container( $id, 'manual' ) : '';
	}

	/**
	 * [megv_store_visitors]. Empty unless the store-wide counter is on.
	 *
	 * @return string
	 */
	public function store_shortcode() {
		if ( ! Settings::on( 'store' ) ) {
			return '';
		}

		$this->enqueue();

		return '<div class="megv-vc megv-vc--store" data-megv-vc-store hidden></div>';
	}

	/**
	 * [megv_total_visits]. Empty unless the store-wide counter is on.
	 *
	 * @return string
	 */
	public function total_shortcode() {
		if ( ! Settings::on( 'store' ) ) {
			return '';
		}

		$this->enqueue();

		return '<div class="megv-vc megv-vc--total" data-megv-vc-total hidden></div>';
	}

	/**
	 * The block.
	 *
	 * @param array          $attributes Attributes.
	 * @param string         $content    Unused.
	 * @param \WP_Block|null $block      Block.
	 * @return string
	 */
	public function block( $attributes, $content = '', $block = null ) {
		$id = isset( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;

		if ( ! $id && $block && isset( $block->context['postId'] ) && 'product' === get_post_type( $block->context['postId'] ) ) {
			$id = (int) $block->context['postId'];
		}

		if ( ! $id && 'product' === get_post_type() ) {
			$id = (int) get_the_ID();
		}

		return $id ? '<div ' . get_block_wrapper_attributes() . '>' . $this->container( $id, 'manual' ) . '</div>' : '';
	}
}
