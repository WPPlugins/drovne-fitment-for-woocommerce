<?php
/**
 * Removes plugin data on uninstall when the shop owner opted in.
 *
 * @package Drovne\Fitment
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the data of the current site if its settings ask for that.
 */
function drovne_fitment_uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'drovne_fitment_settings', array() );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'models', 'model_levels', 'fitments', 'codes', 'import_rows' ) as $drovne_fitment_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables has no API.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'drovne_fitment_' . $drovne_fitment_table ) );
	}

	$drovne_fitment_page = (int) get_option( 'drovne_fitment_models_page', 0 );
	if ( $drovne_fitment_page ) {
		wp_delete_post( $drovne_fitment_page, true );
	}
	delete_option( 'drovne_fitment_models_page' );
	delete_option( 'drovne_fitment_flush_rules' );
	delete_option( 'drovne_fitment_settings' );
	delete_option( 'drovne_fitment_import' );
	delete_option( 'drovne_fitment_db_version' );
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'drovne-fitment-for-woocommerce' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $drovne_fitment_site_id ) {
		switch_to_blog( $drovne_fitment_site_id );
		drovne_fitment_uninstall_site();
		restore_current_blog();
	}
} else {
	drovne_fitment_uninstall_site();
}
