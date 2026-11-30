<?php
/**
 * CSV reading.
 *
 * @package Drovne\Fitment\WooCommerce
 */

namespace Drovne\Fitment\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the import files: UTF-8 with or without BOM, comma, semicolon or tab, a header row with English or Italian names.
 * Level columns are level_1, level_2 and so on; the names the shop gave to its levels work too, such as "Engine".
 */
final class Csv {

	/**
	 * Column names accepted for each field.
	 */
	private const ALIASES = array(
		'sku'        => array( 'sku', 'codice prodotto', 'codice articolo', 'articolo' ),
		'product_id' => array( 'product_id', 'product id', 'id prodotto', 'id' ),
		'level_1'    => array( 'level_1', 'make', 'marca' ),
		'level_2'    => array( 'level_2', 'model', 'modello' ),
		'year_from'  => array( 'year_from', 'year from', 'from', 'anno_da', 'anno da', 'dal' ),
		'year_to'    => array( 'year_to', 'year to', 'to', 'anno_a', 'anno a', 'al' ),
		'note'       => array( 'note', 'nota', 'notes', 'note di montaggio' ),
		'type'       => array( 'type', 'kind', 'tipo' ),
		'brand'      => array( 'brand', 'marchio', 'produttore' ),
		'code'       => array( 'code', 'codice', 'oe', 'oem' ),
		'ktype'      => array( 'ktype', 'k type', 'k_type', 'tecdoc ktype', 'tecdoc k type' ),
	);

	/**
	 * Reads a file.
	 *
	 * @param string $path File path.
	 * @return array{columns: array<string, int>, rows: array<int, array<string, string>>, error: string}
	 *         Rows are keyed by their line number in the file, values by field name.
	 */
	public static function read( string $path ): array {
		$result = array(
			'columns' => array(),
			'rows'    => array(),
			'error'   => '',
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local upload in the dashboard; WP_Filesystem would add nothing here.
		$text = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
		if ( '' === trim( $text ) ) {
			$result['error'] = __( 'The file is empty.', 'drovne-fitment-for-woocommerce' );
			return $result;
		}

		$text = self::to_utf8( $text );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for str_getcsv-like reading that keeps quoted line breaks.
		$stream = fopen( 'php://temp', 'r+' );
		if ( false === $stream ) {
			$result['error'] = __( 'The file could not be read.', 'drovne-fitment-for-woocommerce' );
			return $result;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream.
		fwrite( $stream, $text );
		rewind( $stream );

		$first     = strtok( $text, "\n" );
		$delimiter = self::delimiter( false === $first ? '' : $first );
		$header    = fgetcsv( $stream, 0, $delimiter, '"', '' );
		if ( ! is_array( $header ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
			fclose( $stream );
			$result['error'] = __( 'The file has no header row.', 'drovne-fitment-for-woocommerce' );
			return $result;
		}

		foreach ( $header as $index => $name ) {
			$field = self::field( (string) $name );
			if ( '' !== $field && ! isset( $result['columns'][ $field ] ) ) {
				$result['columns'][ $field ] = (int) $index;
			}
		}

		$line = 1;
		while ( false !== ( $cells = fgetcsv( $stream, 0, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard CSV loop.
			++$line;
			if ( array( null ) === $cells || '' === trim( implode( '', array_map( 'strval', $cells ) ) ) ) {
				continue;
			}
			$row = array();
			foreach ( $result['columns'] as $field => $index ) {
				$row[ $field ] = trim( (string) ( $cells[ $index ] ?? '' ) );
			}
			$result['rows'][ $line ] = $row;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		fclose( $stream );

		return $result;
	}

	/**
	 * Picks the delimiter that appears most in the header row.
	 *
	 * @param string $line Header row.
	 */
	public static function delimiter( string $line ): string {
		$best  = ',';
		$count = 0;
		foreach ( array( ';', ',', "\t" ) as $candidate ) {
			$found = substr_count( $line, $candidate );
			if ( $found > $count ) {
				$best  = $candidate;
				$count = $found;
			}
		}

		return $best;
	}

	/**
	 * Maps a header name to a field, or ''.
	 *
	 * @param string $name Header cell.
	 */
	public static function field( string $name ): string {
		$name = strtolower( trim( str_replace( array( '_', '-' ), ' ', $name ) ) );
		foreach ( self::ALIASES as $field => $aliases ) {
			foreach ( $aliases as $alias ) {
				if ( str_replace( '_', ' ', $alias ) === $name ) {
					return $field;
				}
			}
		}

		if ( preg_match( '/^level (\d+)$/', $name, $match ) && (int) $match[1] >= 1 && (int) $match[1] <= \Drovne\Fitment\Settings::MAX_LEVELS ) {
			return 'level_' . (int) $match[1];
		}

		foreach ( Importer::level_labels() as $index => $label ) {
			if ( mb_strtolower( trim( $label ) ) === $name ) {
				return 'level_' . ( $index + 1 );
			}
		}

		return '';
	}

	/**
	 * Writes one CSV line to an open stream.
	 *
	 * @param resource $stream    Stream.
	 * @param string[] $cells     Cells.
	 * @param string   $delimiter Delimiter.
	 */
	public static function write( $stream, array $cells, string $delimiter ): void {
		$safe = array();
		foreach ( $cells as $cell ) {
			// A cell that starts like a formula is quoted with an apostrophe, so spreadsheets do not run it.
			$safe[] = preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
		}
		fputcsv( $stream, $safe, $delimiter, '"', '' );
	}

	/**
	 * Delimiter for exported files: semicolon where the shop writes decimals with a comma, as spreadsheets there expect.
	 */
	public static function export_delimiter(): string {
		return ',' === wc_get_price_decimal_separator() ? ';' : ',';
	}

	/**
	 * Removes a BOM and converts Windows-1252 text to UTF-8.
	 *
	 * @param string $text File content.
	 */
	private static function to_utf8( string $text ): string {
		if ( str_starts_with( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		}
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}

		return str_replace( array( "\r\n", "\r" ), "\n", $text );
	}
}
