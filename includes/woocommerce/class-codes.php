<?php
/**
 * Reference codes.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Models;
use Drovne\Fitment\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Original (OE) and equivalent codes of a product, searchable in any spelling.
 *
 * @phpstan-type Code array{kind: int, brand: string, code: string}
 */
final class Codes {

	public const ORIGINAL   = 1;
	public const EQUIVALENT = 2;

	/**
	 * Shortest search text that is looked up as a code.
	 */
	public const MIN_SEARCH = 3;

	/**
	 * From this length a search also finds codes that start with the text.
	 */
	public const MIN_PREFIX = 5;

	private const CACHE_KEY = 'drovne_fitment_codes';

	/**
	 * Reduces a code to letters and digits in capitals: "12.345-67 a" becomes "1234567A".
	 *
	 * @param string $code Code as written.
	 */
	public static function normalize( string $code ): string {
		$code = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $code );

		return mb_substr( mb_strtoupper( $code ), 0, 64 );
	}

	/**
	 * Reads a kind from its stored number or from a CSV word.
	 *
	 * @param mixed $value 1, 2, "oe", "original", "equivalent"...
	 * @return int 0 when unknown.
	 */
	public static function kind( $value ): int {
		$value = strtolower( trim( is_scalar( $value ) ? (string) $value : '' ) );
		if ( in_array( $value, array( '1', 'oe', 'oem', 'original', 'originale' ), true ) ) {
			return self::ORIGINAL;
		}
		if ( in_array( $value, array( '2', 'eq', 'equivalent', 'equivalente', 'aftermarket' ), true ) ) {
			return self::EQUIVALENT;
		}

		return 0;
	}

	/**
	 * Word used in the CSV for a kind.
	 *
	 * @param int $kind Kind.
	 */
	public static function kind_slug( int $kind ): string {
		return self::EQUIVALENT === $kind ? 'equivalent' : 'oe';
	}

	/**
	 * Label shown to people for a kind.
	 *
	 * @param int $kind Kind.
	 */
	public static function kind_label( int $kind ): string {
		return self::EQUIVALENT === $kind ? __( 'Equivalent', 'drovne-fitment-for-woocommerce' ) : __( 'Original (OE)', 'drovne-fitment-for-woocommerce' );
	}

	/**
	 * Returns the codes of a product, originals first.
	 *
	 * @param int $product_id Product ID.
	 * @return Code[]
	 */
	public static function for_product( int $product_id ): array {
		global $wpdb;

		$key   = 'codes:' . $product_id . ':' . wp_cache_get_last_changed( self::CACHE_KEY );
		$codes = wp_cache_get( $key, Models::CACHE_GROUP );
		if ( ! is_array( $codes ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table, cached right below.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, brand, code FROM %i WHERE product_id = %d ORDER BY kind, brand, code', Schema::codes(), $product_id ), ARRAY_A );
			$codes = array();
			foreach ( (array) $rows as $row ) {
				$codes[] = array(
					'kind'  => (int) $row['kind'],
					'brand' => (string) $row['brand'],
					'code'  => (string) $row['code'],
				);
			}
			wp_cache_set( $key, $codes, Models::CACHE_GROUP );
		}

		return $codes;
	}

	/**
	 * Replaces the codes of a product.
	 *
	 * @param int    $product_id Product ID.
	 * @param Code[] $codes      Codes; empty ones are skipped.
	 */
	public static function replace( int $product_id, array $codes ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d', Schema::codes(), $product_id ) );
		foreach ( $codes as $code ) {
			self::add( $product_id, $code['kind'], $code['brand'], $code['code'] );
		}
		self::bump();
	}

	/**
	 * Adds one code, or changes the kind and brand of the same code.
	 *
	 * @param int    $product_id Product ID.
	 * @param int    $kind       Kind.
	 * @param string $brand      Brand, such as the model maker.
	 * @param string $code       Code as written.
	 * @return bool False when the code is empty.
	 */
	public static function add( int $product_id, int $kind, string $brand, string $code ): bool {
		global $wpdb;

		$code = mb_substr( trim( sanitize_text_field( $code ) ), 0, 64 );
		$key  = self::normalize( $code );
		if ( '' === $key ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; callers bump the cache.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (product_id, kind, brand, code, code_key) VALUES (%d, %d, %s, %s, %s) ON DUPLICATE KEY UPDATE kind = VALUES(kind), brand = VALUES(brand), code = VALUES(code)',
				Schema::codes(),
				$product_id,
				self::EQUIVALENT === $kind ? self::EQUIVALENT : self::ORIGINAL,
				Models::clean_name( $brand, 100 ),
				$code,
				$key
			)
		);

		return true;
	}

	/**
	 * Removes one code of a product, written in any form.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $code       Code as written.
	 */
	public static function remove( int $product_id, string $code ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; callers bump the cache.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d AND code_key = %s', Schema::codes(), $product_id, self::normalize( $code ) ) );
	}

	/**
	 * Deletes the codes of some products.
	 *
	 * @param int[] $product_ids Product IDs.
	 */
	public static function delete_products( array $product_ids ): void {
		global $wpdb;

		foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $product_ids ) ) ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table; one %d placeholder per ID.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE product_id IN ($placeholders)", Schema::codes(), ...$chunk ) );
		}
		self::bump();
	}

	/**
	 * Copies the codes of one product to another.
	 *
	 * @param int $from Source product ID.
	 * @param int $to   Target product ID.
	 */
	public static function copy( int $from, int $to ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (product_id, kind, brand, code, code_key) SELECT %d, kind, brand, code, code_key FROM %i WHERE product_id = %d',
				Schema::codes(),
				$to,
				Schema::codes(),
				$from
			)
		);
		self::bump();
	}

	/**
	 * Finds the products that carry a code. Exact matches come first; from MIN_PREFIX characters, codes that start with the text follow.
	 *
	 * @param string $text  Search text.
	 * @param int    $limit Most products returned.
	 * @return array{ids: int[], exact: int[], key: string}
	 */
	public static function search( string $text, int $limit = 500 ): array {
		global $wpdb;

		$key  = self::normalize( $text );
		$none = array(
			'ids'   => array(),
			'exact' => array(),
			'key'   => $key,
		);
		// A code has at least one digit: plain words are left to the normal search.
		if ( mb_strlen( $key ) < self::MIN_SEARCH || ! preg_match( '/\p{N}/u', $key ) ) {
			return $none;
		}

		$cache = 'search:' . md5( $key ) . ':' . $limit . ':' . wp_cache_get_last_changed( self::CACHE_KEY );
		$found = wp_cache_get( $cache, Models::CACHE_GROUP );
		if ( is_array( $found ) && isset( $found['ids'], $found['exact'], $found['key'] ) ) {
			/**
			 * The cached answer, written below in this shape.
			 *
			 * @var array{ids: int[], exact: int[], key: string} $found
			 */
			return $found;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table, cached below.
		$exact = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT product_id FROM %i WHERE code_key = %s LIMIT %d', Schema::codes(), $key, $limit ) ) );
		$ids   = $exact;
		if ( mb_strlen( $key ) >= self::MIN_PREFIX && count( $ids ) < $limit ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table, cached below.
			$prefix = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT product_id FROM %i WHERE code_key LIKE %s LIMIT %d', Schema::codes(), $wpdb->esc_like( $key ) . '%', $limit ) );
			$ids    = array_slice( array_values( array_unique( array_merge( $ids, array_map( 'intval', (array) $prefix ) ) ) ), 0, $limit );
		}

		$found = array(
			'ids'   => $ids,
			'exact' => $exact,
			'key'   => $key,
		);
		wp_cache_set( $cache, $found, Models::CACHE_GROUP );

		return $found;
	}

	/**
	 * Counts codes.
	 */
	public static function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, admin screen only.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::codes() ) );
	}

	/**
	 * Changes the cache key of every cached code answer.
	 */
	public static function bump(): void {
		wp_cache_set_last_changed( self::CACHE_KEY );
	}
}
