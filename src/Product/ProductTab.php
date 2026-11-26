<?php
/**
 * Product data → Shipping: the per-product rules table, for products and variations.
 *
 * @package Shipeach
 */

namespace Shipeach\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the rules table below the shipping class, and the "Override shipping rules" section on
 * each variation; saves both inside WooCommerce's own product and variation save flows.
 */
final class ProductTab {

	const NONCE_ACTION = 'shipeach_product_rules';
	const NONCE_FIELD  = 'shipeach_rules_nonce';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_product_options_shipping', array( $this, 'render_product' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_variation' ), 10, 3 );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_admin_process_variation_object', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current screen is the product add/edit screen.
	 */
	private static function is_product_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'product' === $screen->id;
	}

	/**
	 * Script and style, only on the product edit screen. The "Add rule" row is passed to the script as
	 * an HTML string (escaped inside row_html()), so no template markup is printed on the page.
	 */
	public function enqueue(): void {
		if ( ! self::is_product_screen() ) {
			return;
		}
		wp_enqueue_style( 'shipeach-admin', SHIPEACH_URL . 'assets/css/admin.css', array(), SHIPEACH_VERSION );
		wp_enqueue_script( 'shipeach-product-rules', SHIPEACH_URL . 'assets/js/product-rules.js', array( 'jquery' ), SHIPEACH_VERSION, true );
		wp_add_inline_script(
			'shipeach-product-rules',
			'window.shipeachRules = ' . wp_json_encode(
				array(
					'states'      => self::states(),
					'rowTemplate' => self::row_html( 'shipeach_rules', 0, array() ),
					'i18n'        => array(
						'any'      => __( 'Any', 'shipeach-per-product-shipping-for-woocommerce' ),
						'anyState' => __( 'Any state', 'shipeach-per-product-shipping-for-woocommerce' ),
						'state'    => __( 'State', 'shipeach-per-product-shipping-for-woocommerce' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Product section.
	 */
	public function render_product(): void {
		global $product_object;
		$product = $product_object instanceof \WC_Product ? $product_object : wc_get_product( get_the_ID() );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		echo '<div class="options_group shipeach-product">';
		self::render_box(
			array(
				'name'    => 'shipeach_rules',
				'toggle'  => 'shipeach_enabled',
				'id'      => 'shipeach_enabled',
				'label'   => __( 'Per-product shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
				'help'    => __( 'Charge shipping for this product by destination. Variations use these rules unless they override them.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'enabled' => RulesMeta::is_enabled( $product ),
				'rules'   => RulesMeta::get_rules( $product ),
			)
		);
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		echo '</div>';
	}

	/**
	 * Variation section (collapsed until "Override shipping rules" is ticked).
	 *
	 * @param int                  $loop Variation index on the page.
	 * @param array                $variation_data Unused.
	 * @param \WP_Post|\WC_Product $variation Variation post.
	 */
	public function render_variation( $loop, $variation_data, $variation ): void {
		$product = wc_get_product( $variation instanceof \WP_Post ? $variation->ID : $variation );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$loop = (int) $loop;
		echo '<div class="form-row form-row-full shipeach-variation">';
		self::render_box(
			array(
				'name'    => 'shipeach_variation_rules[' . $loop . ']',
				'toggle'  => 'shipeach_variation_enabled[' . $loop . ']',
				'id'      => 'shipeach_variation_enabled_' . $loop,
				'label'   => __( 'Override shipping rules', 'shipeach-per-product-shipping-for-woocommerce' ),
				'help'    => __( 'Use these rules for this variation instead of the parent product\'s.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'enabled' => RulesMeta::is_enabled( $product ),
				'rules'   => RulesMeta::get_rules( $product ),
			)
		);
		// One per variation panel (WooCommerce only posts the fields of changed variations), without an id.
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::NONCE_FIELD ), esc_attr( wp_create_nonce( self::NONCE_ACTION ) ) );
		echo '</div>';
	}

	/**
	 * The checkbox and the rules table.
	 *
	 * @param array $args name, toggle, id, label, help, enabled, rules.
	 */
	private static function render_box( array $args ): void {
		?>
		<div class="shipeach-rules" data-name="<?php echo esc_attr( $args['name'] ); ?>">
			<p class="shipeach-toggle-field">
				<label for="<?php echo esc_attr( $args['id'] ); ?>">
					<input type="checkbox" class="checkbox shipeach-toggle" id="<?php echo esc_attr( $args['id'] ); ?>" name="<?php echo esc_attr( $args['toggle'] ); ?>" value="yes" <?php checked( $args['enabled'] ); ?> />
					<strong><?php echo esc_html( $args['label'] ); ?></strong>
				</label>
				<span class="description"><?php echo esc_html( $args['help'] ); ?></span>
			</p>
			<div class="shipeach-rules-wrap<?php echo $args['enabled'] ? '' : ' shipeach-hidden'; ?>">
				<table class="widefat striped shipeach-rules-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Country', 'shipeach-per-product-shipping-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'State', 'shipeach-per-product-shipping-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Postcode', 'shipeach-per-product-shipping-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Line cost', 'shipeach-per-product-shipping-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Item cost', 'shipeach-per-product-shipping-for-woocommerce' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'shipeach-per-product-shipping-for-woocommerce' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( array_values( $args['rules'] ) as $index => $rule ) {
							echo self::row_html( $args['name'], $index, $rule ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside row_html().
						}
						?>
					</tbody>
					<tfoot>
						<tr>
							<td colspan="6">
								<button type="button" class="button shipeach-add-row"><?php esc_html_e( 'Add rule', 'shipeach-per-product-shipping-for-woocommerce' ); ?></button>
								<span class="description"><?php esc_html_e( 'Postcode: exact, wildcard (PE*) or range (1000-1999). Line cost is charged once per cart line, item cost per unit. The most specific matching rule wins (postcode, state, country, any); for equally specific rules, the first row wins.', 'shipeach-per-product-shipping-for-woocommerce' ); ?></span>
							</td>
						</tr>
					</tfoot>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * One table row.
	 *
	 * @param string $name Field name base, e.g. shipeach_rules or shipeach_variation_rules[3].
	 * @param int    $index Row index.
	 * @param array  $rule Rule (empty for a blank row).
	 */
	public static function row_html( string $name, int $index, array $rule ): string {
		$country  = (string) ( $rule['country'] ?? '' );
		$state    = (string) ( $rule['state'] ?? '' );
		$postcode = (string) ( $rule['postcode'] ?? '' );
		$line     = isset( $rule['line'] ) ? wc_format_localized_price( (string) $rule['line'] ) : '';
		$item     = isset( $rule['item'] ) ? wc_format_localized_price( (string) $rule['item'] ) : '';
		$field    = static function ( string $key ) use ( $name, $index ): string {
			return $name . '[' . $index . '][' . $key . ']';
		};

		$countries = '<option value="">' . esc_html__( 'Any country', 'shipeach-per-product-shipping-for-woocommerce' ) . '</option>';
		foreach ( WC()->countries->get_countries() as $code => $label ) {
			$countries .= '<option value="' . esc_attr( $code ) . '"' . selected( $country, (string) $code, false ) . '>' . esc_html( html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' ) ) . '</option>';
		}

		$states = '' !== $country ? WC()->countries->get_states( $country ) : false;
		if ( is_array( $states ) && $states ) {
			$state_html = '<select class="shipeach-state" data-field="state" name="' . esc_attr( $field( 'state' ) ) . '" aria-label="' . esc_attr__( 'State', 'shipeach-per-product-shipping-for-woocommerce' ) . '"><option value="">' . esc_html__( 'Any state', 'shipeach-per-product-shipping-for-woocommerce' ) . '</option>';
			foreach ( $states as $code => $label ) {
				$state_html .= '<option value="' . esc_attr( (string) $code ) . '"' . selected( $state, (string) $code, false ) . '>' . esc_html( html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' ) ) . '</option>';
			}
			$state_html .= '</select>';
		} else {
			$state_html = '<input type="text" class="shipeach-state" data-field="state" name="' . esc_attr( $field( 'state' ) ) . '" value="' . esc_attr( $state ) . '" placeholder="' . esc_attr__( 'Any', 'shipeach-per-product-shipping-for-woocommerce' ) . '" aria-label="' . esc_attr__( 'State', 'shipeach-per-product-shipping-for-woocommerce' ) . '"' . disabled( '' === $country, true, false ) . ' />';
		}

		return '<tr>'
			. '<td><select class="shipeach-country" data-field="country" name="' . esc_attr( $field( 'country' ) ) . '" aria-label="' . esc_attr__( 'Country', 'shipeach-per-product-shipping-for-woocommerce' ) . '">' . $countries . '</select></td>'
			. '<td>' . $state_html . '</td>'
			. '<td><input type="text" class="shipeach-postcode" data-field="postcode" name="' . esc_attr( $field( 'postcode' ) ) . '" value="' . esc_attr( $postcode ) . '" placeholder="' . esc_attr__( 'Any', 'shipeach-per-product-shipping-for-woocommerce' ) . '" aria-label="' . esc_attr__( 'Postcode', 'shipeach-per-product-shipping-for-woocommerce' ) . '" /></td>'
			. '<td><input type="text" class="wc_input_price shipeach-cost" data-field="line" name="' . esc_attr( $field( 'line' ) ) . '" value="' . esc_attr( $line ) . '" placeholder="0" aria-label="' . esc_attr__( 'Line cost', 'shipeach-per-product-shipping-for-woocommerce' ) . '" /></td>'
			. '<td><input type="text" class="wc_input_price shipeach-cost" data-field="item" name="' . esc_attr( $field( 'item' ) ) . '" value="' . esc_attr( $item ) . '" placeholder="0" aria-label="' . esc_attr__( 'Item cost', 'shipeach-per-product-shipping-for-woocommerce' ) . '" /></td>'
			. '<td><button type="button" class="button-link button-link-delete shipeach-remove-row">' . esc_html__( 'Remove', 'shipeach-per-product-shipping-for-woocommerce' ) . '</button></td>'
			. '</tr>';
	}

	/**
	 * States per country for the script (only countries that have a state list).
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function states(): array {
		$out = array();
		foreach ( (array) WC()->countries->get_states() as $country => $states ) {
			if ( is_array( $states ) && $states ) {
				foreach ( $states as $code => $label ) {
					$out[ (string) $country ][ (string) $code ] = html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' );
				}
			}
		}
		return $out;
	}

	/**
	 * Whether our nonce was posted and is valid.
	 */
	private static function verified(): bool {
		return isset( $_POST[ self::NONCE_FIELD ] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION );
	}

	/**
	 * Save the product's flag and rules (WooCommerce saves the object afterwards).
	 *
	 * @param mixed $product Product being saved.
	 */
	public function save_product( $product ): void {
		if ( ! $product instanceof \WC_Product || ! self::verified() || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verified().
		$enabled = isset( $_POST['shipeach_enabled'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['shipeach_enabled'] ) );
		$rows    = isset( $_POST['shipeach_rules'] ) && is_array( $_POST['shipeach_rules'] ) ? map_deep( wp_unslash( $_POST['shipeach_rules'] ), 'sanitize_text_field' ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::store( $product, $enabled, (array) $rows );
	}

	/**
	 * Save a variation's override flag and rules (WooCommerce saves the object afterwards).
	 *
	 * @param mixed $variation Variation being saved.
	 * @param mixed $i Index of the variation in the posted arrays.
	 */
	public function save_variation( $variation, $i ): void {
		if ( ! $variation instanceof \WC_Product || ! self::verified() || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		$i = (int) $i;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verified().
		$enabled = isset( $_POST['shipeach_variation_enabled'][ $i ] ) && 'yes' === sanitize_key( wp_unslash( $_POST['shipeach_variation_enabled'][ $i ] ) );
		$rows    = isset( $_POST['shipeach_variation_rules'][ $i ] ) && is_array( $_POST['shipeach_variation_rules'][ $i ] ) ? map_deep( wp_unslash( $_POST['shipeach_variation_rules'][ $i ] ), 'sanitize_text_field' ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::store( $variation, $enabled, (array) $rows );
	}

	/**
	 * Validate and set; report invalid rows through WooCommerce's product notices.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param bool        $enabled Flag.
	 * @param array       $rows Raw rows.
	 */
	private static function store( \WC_Product $product, bool $enabled, array $rows ): void {
		$result = RulesMeta::validate( $rows );
		// Products that never used per-product shipping get no meta rows.
		if ( ! $enabled && ! $result['rules'] && '' === $product->get_meta( RulesMeta::META_ENABLED, true, 'edit' ) && '' === $product->get_meta( RulesMeta::META_RULES, true, 'edit' ) ) {
			return;
		}
		RulesMeta::apply( $product, $enabled, $result['rules'] );
		foreach ( $result['errors'] as $error ) {
			if ( ! class_exists( '\WC_Admin_Meta_Boxes' ) ) {
				break;
			}
			/* translators: 1: product name, 2: error message. */
			\WC_Admin_Meta_Boxes::add_error( sprintf( __( 'Per-product shipping for %1$s: %2$s', 'shipeach-per-product-shipping-for-woocommerce' ), $product->get_name(), $error ) );
		}
	}
}
