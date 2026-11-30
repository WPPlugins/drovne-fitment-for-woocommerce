<?php
/**
 * Error logging.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logs errors only, and only fixed messages with integer context, so no secret or personal data can reach the log.
 */
final class Logger {

	public const SOURCE = 'drovne-fitment-for-woocommerce';

	/**
	 * Logs an error through the WooCommerce logger.
	 *
	 * @param string            $message Fixed message, without values from users or the database.
	 * @param array<string,int> $context Integer identifiers such as an order ID.
	 */
	public static function error( string $message, array $context = array() ): void {
		$context = array_filter( $context, 'is_int' );

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $message, array_merge( $context, array( 'source' => self::SOURCE ) ) );
			return;
		}

		/**
		 * Fires on an error when the WooCommerce logger is not available.
		 *
		 * @param string            $message Fixed message.
		 * @param array<string,int> $context Integer identifiers.
		 */
		do_action( 'drovne_fitment_log_error', $message, $context );
	}
}
