<?php
/**
 * CSV writer.
 *
 * @package Shipeach
 */

namespace Shipeach\Csv;

use Shipeach\Product\RulesMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Collects every rule of products and variations with per-product shipping on and writes them as CSV
 * to uploads/shipeach/ through WP_Filesystem.
 */
final class Writer {

	const FOLDER = 'shipeach';

	/**
	 * Rows for every product and variation with per-product shipping on (variation rows only for
	 * variations that override), ordered by id and table order.
	 *
	 * @param int[]|null $ids Limit to these product or variation ids.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( ?array $ids = null ): array {
		if ( null === $ids ) {
			$ids = get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- WP-CLI export, on demand.
					'meta_query'     => array(
						array(
							'key'   => RulesMeta::META_ENABLED,
							'value' => 'yes',
						),
					),
				)
			);
		}
		$rows = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			foreach ( RulesMeta::get_rules( $product ) as $rule ) {
				$rows[] = array(
					'product_id' => $id,
					'country'    => $rule['country'],
					'state'      => $rule['state'],
					'postcode'   => $rule['postcode'],
					'line_cost'  => $rule['line'],
					'item_cost'  => $rule['item'],
				);
			}
		}
		return $rows;
	}

	/**
	 * CSV text with a header line.
	 *
	 * @param array $rows Rows keyed by the column names.
	 */
	public static function to_csv( array $rows ): string {
		$out = implode( ',', Reader::COLUMNS ) . "\n";
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( Reader::COLUMNS as $column ) {
				$cells[] = self::cell( (string) ( $row[ $column ] ?? '' ) );
			}
			$out .= implode( ',', $cells ) . "\n";
		}
		return $out;
	}

	/**
	 * Quote a cell when needed.
	 *
	 * @param string $value Value.
	 */
	private static function cell( string $value ): string {
		if ( preg_match( '/[",\r\n]/', $value ) ) {
			return '"' . str_replace( '"', '""', $value ) . '"';
		}
		return $value;
	}

	/**
	 * Write CSV text to uploads/shipeach/.
	 *
	 * @param string $csv CSV text.
	 * @param string $filename File name (any directory part is dropped); default rules-<date>.csv.
	 * @return string|\WP_Error Full path of the written file.
	 */
	public static function write( string $csv, string $filename = '' ) {
		global $wp_filesystem;
		$filename = '' === $filename ? 'rules-' . wp_date( 'Y-m-d' ) . '.csv' : sanitize_file_name( wp_basename( $filename ) );
		if ( '' === $filename || '.csv' === strtolower( $filename ) ) {
			return new \WP_Error( 'shipeach_filename', __( 'Invalid file name.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		if ( '.csv' !== strtolower( substr( $filename, -4 ) ) ) {
			$filename .= '.csv';
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return new \WP_Error( 'shipeach_uploads', __( 'The uploads directory is not available.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return new \WP_Error( 'shipeach_filesystem', __( 'Could not access the filesystem.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . self::FOLDER;
		if ( ! $wp_filesystem->is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'shipeach_mkdir', __( 'Could not create the export folder.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		if ( ! $wp_filesystem->exists( $dir . '/index.php' ) ) {
			$wp_filesystem->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
		$file = $dir . '/' . $filename;
		if ( ! $wp_filesystem->put_contents( $file, $csv, FS_CHMOD_FILE ) ) {
			return new \WP_Error( 'shipeach_write', __( 'Could not write the export file.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		return $file;
	}
}
