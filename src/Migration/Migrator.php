<?php
/**
 * Runs the migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One request at a time, a little in each one: in the panel, in the daily event and by WP-CLI. A step
 * that fails leaves the plugin in read-only mode until it passes.
 */
class Migrator {

	/**
	 * Starts over after a change of version; activating the same version again changes nothing. What
	 * the previous version wrote in the meantime is added to what was already migrated.
	 *
	 * @param string $from      Version that was installed; empty on a new site or up to 2.6.47.
	 * @param bool   $is_legacy Whether the site comes from a version up to 2.6.47.
	 * @return void
	 */
	public static function begin( $from, $is_legacy ) {
		$state = State::get();
		if ( FACIRO_VERSION === $from && $state['began'] ) {
			return;
		}
		State::put(
			array(
				'status'   => 'pending',
				'from'     => $is_legacy ? '2.6.47' : (string) $from,
				'began'    => time(),
				'last_id'  => OldData::last_id(),
				'tried'    => 0,
				'notified' => version_compare( (string) $from, '2.7.0', '<' ) ? 0 : $state['notified'],
				'steps'    => array(),
				// Between versions from 2.7.0 on, what is on was turned on by the owner.
				'choices'  => version_compare( (string) $from, '2.7.0', '<' ) ? Choices::find( $is_legacy, $state['choices'] ) : $state['choices'],
			)
		);
		self::later( MINUTE_IN_SECONDS );
	}

	/**
	 * Asks WP-Cron for another turn: a site updated in the background may have nobody in the panel.
	 *
	 * @param int $seconds Wait.
	 * @return void
	 */
	private static function later( $seconds ) {
		if ( 'pending' === State::get()['status'] ) {
			wp_schedule_single_event( time() + $seconds, 'faciro_daily_cleanup' );
		}
	}

	/**
	 * Starts over when a version up to 2.6.47 was in use since the migration: the notice and its time too.
	 *
	 * @return void
	 */
	public static function check_return() {
		if ( State::get()['began'] && OldData::returned() ) {
			State::put(
				array(
					'status'   => 'pending',
					'from'     => '2.6.47',
					'began'    => time(),
					'last_id'  => OldData::last_id(),
					'notified' => 0,
					'steps'    => array(),
				)
			);
		}
	}

