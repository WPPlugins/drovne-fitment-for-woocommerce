<?php
/**
 * Search by reference code.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets the shop search and the admin product list find products by their codes, written in any form:
 * "12.345-67", "12 345 67" and "1234567" are the same code. Products found by code are added to the
 * ones the text search finds, and exact matches come first in a search sorted by relevance.
 */
final class Code_Search {

	/**
	 * Products found by code in this request's main search.
	 *
	 * @var array{ids: int[], exact: int[], key: string}|null
	 */
	private static ?array $match = null;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_filter( 'posts_search', array( self::class, 'search' ), 10, 2 );
		add_filter( 'posts_search_orderby', array( self::class, 'search_orderby' ), 10, 2 );
	}

	/**
	 * Adds the products that carry the searched code.
	 *
	 * @param mixed $search WHERE clause of the search.
	 * @param mixed $query  Query.
	 */
	public static function search( $search, $query ): string {
		global $wpdb;

		$search = (string) $search;
		if ( '' === $search || ! $query instanceof \WP_Query || ! $query->is_search() || ! Settings::on( 'code_search' ) || ! self::searches_products( $query ) ) {
			return $search;
		}

		$match = Codes::search( (string) $query->get( 's' ) );
		if ( $query->is_main_query() ) {
			self::$match = $match;
		}
		if ( ! $match['ids'] ) {
			return $search;
		}

		$ids = implode( ',', array_map( 'intval', $match['ids'] ) );
		// Core starts the clause with " AND ": keep the text search and add the products found by code as an alternative.
		$text = (string) preg_replace( '/^\s*AND\s+/', '', $search );

		return " AND ( {$wpdb->posts}.ID IN ({$ids}) OR ( {$text} ) ) ";
	}

	/**
	 * Lists exact code matches first in a search sorted by relevance.
	 *
	 * @param mixed $orderby ORDER BY for the search.
	 * @param mixed $query   Query.
	 */
	public static function search_orderby( $orderby, $query ): string {
		global $wpdb;

		$orderby = (string) $orderby;
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() || null === self::$match || ! self::$match['exact'] ) {
			return $orderby;
		}

		$ids   = implode( ',', array_map( 'intval', self::$match['exact'] ) );
		$first = "CASE WHEN {$wpdb->posts}.ID IN ({$ids}) THEN 0 ELSE 1 END";

		return '' === $orderby ? $first : $first . ', ' . $orderby;
	}

	/**
	 * Products found by code in this request's main search, for the banner.
	 *
	 * @return array{ids: int[], exact: int[], key: string}|null
	 */
	public static function match(): ?array {
		return self::$match;
	}

	/**
	 * Forgets the match, between tests.
	 */
	public static function reset(): void {
		self::$match = null;
	}

	/**
	 * Tells whether a search can return products: in the dashboard only the product list, on the site any search that includes products.
	 *
	 * @param \WP_Query $query Query.
	 */
	private static function searches_products( \WP_Query $query ): bool {
		$types = $query->get( 'post_type' );
		if ( is_admin() ) {
			return 'product' === $types;
		}
		if ( '' === $types || 'any' === $types || array() === $types ) {
			return true;
		}

		return in_array( 'product', (array) $types, true );
	}
}
