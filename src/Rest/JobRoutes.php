<?php
/**
 * Routes of the queue.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Scheduler;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List, start a routine, advance and cancel. Plans have their own routes.
 */
class JobRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		$job = array(
			'id'     => Api::field( 'integer', __( 'Task.', 'facilitated-routines' ) ),
			'type'   => Api::field( 'string', __( 'Type.', 'facilitated-routines' ) ),
			'status' => Api::field( 'string', __( 'Status.', 'facilitated-routines' ) ),
			'total'  => Api::field( 'integer', __( 'Items.', 'facilitated-routines' ) ),
			'done'   => Api::field( 'integer', __( 'Items done.', 'facilitated-routines' ) ),
			'errors' => Api::field( 'integer', __( 'Errors.', 'facilitated-routines' ) ),
		);
		$id  = array( 'id' => Api::integer( 1, PHP_INT_MAX ) );
		Api::route(
			'/jobs',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'search' ),
					'args'       => Api::paging(),
				),
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'start' ),
					'args'       => array( 'task' => Api::text( '^[a-z][a-z0-9_]{0,39}$' ) ),
				),
			),
			array(
				'total' => Api::field( 'integer', __( 'Total.', 'facilitated-routines' ) ),
				'items' => Api::field( 'array', __( 'Tasks.', 'facilitated-routines' ) ),
			) + $job
		);
		Api::route(
			'/jobs/(?P<id>\d+)',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'read' ),
					'args'       => $id,
				),
				array(
					'method'     => 'DELETE',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'cancel' ),
					'args'       => $id,
				),
			),
			$job
		);
		Api::route(
			'/jobs/(?P<id>\d+)/run',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'run' ),
					'args'       => $id,
				),
			),
			$job
		);
	}

	/**
	 * Tasks.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function search( $request ) {
		$found          = Store::search(
			array(
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
			)
		);
		$found['items'] = array_map( array( __CLASS__, 'shape' ), $found['items'] );
		return Api::answer( $found );
	}

	/**
	 * Starts a routine now.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function start( $request ) {
		$tasks = Scheduler::tasks();
		$task  = (string) $request['task'];
		if ( ! isset( $tasks[ $task ] ) ) {
			return Api::answer( new \WP_Error( 'faciro_unknown_task', __( 'This routine does not exist.', 'facilitated-routines' ), array( 'status' => 400 ) ) );
		}
		$id = Runner::enqueue( $tasks[ $task ]['type'], $tasks[ $task ]['args'], get_current_user_id() );
		return is_wp_error( $id ) ? Api::answer( $id ) : Api::answer( self::shape( (array) Store::find( $id ) ), 201 );
	}

	/**
	 * One task.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read( $request ) {
		$job = self::find( (int) $request['id'], false );
		return Api::answer( is_wp_error( $job ) ? $job : self::shape( $job ) );
	}

	/**
	 * Advances a task.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function run( $request ) {
		$job = self::find( (int) $request['id'], true );
		$job = is_wp_error( $job ) ? $job : Runner::run( (int) $request['id'] );
		return Api::answer( is_wp_error( $job ) ? $job : self::shape( $job ) );
	}

	/**
	 * Cancels a task.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function cancel( $request ) {
		$job = self::find( (int) $request['id'], true );
		if ( is_wp_error( $job ) ) {
			return Api::answer( $job );
		}
		Runner::cancel( (int) $request['id'] );
		return self::read( $request );
	}

	/**
	 * A task. Plans are changed only by their author, in their routes.
	 *
	 * @param int  $id     Task.
	 * @param bool $change Whether it is to change it.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function find( $id, $change ) {
		$job = Store::find( $id );
		if ( ! $job ) {
			return new \WP_Error( 'faciro_not_found', __( 'This task does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		if ( $change && 'plan' === $job['type'] && get_current_user_id() !== $job['user_id'] ) {
			return new \WP_Error( 'faciro_other_user', __( 'This plan belongs to another user.', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		return $job;
	}

	/**
	 * A task as it is shown, without arguments nor state.
	 *
	 * @param array<string, mixed> $job Task.
	 * @return array<string, mixed>
	 */
	private static function shape( array $job ) {
		return array(
			'id'      => $job['id'],
			'type'    => $job['type'],
			'status'  => $job['status'],
			'total'   => $job['total'],
			'done'    => $job['done'],
			'errors'  => $job['errors'],
			'message' => isset( $job['state']['error'] ) ? (string) $job['state']['error'] : '',
			'updated' => mysql_to_rfc3339( $job['updated_at'] ) . 'Z',
		);
	}
}