	/**
	 * Hook of admin_init.
	 *
	 * @return void
	 */
	public static function panel() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = State::get();
		if ( 'pending' === $state['status'] || ( 'failed' === $state['status'] && $state['tried'] < time() - HOUR_IN_SECONDS ) ) {
			if ( 'failed' === self::run( 3 ) ) {
				Guard::request(); // The form of this same request does not pass.
			}
		}
	}

	/**
	 * Part of the daily event, before the old logs lose rows.
	 *
	 * @return void
	 */
	public static function daily() {
		try {
			self::check_return();
			$state = State::get();
			if ( 'done' !== $state['status'] || array_filter( wp_list_pluck( $state['steps'], 'error' ) ) ) {
				self::again( 20 );
			}
			if ( 'done' === State::get()['status'] ) {
				Steps::both_logs(); // What waited for its day to end, before the old logs lose rows.
				OldData::expire();
			} else {
				self::later( 15 * MINUTE_IN_SECONDS );
			}
		} catch ( \Throwable $error ) {
			/* translators: %s: error. */
			faciro_register_error( sprintf( __( 'Migration: %s', 'facilitated-routines' ), $error->getMessage() ) ); // The rest of the daily event goes on; tomorrow this is tried again.
		}
	}

	/**
	 * Runs for some seconds.
	 *
	 * @param int $seconds Time.
	 * @return string Status: done, pending, failed, or busy when another request is running it.
	 */
	public static function run( $seconds ) {
		$state = State::get();
		if ( 'done' === $state['status'] ) {
			return 'done';
		}
		$token = State::lock();
		if ( '' === $token ) {
			return 'busy';
		}
		try {
			return self::steps( microtime( true ) + $seconds, $token );
		} finally {
			State::unlock( $token );
		}
	}

	/**
	 * Steps until the time is over.
	 *
	 * @param float  $deadline Deadline.
	 * @param string $token    Token of the lock.
	 * @return string
	 */
	private static function steps( $deadline, $token ) {
		State::fresh(); // Another request may have written since this one read.
		$began  = State::get()['began'];
		$steps  = State::get()['steps'];
		$status = 'done';
		foreach ( Steps::ALL as $id => $stops ) {
			if ( isset( $steps[ $id ] ) && 'done' === $steps[ $id ]['status'] ) {
				continue;
			}
			$total = isset( $steps[ $id ] ) ? $steps[ $id ]['done'] : 0;
			do {
				$result = self::call( $id );
				$failed = is_wp_error( $result );
				$total += is_wp_error( $result ) ? 0 : $result['done'];
				$more   = ! is_wp_error( $result ) && $result['more'];
			} while ( $more && microtime( true ) < $deadline && State::holds_lock( $token ) );
			$steps[ $id ] = array(
				'status' => $failed ? 'failed' : ( $more ? 'pending' : 'done' ),
				'done'   => $total,
				'error'  => is_wp_error( $result ) ? $result->get_error_message() : '',
			);
			if ( $failed && $stops ) {
				$status = 'failed';
				break;
			}
			if ( $more || microtime( true ) >= $deadline ) {
				$status = self::missing( $steps ) ? 'pending' : $status;
				break;
			}
		}
		State::fresh();
		if ( State::get()['began'] !== $began ) {
			return 'pending'; // Another version began in the meantime: what was done here is not of it.
		}
		State::put(
			array(
				'status' => $status,
				'tried'  => time(),
				'steps'  => $steps,
			)
		);
		if ( 'failed' === $status ) {
			Guard::register(); // It was not on when this request began.
		}
		return $status;
	}

	/**
	 * One call of a step. What is thrown in it is a failure of the step, not of the panel.
	 *
	 * @param string $id Step.
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	private static function call( $id ) {
		global $wpdb;
		try {
			return call_user_func( array( Steps::class, $id ) );
		} catch ( \Throwable $error ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A transaction may have been left open.
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'faciro_migration', get_class( $error ) . ': ' . $error->getMessage() );
		}
	}

	/**
	 * Whether a step did not run to the end.
	 *
	 * @param array<string, array{status: string, done: int, error: string}> $steps Steps.
	 * @return bool
	 */
	private static function missing( array $steps ) {
		foreach ( array_keys( Steps::ALL ) as $id ) {
			if ( ! isset( $steps[ $id ] ) || 'pending' === $steps[ $id ]['status'] ) {
				return true;
			}
		}
		return false;
	}


	/**
	 * Runs it once more after a failure, or over again when asked.
	 *
	 * @param int $seconds Time.
	 * @return string
	 */
	public static function again( $seconds ) {
		self::check_return();
		$state = State::get();
		if ( 'done' === $state['status'] ) {
			State::put(
				array(
					'status' => 'pending',
					'steps'  => array(),
				)
			);
		}
		return self::run( $seconds );
	}

	/**
	 * What to show.
	 *
	 * @return array<string, mixed>
	 */
	public static function report() {
		$state = State::get();
		$steps = array();
		foreach ( array_keys( Steps::ALL ) as $id ) {
			$step = isset( $state['steps'][ $id ] ) ? $state['steps'][ $id ] : array(
				'status' => 'pending',
				'done'   => 0,
				'error'  => '',
			);
			if ( ! current_user_can( 'manage_options' ) ) {
				$step['error'] = ''; // It may have messages of the database.
			}
			$steps[] = array( 'id' => $id ) + $step;
		}
		return array(
			'status'    => $state['status'],
			'from'      => $state['from'],
			'source'    => $state['source'],
			'read_only' => 'failed' === $state['status'],
			'steps'     => $steps,
			'choices'   => Choices::pending(),
			'old_data'  => OldData::summary(),
			'missing'   => Tables::missing(),
		);
	}
}
