<?php
/**
 * A page for each model.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Models;
use Drovne\Fitment\Schema;
use Drovne\Fitment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pages such as /parts/maker/model-125/ that list the parts of a model, for customers who search a model on
 * a search engine. Every level has its page: /parts/maker/ lists the models of Maker and their parts.
 *
 * The pages live under one real WordPress page, created when the shop turns them on, so they render in any
 * theme, and renaming that page's slug renames the base of every address. Each page gets its own title,
 * description, canonical address and breadcrumbs, and joins the WordPress sitemap. A page without parts
 * made for it (universal parts do not count) asks search engines not to index it.
 *
 * @phpstan-type Place array{names: string[], model: array{id: int, names: string[], year_from: int, year_to: int, ktype: int}|null}
 */
final class Model_Pages {

	public const OPTION    = 'drovne_fitment_models_page';
	public const QUERY_VAR = 'drovne_fitment_path';
	public const SHORTCODE = 'drovne_fitment_models';

	/**
	 * Option that asks for the rewrite rules to be rebuilt on the next request.
	 */
	private const FLUSH = 'drovne_fitment_flush_rules';

	/**
	 * Products listed on one page.
	 */
	private const PER_PAGE = 24;

	/**
	 * Place resolved in this request; false when not resolved yet.
	 *
	 * @var array<string, mixed>|null|false
	 */
	private static $place = false;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'rewrite' ) );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( 'post_updated', array( self::class, 'page_changed' ) );
		add_action( 'wp_sitemaps_init', array( self::class, 'sitemap' ) );

		if ( ! is_admin() ) {
			add_action( 'template_redirect', array( self::class, 'not_found' ) );
			add_filter( 'document_title_parts', array( self::class, 'document_title' ) );
			add_filter( 'the_title', array( self::class, 'page_title' ), 10, 2 );
			add_filter( 'get_canonical_url', array( self::class, 'canonical' ), 10, 2 );
			add_filter( 'wp_robots', array( self::class, 'robots' ) );
			add_action( 'wp_head', array( self::class, 'head' ) );
		}
	}

	/**
	 * Tells whether the pages are on and their page exists.
	 */
	public static function enabled(): bool {
		return Settings::on( 'model_pages' ) && self::page_id() > 0;
	}

	/**
	 * ID of the page the model pages live under, or 0.
	 */
	public static function page_id(): int {
		$id   = (int) get_option( self::OPTION, 0 );
		$page = $id ? get_post( $id ) : null;

		return $page instanceof \WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status ? $id : 0;
	}

	/**
	 * Creates the page when the pages are turned on and it does not exist yet. Its title and slug use the
	 * site's language, such as "Parts" and /parts/.
	 */
	public static function ensure_page(): void {
		if ( self::page_id() ) {
			return;
		}

		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Parts', 'drovne-fitment-for-woocommerce' ),
				'post_content' => '<!-- wp:shortcode -->[' . self::SHORTCODE . ']<!-- /wp:shortcode -->',
			)
		);
		if ( $id > 0 ) {
			update_option( self::OPTION, $id, false );
		}
		self::schedule_flush();
	}

	/**
	 * Asks for the rewrite rules to be rebuilt on the next request, after the rules of this one are known.
	 */
	public static function schedule_flush(): void {
		update_option( self::FLUSH, 1, false );
	}

	/**
	 * Rebuilds the rules when the page's address changes.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function page_changed( $post_id ): void {
		$page = (int) get_option( self::OPTION, 0 );
		if ( $page && $page === (int) $post_id ) {
			self::schedule_flush();
		}
	}

	/**
	 * Adds the rule that sends /parts/anything/ to the page, with the rest of the address as the path.
	 */
	public static function rewrite(): void {
		$page = self::page_id();
		if ( $page && Settings::on( 'model_pages' ) ) {
			$uri = get_page_uri( $page );
			if ( is_string( $uri ) && '' !== $uri ) {
				add_rewrite_rule( '^' . preg_quote( $uri, '#' ) . '/(.+?)/?$', 'index.php?page_id=' . $page . '&' . self::QUERY_VAR . '=$matches[1]', 'top' );
			}
		}

		if ( get_option( self::FLUSH ) ) {
			delete_option( self::FLUSH );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Declares the query variable.
	 *
	 * @param mixed $vars Public query variables.
	 * @return string[]
	 */
	public static function query_vars( $vars ): array {
		$vars   = is_array( $vars ) ? $vars : array();
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Address of a page: the base page for no names, a level page for some, a model page for all.
	 *
	 * @param string[] $names Names from the first level.
	 */
	public static function url( array $names ): string {
		$base = (string) get_permalink( self::page_id() );
		if ( ! $names ) {
			return $base;
		}

		return trailingslashit( trailingslashit( $base ) . implode( '/', array_map( 'sanitize_title', $names ) ) );
	}

	/**
	 * Finds the names behind the slugs of an address, level by level. Null when a slug matches nothing.
	 *
	 * @param string[] $slugs Slugs from the first level.
	 * @return Place|null
	 */
	public static function resolve( array $slugs ): ?array {
		$levels = Settings::levels();
		if ( ! $slugs || count( $slugs ) > $levels ) {
			return null;
		}

		$names = array();
		$model = null;
		foreach ( array_values( $slugs ) as $depth => $slug ) {
			$found = null;
			if ( $depth < $levels - 1 ) {
				foreach ( Models::options( $names ) as $name ) {
					if ( sanitize_title( $name ) === $slug ) {
						$found = $name;
						break;
					}
				}
			} else {
				foreach ( Models::under( $names ) as $candidate ) {
					if ( sanitize_title( Models::last_name( $candidate ) ) === $slug ) {
						$found = Models::last_name( $candidate );
						$model = $candidate;
						break;
					}
				}
			}
			if ( null === $found ) {
				return null;
			}
			$names[] = $found;
		}

		return array(
			'names' => $names,
			'model' => $model,
		);
	}

	/**
	 * Place of the main request: null on the base page or any other page; false never reaches callers.
	 *
	 * @return Place|null
	 */
	public static function current(): ?array {
		if ( false === self::$place ) {
			self::$place = null;
			$raw         = (string) get_query_var( self::QUERY_VAR );
			if ( '' !== $raw && self::page_id() && (int) get_queried_object_id() === self::page_id() ) {
				$slugs       = array_values( array_filter( array_map( 'sanitize_title', explode( '/', $raw ) ) ) );
				self::$place = self::resolve( $slugs );
			}
		}

		/**
		 * The place in its final shape.
		 *
		 * @var Place|null
		 */
		return self::$place;
	}

	/**
	 * Forgets the place of this request, between tests.
	 */
	public static function reset(): void {
		self::$place = false;
	}

	/**
	 * Answers 404 for an address under the page that names nothing.
	 */
	public static function not_found(): void {
		global $wp_query;

		if ( '' === (string) get_query_var( self::QUERY_VAR ) || ! is_page( self::page_id() ) ) {
			return;
		}
		if ( ! self::enabled() || null === self::current() ) {
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * Name of a place for people, such as "Maker Model 125".
	 *
	 * @param array{names: string[]} $place Place.
	 */
	public static function name( array $place ): string {
		return implode( ' ', $place['names'] );
	}

	/**
	 * Products made for the models of a place, without universal parts. Published products only.
	 *
	 * @param string[] $names Names from the first level.
	 * @return int[]
	 */
	public static function products( array $names ): array {
		global $wpdb;

		$models = Models::ids_with_prefix( $names );
		if ( ! $models ) {
			return array();
		}

		$key = 'page-products:' . md5( Models::path( $names ) ) . ':' . wp_cache_get_last_changed( Models::CACHE_GROUP ) . ':' . wp_cache_get_last_changed( Fitments::CACHE_KEY );
		$ids = wp_cache_get( $key, Models::CACHE_GROUP );
		if ( ! is_array( $ids ) ) {
			$ids = array();
			foreach ( array_chunk( $models, 1000 ) as $chunk ) {
				$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table joined to posts; one %d placeholder per model; cached right below.
				$found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT f.product_id FROM %i f JOIN %i p ON p.ID = f.product_id WHERE p.post_status = 'publish' AND f.model_id IN ($placeholders)", Schema::fitments(), $wpdb->posts, ...$chunk ) );
				$ids   = array_merge( $ids, array_map( 'intval', (array) $found ) );
			}
			$ids = array_values( array_unique( $ids ) );
			wp_cache_set( $key, $ids, Models::CACHE_GROUP );
		}

		return $ids;
	}

	/**
	 * Prints a page: the breadcrumbs, the next level or the models, and the parts.
	 */
	public static function shortcode(): string {
		if ( ! self::enabled() ) {
			return '';
		}

		$place = self::current();
		$names = null !== $place ? $place['names'] : array();
		$depth = count( $names );
		$last  = Settings::levels() - 1 === $depth;

		Storefront::enqueue_style();
		ob_start();
		?>
		<div class="drovne-fitment-page">
			<?php if ( $names ) : ?>
				<nav class="drovne-fitment-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumbs', 'drovne-fitment-for-woocommerce' ); ?>">
					<?php foreach ( self::crumbs( $names ) as $index => $crumb ) : ?>
						<?php if ( $index ) : ?>
							<span aria-hidden="true">›</span>
						<?php endif; ?>
						<?php if ( '' === $crumb['url'] ) : ?>
							<span aria-current="page"><?php echo esc_html( $crumb['name'] ); ?></span>
						<?php else : ?>
							<a href="<?php echo esc_url( $crumb['url'] ); ?>"><?php echo esc_html( $crumb['name'] ); ?></a>
						<?php endif; ?>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php
			$children = null !== $place && null !== $place['model'] ? array() : ( $last ? Models::under( $names ) : Models::options( $names ) );
			if ( $children ) :
				?>
				<h2><?php echo esc_html( $names ? Settings::level_label( $depth + 1 ) : Settings::level_label( 1 ) ); ?></h2>
				<ul class="drovne-fitment-page-list">
					<?php foreach ( $children as $child ) : ?>
						<?php $child_name = is_array( $child ) ? Models::last_name( $child ) : (string) $child; ?>
						<li><a href="<?php echo esc_url( self::url( array_merge( $names, array( $child_name ) ) ) ); ?>"><?php echo esc_html( $child_name ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php
			if ( $names ) {
				$ids = self::products( $names );
				if ( null !== $place['model'] && $place['model']['year_from'] && '' !== Models::years( $place['model']['year_from'], $place['model']['year_to'] ) ) {
					/* translators: %s: production years, such as "1977–2011". */
					echo '<p class="drovne-fitment-page-years">' . esc_html( sprintf( __( 'Production years: %s', 'drovne-fitment-for-woocommerce' ), Models::years( $place['model']['year_from'], $place['model']['year_to'] ) ) ) . '</p>';
				}
				if ( $ids ) {
					echo '<h2>' . esc_html__( 'Compatible parts', 'drovne-fitment-for-woocommerce' ) . '</h2>';
					echo do_shortcode( '[products ids="' . esc_attr( implode( ',', $ids ) ) . '" limit="' . self::PER_PAGE . '" columns="4" paginate="true" orderby="title" order="ASC"]' );
				} else {
					echo '<p class="drovne-fitment-page-empty">' . esc_html__( 'No parts are listed for this model yet. Universal parts fit it anyway.', 'drovne-fitment-for-woocommerce' ) . '</p>';
				}
			}
			?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Breadcrumbs of a place: the base page, then one per level; the last one has no link.
	 *
	 * @param string[] $names Names from the first level.
	 * @return array<int, array{name: string, url: string}>
	 */
	public static function crumbs( array $names ): array {
		$crumbs = array(
			array(
				// The page's own title, not the one this class gives it on a model page.
				'name' => (string) get_post_field( 'post_title', self::page_id() ),
				'url'  => self::url( array() ),
			),
		);
		$count  = count( $names );
		for ( $depth = 1; $depth <= $count; $depth++ ) {
			$crumbs[] = array(
				'name' => implode( ' ', array_slice( $names, 0, $depth ) ),
				'url'  => $depth === $count ? '' : self::url( array_slice( $names, 0, $depth ) ),
			);
		}

		return $crumbs;
	}

	/**
	 * Title of the browser tab and of search results: "Parts for Maker Model 125".
	 *
	 * @param mixed $parts Title parts.
	 * @return array<string, string>
	 */
	public static function document_title( $parts ): array {
		$parts = is_array( $parts ) ? $parts : array();
		$place = self::current();
		if ( null !== $place ) {
			/* translators: %s: model name, such as "Maker Model 125". */
			$parts['title'] = sprintf( __( 'Parts for %s', 'drovne-fitment-for-woocommerce' ), self::name( $place ) );
		}

		return $parts;
	}

	/**
	 * Heading of the page itself.
	 *
	 * @param mixed $title   Title.
	 * @param mixed $post_id Post ID.
	 */
	public static function page_title( $title, $post_id = 0 ): string {
		$title = (string) $title;
		$place = self::current();
		$page  = self::page_id();
		if ( null === $place || $page !== (int) $post_id || ! in_the_loop() ) {
			return $title;
		}

		/* translators: %s: model name, such as "Maker Model 125". */
		return sprintf( __( 'Parts for %s', 'drovne-fitment-for-woocommerce' ), self::name( $place ) );
	}

	/**
	 * Canonical address of a level or model page: its own, not the base page's.
	 *
	 * @param mixed $url  Canonical URL.
	 * @param mixed $post Post.
	 */
	public static function canonical( $url, $post = null ): string {
		$place = self::current();
		$page  = self::page_id();
		if ( null !== $place && $post instanceof \WP_Post && $page === $post->ID ) {
			return self::url( $place['names'] );
		}

		return (string) $url;
	}

	/**
	 * Asks search engines not to index a page without parts made for it.
	 *
	 * @param mixed $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( $robots ): array {
		$robots = is_array( $robots ) ? $robots : array();
		$place  = self::current();
		if ( null !== $place && ! self::products( $place['names'] ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}

		return $robots;
	}

	/**
	 * Prints the description and the breadcrumbs for search engines.
	 */
	public static function head(): void {
		$place = self::current();
		if ( null === $place ) {
			return;
		}

		$count       = count( self::products( $place['names'] ) );
		$description = $count
			? sprintf(
				/* translators: 1: model name, 2: number of parts. */
				_n( 'Parts that fit the %1$s: %2$d compatible part, with years and fitting notes.', 'Parts that fit the %1$s: %2$d compatible parts, with years and fitting notes.', $count, 'drovne-fitment-for-woocommerce' ),
				self::name( $place ),
				$count
			)
			/* translators: %s: model name. */
			: sprintf( __( 'Parts that fit the %s.', 'drovne-fitment-for-woocommerce' ), self::name( $place ) );
		echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";

		$items = array();
		foreach ( self::crumbs( $place['names'] ) as $index => $crumb ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $crumb['name'],
				'item'     => '' !== $crumb['url'] ? $crumb['url'] : self::url( $place['names'] ),
			);
		}
		$data = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG, so no tag can close the script.
	}

	/**
	 * Adds the pages to the WordPress sitemap.
	 *
	 * @param mixed $sitemaps Sitemaps server.
	 */
	public static function sitemap( $sitemaps ): void {
		if ( self::enabled() && $sitemaps instanceof \WP_Sitemaps && class_exists( \WP_Sitemaps_Provider::class ) ) {
			$sitemaps->registry->add_provider( Model_Sitemap::NAME, new Model_Sitemap() );
		}
	}

	/**
	 * Addresses of every page that has parts made for it: model pages and the level pages above them.
	 *
	 * @return string[]
	 */
	public static function sitemap_urls(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables joined to posts, for the sitemap only.
		$ids    = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT f.model_id FROM %i f JOIN %i p ON p.ID = f.product_id WHERE p.post_status = 'publish' AND f.model_id > 0", Schema::fitments(), $wpdb->posts ) ) );
		$urls   = array();
		$levels = Settings::levels();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			foreach ( Models::get_many( $chunk ) as $model ) {
				if ( count( $model['names'] ) !== $levels ) {
					continue;
				}
				for ( $depth = 1; $depth <= $levels; $depth++ ) {
					$urls[ self::url( array_slice( $model['names'], 0, $depth ) ) ] = true;
				}
			}
		}

		return array_keys( $urls );
	}
}
