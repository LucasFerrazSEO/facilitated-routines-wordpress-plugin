<?php
/**
 * Runs jobs.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Jobs;

use FacilitatedRoutines\Migration\Guard;
use FacilitatedRoutines\Modules\Checks\Run;
use FacilitatedRoutines\Modules\Digest\Digest;
use FacilitatedRoutines\Modules\Links\Index;
use FacilitatedRoutines\Modules\Links\Queue;
use FacilitatedRoutines\Modules\Media\Upload;
use FacilitatedRoutines\Modules\Updates\Check;
use FacilitatedRoutines\Security\Plan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each call does what fits in its time and memory and saves where it stopped. WP-Cron, the panel and
 * the command line use this same call.
 */
class Runner {

	const HOOK    = 'faciro_run_jobs';
	const SECONDS = 15;
	const MEMORY  = 100663296; // 96 MB above what WordPress already used, and never more than 70% of the limit.

	/**
	 * Memory at which the job in course stops.
	 *
	 * @var int
	 */
	private static $ceiling = PHP_INT_MAX;

	/**
	 * Whether there is no more memory for the job in course. Before saying so, lets go the copies that
	 * WordPress keeps, in this request, of everything it read. What a persistent cache stores stays there.
	 *
	 * @return bool
	 */
	public static function is_full() {
		if ( memory_get_usage() < self::$ceiling ) {
			return false;
		}
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		return memory_get_usage() >= self::$ceiling;
	}

