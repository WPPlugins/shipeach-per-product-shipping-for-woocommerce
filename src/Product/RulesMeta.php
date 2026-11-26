<?php
/**
 * Product rules stored in product meta.
 *
 * @package Shipeach
 */

namespace Shipeach\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, writes and validates the JSON rules table kept in `_shipeach_rules`, plus the
 * `_shipeach_enabled` flag. On a variation the flag means "override the parent's rules".
 *
 * A rule is an array with the keys country, state, postcode (strings, '' = any) and line, item
 * (non-negative decimal strings).
 */
final class RulesMeta {

	const META_ENABLED = '_shipeach_enabled';
	const META_RULES   = '_shipeach_rules';
	const MAX_ROWS     = 200;

	/**
	 * Whether the product (or variation) has its own per-product shipping switched on.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	public static function is_enabled( \WC_Product $product ): bool {
		return 'yes' === $product->get_meta( self::META_ENABLED, true, 'edit' );
	}

	/**
	 * The product's own rules, in table order.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array<int, array<string, string>>
	 */
	public static function get_rules( \WC_Product $product ): array {
		$raw = $product->get_meta( self::META_RULES, true, 'edit' );
		return self::decode( is_string( $raw ) ? $raw : '' );
	}

	/**
	 * The rules that apply to a cart item: a variation's own rules when it overrides, else the
	 * parent's rules when the parent is enabled, else null (no per-product shipping).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array<int, array<string, string>>|null
	 */
	public static function for_product( \WC_Product $product ): ?array {
		if ( self::is_enabled( $product ) ) {
			return self::get_rules( $product );
		}
		if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent instanceof \WC_Product && self::is_enabled( $parent ) ) {
				return self::get_rules( $parent );
			}
		}
		return null;
	}

	/**
	 * Set the flag and rules on the object without saving it (used inside WooCommerce's own save flow).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param bool        $enabled Enabled (variation: override).
	 * @param array       $rules Validated rules.
	 */
	public static function apply( \WC_Product $product, bool $enabled, array $rules ): void {
		$product->update_meta_data( self::META_ENABLED, $enabled ? 'yes' : 'no' );
		$product->update_meta_data( self::META_RULES, self::encode( $rules ) );
	}

	/**
	 * Set the flag and rules and save the product.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param bool        $enabled Enabled (variation: override).
	 * @param array       $rules Validated rules.
	 */
	public static function save( \WC_Product $product, bool $enabled, array $rules ): void {
		self::apply( $product, $enabled, $rules );
		$product->save();
	}

	/**
	 * Decode stored JSON.
	 *
	 * @param string $json JSON.
	 * @return array<int, array<string, string>>
	 */
	public static function decode( string $json ): array {
		if ( '' === $json ) {
			return array();
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$rules = array();
		foreach ( $data as $row ) {
			if ( is_array( $row ) ) {
				$rules[] = array(
					'country'  => self::scalar( $row['country'] ?? '' ),
					'state'    => self::scalar( $row['state'] ?? '' ),
					'postcode' => self::scalar( $row['postcode'] ?? '' ),
					'line'     => is_numeric( $row['line'] ?? null ) ? (string) $row['line'] : '0',
					'item'     => is_numeric( $row['item'] ?? null ) ? (string) $row['item'] : '0',
				);
			}
		}
		return $rules;
	}

	/**
	 * Encode rules for storage.
	 *
	 * @param array $rules Rules.
	 */
	public static function encode( array $rules ): string {
		return (string) wp_json_encode( array_values( $rules ) );
	}

	/**
	 * Validate raw rows (from the product form, quick edit, CSV or WP-CLI). Blank rows are skipped,
	 * invalid rows are dropped with an error, and at most MAX_ROWS rules are kept.
	 *
	 * @param array $rows Raw rows with the keys country, state, postcode, line, item.
	 * @return array{rules: array<int, array<string, string>>, errors: string[]}
	 */
	public static function validate( array $rows ): array {
		$rules  = array();
		$errors = array();
		$number = 0;
		foreach ( $rows as $row ) {
			++$number;
			if ( ! is_array( $row ) ) {
				continue;
			}
			$error = '';
			$rule  = self::sanitize_rule( $row, $error );
			if ( '' !== $error ) {
				/* translators: 1: rule number in the table, 2: what is wrong with it. */
				$errors[] = sprintf( __( 'Rule %1$d was not saved: %2$s', 'shipeach-per-product-shipping-for-woocommerce' ), $number, $error );
				continue;
			}
			if ( null === $rule ) {
				continue;
			}
			if ( count( $rules ) >= self::MAX_ROWS ) {
				/* translators: %d: maximum number of rules per product. */
				$errors[] = sprintf( __( 'A product can have at most %d rules; the rest were not saved.', 'shipeach-per-product-shipping-for-woocommerce' ), self::MAX_ROWS );
				break;
			}
			$rules[] = $rule;
		}
		return array(
			'rules'  => $rules,
			'errors' => $errors,
		);
	}

	/**
	 * Sanitize and validate one raw row.
	 *
	 * @param array  $row Raw row.
	 * @param string $error Set to a message when the row is invalid.
	 * @return array<string, string>|null Null for a blank row or an invalid one (then $error is set).
	 */
	public static function sanitize_rule( array $row, string &$error = '' ): ?array {
		$error     = '';
		$country   = self::any( wc_strtoupper( self::scalar( $row['country'] ?? '' ) ) );
		$state_raw = self::any( self::scalar( $row['state'] ?? '' ) );
		$postcode  = self::any( (string) preg_replace( '/\s+/', ' ', wc_strtoupper( self::scalar( $row['postcode'] ?? '' ) ) ) );
		$line_raw  = self::scalar( $row['line'] ?? '' );
		$item_raw  = self::scalar( $row['item'] ?? '' );

		if ( '' === $country && '' === $state_raw && '' === $postcode && '' === $line_raw && '' === $item_raw ) {
			return null;
		}

		if ( '' !== $country && ! array_key_exists( $country, WC()->countries->get_countries() ) ) {
			/* translators: %s: country code. */
			$error = sprintf( __( '"%s" is not a country code WooCommerce knows.', 'shipeach-per-product-shipping-for-woocommerce' ), $country );
			return null;
		}

		$state = '';
		if ( '' !== $state_raw ) {
			if ( '' === $country ) {
				$error = __( 'a state needs a country.', 'shipeach-per-product-shipping-for-woocommerce' );
				return null;
			}
			$state = self::resolve_state( $country, $state_raw );
			if ( '' === $state ) {
				/* translators: 1: state code or name, 2: country code. */
				$error = sprintf( __( '"%1$s" is not a state of %2$s.', 'shipeach-per-product-shipping-for-woocommerce' ), $state_raw, $country );
				return null;
			}
		}

		if ( '' !== $postcode && ! preg_match( '/^[A-Z0-9 .*\-]{1,40}$/', $postcode ) ) {
			/* translators: %s: postcode. */
			$error = sprintf( __( '"%s" is not a valid postcode, wildcard or range.', 'shipeach-per-product-shipping-for-woocommerce' ), $postcode );
			return null;
		}

		$line = self::cost( $line_raw );
		$item = self::cost( $item_raw );
		if ( null === $line || null === $item ) {
			$error = __( 'costs must be numbers of 0 or more.', 'shipeach-per-product-shipping-for-woocommerce' );
			return null;
		}

		return array(
			'country'  => $country,
			'state'    => $state,
			'postcode' => $postcode,
			'line'     => $line,
			'item'     => $item,
		);
	}

	/**
	 * The rule key that identifies a destination (country, state, postcode).
	 *
	 * @param array $rule Rule.
	 */
	public static function location_key( array $rule ): string {
		return ( $rule['country'] ?? '' ) . '|' . ( $rule['state'] ?? '' ) . '|' . ( $rule['postcode'] ?? '' );
	}

	/**
	 * Insert or update the rule for a destination: the first rule with the same country, state and
	 * postcode gets the new costs, otherwise the rule is appended.
	 *
	 * @param array $rules Rules.
	 * @param array $rule Validated rule.
	 * @return array<int, array<string, string>>
	 */
	public static function upsert( array $rules, array $rule ): array {
		$key = self::location_key( $rule );
		foreach ( $rules as $i => $existing ) {
			if ( self::location_key( $existing ) === $key ) {
				$rules[ $i ] = $rule;
				return array_values( $rules );
			}
		}
		$rules[] = $rule;
		return array_values( $rules );
	}

	/**
	 * Find the WooCommerce state key for a code or a state name.
	 *
	 * @param string $country Country code.
	 * @param string $raw State code or name as entered.
	 * @return string State key, or '' when the country has a state list and the value is not on it.
	 */
	private static function resolve_state( string $country, string $raw ): string {
		$upper  = wc_strtoupper( $raw );
		$states = WC()->countries->get_states( $country );
		if ( is_array( $states ) && $states ) {
			foreach ( $states as $code => $name ) {
				if ( wc_strtoupper( (string) $code ) === $upper || wc_strtolower( html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) ) === wc_strtolower( $raw ) ) {
					return (string) $code;
				}
			}
			return '';
		}
		// No state list for this country: keep a sanitized code as entered.
		return preg_match( '/^[\p{L}\p{N} .\-]{1,50}$/u', $upper ) ? $upper : '';
	}

	/**
	 * Parse a cost. Blank means 0; the store's decimal separator is accepted.
	 *
	 * @param string $raw Raw value.
	 * @return string|null Decimal string, or null when it is not a non-negative number.
	 */
	private static function cost( string $raw ): ?string {
		if ( '' === $raw ) {
			return '0';
		}
		$separator = wc_get_price_decimal_separator();
		$candidate = ( '.' !== $separator && '' !== $separator ) ? str_replace( $separator, '.', $raw ) : $raw;
		if ( ! preg_match( '/^(\d+(\.\d*)?|\.\d+)$/', $candidate ) ) {
			return null;
		}
		return (string) wc_format_decimal( $candidate );
	}

	/**
	 * Treat '*' as "any".
	 *
	 * @param string $value Value.
	 */
	private static function any( string $value ): string {
		return '*' === $value ? '' : $value;
	}

	/**
	 * A trimmed, sanitized string for scalar input, '' otherwise.
	 *
	 * @param mixed $value Value.
	 */
	private static function scalar( $value ): string {
		return is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
	}
}
