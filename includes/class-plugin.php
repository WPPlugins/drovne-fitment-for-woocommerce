<?php
/**
 * Plugin bootstrap.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the plugin into WordPress.
 */
final class Plugin {

	/**
	 * Action Scheduler group of the plugin's background work.
	 */
	public const GROUP = 'drovne-fitment-for-woocommerce';

	/**
	 * Registers hooks. Only the code each request type needs is loaded.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'load_translations' ), 0 );
		add_action( 'admin_init', array( Schema::class, 'maybe_upgrade' ) );

		Settings::register();

		if ( is_admin() ) {
			Admin_Page::register();
		}

		// The module is deleted from plugins generated for WordPress only.
		if ( function_exists( 'WC' ) && class_exists( WooCommerce\Module::class ) ) {
			WooCommerce\Module::register();
		}
	}

	/**
	 * Loads the bundled translations.
	 *
	 * Language packs from translate.wordpress.org in WP_LANG_DIR win over the bundled file.
	 */
	public static function load_translations(): void {
		$locale = determine_locale();
		if ( is_readable( WP_LANG_DIR . '/plugins/drovne-fitment-for-woocommerce-' . $locale . '.mo' ) ) {
			return;
		}

		load_textdomain( 'drovne-fitment-for-woocommerce', dirname( DROVNE_FITMENT_FILE ) . '/languages/drovne-fitment-for-woocommerce-' . $locale . '.mo', $locale );
	}

	/**
	 * Stops scheduled work. Data stays until uninstall.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}
}
