<?php
/**
 * What customers see.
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
 * The model banner on catalog pages, the fit notice and the compatibility tab on product pages.
 */
final class Storefront {

	/**
	 * Whether the banner was printed in this request.
	 *
	 * @var bool
	 */
	private static bool $banner_done = false;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_before_main_content', array( self::class, 'print_banner' ), 30 );
		add_action( 'woocommerce_before_shop_loop', array( self::class, 'print_banner' ), 5 );
		add_action( 'woocommerce_no_products_found', array( self::class, 'print_banner' ), 5 );
		add_filter( 'render_block_woocommerce/store-notices', array( self::class, 'banner_in_block' ) );
		add_action( 'woocommerce_single_product_summary', array( self::class, 'print_fit_notice' ), 11 );
		add_filter( 'woocommerce_product_tabs', array( self::class, 'add_tab' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'maybe_enqueue' ) );
	}

	/**
	 * Registers and loads the front stylesheet.
	 */
	public static function enqueue_style(): void {
		wp_enqueue_style( 'drovne-fitment-front', plugins_url( 'assets/css/front.css', DROVNE_FITMENT_FILE ), array(), DROVNE_FITMENT_VERSION );
	}

	/**
	 * Loads the stylesheet on catalog and product pages, where the banner and the notice appear.
	 */
	public static function maybe_enqueue(): void {
		if ( is_product() || ( null !== Selection::current() && ( is_shop() || is_product_taxonomy() || is_search() ) ) || ( is_search() && Settings::on( 'code_search' ) ) ) {
			self::enqueue_style();
		}
		if ( is_product() && Settings::on( 'show_tab' ) ) {
			wp_enqueue_script( 'drovne-fitment-product', plugins_url( 'assets/js/product.js', DROVNE_FITMENT_FILE ), array(), DROVNE_FITMENT_VERSION, array( 'in_footer' => true ) );
		}
	}

	/**
	 * Prints the banner on catalog pages of classic themes.
	 */
	public static function print_banner(): void {
		if ( self::$banner_done || is_product() ) {
			return;
		}

		$html = self::banner();
		if ( '' !== $html ) {
			self::$banner_done = true;
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- banner() escapes every part.
		}
	}

	/**
	 * Adds the banner after the store notices of block themes.
	 *
	 * @param string $content Rendered block.
	 */
	public static function banner_in_block( $content ): string {
		$content = (string) $content;
		if ( self::$banner_done || is_product() ) {
			return $content;
		}

		$html = self::banner();
		if ( '' === $html ) {
			return $content;
		}
		self::$banner_done = true;

		return $content . $html;
	}

	/**
	 * Builds the banner: the chosen model with a link to show everything or only what fits, and the code match of a search.
	 */
	public static function banner(): string {
		$listing = is_shop() || is_product_taxonomy() || is_search();
		if ( ! $listing ) {
			return '';
		}

		$parts  = array();
		$match  = Code_Search::match();
		$choice = Selection::current();

		if ( null !== $match && $match['ids'] ) {
			$count   = count( $match['ids'] );
			$parts[] = '<p class="drovne-fitment-banner-code">' . esc_html(
				sprintf(
					/* translators: 1: searched code, 2: number of products. */
					_n( 'Code %1$s: %2$d part carries this original or equivalent code.', 'Code %1$s: %2$d parts carry this original or equivalent code.', $count, 'drovne-fitment-for-woocommerce' ),
					$match['key'],
					$count
				)
			) . '</p>';
		}

		if ( null !== $choice && Settings::on( 'filter_catalog' ) ) {
			$filtering = Selection::filtering();
			$text      = $filtering
				/* translators: %s: model name with year. */
				? __( 'Showing parts that fit your %s.', 'drovne-fitment-for-woocommerce' )
				/* translators: %s: model name with year. */
				: __( 'Showing all products. Your saved choice: %s.', 'drovne-fitment-for-woocommerce' );
			$toggle = $filtering
				? '<a href="' . esc_url( add_query_arg( 'drovne_fitment_show', 'all' ) ) . '">' . esc_html__( 'Show all products', 'drovne-fitment-for-woocommerce' ) . '</a>'
				: '<a href="' . esc_url( add_query_arg( 'drovne_fitment_show', 'mine' ) ) . '">' . esc_html__( 'Show only parts that fit', 'drovne-fitment-for-woocommerce' ) . '</a>';

			$parts[] = '<p class="drovne-fitment-banner-model"><span>' . sprintf( esc_html( $text ), '<strong>' . esc_html( Selection::label() ) . '</strong>' ) . '</span> <span class="drovne-fitment-banner-links">' . $toggle
				. ' <a href="' . esc_url( add_query_arg( 'drovne_fitment_clear', '1' ) ) . '">' . esc_html__( 'Remove', 'drovne-fitment-for-woocommerce' ) . '</a></span></p>';
		}

		if ( ! $parts ) {
			return '';
		}

		self::enqueue_style();

		return '<div class="drovne-fitment-banner" role="status">' . implode( '', $parts ) . '</div>';
	}

	/**
	 * Prints under the price whether the product fits the chosen model, and its original codes.
	 */
	public static function print_fit_notice(): void {
		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$id    = $product->get_id();
		$lines = array();

		if ( Settings::on( 'show_badge' ) ) {
			$rows   = Fitments::for_product( $id );
			$choice = Selection::current();

			if ( Fitments::is_universal( $id ) ) {
				$lines[] = self::badge( 'good', __( 'Universal part', 'drovne-fitment-for-woocommerce' ) );
			} elseif ( $rows && null !== $choice ) {
				$fits    = Fitments::fits( $id, $choice['model']['id'], $choice['year'] );
				$lines[] = self::badge(
					$fits ? 'good' : 'bad',
					sprintf(
						/* translators: %s: model name with year. */
						$fits ? __( 'Fits your %s', 'drovne-fitment-for-woocommerce' ) : __( 'Does not fit your %s', 'drovne-fitment-for-woocommerce' ),
						Selection::label()
					),
					Settings::on( 'show_tab' ) ? __( 'See compatibility', 'drovne-fitment-for-woocommerce' ) : ''
				);
			} elseif ( $rows ) {
				$count   = count( $rows );
				$lines[] = self::badge(
					'',
					sprintf(
						/* translators: %d: number of models. */
						_n( 'Compatible with %d model', 'Compatible with %d models', $count, 'drovne-fitment-for-woocommerce' ),
						$count
					),
					Settings::on( 'show_tab' ) ? __( 'See compatibility', 'drovne-fitment-for-woocommerce' ) : ''
				);
			}
		}

		if ( Settings::on( 'show_codes' ) ) {
			$originals = array();
			foreach ( Codes::for_product( $id ) as $code ) {
				if ( Codes::ORIGINAL === $code['kind'] ) {
					$originals[] = trim( $code['brand'] . ' ' . $code['code'] );
				}
			}
			if ( $originals ) {
				$lines[] = '<p class="drovne-fitment-oe">' . esc_html(
					sprintf(
						/* translators: %s: list of original codes, such as "Maker 1234567". */
						_n( 'Replaces original code %s', 'Replaces original codes %s', count( $originals ), 'drovne-fitment-for-woocommerce' ),
						implode( ', ', $originals )
					)
				) . '</p>';
			}
		}

		if ( $lines ) {
			echo '<div class="drovne-fitment-summary">' . implode( '', $lines ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every line is escaped where it is built.
		}
	}

	/**
	 * Builds a fit badge.
	 *
	 * @param string $tone good, bad or empty.
	 * @param string $text Text.
	 * @param string $link Text of the link to the tab, or empty.
	 */
	private static function badge( string $tone, string $text, string $link = '' ): string {
		$html = '<p class="drovne-fitment-badge' . ( '' !== $tone ? ' is-' . esc_attr( $tone ) : '' ) . '"><span>' . esc_html( $text ) . '</span>';
		if ( '' !== $link ) {
			$html .= ' <a href="#tab-title-drovne_fitment" data-drovne-fitment-open-tab>' . esc_html( $link ) . '</a>';
		}

		return $html . '</p>';
	}

	/**
	 * Adds the compatibility tab when the product has fitments or codes.
	 *
	 * @param mixed $tabs Product tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_tab( $tabs ): array {
		global $product;

		$tabs = is_array( $tabs ) ? $tabs : array();
		if ( ! Settings::on( 'show_tab' ) || ! $product instanceof \WC_Product ) {
			return $tabs;
		}

		$id = $product->get_id();
		if ( ! Fitments::for_product( $id ) && ! ( Settings::on( 'show_codes' ) && Codes::for_product( $id ) ) ) {
			return $tabs;
		}

		$tabs['drovne_fitment'] = array(
			'title'    => __( 'Compatibility', 'drovne-fitment-for-woocommerce' ),
			'priority' => 25,
			'callback' => array( self::class, 'render_tab' ),
		);

		return $tabs;
	}

	/**
	 * Prints the compatibility tab.
	 */
	public static function render_tab(): void {
		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$id        = $product->get_id();
		$rows      = Fitments::for_product( $id );
		$universal = Fitments::is_universal( $id );
		$models    = Models::get_many( array_column( $rows, 'model_id' ) );
		$codes     = Settings::on( 'show_codes' ) ? Codes::for_product( $id ) : array();
		$choice    = Selection::current();

		$list = array();
		foreach ( $rows as $row ) {
			if ( isset( $models[ $row['model_id'] ] ) ) {
				$list[] = $row + array( 'model' => $models[ $row['model_id'] ] );
			}
		}
		usort(
			$list,
			static function ( array $a, array $b ): int {
				$by_name = strnatcasecmp( Models::name( $a['model'] ), Models::name( $b['model'] ) );

				return 0 !== $by_name ? $by_name : $a['year_from'] <=> $b['year_from'];
			}
		);
		$has_notes = (bool) array_filter( array_column( $list, 'note' ) );
		$years     = Settings::on( 'use_years' );
		$count     = Settings::levels();
		$pages     = Model_Pages::enabled();
		?>
		<div class="drovne-fitment-tab">
			<h2><?php esc_html_e( 'Compatibility', 'drovne-fitment-for-woocommerce' ); ?></h2>
			<?php if ( $universal ) : ?>
				<p><?php esc_html_e( 'This is a universal part.', 'drovne-fitment-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<?php if ( $list ) : ?>
				<?php if ( count( $list ) > 8 ) : ?>
					<p class="drovne-fitment-tab-search">
						<label>
							<span class="screen-reader-text"><?php esc_html_e( 'Search the list', 'drovne-fitment-for-woocommerce' ); ?></span>
							<input type="search" placeholder="<?php esc_attr_e( 'Search the list', 'drovne-fitment-for-woocommerce' ); ?>" data-drovne-fitment-search />
						</label>
					</p>
				<?php endif; ?>
				<div class="drovne-fitment-table-wrap">
					<table class="drovne-fitment-table" data-drovne-fitment-table>
						<thead>
							<tr>
								<?php for ( $level = 1; $level <= $count; $level++ ) : ?>
									<th scope="col"><?php echo esc_html( Settings::level_label( $level ) ); ?></th>
								<?php endfor; ?>
								<?php if ( $years ) : ?>
									<th scope="col"><?php esc_html_e( 'Years', 'drovne-fitment-for-woocommerce' ); ?></th>
								<?php endif; ?>
								<?php if ( $has_notes ) : ?>
									<th scope="col"><?php esc_html_e( 'Note', 'drovne-fitment-for-woocommerce' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $list as $row ) :
								$yours = null !== $choice && $choice['model']['id'] === $row['model_id'] && Fitments::year_matches( $row, $choice['year'] );
								?>
								<tr<?php echo $yours ? ' class="is-yours"' : ''; ?>>
									<?php foreach ( $row['model']['names'] as $position => $name ) : ?>
										<td>
											<?php if ( $pages && count( $row['model']['names'] ) - 1 === $position ) : ?>
												<a href="<?php echo esc_url( Model_Pages::url( $row['model']['names'] ) ); ?>"><?php echo esc_html( $name ); ?></a>
											<?php else : ?>
												<?php echo esc_html( $name ); ?>
											<?php endif; ?>
											<?php if ( $yours && count( $row['model']['names'] ) - 1 === $position ) : ?>
												<span class="drovne-fitment-yours"><?php esc_html_e( 'Your choice', 'drovne-fitment-for-woocommerce' ); ?></span>
											<?php endif; ?>
										</td>
									<?php endforeach; ?>
									<?php if ( $years ) : ?>
										<td><?php echo esc_html( '' !== Models::years( $row['year_from'], $row['year_to'] ) ? Models::years( $row['year_from'], $row['year_to'] ) : __( 'All years', 'drovne-fitment-for-woocommerce' ) ); ?></td>
									<?php endif; ?>
									<?php if ( $has_notes ) : ?>
										<td><?php echo esc_html( $row['note'] ); ?></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="drovne-fitment-tab-empty" hidden data-drovne-fitment-empty><?php esc_html_e( 'Nothing matches your search.', 'drovne-fitment-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<?php if ( $codes ) : ?>
				<h3><?php esc_html_e( 'Reference codes', 'drovne-fitment-for-woocommerce' ); ?></h3>
				<div class="drovne-fitment-table-wrap">
					<table class="drovne-fitment-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Type', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Brand', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Code', 'drovne-fitment-for-woocommerce' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $codes as $code ) : ?>
								<tr>
									<td><?php echo esc_html( Codes::kind_label( $code['kind'] ) ); ?></td>
									<td><?php echo esc_html( $code['brand'] ); ?></td>
									<td><?php echo esc_html( $code['code'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
