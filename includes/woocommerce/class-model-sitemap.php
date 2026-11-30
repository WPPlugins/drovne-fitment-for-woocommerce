<?php
/**
 * Sitemap of the model pages.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the level and model pages that have parts made for them, as /wp-sitemap-drovnefitment-1.xml.
 * Loaded only from the wp_sitemaps_init hook, when the core class it extends exists.
 */
final class Model_Sitemap extends \WP_Sitemaps_Provider {

	public const NAME = 'drovnefitment';

	/**
	 * Addresses on one sitemap page.
	 */
	private const PER_PAGE = 2000;

	/**
	 * Names the provider.
	 */
	public function __construct() {
		$this->name        = self::NAME;
		$this->object_type = self::NAME;
	}

	/**
	 * Addresses of one sitemap page.
	 *
	 * @param int    $page_num       Page, from 1.
	 * @param string $object_subtype Unused: one list.
	 * @return array<int, array{loc: string}>
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		unset( $object_subtype );
		$urls = array_slice( Model_Pages::sitemap_urls(), ( max( 1, (int) $page_num ) - 1 ) * self::PER_PAGE, self::PER_PAGE );

		return array_map(
			static fn( string $url ): array => array( 'loc' => $url ),
			$urls
		);
	}

	/**
	 * Number of sitemap pages.
	 *
	 * @param string $object_subtype Unused: one list.
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		unset( $object_subtype );

		return (int) ceil( count( Model_Pages::sitemap_urls() ) / self::PER_PAGE );
	}
}
