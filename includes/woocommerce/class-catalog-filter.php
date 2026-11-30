<?php
/**
 * Catalog filter.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Models;
use Drovne\Fitment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Narrows product lists to the chosen model: shop, category, tag and attribute pages, product searches and
 * Product Collection blocks that inherit the page query.
 */
final class Catalog_Filter {

	public const QUERY_VAR = 'drovne_fitment_filter';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( self::class, 'mark_main_query' ) );
		add_filter( 'query_loop_block_query_vars', array( self::class, 'mark_block_query' ), 20, 2 );
		add_filter( 'posts_where', array( self::class, 'where' ), 10, 2 );
	}

	/**
	 * Marks the shop, product category, tag and attribute pages and product searches.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function mark_main_query( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( self::is_product_listing( $query ) ) {
			$query->set( self::QUERY_VAR, 1 );
		}
	}

	/**
	 * Marks Product Collection blocks that inherit the page query, as block themes use on catalog pages.
	 *
	 * @param mixed $vars  Query vars built for the block.
	 * @param mixed $block Block.
	 * @return array<string, mixed>
	 */
	public static function mark_block_query( $vars, $block ): array {
		$vars = is_array( $vars ) ? $vars : array();
		if ( ! $block instanceof \WP_Block ) {
			return $vars;
		}

		$query = $block->context['query'] ?? array();
		if ( is_array( $query ) && ! empty( $query['inherit'] ) && isset( $query['isProductCollectionBlock'] ) ) {
			global $wp_query;
			if ( $wp_query instanceof \WP_Query && self::is_product_listing( $wp_query ) ) {
				$vars[ self::QUERY_VAR ] = 1;
			}
		}

		return $vars;
	}

	/**
	 * Adds the model condition to marked queries.
	 *
	 * @param mixed $where WHERE clause.
	 * @param mixed $query Query.
	 */
	public static function where( $where, $query ): string {
		global $wpdb;

		$where = (string) $where;
		if ( ! $query instanceof \WP_Query || ! $query->get( self::QUERY_VAR ) || ! Selection::filtering() ) {
			return $where;
		}

		$choice = Selection::current();
		if ( null === $choice ) {
			return $where;
		}

		return $where . ' AND ' . Fitments::sql_condition( $wpdb->posts . '.ID', $choice['model']['id'], $choice['year'] );
	}

	/**
	 * Tells whether a query is a product listing of the shop.
	 *
	 * @param \WP_Query $query Query.
	 */
	private static function is_product_listing( \WP_Query $query ): bool {
		if ( $query->is_post_type_archive( 'product' ) || $query->is_tax( get_object_taxonomies( 'product' ) ) ) {
			return true;
		}

		return $query->is_search() && 'product' === $query->get( 'post_type' );
	}
}
