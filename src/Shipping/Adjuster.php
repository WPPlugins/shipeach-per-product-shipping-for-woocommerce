<?php
/**
 * Adjust-other-methods mode and Free Shipping / Local Pickup hiding.
 *
 * @package Shipeach
 */

namespace Shipeach\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on woocommerce_package_rates: hides Free Shipping and Local Pickup when a "Per Product
 * Shipping" rate asks for it, and (when the global setting is on) adds the package's per-product
 * cost to every other rate except Free Shipping and, by default, Local Pickup.
 */
final class Adjuster {

	const OPTION_ENABLED     = 'shipeach_adjust_enabled';
	const OPTION_SKIP_PICKUP = 'shipeach_adjust_skip_pickup';
	const OPTION_MIN         = 'shipeach_adjust_min_cost';
	const OPTION_MAX         = 'shipeach_adjust_max_cost';
	const PICKUP_METHODS     = array( 'local_pickup', 'pickup_location' );

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_filter( 'woocommerce_package_rates', array( $this, 'filter_rates' ), 10, 2 );
	}

	/**
	 * Whether the adjust-other-methods mode is on.
	 */
	public static function enabled(): bool {
		return 'yes' === get_option( self::OPTION_ENABLED, 'no' );
	}

	/**
	 * Whether Local Pickup rates are left unchanged by the adjust mode (default yes).
	 */
	public static function skip_pickup(): bool {
		return 'no' !== get_option( self::OPTION_SKIP_PICKUP, 'yes' );
	}

	/**
	 * Filter callback.
	 *
	 * @param mixed $rates Rates keyed by rate id.
	 * @param mixed $package Package.
	 * @return mixed
	 */
	public function filter_rates( $rates, $package ) {
		if ( ! is_array( $rates ) || ! $rates ) {
			return $rates;
		}
		$rates = $this->hide( $rates );
		if ( self::enabled() ) {
			$rates = $this->adjust( $rates, is_array( $package ) ? $package : array() );
		}
		return $rates;
	}

	/**
	 * Remove Free Shipping / Local Pickup rates when a Per Product Shipping rate in the package has
	 * the matching instance setting on.
	 *
	 * @param array $rates Rates.
	 * @return array
	 */
	public function hide( array $rates ): array {
		$hide_free   = false;
		$hide_pickup = false;
		foreach ( $rates as $rate ) {
			if ( $rate instanceof \WC_Shipping_Rate && Method::ID === $rate->get_method_id() ) {
				$method      = new Method( $rate->get_instance_id() );
				$hide_free   = $hide_free || $method->is_on( 'hide_free_shipping' );
				$hide_pickup = $hide_pickup || $method->is_on( 'hide_local_pickup' );
			}
		}
		if ( ! $hide_free && ! $hide_pickup ) {
			return $rates;
		}
		foreach ( $rates as $key => $rate ) {
			if ( ! $rate instanceof \WC_Shipping_Rate ) {
				continue;
			}
			$method_id = $rate->get_method_id();
			if ( ( $hide_free && 'free_shipping' === $method_id ) || ( $hide_pickup && in_array( $method_id, self::PICKUP_METHODS, true ) ) ) {
				unset( $rates[ $key ] );
			}
		}
		return $rates;
	}

	/**
	 * Add the package's per-product cost to every adjustable rate.
	 *
	 * @param array $rates Rates.
	 * @param array $package Package.
	 * @return array
	 */
	public function adjust( array $rates, array $package ): array {
		$result = null;
		foreach ( $rates as $rate ) {
			if ( ! $rate instanceof \WC_Shipping_Rate || ! $this->adjustable( $rate ) ) {
				continue;
			}
			if ( null === $result ) {
				$result = Calculator::calculate(
					$package,
					array(
						'mode' => 'adjust',
						'min'  => (string) get_option( self::OPTION_MIN, '' ),
						'max'  => (string) get_option( self::OPTION_MAX, '' ),
					)
				);
				// Nothing to add and nothing to say (a limit that made the extra 0 is still noted).
				if ( ! $result['breakdown'] || ( $result['cost'] <= 0 && '' === $result['limit'] ) ) {
					return $rates;
				}
			}
			$extra = (float) $result['cost'];
			$taxes = (array) $rate->get_taxes();
			if ( $this->taxable( $rate ) ) {
				foreach ( \WC_Tax::calc_shipping_tax( $extra, \WC_Tax::get_shipping_tax_rates() ) as $tax_rate_id => $amount ) {
					$taxes[ $tax_rate_id ] = (float) ( $taxes[ $tax_rate_id ] ?? 0 ) + (float) $amount;
				}
			}
			$rate->set_cost( (string) wc_format_decimal( (float) $rate->get_cost() + $extra, wc_get_rounding_precision() ) );
			$rate->set_taxes( $taxes );
			foreach ( Breakdown::rate_meta( $result ) as $meta_key => $meta_value ) {
				// @phpstan-ignore argument.type (WC_Shipping_Rate stores arrays too; they reach the order item as an array.)
				$rate->add_meta_data( $meta_key, $meta_value );
			}
		}
		return $rates;
	}

	/**
	 * Whether the adjust mode changes this rate.
	 *
	 * @param \WC_Shipping_Rate $rate Rate.
	 */
	public function adjustable( \WC_Shipping_Rate $rate ): bool {
		$method_id = $rate->get_method_id();
		if ( Method::ID === $method_id || 'free_shipping' === $method_id ) {
			return false;
		}
		return ! ( self::skip_pickup() && in_array( $method_id, self::PICKUP_METHODS, true ) );
	}

	/**
	 * Whether tax is charged on the rate, mirroring WC_Shipping_Method::is_taxable().
	 *
	 * @param \WC_Shipping_Rate $rate Rate.
	 */
	private function taxable( \WC_Shipping_Rate $rate ): bool {
		if ( ! wc_tax_enabled() || ( WC()->customer && WC()->customer->get_is_vat_exempt() ) ) {
			return false;
		}
		if ( is_callable( array( $rate, 'get_tax_status' ) ) ) {
			return 'taxable' === $rate->get_tax_status();
		}
		return array_sum( (array) $rate->get_taxes() ) > 0;
	}
}
