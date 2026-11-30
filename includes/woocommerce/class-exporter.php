<?php
/**
 * CSV export.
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
 * Writes compatibility, codes and the model list in the format the import reads, so a file can go out,
 * be edited and come back.
 */
final class Exporter {

	private const CHUNK = 2000;

	/**
	 * Header of a kind of file. Compatibility and model files have one column per level in use.
	 *
	 * @param string $type fitments, codes or models.
	 * @return string[]
	 */
	public static function headers( string $type ): array {
		if ( Importer::TYPE_CODES === $type ) {
			return array( 'sku', 'product_id', 'type', 'brand', 'code' );
		}
		if ( Importer::TYPE_MODELS === $type ) {
			return array_merge( Importer::level_fields(), array( 'year_from', 'year_to', 'ktype' ) );
		}

		return array_merge( array( 'sku', 'product_id' ), Importer::level_fields(), array( 'ktype', 'year_from', 'year_to', 'note' ) );
	}

	/**
	 * Writes every row of a kind to a stream.
	 *
	 * @param resource $stream    Open stream.
	 * @param string   $type      fitments, codes or models.
	 * @param string   $delimiter Delimiter.
	 */
	public static function write( $stream, string $type, string $delimiter ): void {
		global $wpdb;

		$type = in_array( $type, Importer::types(), true ) ? $type : Importer::TYPE_FITMENTS;
		Csv::write( $stream, self::headers( $type ), $delimiter );

		$levels = count( Importer::level_fields() );
		$last   = 0;
		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read in chunks.
			if ( Importer::TYPE_CODES === $type ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, product_id, kind, brand, code FROM %i WHERE id > %d ORDER BY id LIMIT %d', Schema::codes(), $last, self::CHUNK ), ARRAY_A );
			} elseif ( Importer::TYPE_MODELS === $type ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d ORDER BY id LIMIT %d', Schema::models(), $last, self::CHUNK ), ARRAY_A );
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, product_id, model_id, year_from, year_to, note FROM %i WHERE id > %d ORDER BY id LIMIT %d', Schema::fitments(), $last, self::CHUNK ), ARRAY_A );
			}
			// phpcs:enable
			$rows = (array) $rows;
			if ( ! $rows ) {
				break;
			}

			if ( Importer::TYPE_MODELS === $type ) {
				foreach ( Models::get_many( array_map( 'intval', array_column( $rows, 'id' ) ) ) as $model ) {
					$cells   = array_pad( array_slice( $model['names'], 0, $levels ), $levels, '' );
					$cells[] = $model['year_from'] ? (string) $model['year_from'] : '';
					$cells[] = $model['year_to'] ? (string) $model['year_to'] : '';
					$cells[] = $model['ktype'] ? (string) $model['ktype'] : '';
					Csv::write( $stream, $cells, $delimiter );
				}
			} else {
				$product_ids = array_map( 'intval', array_column( $rows, 'product_id' ) );
				update_meta_cache( 'post', $product_ids );
				$models = Importer::TYPE_CODES === $type ? array() : Models::get_many( array_map( 'intval', array_column( $rows, 'model_id' ) ) );

				foreach ( $rows as $row ) {
					$product_id = (int) $row['product_id'];
					$sku        = (string) get_post_meta( $product_id, '_sku', true );

					if ( Importer::TYPE_CODES === $type ) {
						$cells = array( $sku, (string) $product_id, Codes::kind_slug( (int) $row['kind'] ), (string) $row['brand'], (string) $row['code'] );
					} elseif ( ! isset( $models[ (int) $row['model_id'] ] ) ) {
						// Universal parts are set on the product, not in the file.
						continue;
					} else {
						$model   = $models[ (int) $row['model_id'] ];
						$cells   = array_merge( array( $sku, (string) $product_id ), array_pad( array_slice( $model['names'], 0, $levels ), $levels, '' ) );
						$cells[] = $model['ktype'] ? (string) $model['ktype'] : '';
						$cells[] = (int) $row['year_from'] ? (string) $row['year_from'] : '';
						$cells[] = (int) $row['year_to'] ? (string) $row['year_to'] : '';
						$cells[] = (string) $row['note'];
					}
					Csv::write( $stream, $cells, $delimiter );
				}
			}

			$last  = (int) end( $rows )['id'];
			$count = count( $rows );
			wp_cache_flush_runtime();
		} while ( self::CHUNK === $count );
	}

	/**
	 * Writes a template with example rows.
	 *
	 * @param resource $stream    Open stream.
	 * @param string   $type      fitments, codes or models.
	 * @param string   $delimiter Delimiter.
	 */
	public static function template( $stream, string $type, string $delimiter ): void {
		$type = in_array( $type, Importer::types(), true ) ? $type : Importer::TYPE_FITMENTS;
		Csv::write( $stream, self::headers( $type ), $delimiter );

		if ( Importer::TYPE_CODES === $type ) {
			Csv::write( $stream, array( 'ABC-100', '', 'oe', 'Maker', '123456' ), $delimiter );
			Csv::write( $stream, array( 'ABC-100', '', 'equivalent', 'Other brand', 'XY-987' ), $delimiter );
			return;
		}

		$levels  = count( Importer::level_fields() );
		$samples = array(
			array( 'Maker', 'Model 125', 'Standard', 'Engine A', 'Base' ),
			array( 'Maker', 'Model 150', 'Sport', 'Engine B', 'Plus' ),
		);
		for ( $level = 6; $level <= $levels; $level++ ) {
			$samples[0][] = 'Option ' . $level . 'A';
			$samples[1][] = 'Option ' . $level . 'B';
		}
		$first  = array_slice( $samples[0], 0, $levels );
		$second = array_slice( $samples[1], 0, $levels );

		if ( Importer::TYPE_MODELS === $type ) {
			Csv::write( $stream, array_merge( $first, array( '1998', '2004', '10001' ) ), $delimiter );
			Csv::write( $stream, array_merge( $second, array( '2005', '', '' ) ), $delimiter );
			return;
		}

		Csv::write( $stream, array_merge( array( 'ABC-100', '' ), $first, array( '10001', '1998', '2004', 'Rear only' ) ), $delimiter );
		Csv::write( $stream, array_merge( array( 'ABC-100', '' ), $second, array( '', '', '', '' ) ), $delimiter );
		Csv::write( $stream, array_merge( array( 'ABC-200', '' ), array_fill( 0, $levels, '' ), array( '10001', '', '', '' ) ), $delimiter );
	}
}
