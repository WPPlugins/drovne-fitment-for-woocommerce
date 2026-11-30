<?php
/**
 * Shared interface pieces.
 *
 * @package Drovne\Fitment
 */

namespace Drovne\Fitment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small components of the admin page. Each one escapes its own output.
 */
final class Ui {

	/**
	 * Prints a figure card.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $note  Line under the value.
	 * @param string $tone  Empty, good or alert.
	 */
	public static function stat( string $label, string $value, string $note = '', string $tone = '' ): void {
		?>
		<div class="drovne-fitment-stat<?php echo '' !== $tone ? ' is-' . esc_attr( $tone ) : ''; ?>">
			<span class="drovne-fitment-stat-label"><?php echo esc_html( $label ); ?></span>
			<span class="drovne-fitment-stat-value"><?php echo esc_html( $value ); ?></span>
			<?php if ( '' !== $note ) : ?>
				<span class="drovne-fitment-stat-note"><?php echo esc_html( $note ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints a pill.
	 *
	 * @param string $label Text.
	 * @param string $tone  good, bad, busy or empty.
	 */
	public static function pill( string $label, string $tone = '' ): void {
		echo '<span class="drovne-fitment-pill' . ( '' === $tone ? '' : ' is-' . esc_attr( $tone ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Prints a setting row with a switch.
	 *
	 * @param string $name    Field name inside the settings array.
	 * @param bool   $checked Current value.
	 * @param string $title   Title.
	 * @param string $help    Help text.
	 * @param string $label   Text next to the switch.
	 */
	public static function switch_row( string $name, bool $checked, string $title, string $help, string $label ): void {
		?>
		<div class="drovne-fitment-setting">
			<div>
				<span class="drovne-fitment-setting-title"><?php echo esc_html( $title ); ?></span>
				<span class="drovne-fitment-help"><?php echo esc_html( $help ); ?></span>
			</div>
			<div>
				<label class="drovne-fitment-switch">
					<input type="hidden" name="<?php echo esc_attr( 'settings[' . $name . ']' ); ?>" value="0" />
					<input type="checkbox" name="<?php echo esc_attr( 'settings[' . $name . ']' ); ?>" value="1" <?php checked( $checked ); ?> />
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the plugin's mark: a gear and a check.
	 */
	public static function mark(): void {
		?>
		<svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true" focusable="false">
			<rect width="36" height="36" rx="9" fill="#fff" fill-opacity="0.12" />
			<circle cx="16" cy="17" r="7.5" fill="none" stroke="#f3b45b" stroke-width="2.4" stroke-dasharray="3.2 2.3" />
			<circle cx="16" cy="17" r="3.2" fill="none" stroke="#fff" stroke-width="2" />
			<path d="M21.5 25.5 L24.5 28.5 L30 22" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />
		</svg>
		<?php
	}
}
