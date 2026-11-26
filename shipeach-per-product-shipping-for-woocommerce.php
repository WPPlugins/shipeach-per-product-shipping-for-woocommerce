<?php
/**
 * Plugin Name: Shipeach – Per Product Shipping for WooCommerce
 * Plugin URI: https://emtiazzahid.github.io/plugins/shipeach-per-product-shipping-for-woocommerce/
 * Description: Set a shipping cost on each product and variation, by country, state or postcode. Charge it as its own zone method or add it to your other shipping rates.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.2.1
 * Author: Emtiaz Zahid
 * Author URI: https://github.com/emtiazzahid
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shipeach-per-product-shipping-for-woocommerce
 * Domain Path: /languages
 *
 * @package Shipeach
 */

defined( 'ABSPATH' ) || exit;

define( 'SHIPEACH_VERSION', '1.0.0' );
define( 'SHIPEACH_FILE', __FILE__ );
define( 'SHIPEACH_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHIPEACH_URL', plugin_dir_url( __FILE__ ) );
define( 'SHIPEACH_BASENAME', plugin_basename( __FILE__ ) );

require_once SHIPEACH_DIR . 'src/Autoloader.php';
Shipeach\Autoloader::register();

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Shipeach\\Plugin', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
					if ( ! current_user_can( 'activate_plugins' ) || ! $screen || 'plugins' !== $screen->id ) {
						return; // Only plugin managers, only on the Plugins screen.
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Shipeach needs WooCommerce to be installed and active.', 'shipeach-per-product-shipping-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}
		Shipeach\Plugin::instance();
	},
	20
);
