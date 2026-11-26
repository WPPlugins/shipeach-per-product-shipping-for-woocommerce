<?php
/**
 * WP-CLI: wp shipeach rules.
 *
 * @package Shipeach
 */

namespace Shipeach\Cli;

use Shipeach\Csv\Importer;
use Shipeach\Csv\Reader;
use Shipeach\Csv\Writer;
use Shipeach\Product\RulesMeta;

defined( 'ABSPATH' ) || exit;

/**
 * List, set, import and export per-product shipping rules.
 */
final class Rules {

	/**
	 * Lists rules of every product and variation with per-product shipping on, or of one product.
	 *
	 * ## OPTIONS
	 *
	 * [--product=<id>]
	 * : Only this product or variation. For a variable product its overriding variations are listed too.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp shipeach rules list --product=123
	 *
	 * @subcommand list
	 *
	 * @param array $args Positional.
	 * @param array $assoc_args Named.
	 */
	public function list_( $args, $assoc_args ): void {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( isset( $assoc_args['product'] ) ) {
			$product = $this->product( (string) $assoc_args['product'] );
			$ids     = array( $product->get_id() );
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child instanceof \WC_Product && RulesMeta::is_enabled( $child ) ) {
						$ids[] = (int) $child_id;
					}
				}
			}
			if ( ! RulesMeta::is_enabled( $product ) ) {
				/* translators: %d: product id. */
				\WP_CLI::warning( sprintf( __( 'Per-product shipping is off for product %d; its rules are not used.', 'shipeach-per-product-shipping-for-woocommerce' ), $product->get_id() ) );
			}
			$rows = Writer::rows( $ids );
		} else {
			$rows = Writer::rows();
		}
		\WP_CLI\Utils\format_items( $format, $rows, Reader::COLUMNS );
	}

	/**
	 * Adds a rule to a product or variation, or updates the rule for the same country, state and
	 * postcode, and turns per-product shipping on (on a variation: "Override shipping rules").
	 *
	 * ## OPTIONS
	 *
	 * <product>
	 * : Product or variation ID.
	 *
	 * [--country=<code>]
	 * : Country code; blank or * for any country.
	 *
	 * [--state=<code>]
	 * : State code or name; needs a country.
	 *
	 * [--postcode=<postcode>]
	 * : Exact postcode, wildcard (PE*) or range (1000-1999).
	 *
	 * [--line=<cost>]
	 * : Cost charged once per cart line. Default 0.
	 *
	 * [--item=<cost>]
	 * : Cost charged per item. Default 0.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shipeach rules set 123 --country=US --state=CA --line=5 --item=2
	 *
	 * @param array $args Positional.
	 * @param array $assoc_args Named.
	 */
	public function set( $args, $assoc_args ): void {
		$product = $this->product( (string) ( $args[0] ?? '' ) );
		$error   = '';
		$rule    = RulesMeta::sanitize_rule(
			array(
				'country'  => (string) ( $assoc_args['country'] ?? '' ),
				'state'    => (string) ( $assoc_args['state'] ?? '' ),
				'postcode' => (string) ( $assoc_args['postcode'] ?? '' ),
				'line'     => '' === (string) ( $assoc_args['line'] ?? '' ) ? '0' : (string) $assoc_args['line'],
				'item'     => '' === (string) ( $assoc_args['item'] ?? '' ) ? '0' : (string) $assoc_args['item'],
			),
			$error
		);
		if ( null === $rule ) {
			\WP_CLI::error( $error );
			return;
		}
		$rules = RulesMeta::upsert( RulesMeta::get_rules( $product ), $rule );
		if ( count( $rules ) > RulesMeta::MAX_ROWS ) {
			/* translators: %d: maximum number of rules. */
			\WP_CLI::error( sprintf( __( 'A product can have at most %d rules.', 'shipeach-per-product-shipping-for-woocommerce' ), RulesMeta::MAX_ROWS ) );
			return;
		}
		RulesMeta::save( $product, true, $rules );
		/* translators: 1: product id, 2: number of rules. */
		\WP_CLI::success( sprintf( __( 'Product %1$d now has %2$d rule(s).', 'shipeach-per-product-shipping-for-woocommerce' ), $product->get_id(), count( $rules ) ) );
	}

	/**
	 * Imports rules from a CSV file: product_id,country,state,postcode,line_cost,item_cost.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : CSV file on the server.
	 *
	 * [--mode=<mode>]
	 * : replace: each product's rules become the rows given for it. append: rows are added after its rules.
	 * ---
	 * default: replace
	 * options:
	 *   - replace
	 *   - append
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp shipeach rules import rules.csv --mode=append
	 *
	 * @param array $args Positional.
	 * @param array $assoc_args Named.
	 */
	public function import( $args, $assoc_args ): void {
		$mode = (string) ( $assoc_args['mode'] ?? 'replace' );
		if ( ! in_array( $mode, array( 'replace', 'append' ), true ) ) {
			\WP_CLI::error( __( 'Mode must be replace or append.', 'shipeach-per-product-shipping-for-woocommerce' ) );
			return;
		}
		$contents = Reader::read_file( (string) ( $args[0] ?? '' ) );
		if ( is_wp_error( $contents ) ) {
			\WP_CLI::error( $contents->get_error_message() );
			return;
		}
		$parsed = Reader::parse( $contents );
		$result = Importer::import( $parsed['rows'], $mode );
		foreach ( array_merge( $parsed['errors'], $result['errors'] ) as $message ) {
			\WP_CLI::warning( $message );
		}
		/* translators: 1: number of rules, 2: number of products. */
		\WP_CLI::success( sprintf( __( 'Imported %1$d rule(s) for %2$d product(s).', 'shipeach-per-product-shipping-for-woocommerce' ), $result['rules'], $result['products'] ) );
	}

	/**
	 * Exports every rule to a CSV file in the shipeach folder of the uploads directory.
	 *
	 * ## OPTIONS
	 *
	 * [--out=<file>]
	 * : File name inside uploads/shipeach/ (any directory part is ignored). Default rules-<date>.csv.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shipeach rules export --out=backup.csv
	 *
	 * @param array $args Positional.
	 * @param array $assoc_args Named.
	 */
	public function export( $args, $assoc_args ): void {
		$rows = Writer::rows();
		$file = Writer::write( Writer::to_csv( $rows ), (string) ( $assoc_args['out'] ?? '' ) );
		if ( is_wp_error( $file ) ) {
			\WP_CLI::error( $file->get_error_message() );
			return;
		}
		/* translators: 1: number of rules, 2: file path. */
		\WP_CLI::success( sprintf( __( 'Exported %1$d rule(s) to %2$s', 'shipeach-per-product-shipping-for-woocommerce' ), count( $rows ), $file ) );
	}

	/**
	 * Load a product or stop.
	 *
	 * @param string $id Id.
	 */
	private function product( string $id ): \WC_Product {
		$product = ctype_digit( $id ) ? wc_get_product( (int) $id ) : null;
		if ( ! $product instanceof \WC_Product ) {
			/* translators: %s: product id. */
			\WP_CLI::error( sprintf( __( 'Product %s not found.', 'shipeach-per-product-shipping-for-woocommerce' ), $id ) );
			exit; // Unreachable: WP_CLI::error() halts.
		}
		return $product;
	}
}
