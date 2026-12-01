<?php
/**
 * Comparison of two texts, line by line.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What leaves and what enters, in color, with a sign, the element that means it and a text.
 */
class Diff {

	/**
	 * The comparison.
	 *
	 * @param string $before Text before.
	 * @param string $after  Text after.
	 * @return string HTML; empty when no line is different.
	 */
	public static function html( $before, $after ) {
		$before = normalize_whitespace( wp_check_invalid_utf8( $before, true ) );
		$after  = normalize_whitespace( wp_check_invalid_utf8( $after, true ) );
		if ( $before === $after ) {
			return '';
		}
		if ( ! class_exists( 'Text_Diff', false ) ) {
			require_once ABSPATH . WPINC . '/wp-diff.php';
		}
		$diff = new \Text_Diff( 'auto', array( self::lines( $before ), self::lines( $after ) ) );
		$html = '';
		foreach ( $diff->getDiff() as $part ) {
			if ( $part instanceof \Text_Diff_Op_copy ) {
				$html .= self::rows( (array) $part->orig, '', '' );
				continue;
			}
			$html .= self::rows( is_array( $part->orig ) ? $part->orig : array(), 'del', "\xe2\x88\x92" );
			$html .= self::rows( is_array( $part->final ) ? $part->final : array(), 'ins', '+' );
		}
		return '<ol class="fr-diff">' . $html . '</ol>';
	}

	/**
	 * Lines of a text. An empty text has none.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function lines( $text ) {
		return '' === $text ? array() : explode( "\n", $text );
	}

	/**
	 * Lines of one kind.
	 *
	 * @param array<int, string> $lines   Lines.
	 * @param string             $element Element: ins, del or empty.
	 * @param string             $sign    Sign.
	 * @return string HTML.
	 */
	private static function rows( array $lines, $element, $sign ) {
		$said = 'ins' === $element ? __( 'Added:', 'facilitated-routines' ) : __( 'Removed:', 'facilitated-routines' );
		$html = '';
		foreach ( $lines as $line ) {
			$text  = esc_html( $line );
			$html .= '<li' . ( '' === $element ? '' : ' class="fr-diff-' . $element . '"' ) . '><span class="fr-sign" aria-hidden="true">' . $sign . '</span>';
			$html .= '' === $element ? '<span>' . $text . '</span>' : '<span class="screen-reader-text">' . esc_html( $said ) . '</span><' . $element . '>' . $text . '</' . $element . '>';
			$html .= '</li>';
		}
		return $html;
	}
}
