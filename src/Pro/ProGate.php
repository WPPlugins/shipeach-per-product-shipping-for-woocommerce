<?php
/**
 * Pro add-on detection.
 *
 * @package Shipeach
 */

namespace Shipeach\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * The free plugin contains no Pro code; a separate add-on reports itself through this filter.
 */
final class ProGate {

	/**
	 * Whether a Pro add-on is active.
	 */
	public static function active(): bool {
		return (bool) apply_filters( 'shipeach_pro_active', false );
	}
}
