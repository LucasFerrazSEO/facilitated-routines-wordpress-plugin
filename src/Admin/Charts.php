<?php
/**
 * Charts made of HTML and lines.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every chart has its numbers written: the color and the size never say anything alone.
 */
class Charts {

	/**
	 * Bars, one for each day, and the same numbers in a table.
	 *
	 * @param string             $title Name of the chart.
	 * @param array<string, int> $days  Number of each day, the oldest first.
	 * @param string             $id    Id of the table.
	 * @return void
	 */
	public static function days( $title, array $days, $id ) {
		$top  = max( 1, $days ? max( $days ) : 0 );
		$best = (string) array_search( $top, $days, true );
		/* translators: 1: name of the chart, 2: sum, 3: number of days. */
		$label = sprintf( __( '%1$s: %2$s in %3$d days.', 'facilitated-routines' ), $title, number_format_i18n( array_sum( $days ) ), count( $days ) );
		if ( '' !== $best ) {
			/* translators: 1: number, 2: day. */
			$label .= ' ' . sprintf( __( 'The highest was %1$s, on %2$s.', 'facilitated-routines' ), number_format_i18n( $top ), Ui::day( $best ) );
		}
		$last = (string) array_key_last( $days );
		echo '<div class="fr-chart" role="img" aria-label="' . esc_attr( $label . ' ' . __( 'The numbers are in the table below.', 'facilitated-routines' ) ) . '">';
		foreach ( $days as $day => $number ) {
			$size = $number ? max( 2, (int) round( 100 * $number / $top ) ) : 0;
			echo '<div class="fr-day' . ( $last === $day ? ' fr-day-last' : '' ) . '"><strong>' . esc_html( number_format_i18n( $number ) ) . '</strong><svg class="fr-column" aria-hidden="true" focusable="false" viewBox="0 0 10 100" preserveAspectRatio="none"><rect x="0" y="' . (int) ( 100 - $size ) . '" width="10" height="' . (int) $size . '"></rect></svg><span>' . esc_html( (string) mysql2date( 'j', $day . ' 00:00:00' ) ) . '</span></div>';
		}
		echo '</div><details class="fr-more"><summary>' . esc_html__( 'The same numbers in a table', 'facilitated-routines' ) . '</summary>';
		$rows = array();
		foreach ( array_reverse( $days, true ) as $day => $number ) {
			$rows[] = array( Ui::day( $day ), number_format_i18n( $number ) );
		}
		Ui::table( $title, array( __( 'Day', 'facilitated-routines' ), __( 'Number', 'facilitated-routines' ) ), $rows, $id );
		echo '</details>';
	}

	/**
	 * A bar divided in parts, with each part written below.
	 *
	 * @param string                                          $title Name.
	 * @param array<int, array{0: string, 1: int, 2: string}> $parts Name, number and kind: info, ok, undo, bad or plain.
	 * @return void
	 */
	public static function share( $title, array $parts ) {
		$total = (int) array_sum( array_column( $parts, 1 ) );
		$said  = array();
		$bar   = '';
		$list  = '';
		$at    = 0;
		foreach ( $parts as $part ) {
			$percent = $total ? 100 * $part[1] / $total : 0;
			/* translators: %s: number. The sign of percentage goes after it. */
			$share  = str_replace( array( '%%', '%s' ), array( '%', number_format_i18n( round( $percent ) ) ), __( '%s%%', 'facilitated-routines' ) ); // A translation with a loose "%" must not break the screen.
			$kind   = sanitize_html_class( $part[2] );
			$said[] = $part[0] . ' ' . number_format_i18n( $part[1] );
			$bar   .= $part[1] ? '<rect class="fr-is-' . esc_attr( $kind ) . '" x="' . esc_attr( number_format( $at, 2, '.', '' ) ) . '" y="0" width="' . esc_attr( number_format( $percent, 2, '.', '' ) ) . '" height="10"></rect>' : '';
			$at    += $percent;
			$list  .= '<li><span class="fr-dot fr-is-' . esc_attr( $kind ) . '" aria-hidden="true"></span>' . esc_html( $part[0] ) . ' <strong>' . esc_html( number_format_i18n( $part[1] ) ) . '</strong> <span>' . esc_html( $share ) . '</span></li>';
		}
		echo '<div class="fr-share"><svg role="img" aria-label="' . esc_attr( $title . ': ' . implode( ', ', $said ) ) . '" focusable="false" viewBox="0 0 100 10" preserveAspectRatio="none">' . $bar . '</svg><ul>' . $list . '</ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * A small bar beside a number. The number is written next to it.
	 *
	 * @param int $number Number.
	 * @param int $top    The highest of the list.
	 * @return string HTML.
	 */
	public static function meter( $number, $top ) {
		return '<svg class="fr-meter" aria-hidden="true" focusable="false" viewBox="0 0 100 10" preserveAspectRatio="none"><rect class="fr-meter-all" x="0" y="0" width="100" height="10"></rect><rect x="0" y="0" width="' . (int) round( 100 * $number / max( 1, $top ) ) . '" height="10"></rect></svg>';
	}
}
