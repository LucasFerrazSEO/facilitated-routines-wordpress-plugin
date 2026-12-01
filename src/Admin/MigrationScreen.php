<?php
/**
 * Migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Migration\Choices;
use FacilitatedRoutines\Migration\OldData;
use FacilitatedRoutines\Migration\Screen;
use FacilitatedRoutines\Migration\State;
use FacilitatedRoutines\Migration\Steps;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Steps, adjustments waiting for an answer, old logs and how to go back.
 */
class MigrationScreen {

	const PAGE = 'facilitated-routines-migration';

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$state = State::get();
		$this->steps( $state );
		if ( 'done' === $state['status'] ) {
			$this->choices();
			$this->old();
		}
		echo '<h2>' . esc_html__( 'Going back to the previous version', 'facilitated-routines' ) . '</h2><p>' . esc_html__( 'The options keep the names and values of the previous versions, so version 2.6.48 can be installed over this one without losing settings. The history, the quarantine and the totals by day stay in the database until the plugin is deleted.', 'facilitated-routines' ) . '</p>';
	}

	/**
	 * Steps.
	 *
	 * @param array<string, mixed> $state State.
	 * @return void
	 */
	private function steps( array $state ) {
		echo '<h2>' . esc_html__( 'Steps', 'facilitated-routines' ) . '</h2>';
		/* translators: %s: version. */
		echo '<p>' . esc_html( '' === $state['from'] ? __( 'New installation: there was nothing to bring.', 'facilitated-routines' ) : sprintf( __( 'From version %s.', 'facilitated-routines' ), $state['from'] ) ) . '</p>';
		$rows  = array();
		$again = 'failed' === $state['status'];
		foreach ( array_keys( Steps::ALL ) as $id ) {
			$step   = isset( $state['steps'][ $id ] ) ? $state['steps'][ $id ] : array(
				'status' => 'pending',
				'done'   => 0,
				'error'  => '',
			);
			$again  = $again || '' !== $step['error'];
			$rows[] = array( Labels::step( $id ), Labels::status( $step['status'] ), number_format_i18n( $step['done'] ), '' === $step['error'] ? '-' : $step['error'] );
		}
		Ui::table( __( 'Steps', 'facilitated-routines' ), array( __( 'Step', 'facilitated-routines' ), __( 'Status', 'facilitated-routines' ), __( 'Items', 'facilitated-routines' ), __( 'Error', 'facilitated-routines' ) ), $rows, 'faciro-steps' );
		if ( $again ) {
			Ui::button( Screen::ACTION, array( 'faciro_do' => 'again' ), __( 'Try again', 'facilitated-routines' ) );
		}
	}

	/**
	 * Adjustments that a previous version turned on.
	 *
	 * @return void
	 */
	private function choices() {
		$pending = Choices::pending();
		echo '<h2>' . esc_html__( 'Adjustments turned on by a previous version', 'facilitated-routines' ) . '</h2>';
		if ( ! $pending ) {
			echo '<p>' . esc_html__( 'None is waiting for an answer.', 'facilitated-routines' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'A previous version turned on the adjustments below without asking. Nothing changes until you answer; what you turn off can be undone in the history.', 'facilitated-routines' ) . '</p>';
		$all  = Labels::settings();
		$rows = array();
		foreach ( $pending as $key ) {
			ob_start();
			Ui::form( Screen::ACTION, array( 'faciro_key' => $key ) );
			foreach ( array(
				'keep' => __( 'Keep', 'facilitated-routines' ),
				'off'  => __( 'Turn off', 'facilitated-routines' ),
			) as $do => $text ) {
				echo '<button type="submit" class="button" name="faciro_do" value="' . esc_attr( $do ) . '">' . esc_html( $text ) . '<span class="screen-reader-text">: ' . esc_html( Labels::setting( $key ) ) . '</span></button> ';
			}
			echo '</form>';
			$rows[] = array(
				array( 'html' => esc_html( Labels::setting( $key ) ) . ' <code>' . esc_html( $key ) . '</code>' ),
				isset( $all[ $key ] ) ? $all[ $key ][1] : '',
				array( 'html' => (string) ob_get_clean() ),
			);
		}
		Ui::table( __( 'Adjustments', 'facilitated-routines' ), array( __( 'Adjustment', 'facilitated-routines' ), __( 'What it does', 'facilitated-routines' ), __( 'Answer', 'facilitated-routines' ) ), $rows, 'faciro-choices' );
	}

	/**
	 * Old logs.
	 *
	 * @return void
	 */
	private function old() {
		$old = OldData::summary();
		echo '<h2>' . esc_html__( 'Logs of previous versions', 'facilitated-routines' ) . '</h2>';
		if ( ! $old['rows'] ) {
			echo '<p>' . esc_html__( 'There is nothing left of them.', 'facilitated-routines' ) . '</p>';
			return;
		}
		/* translators: 1: number of rows, 2: date. */
		echo '<p>' . esc_html( sprintf( __( '%1$s rows, already added up by day. They will be deleted on %2$s, with the IP addresses, countries and browsers that previous versions kept.', 'facilitated-routines' ), number_format_i18n( $old['rows'] ), $old['expires'] ? (string) wp_date( get_option( 'date_format' ), $old['expires'] ) : '-' ) ) . '</p>';
		Ui::button( Screen::ACTION, array( 'faciro_do' => 'delete' ), __( 'Delete now', 'facilitated-routines' ), '', __( 'Delete the old logs now? It cannot be undone.', 'facilitated-routines' ) );
	}
}