	/**
	 * Puts a job in the queue. The same open job is not created twice.
	 *
	 * @param string               $type    Type.
	 * @param array<string, mixed> $args    Arguments.
	 * @param int                  $user_id User.
	 * @return int|\WP_Error
	 */
	public static function enqueue( $type, array $args, $user_id ) {
		if ( ! self::handler( $type ) ) {
			return new \WP_Error( 'faciro_unknown_job', __( 'Unknown task.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		$id = Store::open_id( $type, $args );
		if ( ! $id ) {
			$id = Store::add( $type, $args, $user_id );
		}
		if ( ! is_wp_error( $id ) ) {
			self::wake();
		}
		return $id;
	}

	/**
	 * Schedules the next call of WP-Cron.
	 *
	 * @param int $seconds Wait.
	 * @return void
	 */
	public static function wake( $seconds = 60 ) {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $seconds, self::HOOK );
		}
	}

	/**
	 * Hook of WP-Cron.
	 *
	 * @return void
	 */
	public static function cron() {
		$deadline = microtime( true ) + self::SECONDS;
		foreach ( Store::waiting() as $id ) {
			$left = (int) floor( $deadline - microtime( true ) );
			if ( $left < 2 ) {
				break;
			}
			self::run( $id, $left );
		}
		if ( Store::waiting( 1 ) ) {
			self::wake();
		}
	}

	/**
	 * Runs one job until it ends or the time is over.
	 *
	 * @param int $id      Job.
	 * @param int $seconds Time.
	 * @return array<string, mixed>|\WP_Error The job.
	 */
	public static function run( $id, $seconds = self::SECONDS ) {
		$job = Store::find( $id );
		if ( ! $job ) {
			return new \WP_Error( 'faciro_not_found', __( 'This task does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $job['status'], Store::OPEN, true ) ) {
			return $job;
		}
		if ( Guard::is_on() ) {
			return new \WP_Error( 'faciro_read_only', __( 'Facilitated Routines is in read-only mode until the migration ends. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 503 ) );
		}
		$token = Store::lock( $id );
		if ( '' === $token ) {
			return new \WP_Error( 'faciro_locked', __( 'This task is already running.', 'facilitated-routines' ), array( 'status' => 423 ) );
		}
		// The lock of a request that died is still in the row: the third time, the job is not tried again.
		$crashes = '' !== $job['lock_token'] ? ( isset( $job['state']['crashes'] ) ? (int) $job['state']['crashes'] : 0 ) + 1 : 0;
		if ( $crashes ) {
			$job['state']['crashes'] = $crashes;
			Store::save( $id, $token, $crashes > 2 ? self::failure( $job, new \WP_Error( 'faciro_job_crash', __( 'The task was interrupted three times.', 'facilitated-routines' ) ) ) : array( 'state' => $job['state'] ) );
		}
		$job      = Store::find( $id );
		$handler  = $job ? self::handler( $job['type'] ) : null;
		$deadline = microtime( true ) + max( 1, min( self::SECONDS, $seconds ) );
		$ceiling  = memory_get_usage() + self::MEMORY;
		$before   = self::$ceiling;
		$limit    = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$ceiling  = $limit > 0 ? min( $ceiling, (int) ( $limit * 0.7 ) ) : $ceiling;

		self::$ceiling = $ceiling;

		$user = get_current_user_id();
		try {
			while ( $job && 'running' === $job['status'] ) {
				if ( ! $handler ) {
					Store::save( $id, $token, array( 'status' => 'failed' ) );
					break;
				}
				$result = call_user_func( $handler, $job, $deadline );
				$values = is_wp_error( $result ) ? self::failure( $job, $result ) : self::values( $job, $result );
				if ( ! Store::save( $id, $token, $values ) ) {
					break;
				}
				$job = Store::find( $id );
				if ( microtime( true ) >= $deadline || self::is_full() ) {
					break;
				}
			}
		} catch ( \Throwable $error ) {
			// The message of an error may hold paths: it does not go to the screen.
			$job = Store::find( $id );
			Store::save( $id, $token, self::failure( $job ? $job : array(), new \WP_Error( 'faciro_job_error', __( 'The task was interrupted by an error.', 'facilitated-routines' ) ) ) );
		} finally {
			self::$ceiling = $before;
		}
		Store::unlock( $id, $token );
		if ( get_current_user_id() !== $user ) {
			wp_set_current_user( $user );
		}
		$job = Store::find( $id );
		if ( $job && in_array( $job['status'], Store::OPEN, true ) ) {
			self::wake();
		}
		return $job ? $job : new \WP_Error( 'faciro_not_found', __( 'This task does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
	}

	/**
	 * Cancels an open job. The step being done ends; the next does not start.
	 *
	 * @param int $id Job.
	 * @return bool
	 */
	public static function cancel( $id ) {
		return Store::move( $id, array( 'pending', 'running', 'ready' ), 'cancelled' );
	}

	/**
	 * Who does a type of job.
	 *
	 * @param string $type Type.
	 * @return callable|null
	 */
	public static function handler( $type ) {
		$own = array(
			'plan'        => array( Plan::class, 'step' ),
			'cleanup'     => array( Cleanup::class, 'step' ),
			'links_index' => array( Index::class, 'step' ),
			'links_check' => array( Queue::class, 'step' ),
			Upload::JOB   => array( Upload::class, 'step' ),
			Check::JOB    => array( Check::class, 'step' ),
			Digest::JOB   => array( Digest::class, 'step' ),
			Run::JOB      => array( Run::class, 'step' ),
		);

		/**
		 * More types of job: type and callable. The callable receives the job and the deadline
		 * (microtime) and returns state, total, done, errors and, at the end, status "done".
		 *
		 * @since 2.7.0
		 *
		 * @param array<string, callable> $handlers Types.
		 */
		$more = apply_filters( 'faciro_job_handlers', array() );
		$all  = $own + ( is_array( $more ) ? $more : array() );
		return isset( $all[ $type ] ) && is_callable( $all[ $type ] ) ? $all[ $type ] : null;
	}

	/**
	 * What to save after a step.
	 *
	 * @param array<string, mixed> $job    Job.
	 * @param mixed                $result Answer of the handler.
	 * @return array<string, mixed>
	 */
	private static function values( array $job, $result ) {
		$values = array();
		foreach ( array( 'state', 'payload', 'status', 'total', 'done', 'errors' ) as $column ) {
			if ( is_array( $result ) && isset( $result[ $column ] ) ) {
				$values[ $column ] = $result[ $column ];
			}
		}
		// A step that changes nothing would run forever.
		if ( ! isset( $values['status'] ) && ( ! isset( $values['state'] ) || $values['state'] === $job['state'] ) ) {
			return self::failure( $job, new \WP_Error( 'faciro_job_stuck', __( 'The task stopped advancing.', 'facilitated-routines' ) ) );
		}
		return $values;
	}

	/**
	 * What to save when a step fails.
	 *
	 * @param array<string, mixed> $job   Job.
	 * @param \WP_Error            $error Error.
	 * @return array<string, mixed>
	 */
	private static function failure( array $job, $error ) {
		$state          = isset( $job['state'] ) ? $job['state'] : array();
		$state['error'] = $error->get_error_message();
		return array(
			'state'  => $state,
			'status' => 'failed',
		);
	}
}
