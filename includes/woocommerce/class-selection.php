<?php
/**
 * The customer's models.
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
 * Keeps the visitor's models in one cookie, so no account is needed: the chosen model with its year and
 * whether the catalog is filtered, then up to GARAGE - 1 models chosen before, newest first.
 * Model IDs and years only: no personal data.
 *
 * Cookie value: "12-1998-1_40-0_7-2004". The first part is the current choice (model 0 when none),
 * the others are the garage.
 *
 * @phpstan-type Choice array{model: array{id: int, names: string[], year_from: int, year_to: int, ktype: int}, year: int, filter: bool}
 * @phpstan-type Parked array{model: array{id: int, names: string[], year_from: int, year_to: int, ktype: int}, year: int}
 */
final class Selection {

	public const COOKIE = 'drovne_fitment_model';

	/**
	 * Most models the cookie keeps, the current one included.
	 */
	public const GARAGE = 3;

	private const DAYS = 90;

	/**
	 * Choice read in this request; false when not read yet.
	 *
	 * @var array<string, mixed>|null|false
	 */
	private static $current = false;

	/**
	 * Models chosen before, as model ID => year; null when not read yet.
	 *
	 * @var array<int, int>|null
	 */
	private static ?array $parked = null;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle_request' ), 5 );
	}

	/**
	 * Returns the visitor's choice, or null.
	 *
	 * @return Choice|null
	 */
	public static function current(): ?array {
		if ( false === self::$current ) {
			self::read();
		}

		/**
		 * The choice in its final shape.
		 *
		 * @var Choice|null
		 */
		return self::$current;
	}

	/**
	 * Models chosen before the current one, newest first. Deleted models are left out.
	 *
	 * @return Parked[]
	 */
	public static function garage(): array {
		if ( null === self::$parked ) {
			self::read();
		}

		$models = Models::get_many( array_keys( (array) self::$parked ) );
		$out    = array();
		foreach ( (array) self::$parked as $id => $year ) {
			if ( isset( $models[ $id ] ) ) {
				$out[] = array(
					'model' => $models[ $id ],
					'year'  => Settings::on( 'use_years' ) ? $year : 0,
				);
			}
		}

		return $out;
	}

	/**
	 * Sets the choice for this request, for tests and for the request that saves it.
	 *
	 * @param int             $model_id Model ID, 0 to clear.
	 * @param int             $year     Year, or 0.
	 * @param bool            $filter   Filter the catalog.
	 * @param array<int, int> $parked   Models chosen before, as model ID => year.
	 */
	public static function set( int $model_id, int $year, bool $filter, array $parked = array() ): void {
		$model         = Models::get( $model_id );
		self::$current = $model ? array(
			'model'  => $model,
			'year'   => Settings::on( 'use_years' ) ? Models::clean_year( $year ) : 0,
			'filter' => $filter,
		) : null;
		unset( $parked[ $model_id ] );
		self::$parked = array_slice( $parked, 0, self::GARAGE - 1, true );
	}

	/**
	 * Tells whether the catalog shows only the parts that fit.
	 */
	public static function filtering(): bool {
		$choice = self::current();

		return null !== $choice && $choice['filter'] && Settings::on( 'filter_catalog' );
	}

	/**
	 * Name of a model with its year, such as "Maker Model 125 (1998)". Without arguments, the current choice.
	 *
	 * @param array{names: string[]}|null $model Model, or null for the current choice.
	 * @param int                         $year  Year of that model.
	 */
	public static function label( ?array $model = null, int $year = 0 ): string {
		if ( null === $model ) {
			$choice = self::current();
			if ( null === $choice ) {
				return '';
			}
			$model = $choice['model'];
			$year  = $choice['year'];
		}

		$name = Models::name( $model );

		return $year ? $name . ' (' . $year . ')' : $name;
	}

	/**
	 * Address that makes a model the current choice again, from the garage.
	 *
	 * @param int $model_id Model ID.
	 * @param int $year     Year, or 0.
	 */
	public static function choose_url( int $model_id, int $year ): string {
		$args = array( 'drovne_fitment_model' => $model_id );
		if ( $year ) {
			$args['drovne_fitment_year'] = $year;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Saves, changes or clears the choice from the finder form, the garage and the banner links, then redirects.
	 *
	 * These are public preferences on the visitor's own browser, like a sort order: no nonce, as a nonce would break page caches.
	 */
	public static function handle_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public preference without side effects on the site; see the method comment.
		if ( isset( $_GET['drovne_fitment_model'] ) ) {
			$model_id = absint( $_GET['drovne_fitment_model'] );
			$year     = isset( $_GET['drovne_fitment_year'] ) ? absint( $_GET['drovne_fitment_year'] ) : 0;
			$model    = Models::get( $model_id );
			if ( $model ) {
				$years = Models::selectable_years( $model );
				$year  = in_array( $year, $years, true ) ? $year : 0;
				self::store( $model_id, $year, true );
			}
			self::redirect( self::return_url( $model ? 'shop' : 'back' ) );
		}

		if ( isset( $_GET['drovne_fitment_show'] ) ) {
			$choice = self::current();
			if ( null !== $choice ) {
				$show = sanitize_key( wp_unslash( $_GET['drovne_fitment_show'] ) );
				self::store( $choice['model']['id'], $choice['year'], 'all' !== $show );
			}
			self::redirect( self::return_url( 'back' ) );
		}

		if ( isset( $_GET['drovne_fitment_clear'] ) ) {
			self::store( 0, 0, false );
			self::redirect( self::return_url( 'back' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( null !== self::current() && ( is_woocommerce() || is_search() ) && ! defined( 'DONOTCACHEPAGE' ) ) {
			// The page depends on the cookie: ask page caches that honour this constant not to store it.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared constant read by page caching plugins.
		}
	}

	/**
	 * Reads the cookie of this request.
	 */
	private static function read(): void {
		self::$current = null;
		self::$parked  = array();

		$raw   = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$parts = explode( '_', $raw, self::GARAGE + 1 );
		if ( ! preg_match( '/^(\d{1,19})-(\d{1,4})-([01])$/', (string) array_shift( $parts ), $first ) ) {
			return;
		}

		$parked = array();
		foreach ( array_slice( $parts, 0, self::GARAGE - 1 ) as $part ) {
			if ( preg_match( '/^(\d{1,19})-(\d{1,4})$/', $part, $match ) && (int) $match[1] > 0 ) {
				$parked[ (int) $match[1] ] = Models::clean_year( (int) $match[2] );
			}
		}

		self::set( (int) $first[1], (int) $first[2], '1' === $first[3], $parked );
	}

	/**
	 * Builds the URL to go to after a change.
	 *
	 * @param string $fallback "shop" for the shop page, "back" for the page without the plugin's parameters.
	 */
	private static function return_url( string $fallback ): string {
		$back = remove_query_arg( array( 'drovne_fitment_model', 'drovne_fitment_year', 'drovne_fitment_show', 'drovne_fitment_clear', 'drovne_fitment_return' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated as a local URL below.
		$wanted = isset( $_GET['drovne_fitment_return'] ) ? esc_url_raw( wp_unslash( $_GET['drovne_fitment_return'] ) ) : '';
		if ( '' !== $wanted ) {
			return wp_validate_redirect( $wanted, home_url( '/' ) );
		}

		if ( 'shop' === $fallback ) {
			$shop = wc_get_page_permalink( 'shop' );

			return $shop ? $shop : home_url( '/' );
		}

		return wp_validate_redirect( $back, home_url( '/' ) );
	}

	/**
	 * Writes the cookie: the new choice first, then the models chosen before. The model that was current
	 * moves into the garage, unless the choice is being removed.
	 *
	 * @param int  $model_id Model ID, 0 to remove the current choice.
	 * @param int  $year     Year, or 0.
	 * @param bool $filter   Filter the catalog.
	 */
	private static function store( int $model_id, int $year, bool $filter ): void {
		$before = self::current();
		$parked = array();
		if ( null !== $before && $model_id && $before['model']['id'] !== $model_id ) {
			$parked[ $before['model']['id'] ] = $before['year'];
		}
		foreach ( self::garage() as $old ) {
			$parked[ $old['model']['id'] ] = $old['year'];
		}

		self::set( $model_id, $year, $filter, $parked );
		$value = self::cookie_value();
		$empty = '' === $value;

		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$empty ? '' : $value,
				array(
					'expires'  => $empty ? time() - YEAR_IN_SECONDS : time() + self::DAYS * DAY_IN_SECONDS,
					'path'     => COOKIEPATH,
					'domain'   => (string) COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * Cookie value for the choice and garage of this request, or empty when there is nothing to keep.
	 */
	public static function cookie_value(): string {
		$current = self::current();
		if ( null === $current && ! self::$parked ) {
			return '';
		}

		$value = null !== $current ? $current['model']['id'] . '-' . $current['year'] . '-' . ( $current['filter'] ? '1' : '0' ) : '0-0-0';
		foreach ( (array) self::$parked as $id => $year ) {
			$value .= '_' . $id . '-' . $year;
		}

		return $value;
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url Local URL.
	 */
	private static function redirect( string $url ): void {
		nocache_headers();
		wp_safe_redirect( $url );
		exit;
	}
}
