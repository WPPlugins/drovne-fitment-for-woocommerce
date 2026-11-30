<?php
/**
 * Product edit screen.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

use Drovne\Fitment\Admin_Page;
use Drovne\Fitment\Models;
use Drovne\Fitment\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Compatibility" tab in the product data box: models, years, notes, universal switch and reference codes.
 */
final class Product_Box {

	private const NONCE = 'drovne_fitment_product';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_product_data_tabs', array( self::class, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( self::class, 'render' ) );
		add_action( 'woocommerce_process_product_meta', array( self::class, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the tab.
	 *
	 * @param mixed $tabs Tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_tab( $tabs ): array {
		$tabs = is_array( $tabs ) ? $tabs : array();

		$tabs['drovne_fitment'] = array(
			'label'    => __( 'Compatibility', 'drovne-fitment-for-woocommerce' ),
			'target'   => 'drovne_fitment_product_data',
			'class'    => array(),
			'priority' => 65,
		);

		return $tabs;
	}

	/**
	 * Loads the assets on the product edit screen only.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public static function enqueue( string $hook_suffix ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( 'drovne-fitment-admin', plugins_url( 'assets/css/admin.css', DROVNE_FITMENT_FILE ), array(), DROVNE_FITMENT_VERSION );
		Cascade::register_script();
		wp_enqueue_script( 'drovne-fitment-product-box', plugins_url( 'assets/js/product-box.js', DROVNE_FITMENT_FILE ), array( 'drovne-fitment-cascade' ), DROVNE_FITMENT_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * Prints the panel.
	 */
	public static function render(): void {
		global $post;

		$product_id = $post instanceof \WP_Post ? (int) $post->ID : 0;
		$rows       = array();
		$universal  = false;
		foreach ( Fitments::for_product( $product_id ) as $row ) {
			if ( Fitments::UNIVERSAL === $row['model_id'] ) {
				$universal = true;
			} else {
				$rows[] = $row;
			}
		}
		$models = Models::get_many( array_column( $rows, 'model_id' ) );
		$first  = Cascade::list_for( array() );
		$codes  = Codes::for_product( $product_id );
		$years  = Settings::on( 'use_years' );
		$count  = Settings::levels();
		?>
		<div id="drovne_fitment_product_data" class="panel woocommerce_options_panel hidden drovne-fitment-box">
			<?php wp_nonce_field( self::NONCE, 'drovne_fitment_product_nonce' ); ?>
			<input type="hidden" name="drovne_fitment_box" value="1" />

			<div class="drovne-fitment-box-section">
				<label class="drovne-fitment-switch">
					<input type="checkbox" name="drovne_fitment_universal" value="1" <?php checked( $universal ); ?> />
					<span>
						<strong><?php esc_html_e( 'Universal part', 'drovne-fitment-for-woocommerce' ); ?></strong>
						<span class="drovne-fitment-help"><?php esc_html_e( 'Fits every model: it stays visible whatever model the customer chooses.', 'drovne-fitment-for-woocommerce' ); ?></span>
					</span>
				</label>
			</div>

			<div class="drovne-fitment-box-section">
				<h4><?php esc_html_e( 'Compatible models', 'drovne-fitment-for-woocommerce' ); ?></h4>
				<?php if ( ! $first ) : ?>
					<p class="drovne-fitment-empty">
						<?php esc_html_e( 'There are no models yet.', 'drovne-fitment-for-woocommerce' ); ?>
						<a href="<?php echo esc_url( Admin_Page::url() ); ?>"><?php esc_html_e( 'Add models', 'drovne-fitment-for-woocommerce' ); ?></a>
					</p>
				<?php else : ?>
					<div class="drovne-fitment-box-table">
						<table>
							<thead>
								<tr>
									<?php for ( $level = 1; $level <= $count; $level++ ) : ?>
										<th scope="col"><?php echo esc_html( Settings::level_label( $level ) ); ?></th>
									<?php endfor; ?>
									<?php if ( $years ) : ?>
										<th scope="col"><?php esc_html_e( 'From year', 'drovne-fitment-for-woocommerce' ); ?></th>
										<th scope="col"><?php esc_html_e( 'To year', 'drovne-fitment-for-woocommerce' ); ?></th>
									<?php endif; ?>
									<th scope="col"><?php esc_html_e( 'Note', 'drovne-fitment-for-woocommerce' ); ?></th>
									<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'drovne-fitment-for-woocommerce' ); ?></span></th>
								</tr>
							</thead>
							<tbody data-drovne-fitment-rows>
								<?php
								foreach ( $rows as $index => $row ) {
									$model = $models[ $row['model_id'] ] ?? null;
									if ( $model ) {
										self::row( (string) $index, $model, $row );
									}
								}
								?>
							</tbody>
						</table>
						<template data-drovne-fitment-row-template>
							<?php self::row( '__i__', null, null ); ?>
						</template>
					</div>
					<p>
						<button type="button" class="button" data-drovne-fitment-add-row><?php esc_html_e( 'Add model', 'drovne-fitment-for-woocommerce' ); ?></button>
						<?php if ( $years ) : ?>
							<span class="drovne-fitment-help"><?php esc_html_e( 'Leave the years empty when the part fits every year of the model.', 'drovne-fitment-for-woocommerce' ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</div>

			<div class="drovne-fitment-box-section">
				<h4><?php esc_html_e( 'Reference codes', 'drovne-fitment-for-woocommerce' ); ?></h4>
				<p class="drovne-fitment-help"><?php esc_html_e( 'Customers find this product by searching any of these codes, with or without spaces, dots and dashes.', 'drovne-fitment-for-woocommerce' ); ?></p>
				<div class="drovne-fitment-box-table">
					<table>
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Type', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Brand', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Code', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'drovne-fitment-for-woocommerce' ); ?></span></th>
							</tr>
						</thead>
						<tbody data-drovne-fitment-codes>
							<?php
							foreach ( $codes as $index => $code ) {
								self::code_row( (string) $index, $code );
							}
							?>
						</tbody>
					</table>
					<template data-drovne-fitment-code-template>
						<?php self::code_row( '__i__', null ); ?>
					</template>
				</div>
				<p><button type="button" class="button" data-drovne-fitment-add-code><?php esc_html_e( 'Add code', 'drovne-fitment-for-woocommerce' ); ?></button></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints one fitment row: a list per level, the years and the note.
	 *
	 * @param string                                                                $index   Row index.
	 * @param array{id: int, names: string[]}|null                                  $model Saved model.
	 * @param array{model_id: int, year_from: int, year_to: int, note: string}|null $row     Saved row.
	 */
	private static function row( string $index, ?array $model, ?array $row ): void {
		$name   = 'drovne_fitment_rows[' . $index . ']';
		$levels = Settings::levels();
		$path   = null !== $model && count( $model['names'] ) === $levels ? $model['names'] : array();
		?>
		<tr data-drovne-fitment-row>
			<?php for ( $level = 1; $level <= $levels; $level++ ) : ?>
				<?php
				$last = $level === $levels;
				$list = 1 === $level || $path ? Cascade::list_for( array_slice( $path, 0, $level - 1 ) ) : array();
				?>
				<td>
					<select <?php echo $last ? 'name="' . esc_attr( $name . '[model]' ) . '" data-fit-last' : ''; ?> data-fit-level="<?php echo esc_attr( (string) $level ); ?>" aria-label="<?php echo esc_attr( Settings::level_label( $level ) ); ?>" <?php disabled( ! $list ); ?>>
						<option value=""><?php esc_html_e( 'Choose…', 'drovne-fitment-for-woocommerce' ); ?></option>
						<?php Cascade::options( $list, $path ? ( $last ? (string) $model['id'] : $path[ $level - 1 ] ) : '' ); ?>
					</select>
				</td>
			<?php endfor; ?>
			<?php if ( Settings::on( 'use_years' ) ) : ?>
				<td><input type="number" class="drovne-fitment-year" name="<?php echo esc_attr( $name . '[from]' ); ?>" value="<?php echo esc_attr( null !== $row && $row['year_from'] ? (string) $row['year_from'] : '' ); ?>" min="<?php echo esc_attr( (string) Models::MIN_YEAR ); ?>" max="<?php echo esc_attr( (string) Models::MAX_YEAR ); ?>" aria-label="<?php esc_attr_e( 'From year', 'drovne-fitment-for-woocommerce' ); ?>" /></td>
				<td><input type="number" class="drovne-fitment-year" name="<?php echo esc_attr( $name . '[to]' ); ?>" value="<?php echo esc_attr( null !== $row && $row['year_to'] ? (string) $row['year_to'] : '' ); ?>" min="<?php echo esc_attr( (string) Models::MIN_YEAR ); ?>" max="<?php echo esc_attr( (string) Models::MAX_YEAR ); ?>" aria-label="<?php esc_attr_e( 'To year', 'drovne-fitment-for-woocommerce' ); ?>" /></td>
			<?php else : ?>
				<?php // Years switched off: keep the saved ones, so switching back loses nothing. ?>
				<td hidden>
				<input type="hidden" name="<?php echo esc_attr( $name . '[from]' ); ?>" value="<?php echo esc_attr( null !== $row ? (string) $row['year_from'] : '' ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( $name . '[to]' ); ?>" value="<?php echo esc_attr( null !== $row ? (string) $row['year_to'] : '' ); ?>" />
				</td>
			<?php endif; ?>
			<td><input type="text" class="drovne-fitment-note" name="<?php echo esc_attr( $name . '[note]' ); ?>" value="<?php echo esc_attr( null !== $row ? $row['note'] : '' ); ?>" maxlength="190" aria-label="<?php esc_attr_e( 'Note', 'drovne-fitment-for-woocommerce' ); ?>" /></td>
			<td><button type="button" class="drovne-fitment-remove" data-drovne-fitment-remove aria-label="<?php esc_attr_e( 'Remove', 'drovne-fitment-for-woocommerce' ); ?>">&times;</button></td>
		</tr>
		<?php
	}

	/**
	 * Prints one code row.
	 *
	 * @param string                                             $index Row index.
	 * @param array{kind: int, brand: string, code: string}|null $code  Saved code.
	 */
	private static function code_row( string $index, ?array $code ): void {
		$name = 'drovne_fitment_codes[' . $index . ']';
		$kind = null !== $code ? $code['kind'] : Codes::ORIGINAL;
		?>
		<tr data-drovne-fitment-row>
			<td>
				<select name="<?php echo esc_attr( $name . '[kind]' ); ?>" aria-label="<?php esc_attr_e( 'Type', 'drovne-fitment-for-woocommerce' ); ?>">
					<option value="<?php echo esc_attr( (string) Codes::ORIGINAL ); ?>" <?php selected( $kind, Codes::ORIGINAL ); ?>><?php echo esc_html( Codes::kind_label( Codes::ORIGINAL ) ); ?></option>
					<option value="<?php echo esc_attr( (string) Codes::EQUIVALENT ); ?>" <?php selected( $kind, Codes::EQUIVALENT ); ?>><?php echo esc_html( Codes::kind_label( Codes::EQUIVALENT ) ); ?></option>
				</select>
			</td>
			<td><input type="text" name="<?php echo esc_attr( $name . '[brand]' ); ?>" value="<?php echo esc_attr( null !== $code ? $code['brand'] : '' ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'e.g. the maker', 'drovne-fitment-for-woocommerce' ); ?>" aria-label="<?php esc_attr_e( 'Brand', 'drovne-fitment-for-woocommerce' ); ?>" /></td>
			<td><input type="text" name="<?php echo esc_attr( $name . '[code]' ); ?>" value="<?php echo esc_attr( null !== $code ? $code['code'] : '' ); ?>" maxlength="64" aria-label="<?php esc_attr_e( 'Code', 'drovne-fitment-for-woocommerce' ); ?>" /></td>
			<td><button type="button" class="drovne-fitment-remove" data-drovne-fitment-remove aria-label="<?php esc_attr_e( 'Remove', 'drovne-fitment-for-woocommerce' ); ?>">&times;</button></td>
		</tr>
		<?php
	}

	/**
	 * Saves the panel. WooCommerce checked the product nonce and the edit capability; this checks the panel's own nonce too.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function save( $product_id ): void {
		$product_id = (int) $product_id;
		if ( ! isset( $_POST['drovne_fitment_box'], $_POST['drovne_fitment_product_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['drovne_fitment_product_nonce'] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is read and sanitized one by one below.
		$raw_rows = isset( $_POST['drovne_fitment_rows'] ) && is_array( $_POST['drovne_fitment_rows'] ) ? wp_unslash( $_POST['drovne_fitment_rows'] ) : array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is read and sanitized one by one below.
		$raw_codes = isset( $_POST['drovne_fitment_codes'] ) && is_array( $_POST['drovne_fitment_codes'] ) ? wp_unslash( $_POST['drovne_fitment_codes'] ) : array();

		$rows = array();
		foreach ( (array) $raw_rows as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$model_id = isset( $raw['model'] ) ? absint( $raw['model'] ) : 0;
			if ( $model_id ) {
				$rows[] = array(
					'model_id'  => $model_id,
					'year_from' => Models::clean_year( $raw['from'] ?? 0 ),
					'year_to'   => Models::clean_year( $raw['to'] ?? 0 ),
					'note'      => isset( $raw['note'] ) && is_string( $raw['note'] ) ? sanitize_text_field( $raw['note'] ) : '',
				);
			}
		}

		$codes = array();
		foreach ( (array) $raw_codes as $raw ) {
			if ( ! is_array( $raw ) || ! isset( $raw['code'] ) || ! is_string( $raw['code'] ) ) {
				continue;
			}
			$codes[] = array(
				'kind'  => Codes::kind( $raw['kind'] ?? '' ) ? Codes::kind( $raw['kind'] ) : Codes::ORIGINAL,
				'brand' => isset( $raw['brand'] ) && is_string( $raw['brand'] ) ? sanitize_text_field( $raw['brand'] ) : '',
				'code'  => sanitize_text_field( $raw['code'] ),
			);
		}

		Fitments::replace( $product_id, $rows, ! empty( $_POST['drovne_fitment_universal'] ) );
		Codes::replace( $product_id, $codes );
	}
}
