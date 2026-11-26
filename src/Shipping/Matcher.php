<?php
/**
 * Rule matching against a shipping destination.
 *
 * @package Shipeach
 */

namespace Shipeach\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the most specific matching rule: postcode (4) > state (3) > country (2) > any (1).
 * Among rules of the same specificity the first row in the table wins.
 */
final class Matcher {

	const ANY      = 1;
	const COUNTRY  = 2;
	const STATE    = 3;
	const POSTCODE = 4;

	/**
	 * Best matching rule for a destination.
	 *
	 * @param array $rules Rules in table order.
	 * @param array $destination Package destination (country, state, postcode).
	 * @param array $context Calculation context (product, quantity, package, mode, instance_id).
	 * @return array<string, string>|null
	 */
	public static function best( array $rules, array $destination, array $context = array() ): ?array {
		$best       = null;
		$best_score = 0;
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			/**
			 * Filters whether a rule applies to the destination. Use it for extra conditions such as
			 * quantity or weight tiers.
			 *
			 * @since 1.0.0
			 * @param bool  $matches     Whether country, state and postcode match.
			 * @param array $rule        Rule (country, state, postcode, line, item).
			 * @param array $destination Package destination.
			 * @param array $context     Context: product, quantity, cart_item, package, mode ('method' or 'adjust'), instance_id.
			 */
			$matches = (bool) apply_filters( 'shipeach_rule_matches', self::matches( $rule, $destination ), $rule, $destination, $context );
			if ( ! $matches ) {
				continue;
			}
			$score = self::specificity( $rule );
			if ( $score > $best_score ) {
				$best       = $rule;
				$best_score = $score;
			}
		}
		return $best;
	}

	/**
	 * Specificity of a rule.
	 *
	 * @param array $rule Rule.
	 */
	public static function specificity( array $rule ): int {
		if ( '' !== (string) ( $rule['postcode'] ?? '' ) ) {
			return self::POSTCODE;
		}
		if ( '' !== (string) ( $rule['state'] ?? '' ) ) {
			return self::STATE;
		}
		if ( '' !== (string) ( $rule['country'] ?? '' ) ) {
			return self::COUNTRY;
		}
		return self::ANY;
	}

	/**
	 * Whether every non-blank field of the rule matches the destination.
	 *
	 * @param array $rule Rule.
	 * @param array $destination Destination.
	 */
	public static function matches( array $rule, array $destination ): bool {
		$country  = wc_strtoupper( (string) ( $destination['country'] ?? '' ) );
		$state    = wc_strtoupper( (string) ( $destination['state'] ?? '' ) );
		$postcode = (string) ( $destination['postcode'] ?? '' );

		$rule_country  = (string) ( $rule['country'] ?? '' );
		$rule_state    = (string) ( $rule['state'] ?? '' );
		$rule_postcode = (string) ( $rule['postcode'] ?? '' );

		if ( '' !== $rule_country && wc_strtoupper( $rule_country ) !== $country ) {
			return false;
		}
		if ( '' !== $rule_state && wc_strtoupper( $rule_state ) !== $state ) {
			return false;
		}
		if ( '' !== $rule_postcode && ! self::postcode_matches( $rule_postcode, $postcode, $country ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Match a postcode against an exact value, a wildcard (PE*) or a range (1000-1999 or 1000...1999)
	 * with WooCommerce's own matcher, the one shipping zones use.
	 *
	 * @param string $pattern Rule postcode.
	 * @param string $postcode Destination postcode.
	 * @param string $country Destination country (used for country-specific postcode formats).
	 */
	public static function postcode_matches( string $pattern, string $postcode, string $country = '' ): bool {
		if ( '' === trim( $postcode ) ) {
			return false;
		}
		$objects = array();
		foreach ( self::postcode_candidates( $pattern ) as $i => $candidate ) {
			$objects[] = (object) array(
				'id'       => $i,
				'postcode' => $candidate,
			);
		}
		return array() !== wc_postcode_location_matcher( $postcode, $objects, 'id', 'postcode', $country );
	}

	/**
	 * Translate a rule postcode into the forms wc_postcode_location_matcher() understands.
	 *
	 * A hyphen between two numbers of the same length with the lower one first (1000-1999) is a
	 * range; the literal value is kept as well because some countries write postcodes with a hyphen.
	 *
	 * @param string $pattern Rule postcode.
	 * @return string[]
	 */
	public static function postcode_candidates( string $pattern ): array {
		$pattern = trim( wc_strtoupper( $pattern ) );
		if ( false !== strpos( $pattern, '...' ) ) {
			$parts = array_map( 'trim', explode( '...', $pattern, 2 ) );
			return array( wc_normalize_postcode( $parts[0] ) . '...' . wc_normalize_postcode( $parts[1] ?? '' ) );
		}
		if ( preg_match( '/^(\d+)\s*-\s*(\d+)$/', $pattern, $m ) && strlen( $m[1] ) === strlen( $m[2] ) && strcmp( $m[1], $m[2] ) <= 0 ) {
			return array( $m[1] . '...' . $m[2], wc_normalize_postcode( $pattern ) );
		}
		return array( wc_normalize_postcode( $pattern ) );
	}
}
