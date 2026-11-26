<?php
/**
 * CSV reader.
 *
 * @package Shipeach
 */

namespace Shipeach\Csv;

defined( 'ABSPATH' ) || exit;

/**
 * Parses product_id,country,state,postcode,line_cost,item_cost by position. This is also the column
 * order the WooCommerce.com Per Product Shipping extension documents for its CSV files ("Product ID,
 * Country Code, State Code, Postcode, Line cost, Item cost"). The first non-blank line is skipped as
 * a header when its first cell is not a number, whatever the column names are.
 */
final class Reader {

	const COLUMNS = array( 'product_id', 'country', 'state', 'postcode', 'line_cost', 'item_cost' );

	/**
	 * Parse CSV text.
	 *
	 * @param string $csv CSV text.
	 * @return array{rows: array<int, array<string, mixed>>, errors: string[]} Rows carry line (1-based), product_id and the five rule columns.
	 */
	public static function parse( string $csv ): array {
		$csv    = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
		$lines  = (array) preg_split( '/\r\n|\r|\n/', $csv );
		$rows   = array();
		$errors = array();
		$header = true;
		foreach ( $lines as $i => $text ) {
			$number = (int) $i + 1;
			if ( '' === trim( (string) $text ) ) {
				continue;
			}
			$cells = array_map( 'trim', str_getcsv( (string) $text, ',', '"', '' ) );
			$first = (string) $cells[0];
			if ( $header ) {
				$header = false;
				if ( ! is_numeric( $first ) ) {
					continue; // Header line.
				}
			}
			if ( ! ctype_digit( $first ) || (int) $first <= 0 ) {
				/* translators: %d: line number in the CSV file. */
				$errors[] = sprintf( __( 'Line %d: the first column must be a product or variation ID.', 'shipeach-per-product-shipping-for-woocommerce' ), $number );
				continue;
			}
			$cells  = array_pad( $cells, count( self::COLUMNS ), '' );
			$rows[] = array(
				'line'       => $number,
				'product_id' => (int) $first,
				'country'    => (string) $cells[1],
				'state'      => (string) $cells[2],
				'postcode'   => (string) $cells[3],
				'line_cost'  => (string) $cells[4],
				'item_cost'  => (string) $cells[5],
			);
		}
		return array(
			'rows'   => $rows,
			'errors' => $errors,
		);
	}

	/**
	 * Read a file through WP_Filesystem.
	 *
	 * @param string $file Absolute or relative file name.
	 * @return string|\WP_Error
	 */
	public static function read_file( string $file ) {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return new \WP_Error( 'shipeach_filesystem', __( 'Could not access the filesystem.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		if ( '' === $file || ! $wp_filesystem->is_file( $file ) || ! $wp_filesystem->is_readable( $file ) ) {
			/* translators: %s: file name. */
			return new \WP_Error( 'shipeach_no_file', sprintf( __( 'Cannot read %s.', 'shipeach-per-product-shipping-for-woocommerce' ), $file ) );
		}
		$contents = $wp_filesystem->get_contents( $file );
		return is_string( $contents ) ? $contents : new \WP_Error( 'shipeach_no_file', __( 'The file is empty or unreadable.', 'shipeach-per-product-shipping-for-woocommerce' ) );
	}
}
