<?php
/**
 * Queue and schedule.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Jobs\Scheduler;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routines, how often each one runs, and what is in the queue.
 */
class QueueScreen {

	const PAGE     = 'facilitated-routines-queue';
	const PER_PAGE = 20;

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$operation = sanitize_key( Ui::query( 'faciro_op' ) );
		if ( '' !== $operation && ! isset( PlanForm::PAGES[ $operation ] ) && Registry::get( $operation ) ) {
			PlanForm::render( $operation, '', '' ); // An operation of another plugin.
		}
		$this->schedule();
		$this->tasks();
	}

	/**
	 * Routines.
	 *
	 * @return void
	 */
	private function schedule() {
		$last = get_option( Scheduler::LAST, array() );
		$rows = array();
		foreach ( Scheduler::tasks() as $id => $task ) {
			$rows[] = array(
				$task['label'],
				array( 'html' => $this->frequency( $id, $task ) ),
				is_array( $last ) && isset( $last[ $id ] ) ? Ui::date( (int) $last[ $id ] ) : __( 'Not yet', 'facilitated-routines' ),
				array( 'html' => $this->start( $id, $task ) ),
			);
		}
		Ui::card( 'faciro-routines', __( 'Routines', 'facilitated-routines' ), __( 'Routines run in WP-Cron, when someone opens the site. A routine that stopped in the middle goes on from where it was.', 'facilitated-routines' ) );
		Ui::table( __( 'Routines', 'facilitated-routines' ), array( __( 'Routine', 'facilitated-routines' ), __( 'How often', 'facilitated-routines' ), __( 'Last time in the queue', 'facilitated-routines' ), __( 'Actions', 'facilitated-routines' ) ), $rows, 'faciro-schedule' );
		Ui::card_end();
	}

	/**
	 * Frequency of a routine.
	 *
	 * @param string               $id   Routine.
	 * @param array<string, mixed> $task Routine.
	 * @return string Escaped.
	 */
	private function frequency( $id, array $task ) {
		$names = Labels::every();
		if ( $task['locked'] || ! Capabilities::allows( get_current_user_id(), Capabilities::MANAGE ) ) {
			return esc_html( isset( $names[ $task['every'] ] ) ? $names[ $task['every'] ] : $task['every'] );
		}
		$field = 'faciro-every-' . $id;
		ob_start();
		Ui::form(
			Actions::ACTION,
			array(
				'do'   => 'schedule',
				'back' => self::PAGE,
			)
		);
		echo '<span class="fr-buttons"><label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html( $task['label'] ) . '</label><select id="' . esc_attr( $field ) . '" name="every[' . esc_attr( $id ) . ']">';
		foreach ( $names as $value => $name ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $value, $task['every'], false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Save', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( $task['label'] ) . '</span></button></span></form>';
		return (string) ob_get_clean();
	}

	/**
	 * Button that runs a routine now.
	 *
	 * @param string               $id   Routine.
	 * @param array<string, mixed> $task Routine.
	 * @return string Escaped.
	 */
	private function start( $id, array $task ) {
		if ( ! Capabilities::allows( get_current_user_id(), Capabilities::RUN ) ) {
			return '';
		}
		ob_start();
		Ui::button(
			Actions::ACTION,
			array(
				'do'   => 'start',
				'task' => $id,
				'back' => self::PAGE,
			),
			__( 'Run now', 'facilitated-routines' ),
			$task['label']
		);
		return (string) ob_get_clean();
	}

	/**
	 * What is in the queue.
	 *
	 * @return void
	 */
	private function tasks() {
		$page  = Ui::page();
		$found = Store::search(
			array(
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);
		$rows  = array();
		foreach ( $found['items'] as $job ) {
			$rows[] = array(
				self::name( $job ),
				array( 'html' => Ui::tag( Labels::status( $job['status'] ), self::kind( $job['status'] ) ) ),
				array( 'html' => esc_html( number_format_i18n( $job['done'] ) . ' / ' . number_format_i18n( $job['total'] ) ) . ( $job['total'] ? Charts::meter( min( $job['done'], $job['total'] ), $job['total'] ) : '' ) ),
				number_format_i18n( $job['errors'] ),
				Ui::date( $job['updated_at'] ),
				array( 'html' => $this->actions( $job ) ),
			);
		}
		Ui::card( 'faciro-tasks', __( 'Queue', 'facilitated-routines' ) );
		Ui::table( __( 'Queue', 'facilitated-routines' ), array( __( 'Task', 'facilitated-routines' ), __( 'Status', 'facilitated-routines' ), __( 'Progress', 'facilitated-routines' ), __( 'Errors', 'facilitated-routines' ), __( 'Updated', 'facilitated-routines' ), __( 'Actions', 'facilitated-routines' ) ), $rows, 'faciro-queue' );
		Ui::pages( $found['total'], $page, self::PER_PAGE, admin_url( 'admin.php?page=' . self::PAGE ) );
		Ui::card_end();
	}

	/**
	 * Color of a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function kind( $status ) {
		if ( 'done' === $status ) {
			return 'ok';
		}
		if ( in_array( $status, array( 'failed', 'stopped' ), true ) ) {
			return 'bad';
		}
		return in_array( $status, Store::OPEN, true ) ? 'info' : 'plain';
	}

	/**
	 * Name of a task.
	 *
	 * @param array<string, mixed> $job Task.
	 * @return string
	 */
	private static function name( array $job ) {
		return Labels::task( $job['type'] ) . ( 'plan' === $job['type'] && isset( $job['args']['operation'] ) ? ': ' . Labels::operation( (string) $job['args']['operation'] ) : '' ) . ' #' . $job['id'];
	}

	/**
	 * Buttons of a task.
	 *
	 * @param array<string, mixed> $job Task.
	 * @return string Escaped.
	 */
	private function actions( array $job ) {
		$plan = 'plan' === $job['type'];
		if ( ! Capabilities::allows( get_current_user_id(), Capabilities::RUN ) || ( $plan && get_current_user_id() !== $job['user_id'] ) ) {
			return '';
		}
		$open = in_array( $job['status'], Store::OPEN, true );
		ob_start();
		if ( $plan && ( $open || in_array( $job['status'], array( 'ready', 'done', 'stopped' ), true ) ) ) {
			echo '<a class="button" href="' . esc_url( PlanForm::url( (string) $job['args']['operation'], $job['id'] ) ) . '">' . esc_html__( 'Open', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( self::name( $job ) ) . '</span></a> ';
		} elseif ( $open ) {
			foreach ( array(
				'run'    => __( 'Continue now', 'facilitated-routines' ),
				'cancel' => __( 'Cancel', 'facilitated-routines' ),
			) as $do => $text ) {
				Ui::button(
					Actions::ACTION,
					array(
						'do'   => $do,
						'id'   => $job['id'],
						'back' => self::PAGE,
					),
					$text,
					self::name( $job )
				);
			}
		}
		return (string) ob_get_clean();
	}
}
