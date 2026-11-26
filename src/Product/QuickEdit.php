<?php
/**
 * Quick edit and bulk edit fields on the products list.
 *
 * @package Shipeach
 */

namespace Shipeach\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Turn per-product shipping on or off and set the "Any country" line and item cost for one or many
 * products. Every field defaults to "no change".
 */
final class QuickEdit {

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_product_quick_edit_end', array( $this, 'render' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( $this, 'render' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( $this, 'save' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( $this, 'save' ) );
	}

	/**
	 * Fields (same markup for quick and bulk edit).
	 */
	public function render(): void {
		?>
		<br class="clear" />
		<div class="shipeach-inline-edit">
			<label>
				<span class="title"><?php esc_html_e( 'Per-product shipping', 'shipeach-per-product-shipping-for-woocommerce' ); ?></span>
				<span class="input-text-wrap">
					<select name="shipeach_enabled_edit">
						<option value=""><?php esc_html_e( '— No change —', 'shipeach-per-product-shipping-for-woocommerce' ); ?></option>
						<option value="yes"><?php esc_html_e( 'On', 'shipeach-per-product-shipping-for-woocommerce' ); ?></option>
						<option value="no"><?php esc_html_e( 'Off', 'shipeach-per-product-shipping-for-woocommerce' ); ?></option>
					</select>
				</span>
			</label>
			<br class="clear" />
			<label>
				<span class="title"><?php esc_html_e( 'Line cost (any country)', 'shipeach-per-product-shipping-for-woocommerce' ); ?></span>
				<span class="input-text-wrap">
					<input type="text" name="shipeach_line_edit" class="text wc_input_price" value="" placeholder="<?php esc_attr_e( '— No change —', 'shipeach-per-product-shipping-for-woocommerce' ); ?>" />
				</span>
			</label>
			<br class="clear" />
			<label>
				<span class="title"><?php esc_html_e( 'Item cost (any country)', 'shipeach-per-product-shipping-for-woocommerce' ); ?></span>
				<span class="input-text-wrap">
					<input type="text" name="shipeach_item_edit" class="text wc_input_price" value="" placeholder="<?php esc_attr_e( '— No change —', 'shipeach-per-product-shipping-for-woocommerce' ); ?>" />
				</span>
			</label>
			<br class="clear" />
			<p class="description"><?php esc_html_e( 'A cost updates the product\'s "Any country" rule (added if missing; other rules are kept) and turns per-product shipping on unless you choose Off.', 'shipeach-per-product-shipping-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Save handler for both quick and bulk edit. WooCommerce has already checked its quick edit nonce
	 * and edit_post before firing the action; both are checked again here.
	 *
	 * @param mixed $product Product.
	 */
	public function save( $product ): void {
		if ( ! $product instanceof \WC_Product || ! isset( $_REQUEST['woocommerce_quick_edit_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['woocommerce_quick_edit_nonce'] ) ), 'woocommerce_quick_edit_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_products' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$state = isset( $_REQUEST['shipeach_enabled_edit'] ) ? sanitize_key( wp_unslash( $_REQUEST['shipeach_enabled_edit'] ) ) : '';
		$line  = isset( $_REQUEST['shipeach_line_edit'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['shipeach_line_edit'] ) ) : '';
		$item  = isset( $_REQUEST['shipeach_item_edit'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['shipeach_item_edit'] ) ) : '';
		self::apply( $product, $state, trim( $line ), trim( $item ) );
	}

	/**
	 * Apply a quick/bulk edit.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $state '' (no change), 'yes' or 'no'.
	 * @param string      $line Line cost, '' for no change.
	 * @param string      $item Item cost, '' for no change.
	 * @return bool Whether anything was saved.
	 */
	public static function apply( \WC_Product $product, string $state, string $line, string $item ): bool {
		$state = in_array( $state, array( 'yes', 'no' ), true ) ? $state : '';
		if ( '' === $state && '' === $line && '' === $item ) {
			return false;
		}
		$rules   = RulesMeta::get_rules( $product );
		$enabled = RulesMeta::is_enabled( $product );

		if ( '' !== $line || '' !== $item ) {
			$any = null;
			foreach ( $rules as $rule ) {
				if ( '' === $rule['country'] && '' === $rule['state'] && '' === $rule['postcode'] ) {
					$any = $rule;
					break;
				}
			}
			$error     = '';
			$candidate = RulesMeta::sanitize_rule(
				array(
					'line' => '' !== $line ? $line : ( $any['line'] ?? '0' ),
					'item' => '' !== $item ? $item : ( $any['item'] ?? '0' ),
				),
				$error
			);
			if ( null !== $candidate ) {
				$rules   = RulesMeta::upsert( $rules, $candidate );
				$enabled = true;
			} elseif ( '' === $state ) {
				return false; // Invalid cost and nothing else to change.
			}
		}

		if ( 'yes' === $state ) {
			$enabled = true;
		} elseif ( 'no' === $state ) {
			$enabled = false;
		}
		RulesMeta::save( $product, $enabled, $rules );
		return true;
	}
}
