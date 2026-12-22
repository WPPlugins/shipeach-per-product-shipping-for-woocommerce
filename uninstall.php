<?php
/**
 * Uninstall. The activation notice state always goes; product rules, settings, the method's zone
 * instances and the WP-CLI export folder (uploads/shipeach/) go unless "Keep product rules and
 * settings when the plugin is deleted" is on. Orders keep their per-product breakdown.
 *
 * @package Shipeach
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'shipeach_activation_notice' );
delete_metadata( 'user', 0, 'shipeach_dismissed_notices', '', true );

if ( 'yes' === get_option( 'shipeach_keep_data_on_uninstall', 'no' ) ) {
	return;
}

foreach ( array( 'shipeach_adjust_enabled', 'shipeach_adjust_skip_pickup', 'shipeach_adjust_min_cost', 'shipeach_adjust_max_cost', 'shipeach_keep_data_on_uninstall' ) as $shipeach_option ) {
	delete_option( $shipeach_option );
}

delete_post_meta_by_key( '_shipeach_enabled' );
delete_post_meta_by_key( '_shipeach_rules' );

// "Per Product Shipping" instances in shipping zones, and their settings.
$shipeach_zone_methods = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $shipeach_zone_methods ) ) === $shipeach_zone_methods ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$shipeach_instances = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT instance_id FROM %i WHERE method_id = %s', $shipeach_zone_methods, 'shipeach_per_product' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $shipeach_instances as $shipeach_instance ) {
		delete_option( 'woocommerce_shipeach_per_product_' . absint( $shipeach_instance ) . '_settings' );
	}
	$wpdb->delete( $shipeach_zone_methods, array( 'method_id' => 'shipeach_per_product' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

// CSV files written by `wp shipeach rules export`.
$shipeach_uploads = wp_upload_dir( null, false );
if ( empty( $shipeach_uploads['error'] ) && ! empty( $shipeach_uploads['basedir'] ) ) {
	$shipeach_export_dir = trailingslashit( $shipeach_uploads['basedir'] ) . 'shipeach';
	if ( is_dir( $shipeach_export_dir ) ) {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->delete( $shipeach_export_dir, true, 'd' );
		}
	}
}
