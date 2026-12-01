<?php
/**
 * Routes of the settings.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Health\Conflicts;
use FacilitatedRoutines\Jobs\Scheduler;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Plan;
use FacilitatedRoutines\Settings\Importer;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reading, change, export, import, schedule and conflicts. A change of settings is always a plan.
 */
class SettingsRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		$settings = array( 'settings' => Api::field( 'object', __( 'Settings by name.', 'facilitated-routines' ) ) );
		Api::route(
			'/settings',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'read' ),
				),
				array(
					'method'     => 'POST',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'change' ),
					'args'       => array( 'values' => Api::dictionary() ),
				),
			),
			$settings + array( 'plan' => Api::field( 'integer', __( 'Plan with the changes. Nothing changes until it is confirmed.', 'facilitated-routines' ) ) )
		);
		Api::route(
			'/settings/export',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'export' ),
				),
			),
			$settings + array(
				'plugin'  => Api::field( 'string', __( 'Name of the plugin.', 'facilitated-routines' ) ),
				'version' => Api::field( 'string', __( 'Version of the plugin.', 'facilitated-routines' ) ),
				'schema'  => Api::field( 'integer', __( 'Version of the format.', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/settings/import',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'import' ),
					'args'       => array( 'file' => Api::dictionary() ),
				),
			),
			array( 'plan' => Api::field( 'integer', __( 'Plan with the changes. Nothing changes until it is confirmed.', 'facilitated-routines' ) ) )
		);
		Api::route(
			'/schedule',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'schedule' ),
				),
				array(
					'method'     => 'POST',
					'capability' => Capabilities::MANAGE,
					'callback'   => array( __CLASS__, 'set_schedule' ),
					'args'       => array(
						'task'  => Api::text( '^[a-z][a-z0-9_]{0,39}$' ),
						'every' => array(
							'type'              => 'string',
							'enum'              => array( 'off', 'daily', 'weekly' ),
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
					),
				),
			),
			array( 'tasks' => Api::field( 'array', __( 'Routines and how often they run.', 'facilitated-routines' ) ) )
		);
		Api::route(
			'/conflicts',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'conflicts' ),
				),
			),
			array(
				'found'  => Api::field( 'object', __( 'Plugins and services found.', 'facilitated-routines' ) ),
				'advice' => Api::field( 'array', __( 'What to do about them.', 'facilitated-routines' ) ),
			)
		);
	}

	/**
	 * Reads.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read() {
		return Api::answer( array( 'settings' => Importer::export()['settings'] ) );
	}

	/**
	 * Makes a plan with the changes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function change( $request ) {
		return self::plan( (array) $request['values'] );
	}

	/**
	 * Exports.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function export() {
		return Api::answer( Importer::export() );
	}

	/**
	 * Makes a plan with the settings of a file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import( $request ) {
		if ( strlen( $request->get_body() ) > 2 * Importer::MAX_BYTES ) {
			return Api::answer( new \WP_Error( 'faciro_import', __( 'The file is empty or too large.', 'facilitated-routines' ), array( 'status' => 413 ) ) );
		}
		$values = Importer::accept( (array) $request['file'] );
		return is_wp_error( $values ) ? Api::answer( $values ) : self::plan( $values );
	}

	/**
	 * Routines.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function schedule() {
		$list = array();
		foreach ( Scheduler::tasks() as $id => $task ) {
			$list[] = array(
				'id'     => $id,
				'label'  => $task['label'],
				'every'  => $task['every'],
				'locked' => $task['locked'],
			);
		}
		return Api::answer( array( 'tasks' => $list ) );
	}

	/**
	 * Changes how often a routine runs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function set_schedule( $request ) {
		$tasks = Scheduler::tasks();
		$task  = (string) $request['task'];
		if ( ! isset( $tasks[ $task ] ) || $tasks[ $task ]['locked'] ) {
			return Api::answer( new \WP_Error( 'faciro_unknown_task', __( 'This routine does not exist or its frequency cannot be changed.', 'facilitated-routines' ), array( 'status' => 400 ) ) );
		}
		$done = self::save_schedule( $task, (string) $request['every'] );
		return is_wp_error( $done ) ? Api::answer( $done ) : self::schedule();
	}

	/**
	 * Saves how often a routine runs, with an entry in the history.
	 *
	 * @param string $task  Routine.
	 * @param string $every Frequency.
	 * @return true|\WP_Error
	 */
	public static function save_schedule( $task, $every ) {
		$before         = Repository::get( 'schedule' );
		$after          = $before;
		$after[ $task ] = $every;
		$after          = Schema::clean( 'schedule', $after );
		$done           = is_wp_error( $after ) ? $after : Repository::set( 'schedule', $after );
		if ( is_wp_error( $done ) || $before === $after ) {
			return $done;
		}
		Journal::record(
			array(
				'operation'   => 'settings',
				'object_type' => 'setting',
				'object_key'  => 'schedule',
				'label'       => 'schedule',
				'before'      => (string) wp_json_encode( $before ),
				'after'       => (string) wp_json_encode( $after ),
			)
		);
		return true;
	}

	/**
	 * Conflicts.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function conflicts() {
		return Api::answer(
			array(
				'found'  => Conflicts::found(),
				'advice' => Conflicts::advice(),
			)
		);
	}

	/**
	 * Makes a plan and answers with its id.
	 *
	 * @param array<string, mixed> $values Settings.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function plan( array $values ) {
		$id = Plan::create( 'settings', array( 'values' => $values ), get_current_user_id() );
		return is_wp_error( $id ) ? Api::answer( $id ) : Api::answer( array( 'plan' => $id ), 201 );
	}
}
