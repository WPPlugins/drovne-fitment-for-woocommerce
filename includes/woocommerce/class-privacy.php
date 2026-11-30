<?php
/**
 * Privacy policy text.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Suggests the privacy policy paragraph about the model cookie. The plugin stores no personal data.
 */
final class Privacy {

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/**
	 * Adds the suggested text to Settings > Privacy.
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$text = '<p class="privacy-policy-tutorial">' . esc_html__( 'DROVNE Fitment for WooCommerce stores no personal data on the server and contacts no outside service. Review this suggested text before you use it.', 'drovne-fitment-for-woocommerce' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'drovne-fitment-for-woocommerce' ) . ' </strong>'
			. esc_html__( 'When you choose a model in our shop, your browser keeps it, the chosen year and up to two models you chose before in a cookie named drovne_fitment_model for up to 90 days, so we can show the parts that fit and let you pick them again. The cookie holds no personal data and is not sent to anyone else. You can remove your choice with the "Remove" link next to it.', 'drovne-fitment-for-woocommerce' ) . '</p>';

		wp_add_privacy_policy_content( 'DROVNE Fitment for WooCommerce', wp_kses_post( $text ) );
	}
}
