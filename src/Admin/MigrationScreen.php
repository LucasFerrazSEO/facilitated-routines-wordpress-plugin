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
		Ui::card( 'faciro-go-back', __( 'Going back to the previous version', 'facilitated-routines' ), __( 'The options keep the names and values of the previous versions, so version 2.6.48 can be installed over this one without losing settings. The history, the quarantine and the totals by day stay in the database until the plugin is deleted.', 'facilitated-routines' ), 'undo', 'undo' );
		Ui::card_end();
	}

	/**
	 * Steps.
	 *
	 * @param array<string, mixed> $state State.
	 * @return void
	 */
	private function steps( array $state ) {
		/* translators: %s: version. */
		Ui::card( 'faciro-migration', __( 'Steps', 'facilitated-routines' ), '' === $state['from'] ? __( 'New installation: there was nothing to bring.', 'facilitated-routines' ) : sprintf( __( 'From version %s.', 'facilitated-routines' ), $state['from'] ) );
		$rows  = array();
		$again = 'failed' === $state['status'];
		foreach ( array_keys( Steps::ALL ) as $id ) {
			$step   = isset( $state['steps'][ $id ] ) ? $state['steps'][ $id ] : array(
				'status' => 'pending',
				'done'   => 0,
				'error'  => '',
			);
			$again  = $again || '' !== $step['error'];
			$rows[] = array( Labels::step( $id ), array( 'html' => Ui::tag( Labels::status( $step['status'] ), 'done' === $step['status'] ? 'ok' : ( '' === $step['error'] ? 'undo' : 'bad' ), 'done' === $step['status'] ? 'check' : '' ) ), number_format_i18n( $step['done'] ), '' === $step['error'] ? '-' : $step['error'] );
		}
		Ui::table( __( 'Steps', 'facilitated-routines' ), array( __( 'Step', 'facilitated-routines' ), __( 'Status', 'facilitated-routines' ), __( 'Items', 'facilitated-routines' ), __( 'Error', 'facilitated-routines' ) ), $rows, 'faciro-steps' );
		if ( $again ) {
			Ui::button( Screen::ACTION, array( 'faciro_do' => 'again' ), __( 'Try again', 'facilitated-routines' ) );
		}
		Ui::card_end();
	}

	/**
	 * Adjustments that a previous version turned on.
	 *
	 * @return void
	 */
	private function choices() {
		$pending = Choices::pending();
		Ui::card( 'faciro-answers', __( 'Adjustments turned on by a previous version', 'facilitated-routines' ) );
		if ( ! $pending ) {
			echo '<p>' . esc_html__( 'None is waiting for an answer.', 'facilitated-routines' ) . '</p>';
			Ui::card_end();
			return;
		}
		echo '<p class="fr-about">' . esc_html__( 'A previous version turned on the adjustments below without asking. Nothing changes until you answer; what you turn off can be undone in the history.', 'facilitated-routines' ) . '</p>';
		$all  = Labels::settings();
		$rows = array();
		foreach ( $pending as $key ) {
			ob_start();
			Ui::form( Screen::ACTION, array( 'faciro_key' => $key ) );
			echo '<span class="fr-buttons">';
			foreach ( array(
				'keep' => __( 'Keep', 'facilitated-routines' ),
				'off'  => __( 'Turn off', 'facilitated-routines' ),
			) as $do => $text ) {
				echo '<button type="submit" class="button" name="faciro_do" value="' . esc_attr( $do ) . '">' . esc_html( $text ) . '<span class="screen-reader-text">: ' . esc_html( Labels::setting( $key ) ) . '</span></button> ';
			}
			echo '</span></form>';
			$rows[] = array(
				array( 'html' => esc_html( Labels::setting( $key ) ) . ' <code>' . esc_html( $key ) . '</code>' ),
				isset( $all[ $key ] ) ? $all[ $key ][1] : '',
				array( 'html' => (string) ob_get_clean() ),
			);
		}
		Ui::table( __( 'Adjustments', 'facilitated-routines' ), array( __( 'Adjustment', 'facilitated-routines' ), __( 'What it does', 'facilitated-routines' ), __( 'Answer', 'facilitated-routines' ) ), $rows, 'faciro-choices' );
		Ui::card_end();
	}

	/**
	 * Old logs.
	 *
	 * @return void
	 */
	private function old() {
		$old = OldData::summary();
		Ui::card( 'faciro-old-logs', __( 'Logs of previous versions', 'facilitated-routines' ), '', 'trash', $old['rows'] ? 'bad' : 'plain' );
		if ( ! $old['rows'] ) {
			echo '<p>' . esc_html__( 'There is nothing left of them.', 'facilitated-routines' ) . '</p>';
			Ui::card_end();
			return;
		}
		/* translators: 1: number of rows, 2: date. */
		echo '<p>' . esc_html( sprintf( _n( '%1$s row, already added up by day. It will be deleted on %2$s, with the IP addresses, countries and browsers that previous versions kept.', '%1$s rows, already added up by day. They will be deleted on %2$s, with the IP addresses, countries and browsers that previous versions kept.', (int) $old['rows'], 'facilitated-routines' ), number_format_i18n( $old['rows'] ), $old['expires'] ? (string) wp_date( get_option( 'date_format' ), $old['expires'] ) : '-' ) ) . '</p>';
		Ui::button( Screen::ACTION, array( 'faciro_do' => 'delete' ), __( 'Delete now', 'facilitated-routines' ), '', __( 'Delete the old logs now? It cannot be undone.', 'facilitated-routines' ), 'fr-danger' );
		Ui::card_end();
	}
}
