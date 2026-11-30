<?php
/**
 * Product fitments.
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
 * Which product fits which model. A row with model 0 marks a universal part.
 *
 * @phpstan-type Fitment array{model_id: int, year_from: int, year_to: int, note: string}
 */
final class Fitments {

	public const UNIVERSAL = 0;

	public const CACHE_KEY = 'drovne_fitment_fitments';

	/**
	 * Changes the cache key of every cached fitment answer.
	 */
	public static function bump(): void {
		wp_cache_set_last_changed( self::CACHE_KEY );
	}

	/**
	 * Returns the fitments of a product, universal row included.
	 *
	 * @param int $product_id Product ID.
	 * @return Fitment[]
	 */
	public static function for_product( int $product_id ): array {
		global $wpdb;

		$key  = 'product:' . $product_id . ':' . wp_cache_get_last_changed( self::CACHE_KEY ) . ':' . wp_cache_get_last_changed( Models::CACHE_GROUP );
		$rows = wp_cache_get( $key, Models::CACHE_GROUP );
		if ( ! is_array( $rows ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table, cached right below.
			$found = $wpdb->get_results( $wpdb->prepare( 'SELECT model_id, year_from, year_to, note FROM %i WHERE product_id = %d ORDER BY id', Schema::fitments(), $product_id ), ARRAY_A );
			$rows  = array();
			foreach ( (array) $found as $row ) {
				$rows[] = array(
					'model_id'  => (int) $row['model_id'],
					'year_from' => (int) $row['year_from'],
					'year_to'   => (int) $row['year_to'],
					'note'      => (string) $row['note'],
				);
			}
			wp_cache_set( $key, $rows, Models::CACHE_GROUP );
		}

		return $rows;
	}

	/**
	 * Tells whether a product is marked as universal.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function is_universal( int $product_id ): bool {
		foreach ( self::for_product( $product_id ) as $row ) {
			if ( self::UNIVERSAL === $row['model_id'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Tells whether a product fits a model in a year. Year 0 means any year.
	 *
	 * @param int $product_id Product ID.
	 * @param int $model_id Model ID.
	 * @param int $year       Year, or 0.
	 */
	public static function fits( int $product_id, int $model_id, int $year ): bool {
		foreach ( self::for_product( $product_id ) as $row ) {
			if ( self::UNIVERSAL === $row['model_id'] ) {
				return true;
			}
			if ( $row['model_id'] === $model_id && self::year_matches( $row, $year ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Tells whether a fitment covers a year. Year 0 means any year.
	 *
	 * @param array{year_from: int, year_to: int} $row  Fitment.
	 * @param int                                 $year Year, or 0.
	 */
	public static function year_matches( array $row, int $year ): bool {
		if ( 0 === $year ) {
			return true;
		}

		return ( 0 === $row['year_from'] || $row['year_from'] <= $year ) && ( 0 === $row['year_to'] || $row['year_to'] >= $year );
	}

	/**
	 * Replaces the fitments of a product.
	 *
	 * @param int       $product_id Product ID.
	 * @param Fitment[] $rows       Fitments; models that do not exist are skipped.
	 * @param bool      $universal  Mark the product as universal.
	 */
	public static function replace( int $product_id, array $rows, bool $universal ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d', Schema::fitments(), $product_id ) );

		if ( $universal ) {
			self::add( $product_id, self::UNIVERSAL, 0, 0, '' );
		}

		$known = Models::get_many( array_column( $rows, 'model_id' ) );
		foreach ( $rows as $row ) {
			if ( isset( $known[ $row['model_id'] ] ) ) {
				self::add( $product_id, $row['model_id'], $row['year_from'], $row['year_to'], $row['note'] );
			}
		}

		self::bump();
	}

	/**
	 * Adds one fitment, or changes the note of the same fitment.
	 *
	 * @param int    $product_id Product ID.
	 * @param int    $model_id Model ID, or 0 for universal.
	 * @param int    $year_from  First year, 0 when open.
	 * @param int    $year_to    Last year, 0 when open.
	 * @param string $note       Short note.
	 */
	public static function add( int $product_id, int $model_id, int $year_from, int $year_to, string $note ): void {
		global $wpdb;

		list( $year_from, $year_to ) = Models::order_years( Models::clean_year( $year_from ), Models::clean_year( $year_to ) );
		$note                        = mb_substr( sanitize_text_field( $note ), 0, 190 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; callers bump the cache.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (product_id, model_id, year_from, year_to, note) VALUES (%d, %d, %d, %d, %s) ON DUPLICATE KEY UPDATE note = VALUES(note)',
				Schema::fitments(),
				$product_id,
				$model_id,
				$year_from,
				$year_to,
				$note
			)
		);
	}

	/**
	 * Removes the rows of a product for a model. With years, only the row with those years.
	 *
	 * @param int $product_id Product ID.
	 * @param int $model_id   Model ID.
	 * @param int $year_from  First year, or 0 for any row of the model.
	 * @param int $year_to    Last year, or 0.
	 */
	public static function remove( int $product_id, int $model_id, int $year_from = 0, int $year_to = 0 ): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; callers bump the cache.
		if ( $year_from || $year_to ) {
			list( $year_from, $year_to ) = Models::order_years( Models::clean_year( $year_from ), Models::clean_year( $year_to ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d AND model_id = %d AND year_from = %d AND year_to = %d', Schema::fitments(), $product_id, $model_id, $year_from, $year_to ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d AND model_id = %d', Schema::fitments(), $product_id, $model_id ) );
		}
		// phpcs:enable
	}

	/**
	 * Deletes the fitments of some products.
	 *
	 * @param int[] $product_ids    Product IDs.
	 * @param bool  $keep_universal Keep the universal switch of the products.
	 */
	public static function delete_products( array $product_ids, bool $keep_universal = false ): void {
		global $wpdb;

		foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $product_ids ) ) ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table; one %d placeholder per ID.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE model_id >= %d AND product_id IN ($placeholders)", Schema::fitments(), $keep_universal ? 1 : 0, ...$chunk ) );
		}
		self::bump();
	}

