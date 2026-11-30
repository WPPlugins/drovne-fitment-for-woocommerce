<?php
/**
 * WooCommerce features.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects the WooCommerce features to their hooks.
 */
final class Module {

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_filter( 'drovne_fitment_admin_capability', array( self::class, 'admin_capability' ) );
		add_filter( 'drovne_fitment_admin_parent', array( self::class, 'admin_parent' ) );
		add_action( 'deleted_post', array( self::class, 'product_deleted' ), 10, 2 );
		add_action( 'woocommerce_product_duplicate', array( self::class, 'product_duplicated' ), 10, 2 );

		Rest_Controller::register();
		Importer::register();
		Code_Search::register();
		Finder::register();
		Catalog_Filter::register();
		Privacy::register();
		Model_Pages::register();

		if ( is_admin() ) {
			Product_Box::register();
			Product_List_Filter::register();
		} else {
			Selection::register();
			Storefront::register();
		}
	}

	/**
	 * Shop managers use the page.
	 */
	public static function admin_capability(): string {
		return 'manage_woocommerce';
	}

	/**
	 * The page lives under the WooCommerce menu.
	 */
	public static function admin_parent(): string {
		return 'woocommerce';
	}

	/**
	 * Removes the rows of a product deleted for good.
	 *
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post.
	 */
	public static function product_deleted( $post_id, $post = null ): void {
		if ( $post instanceof \WP_Post && 'product' === $post->post_type ) {
			Fitments::delete_products( array( (int) $post_id ) );
			Codes::delete_products( array( (int) $post_id ) );
		}
	}

	/**
	 * Gives a duplicated product the compatibility and codes of the original.
	 *
	 * @param mixed $duplicate New product.
	 * @param mixed $product   Original product.
	 */
	public static function product_duplicated( $duplicate, $product ): void {
		if ( $duplicate instanceof \WC_Product && $product instanceof \WC_Product ) {
			Fitments::copy( $product->get_id(), $duplicate->get_id() );
			Codes::copy( $product->get_id(), $duplicate->get_id() );
		}
	}
}
