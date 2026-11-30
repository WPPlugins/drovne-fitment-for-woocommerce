<?php
/**
 * CSV import.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Logger;
use Drovne\Fitment\Models;
use Drovne\Fitment\Plugin;
use Drovne\Fitment\Schema;
use Drovne\Fitment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two steps: the preview reads and checks the file and stages the good rows; applying writes them in batches.
 *
 * Three kinds of file: compatibility (product, model, years, note), reference codes (product, type, brand,
 * code) and the model list (names, years, K-Type). A model in a compatibility file is named by its levels,
 * by its K-Type number, or by both.
 *
 * Three modes: add to what is there, replace what the products named in the file have, or remove the rows
 * of the file. Nothing outside the file is touched. One import at a time. Batches are idempotent, so a
 * batch cut short by the host is simply run again.
 *
 * @phpstan-type ImportState array{status: string, type: string, mode: string, file: string, read: int, ready: int, done: int, cursor: int, products: int, missing: int, missing_skus: string[], new_models: int, errors: array<int, array{line: int, message: string}>, error_count: int, finished: int}
 */
final class Importer {

	public const OPTION = 'drovne_fitment_import';
	public const ACTION = 'drovne_fitment_import_batch';

	public const TYPE_FITMENTS = 'fitments';
	public const TYPE_CODES    = 'codes';
	public const TYPE_MODELS   = 'models';

	public const MODE_ADD     = 'add';
	public const MODE_REPLACE = 'replace';
	public const MODE_REMOVE  = 'remove';

	/**
	 * Rows written by one background batch.
	 */
	public const BATCH = 1000;

	/**
	 * Up to this many rows, applying runs in the same request.
	 */
	public const INLINE_LIMIT = 2000;

