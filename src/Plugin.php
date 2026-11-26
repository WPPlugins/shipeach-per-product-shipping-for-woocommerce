<?php
/**
 * Bootstrap: wires every service.
 *
 * @package Shipeach
 */

namespace Shipeach;

use Shipeach\Admin\Notices;
use Shipeach\Admin\ProductList;
use Shipeach\Admin\Settings;
use Shipeach\Admin\Tools;
use Shipeach\Cli\Rules;
use Shipeach\Product\ProductTab;
use Shipeach\Product\QuickEdit;
use Shipeach\Shipping\Adjuster;
use Shipeach\Shipping\Breakdown;
use Shipeach\Shipping\Calculator;
use Shipeach\Shipping\Method;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton that registers hooks.
 */
final class Plugin {

	/**
	 * Reserved REST namespace. The plugin registers no routes.
	 */
	const REST_NAMESPACE = 'shipeach/v1';

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Activation: queue the one-time pointer to the settings section.
	 */
	public static function activate(): void {
		update_option( Notices::OPTION, 'yes', false );
	}

	/**
	 * Wire hooks.
	 */
	private function boot(): void {
		add_action( 'woocommerce_shipping_init', array( $this, 'load_method' ) );
		add_filter( 'woocommerce_shipping_methods', array( $this, 'register_method' ) );

		( new Adjuster() )->register_hooks();
		( new Breakdown() )->register_hooks();

		add_filter( 'woocommerce_cart_shipping_packages', array( Calculator::class, 'sign_packages' ), 99 );

		if ( is_admin() ) {
			( new ProductTab() )->register_hooks();
			( new QuickEdit() )->register_hooks();
			( new Settings() )->register_hooks();
			( new Tools() )->register_hooks();
			( new ProductList() )->register_hooks();
			( new Notices() )->register_hooks();
			add_filter( 'plugin_action_links_' . SHIPEACH_BASENAME, array( $this, 'action_links' ) );
			add_action( 'admin_init', array( $this, 'privacy_policy' ) );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'shipeach rules', Rules::class );
		}
	}

	/**
	 * Load the shipping method class once WooCommerce's shipping classes are available.
	 */
	public function load_method(): void {
		class_exists( Method::class );
	}

	/**
	 * Register the zone method.
	 *
	 * @param mixed $methods Method id => class.
	 * @return mixed
	 */
	public function register_method( $methods ) {
		if ( is_array( $methods ) ) {
			$methods[ Method::ID ] = Method::class;
		}
		return $methods;
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy → Policy Guide).
	 */
	public function privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Shipeach', 'shipeach-per-product-shipping-for-woocommerce' ),
			'<p>' . esc_html__( 'Shipeach does not collect personal data and does not send data to other services. It stores shipping rules on products and, on the shipping line of each order, the shipping cost charged for each product.', 'shipeach-per-product-shipping-for-woocommerce' ) . '</p>'
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param mixed $links Links.
	 * @return mixed
	 */
	public function action_links( $links ) {
		if ( is_array( $links ) ) {
			array_unshift(
				$links,
				sprintf( '<a href="%s">%s</a>', esc_url( Settings::url() ), esc_html__( 'Settings', 'shipeach-per-product-shipping-for-woocommerce' ) )
			);
		}
		return $links;
	}
}
