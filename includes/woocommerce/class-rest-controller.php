<?php
/**
 * REST routes.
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
 * Routes under drovne-fitment/v1: the public model lists the finder and the product editor read, and the
 * import progress for shop managers.
 */
final class Rest_Controller {

	public const NAMESPACE = 'drovne-fitment/v1';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Declares the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/options',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'options' ),
				// The model list is public catalog data, the same the finder prints on the page.
				'permission_callback' => '__return_true',
				'args'                => array(
					'path' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'maxItems' => Settings::MAX_LEVELS - 1,
						'default'  => array(),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/import',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'import_status' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	/**
	 * Returns the import progress, for the page that follows a running import.
	 */
	public static function import_status(): \WP_REST_Response {
		return new \WP_REST_Response( Importer::state() );
	}

	/**
	 * Lists what a customer can choose after the names already chosen.
	 *
	 * Before the last level the answer is a list of names. At the last level it is a list of models,
	 * each with its ID, its last name and the years a customer can choose.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function options( \WP_REST_Request $request ): \WP_REST_Response {
		$path = Models::clean_path( $request->get_param( 'path' ) );
		if ( null === $path ) {
			return self::cacheable( array() );
		}

		return self::cacheable( Cascade::list_for( $path ) );
	}

	/**
	 * Wraps public data with a short cache lifetime.
	 *
	 * @param mixed $data Data.
	 */
	private static function cacheable( $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'public, max-age=300' );

		return $response;
	}
}
