<?php
/**
 * Admin page.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's page: models and settings, each a tab. Forms post to admin-post.php, where each
 * handler checks the capability and its own nonce, then redirects back with a message.
 */
final class Admin_Page {

	public const SLUG = 'drovne-fitment-for-woocommerce';

	/**
	 * Rows per page of the model list.
	 */
	private const PER_PAGE = 50;

	/**
	 * Handlers of the forms, as admin_post_drovne_fitment_{name}.
	 */
	private const ACTIONS = array( 'model_save', 'model_delete', 'settings_save', 'models_purge', 'import_preview', 'import_apply', 'import_cancel', 'export', 'template' );

	/**
	 * Screen hook returned by add_submenu_page().
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Registers admin hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_drovne_fitment_' . $action, array( self::class, $action ) );
		}
	}

	/**
	 * Returns the capability needed to use the page.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to use the admin page.
		 *
		 * @param string $capability Capability name.
		 */
		return (string) apply_filters( 'drovne_fitment_admin_capability', 'manage_options' );
	}

	/**
	 * Adds the page to the menu.
	 */
	public static function add_menu(): void {
		/**
		 * Filters the parent menu of the admin page.
		 *
		 * @param string $parent Parent menu slug.
		 */
		$parent = (string) apply_filters( 'drovne_fitment_admin_parent', 'options-general.php' );

		self::$hook = (string) add_submenu_page(
			$parent,
			__( 'Fitment', 'drovne-fitment-for-woocommerce' ),
			__( 'Fitment', 'drovne-fitment-for-woocommerce' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Address of a view.
	 *
	 * @param string               $view View name.
	 * @param array<string, mixed> $args Extra query arguments.
	 */
	public static function url( string $view = 'models', array $args = array() ): string {
		$base = array( 'page' => self::SLUG );
		if ( 'models' !== $view ) {
			$base['view'] = $view;
		}

		return add_query_arg( array_merge( $base, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Loads the assets on this page only.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( '' === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}

		wp_enqueue_style( 'drovne-fitment-admin', plugins_url( 'assets/css/admin.css', DROVNE_FITMENT_FILE ), array(), DROVNE_FITMENT_VERSION );
		wp_enqueue_script( 'drovne-fitment-admin', plugins_url( 'assets/js/admin.js', DROVNE_FITMENT_FILE ), array( 'wp-api-fetch' ), DROVNE_FITMENT_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'drovne-fitment-admin',
			'drovneFitmentAdmin',
			array(
				'status'  => WooCommerce\Rest_Controller::NAMESPACE . '/import',
				'confirm' => __( 'Delete this model? Its compatibility with every product is deleted too.', 'drovne-fitment-for-woocommerce' ),
			)
		);
	}

	/**
	 * Views of the page and their tab names, in order.
	 *
	 * @return array<string, string>
	 */
	private static function views(): array {
		return array(
			'models'   => __( 'Models', 'drovne-fitment-for-woocommerce' ),
			'import'   => __( 'Import and export', 'drovne-fitment-for-woocommerce' ),
			'settings' => __( 'Settings', 'drovne-fitment-for-woocommerce' ),
		);
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'drovne-fitment-for-woocommerce' ) );
		}

		$views = self::views();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the tab to show.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'models';
		if ( ! isset( $views[ $view ] ) ) {
			$view = 'models';
		}
		?>
		<div class="wrap drovne-fitment-app">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Fitment', 'drovne-fitment-for-woocommerce' ); ?></h1>
			<header class="drovne-fitment-header">
				<div class="drovne-fitment-brand">
					<?php Ui::mark(); ?>
					<div>
						<p class="drovne-fitment-title"><?php esc_html_e( 'Fitment', 'drovne-fitment-for-woocommerce' ); ?></p>
						<p><?php esc_html_e( 'Which parts fit which model, and the codes customers search for.', 'drovne-fitment-for-woocommerce' ); ?></p>
					</div>
				</div>
				<nav class="drovne-fitment-nav" aria-label="<?php esc_attr_e( 'Fitment sections', 'drovne-fitment-for-woocommerce' ); ?>">
					<?php foreach ( $views as $key => $label ) : ?>
						<a href="<?php echo esc_url( self::url( $key ) ); ?>" <?php echo $key === $view ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
			</header>
			<hr class="wp-header-end" />
			<?php
			self::notice();
			if ( 'settings' === $view ) {
				self::render_settings();
			} elseif ( 'import' === $view ) {
				WooCommerce\Importer::ensure();
				self::render_import();
			} else {
				self::render_models();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Prints the message of the last action.
	 */
	private static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A fixed message key from our own redirect.
		$key = isset( $_GET['drovne_fitment_notice'] ) ? sanitize_key( wp_unslash( $_GET['drovne_fitment_notice'] ) ) : '';

		$messages = array(
			'model_saved'        => array( 'success', __( 'Model saved.', 'drovne-fitment-for-woocommerce' ) ),
			'model_deleted'      => array( 'success', __( 'Model deleted.', 'drovne-fitment-for-woocommerce' ) ),
			'model_exists'       => array( 'error', __( 'A model with these names already exists. Edit that one instead.', 'drovne-fitment-for-woocommerce' ) ),
			'model_ktype'        => array( 'error', __( 'Another model already has this K-Type number. A number names one exact type, so it belongs to one model only.', 'drovne-fitment-for-woocommerce' ) ),
			'model_bad_ktype'    => array( 'error', __( 'A K-Type number is a whole number greater than zero. Leave the field empty if the model has none.', 'drovne-fitment-for-woocommerce' ) ),
			'model_empty'        => array( 'error', __( 'Every level needs a name.', 'drovne-fitment-for-woocommerce' ) ),
			'settings_saved'     => array( 'success', __( 'Settings saved.', 'drovne-fitment-for-woocommerce' ) ),
			'levels_added'       => array( 'success', __( 'Settings saved. The models you had got a name for each new level: rename them in the model list when you need to.', 'drovne-fitment-for-woocommerce' ) ),
			'levels_removed'     => array( 'success', __( 'Settings saved. The last levels are gone and models left with the same names became one.', 'drovne-fitment-for-woocommerce' ) ),
			'levels_unconfirmed' => array( 'error', __( 'Settings saved, but the number of levels did not change: tick the box to remove the last levels.', 'drovne-fitment-for-woocommerce' ) ),
			'models_purged'      => array( 'success', __( 'The model list is empty.', 'drovne-fitment-for-woocommerce' ) ),
			'purge_unconfirmed'  => array( 'error', __( 'Tick the box to confirm.', 'drovne-fitment-for-woocommerce' ) ),
			'levels_busy'        => array( 'error', __( 'Settings saved, but the number of levels did not change: an import is still running.', 'drovne-fitment-for-woocommerce' ) ),
			'import_started'     => array( 'success', __( 'The import is running in the background. This page shows its progress.', 'drovne-fitment-for-woocommerce' ) ),
			'import_done'        => array( 'success', __( 'Import finished.', 'drovne-fitment-for-woocommerce' ) ),
			'import_busy'        => array( 'error', __( 'An import is still running. Wait for it to finish.', 'drovne-fitment-for-woocommerce' ) ),
		);

		$error = get_transient( 'drovne_fitment_import_error_' . get_current_user_id() );
		if ( 'import_error' === $key && is_string( $error ) ) {
			delete_transient( 'drovne_fitment_import_error_' . get_current_user_id() );
			$messages['import_error'] = array( 'error', $error );
		}

		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
		}
	}

	/**
	 * Prints the model list with the add and edit form.
	 */
	private static function render_models(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Search, page and edit ID only choose what to show.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$edit   = isset( $_GET['edit'] ) ? Models::get( absint( $_GET['edit'] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$list   = Models::page( $search, $page, self::PER_PAGE );
		$count  = Models::count();
		$levels = Settings::levels();
		$top    = Models::options( array() );
		$years  = Settings::on( 'use_years' );
		$cols   = $levels + ( $years ? 4 : 3 );
		$pages  = WooCommerce\Model_Pages::enabled();
		?>
		<div class="drovne-fitment-stats">
			<?php
			Ui::stat( __( 'Models', 'drovne-fitment-for-woocommerce' ), number_format_i18n( $count ), $levels > 1 ? sprintf( /* translators: 1: name of the first level, such as "Make", 2: how many different names it has. */ __( '%1$s: %2$s', 'drovne-fitment-for-woocommerce' ), Settings::level_label( 1 ), number_format_i18n( count( $top ) ) ) : '' );
			Ui::stat( __( 'With K-Type', 'drovne-fitment-for-woocommerce' ), number_format_i18n( Models::count_with_ktype() ) );
			$stats = WooCommerce\Fitments::stats();
			Ui::stat( __( 'Products with compatibility', 'drovne-fitment-for-woocommerce' ), number_format_i18n( $stats['products'] ) );
			Ui::stat( __( 'Universal parts', 'drovne-fitment-for-woocommerce' ), number_format_i18n( $stats['universal'] ) );
			Ui::stat( __( 'Reference codes', 'drovne-fitment-for-woocommerce' ), number_format_i18n( WooCommerce\Codes::count() ) );
			?>
		</div>

		<div class="drovne-fitment-columns">
			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head">
					<h2><?php echo $edit ? esc_html__( 'Edit model', 'drovne-fitment-for-woocommerce' ) : esc_html__( 'Add a model', 'drovne-fitment-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Every level needs a name. Change the levels in Settings.', 'drovne-fitment-for-woocommerce' ); ?></p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="drovne_fitment_model_save" />
					<input type="hidden" name="id" value="<?php echo esc_attr( $edit ? (string) $edit['id'] : '0' ); ?>" />
					<?php wp_nonce_field( 'drovne_fitment_model_save' ); ?>
					<div class="drovne-fitment-card-body">
						<?php for ( $level = 1; $level <= $levels; $level++ ) : ?>
							<div class="drovne-fitment-field">
								<label for="<?php echo esc_attr( 'drovne-fitment-level-' . $level ); ?>"><?php echo esc_html( Settings::level_label( $level ) ); ?></label>
								<input type="text" id="<?php echo esc_attr( 'drovne-fitment-level-' . $level ); ?>" name="names[]" class="drovne-fitment-wide" maxlength="<?php echo esc_attr( (string) Models::NAME_LENGTH ); ?>" required <?php echo 1 === $level && $levels > 1 ? 'list="drovne-fitment-level-1-names"' : ''; ?> value="<?php echo esc_attr( $edit ? ( $edit['names'][ $level - 1 ] ?? '' ) : '' ); ?>" />
								<?php if ( 1 === $level && $levels > 1 ) : ?>
									<datalist id="drovne-fitment-level-1-names">
										<?php foreach ( $top as $name ) : ?>
											<option value="<?php echo esc_attr( $name ); ?>"></option>
										<?php endforeach; ?>
									</datalist>
								<?php endif; ?>
							</div>
						<?php endfor; ?>
						<?php if ( $years ) : ?>
							<div class="drovne-fitment-field">
								<span class="drovne-fitment-field-label"><?php esc_html_e( 'Production years', 'drovne-fitment-for-woocommerce' ); ?></span>
								<div class="drovne-fitment-inline">
									<label><?php esc_html_e( 'From', 'drovne-fitment-for-woocommerce' ); ?> <input type="number" name="year_from" class="drovne-fitment-short" min="<?php echo esc_attr( (string) Models::MIN_YEAR ); ?>" max="<?php echo esc_attr( (string) Models::MAX_YEAR ); ?>" value="<?php echo esc_attr( $edit && $edit['year_from'] ? (string) $edit['year_from'] : '' ); ?>" /></label>
									<label><?php esc_html_e( 'To', 'drovne-fitment-for-woocommerce' ); ?> <input type="number" name="year_to" class="drovne-fitment-short" min="<?php echo esc_attr( (string) Models::MIN_YEAR ); ?>" max="<?php echo esc_attr( (string) Models::MAX_YEAR ); ?>" value="<?php echo esc_attr( $edit && $edit['year_to'] ? (string) $edit['year_to'] : '' ); ?>" /></label>
								</div>
								<span class="drovne-fitment-help"><?php esc_html_e( 'Production years fill the year list of the finder. Leave "To" empty for a model still in production.', 'drovne-fitment-for-woocommerce' ); ?></span>
							</div>
						<?php elseif ( $edit ) : ?>
							<input type="hidden" name="year_from" value="<?php echo esc_attr( (string) $edit['year_from'] ); ?>" />
							<input type="hidden" name="year_to" value="<?php echo esc_attr( (string) $edit['year_to'] ); ?>" />
						<?php endif; ?>
						<div class="drovne-fitment-field">
							<label for="drovne-fitment-ktype"><?php esc_html_e( 'K-Type', 'drovne-fitment-for-woocommerce' ); ?></label>
							<input type="text" id="drovne-fitment-ktype" name="ktype" class="drovne-fitment-short" inputmode="numeric" pattern="[0-9]*" maxlength="10" value="<?php echo esc_attr( $edit && $edit['ktype'] ? (string) $edit['ktype'] : '' ); ?>" />
							<span class="drovne-fitment-help"><?php esc_html_e( 'Optional. The TecDoc number of this exact type, as your supplier gives it. Files that carry K-Type numbers then match this model whatever its names.', 'drovne-fitment-for-woocommerce' ); ?></span>
						</div>
					</div>
					<div class="drovne-fitment-actions">
						<?php if ( $edit ) : ?>
							<a class="drovne-fitment-btn" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', 'drovne-fitment-for-woocommerce' ); ?></a>
						<?php endif; ?>
						<button type="submit" class="drovne-fitment-btn is-primary"><?php echo $edit ? esc_html__( 'Save model', 'drovne-fitment-for-woocommerce' ) : esc_html__( 'Add model', 'drovne-fitment-for-woocommerce' ); ?></button>
					</div>
				</form>
			</section>

			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head drovne-fitment-head-row">
					<div>
						<h2><?php esc_html_e( 'Models', 'drovne-fitment-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'The things your parts fit. Products get them in their Compatibility tab. Search by any name or by K-Type number.', 'drovne-fitment-for-woocommerce' ); ?></p>
					</div>
					<form method="get" class="drovne-fitment-inline" role="search">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
						<label class="screen-reader-text" for="drovne-fitment-search"><?php esc_html_e( 'Search models', 'drovne-fitment-for-woocommerce' ); ?></label>
						<input type="search" id="drovne-fitment-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name or K-Type', 'drovne-fitment-for-woocommerce' ); ?>" />
						<button type="submit" class="drovne-fitment-btn"><?php esc_html_e( 'Search', 'drovne-fitment-for-woocommerce' ); ?></button>
					</form>
				</div>
				<div class="drovne-fitment-scroll">
					<table class="drovne-fitment-table">
						<thead>
							<tr>
								<?php for ( $level = 1; $level <= $levels; $level++ ) : ?>
									<th scope="col"><?php echo esc_html( Settings::level_label( $level ) ); ?></th>
								<?php endfor; ?>
								<?php if ( $years ) : ?>
									<th scope="col"><?php esc_html_e( 'Years', 'drovne-fitment-for-woocommerce' ); ?></th>
								<?php endif; ?>
								<th scope="col"><?php esc_html_e( 'K-Type', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col" class="is-num"><?php esc_html_e( 'Products', 'drovne-fitment-for-woocommerce' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'drovne-fitment-for-woocommerce' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $list['rows'] ) : ?>
								<tr>
									<td colspan="<?php echo esc_attr( (string) $cols ); ?>" class="is-empty-row">
										<?php
										echo '' !== $search
											? esc_html__( 'No model matches your search.', 'drovne-fitment-for-woocommerce' )
											: esc_html__( 'No models yet. Add the first one with the form, then give products their models in the Compatibility tab of each product.', 'drovne-fitment-for-woocommerce' );
										?>
									</td>
								</tr>
							<?php endif; ?>
							<?php foreach ( $list['rows'] as $row ) : ?>
								<tr>
									<?php for ( $level = 0; $level < $levels; $level++ ) : ?>
										<td><?php echo 0 === $level ? '<strong>' . esc_html( $row['names'][0] ?? '' ) . '</strong>' : esc_html( $row['names'][ $level ] ?? '' ); ?></td>
									<?php endfor; ?>
									<?php if ( $years ) : ?>
										<td><?php echo '' !== Models::years( $row['year_from'], $row['year_to'] ) ? esc_html( Models::years( $row['year_from'], $row['year_to'] ) ) : '<span class="drovne-fitment-muted">–</span>'; ?></td>
									<?php endif; ?>
									<td><?php echo $row['ktype'] ? '<code>' . esc_html( (string) $row['ktype'] ) . '</code>' : '<span class="drovne-fitment-muted">–</span>'; ?></td>
									<td class="is-num">
										<?php if ( $row['products'] ) : ?>
											<a class="drovne-fitment-pill-link" href="<?php echo esc_url( WooCommerce\Product_List_Filter::url( $row['id'] ) ); ?>">
												<?php Ui::pill( number_format_i18n( $row['products'] ), 'good' ); ?>
												<span class="screen-reader-text">
													<?php
													/* translators: %s: model name. */
													echo esc_html( sprintf( __( 'Show the products that fit %s', 'drovne-fitment-for-woocommerce' ), Models::name( $row ) ) );
													?>
												</span>
											</a>
										<?php else : ?>
											<?php Ui::pill( '0' ); ?>
										<?php endif; ?>
									</td>
									<td class="drovne-fitment-row-actions">
										<?php if ( $pages ) : ?>
											<a class="drovne-fitment-btn is-small" href="<?php echo esc_url( WooCommerce\Model_Pages::url( $row['names'] ) ); ?>">
												<?php esc_html_e( 'Page', 'drovne-fitment-for-woocommerce' ); ?>
												<span class="screen-reader-text"><?php echo esc_html( Models::name( $row ) ); ?></span>
											</a>
										<?php endif; ?>
										<a class="drovne-fitment-btn is-small" href="<?php echo esc_url( self::url( 'models', array( 'edit' => $row['id'] ) ) ); ?>">
											<?php esc_html_e( 'Edit', 'drovne-fitment-for-woocommerce' ); ?>
											<span class="screen-reader-text"><?php echo esc_html( Models::name( $row ) ); ?></span>
										</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-drovne-fitment-confirm>
											<input type="hidden" name="action" value="drovne_fitment_model_delete" />
											<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
											<?php wp_nonce_field( 'drovne_fitment_model_delete_' . $row['id'] ); ?>
											<button type="submit" class="drovne-fitment-btn is-small is-danger">
												<?php esc_html_e( 'Delete', 'drovne-fitment-for-woocommerce' ); ?>
												<span class="screen-reader-text"><?php echo esc_html( Models::name( $row ) ); ?></span>
											</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php self::pagination( $list['total'], $page, $search ); ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Prints the page links of the model list.
	 *
	 * @param int    $total  Rows.
	 * @param int    $page   Current page.
	 * @param string $search Search text.
	 */
	private static function pagination( int $total, int $page, string $search ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		?>
		<div class="drovne-fitment-pages">
			<span>
				<?php
				/* translators: %s: number of models. */
				echo esc_html( sprintf( _n( '%s model', '%s models', $total, 'drovne-fitment-for-woocommerce' ), number_format_i18n( $total ) ) );
				?>
			</span>
			<?php if ( $pages > 1 ) : ?>
				<span>
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', self::url( 'models', '' !== $search ? array( 's' => $search ) : array() ) ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'prev_text' => '‹',
								'next_text' => '›',
							)
						)
					);
					?>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints the import and export screen.
	 */
	private static function render_import(): void {
		$state = WooCommerce\Importer::state();
		$types = self::import_types();

		if ( 'none' !== $state['status'] ) {
			self::render_import_state( $state, $types );
		}
		?>
		<div class="drovne-fitment-columns">
			<?php if ( 'none' === $state['status'] || 'done' === $state['status'] ) : ?>
				<section class="drovne-fitment-card">
					<div class="drovne-fitment-card-head">
						<h2><?php esc_html_e( 'Import a CSV file', 'drovne-fitment-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'You see a preview first: nothing changes until you apply it.', 'drovne-fitment-for-woocommerce' ); ?></p>
					</div>
					<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="drovne_fitment_import_preview" />
						<?php wp_nonce_field( 'drovne_fitment_import_preview' ); ?>
						<div class="drovne-fitment-card-body">
							<div class="drovne-fitment-field">
								<span class="drovne-fitment-field-label"><?php esc_html_e( 'What the file holds', 'drovne-fitment-for-woocommerce' ); ?></span>
								<div class="drovne-fitment-inline">
									<?php foreach ( $types as $key => $label ) : ?>
										<label class="drovne-fitment-chip"><input type="radio" name="type" value="<?php echo esc_attr( $key ); ?>" <?php checked( WooCommerce\Importer::TYPE_FITMENTS, $key ); ?> /> <?php echo esc_html( $label ); ?></label>
									<?php endforeach; ?>
								</div>
							</div>
							<div class="drovne-fitment-field">
								<span class="drovne-fitment-field-label"><?php esc_html_e( 'What to do', 'drovne-fitment-for-woocommerce' ); ?></span>
								<div class="drovne-fitment-inline">
									<?php foreach ( self::import_modes() as $key => $label ) : ?>
										<label class="drovne-fitment-chip"><input type="radio" name="mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( WooCommerce\Importer::MODE_ADD, $key ); ?> /> <?php echo esc_html( $label ); ?></label>
									<?php endforeach; ?>
								</div>
								<span class="drovne-fitment-help"><?php esc_html_e( 'Replace and remove only touch the products named in the file. Remove deletes the rows of the file: compatibility, codes, or models with all their compatibility. A model list has no replace: it adds the models that are missing and fills in years and K-Type numbers they lack.', 'drovne-fitment-for-woocommerce' ); ?></span>
							</div>
							<div class="drovne-fitment-field">
								<label for="drovne-fitment-file"><?php esc_html_e( 'CSV file', 'drovne-fitment-for-woocommerce' ); ?></label>
								<input type="file" id="drovne-fitment-file" name="file" accept=".csv,text/csv" required />
								<span class="drovne-fitment-help"><?php esc_html_e( 'UTF-8, separated by commas or semicolons, with a header row. Products are matched by SKU, or by product_id when the SKU is empty.', 'drovne-fitment-for-woocommerce' ); ?></span>
							</div>
						</div>
						<div class="drovne-fitment-actions">
							<button type="submit" class="drovne-fitment-btn is-primary"><?php esc_html_e( 'Preview', 'drovne-fitment-for-woocommerce' ); ?></button>
						</div>
					</form>
				</section>
			<?php endif; ?>

			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head">
					<h2><?php esc_html_e( 'Export and templates', 'drovne-fitment-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Exported files use the import format: edit them in a spreadsheet and import them back.', 'drovne-fitment-for-woocommerce' ); ?></p>
				</div>
				<div class="drovne-fitment-card-body">
					<?php foreach ( $types as $key => $label ) : ?>
						<div class="drovne-fitment-export-row">
							<div>
								<strong><?php echo esc_html( $label ); ?></strong>
								<code class="drovne-fitment-columns-list"><?php echo esc_html( implode( ', ', WooCommerce\Exporter::headers( $key ) ) ); ?></code>
							</div>
							<div class="drovne-fitment-inline">
								<a class="drovne-fitment-btn is-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=drovne_fitment_template&type=' . $key ), 'drovne_fitment_template' ) ); ?>"><?php esc_html_e( 'Template', 'drovne-fitment-for-woocommerce' ); ?></a>
								<a class="drovne-fitment-btn is-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=drovne_fitment_export&type=' . $key ), 'drovne_fitment_export' ) ); ?>"><?php esc_html_e( 'Export', 'drovne-fitment-for-woocommerce' ); ?></a>
							</div>
						</div>
					<?php endforeach; ?>
					<p class="drovne-fitment-help">
						<?php
						$columns = array();
						foreach ( WooCommerce\Importer::level_labels() as $index => $label ) {
							$columns[] = 'level_' . ( $index + 1 ) . ' = ' . $label;
						}
						/* translators: %s: list such as "level_1 = Make, level_2 = Model". */
						echo esc_html( sprintf( __( 'Level columns: %s. A header with the level name works too.', 'drovne-fitment-for-woocommerce' ), implode( ', ', $columns ) ) );
						?>
					</p>
					<p class="drovne-fitment-help">
						<?php esc_html_e( 'Compatibility: a model is named by its levels, by its K-Type number, or by both; year_from and year_to may stay empty. Codes: type is oe (original) or equivalent; empty means oe. Universal parts are set on each product, not in the file.', 'drovne-fitment-for-woocommerce' ); ?>
					</p>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Prints the preview, the progress or the report of the import.
	 *
	 * @param array<string, mixed>  $state State.
	 * @param array<string, string> $types Type labels.
	 */
	private static function render_import_state( array $state, array $types ): void {
		$status = (string) $state['status'];
		$type   = $types[ (string) $state['type'] ] ?? '';
		$titles = array(
			'preview' => __( 'Preview', 'drovne-fitment-for-woocommerce' ),
			'running' => __( 'Import in progress', 'drovne-fitment-for-woocommerce' ),
			'done'    => __( 'Last import', 'drovne-fitment-for-woocommerce' ),
		);
		$tones  = array(
			'preview' => '',
			'running' => 'busy',
			'done'    => 'good',
		);
		?>
		<section class="drovne-fitment-card" data-drovne-fitment-import="<?php echo esc_attr( $status ); ?>">
			<div class="drovne-fitment-card-head drovne-fitment-head-row">
				<div>
					<h2><?php echo esc_html( $titles[ $status ] ?? '' ); ?></h2>
					<p><?php echo esc_html( $type . ' · ' . $state['file'] . ' · ' . ( self::import_modes()[ (string) $state['mode'] ] ?? '' ) ); ?></p>
				</div>
				<?php Ui::pill( 'done' === $status ? __( 'Finished', 'drovne-fitment-for-woocommerce' ) : ( 'running' === $status ? __( 'Running', 'drovne-fitment-for-woocommerce' ) : __( 'Not applied yet', 'drovne-fitment-for-woocommerce' ) ), $tones[ $status ] ?? '' ); ?>
			</div>
			<div class="drovne-fitment-card-body">
				<div class="drovne-fitment-stats is-compact">
					<?php
					Ui::stat( __( 'Rows read', 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['read'] ) );
					$for_products = WooCommerce\Importer::TYPE_MODELS === $state['type'] ? '' : sprintf( /* translators: %d: number of products. */ _n( 'for %d product', 'for %d products', (int) $state['products'], 'drovne-fitment-for-woocommerce' ), (int) $state['products'] );
					Ui::stat( __( 'Rows ready', 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['ready'] ), $for_products, 'good' );
					if ( WooCommerce\Importer::TYPE_MODELS !== $state['type'] ) {
						Ui::stat( __( 'Products not found', 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['missing'] ), __( 'rows skipped', 'drovne-fitment-for-woocommerce' ), $state['missing'] ? 'alert' : '' );
					}
					Ui::stat( __( 'Rows with errors', 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['error_count'] ), __( 'rows skipped', 'drovne-fitment-for-woocommerce' ), $state['error_count'] ? 'alert' : '' );
					if ( WooCommerce\Importer::TYPE_CODES !== $state['type'] && WooCommerce\Importer::MODE_REMOVE !== $state['mode'] ) {
						Ui::stat( __( 'New models', 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['new_models'] ), 'done' === $status ? __( 'created', 'drovne-fitment-for-woocommerce' ) : __( 'to be created', 'drovne-fitment-for-woocommerce' ) );
					}
					?>
				</div>

				<?php if ( 'running' === $status ) : ?>
					<?php $percent = $state['ready'] ? (int) floor( (int) $state['done'] / (int) $state['ready'] * 100 ) : 0; ?>
					<div class="drovne-fitment-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $percent ); ?>">
						<span style="width:<?php echo esc_attr( (string) $percent ); ?>%"></span>
					</div>
					<p class="drovne-fitment-help" data-drovne-fitment-progress>
						<?php
						/* translators: 1: rows written, 2: rows to write. */
						echo esc_html( sprintf( __( '%1$s of %2$s rows written.', 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['done'] ), number_format_i18n( (int) $state['ready'] ) ) );
						?>
					</p>
				<?php endif; ?>

				<?php if ( $state['missing_skus'] ) : ?>
					<h3><?php esc_html_e( 'SKUs not found', 'drovne-fitment-for-woocommerce' ); ?></h3>
					<p class="drovne-fitment-codes-list">
						<?php
						foreach ( (array) $state['missing_skus'] as $sku ) {
							echo '<code>' . esc_html( (string) $sku ) . '</code> ';
						}
						if ( (int) $state['missing'] > count( (array) $state['missing_skus'] ) ) {
							echo '<span class="drovne-fitment-muted">' . esc_html__( 'and more', 'drovne-fitment-for-woocommerce' ) . '</span>';
						}
						?>
					</p>
				<?php endif; ?>

				<?php if ( $state['errors'] ) : ?>
					<h3><?php esc_html_e( 'Rows with errors', 'drovne-fitment-for-woocommerce' ); ?></h3>
					<div class="drovne-fitment-scroll">
						<table class="drovne-fitment-table">
							<thead><tr><th scope="col"><?php esc_html_e( 'Line', 'drovne-fitment-for-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'Problem', 'drovne-fitment-for-woocommerce' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( (array) $state['errors'] as $error ) : ?>
									<tr><td><?php echo esc_html( (string) $error['line'] ); ?></td><td class="drovne-fitment-wrap"><?php echo esc_html( (string) $error['message'] ); ?></td></tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( 'preview' === $status || 'done' === $status ) : ?>
				<div class="drovne-fitment-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="drovne_fitment_import_cancel" />
						<?php wp_nonce_field( 'drovne_fitment_import_cancel' ); ?>
						<button type="submit" class="drovne-fitment-btn"><?php echo 'done' === $status ? esc_html__( 'Close report', 'drovne-fitment-for-woocommerce' ) : esc_html__( 'Cancel', 'drovne-fitment-for-woocommerce' ); ?></button>
					</form>
					<?php if ( 'preview' === $status && $state['ready'] ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="drovne_fitment_import_apply" />
							<?php wp_nonce_field( 'drovne_fitment_import_apply' ); ?>
							<button type="submit" class="drovne-fitment-btn is-primary">
								<?php
								/* translators: %s: number of rows. */
								echo esc_html( sprintf( _n( 'Apply %s row', 'Apply %s rows', (int) $state['ready'], 'drovne-fitment-for-woocommerce' ), number_format_i18n( (int) $state['ready'] ) ) );
								?>
							</button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Kinds of file and their names.
	 *
	 * @return array<string, string>
	 */
	private static function import_types(): array {
		return array(
			WooCommerce\Importer::TYPE_FITMENTS => __( 'Compatibility', 'drovne-fitment-for-woocommerce' ),
			WooCommerce\Importer::TYPE_CODES    => __( 'Reference codes', 'drovne-fitment-for-woocommerce' ),
			WooCommerce\Importer::TYPE_MODELS   => __( 'Model list', 'drovne-fitment-for-woocommerce' ),
		);
	}

	/**
	 * Modes of an import and their names.
	 *
	 * @return array<string, string>
	 */
	private static function import_modes(): array {
		return array(
			WooCommerce\Importer::MODE_ADD     => __( 'Add to what is there', 'drovne-fitment-for-woocommerce' ),
			WooCommerce\Importer::MODE_REPLACE => __( 'Replace with the file', 'drovne-fitment-for-woocommerce' ),
			WooCommerce\Importer::MODE_REMOVE  => __( 'Remove the rows of the file', 'drovne-fitment-for-woocommerce' ),
		);
	}

	/**
	 * Prints the settings.
	 */
	private static function render_settings(): void {
		$settings = Settings::all();
		$count    = Models::count();
		$levels   = Settings::levels();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="drovne_fitment_settings_save" />
			<?php wp_nonce_field( 'drovne_fitment_settings_save' ); ?>

			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head">
					<h2><?php esc_html_e( 'Levels', 'drovne-fitment-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'The lists a customer goes through to find what they own, such as make, model and engine. Rename them if you sell parts for something else, such as appliances or printers. Empty names use the default in the visitor\'s language.', 'drovne-fitment-for-woocommerce' ); ?></p>
				</div>
				<input type="hidden" id="drovne-fitment-levels" name="settings[levels]" value="<?php echo esc_attr( (string) $levels ); ?>" data-drovne-fitment-level-count data-current="<?php echo esc_attr( (string) $levels ); ?>" />
				<?php for ( $level = 1; $level <= Settings::MAX_LEVELS; $level++ ) : ?>
					<div class="drovne-fitment-setting" data-drovne-fitment-level-row="<?php echo esc_attr( (string) $level ); ?>" <?php echo $level > $levels ? 'hidden' : ''; ?>>
						<div>
							<label class="drovne-fitment-setting-title" for="<?php echo esc_attr( 'drovne-fitment-level-label-' . $level ); ?>">
								<?php
								/* translators: %d: level number. */
								echo esc_html( sprintf( __( 'Level %d', 'drovne-fitment-for-woocommerce' ), $level ) );
								?>
							</label>
						</div>
						<div>
							<div class="drovne-fitment-level-field">
								<input type="text" id="<?php echo esc_attr( 'drovne-fitment-level-label-' . $level ); ?>" name="settings[level_labels][]" maxlength="<?php echo esc_attr( (string) Settings::LABEL_LENGTH ); ?>" value="<?php echo esc_attr( $settings['level_labels'][ $level - 1 ] ?? '' ); ?>" placeholder="<?php echo esc_attr( Settings::default_level_label( $level ) ); ?>" />
								<?php if ( $level > 1 ) : ?>
									<button type="button" class="drovne-fitment-btn is-small" data-drovne-fitment-level-remove aria-label="<?php /* translators: %d: level number. */ echo esc_attr( sprintf( __( 'Remove level %d', 'drovne-fitment-for-woocommerce' ), $level ) ); ?>" <?php echo $level === $levels ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'drovne-fitment-for-woocommerce' ); ?></button>
								<?php endif; ?>
							</div>
							<?php if ( $count && $level > $levels ) : ?>
								<label class="drovne-fitment-fill">
									<span><?php esc_html_e( 'Name for the models you have', 'drovne-fitment-for-woocommerce' ); ?></span>
									<input type="text" name="<?php echo esc_attr( 'fill[' . $level . ']' ); ?>" maxlength="<?php echo esc_attr( (string) Models::NAME_LENGTH ); ?>" value="<?php echo esc_attr( Models::filler() ); ?>" />
								</label>
							<?php endif; ?>
						</div>
					</div>
				<?php endfor; ?>
				<div class="drovne-fitment-setting drovne-fitment-level-add">
					<div>
						<span class="drovne-fitment-help">
							<?php
							echo esc_html(
								$count
									? __( 'A new level gives the models you have the name you choose. Removing the last level merges the models left with the same names.', 'drovne-fitment-for-woocommerce' )
									/* translators: %s: highest number of levels. */
									: sprintf( __( 'Up to %s levels.', 'drovne-fitment-for-woocommerce' ), number_format_i18n( Settings::MAX_LEVELS ) )
							);
							?>
						</span>
					</div>
					<div>
						<button type="button" class="drovne-fitment-btn is-small" data-drovne-fitment-level-add <?php echo $levels >= Settings::MAX_LEVELS ? 'hidden' : ''; ?>><span aria-hidden="true">+</span> <?php esc_html_e( 'Add a level', 'drovne-fitment-for-woocommerce' ); ?></button>
					</div>
				</div>
				<?php if ( $count && $levels > 1 ) : ?>
					<div class="drovne-fitment-setting drovne-fitment-merge" data-drovne-fitment-merge hidden>
						<div>
							<span class="drovne-fitment-setting-title"><?php esc_html_e( 'Fewer levels', 'drovne-fitment-for-woocommerce' ); ?></span>
							<?php
							for ( $keep = 1; $keep < $levels; $keep++ ) :
								$merged = Models::merged_by( $keep );
								?>
								<span class="drovne-fitment-help" data-drovne-fitment-merge-text="<?php echo esc_attr( (string) $keep ); ?>">
									<?php
									echo esc_html(
										$merged
											? sprintf(
												/* translators: 1: name of the last level that stays, such as "Model", 2: number of models. */
												_n( 'Stopping at "%1$s", %2$s model has the same names as another one: it becomes part of it, with its parts and years.', 'Stopping at "%1$s", %2$s models have the same names as others: each becomes part of the first one, with its parts and years.', $merged, 'drovne-fitment-for-woocommerce' ),
												Settings::level_label( $keep ),
												number_format_i18n( $merged )
											)
											: sprintf(
												/* translators: %s: name of the last level that stays, such as "Model". */
												__( 'Stopping at "%s", every model keeps names of its own: nothing is merged.', 'drovne-fitment-for-woocommerce' ),
												Settings::level_label( $keep )
											)
									);
									?>
								</span>
							<?php endfor; ?>
							<span class="drovne-fitment-help"><?php esc_html_e( 'A model that takes others in loses its K-Type number, because it no longer names one exact type.', 'drovne-fitment-for-woocommerce' ); ?></span>
							<span class="drovne-fitment-help">
								<?php esc_html_e( 'Export the compatibility file first if you may want the old names back.', 'drovne-fitment-for-woocommerce' ); ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=drovne_fitment_export&type=' . WooCommerce\Importer::TYPE_FITMENTS ), 'drovne_fitment_export' ) ); ?>"><?php esc_html_e( 'Export compatibility', 'drovne-fitment-for-woocommerce' ); ?></a>
							</span>
						</div>
						<div>
							<label class="drovne-fitment-switch">
								<input type="checkbox" name="levels_confirm" value="1" />
								<span><?php esc_html_e( 'Remove the last levels', 'drovne-fitment-for-woocommerce' ); ?></span>
							</label>
						</div>
					</div>
				<?php endif; ?>
				<?php Ui::switch_row( 'use_years', $settings['use_years'], __( 'Years', 'drovne-fitment-for-woocommerce' ), __( 'Customers choose a year after the last level, and each part says the years it fits. Turn off for things without a model year. Saved years are kept.', 'drovne-fitment-for-woocommerce' ), __( 'Use years', 'drovne-fitment-for-woocommerce' ) ); ?>
			</section>

			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head">
					<h2><?php esc_html_e( 'Shop', 'drovne-fitment-for-woocommerce' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: shortcode. */
							esc_html__( 'Add the finder with the "Parts finder" block, or with the %s shortcode in classic themes and page builders.', 'drovne-fitment-for-woocommerce' ),
							'<code>[' . esc_html( WooCommerce\Finder::SHORTCODE ) . ']</code>'
						);
						?>
					</p>
				</div>
				<?php
				Ui::switch_row( 'filter_catalog', $settings['filter_catalog'], __( 'Catalog filter', 'drovne-fitment-for-woocommerce' ), __( 'Once a customer chooses a model, shop, category and search pages list only the parts that fit it and universal parts. A banner lets them show everything again.', 'drovne-fitment-for-woocommerce' ), __( 'Filter the catalog', 'drovne-fitment-for-woocommerce' ) );
				Ui::switch_row( 'show_badge', $settings['show_badge'], __( 'Fit notice', 'drovne-fitment-for-woocommerce' ), __( 'Under the price: whether the product fits the chosen model, or how many models it fits.', 'drovne-fitment-for-woocommerce' ), __( 'Show the notice', 'drovne-fitment-for-woocommerce' ) );
				Ui::switch_row( 'show_tab', $settings['show_tab'], __( 'Compatibility tab', 'drovne-fitment-for-woocommerce' ), __( 'A product tab with the full list of compatible models and the reference codes.', 'drovne-fitment-for-woocommerce' ), __( 'Show the tab', 'drovne-fitment-for-woocommerce' ) );
				Ui::switch_row( 'show_codes', $settings['show_codes'], __( 'Reference codes on the product page', 'drovne-fitment-for-woocommerce' ), __( 'Turn off to keep codes searchable without showing them, for example codes of other aftermarket brands.', 'drovne-fitment-for-woocommerce' ), __( 'Show the codes', 'drovne-fitment-for-woocommerce' ) );
				Ui::switch_row( 'code_search', $settings['code_search'], __( 'Search by code', 'drovne-fitment-for-woocommerce' ), __( 'The shop search and the product list in the dashboard find products by their reference codes, written in any form.', 'drovne-fitment-for-woocommerce' ), __( 'Search the codes', 'drovne-fitment-for-woocommerce' ) );
				?>
			</section>

			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head">
					<h2><?php esc_html_e( 'Model pages', 'drovne-fitment-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'A page for each model and each level, such as /parts/maker/model-125/, with the parts that fit it, its own title and description, breadcrumbs and a place in the sitemap. Customers who search a model on a search engine land on its parts.', 'drovne-fitment-for-woocommerce' ); ?></p>
				</div>
				<?php
				Ui::switch_row( 'model_pages', $settings['model_pages'], __( 'Model pages', 'drovne-fitment-for-woocommerce' ), __( 'Turning this on creates one page that holds them all. Rename its slug to change the start of every address. Pages without parts made for the model are not indexed.', 'drovne-fitment-for-woocommerce' ), __( 'Publish a page for each model', 'drovne-fitment-for-woocommerce' ) );
				$pages_page = WooCommerce\Model_Pages::page_id();
				if ( $pages_page ) :
					?>
					<div class="drovne-fitment-setting">
						<div>
							<span class="drovne-fitment-setting-title"><?php esc_html_e( 'Page that holds them', 'drovne-fitment-for-woocommerce' ); ?></span>
						</div>
						<div class="drovne-fitment-inline">
							<a href="<?php echo esc_url( (string) get_permalink( $pages_page ) ); ?>"><?php echo esc_html( (string) get_permalink( $pages_page ) ); ?></a>
							<a class="drovne-fitment-btn is-small" href="<?php echo esc_url( (string) get_edit_post_link( $pages_page ) ); ?>"><?php esc_html_e( 'Edit the page', 'drovne-fitment-for-woocommerce' ); ?></a>
						</div>
					</div>
				<?php endif; ?>
			</section>

			<section class="drovne-fitment-card">
				<div class="drovne-fitment-card-head">
					<h2><?php esc_html_e( 'Data', 'drovne-fitment-for-woocommerce' ); ?></h2>
				</div>
				<?php Ui::switch_row( 'delete_data_on_uninstall', $settings['delete_data_on_uninstall'], __( 'Data on uninstall', 'drovne-fitment-for-woocommerce' ), __( 'Leave this off to keep models, compatibility and codes if you uninstall and install the plugin again.', 'drovne-fitment-for-woocommerce' ), __( 'Delete all plugin data on uninstall', 'drovne-fitment-for-woocommerce' ) ); ?>
				<div class="drovne-fitment-actions">
					<button type="submit" class="drovne-fitment-btn is-primary"><?php esc_html_e( 'Save settings', 'drovne-fitment-for-woocommerce' ); ?></button>
				</div>
			</section>
		</form>

		<?php if ( $count ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="drovne_fitment_models_purge" />
				<?php wp_nonce_field( 'drovne_fitment_models_purge' ); ?>
				<section class="drovne-fitment-card is-danger">
					<div class="drovne-fitment-card-head">
						<h2><?php esc_html_e( 'Empty the model list', 'drovne-fitment-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'Deletes every model and the compatibility that points to them. Products, reference codes and universal parts stay.', 'drovne-fitment-for-woocommerce' ); ?></p>
					</div>
					<div class="drovne-fitment-card-body">
						<label><input type="checkbox" name="confirm" value="1" required /> <?php esc_html_e( 'Delete every model', 'drovne-fitment-for-woocommerce' ); ?></label>
					</div>
					<div class="drovne-fitment-actions">
						<button type="submit" class="drovne-fitment-btn is-danger"><?php esc_html_e( 'Empty the list', 'drovne-fitment-for-woocommerce' ); ?></button>
					</div>
				</section>
			</form>
		<?php endif; ?>
		<?php
	}

	/**
	 * Stops unless the user may act. Each handler checks its own nonce right after.
	 */
	private static function guard(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'drovne-fitment-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Redirects to a view with a message.
	 *
	 * @param string               $view   View.
	 * @param string               $notice Message key.
	 * @param array<string, mixed> $args   Extra query arguments.
	 */
	private static function back( string $view, string $notice, array $args = array() ): never {
		wp_safe_redirect( self::url( $view, array_merge( $args, array( 'drovne_fitment_notice' => $notice ) ) ) );
		exit;
	}

	/**
	 * Adds or changes a model.
	 */
	public static function model_save(): void {
		self::guard();
		check_admin_referer( 'drovne_fitment_model_save' );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each name goes through sanitize_text_field() on this line.
		$raw   = isset( $_POST['names'] ) && is_array( $_POST['names'] ) ? array_map( 'sanitize_text_field', array_map( 'strval', wp_unslash( $_POST['names'] ) ) ) : array();
		$from  = isset( $_POST['year_from'] ) ? Models::clean_year( absint( $_POST['year_from'] ) ) : 0;
		$to    = isset( $_POST['year_to'] ) ? Models::clean_year( absint( $_POST['year_to'] ) ) : 0;
		$typed = isset( $_POST['ktype'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ktype'] ) ) ) : '';
		$ktype = Models::clean_ktype( $typed );
		$again = $id ? array( 'edit' => $id ) : array();
		$names = Models::clean_names( $raw );

		if ( null === $names ) {
			self::back( 'models', 'model_empty', $again );
		}
		if ( '' !== $typed && ! $ktype ) {
			self::back( 'models', 'model_bad_ktype', $again );
		}

		if ( $id ) {
			$error = Models::update( $id, $names, $from, $to, $ktype );
			if ( '' !== $error ) {
				self::back( 'models', 'ktype' === $error ? 'model_ktype' : 'model_exists', $again );
			}
			self::back( 'models', 'model_saved' );
		}

		if ( Models::find( $names ) ) {
			self::back( 'models', 'model_exists' );
		}
		if ( $ktype && Models::find_by_ktype( $ktype ) ) {
			self::back( 'models', 'model_ktype' );
		}
		Models::find_or_create( $names, $from, $to, $ktype );
		self::back( 'models', 'model_saved' );
	}

	/**
	 * Deletes a model.
	 */
	public static function model_delete(): void {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce named after this ID is checked on the next line.
		check_admin_referer( 'drovne_fitment_model_delete_' . $id );

		Models::delete( $id );
		self::back( 'models', 'model_deleted' );
	}

	/**
	 * Reads an uploaded file and prepares the preview.
	 */
	public static function import_preview(): void {
		self::guard();
		check_admin_referer( 'drovne_fitment_import_preview' );

		if ( WooCommerce\Importer::busy() ) {
			self::back( 'import', 'import_busy' );
		}

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';

		if ( ! isset( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
			self::import_error( __( 'Choose a CSV file.', 'drovne-fitment-for-woocommerce' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		// wp_handle_upload() checks the upload; the file is read once and deleted right after.
		$upload = wp_handle_upload(
			$_FILES['file'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passed whole to wp_handle_upload(), which validates it.
			array(
				'test_form' => false,
				'mimes'     => array(
					'csv' => 'text/csv',
					'txt' => 'text/plain',
				),
			)
		);
		if ( isset( $upload['error'] ) || empty( $upload['file'] ) ) {
			self::import_error( isset( $upload['error'] ) ? (string) $upload['error'] : __( 'The file could not be uploaded.', 'drovne-fitment-for-woocommerce' ) );
		}

		$name  = isset( $_FILES['file']['name'] ) ? sanitize_file_name( wp_unslash( (string) $_FILES['file']['name'] ) ) : '';
		$error = WooCommerce\Importer::preview( (string) $upload['file'], $type, $mode, $name );
		wp_delete_file( (string) $upload['file'] );

		if ( '' !== $error ) {
			self::import_error( $error );
		}
		wp_safe_redirect( self::url( 'import' ) );
		exit;
	}

	/**
	 * Keeps an import error for the next page view and goes back.
	 *
	 * @param string $message Message.
	 */
	private static function import_error( string $message ): never {
		set_transient( 'drovne_fitment_import_error_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
		self::back( 'import', 'import_error' );
	}

	/**
	 * Applies the preview.
	 */
	public static function import_apply(): void {
		self::guard();
		check_admin_referer( 'drovne_fitment_import_apply' );

		WooCommerce\Importer::apply();
		self::back( 'import', WooCommerce\Importer::busy() ? 'import_started' : 'import_done' );
	}

	/**
	 * Drops the preview or the report.
	 */
	public static function import_cancel(): void {
		self::guard();
		check_admin_referer( 'drovne_fitment_import_cancel' );

		WooCommerce\Importer::cancel();
		wp_safe_redirect( self::url( 'import' ) );
		exit;
	}

	/**
	 * Sends a CSV export.
	 */
	public static function export(): void {
		self::send_csv( 'drovne_fitment_export', false );
	}

	/**
	 * Sends a CSV template.
	 */
	public static function template(): void {
		self::send_csv( 'drovne_fitment_template', true );
	}

	/**
	 * Streams a CSV file to the browser.
	 *
	 * @param string $action   Nonce action.
	 * @param bool   $template Send the template instead of the data.
	 */
	private static function send_csv( string $action, bool $template ): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'drovne-fitment-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$type = in_array( $type, WooCommerce\Importer::types(), true ) ? $type : WooCommerce\Importer::TYPE_FITMENTS;

		$delimiter = WooCommerce\Csv::export_delimiter();
		$name      = 'drovne-fitment-' . $type . ( $template ? '-template' : '-' . gmdate( 'Y-m-d' ) ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download to the browser.
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		// The byte order mark lets spreadsheet programs read accented letters.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming the download to the browser.
		fwrite( $out, "\xEF\xBB\xBF" );
		if ( $template ) {
			WooCommerce\Exporter::template( $out, $type, $delimiter );
		} else {
			WooCommerce\Exporter::write( $out, $type, $delimiter );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming the download to the browser.
		fclose( $out );
		exit;
	}

	/**
	 * Saves the settings, and adds or removes levels when their number changed.
	 */
	public static function settings_save(): void {
		self::guard();
		check_admin_referer( 'drovne_fitment_settings_save' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::save() keeps only known keys and sanitizes each one.
		$input           = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array();
		$notice          = 'settings_saved';
		$now             = Settings::levels();
		$asked           = isset( $input['levels'] ) && is_numeric( $input['levels'] ) ? max( 1, min( Settings::MAX_LEVELS, (int) $input['levels'] ) ) : $now;
		$input['levels'] = $now;

		if ( $asked !== $now ) {
			$had = Models::count() > 0;
			if ( WooCommerce\Importer::busy() ) {
				$notice = 'levels_busy';
			} elseif ( $asked < $now && $had && empty( $_POST['levels_confirm'] ) ) {
				$notice = 'levels_unconfirmed';
			} else {
				// A staged preview was read with the old levels.
				WooCommerce\Importer::cancel();
				if ( $asked > $now ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each name goes through Models::clean_name().
					$fill = isset( $_POST['fill'] ) && is_array( $_POST['fill'] ) ? array_map( 'strval', array_filter( wp_unslash( $_POST['fill'] ), 'is_scalar' ) ) : array();
					Models::add_levels( $now, $asked, $fill );
					$notice = $had ? 'levels_added' : $notice;
				} else {
					Models::remove_levels( $asked );
					$notice = $had ? 'levels_removed' : $notice;
				}
				$input['levels'] = $asked;
			}
		}
		$pages_before = Settings::on( 'model_pages' );
		Settings::save( $input );
		if ( Settings::on( 'model_pages' ) ) {
			WooCommerce\Model_Pages::ensure_page();
		}
		if ( Settings::on( 'model_pages' ) !== $pages_before ) {
			WooCommerce\Model_Pages::schedule_flush();
		}
		self::back( 'settings', $notice );
	}

	/**
	 * Deletes every model.
	 */
	public static function models_purge(): void {
		self::guard();
		check_admin_referer( 'drovne_fitment_models_purge' );

		if ( empty( $_POST['confirm'] ) ) {
			self::back( 'settings', 'purge_unconfirmed' );
		}

		Models::delete_all();
		self::back( 'settings', 'models_purged' );
	}
}
