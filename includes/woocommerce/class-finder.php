<?php
/**
 * Model finder.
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
 * The model form, one list per level and the year, as a block and as the [drovne_fitment_finder] shortcode.
 */
final class Finder {

	public const BLOCK     = 'drovne-fitment/finder';
	public const SHORTCODE = 'drovne_fitment_finder';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Registers the block from its block.json, with the editor script that needs no build step.
	 */
	public static function register_block(): void {
		$base = dirname( DROVNE_FITMENT_FILE );

		$src = plugins_url( 'assets/blocks/finder/index.js', DROVNE_FITMENT_FILE );
		if ( '' === $src ) {
			return;
		}

		wp_register_script(
			'drovne-fitment-finder-editor',
			$src,
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			DROVNE_FITMENT_VERSION,
			true
		);
		wp_set_script_translations( 'drovne-fitment-finder-editor', 'drovne-fitment-for-woocommerce', $base . '/languages' );

		register_block_type(
			$base . '/assets/blocks/finder',
			array(
				'render_callback' => array( self::class, 'render_block' ),
			)
		);
	}

	/**
	 * Renders the block.
	 *
	 * @param mixed $attributes Block attributes.
	 */
	public static function render_block( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();

		return self::render(
			array(
				'title' => isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
				'stay'  => ! empty( $attributes['stay'] ),
			),
			get_block_wrapper_attributes( array( 'class' => 'drovne-fitment-finder-block' ) )
		);
	}

