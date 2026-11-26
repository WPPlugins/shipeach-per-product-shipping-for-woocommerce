<?php
/**
 * The one admin notice: where to start after activation.
 *
 * @package Shipeach
 */

namespace Shipeach\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Shown on the Plugins screen after activation until the user dismisses it.
 */
final class Notices {

	const OPTION    = 'shipeach_activation_notice';
	const USER_META = 'shipeach_dismissed_notices';
	const NOTICE    = 'activation';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_shipeach_dismiss_notice', array( $this, 'dismiss' ) );
	}

	/**
	 * Whether the notice shows for a user.
	 *
	 * @param int $user_id User.
	 */
	public static function visible_for( int $user_id ): bool {
		if ( 'yes' !== get_option( self::OPTION ) || ! user_can( $user_id, 'manage_woocommerce' ) ) {
			return false;
		}
		return ! in_array( self::NOTICE, (array) get_user_meta( $user_id, self::USER_META, true ), true );
	}

	/**
	 * Whether the notice shows on the current screen: the Plugins screen only.
	 */
	private function should_show(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'plugins' === $screen->id && self::visible_for( get_current_user_id() );
	}

	/**
	 * Dismiss URL.
	 */
	private function dismiss_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=shipeach_dismiss_notice' ), 'shipeach_dismiss_notice' );
	}

	/**
	 * Makes the notice's close (×) button remember the dismissal, like the Dismiss button does.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue( $hook ): void {
		if ( 'plugins.php' !== $hook || ! $this->should_show() ) {
			return;
		}
		wp_register_script( 'shipeach-notice', false, array(), SHIPEACH_VERSION, true );
		wp_enqueue_script( 'shipeach-notice' );
		wp_add_inline_script(
			'shipeach-notice',
			"document.addEventListener('click',function(e){var b=e.target&&e.target.closest?e.target.closest('.shipeach-notice .notice-dismiss'):null;if(!b||!window.fetch){return;}var n=b.closest('.shipeach-notice');var u=n?n.getAttribute('data-dismiss-url'):'';if(u){window.fetch(u,{credentials:'same-origin',redirect:'manual'});}});"
		);
	}

	/**
	 * Render.
	 */
	public function render(): void {
		if ( ! $this->should_show() ) {
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible shipeach-notice" data-dismiss-url="%1$s"><p><strong>%2$s</strong> %3$s</p><p><a class="button button-primary" href="%4$s">%5$s</a> <a class="button" href="%1$s">%6$s</a></p></div>',
			esc_url( $this->dismiss_url() ),
			esc_html__( 'Shipeach is active.', 'shipeach-per-product-shipping-for-woocommerce' ),
			esc_html__( 'Set a shipping cost on a product under Product data → Shipping, then add the "Per Product Shipping" method to a shipping zone or add the costs to your other methods.', 'shipeach-per-product-shipping-for-woocommerce' ),
			esc_url( Settings::url() ),
			esc_html__( 'Open the settings', 'shipeach-per-product-shipping-for-woocommerce' ),
			esc_html__( 'Dismiss', 'shipeach-per-product-shipping-for-woocommerce' )
		);
	}

	/**
	 * Dismiss for the current user.
	 */
	public function dismiss(): void {
		check_admin_referer( 'shipeach_dismiss_notice' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'shipeach-per-product-shipping-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		self::record( get_current_user_id() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Store the dismissal.
	 *
	 * @param int $user_id User.
	 */
	public static function record( int $user_id ): void {
		$dismissed   = array_filter( (array) get_user_meta( $user_id, self::USER_META, true ) );
		$dismissed[] = self::NOTICE;
		update_user_meta( $user_id, self::USER_META, array_values( array_unique( $dismissed ) ) );
	}
}
