<?php
/**
 * Linked lists of levels.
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
 * One list per level, each filled from the choice above it. The product editor uses it, and so will the finder.
 *
 * The page prints the lists it already knows; the script asks the REST route for the rest.
 */
final class Cascade {

	public const SCRIPT = 'drovne-fitment-cascade';

	/**
	 * What can be chosen after a clean path: names before the last level, models at the last one.
	 *
	 * @param string[] $path Names already chosen, from the first level.
	 * @return array<int, string|array{id: int, name: string, years: int[]}>
	 */
	public static function list_for( array $path ): array {
		if ( count( $path ) < Settings::levels() - 1 ) {
			return Models::options( $path );
		}

		$out = array();
		foreach ( Models::under( $path ) as $model ) {
			$out[] = array(
				'id'    => $model['id'],
				'name'  => Models::last_name( $model ),
				'years' => Settings::on( 'use_years' ) ? Models::selectable_years( $model ) : array(),
			);
		}

		return $out;
	}

	/**
	 * Prints the options of one list.
	 *
	 * @param array<int, string|array{id: int, name: string, years: int[]}> $choices  Names, or models at the last level.
	 * @param string                                                        $selected Chosen name, or model ID at the last level.
	 */
	public static function options( array $choices, string $selected ): void {
		foreach ( $choices as $choice ) {
			if ( is_array( $choice ) ) {
				printf(
					'<option value="%1$s" data-years="%2$s"%3$s>%4$s</option>',
					esc_attr( (string) $choice['id'] ),
					esc_attr( (string) wp_json_encode( $choice['years'] ) ),
					selected( (string) $choice['id'], $selected, false ),
					esc_html( $choice['name'] )
				);
			} else {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $choice ), selected( $choice, $selected, false ), esc_html( $choice ) );
			}
		}
	}

	/**
	 * Registers the script that links the lists.
	 */
	public static function register_script(): void {
		if ( wp_script_is( self::SCRIPT, 'registered' ) ) {
			return;
		}

		$src = plugins_url( 'assets/js/cascade.js', DROVNE_FITMENT_FILE );
		if ( '' === $src ) {
			return;
		}

		wp_register_script( self::SCRIPT, $src, array(), DROVNE_FITMENT_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			self::SCRIPT,
			'drovneFitmentCascadeConfig',
			array(
				'url'    => esc_url_raw( rest_url( Rest_Controller::NAMESPACE . '/options' ) ),
				'choose' => __( 'Choose…', 'drovne-fitment-for-woocommerce' ),
				'any'    => __( 'Any year', 'drovne-fitment-for-woocommerce' ),
				'error'  => __( 'The list could not be loaded. Please try again.', 'drovne-fitment-for-woocommerce' ),
			)
		);
	}
}
