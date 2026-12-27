<?php
/**
 * The one request a page makes: POST megv-vc/v1/pulse.
 *
 * @package Megventure\Woo\VisitorCounter
 */

namespace Megventure\Woo\VisitorCounter;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the visit and answers with the texts that may be shown. Public on purpose: cached pages
 * cannot carry a nonce. It returns nothing below the thresholds.
 */
class Endpoint {

	const MAX_IDS = 48;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'route' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function route() {
		register_rest_route(
			'megv-vc/v1',
			'/pulse',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'pulse' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Answer one page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function pulse( $request ) {
		$view  = Rules::ids( array( $request->get_param( 'view' ) ), 1 );
		$view  = $view ? $view[0] : 0;
		$ids   = Rules::ids( $request->get_param( 'ids' ), self::MAX_IDS );
		$store = Settings::on( 'store' );

		$all = $view ? array_unique( array_merge( $ids, array( $view ) ) ) : $ids;
		if ( $all ) {
			_prime_post_caches( $all, false, true );
		}

		$window = Settings::view_window() * MINUTE_IN_SECONDS;

		if ( $this->countable( $request ) ) {
			$lists = array();
			if ( $view && Settings::on( 'views' ) && $this->is_public( $view ) ) {
				$lists[ 'view-' . $view ] = $window;
			}
			if ( $store ) {
				$lists['store'] = $window;
			}
			Visitor::record( $lists );
		}

		// All visitor and cart figures of the page in one read.
		$public = array_values( array_filter( $ids, array( $this, 'is_public' ) ) );
		$since  = array();
		foreach ( $public as $id ) {
			if ( Settings::on( 'views' ) ) {
				$since[ 'view-' . $id ] = time() - $window;
			}
			if ( Settings::on( 'carts' ) ) {
				$since[ 'cart-' . $id ] = time() - Settings::cart_hours() * HOUR_IN_SECONDS;
			}
		}
		if ( $store ) {
			$since['store'] = time() - $window;
		}
		$counts = Store::counts( $since );

		$items = array();
		foreach ( $public as $id ) {
			$list = $this->indicators( $id, $counts );
			if ( $list ) {
				$items[ $id ] = $list;
			}
		}

		$data = array( 'items' => (object) $items );

		if ( $store ) {
			$count = isset( $counts['store'] ) ? $counts['store'] : 0;
			if ( Rules::visible( $count, Settings::threshold( 'min_views' ) ) ) {
				$data['store'] = $this->text( 'store', $count );
			}
			if ( true === $request->get_param( 'total' ) ) {
				$count = Rules::total( Store::total(), Settings::start_total() );
				if ( $count > 0 ) {
					$data['total'] = $this->text( 'total', $count );
				}
			}
		}

		$response = new \WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}

	/**
	 * Whether this request is a person looking at a page of this shop.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private function countable( $request ) {
		$purpose = Visitor::server( 'HTTP_SEC_PURPOSE' ) . ' ' . Visitor::server( 'HTTP_PURPOSE' );

		// A link or image cannot count: the method WordPress can be told to assume is not enough.
		$count = 'POST' === Visitor::server( 'REQUEST_METHOD' )
			&& true === $request->get_param( 'count' )
			&& ! Rules::is_bot( Visitor::server( 'HTTP_USER_AGENT' ) )
			&& Rules::from_shop_page(
				Visitor::server( 'HTTP_SEC_FETCH_SITE' ),
				trim( $purpose ),
				(string) wp_parse_url( Visitor::server( 'HTTP_ORIGIN' ), PHP_URL_HOST ),
				(string) wp_parse_url( home_url(), PHP_URL_HOST )
			)
			&& ! Visitor::is_staff();

		/**
		 * Last word on whether a visit is counted, for example to wait for consent. It can only refuse.
		 *
		 * @param bool             $count   Decision so far.
		 * @param \WP_REST_Request $request Request.
		 */
		return $count && apply_filters( 'megv_vc_should_count', $count, $request );
	}

	/**
	 * Only published products without a password have figures.
	 *
	 * @param int $id Product.
	 * @return bool
	 */
	private function is_public( $id ) {
		$post = get_post( $id );

		return $post && 'product' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
	}

	/**
	 * Figures of one product that pass their thresholds.
	 *
	 * @param int   $id     Product.
	 * @param array $counts list => visitors or carts.
	 * @return array
	 */
	private function indicators( $id, array $counts ) {
		$list = array();

		if ( Settings::on( 'views' ) ) {
			$count = isset( $counts[ 'view-' . $id ] ) ? $counts[ 'view-' . $id ] : 0;
			if ( Rules::visible( $count, Settings::threshold( 'min_views' ) ) ) {
				$list[] = array( 'views', $this->text( 'views', $count ) );
			}
		}

		if ( Settings::on( 'sales' ) ) {
			$count = Sales::units( $id );
			if ( Rules::visible( $count, Settings::threshold( 'min_sales' ) ) ) {
				$list[] = array( 'sales', $this->text( 'sales', $count ) );
			}
		}

		if ( Settings::on( 'carts' ) ) {
			$count = isset( $counts[ 'cart-' . $id ] ) ? $counts[ 'cart-' . $id ] : 0;
			if ( Rules::visible( $count, Settings::threshold( 'min_carts' ) ) ) {
				$list[] = array( 'carts', $this->text( 'carts', $count ) );
			}
		}

		if ( Settings::on( 'stock' ) ) {
			$product = wc_get_product( $id );
			if ( $product && $product->managing_stock() && ! $product->backorders_allowed() ) {
				$left = (int) $product->get_stock_quantity();
				if ( $left > 0 && $left <= (int) wc_get_low_stock_amount( $product ) ) {
					$list[] = array( 'stock', $this->text( 'stock', $left ) );
				}
			}
		}

		return $list;
	}

	/**
	 * The sentence for a figure, with the plural forms of the language.
	 *
	 * @param string $type  Figure.
	 * @param int    $count Real number.
	 * @return string
	 */
	private function text( $type, $count ) {
		$window = Settings::view_window();
		$days   = Settings::sales_days();

		if ( 'views' === $type ) {
			if ( 15 === $window ) {
				/* translators: %s: number of visitors. */
				$text = _n( '%s visitor viewed this in the last 15 minutes', '%s visitors viewed this in the last 15 minutes', $count, 'meg-visitor-counter' );
			} elseif ( 60 === $window ) {
				/* translators: %s: number of visitors. */
				$text = _n( '%s visitor viewed this in the last 60 minutes', '%s visitors viewed this in the last 60 minutes', $count, 'meg-visitor-counter' );
			} else {
				/* translators: %s: number of visitors. */
				$text = _n( '%s visitor viewed this in the last 30 minutes', '%s visitors viewed this in the last 30 minutes', $count, 'meg-visitor-counter' );
			}
		} elseif ( 'store' === $type ) {
			if ( 15 === $window ) {
				/* translators: %s: number of visitors. */
				$text = _n( '%s visitor in the store in the last 15 minutes', '%s visitors in the store in the last 15 minutes', $count, 'meg-visitor-counter' );
			} elseif ( 60 === $window ) {
				/* translators: %s: number of visitors. */
				$text = _n( '%s visitor in the store in the last 60 minutes', '%s visitors in the store in the last 60 minutes', $count, 'meg-visitor-counter' );
			} else {
				/* translators: %s: number of visitors. */
				$text = _n( '%s visitor in the store in the last 30 minutes', '%s visitors in the store in the last 30 minutes', $count, 'meg-visitor-counter' );
			}
		} elseif ( 'total' === $type ) {
			/* translators: %s: number of visits. */
			$text = _n( '%s visit to this store', '%s visits to this store', $count, 'meg-visitor-counter' );
		} elseif ( 'sales' === $type ) {
			if ( 7 === $days ) {
				/* translators: %s: number of units. */
				$text = _n( '%s sold in the last 7 days', '%s sold in the last 7 days', $count, 'meg-visitor-counter' );
			} elseif ( 30 === $days ) {
				/* translators: %s: number of units. */
				$text = _n( '%s sold in the last 30 days', '%s sold in the last 30 days', $count, 'meg-visitor-counter' );
			} else {
				/* translators: %s: number of units. */
				$text = _n( '%s sold in the last 24 hours', '%s sold in the last 24 hours', $count, 'meg-visitor-counter' );
			}
		} elseif ( 'carts' === $type ) {
			/* translators: %s: number of shopping carts. */
			$text = _n( 'Currently in %s shopping cart', 'Currently in %s shopping carts', $count, 'meg-visitor-counter' );
		} else {
			/* translators: %s: units in stock. */
			$text = _n( 'Only %s left in stock', 'Only %s left in stock', $count, 'meg-visitor-counter' );
		}

		return sprintf( $text, number_format_i18n( $count ) );
	}
}
