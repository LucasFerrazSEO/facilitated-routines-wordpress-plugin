<?php
/**
 * Abilities for assistants and MCP.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Abilities;

use FacilitatedRoutines\Health\Conflicts;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Bots\Recorder;
use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Modules\Updates\Check;
use FacilitatedRoutines\Operations\DatabaseOperation;
use FacilitatedRoutines\Rest\HistoryRoutes;
use FacilitatedRoutines\Rest\JobRoutes;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only reading: none changes the site, and each one asks for a capability of the plugin.
 */
class ReadAbilities {

	const CATEGORY = 'facilitated-routines';

	/**
	 * Hook of wp_abilities_api_categories_init.
	 *
	 * @return void
	 */
	public static function category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Facilitated Routines', 'facilitated-routines' ),
				'description' => __( 'Reports of Facilitated Routines. Only reading.', 'facilitated-routines' ),
			)
		);
	}

	/**
	 * Hook of wp_abilities_api_init.
	 *
	 * @return void
	 */
	public static function register() {
		$none = array(
			'type'                 => array( 'object', 'null' ),
			'additionalProperties' => false,
			'default'              => null,
		);
		$list = array(
			'type'                 => 'object',
			'properties'           => array(
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100000,
				),
				'per_page' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
				),
			),
			'additionalProperties' => false,
			'default'              => array(),
		);
		self::ability( 'list-history', __( 'List the history', 'facilitated-routines' ), __( 'Changes made by the plugin, newest first, with what may be undone.', 'facilitated-routines' ), 'history', $list );
		self::ability( 'list-tasks', __( 'List the tasks', 'facilitated-routines' ), __( 'Tasks of the queue, newest first.', 'facilitated-routines' ), 'tasks', $list );
		self::ability( 'get-status', __( 'Read the state of the plugin', 'facilitated-routines' ), __( 'Version, number of entries in the history, files in quarantine, open tasks and notices about other plugins.', 'facilitated-routines' ), 'status', $none );
		self::ability( 'get-settings', __( 'Read the settings', 'facilitated-routines' ), __( 'Settings of the plugin.', 'facilitated-routines' ), 'settings', $none );
		self::ability( 'get-ai-visits', __( 'Read the AI report', 'facilitated-routines' ), __( 'Pages opened by AI agents and visits from AI sites, by agent or site, in the last 30 days.', 'facilitated-routines' ), 'visits', $none );
		self::ability( 'get-not-found', __( 'Read the 404 report', 'facilitated-routines' ), __( 'Addresses not found, the most asked for first, without their query strings.', 'facilitated-routines' ), 'missing', $none, Capabilities::MANAGE );
		self::ability( 'get-update-check', __( 'Read the comparison before and after an update', 'facilitated-routines' ), __( 'Differences of status, type of content, redirect, title, noindex and canonical in the pages of the sample.', 'facilitated-routines' ), 'updates', $none );
		self::ability( 'get-database-totals', __( 'Read the totals of the database', 'facilitated-routines' ), __( 'Number of revisions, items in the trash and expired transients.', 'facilitated-routines' ), 'database', $none, 'manage_options' );
	}

	/**
	 * State.
	 *
	 * @return array<string, mixed>
	 */
	public static function status() {
		return array(
			'version'    => FACIRO_VERSION,
			'history'    => Journal::entries( array( 'per_page' => 1 ) )['total'],
			'quarantine' => Quarantine::held( 1, 1 )['total'],
			'open_tasks' => Store::search(
				array(
					'status'   => Store::OPEN,
					'per_page' => 1,
				)
			)['total'],
			'notices'    => array_column( Conflicts::advice(), 'message' ),
		);
	}

	/**
	 * Settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings() {
		return array( 'settings' => Repository::all() );
	}

	/**
	 * History, with the same limits of the REST API.
	 *
	 * @param mixed $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function history( $input ) {
		return self::answer( HistoryRoutes::entries( self::request( $input ) ) );
	}

	/**
	 * Tasks, with the same limits of the REST API.
	 *
	 * @param mixed $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function tasks( $input ) {
		return self::answer( JobRoutes::search( self::request( $input ) ) );
	}

	/**
	 * Visits related to AI.
	 *
	 * @return array<string, mixed>
	 */
	public static function visits() {
		$items = array();
		foreach ( (array) Hits::totals() as $row ) {
			$bot = 0 === strpos( $row['kind'], Hits::BOT );
			if ( $row['month'] && ( $bot || Hits::HUMAN === $row['kind'] ) ) {
				$items[] = array(
					'total' => $row['month'],
					'type'  => $bot ? 'bot' : 'human',
					'name'  => $row['name'],
					'check' => $bot ? substr( $row['kind'], strlen( Hits::BOT ) ) : '',
				);
			}
		}
		rsort( $items ); // The total is the first field.
		return array(
			'on'    => (bool) (int) get_option( Recorder::OPTION, 0 ),
			'days'  => 30,
			'items' => array_slice( $items, 0, 100 ),
		);
	}

	/**
	 * Addresses not found. An empty address is the sum of the ones that are not kept one by one.
	 *
	 * @return array<string, mixed>
	 */
	public static function missing() {
		$items = array();
		foreach ( Hits::paths( Hits::NOT_FOUND, '', 90, 1, 100 )['items'] as $row ) {
			$items[] = array(
				'address' => (string) $row['path'],
				'total'   => $row['hits'],
				'last'    => (string) $row['last'],
			);
		}
		return array(
			'on'    => (bool) (int) get_option( 'faciro_404_monitor_enabled', 0 ),
			'days'  => 90,
			'items' => $items,
		);
	}

	/**
	 * Comparison before and after an update.
	 *
	 * @return array<string, mixed>
	 */
	public static function updates() {
		return Check::result( current_user_can( 'manage_options' ) );
	}

	/**
	 * Totals of the database.
	 *
	 * @return array<string, int>
	 */
	public static function database() {
		return DatabaseOperation::totals();
	}

	/**
	 * Registers one.
	 *
	 * @param string               $name   Name.
	 * @param string               $label  Label.
	 * @param string               $about  Description.
	 * @param string               $method Method.
	 * @param array<string, mixed> $input  Schema of the input.
	 * @param string               $also   Capability asked besides the one of the plugin.
	 * @return bool
	 */
	private static function ability( $name, $label, $about, $method, array $input, $also = '' ) {
		return null !== wp_register_ability(
			self::CATEGORY . '/' . $name,
			array(
				'label'               => $label,
				'description'         => $about,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( __CLASS__, $method ),
				'permission_callback' => static function () use ( $also ) {
					return Capabilities::allows( get_current_user_id(), Capabilities::VIEW, '' === $also ? array() : array( $also ) );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Request for the list of a route.
	 *
	 * @param mixed $input Input.
	 * @return \WP_REST_Request
	 */
	private static function request( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$request = new \WP_REST_Request( 'GET' );
		$request->set_param( 'page', isset( $input['page'] ) ? (int) $input['page'] : 1 );
		$request->set_param( 'per_page', isset( $input['per_page'] ) ? (int) $input['per_page'] : 20 );
		return $request;
	}

	/**
	 * Data of an answer.
	 *
	 * @param \WP_REST_Response|\WP_Error $answer Answer.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function answer( $answer ) {
		return is_wp_error( $answer ) ? $answer : (array) $answer->get_data();
	}
}
