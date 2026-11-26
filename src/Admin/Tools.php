<?php
/**
 * Tools → Per Product Shipping.
 *
 * @package Shipeach
 */

namespace Shipeach\Admin;

use Shipeach\Product\RulesMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Copy rules between products, find the products that use per-product shipping, and the CSV
 * import/export commands (WP-CLI only in the free plugin; this screen never uploads files).
 */
final class Tools {

	const SLUG = 'shipeach-tools';

	/**
	 * Screen URL.
	 *
	 * @param array $args Query args.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'tools.php?page=' . self::SLUG ) );
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_shipeach_copy_rules', array( $this, 'handle_copy' ) );
		add_filter( 'woocommerce_screen_ids', array( $this, 'screen_ids' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Stylesheet on this screen only.
	 *
	 * @param string $hook_suffix Screen hook suffix.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'tools_page_' . self::SLUG === $hook_suffix ) {
			wp_enqueue_style( 'shipeach-admin', SHIPEACH_URL . 'assets/css/admin.css', array(), SHIPEACH_VERSION );
		}
	}

	/**
	 * Submenu under Tools.
	 */
	public function menu(): void {
		add_management_page(
			__( 'Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
			__( 'Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Let WooCommerce load its admin styles and product search on this screen.
	 *
	 * @param mixed $ids Screen ids.
	 * @return mixed
	 */
	public function screen_ids( $ids ) {
		if ( is_array( $ids ) ) {
			$ids[] = 'tools_page_' . self::SLUG;
		}
		return $ids;
	}

	/**
	 * Render the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'shipeach-per-product-shipping-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$count = count( ProductList::product_ids() );
		?>
		<div class="wrap shipeach-tools">
			<h1><?php esc_html_e( 'Per Product Shipping', 'shipeach-per-product-shipping-for-woocommerce' ); ?></h1>
			<?php $this->render_result(); ?>

			<div class="card">
				<h2><?php esc_html_e( 'Copy rules', 'shipeach-per-product-shipping-for-woocommerce' ); ?></h2>
				<p><?php esc_html_e( 'Copy the per-product shipping rules of one product or variation to others. The targets\' own rules are replaced and their per-product shipping is turned on (on a variation: "Override shipping rules").', 'shipeach-per-product-shipping-for-woocommerce' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="shipeach_copy_rules" />
					<?php wp_nonce_field( 'shipeach_copy_rules' ); ?>
					<p>
						<label for="shipeach-source"><strong><?php esc_html_e( 'Copy from', 'shipeach-per-product-shipping-for-woocommerce' ); ?></strong></label><br />
						<select id="shipeach-source" name="shipeach_source" class="wc-product-search" style="width: 100%;" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'shipeach-per-product-shipping-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true"></select>
					</p>
					<p>
						<label for="shipeach-targets"><strong><?php esc_html_e( 'Copy to', 'shipeach-per-product-shipping-for-woocommerce' ); ?></strong></label><br />
						<select id="shipeach-targets" name="shipeach_targets[]" class="wc-product-search" multiple="multiple" style="width: 100%;" data-placeholder="<?php esc_attr_e( 'Search for products…', 'shipeach-per-product-shipping-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products_and_variations"></select>
					</p>
					<?php submit_button( __( 'Copy rules', 'shipeach-per-product-shipping-for-woocommerce' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'Which products have per-product shipping?', 'shipeach-per-product-shipping-for-woocommerce' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of products. */
							_n( '%d product has per-product shipping turned on (counting variable products whose variations override).', '%d products have per-product shipping turned on (counting variable products whose variations override).', $count, 'shipeach-per-product-shipping-for-woocommerce' ),
							$count
						)
					);
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( ProductList::url() ); ?>"><?php esc_html_e( 'Show them in the products list', 'shipeach-per-product-shipping-for-woocommerce' ); ?></a></p>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'CSV import and export', 'shipeach-per-product-shipping-for-woocommerce' ); ?></h2>
				<p><?php esc_html_e( 'Import and export run from WP-CLI. Each line is one rule with six columns in this order: product or variation ID, country code, state code, postcode, line cost, item cost. A first line that does not start with a number is skipped as a header. * or a blank country, state or postcode means "any", and a blank cost is 0.', 'shipeach-per-product-shipping-for-woocommerce' ); ?></p>
				<p><code>product_id,country,state,postcode,line_cost,item_cost</code></p>
				<pre class="shipeach-cli">wp shipeach rules import rules.csv --mode=replace
wp shipeach rules import rules.csv --mode=append
wp shipeach rules export
wp shipeach rules list --product=123</pre>
				<p><?php esc_html_e( 'Exports are written to the shipeach folder inside your uploads directory.', 'shipeach-per-product-shipping-for-woocommerce' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Result notice after a copy.
	 */
	private function render_result(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only redirect arguments, allow-listed below.
		$code  = isset( $_GET['shipeach_done'] ) ? sanitize_key( wp_unslash( $_GET['shipeach_done'] ) ) : '';
		$count = isset( $_GET['shipeach_count'] ) ? absint( $_GET['shipeach_count'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$messages = array(
			/* translators: %d: number of products. */
			'copied'     => array( 'success', sprintf( _n( 'Rules copied to %d product.', 'Rules copied to %d products.', $count, 'shipeach-per-product-shipping-for-woocommerce' ), $count ) ),
			'no-source'  => array( 'error', __( 'Choose the product to copy from.', 'shipeach-per-product-shipping-for-woocommerce' ) ),
			'no-rules'   => array( 'error', __( 'That product has no per-product shipping rules to copy (turn per-product shipping on for it first).', 'shipeach-per-product-shipping-for-woocommerce' ) ),
			'no-targets' => array( 'error', __( 'Choose at least one other product to copy to.', 'shipeach-per-product-shipping-for-woocommerce' ) ),
		);
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
	}

	/**
	 * Copy form handler.
	 */
	public function handle_copy(): void {
		check_admin_referer( 'shipeach_copy_rules' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'shipeach-per-product-shipping-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$source  = isset( $_POST['shipeach_source'] ) ? absint( $_POST['shipeach_source'] ) : 0;
		$targets = isset( $_POST['shipeach_targets'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['shipeach_targets'] ) ) : array();
		$result  = self::copy( $source, $targets );
		wp_safe_redirect(
			self::url(
				array(
					'shipeach_done'  => $result['code'],
					'shipeach_count' => $result['count'],
				)
			)
		);
		exit;
	}

	/**
	 * Copy the source's effective rules to every target the user may edit.
	 *
	 * @param int   $source_id Product or variation id.
	 * @param int[] $target_ids Product or variation ids.
	 * @return array{code: string, count: int}
	 */
	public static function copy( int $source_id, array $target_ids ): array {
		$source = $source_id ? wc_get_product( $source_id ) : null;
		if ( ! $source instanceof \WC_Product ) {
			return array(
				'code'  => 'no-source',
				'count' => 0,
			);
		}
		$rules = RulesMeta::for_product( $source );
		if ( null === $rules ) {
			return array(
				'code'  => 'no-rules',
				'count' => 0,
			);
		}
		$count = 0;
		foreach ( array_unique( array_map( 'intval', $target_ids ) ) as $id ) {
			if ( $id <= 0 || $id === $source_id || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$target = wc_get_product( $id );
			if ( ! $target instanceof \WC_Product ) {
				continue;
			}
			RulesMeta::save( $target, true, $rules );
			++$count;
		}
		return array(
			'code'  => $count ? 'copied' : 'no-targets',
			'count' => $count,
		);
	}
}
