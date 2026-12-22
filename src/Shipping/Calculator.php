<?php
/**
 * Package cost from per-product rules.
 *
 * @package Shipeach
 */

namespace Shipeach\Shipping;

use Shipeach\Product\RulesMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Sums line and item costs for every item in a shipping package. Shared by the zone method and the
 * adjust-other-methods mode so both charge exactly the same amount.
 */
final class Calculator {

	/**
	 * Calculate a package.
	 *
	 * @param array $package Shipping package (contents, destination).
	 * @param array $args mode ('method' or 'adjust'), instance_id, default_line, default_item,
	 *                    unmatched ('nothing' or 'block': what to do with items without per-product shipping),
	 *                    min and max (lowest and highest package cost as decimal strings; '' = no limit).
	 * @return array{cost: float, breakdown: array<int, float>, blocked: bool, limit: string} limit is
	 *         'min' or 'max' when that limit changed the cost, else ''.
	 */
	public static function calculate( array $package, array $args = array() ): array {
		$args        = wp_parse_args(
			$args,
			array(
				'mode'         => 'method',
				'instance_id'  => 0,
				'default_line' => '0',
				'default_item' => '0',
				'unmatched'    => 'nothing',
				'min'          => '',
				'max'          => '',
			)
		);
		$destination = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();
		$precision   = wc_get_rounding_precision();
		$breakdown   = array();
		$total       = 0.0;

		foreach ( (array) ( $package['contents'] ?? array() ) as $cart_item ) {
			$product  = is_array( $cart_item ) ? ( $cart_item['data'] ?? null ) : null;
			$quantity = is_array( $cart_item ) ? (float) ( $cart_item['quantity'] ?? 0 ) : 0.0;
			if ( ! $product instanceof \WC_Product || $quantity <= 0 ) {
				continue;
			}
			$context = array(
				'mode'        => $args['mode'],
				'instance_id' => (int) $args['instance_id'],
				'package'     => $package,
				'product'     => $product,
				'quantity'    => $quantity,
				'cart_item'   => $cart_item,
			);

			/**
			 * Filters the rules used for a product. Return null to treat the product as having no
			 * per-product shipping.
			 *
			 * @since 1.0.0
			 * @param array|null  $rules   Variation rules when it overrides, else the parent's, else null.
			 * @param \WC_Product $product Product or variation in the cart.
			 * @param array       $context Context: mode ('method' or 'adjust'), instance_id, package, product, quantity, cart_item.
			 */
			$rules = apply_filters( 'shipeach_rules_for_product', RulesMeta::for_product( $product ), $product, $context );
			if ( ! is_array( $rules ) ) {
				if ( 'block' === $args['unmatched'] ) {
					return array(
						'cost'      => 0.0,
						'breakdown' => array(),
						'blocked'   => true,
						'limit'     => '',
					);
				}
				continue;
			}

			$rule = Matcher::best( $rules, $destination, $context );
			if ( null === $rule ) {
				$rule = array(
					'country'  => '',
					'state'    => '',
					'postcode' => '',
					'line'     => (string) $args['default_line'],
					'item'     => (string) $args['default_item'],
					'default'  => '1',
				);
			}

			$cost = (float) $rule['line'] + (float) $rule['item'] * $quantity;

			/**
			 * Filters the cost of one cart line (line cost + item cost × quantity). Multi-currency
			 * plugins can convert it from the store's base currency here.
			 *
			 * @since 1.0.0
			 * @param float       $cost     Cost in the store's base currency.
			 * @param array       $rule     Matched rule; the method's defaults carry 'default' => '1'.
			 * @param float       $quantity Quantity.
			 * @param \WC_Product $product  Product or variation.
			 * @param array       $context  Context (see shipeach_rules_for_product).
			 */
			$cost = max( 0.0, (float) apply_filters( 'shipeach_rule_cost', $cost, $rule, $quantity, $product, $context ) );

			$id               = $product->get_id();
			$breakdown[ $id ] = round( ( $breakdown[ $id ] ?? 0.0 ) + $cost, $precision );
			$total           += $cost;
		}

		/**
		 * Filters the per-product shipping cost of a whole package (handling fees, conditions).
		 *
		 * @since 1.0.0
		 * @param float $total     Sum of the line costs.
		 * @param array $breakdown Product or variation id => cost.
		 * @param array $package   Shipping package.
		 * @param array $args      mode, instance_id, default_line, default_item, unmatched, min, max.
		 */
		$total = max( 0.0, round( (float) apply_filters( 'shipeach_package_cost', round( $total, $precision ), $breakdown, $package, $args ), $precision ) );
		$limit = '';

		// Limits only bound packages that have at least one product with per-product shipping.
		if ( $breakdown ) {
			/**
			 * Filters the lowest and highest per-product shipping cost of one package, in the store's
			 * base currency. Multi-currency plugins can convert them here. A value that is not a number
			 * of 0 or more (for example '') means no limit.
			 *
			 * @since 1.1.0
			 * @param array{min: string, max: string} $limits  Minimum and maximum ('' = none).
			 * @param array                           $package Shipping package.
			 * @param array                           $args    mode, instance_id, default_line, default_item, unmatched, min, max.
			 */
			list( $min, $max ) = self::limits(
				apply_filters(
					'shipeach_cost_limits',
					array(
						'min' => (string) $args['min'],
						'max' => (string) $args['max'],
					),
					$package,
					$args
				)
			);

			if ( null !== $min && null !== $max && $max < $min ) {
				// The maximum wins when it is below the minimum: the package is charged the maximum.
				$limit = abs( $total - $max ) > 0 ? 'max' : '';
				$total = $max;
			} elseif ( null !== $max && $total > $max ) {
				$total = $max;
				$limit = 'max';
			} elseif ( null !== $min && $total < $min ) {
				$total = $min;
				$limit = 'min';
			}
			$total = round( $total, $precision );
		}

		return array(
			'cost'      => $total,
			'breakdown' => $breakdown,
			'blocked'   => false,
			'limit'     => $limit,
		);
	}

