<?php
/**
 * Versioned database schema.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the plugin tables.
 *
 * Years are stored as 0 when open, never NULL, so the unique keys stop duplicate rows. The K-Type number is
 * the one exception: NULL when missing, so many models can lack one while a number belongs to one model only.
 */
final class Schema {

	public const VERSION = 1;
	public const OPTION  = 'drovne_fitment_db_version';

	/**
	 * Models: one row per path of names, with its years and an optional K-Type number.
	 *
	 * The path is the lowercase names joined by a separator; its MD5 keeps each path unique.
	 */
	public static function models(): string {
		global $wpdb;

		return $wpdb->prefix . 'drovne_fitment_models';
	}

	/**
	 * Names of the models: one level = name row per level, so the number of levels has no column behind it.
	 */
	public static function model_levels(): string {
		global $wpdb;

		return $wpdb->prefix . 'drovne_fitment_model_levels';
	}

	/**
	 * Compatibility: which product fits which model, in which years. Model 0 marks a universal part.
	 */
	public static function fitments(): string {
		global $wpdb;

		return $wpdb->prefix . 'drovne_fitment_fitments';
	}

	/**
	 * Reference codes of a product: original (OE) and equivalent codes.
	 */
	public static function codes(): string {
		global $wpdb;

		return $wpdb->prefix . 'drovne_fitment_codes';
	}

	/**
	 * Rows of a CSV import waiting to be applied.
	 */
	public static function import_rows(): string {
		global $wpdb;

		return $wpdb->prefix . 'drovne_fitment_import_rows';
	}

	/**
	 * Every table of the plugin.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return array_keys( self::definitions() );
	}

	/**
	 * Brings the schema to the current version. Does nothing when it is current or newer.
	 */
	public static function maybe_upgrade(): void {
		$installed = (int) get_option( self::OPTION, 0 );
		if ( $installed >= self::VERSION ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( implode( "\n", self::definitions() ) );

		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * CREATE TABLE statements for dbDelta(), keyed by table name.
	 *
	 * The path index covers the first 191 characters: enough for prefix lookups in the finder.
	 *
	 * @return array<string, string>
	 */
	private static function definitions(): array {
		global $wpdb;

		$collate     = $wpdb->get_charset_collate();
		$models      = self::models();
		$levels      = self::model_levels();
		$fitments    = self::fitments();
		$codes       = self::codes();
		$import_rows = self::import_rows();

		return array(
			$models      => "CREATE TABLE {$models} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				path varchar(1100) NOT NULL DEFAULT '',
				path_hash char(32) NOT NULL DEFAULT '',
				year_from smallint(5) unsigned NOT NULL DEFAULT 0,
				year_to smallint(5) unsigned NOT NULL DEFAULT 0,
				ktype int(10) unsigned DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY path_hash (path_hash),
				UNIQUE KEY ktype (ktype),
				KEY path_prefix (path(191))
			) {$collate};",
			$levels      => "CREATE TABLE {$levels} (
				model_id bigint(20) unsigned NOT NULL,
				level tinyint(3) unsigned NOT NULL,
				name varchar(100) NOT NULL DEFAULT '',
				PRIMARY KEY  (model_id,level),
				KEY level_name (level,name)
			) {$collate};",
			$fitments    => "CREATE TABLE {$fitments} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				model_id bigint(20) unsigned NOT NULL,
				year_from smallint(5) unsigned NOT NULL DEFAULT 0,
				year_to smallint(5) unsigned NOT NULL DEFAULT 0,
				note varchar(190) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY fitment (product_id,model_id,year_from,year_to),
				KEY model (model_id,product_id)
			) {$collate};",
			$codes       => "CREATE TABLE {$codes} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				kind tinyint(3) unsigned NOT NULL DEFAULT 1,
				brand varchar(100) NOT NULL DEFAULT '',
				code varchar(64) NOT NULL,
				code_key varchar(64) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY product_code (product_id,code_key),
				KEY code_key (code_key)
			) {$collate};",
			$import_rows => "CREATE TABLE {$import_rows} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				line int(10) unsigned NOT NULL,
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				payload text NOT NULL,
				PRIMARY KEY  (id)
			) {$collate};",
		);
	}
}
