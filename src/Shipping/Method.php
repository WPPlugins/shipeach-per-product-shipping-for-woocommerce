<?php
/**
 * "Per Product Shipping" zone method.
 *
 * @package Shipeach
 */

namespace Shipeach\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Instance-based shipping method whose rate is the sum of every item's per-product cost.
 */
class Method extends \WC_Shipping_Method {

	const ID = 'shipeach_per_product';

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Instance id.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = self::ID;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' );
		$this->method_description = __( 'Charges the shipping cost set on each product and variation (Product data → Shipping), by country, state or postcode.', 'shipeach-per-product-shipping-for-woocommerce' );
		$this->supports           = array(
			'shipping-zones',
			'instance-settings',
			'instance-settings-modal',
		);
		$this->init();
	}

	/**
	 * Load settings.
	 */
	public function init(): void {
		$this->instance_form_fields = $this->fields();
		$this->title                = (string) $this->get_option( 'title' );
		$this->tax_status           = (string) $this->get_option( 'tax_status' );
	}

	/**
	 * Instance settings fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function fields(): array {
		return array(
			'title'              => array(
				'title'       => __( 'Title', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'The name customers see at checkout.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'     => __( 'Shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'tax_status'         => array(
				'title'   => __( 'Tax status', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'shipeach-per-product-shipping-for-woocommerce' ),
					'none'    => _x( 'None', 'Tax status', 'shipeach-per-product-shipping-for-woocommerce' ),
				),
			),
			'default_line_cost'  => array(
				'title'             => __( 'Default line cost', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'              => 'text',
				'placeholder'       => '0',
				'description'       => __( 'Charged once per cart line for products with per-product shipping on but no rule matching the address.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'           => '',
				'desc_tip'          => true,
				'sanitize_callback' => array( $this, 'sanitize_cost' ),
			),
			'default_item_cost'  => array(
				'title'             => __( 'Default item cost', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'              => 'text',
				'placeholder'       => '0',
				'description'       => __( 'Charged per item (× quantity) for products with per-product shipping on but no rule matching the address.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'           => '',
				'desc_tip'          => true,
				'sanitize_callback' => array( $this, 'sanitize_cost' ),
			),
			'min_cost'           => array(
				'title'             => __( 'Minimum cost', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'              => 'text',
				'placeholder'       => __( 'No limit', 'shipeach-per-product-shipping-for-woocommerce' ),
				'description'       => __( 'Lowest charge for one package. Applies only when the package has a product with per-product shipping. Leave empty for no minimum.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'           => '',
				'desc_tip'          => true,
				'sanitize_callback' => array( $this, 'sanitize_limit' ),
			),
			'max_cost'           => array(
				'title'             => __( 'Maximum cost', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'              => 'text',
				'placeholder'       => __( 'No limit', 'shipeach-per-product-shipping-for-woocommerce' ),
				'description'       => __( 'Highest charge for one package, however many products it holds. Leave empty for no maximum; 0 makes it free.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'           => '',
				'desc_tip'          => true,
				'sanitize_callback' => array( $this, 'sanitize_limit' ),
			),
			'unmatched'          => array(
				'title'       => __( 'Products without per-product shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select',
				'default'     => 'nothing',
				'options'     => array(
					'nothing' => __( 'Charge nothing for them', 'shipeach-per-product-shipping-for-woocommerce' ),
					'block'   => __( 'Do not offer this method', 'shipeach-per-product-shipping-for-woocommerce' ),
				),
				'description' => __( 'What happens when the cart contains a product whose per-product shipping is off.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'hide_free_shipping' => array(
				'title'   => __( 'Free Shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Hide Free Shipping when this method applies', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default' => 'no',
			),
			'hide_local_pickup'  => array(
				'title'   => __( 'Local Pickup', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Hide Local Pickup when this method applies', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default' => 'no',
			),
		);
	}

	/**
	 * Sanitize a default cost field.
	 *
	 * @param mixed $value Raw value.
	 * @return string Decimal string or ''.
	 * @throws \Exception When the value is not a non-negative number.
	 */
	public function sanitize_cost( $value ): string {
		$cost = self::parse_cost( $value );
		if ( null === $cost ) {
			throw new \Exception( esc_html__( 'Default costs must be numbers of 0 or more.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		return $cost;
	}

	/**
	 * Sanitize the minimum or maximum cost field.
	 *
	 * @param mixed $value Raw value.
	 * @return string Decimal string or '' (no limit).
	 * @throws \Exception When the value is not a non-negative number.
	 */
	public function sanitize_limit( $value ): string {
		$cost = self::parse_cost( $value );
		if ( null === $cost ) {
			throw new \Exception( esc_html__( 'Minimum and maximum costs must be numbers of 0 or more.', 'shipeach-per-product-shipping-for-woocommerce' ) );
		}
		return $cost;
	}

	/**
	 * A cost typed in the admin (the store's decimal separator allowed) as a decimal string, '' when
	 * empty, or null when it is not a number of 0 or more.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function parse_cost( $value ): ?string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		$separator = wc_get_price_decimal_separator();
		$candidate = ( '.' !== $separator && '' !== $separator ) ? str_replace( $separator, '.', $value ) : $value;
		if ( ! preg_match( '/^(\d+(\.\d*)?|\.\d+)$/', $candidate ) ) {
			return null;
		}
		return (string) wc_format_decimal( $candidate );
	}

	/**
	 * Calculate the rate for a package.
	 *
	 * @param array $package Package.
	 */
	public function calculate_shipping( $package = array() ) {
		$result = Calculator::calculate(
			(array) $package,
			array(
				'mode'         => 'method',
				'instance_id'  => $this->get_instance_id(),
				'default_line' => (string) $this->get_option( 'default_line_cost', '' ),
				'default_item' => (string) $this->get_option( 'default_item_cost', '' ),
				'unmatched'    => 'block' === $this->get_option( 'unmatched', 'nothing' ) ? 'block' : 'nothing',
				'min'          => (string) $this->get_option( 'min_cost', '' ),
				'max'          => (string) $this->get_option( 'max_cost', '' ),
			)
		);
		if ( $result['blocked'] ) {
			return;
		}

		$this->add_rate(
			array(
				'id'        => $this->get_rate_id(),
				'label'     => $this->title,
				'cost'      => $result['cost'],
				'package'   => $package,
				'meta_data' => Breakdown::rate_meta( $result ),
			)
		);
	}

	/**
	 * Whether a checkbox instance option is on.
	 *
	 * @param string $key Option key.
	 */
	public function is_on( string $key ): bool {
		return 'yes' === $this->get_option( $key, 'no' );
	}
}
