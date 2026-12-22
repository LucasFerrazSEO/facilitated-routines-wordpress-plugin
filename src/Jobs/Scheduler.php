<?php
/**
 * Routines and how often they run.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Jobs;

use FacilitatedRoutines\Modules\Digest\Digest;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The daily event of the plugin puts in the queue what is due.
 */
class Scheduler {

	const LAST = 'faciro_schedule_last';

	/**
	 * Routines that can be scheduled.
	 *
	 * @return array<string, array{label: string, type: string, args: array<string, mixed>, every: string, locked: bool}>
	 */
	public static function tasks() {
		$own = array(
			'cleanup' => array(
				'label'  => __( 'Cleanup of the history, the quarantine and the queue', 'facilitated-routines' ),
				'type'   => 'cleanup',
				'args'   => array(),
				'every'  => 'daily',
				'locked' => true, // Without it the data would never expire.
			),
			'digest'  => array(
				'label'  => __( 'Summary by e-mail, for who turned it on', 'facilitated-routines' ),
				'type'   => Digest::JOB,
				'args'   => array(),
				'every'  => Digest::every(),
				'locked' => true, // Each person turns on and off the own.
			),
		);

		$chosen = Repository::get( 'schedule' );
		foreach ( array(
			'links_index' => array( __( 'Index of links', 'facilitated-routines' ), array( 'full' => 1 ) ),
			'links_check' => array( __( 'Check of links and images (makes requests to other sites)', 'facilitated-routines' ), array() ),
			'page_checks' => array( __( 'Check of the pages that changed (opens pages of this site)', 'facilitated-routines' ), array( 'scope' => 'changed' ) ),
		) as $id => $task ) {
			$own[ $id ] = array(
				'label'  => $task[0],
				'type'   => $id,
				'args'   => $task[1],
				'every'  => isset( $chosen[ $id ] ) ? $chosen[ $id ] : 'off',
				'locked' => false,
			);
		}

		/**
		 * More routines: id => label, type of a job and args. They start turned off.
		 *
		 * @since 2.7.0
		 *
		 * @param array<string, array<string, mixed>> $tasks Routines.
		 */
		$more   = apply_filters( 'faciro_scheduled_tasks', array() );
		$stored = Repository::get( 'schedule' );
		foreach ( is_array( $more ) ? $more : array() as $id => $task ) {
			if ( ! is_string( $id ) || isset( $own[ $id ] ) || ! is_array( $task ) || ! isset( $task['type'], $task['label'] ) || ! is_string( $task['type'] ) || ! is_string( $task['label'] ) ) {
				continue;
			}
			$own[ $id ] = array(
				'label'  => $task['label'],
				'type'   => $task['type'],
				'args'   => isset( $task['args'] ) && is_array( $task['args'] ) ? $task['args'] : array(),
				'every'  => isset( $stored[ $id ] ) ? $stored[ $id ] : 'off',
				'locked' => false,
			);
		}
		return $own;
	}

	/**
	 * Puts in the queue what is due.
	 *
	 * @return int[] Jobs.
	 */
	public static function due() {
		$last = get_option( self::LAST, array() );
		$last = is_array( $last ) ? $last : array();
		$jobs = array();
		$now  = time();
		foreach ( self::tasks() as $id => $task ) {
			$wait = 'weekly' === $task['every'] ? WEEK_IN_SECONDS : DAY_IN_SECONDS;
			// One hour of margin: the daily event does not run at the exact time.
			if ( 'off' === $task['every'] || ( isset( $last[ $id ] ) && $now - (int) $last[ $id ] < $wait - HOUR_IN_SECONDS ) ) {
				continue;
			}
			$job = Runner::enqueue( $task['type'], $task['args'], 0 );
			if ( ! is_wp_error( $job ) ) {
				$last[ $id ] = $now;
				$jobs[]      = $job;
			}
		}
		if ( $jobs ) {
			update_option( self::LAST, $last, false );
		}
		return $jobs;
	}
}