	/**
	 * Copies the fitments of one product to another.
	 *
	 * @param int $from Source product ID.
	 * @param int $to   Target product ID.
	 */
	public static function copy( int $from, int $to ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (product_id, model_id, year_from, year_to, note) SELECT %d, model_id, year_from, year_to, note FROM %i WHERE product_id = %d',
				Schema::fitments(),
				$to,
				Schema::fitments(),
				$from
			)
		);
		self::bump();
	}

	/**
	 * SQL condition on a product ID column that keeps the products fitting a model, universal ones included.
	 *
	 * @param string $column     Qualified ID column, such as wp_posts.ID. Never user input.
	 * @param int    $model_id Model ID.
	 * @param int    $year       Year, or 0 for any year.
	 */
	public static function sql_condition( string $column, int $model_id, int $year ): string {
		global $wpdb;

		if ( $year ) {
			return $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a column name from core, never input.
				"{$column} IN (SELECT drovne_fitment.product_id FROM %i drovne_fitment WHERE drovne_fitment.model_id = 0 OR (drovne_fitment.model_id = %d AND (drovne_fitment.year_from = 0 OR drovne_fitment.year_from <= %d) AND (drovne_fitment.year_to = 0 OR drovne_fitment.year_to >= %d)))",
				Schema::fitments(),
				$model_id,
				$year,
				$year
			);
		}

		return $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a column name from core, never input.
			"{$column} IN (SELECT drovne_fitment.product_id FROM %i drovne_fitment WHERE drovne_fitment.model_id IN (0, %d))",
			Schema::fitments(),
			$model_id
		);
	}

	/**
	 * Figures for the admin page.
	 *
	 * @return array{products: int, universal: int}
	 */
	public static function stats(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, admin screen only.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(DISTINCT product_id) AS products, COUNT(DISTINCT CASE WHEN model_id = 0 THEN product_id END) AS universal FROM %i', Schema::fitments() ), ARRAY_A );

		return array(
			'products'  => (int) ( $row['products'] ?? 0 ),
			'universal' => (int) ( $row['universal'] ?? 0 ),
		);
	}
}
