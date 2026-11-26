<?php
/**
 * Per-product breakdown stored on the order's shipping line.
 *
 * @package Shipeach
 */

namespace Shipeach\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * The rate meta `_shipeach_breakdown` (product or variation id => cost) travels to the order's
 * shipping item through WooCommerce's checkout. The underscore keeps it out of customer-facing
 * order views; the admin order screen shows it as one readable line.
 */
final class Breakdown {

	const META_KEY = '_shipeach_breakdown';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_key' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'render' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'strip_from_store_api' ), 10, 3 );
	}

	/**
	 * Keep the breakdown out of Store API responses. Recent WooCommerce versions already drop rate
	 * meta whose key starts with an underscore; older ones (9.9 for example) return it with the cart's
	 * shipping rates.
	 *
	 * @param mixed $response Response.
	 * @param mixed $handler Route handler.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function strip_from_store_api( $response, $handler, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request || 0 !== strpos( $request->get_route(), '/wc/store/' ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || empty( $data['shipping_rates'] ) || ! is_array( $data['shipping_rates'] ) ) {
			return $response;
		}
		$changed = false;
		foreach ( $data['shipping_rates'] as $p => $package ) {
			if ( ! is_array( $package ) || empty( $package['shipping_rates'] ) || ! is_array( $package['shipping_rates'] ) ) {
				continue;
			}
			foreach ( $package['shipping_rates'] as $r => $rate ) {
				if ( ! is_array( $rate ) || empty( $rate['meta_data'] ) || ! is_array( $rate['meta_data'] ) ) {
					continue;
				}
				$kept = array();
				foreach ( $rate['meta_data'] as $meta ) {
					$key = is_array( $meta ) ? ( $meta['key'] ?? '' ) : ( is_object( $meta ) ? ( $meta->key ?? '' ) : '' );
					if ( self::META_KEY !== $key ) {
						$kept[] = $meta;
					}
				}
				if ( count( $kept ) !== count( $rate['meta_data'] ) ) {
					$data['shipping_rates'][ $p ]['shipping_rates'][ $r ]['meta_data'] = $kept;
					$changed = true;
				}
			}
		}
		if ( $changed ) {
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Costs as decimal strings with the store's price decimals.
	 *
	 * @param array $breakdown Id => cost.
	 * @return array<int, string>
	 */
	public static function format( array $breakdown ): array {
		$out = array();
		foreach ( $breakdown as $id => $cost ) {
			$out[ (int) $id ] = (string) wc_format_decimal( (float) $cost, wc_get_price_decimals() );
		}
		return $out;
	}

	/**
	 * Keep the raw array out of the admin meta table (it is shown by render()).
	 *
	 * @param mixed $keys Hidden keys.
	 * @return mixed
	 */
	public function hide_key( $keys ) {
		if ( is_array( $keys ) ) {
			$keys[] = self::META_KEY;
		}
		return $keys;
	}

	/**
	 * Print "Per-product breakdown: Product A 9.00, Product B 4.00" under a shipping line.
	 *
	 * @param int   $item_id Item id.
	 * @param mixed $item Order item.
	 */
	public function render( $item_id, $item ): void {
		if ( ! $item instanceof \WC_Order_Item_Shipping ) {
			return;
		}
		$text = self::describe( $item->get_meta( self::META_KEY, true ) );
		if ( '' === $text ) {
			return;
		}
		printf(
			'<p class="shipeach-breakdown"><strong>%1$s</strong> %2$s</p>',
			esc_html__( 'Per-product breakdown:', 'shipeach-per-product-shipping-for-woocommerce' ),
			esc_html( $text )
		);
	}

	/**
	 * Readable breakdown.
	 *
	 * @param mixed $breakdown Stored meta value.
	 */
	public static function describe( $breakdown ): string {
		if ( ! is_array( $breakdown ) || ! $breakdown ) {
			return '';
		}
		$parts = array();
		foreach ( $breakdown as $id => $cost ) {
			$product = wc_get_product( (int) $id );
			$name    = $product instanceof \WC_Product ? wp_strip_all_tags( $product->get_name() ) : sprintf( '#%d', (int) $id );
			$parts[] = $name . ' ' . wc_format_localized_price( (string) wc_format_decimal( (float) $cost, wc_get_price_decimals() ) );
		}
		return implode( ', ', $parts );
	}
}
