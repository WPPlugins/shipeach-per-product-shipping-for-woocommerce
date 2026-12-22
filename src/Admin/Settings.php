<?php
/**
 * WooCommerce → Settings → Shipping → Per Product Shipping.
 *
 * @package Shipeach
 */

namespace Shipeach\Admin;

use Shipeach\Shipping\Adjuster;
use Shipeach\Shipping\Method;

defined( 'ABSPATH' ) || exit;

/**
 * Global settings section on WooCommerce's Shipping tab (saved by WooCommerce's settings API, which
 * checks its own nonce and the manage_woocommerce capability).
 */
final class Settings {

	const SECTION          = 'shipeach';
	const OPTION_KEEP_DATA = 'shipeach_keep_data_on_uninstall';

	/**
	 * Section URL.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=shipping&section=' . self::SECTION );
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_filter( 'woocommerce_get_sections_shipping', array( $this, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( $this, 'settings' ), 10, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Adjuster::OPTION_MIN, array( $this, 'sanitize_limit' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Adjuster::OPTION_MAX, array( $this, 'sanitize_limit' ) );
	}

	/**
	 * Add the section link.
	 *
	 * @param mixed $sections Sections.
	 * @return mixed
	 */
	public function add_section( $sections ) {
		if ( is_array( $sections ) ) {
			$sections[ self::SECTION ] = __( 'Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' );
		}
		return $sections;
	}

	/**
	 * Settings for our section.
	 *
	 * @param mixed  $settings Settings.
	 * @param string $section_id Section.
	 * @return mixed
	 */
	public function settings( $settings, $section_id = '' ) {
		return self::SECTION === $section_id ? self::fields() : $settings;
	}

	/**
	 * Validate a minimum or maximum for added costs. Accepts the store's decimal separator; a value
	 * that is not a number of 0 or more is rejected with an error and the saved value is kept.
	 *
	 * @param mixed $value Value cleaned by WooCommerce.
	 * @return string|null Decimal string, '' for no limit, or null to keep the saved value.
	 */
	public function sanitize_limit( $value ): ?string {
		$cost = Method::parse_cost( $value );
		if ( null === $cost ) {
			if ( class_exists( 'WC_Admin_Settings', false ) ) {
				\WC_Admin_Settings::add_error( __( 'Minimum and maximum costs must be numbers of 0 or more.', 'shipeach-per-product-shipping-for-woocommerce' ) );
			}
			return null;
		}
		return $cost;
	}

	/**
	 * Field definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields(): array {
		$how = sprintf(
			/* translators: 1: link to the shipping zones screen, 2: link to the Tools screen. */
			__( '<strong>How it works.</strong> Turn on per-product shipping under Product data → Shipping on a product (or "Override shipping rules" on a variation) and add rules: country, state, postcode, a line cost charged once per cart line and an item cost charged per unit. The most specific matching rule wins: postcode, then state, then country, then "Any"; between rules that are equally specific, the first row wins. Then add the "Per Product Shipping" method to a %1$s, turn on the option below to add the costs to your other methods, or both. Copy rules between products under %2$s.', 'shipeach-per-product-shipping-for-woocommerce' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'shipping zone', 'shipeach-per-product-shipping-for-woocommerce' ) . '</a>',
			'<a href="' . esc_url( Tools::url() ) . '">' . esc_html__( 'Tools → Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' ) . '</a>'
		);

		return array(
			array(
				'title' => __( 'Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'shipeach_options',
				'desc'  => $how,
			),
			array(
				'title'    => __( 'Other shipping methods', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc'     => __( 'Add per-product costs to every other shipping method', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc_tip' => __( 'Each product\'s matching rule cost is added on top of every other rate offered for the package, such as Flat rate. Free Shipping is never changed.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'id'       => Adjuster::OPTION_ENABLED,
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'       => __( 'Minimum added cost', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc'        => __( 'Lowest per-product amount added to another method\'s rate for one package. Applies only when the package has a product with per-product shipping. Leave empty for no minimum.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'id'          => Adjuster::OPTION_MIN,
				'type'        => 'text',
				'placeholder' => __( 'No limit', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'     => '',
				'css'         => 'width: 8em;',
			),
			array(
				'title'       => __( 'Maximum added cost', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc'        => __( 'Highest per-product amount added to another method\'s rate for one package. The other method\'s own rate is not changed. Leave empty for no maximum.', 'shipeach-per-product-shipping-for-woocommerce' ),
				'id'          => Adjuster::OPTION_MAX,
				'type'        => 'text',
				'placeholder' => __( 'No limit', 'shipeach-per-product-shipping-for-woocommerce' ),
				'default'     => '',
				'css'         => 'width: 8em;',
			),
			array(
				'title'   => __( 'Local Pickup', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc'    => __( 'Leave Local Pickup rates unchanged when adding per-product costs to other methods', 'shipeach-per-product-shipping-for-woocommerce' ),
				'id'      => Adjuster::OPTION_SKIP_PICKUP,
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Uninstall', 'shipeach-per-product-shipping-for-woocommerce' ),
				'desc'    => __( 'Keep product rules and settings when the plugin is deleted', 'shipeach-per-product-shipping-for-woocommerce' ),
				'id'      => self::OPTION_KEEP_DATA,
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'shipeach_options',
			),
		);
	}
}