	/**
	 * Minimum and maximum from the filtered limits; anything unusable means no limit.
	 *
	 * @param mixed $limits Value returned by the shipeach_cost_limits filter.
	 * @return array{0: float|null, 1: float|null}
	 */
	private static function limits( $limits ): array {
		if ( ! is_array( $limits ) ) {
			return array( null, null );
		}
		return array( self::limit_value( $limits['min'] ?? '' ), self::limit_value( $limits['max'] ?? '' ) );
	}

	/**
	 * A limit as a float, or null when it is not a number of 0 or more.
	 *
	 * @param mixed $value Raw limit.
	 */
	private static function limit_value( $value ): ?float {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( ! is_numeric( $value ) || (float) $value < 0 ) {
			return null;
		}
		return (float) $value;
	}

	/**
	 * Add a signature of every item's rules to each cart package. WooCommerce caches rates in the
	 * session under a hash of the package, so any change to a product's flag or rules (from the
	 * product screen, quick edit, the CSV importer, REST or WP-CLI) produces a new hash and fresh rates.
	 * The global minimum and maximum for added costs are part of the signature for the same reason.
	 *
	 * @param mixed $packages Packages.
	 * @return mixed
	 */
	public static function sign_packages( $packages ) {
		if ( ! is_array( $packages ) ) {
			return $packages;
		}
		foreach ( $packages as $key => $package ) {
			if ( ! is_array( $package ) ) {
				continue;
			}
			$parts = array( 'limits:' . (string) get_option( Adjuster::OPTION_MIN, '' ) . ':' . (string) get_option( Adjuster::OPTION_MAX, '' ) );
			foreach ( (array) ( $package['contents'] ?? array() ) as $cart_item ) {
				$product = is_array( $cart_item ) ? ( $cart_item['data'] ?? null ) : null;
				if ( ! $product instanceof \WC_Product ) {
					continue;
				}
				$parts[] = self::signature( $product );
				if ( $product->get_parent_id() ) {
					$parent  = wc_get_product( $product->get_parent_id() );
					$parts[] = $parent instanceof \WC_Product ? self::signature( $parent ) : '';
				}
			}
			$packages[ $key ]['shipeach_signature'] = md5( implode( '|', $parts ) );
		}
		return $packages;
	}

	/**
	 * Flag and rules of one product as a string.
	 *
	 * @param \WC_Product $product Product.
	 */
	private static function signature( \WC_Product $product ): string {
		$rules = $product->get_meta( RulesMeta::META_RULES, true, 'edit' );
		return $product->get_id() . ':' . (string) $product->get_meta( RulesMeta::META_ENABLED, true, 'edit' ) . ':' . ( is_string( $rules ) ? $rules : '' );
	}
}
