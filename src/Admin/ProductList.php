<?php
/**
 * Products list filter: which products have per-product shipping.
 *
 * @package Shipeach
 */

namespace Shipeach\Admin;

use Shipeach\Product\RulesMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Per-product shipping" dropdown to the products list filters. A variable product counts as
 * "on" when the parent or any of its variations has per-product shipping turned on.
 */
final class ProductList {

	const QUERY_VAR = 'shipeach_filter';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'restrict_manage_posts', array( $this, 'render_filter' ), 20 );
		add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
	}

	/**
	 * Products list filtered to products with per-product shipping.
	 */
	public static function url(): string {
		return admin_url( 'edit.php?post_type=product&' . self::QUERY_VAR . '=on' );
	}

	/**
	 * Dropdown.
	 *
	 * @param string $post_type Post type.
	 */
	public function render_filter( $post_type ): void {
		if ( 'product' !== $post_type ) {
			return;
		}
		$current = self::current();
		echo '<label class="screen-reader-text" for="shipeach-filter">' . esc_html__( 'Filter by per-product shipping', 'shipeach-per-product-shipping-for-woocommerce' ) . '</label>';
		echo '<select name="' . esc_attr( self::QUERY_VAR ) . '" id="shipeach-filter">';
		foreach (
			array(
				''    => __( 'Per-product shipping: any', 'shipeach-per-product-shipping-for-woocommerce' ),
				'on'  => __( 'Per-product shipping: on', 'shipeach-per-product-shipping-for-woocommerce' ),
				'off' => __( 'Per-product shipping: off', 'shipeach-per-product-shipping-for-woocommerce' ),
			) as $value => $label
		) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Current filter value.
	 */
	private static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, like the core post filters.
		$value = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';
		return in_array( $value, array( 'on', 'off' ), true ) ? $value : '';
	}

	/**
	 * Restrict the products list query.
	 *
	 * @param mixed $query Query.
	 */
	public function filter_query( $query ): void {
		if ( ! $query instanceof \WP_Query || ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}
		$state = self::current();
		if ( '' === $state ) {
			return;
		}
		$ids = self::product_ids();
		if ( 'on' === $state ) {
			$query->set( 'post__in', $ids ? $ids : array( 0 ) );
		} elseif ( $ids ) {
			$query->set( 'post__not_in', $ids );
		}
	}

	/**
	 * Ids of products with per-product shipping on (variations map to their parent).
	 *
	 * @return int[]
	 */
	public static function product_ids(): array {
		$posts = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only, on demand.
				'meta_query'     => array(
					array(
						'key'   => RulesMeta::META_ENABLED,
						'value' => 'yes',
					),
				),
			)
		);
		$posts = array_map( 'intval', $posts );
		_prime_post_caches( $posts, false, false );
		$ids = array();
		foreach ( $posts as $id ) {
			$parent = wp_get_post_parent_id( $id );
			$ids[]  = $parent ? (int) $parent : $id;
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return $ids;
	}
}
