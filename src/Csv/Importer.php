<?php
/**
 * Apply parsed CSV rows to products.
 *
 * @package Shipeach
 */

namespace Shipeach\Csv;

use Shipeach\Product\RulesMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Validates rows like the product screen does and saves them per product. Every imported product
 * (or variation) gets per-product shipping turned on.
 */
final class Importer {

	/**
	 * Import rows.
	 *
	 * @param array  $rows Rows from Reader::parse().
	 * @param string $mode 'replace' (a product's rules become the rows given for it) or 'append'.
	 * @return array{products: int, rules: int, errors: string[]}
	 */
	public static function import( array $rows, string $mode = 'replace' ): array {
		$mode = 'append' === $mode ? 'append' : 'replace';

		/**
		 * Filters the parsed CSV rows before they are imported.
		 *
		 * @since 1.0.0
		 * @param array  $rows Rows: line, product_id, country, state, postcode, line_cost, item_cost.
		 * @param string $mode 'replace' or 'append'.
		 */
		$rows = (array) apply_filters( 'shipeach_import_rows', $rows, $mode );

		$errors     = array();
		$by_product = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && ! empty( $row['product_id'] ) ) {
				$by_product[ (int) $row['product_id'] ][] = $row;
			}
		}

		$products = 0;
		$imported = 0;
		foreach ( $by_product as $product_id => $product_rows ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof \WC_Product ) {
				/* translators: 1: line number, 2: product id. */
				$errors[] = sprintf( __( 'Line %1$d: product %2$d does not exist.', 'shipeach-per-product-shipping-for-woocommerce' ), (int) ( $product_rows[0]['line'] ?? 0 ), $product_id );
				continue;
			}
			$valid = array();
			foreach ( $product_rows as $row ) {
				$error = '';
				$rule  = RulesMeta::sanitize_rule(
					array(
						'country'  => $row['country'] ?? '',
						'state'    => $row['state'] ?? '',
						'postcode' => $row['postcode'] ?? '',
						// A CSV row always is a rule: blank costs are 0.
						'line'     => '' === (string) ( $row['line_cost'] ?? '' ) ? '0' : $row['line_cost'],
						'item'     => '' === (string) ( $row['item_cost'] ?? '' ) ? '0' : $row['item_cost'],
					),
					$error
				);
				if ( null === $rule ) {
					/* translators: 1: line number, 2: error. */
					$errors[] = sprintf( __( 'Line %1$d: %2$s', 'shipeach-per-product-shipping-for-woocommerce' ), (int) ( $row['line'] ?? 0 ), $error );
					continue;
				}
				$valid[] = $rule;
			}
			if ( ! $valid ) {
				continue; // Never wipe a product's rules because all of its rows were invalid.
			}
			$rules = 'append' === $mode ? array_merge( RulesMeta::get_rules( $product ), $valid ) : $valid;
			if ( count( $rules ) > RulesMeta::MAX_ROWS ) {
				/* translators: 1: product id, 2: maximum number of rules. */
				$errors[] = sprintf( __( 'Product %1$d: only the first %2$d rules were kept.', 'shipeach-per-product-shipping-for-woocommerce' ), $product_id, RulesMeta::MAX_ROWS );
				$rules    = array_slice( $rules, 0, RulesMeta::MAX_ROWS );
			}
			RulesMeta::save( $product, true, $rules );
			++$products;
			$imported += count( $valid );
		}

		$result = array(
			'products' => $products,
			'rules'    => $imported,
			'errors'   => $errors,
		);

		/**
		 * Fires after a CSV import.
		 *
		 * @since 1.0.0
		 * @param array  $result products (updated), rules (imported), errors.
		 * @param array  $rows   Rows that were imported (after shipeach_import_rows).
		 * @param string $mode   'replace' or 'append'.
		 */
		do_action( 'shipeach_after_import', $result, $rows, $mode );

		return $result;
	}
}