	/**
	 * Renders the shortcode.
	 *
	 * @param array<string, string>|string $atts Attributes: title, stay="yes".
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'title' => '',
				'stay'  => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		return self::render(
			array(
				'title' => (string) $atts['title'],
				'stay'  => in_array( strtolower( (string) $atts['stay'] ), array( 'yes', '1', 'true' ), true ),
			),
			'class="drovne-fitment-finder-block"'
		);
	}

	/**
	 * Prints the form: one list per level, then the year. The server fills the first list and, when the visitor
	 * already chose a model, every list down to it; the script fills the next list after each choice.
	 *
	 * @param array{title: string, stay: bool} $options Title and whether to stay on the page after choosing.
	 * @param string                           $wrapper Escaped attributes of the outer element.
	 */
	public static function render( array $options, string $wrapper ): string {
		$first = Cascade::list_for( array() );
		if ( ! $first ) {
			return current_user_can( 'manage_woocommerce' ) ? '<p class="drovne-fitment-note">' . esc_html__( 'The parts finder appears here once you add models in WooCommerce > Fitment.', 'drovne-fitment-for-woocommerce' ) . '</p>' : '';
		}

		self::enqueue();

		$choice = Selection::current();
		$garage = Selection::garage();
		$levels = Settings::levels();
		$path   = null !== $choice && count( $choice['model']['names'] ) === $levels ? $choice['model']['names'] : array();
		$title  = '' !== $options['title'] ? $options['title'] : __( 'Find compatible parts', 'drovne-fitment-for-woocommerce' );
		$id     = wp_unique_id( 'drovne-fitment-finder-' );
		$years  = array();
		if ( $path && Settings::on( 'use_years' ) ) {
			$years = Models::selectable_years( $choice['model'] );
		}

		ob_start();
		?>
		<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by get_block_wrapper_attributes() or a fixed string. ?>>
			<form class="drovne-fitment-finder" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" data-drovne-fitment-finder>
				<p class="drovne-fitment-finder-title"><?php echo esc_html( $title ); ?></p>
				<?php if ( null !== $choice ) : ?>
					<p class="drovne-fitment-finder-current">
						<span><?php esc_html_e( 'Your choice:', 'drovne-fitment-for-woocommerce' ); ?></span>
						<strong><?php echo esc_html( Selection::label() ); ?></strong>
						<a href="<?php echo esc_url( add_query_arg( 'drovne_fitment_clear', '1' ) ); ?>"><?php esc_html_e( 'Remove', 'drovne-fitment-for-woocommerce' ); ?></a>
					</p>
				<?php endif; ?>
				<?php if ( $garage ) : ?>
					<div class="drovne-fitment-garage">
						<span><?php esc_html_e( 'Your other models:', 'drovne-fitment-for-woocommerce' ); ?></span>
						<?php foreach ( $garage as $parked ) : ?>
							<a class="drovne-fitment-garage-model" href="<?php echo esc_url( Selection::choose_url( $parked['model']['id'], $parked['year'] ) ); ?>"><?php echo esc_html( Selection::label( $parked['model'], $parked['year'] ) ); ?></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<div class="drovne-fitment-finder-fields">
					<?php
					for ( $level = 1; $level <= $levels; $level++ ) {
						$choices = 1 === $level ? $first : ( $path ? Cascade::list_for( array_slice( $path, 0, $level - 1 ) ) : array() );
						self::level_field( $id, $level, $level === $levels, $choices, $path ? ( $level === $levels ? (string) $choice['model']['id'] : $path[ $level - 1 ] ) : '' );
					}
					?>
					<?php if ( Settings::on( 'use_years' ) ) : ?>
						<label class="drovne-fitment-finder-field" for="<?php echo esc_attr( $id . '-year' ); ?>">
							<span><?php echo esc_html( __( 'Year', 'drovne-fitment-for-woocommerce' ) ); ?></span>
							<select id="<?php echo esc_attr( $id . '-year' ); ?>" name="drovne_fitment_year" data-fit-year <?php disabled( ! $years ); ?>>
								<option value=""><?php esc_html_e( 'Any year', 'drovne-fitment-for-woocommerce' ); ?></option>
								<?php foreach ( $years as $year ) : ?>
									<option value="<?php echo esc_attr( (string) $year ); ?>" <?php selected( $choice['year'], $year ); ?>><?php echo esc_html( (string) $year ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
					<button type="submit" class="drovne-fitment-finder-submit wp-element-button" <?php disabled( ! $path ); ?>><?php esc_html_e( 'Show parts', 'drovne-fitment-for-woocommerce' ); ?></button>
				</div>
				<?php if ( $options['stay'] ) : ?>
					<input type="hidden" name="drovne_fitment_return" value="<?php echo esc_url( remove_query_arg( array( 'drovne_fitment_clear', 'drovne_fitment_show' ) ) ); ?>" />
				<?php endif; ?>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Prints the list of one level. Only the last one is sent: it holds the model ID.
	 *
	 * @param string                                                        $id       Form ID.
	 * @param int                                                           $level    Level, from 1.
	 * @param bool                                                          $last     Whether this is the last level.
	 * @param array<int, string|array{id: int, name: string, years: int[]}> $choices     Choices, empty while the level before is not chosen.
	 * @param string                                                        $selected Chosen name, or model ID on the last level.
	 */
	private static function level_field( string $id, int $level, bool $last, array $choices, string $selected ): void {
		$field = $id . '-level-' . $level;
		?>
		<label class="drovne-fitment-finder-field" for="<?php echo esc_attr( $field ); ?>">
			<span><?php echo esc_html( Settings::level_label( $level ) ); ?></span>
			<select id="<?php echo esc_attr( $field ); ?>" <?php echo $last ? 'name="drovne_fitment_model" data-fit-last' : ''; ?> data-fit-level="<?php echo esc_attr( (string) $level ); ?>" required <?php disabled( ! $choices ); ?>>
				<option value=""><?php esc_html_e( 'Choose…', 'drovne-fitment-for-woocommerce' ); ?></option>
				<?php Cascade::options( $choices, $selected ); ?>
			</select>
		</label>
		<?php
	}

	/**
	 * Loads the finder assets.
	 */
	private static function enqueue(): void {
		Storefront::enqueue_style();
		Cascade::register_script();
		wp_enqueue_script( 'drovne-fitment-finder', plugins_url( 'assets/js/finder.js', DROVNE_FITMENT_FILE ), array( Cascade::SCRIPT ), DROVNE_FITMENT_VERSION, array( 'in_footer' => true ) );
	}
}