	private const LISTED = 20;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( self::ACTION, array( self::class, 'run_batch' ) );
	}

	/**
	 * Kinds of file, in the order the page lists them.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		return array( self::TYPE_FITMENTS, self::TYPE_CODES, self::TYPE_MODELS );
	}

	/**
	 * Returns the import state.
	 *
	 * @return ImportState
	 */
	public static function state(): array {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = array(
			'status'       => 'none',
			'type'         => self::TYPE_FITMENTS,
			'mode'         => self::MODE_ADD,
			'file'         => '',
			'read'         => 0,
			'ready'        => 0,
			'done'         => 0,
			'cursor'       => 0,
			'products'     => 0,
			'missing'      => 0,
			'missing_skus' => array(),
			'new_models'   => 0,
			'errors'       => array(),
			'error_count'  => 0,
			'finished'     => 0,
		);

		/**
		 * The state in its final shape.
		 *
		 * @var ImportState
		 */
		return array_merge( $defaults, array_intersect_key( $stored, $defaults ) );
	}

	/**
	 * Saves the import state.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private static function save_state( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Tells whether an import is being written.
	 */
	public static function busy(): bool {
		return 'running' === self::state()['status'];
	}

	/**
	 * Reads a file, checks every row and stages the good ones.
	 *
	 * @param string $path File path.
	 * @param string $type fitments, codes or models.
	 * @param string $mode add, replace or remove. A model list has no replace: it is read as add.
	 * @param string $name File name shown to the user.
	 * @return string Error message, or '' when the preview is ready.
	 */
	public static function preview( string $path, string $type, string $mode, string $name ): string {
		if ( self::busy() ) {
			return __( 'An import is still running. Wait for it to finish.', 'drovne-fitment-for-woocommerce' );
		}

		$type = in_array( $type, self::types(), true ) ? $type : self::TYPE_FITMENTS;
		$mode = in_array( $mode, array( self::MODE_REPLACE, self::MODE_REMOVE ), true ) ? $mode : self::MODE_ADD;
		if ( self::TYPE_MODELS === $type && self::MODE_REPLACE === $mode ) {
			$mode = self::MODE_ADD;
		}

		$csv = Csv::read( $path );
		if ( '' !== $csv['error'] ) {
			return $csv['error'];
		}

		$missing_columns = self::missing_columns( $type, array_keys( $csv['columns'] ) );
		if ( $missing_columns ) {
			return sprintf(
				/* translators: %s: list of column names. */
				__( 'Missing columns: %s. Check the header row against the template.', 'drovne-fitment-for-woocommerce' ),
				implode( ', ', $missing_columns )
			);
		}

		self::clear_staging();

		$products     = self::TYPE_MODELS === $type ? array() : self::resolve_products( $csv['rows'] );
		$errors       = array();
		$error_count  = 0;
		$missing_skus = array();
		$missing      = 0;
		$new          = array();
		$staged       = array();
		$product_ids  = array();
		$ready        = 0;

		foreach ( $csv['rows'] as $line => $row ) {
			$product_id = 0;
			if ( self::TYPE_MODELS !== $type ) {
				$product_id = $products[ self::product_key( $row ) ] ?? 0;
				if ( ! $product_id ) {
					++$missing;
					$label = '' !== ( $row['sku'] ?? '' ) ? (string) $row['sku'] : '#' . ( $row['product_id'] ?? '' );
					if ( count( $missing_skus ) < self::LISTED && ! in_array( $label, $missing_skus, true ) ) {
						$missing_skus[] = $label;
					}
					continue;
				}
			}

			$checked = self::TYPE_CODES === $type ? self::check_code( $row ) : self::check_model_row( $row, self::MODE_REMOVE !== $mode );
			if ( is_string( $checked ) ) {
				++$error_count;
				if ( count( $errors ) < self::LISTED ) {
					$errors[] = array(
						'line'    => (int) $line,
						'message' => $checked,
					);
				}
				continue;
			}

			if ( isset( $checked['names'] ) && self::MODE_REMOVE !== $mode && $checked['names'] && ! self::known_model( $checked, self::TYPE_MODELS === $type ) ) {
				$new[ Models::path( $checked['names'] ) ] = true;
			}
			if ( $product_id ) {
				$product_ids[ $product_id ] = true;
			}
			$staged[] = array( (int) $line, $product_id, (string) wp_json_encode( $checked ) );
			++$ready;

			if ( count( $staged ) >= 500 ) {
				self::insert_staged( $staged );
				$staged = array();
			}
		}
		self::insert_staged( $staged );

		self::save_state(
			array(
				'status'       => 'preview',
				'type'         => $type,
				'mode'         => $mode,
				'file'         => sanitize_file_name( $name ),
				'read'         => count( $csv['rows'] ),
				'ready'        => $ready,
				'done'         => 0,
				'cursor'       => 0,
				'products'     => count( $product_ids ),
				'missing'      => $missing,
				'missing_skus' => $missing_skus,
				'new_models'   => count( $new ),
				'errors'       => $errors,
				'error_count'  => $error_count,
				'finished'     => 0,
			)
		);

		return '';
	}

	/**
	 * Starts writing the staged rows. Small imports finish in this request, larger ones go to Action Scheduler.
	 */
	public static function apply(): void {
		$state = self::state();
		if ( 'preview' !== $state['status'] ) {
			return;
		}

		if ( self::MODE_REPLACE === $state['mode'] ) {
			$ids = self::staged_products();
			if ( self::TYPE_CODES === $state['type'] ) {
				Codes::delete_products( $ids );
			} else {
				// The universal switch is set on the product, not in the file: it stays.
				Fitments::delete_products( $ids, true );
			}
		}

		$state['status'] = 'running';
		self::save_state( $state );

		if ( $state['ready'] <= self::INLINE_LIMIT ) {
			while ( self::busy() ) {
				self::run_batch();
			}
			return;
		}

		self::schedule();
	}

	/**
	 * Writes the next batch, then schedules the following one or finishes.
	 */
	public static function run_batch(): void {
		global $wpdb;

		$state = self::state();
		if ( 'running' !== $state['status'] ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own staging table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, line, product_id, payload FROM %i WHERE id > %d ORDER BY id LIMIT %d', Schema::import_rows(), $state['cursor'], self::BATCH ), ARRAY_A );

		$models = array();
		foreach ( $rows as $row ) {
			$data = json_decode( (string) $row['payload'], true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$product_id = (int) $row['product_id'];

			if ( self::TYPE_CODES === $state['type'] ) {
				if ( self::MODE_REMOVE === $state['mode'] ) {
					Codes::remove( $product_id, (string) $data['code'] );
				} else {
					Codes::add( $product_id, (int) $data['kind'], (string) $data['brand'], (string) $data['code'] );
				}
				continue;
			}

			$key = Models::path( (array) $data['names'] ) . '|' . (int) $data['ktype'];
			if ( ! array_key_exists( $key, $models ) ) {
				$models[ $key ] = self::MODE_REMOVE === $state['mode'] ? self::find_model( $data, self::TYPE_MODELS === $state['type'] ) : self::model_for( $data, self::TYPE_MODELS === $state['type'] );
			}
			$model_id = $models[ $key ];

			if ( self::TYPE_MODELS === $state['type'] ) {
				if ( self::MODE_REMOVE === $state['mode'] && $model_id ) {
					Models::delete( $model_id );
				}
				continue;
			}

			if ( ! $model_id ) {
				if ( self::MODE_REMOVE !== $state['mode'] ) {
					Logger::error( 'Import could not create a model.', array( 'line' => (int) $row['line'] ) );
				}
				continue;
			}
			if ( self::MODE_REMOVE === $state['mode'] ) {
				Fitments::remove( $product_id, $model_id, (int) $data['year_from'], (int) $data['year_to'] );
			} else {
				Fitments::add( $product_id, $model_id, (int) $data['year_from'], (int) $data['year_to'], (string) $data['note'] );
			}
		}

		if ( $rows ) {
			$last            = end( $rows );
			$state['cursor'] = (int) $last['id'];
			$state['done']   = min( $state['ready'], $state['done'] + count( $rows ) );
		}

		if ( count( $rows ) < self::BATCH ) {
			self::finish( $state );
			return;
		}

		self::save_state( $state );
		if ( $state['ready'] > self::INLINE_LIMIT ) {
			self::schedule();
		}
	}

	/**
	 * Schedules the next batch again if the host stopped the job without one.
	 */
	public static function ensure(): void {
		if ( self::busy() && function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::ACTION, array(), Plugin::GROUP ) ) {
			self::schedule();
		}
	}

	/**
	 * Drops a preview, or a finished import report.
	 */
	public static function cancel(): void {
		if ( self::busy() ) {
			return;
		}

		self::clear_staging();
		delete_option( self::OPTION );
	}

	/**
	 * Fields a file of a kind needs, given the fields its header has.
	 *
	 * @param string   $type   Kind of file.
	 * @param string[] $fields Fields found in the header.
	 * @return string[] Fields that are missing.
	 */
	private static function missing_columns( string $type, array $fields ): array {
		$missing = array();
		if ( self::TYPE_MODELS !== $type && ! in_array( 'sku', $fields, true ) && ! in_array( 'product_id', $fields, true ) ) {
			$missing[] = 'sku';
		}

		if ( self::TYPE_CODES === $type ) {
			return in_array( 'code', $fields, true ) ? $missing : array_merge( $missing, array( 'code' ) );
		}

		// A model is named by every level, or by its K-Type number.
		$levels = array_diff( self::level_fields(), $fields );
		if ( $levels && ( self::TYPE_MODELS === $type || ! in_array( 'ktype', $fields, true ) ) ) {
			$missing = array_merge( $missing, array_values( $levels ) );
		}

		return $missing;
	}

	/**
	 * Ends an import.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private static function finish( array $state ): void {
		self::clear_staging();
		if ( self::TYPE_FITMENTS === $state['type'] ) {
			Models::fill_years_from_fitments();
		}
		Models::bump();
		Fitments::bump();
		Codes::bump();

		$state['status']   = 'done';
		$state['done']     = $state['ready'];
		$state['finished'] = time();
		self::save_state( $state );
	}

	/**
	 * Queues the next batch.
	 */
	private static function schedule(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ACTION, array(), Plugin::GROUP, true );
		}
	}

	/**
	 * Checks a row that names a model: a compatibility row or a row of the model list.
	 *
	 * @param array<string, string> $row      Row.
	 * @param bool                  $creating Whether a model the shop does not have yet may be created from this row.
	 * @return array{names: string[], ktype: int, year_from: int, year_to: int, note: string}|string Clean row, or the reason it was refused.
	 */
	private static function check_model_row( array $row, bool $creating ): array|string {
		$typed = trim( $row['ktype'] ?? '' );
		$ktype = Models::clean_ktype( $typed );
		if ( '' !== $typed && ! $ktype ) {
			return sprintf(
				/* translators: %s: the value found. */
				__( 'K-Type "%s" is not a whole number greater than zero.', 'drovne-fitment-for-woocommerce' ),
				$typed
			);
		}

		$names = array();
		$given = false;
		foreach ( self::level_fields() as $field ) {
			$names[] = $row[ $field ] ?? '';
			$given   = $given || '' !== trim( $row[ $field ] ?? '' );
		}
		$names = $given ? Models::clean_names( $names ) : array();
		if ( null === $names || ( ! $names && ! $ktype ) ) {
			return sprintf(
				/* translators: %s: names of the levels, such as "Make, Model". */
				__( 'Every level needs a name, or the row needs a K-Type number: %s.', 'drovne-fitment-for-woocommerce' ),
				implode( ', ', self::level_labels() )
			);
		}
		if ( ! $names && ! Models::find_by_ktype( $ktype ) ) {
			return $creating
				? sprintf(
					/* translators: %s: K-Type number. */
					__( 'No model has K-Type %s yet. Add the names of its levels so it can be created, or add the model first.', 'drovne-fitment-for-woocommerce' ),
					$typed
				)
				/* translators: %s: K-Type number. */
				: sprintf( __( 'No model has K-Type %s.', 'drovne-fitment-for-woocommerce' ), $typed );
		}

		$years = array();
		foreach ( array( 'year_from', 'year_to' ) as $field ) {
			$raw = $row[ $field ] ?? '';
			if ( '' !== $raw && ! Models::clean_year( $raw ) ) {
				return sprintf(
					/* translators: 1: the value found, 2: lowest year, 3: highest year. */
					__( 'Year "%1$s" is not a year between %2$d and %3$d.', 'drovne-fitment-for-woocommerce' ),
					$raw,
					Models::MIN_YEAR,
					Models::MAX_YEAR
				);
			}
			$years[] = Models::clean_year( $raw );
		}
		list( $from, $to ) = Models::order_years( $years[0], $years[1] );

		return array(
			'names'     => $names,
			'ktype'     => $ktype,
			'year_from' => $from,
			'year_to'   => $to,
			'note'      => mb_substr( sanitize_text_field( $row['note'] ?? '' ), 0, 190 ),
		);
	}

	/**
	 * Checks a code row.
	 *
	 * @param array<string, string> $row Row.
	 * @return array{kind: int, brand: string, code: string}|string Clean row, or the reason it was refused.
	 */
	private static function check_code( array $row ): array|string {
		$code = mb_substr( trim( sanitize_text_field( $row['code'] ?? '' ) ), 0, 64 );
		if ( '' === Codes::normalize( $code ) ) {
			return __( 'The code is empty.', 'drovne-fitment-for-woocommerce' );
		}

		$type = $row['type'] ?? '';
		$kind = '' === $type ? Codes::ORIGINAL : Codes::kind( $type );
		if ( ! $kind ) {
			return sprintf(
				/* translators: %s: the value found. */
				__( 'Type "%s" is not oe or equivalent.', 'drovne-fitment-for-woocommerce' ),
				$type
			);
		}

		return array(
			'kind'  => $kind,
			'brand' => Models::clean_name( $row['brand'] ?? '' ),
			'code'  => $code,
		);
	}

	/**
	 * Tells whether the model of a checked row exists already.
	 *
	 * @param array{names: string[], ktype: int} $row         Checked row.
	 * @param bool                               $names_first Look the names up before the number.
	 */
	private static function known_model( array $row, bool $names_first ): bool {
		return (bool) self::find_model( $row, $names_first );
	}

	/**
	 * Finds the model of a row. A compatibility row trusts the K-Type number first, as catalogs spell names
	 * in their own way; a row of the model list is found by its names, as the list is where names are set,
	 * and by its number only when it has no names.
	 *
	 * @param array<string, mixed> $row         Checked row.
	 * @param bool                 $names_first Rows of the model list: names decide when there are any.
	 */
	private static function find_model( array $row, bool $names_first = false ): int {
		$ktype = (int) ( $row['ktype'] ?? 0 );
		$names = array_map( 'strval', (array) ( $row['names'] ?? array() ) );
		if ( $names_first && $names ) {
			return Models::find( $names );
		}

		$found = $ktype ? Models::find_by_ktype( $ktype ) : 0;

		return $found ? $found : ( $names ? Models::find( $names ) : 0 );
	}

	/**
	 * Finds or creates the model of a row. A model the shop has already keeps its years and K-Type, except
	 * a model list fills in what the model lacks.
	 *
	 * @param array<string, mixed> $row       Checked row.
	 * @param bool                 $from_list Whether the row comes from the model list.
	 */
	private static function model_for( array $row, bool $from_list ): int {
		$names = array_map( 'strval', (array) ( $row['names'] ?? array() ) );
		$ktype = (int) ( $row['ktype'] ?? 0 );
		$from  = $from_list ? (int) $row['year_from'] : 0;
		$to    = $from_list ? (int) $row['year_to'] : 0;

		$found = self::find_model( $row, $from_list );
		if ( ! $found ) {
			return $names ? Models::find_or_create( $names, $from, $to, $ktype ) : 0;
		}

		if ( $from_list ) {
			$model = Models::get( $found );
			if ( $model ) {
				$fill_years = ! $model['year_from'] && ! $model['year_to'];
				$fill_ktype = ! $model['ktype'] && $ktype && ! Models::find_by_ktype( $ktype );
				if ( $fill_years || $fill_ktype ) {
					Models::update( $found, $model['names'], $fill_years ? $from : $model['year_from'], $fill_years ? $to : $model['year_to'], $fill_ktype ? $ktype : $model['ktype'] );
				}
			}
		}

		return $found;
	}

	/**
	 * Fields of the level columns in use: level_1, level_2...
	 *
	 * @return string[]
	 */
	public static function level_fields(): array {
		$fields = array();
		$levels = Settings::levels();
		for ( $level = 1; $level <= $levels; $level++ ) {
			$fields[] = 'level_' . $level;
		}

		return $fields;
	}

	/**
	 * Names of the levels in use.
	 *
	 * @return string[]
	 */
	public static function level_labels(): array {
		$labels = array();
		$levels = Settings::levels();
		for ( $level = 1; $level <= $levels; $level++ ) {
			$labels[] = Settings::level_label( $level );
		}

		return $labels;
	}

	/**
	 * Finds the product of every row once per SKU or ID. A variation SKU points to its parent product.
	 *
	 * @param array<int, array<string, string>> $rows Rows.
	 * @return array<string, int> Product ID by product_key().
	 */
	private static function resolve_products( array $rows ): array {
		$found = array();
		foreach ( $rows as $row ) {
			$key = self::product_key( $row );
			if ( '' === $key || isset( $found[ $key ] ) ) {
				continue;
			}

			$id = str_starts_with( $key, 'sku:' ) ? (int) wc_get_product_id_by_sku( substr( $key, 4 ) ) : (int) substr( $key, 3 );
			if ( $id ) {
				$type = get_post_type( $id );
				if ( 'product_variation' === $type ) {
					$id = (int) wp_get_post_parent_id( $id );
				} elseif ( 'product' !== $type ) {
					$id = 0;
				}
			}
			$found[ $key ] = $id;
		}

		return $found;
	}

	/**
	 * Key that identifies the product of a row: the SKU when present, otherwise the ID.
	 *
	 * @param array<string, string> $row Row.
	 */
	private static function product_key( array $row ): string {
		$sku = trim( $row['sku'] ?? '' );
		if ( '' !== $sku ) {
			return 'sku:' . $sku;
		}

		$id = absint( $row['product_id'] ?? 0 );

		return $id ? 'id:' . $id : '';
	}

	/**
	 * Writes staged rows.
	 *
	 * @param array<int, array{0: int, 1: int, 2: string}> $rows Line, product ID and the checked row as JSON.
	 */
	private static function insert_staged( array $rows ): void {
		global $wpdb;

		if ( ! $rows ) {
			return;
		}

		$groups = implode( ',', array_fill( 0, count( $rows ), '(%d, %d, %s)' ) );
		$values = array_merge( ...$rows );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own staging table; one placeholder group per row.
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (line, product_id, payload) VALUES {$groups}", Schema::import_rows(), ...$values ) );
	}

	/**
	 * Products named in the staged rows.
	 *
	 * @return int[]
	 */
	private static function staged_products(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own staging table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT product_id FROM %i WHERE product_id > 0', Schema::import_rows() ) ) );
	}

	/**
	 * Empties the staging table.
	 */
	private static function clear_staging(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own staging table.
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Schema::import_rows() ) );
	}
}
