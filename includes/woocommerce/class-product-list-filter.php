<?php
/**
 * Product list filtered by model.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Admin_Page;
use Drovne\Fitment\Models;
use Drovne\Fitment\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets Products > All Products show only the products that fit one model: the link behind the product count
 * of each model in WooCommerce > Fitment.
 */
final class Product_List_Filter {

	public const PARAM = 'drovne_fitment_model_id';

	public const QUERY_VAR = 'drovne_fitment_admin_model';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( self::class, 'mark_query' ) );
		add_filter( 'posts_where', array( self::class, 'where' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Address of the product list filtered by a model.
	 *
	 * @param int $model_id Model ID.
	 */
	public static function url( int $model_id ): string {
		return add_query_arg(
			array(
				'post_type' => 'product',
				self::PARAM => $model_id,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Model asked for in the address, or 0.
	 */
	public static function requested(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only filter of a list the user can already see.
		return isset( $_GET[ self::PARAM ] ) ? absint( $_GET[ self::PARAM ] ) : 0;
	}

	/**
	 * Marks the main query of the product list.
	 *
	 * @param mixed $query Query.
	 */
	public static function mark_query( $query ): void {
		if ( ! $query instanceof \WP_Query || ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}

		$model_id = self::requested();
		if ( $model_id ) {
			$query->set( self::QUERY_VAR, $model_id );
		}
	}

	/**
	 * Keeps the products with a fitment row for the model.
	 *
	 * @param mixed $where WHERE clause.
	 * @param mixed $query Query.
	 */
	public static function where( $where, $query ): string {
		global $wpdb;

		$where = (string) $where;
		if ( ! $query instanceof \WP_Query ) {
			return $where;
		}

		$model_id = (int) $query->get( self::QUERY_VAR );
		if ( ! $model_id ) {
			return $where;
		}

		return $where . $wpdb->prepare( ' AND %i.ID IN (SELECT product_id FROM %i WHERE model_id = %d)', $wpdb->posts, Schema::fitments(), $model_id );
	}

	/**
	 * Says above the list which model filters it, with a way back.
	 */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}

		$model_id = self::requested();
		if ( ! $model_id ) {
			return;
		}

		$model = Models::get( $model_id );
		$text  = $model
			/* translators: %s: model name. */
			? sprintf( __( 'Showing the products that fit %s.', 'drovne-fitment-for-woocommerce' ), Models::name( $model ) )
			: __( 'This model no longer exists.', 'drovne-fitment-for-woocommerce' );

		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a> &middot; <a href="%4$s">%5$s</a></p></div>',
			esc_html( $text ),
			esc_url( remove_query_arg( array( self::PARAM, 'paged' ) ) ),
			esc_html__( 'Show all products', 'drovne-fitment-for-woocommerce' ),
			esc_url( Admin_Page::url() ),
			esc_html__( 'Back to models', 'drovne-fitment-for-woocommerce' )
		);
	}
}
