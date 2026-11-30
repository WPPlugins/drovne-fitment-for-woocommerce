<?php
/**
 * Model list.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes models. A model is a path of names, one per level (such as make and model), with optional
 * production years and an optional K-Type number, unique to one model.
 *
 * Names are stored as level = name rows, one per level, so the number of levels has no column behind it.
 * The model row keeps its path in lower case ("maker␟model 125") for the finder, which looks up a prefix,
 * and the MD5 of the path under a unique key, so the same names never make two models.
 *
 * @phpstan-type Model array{id: int, names: string[], year_from: int, year_to: int, ktype: int}
 */
final class Models {

	public const CACHE_GROUP = 'drovne_fitment';

	public const MIN_YEAR = 1900;
	public const MAX_YEAR = 2100;

	/**
	 * Longest name of a level.
	 */
	public const NAME_LENGTH = 100;

	/**
	 * Joins the names of a path. A control character, so no clean name contains it.
	 */
	public const SEPARATOR = "\x1f";

	/**
	 * Highest K-Type number the column holds.
	 */
	public const MAX_KTYPE = 4294967295;

	/**
	 * Cleans a name: trimmed, single spaces, no tags and no control characters.
	 *
	 * @param string $value Name.
	 * @param int    $limit Maximum length.
	 */
	public static function clean_name( string $value, int $limit = self::NAME_LENGTH ): string {
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]/u', ' ', $value );
		$value = (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( $value ) );

