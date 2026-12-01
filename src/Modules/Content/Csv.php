<?php
/**
 * Lines of a CSV file.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every cell is quoted, and no cell can be read as a formula by a spreadsheet, whichever separator it uses.
 */
class Csv {

	const BOM = "\xEF\xBB\xBF";

	/**
	 * One line.
	 *
	 * @param array<int, mixed> $cells Cells.
	 * @return string
	 */
	public static function line( array $cells ) {
		return implode( ',', array_map( array( __CLASS__, 'cell' ), $cells ) ) . "\r\n";
	}

	/**
	 * One cell.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function cell( $value ) {
		$text = is_scalar( $value ) ? wp_check_invalid_utf8( (string) $value, true ) : '';
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', trim( $text, "\x00..\x1F\x7F" ) );
		// What starts a formula: the signs, their full width forms, and | and % of the old exchange commands.
		$sign = '[=+\-@|%\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}\x{2212}]';
		$text = (string) preg_replace( '/^(?=[\s\p{Z}\p{Cf}"]*' . $sign . ')/u', "'", $text );
		// A spreadsheet that separates by semicolon starts a cell there.
		$text = (string) preg_replace( '/;(?=[\s\p{Z}\p{Cf}"]*' . $sign . ')/u', ";'", $text );
		return '"' . str_replace( '"', '""', $text ) . '"';
	}
}
