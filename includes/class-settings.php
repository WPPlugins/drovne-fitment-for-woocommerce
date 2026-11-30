<?php
/**
 * Plugin settings.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and sanitizes the single settings option.
 *
 * A form may send only some fields: the others keep their saved value. A switch sends a hidden 0
 * before its checkbox, so turning it off is a value too.
 *
 * @phpstan-type FitmentSettings array{levels: int, level_labels: string[], use_years: bool, filter_catalog: bool, show_badge: bool, show_tab: bool, show_codes: bool, code_search: bool, model_pages: bool, delete_data_on_uninstall: bool}
 */
final class Settings {

	public const OPTION = 'drovne_fitment_settings';

	/**
	 * Most levels a model can have. Names are level = name rows, so this is a limit for the screens
	 * customers go through, not for the database.
	 */
	public const MAX_LEVELS = 10;

	public const DEFAULT_LEVELS = 2;

	/**
	 * Longest name of a level.
	 */
	public const LABEL_LENGTH = 40;

	private const SWITCHES = array(
		'use_years'                => true,
		'filter_catalog'           => true,
		'show_badge'               => true,
		'show_tab'                 => true,
		'show_codes'               => true,
		'code_search'              => true,
		'model_pages'              => false,
		'delete_data_on_uninstall' => false,
	);

	/**
	 * Settings read in this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'update_option_' . self::OPTION, array( self::class, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'flush' ) );
	}

	/**
	 * Saves submitted settings on top of the saved ones, without autoloading them.
	 *
	 * @param array<mixed> $input Submitted values.
	 */
	public static function save( array $input ): void {
		update_option( self::OPTION, self::sanitize( $input ), false );
		self::flush();
	}

	/**
	 * Forgets the settings read in this request.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Returns the current settings with defaults filled in.
	 *
	 * @return FitmentSettings
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::clean( is_array( $stored ) ? $stored : array(), self::defaults() );
		}

		/**
		 * Settings in their final shape.
		 *
		 * @var FitmentSettings
		 */
		return self::$cache;
	}

	/**
	 * Returns one switch.
	 *
	 * @param string $name Switch name.
	 */
	public static function on( string $name ): bool {
		return ! empty( self::all()[ $name ] );
	}

	/**
	 * Number of levels that name a model, from 1 to MAX_LEVELS.
	 */
	public static function levels(): int {
		return self::all()['levels'];
	}

	/**
	 * Name of a level chosen by the shop, or the translated default.
	 *
	 * @param int $level Level, from 1.
	 */
	public static function level_label( int $level ): string {
		$value = self::all()['level_labels'][ $level - 1 ] ?? '';

		return '' !== $value ? $value : self::default_level_label( $level );
	}

	/**
	 * Default name of a level in the visitor's language.
	 *
	 * @param int $level Level, from 1.
	 */
	public static function default_level_label( int $level ): string {
		switch ( $level ) {
			case 1:
				return __( 'Make', 'drovne-fitment-for-woocommerce' );
			case 2:
				return __( 'Model', 'drovne-fitment-for-woocommerce' );
			case 3:
				return __( 'Version', 'drovne-fitment-for-woocommerce' );
			case 4:
				return __( 'Engine', 'drovne-fitment-for-woocommerce' );
			case 5:
				return __( 'Variant', 'drovne-fitment-for-woocommerce' );
			default:
				/* translators: %d: level number. */
				return sprintf( __( 'Level %d', 'drovne-fitment-for-woocommerce' ), $level );
		}
	}

	/**
	 * Sanitizes a submitted form on top of the saved settings.
	 *
	 * @param mixed $input Submitted value.
	 * @return FitmentSettings
	 */
	public static function sanitize( $input ): array {
		self::flush();

		return self::clean( is_array( $input ) ? $input : array(), self::all() );
	}

	/**
	 * Values used before anything is saved.
	 *
	 * @return FitmentSettings
	 */
	private static function defaults(): array {
		return array(
			'levels'                   => self::DEFAULT_LEVELS,
			'level_labels'             => array_fill( 0, self::MAX_LEVELS, '' ),
			'use_years'                => self::SWITCHES['use_years'],
			'filter_catalog'           => self::SWITCHES['filter_catalog'],
			'show_badge'               => self::SWITCHES['show_badge'],
			'show_tab'                 => self::SWITCHES['show_tab'],
			'show_codes'               => self::SWITCHES['show_codes'],
			'code_search'              => self::SWITCHES['code_search'],
			'model_pages'              => self::SWITCHES['model_pages'],
			'delete_data_on_uninstall' => self::SWITCHES['delete_data_on_uninstall'],
		);
	}

	/**
	 * Keeps only the known fields of $input, taking the others from $base.
	 *
	 * @param array<mixed> $input Values.
	 * @param array<mixed> $base  Values for the fields $input leaves out.
	 * @phpstan-param FitmentSettings $base
	 * @return FitmentSettings
	 */
	private static function clean( array $input, array $base ): array {
		$clean = $base;

		if ( isset( $input['levels'] ) && is_numeric( $input['levels'] ) ) {
			$clean['levels'] = max( 1, min( self::MAX_LEVELS, (int) $input['levels'] ) );
		}
		if ( isset( $input['level_labels'] ) && is_array( $input['level_labels'] ) ) {
			$labels                = array_values( $input['level_labels'] );
			$clean['level_labels'] = array();
			for ( $i = 0; $i < self::MAX_LEVELS; $i++ ) {
				$clean['level_labels'][] = isset( $labels[ $i ] ) && is_scalar( $labels[ $i ] ) ? mb_substr( sanitize_text_field( (string) $labels[ $i ] ), 0, self::LABEL_LENGTH ) : '';
			}
		}
		foreach ( array_keys( self::SWITCHES ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
			}
		}

		return $clean;
	}
}