		return mb_substr( trim( $value ), 0, $limit );
	}

	/**
	 * Cleans the names of a model.
	 *
	 * @param array<int|string, mixed> $names Names, one per level.
	 * @return string[]|null Clean names, or null when one is empty or their number is not the number of levels.
	 */
	public static function clean_names( array $names ): ?array {
		$clean = array();
		foreach ( array_values( $names ) as $name ) {
			$clean[] = self::clean_name( is_scalar( $name ) ? (string) $name : '' );
		}

		if ( count( $clean ) !== Settings::levels() || in_array( '', $clean, true ) ) {
			return null;
		}

		return $clean;
	}

	/**
	 * Cleans a partial path sent by the finder: names from the first level, shorter than the number of levels.
	 *
	 * @param mixed $path Names.
	 * @return string[]|null Clean path, or null when it is not one.
	 */
	public static function clean_path( $path ): ?array {
		if ( ! is_array( $path ) ) {
			return null;
		}

		$clean = array();
		foreach ( array_values( $path ) as $name ) {
			$name = self::clean_name( is_scalar( $name ) ? (string) $name : '' );
			if ( '' === $name ) {
				return null;
			}
			$clean[] = $name;
		}

		return count( $clean ) < Settings::levels() ? $clean : null;
	}

	/**
	 * Returns a valid year or 0 for "open".
	 *
	 * @param mixed $value Year.
	 */
	public static function clean_year( $value ): int {
		$year = is_numeric( $value ) ? (int) $value : 0;

		return ( $year >= self::MIN_YEAR && $year <= self::MAX_YEAR ) ? $year : 0;
	}

	/**
	 * Returns a K-Type number, or 0 when the value is not one.
	 *
	 * K-Type numbers are positive whole numbers; spaces around them are ignored.
	 *
	 * @param mixed $value Number.
	 */
	public static function clean_ktype( $value ): int {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( ! preg_match( '/^[0-9]{1,10}$/', $value ) ) {
			return 0;
		}

		$number = (int) $value;

		return ( $number > 0 && $number <= self::MAX_KTYPE ) ? $number : 0;
	}

	/**
	 * Orders two years so that the first is not after the second. Open years stay 0.
	 *
	 * @param int $from First year.
	 * @param int $to   Last year.
	 * @return array{0: int, 1: int}
	 */
	public static function order_years( int $from, int $to ): array {
		if ( $from && $to && $from > $to ) {
			return array( $to, $from );
		}

		return array( $from, $to );
	}

	/**
	 * Stored form of a path: lower-case names joined by the separator.
	 *
	 * @param string[] $names Clean names.
	 */
	public static function path( array $names ): string {
		return implode( self::SEPARATOR, array_map( 'mb_strtolower', $names ) );
	}

	/**
	 * Changes the cache key of every cached model list.
	 */
	public static function bump(): void {
		wp_cache_set_last_changed( self::CACHE_GROUP );
	}

	/**
	 * Returns one model.
	 *
	 * @param int $id Model ID.
	 * @return Model|null
	 */
	public static function get( int $id ): ?array {
		if ( $id <= 0 ) {
			return null;
		}

		$key   = 'model:' . $id . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$found = wp_cache_get( $key, self::CACHE_GROUP );
		if ( ! is_array( $found ) ) {
			$found = array_values( self::get_many( array( $id ) ) );
			wp_cache_set( $key, $found, self::CACHE_GROUP );
		}

		return $found ? $found[0] : null;
	}

	/**
	 * Returns several models, keyed by ID, in the order of the IDs.
	 *
	 * @param int[] $ids Model IDs.
	 * @return array<int, Model>
	 */
	public static function get_many( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table; one %d placeholder per ID.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, year_from, year_to, ktype FROM %i WHERE id IN ($placeholders)", Schema::models(), ...$ids ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table; one %d placeholder per ID.
		$levels = $wpdb->get_results( $wpdb->prepare( "SELECT model_id, name FROM %i WHERE model_id IN ($placeholders) ORDER BY model_id, level", Schema::model_levels(), ...$ids ), ARRAY_A );

		$names = array();
		foreach ( (array) $levels as $level ) {
			$names[ (int) $level['model_id'] ][] = (string) $level['name'];
		}

		$found = array();
		foreach ( (array) $rows as $row ) {
			$id           = (int) $row['id'];
			$found[ $id ] = array(
				'id'        => $id,
				'names'     => $names[ $id ] ?? array(),
				'year_from' => (int) $row['year_from'],
				'year_to'   => (int) $row['year_to'],
				'ktype'     => (int) $row['ktype'],
			);
		}

		$out = array();
		foreach ( $ids as $id ) {
			if ( isset( $found[ $id ] ) ) {
				$out[ $id ] = $found[ $id ];
			}
		}

		return $out;
	}

	/**
	 * Finds a model by its names, ignoring case.
	 *
	 * @param string[] $names Clean names, one per level.
	 */
	public static function find( array $names ): int {
		global $wpdb;

		if ( ! $names ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; writes depend on a fresh answer.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE path_hash = %s', Schema::models(), md5( self::path( array_values( $names ) ) ) ) );
	}

	/**
	 * Finds the model that has a K-Type number.
	 *
	 * @param int $ktype K-Type number.
	 */
	public static function find_by_ktype( int $ktype ): int {
		global $wpdb;

		if ( $ktype <= 0 ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; writes depend on a fresh answer.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE ktype = %d', Schema::models(), $ktype ) );
	}

	/**
	 * Creates a model, or returns the one with the same names. An existing model keeps its years and K-Type.
	 *
	 * @param array<int|string, mixed> $names     Names, one per level.
	 * @param int                      $year_from First production year, 0 if unknown.
	 * @param int                      $year_to   Last production year, 0 if unknown or still made.
	 * @param int                      $ktype     K-Type number, 0 if none. A number another model has is not taken.
	 * @return int Model ID, 0 when a name is missing or the write failed.
	 */
	public static function find_or_create( array $names, int $year_from = 0, int $year_to = 0, int $ktype = 0 ): int {
		global $wpdb;

		$names = self::clean_names( $names );
		if ( null === $names ) {
			return 0;
		}

		$existing = self::find( $names );
		if ( $existing ) {
			return $existing;
		}

		list( $year_from, $year_to ) = self::order_years( self::clean_year( $year_from ), self::clean_year( $year_to ) );

		$ktype = self::clean_ktype( $ktype );
		if ( $ktype && self::find_by_ktype( $ktype ) ) {
			$ktype = 0;
		}

		$path = self::path( $names );
		// INSERT IGNORE: another request may create the same model at the same time; the unique key keeps one,
		// and only the request that wrote it writes its names.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (path, path_hash, year_from, year_to, ktype) VALUES (%s, %s, %d, %d, NULLIF(%d, 0))', Schema::models(), $path, md5( $path ), $year_from, $year_to, $ktype ) );
		if ( 1 === (int) $wpdb->rows_affected && $wpdb->insert_id ) {
			self::write_names( (int) $wpdb->insert_id, $names );
		}
		self::bump();

		return self::find( $names );
	}

	/**
	 * Changes a model.
	 *
	 * @param int                      $id        Model ID.
	 * @param array<int|string, mixed> $names     Names, one per level.
	 * @param int                      $year_from First production year.
	 * @param int                      $year_to   Last production year.
	 * @param int                      $ktype     K-Type number, 0 for none.
	 * @return string Empty when saved; otherwise why not: missing (no such model, or a name is missing),
	 *                names (another model has these names) or ktype (another model has this number).
	 */
	public static function update( int $id, array $names, int $year_from, int $year_to, int $ktype = 0 ): string {
		global $wpdb;

		$names = self::clean_names( $names );
		if ( null === $names || ! self::get( $id ) ) {
			return 'missing';
		}

		$other = self::find( $names );
		if ( $other && $other !== $id ) {
			return 'names';
		}

		$ktype = self::clean_ktype( $ktype );
		$owner = self::find_by_ktype( $ktype );
		if ( $owner && $owner !== $id ) {
			return 'ktype';
		}

		list( $year_from, $year_to ) = self::order_years( self::clean_year( $year_from ), self::clean_year( $year_to ) );

		$path = self::path( $names );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET path = %s, path_hash = %s, year_from = %d, year_to = %d, ktype = NULLIF(%d, 0) WHERE id = %d', Schema::models(), $path, md5( $path ), $year_from, $year_to, $ktype, $id ) );
		self::write_names( $id, $names );
		self::bump();

		return '';
	}

	/**
	 * Replaces the level = name rows of a model.
	 *
	 * @param int      $id    Model ID.
	 * @param string[] $names Clean names, one per level.
	 */
	private static function write_names( int $id, array $names ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE model_id = %d', Schema::model_levels(), $id ) );

		$values = array();
		foreach ( array_values( $names ) as $index => $name ) {
			array_push( $values, $id, $index + 1, $name );
		}
		$groups = implode( ',', array_fill( 0, count( $names ), '(%d, %d, %s)' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table; one placeholder group per level.
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (model_id, level, name) VALUES {$groups}", Schema::model_levels(), ...$values ) );
	}

	/**
	 * Deletes a model and every fitment that points to it.
	 *
	 * @param int $id Model ID.
	 */
	public static function delete( int $id ): void {
		global $wpdb;

		if ( $id <= 0 ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE model_id = %d', Schema::fitments(), $id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE model_id = %d', Schema::model_levels(), $id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', Schema::models(), $id ) );
		// phpcs:enable
		self::bump();
	}

	/**
	 * Deletes every model and every fitment that points to one. Universal parts stay universal.
	 */
	public static function delete_all(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE model_id > 0', Schema::fitments() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Schema::model_levels() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Schema::models() ) );
		// phpcs:enable
		self::bump();
	}

	/**
	 * Gives every model a name for the levels from $from + 1 to $to, so the number of levels can grow.
	 *
	 * @param int                $from  Levels in use now.
	 * @param int                $to    Levels wanted, more than $from.
	 * @param array<int, string> $names Name for each new level, keyed by level number.
	 */
	public static function add_levels( int $from, int $to, array $names ): void {
		global $wpdb;

		for ( $level = $from + 1; $level <= $to; $level++ ) {
			$name = self::clean_name( (string) ( $names[ $level ] ?? '' ) );
			$name = '' === $name ? self::filler() : $name;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, once per change of the settings.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (model_id, level, name) SELECT id, %d, %s FROM %i', Schema::model_levels(), $level, $name, Schema::models() ) );
			// MySQL sets columns from left to right, so path_hash reads the new path.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET path = CONCAT(path, %s), path_hash = MD5(path)', Schema::models(), self::SEPARATOR . mb_strtolower( $name ) ) );
			// phpcs:enable
		}
		self::bump();
	}

	/**
	 * Name given to existing models for a new level when none is typed.
	 */
	public static function filler(): string {
		return _x( 'All', 'name of a new level for the models already listed', 'drovne-fitment-for-woocommerce' );
	}

	/**
	 * Counts the models that would be merged into another one if only the first $keep levels stayed.
	 *
	 * @param int $keep Levels that stay, from 1.
	 */
	public static function merged_by( int $keep ): int {
		global $wpdb;

		// MD5 compares the shortened paths byte by byte, as the unique key does.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, settings screen only.
		$paths = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT MD5(SUBSTRING_INDEX(path, %s, %d))) FROM %i', self::SEPARATOR, max( 1, $keep ), Schema::models() ) );

		return max( 0, self::count() - $paths );
	}

	/**
	 * Keeps only the first $keep levels. Models that end up with the same names become one: the one
	 * with the lowest ID stays, takes their fitments and covers all their years.
	 *
	 * A fitment that said "every year of the model" gets the years of its old model, so a part never
	 * fits more than it did before.
	 * A model that takes others in loses its K-Type number: it no longer names one exact type.
	 *
	 * @param int $keep Levels that stay, from 1.
	 * @return int Models merged into another one.
	 */
	public static function remove_levels( int $keep ): int {
		global $wpdb;

		$keep     = max( 1, $keep );
		$models   = Schema::models();
		$fitments = Schema::fitments();
		$levels   = Schema::model_levels();
		$sep      = self::SEPARATOR;
		$merged   = self::merged_by( $keep );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, once per change of the settings.
		$wpdb->query( 'START TRANSACTION' );

		if ( $merged > 0 ) {
			// Groups: models whose first $keep names are the same, and the one of each that stays.
			// 1. Fitments of merged models move to the one that stays, with their years written out.
			// IGNORE leaves in place a row the model that stays already has; step 2 deletes it.
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE IGNORE %i f
					JOIN %i v ON v.id = f.model_id
					JOIN (SELECT MIN(id) AS keep_id, MD5(SUBSTRING_INDEX(path, %s, %d)) AS g FROM %i GROUP BY g HAVING COUNT(*) > 1) k
						ON k.g = MD5(SUBSTRING_INDEX(v.path, %s, %d))
					SET f.year_from = IF(f.year_from = 0, v.year_from, f.year_from), f.year_to = IF(f.year_to = 0, v.year_to, f.year_to), f.model_id = k.keep_id',
					$fitments,
					$models,
					$sep,
					$keep,
					$models,
					$sep,
					$keep
				)
			);

			// 2. What is left on merged models is a copy of a row that moved.
			$wpdb->query(
				$wpdb->prepare(
					'DELETE f FROM %i f
					JOIN %i v ON v.id = f.model_id
					JOIN (SELECT MIN(id) AS keep_id, MD5(SUBSTRING_INDEX(path, %s, %d)) AS g FROM %i GROUP BY g HAVING COUNT(*) > 1) k
						ON k.g = MD5(SUBSTRING_INDEX(v.path, %s, %d))
					WHERE v.id <> k.keep_id',
					$fitments,
					$models,
					$sep,
					$keep,
					$models,
					$sep,
					$keep
				)
			);

			// 3. The model that stays covers every year of the group. An open end stays open.
			// It now stands for several types, so no K-Type number fits it any more.
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i v
					JOIN (SELECT MIN(id) AS keep_id, COALESCE(MIN(NULLIF(year_from, 0)), 0) AS low, IF(SUM(year_to = 0) > 0, 0, MAX(year_to)) AS high, MD5(SUBSTRING_INDEX(path, %s, %d)) AS g FROM %i GROUP BY g HAVING COUNT(*) > 1) k
						ON v.id = k.keep_id
					SET v.year_from = k.low, v.year_to = k.high, v.ktype = NULL',
					$models,
					$sep,
					$keep,
					$models
				)
			);

			// 4. The merged models go.
			$wpdb->query(
				$wpdb->prepare(
					'DELETE v FROM %i v
					JOIN (SELECT MIN(id) AS keep_id, MD5(SUBSTRING_INDEX(path, %s, %d)) AS g FROM %i GROUP BY g HAVING COUNT(*) > 1) k
						ON k.g = MD5(SUBSTRING_INDEX(v.path, %s, %d))
					WHERE v.id <> k.keep_id',
					$models,
					$sep,
					$keep,
					$models,
					$sep,
					$keep
				)
			);
		}

		// 5. Names of the removed levels go, and those of the merged models.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE level > %d', $levels, $keep ) );
		$wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l LEFT JOIN %i v ON v.id = l.model_id WHERE v.id IS NULL', $levels, $models ) );

		// 6. Shorter paths. Every one is unique by now, so the unique key holds.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET path = SUBSTRING_INDEX(path, %s, %d), path_hash = MD5(path)', $models, $sep, $keep ) );

		$wpdb->query( 'COMMIT' );
		// phpcs:enable

		self::bump();

		return $merged;
	}

	/**
	 * Returns the names a customer can choose at the level after a path, sorted.
	 *
	 * With the levels make, model and engine and the path [ "Maker" ], it lists the models of Maker.
	 * The last level lists models, not names: see under().
	 *
	 * @param string[] $path Names already chosen, from the first level.
	 * @return string[]
	 */
	public static function options( array $path ): array {
		global $wpdb;

		$depth = count( $path );
		if ( $depth >= Settings::levels() - 1 ) {
			return array();
		}

		$key   = 'options:' . md5( self::path( $path ) . '|' . $depth ) . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$names = wp_cache_get( $key, self::CACHE_GROUP );
		if ( ! is_array( $names ) ) {
			list( $like, $prefix ) = self::prefix( $path );
			// Names that differ only in case are one choice: the path ignores case.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own tables, cached right below.
			$rows  = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT MIN(l.name) AS name FROM %i l JOIN %i v ON v.id = l.model_id
					WHERE l.level = %d AND v.path LIKE %s AND CAST(LEFT(v.path, %d) AS BINARY) = CAST(%s AS BINARY)
					GROUP BY CAST(LOWER(l.name) AS BINARY) ORDER BY name',
					Schema::model_levels(),
					Schema::models(),
					$depth + 1,
					$like,
					mb_strlen( $prefix ),
					$prefix
				)
			);
			$names = array_map( 'strval', (array) $rows );
			wp_cache_set( $key, $names, self::CACHE_GROUP );
		}

		return $names;
	}

	/**
	 * Returns the models under a path that names every level but the last, sorted by their last name.
	 *
	 * @param string[] $path Names of the levels before the last.
	 * @return array<int, Model>
	 */
	public static function under( array $path ): array {
		global $wpdb;

		$depth = count( $path );
		if ( Settings::levels() - 1 !== $depth ) {
			return array();
		}

		$key    = 'under:' . md5( self::path( $path ) . '|' . $depth ) . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$models = wp_cache_get( $key, self::CACHE_GROUP );
		if ( ! is_array( $models ) ) {
			list( $like, $prefix ) = self::prefix( $path );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own tables, cached right below.
			$ids    = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT v.id FROM %i v JOIN %i l ON l.model_id = v.id AND l.level = %d
					WHERE v.path LIKE %s AND CAST(LEFT(v.path, %d) AS BINARY) = CAST(%s AS BINARY)
					ORDER BY l.name, v.id',
					Schema::models(),
					Schema::model_levels(),
					$depth + 1,
					$like,
					mb_strlen( $prefix ),
					$prefix
				)
			);
			$models = array_values( self::get_many( array_map( 'intval', (array) $ids ) ) );
			wp_cache_set( $key, $models, self::CACHE_GROUP );
		}

		return $models;
	}

	/**
	 * IDs of the models whose names start with a path: every model of a make, or the one model of a full path.
	 *
	 * @param string[] $path Names from the first level.
	 * @return int[]
	 */
	public static function ids_with_prefix( array $path ): array {
		global $wpdb;

		if ( count( $path ) >= Settings::levels() ) {
			$id = self::find( $path );

			return $id ? array( $id ) : array();
		}

		list( $like, $prefix ) = self::prefix( $path );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; callers cache the pages built from it.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE path LIKE %s AND CAST(LEFT(path, %d) AS BINARY) = CAST(%s AS BINARY)', Schema::models(), $like, mb_strlen( $prefix ), $prefix ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Start of the paths under a path: the LIKE pattern, which uses the index, and the exact text it stands for.
	 *
	 * @param string[] $path Names from the first level.
	 * @return array{0: string, 1: string}
	 */
	private static function prefix( array $path ): array {
		global $wpdb;

		$prefix = $path ? self::path( array_values( $path ) ) . self::SEPARATOR : '';

		return array( $wpdb->esc_like( $prefix ) . '%', $prefix );
	}

	/**
	 * Lists models for the admin page, with the number of products that fit each one.
	 *
	 * @param string $search Text in any name.
	 * @param int    $page   Page, from 1.
	 * @param int    $per    Rows per page.
	 * @return array{rows: array<int, array{id: int, names: string[], year_from: int, year_to: int, ktype: int, products: int}>, total: int}
	 */
	public static function page( string $search, int $page, int $per ): array {
		global $wpdb;

		$like   = '%' . $wpdb->esc_like( mb_strtolower( $search ) ) . '%';
		$ktype  = self::clean_ktype( $search );
		$offset = max( 0, $page - 1 ) * $per;

		// The path with spaces between names, so a search such as "maker model" finds Maker Model 125.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, admin screen only.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE REPLACE(path, %s, %s) LIKE %s OR ktype = %d', Schema::models(), self::SEPARATOR, ' ', $like, $ktype ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, admin screen only.
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT v.id, (SELECT COUNT(DISTINCT f.product_id) FROM %i f WHERE f.model_id = v.id) AS products
				FROM %i v WHERE REPLACE(v.path, %s, %s) LIKE %s OR v.ktype = %d
				ORDER BY v.path LIMIT %d OFFSET %d',
				Schema::fitments(),
				Schema::models(),
				self::SEPARATOR,
				' ',
				$like,
				$ktype,
				$per,
				$offset
			),
			ARRAY_A
		);
		$rows   = (array) $rows;
		$models = self::get_many( array_map( 'intval', array_column( $rows, 'id' ) ) );

		$out = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			if ( isset( $models[ $id ] ) ) {
				$out[] = $models[ $id ] + array( 'products' => (int) $row['products'] );
			}
		}

		return array(
			'rows'  => $out,
			'total' => $total,
		);
	}

	/**
	 * Counts the models that have a K-Type number.
	 */
	public static function count_with_ktype(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, admin screen only.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ktype IS NOT NULL', Schema::models() ) );
	}

	/**
	 * Counts models.
	 */
	public static function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, admin screen only.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::models() ) );
	}

	/**
	 * Gives production years to models that have none, from the years of their compatibility rows.
	 */
	public static function fill_years_from_fitments(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, once at the end of an import.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i v JOIN (SELECT model_id, MIN(NULLIF(year_from, 0)) AS low, MAX(NULLIF(year_to, 0)) AS high FROM %i WHERE model_id > 0 GROUP BY model_id) y ON y.model_id = v.id
				SET v.year_from = COALESCE(y.low, 0), v.year_to = COALESCE(y.high, 0)
				WHERE v.year_from = 0 AND v.year_to = 0 AND y.low IS NOT NULL AND y.high IS NOT NULL',
				Schema::models(),
				Schema::fitments()
			)
		);
		self::bump();
	}

	/**
	 * Name shown to people: every level, such as "Maker Model 125".
	 *
	 * @param array{names: string[]} $model Model.
	 */
	public static function name( array $model ): string {
		return implode( ' ', $model['names'] );
	}

	/**
	 * Name of the last level, such as "PX 125": what a list under the other levels shows.
	 *
	 * @param array{names: string[]} $model Model.
	 */
	public static function last_name( array $model ): string {
		$names = $model['names'];

		return (string) end( $names );
	}

	/**
	 * Years shown to people: "1998–2004", "from 1998", "until 2004" or "".
	 *
	 * @param int $from First year.
	 * @param int $to   Last year.
	 */
	public static function years( int $from, int $to ): string {
		if ( $from && $to ) {
			return $from === $to ? (string) $from : $from . '–' . $to;
		}
		if ( $from ) {
			/* translators: %d: first year. */
			return sprintf( __( 'from %d', 'drovne-fitment-for-woocommerce' ), $from );
		}
		if ( $to ) {
			/* translators: %d: last year. */
			return sprintf( __( 'until %d', 'drovne-fitment-for-woocommerce' ), $to );
		}

		return '';
	}

	/**
	 * Years a customer can choose for a model, newest first. Empty when the model has no years.
	 *
	 * @param array{year_from: int, year_to: int} $model Model.
	 * @return int[]
	 */
	public static function selectable_years( array $model ): array {
		$from = $model['year_from'];
		$to   = $model['year_to'];
		if ( ! $from && ! $to ) {
			return array();
		}

		$current = (int) gmdate( 'Y' );
		$from    = $from ? $from : max( self::MIN_YEAR, $to - 30 );
		$to      = $to ? $to : max( $from, $current );

		return range( $to, $from );
	}
}
