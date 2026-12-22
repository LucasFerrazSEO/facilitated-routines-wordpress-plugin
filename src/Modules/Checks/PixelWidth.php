<?php
/**
 * Estimated width of a title or of a description in a page of results.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the advance width of each character in Arial, from the public metrics of Helvetica (Adobe Core 14),
 * in thousandths of the size. The limits are estimates used in the market: Google publishes none.
 */
class PixelWidth {

	const TITLE_SIZE        = 20;
	const TITLE_LIMIT       = 600;
	const DESCRIPTION_SIZE  = 14;
	const DESCRIPTION_LIMIT = 920;

	const DIGIT = 556;
	const UPPER = array( 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611 );
	const LOWER = array( 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500 );
	const OTHER = array(
		' '            => 278,
		'!'            => 278,
		'"'            => 355,
		'#'            => 556,
		'$'            => 556,
		'%'            => 889,
		'&'            => 667,
		"'"            => 191,
		'('            => 333,
		')'            => 333,
		'*'            => 389,
		'+'            => 584,
		','            => 278,
		'-'            => 333,
		'.'            => 278,
		'/'            => 278,
		':'            => 278,
		';'            => 278,
		'<'            => 584,
		'='            => 584,
		'>'            => 584,
		'?'            => 556,
		'@'            => 1015,
		'['            => 278,
		'\\'           => 278,
		']'            => 278,
		'^'            => 469,
		'_'            => 556,
		'`'            => 333,
		'{'            => 334,
		'|'            => 260,
		'}'            => 334,
		'~'            => 584,
		"\xC2\xA0"     => 278,
		"\xE2\x80\x93" => 556,
		"\xE2\x80\x94" => 1000,
		"\xE2\x80\x98" => 222,
		"\xE2\x80\x99" => 222,
		"\xE2\x80\x9C" => 333,
		"\xE2\x80\x9D" => 333,
		"\xE2\x80\xA2" => 350,
		"\xE2\x80\xA6" => 1000,
		"\xC2\xAB"     => 556,
		"\xC2\xBB"     => 556,
		"\xC2\xB7"     => 278,
		"\xC2\xB0"     => 400,
		"\xC2\xAA"     => 370,
		"\xC2\xBA"     => 365,
		"\xC2\xA9"     => 737,
		"\xC2\xAE"     => 737,
		"\xE2\x82\xAC" => 556,
		"\xC2\xA3"     => 556,
		"\xC2\xBF"     => 611,
		"\xC2\xA1"     => 333,
		"\xC3\x97"     => 584,
		"\xC3\xB7"     => 584,
		// The accented "i" is wider than the plain one.
		"\xC3\xAC"     => 278,
		"\xC3\xAD"     => 278,
		"\xC3\xAE"     => 278,
		"\xC3\xAF"     => 278,
		// Letters that are not a plain letter with an accent.
		"\xC3\x9F"     => 611,
		"\xC3\xA6"     => 889,
		"\xC3\x86"     => 1000,
		"\xC5\x93"     => 944,
		"\xC5\x92"     => 1000,
		"\xC3\xB8"     => 611,
		"\xC3\x98"     => 778,
	);

	/**
	 * Width in pixels, or null when the text has letters whose width is not in the table.
	 *
	 * @param string $text Text.
	 * @param int    $size Size of the font.
	 * @return float|null
	 */
	public static function of( $text, $size ) {
		$sum = 0;
		foreach ( (array) preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			$width = self::char( (string) $char );
			if ( null === $width ) {
				return null;
			}
			$sum += $width;
		}
		return $sum * $size / 1000;
	}

	/**
	 * Width of a character.
	 *
	 * @param string $char Character.
	 * @return int|null
	 */
	private static function char( $char ) {
		if ( isset( self::OTHER[ $char ] ) ) {
			return self::OTHER[ $char ];
		}
		if ( preg_match( '/^[\p{Mn}\p{Me}\p{Cf}]$/u', $char ) ) {
			return 0;
		}
		if ( preg_match( '/^\p{L}$/u', $char ) && 1 !== strlen( $char ) ) {
			$char = preg_match( '/^\p{Latin}$/u', $char ) ? remove_accents( $char, 'en_US' ) : '';
		}
		if ( 1 === strlen( $char ) ) {
			$code = ord( $char );
			if ( $code >= 48 && $code <= 57 ) {
				return self::DIGIT;
			}
			if ( $code >= 65 && $code <= 90 ) {
				return self::UPPER[ $code - 65 ];
			}
			if ( $code >= 97 && $code <= 122 ) {
				return self::LOWER[ $code - 97 ];
			}
		}
		if ( '' === $char || preg_match( '/^\p{L}/u', $char ) ) {
			return null;
		}
		// Arrows, emoji and other symbols come from another font.
		return preg_match( '/^\p{S}$/u', $char ) ? 1000 : 556;
	}
}
