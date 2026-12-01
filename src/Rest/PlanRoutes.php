<?php
/**
 * Routes of the plans.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Operations\Operation;
use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Plan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Make, see, confirm, run and cancel. Each plan is only of its author.
 */
class PlanRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		$plan = array(
			'id'        => Api::field( 'integer', __( 'Plan.', 'facilitated-routines' ) ),
			'operation' => Api::field( 'string', __( 'Operation.', 'facilitated-routines' ) ),
			'status'    => Api::field( 'string', __( 'Status.', 'facilitated-routines' ) ),
			'hash'      => Api::field( 'string', __( 'Checksum, asked in the confirmation.', 'facilitated-routines' ) ),
			'expires'   => Api::field( 'string', __( 'End of the time to confirm, in UTC.', 'facilitated-routines' ) ),
			'truncated' => Api::field( 'boolean', __( 'Whether there were more items than a plan holds.', 'facilitated-routines' ) ),
			'left_out'  => Api::field( 'integer', __( 'Items left out because the history has no room for them.', 'facilitated-routines' ) ),
			'counts'    => Api::field( 'object', __( 'Items: total, selected, done, applied, skipped and errors.', 'facilitated-routines' ) ),
			'batch'     => Api::field( 'string', __( 'Batch in the history.', 'facilitated-routines' ) ),
			'message'   => Api::field( 'string', __( 'Error, if any.', 'facilitated-routines' ) ),
			'items'     => Api::field( 'array', __( 'Items of the page asked for.', 'facilitated-routines' ) ),
		);
		$id   = array( 'id' => Api::integer( 1, PHP_INT_MAX ) );
		Api::route(
			'/plans',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'create' ),
					'args'       => array(
						'operation' => Api::text( '^[a-z][a-z0-9_]{0,39}$' ),
						'args'      => Api::dictionary( false ),
					),
				),
			),
			$plan
		);
		Api::route(
			'/plans/(?P<id>\d+)',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'read' ),
					'args'       => $id + Api::paging(),
				),
				array(
					'method'     => 'DELETE',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'cancel' ),
					'args'       => $id,
				),
			),
			$plan
		);
		Api::route(
			'/plans/(?P<id>\d+)/confirm',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'confirm' ),
					'args'       => $id + array(
						'count'    => Api::integer( 1, Plan::MAX_ITEMS ),
						'hash'     => Api::text( '^[a-f0-9]{64}$' ),
						'selected' => array(
							'type'              => 'array',
							'maxItems'          => Plan::MAX_ITEMS,
							'items'             => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
					),
				),
			),
			$plan
		);
		Api::route(
			'/plans/(?P<id>\d+)/run',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'run' ),
					'args'       => $id,
				),
			),
			$plan
		);
	}

	/**
	 * Makes a plan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create( $request ) {
		$id = Plan::create( (string) $request['operation'], (array) $request['args'], get_current_user_id() );
		return is_wp_error( $id ) ? Api::answer( $id ) : self::show( $id, 1, 20, 201 );
	}

	/**
	 * Shows.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function read( $request ) {
		return self::show( (int) $request['id'], (int) $request['page'], (int) $request['per_page'] );
	}

	/**
	 * Confirms.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function confirm( $request ) {
		$selected = $request['selected'];
		$done     = Plan::confirm( (int) $request['id'], get_current_user_id(), (int) $request['count'], (string) $request['hash'], is_array( $selected ) ? $selected : null );
		return is_wp_error( $done ) ? Api::answer( $done ) : self::show( (int) $request['id'], 1, 20 );
	}

	/**
	 * Advances: looks for items, or does what was confirmed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function run( $request ) {
		$job = Plan::find( (int) $request['id'], get_current_user_id() );
		if ( ! is_wp_error( $job ) ) {
			$job = Runner::run( (int) $request['id'] );
		}
		return is_wp_error( $job ) ? Api::answer( $job ) : self::show( (int) $request['id'], 1, 20 );
	}

	/**
	 * Cancels.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function cancel( $request ) {
		$job = Plan::find( (int) $request['id'], get_current_user_id() );
		if ( is_wp_error( $job ) ) {
			return Api::answer( $job );
		}
		Runner::cancel( (int) $request['id'] );
		return self::show( (int) $request['id'], 1, 20 );
	}

	/**
	 * The plan and one page of its items.
	 *
	 * @param int $id       Plan.
	 * @param int $page     Page.
	 * @param int $per_page Items.
	 * @param int $status   Status of the answer.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function show( $id, $page, $per_page, $status = 200 ) {
		$job = Plan::find( $id, get_current_user_id() );
		if ( is_wp_error( $job ) ) {
			return Api::answer( $job );
		}
		$state = $job['state'];
		$items = isset( $state['hash'] ) ? Plan::items( $job ) : array();
		if ( is_wp_error( $items ) && ! in_array( $job['status'], array( 'pending', 'running', 'ready' ), true ) ) {
			$items = array(); // The items of a finished plan are kept for one day.
		}
		if ( is_wp_error( $items ) ) {
			return Api::answer( $items );
		}
		$selected  = isset( $state['selected'] ) ? $state['selected'] : Plan::default_selection( $items );
		$operation = Registry::get( (string) $job['args']['operation'] );
		$list      = array();
		foreach ( array_slice( $items, ( $page - 1 ) * $per_page, $per_page, true ) as $index => $item ) {
			$list[] = self::item( $index, $item, in_array( $index, $selected, true ), $operation );
		}
		return Api::answer(
			array(
				'id'        => $job['id'],
				'operation' => (string) $job['args']['operation'],
				'status'    => $job['status'],
				'hash'      => isset( $state['hash'] ) ? (string) $state['hash'] : '',
				'expires'   => isset( $state['expires'] ) ? gmdate( 'c', (int) $state['expires'] ) : '',
				'truncated' => ! empty( $state['truncated'] ),
				'left_out'  => isset( $state['left_out'] ) ? (int) $state['left_out'] : 0,
				'counts'    => array(
					'total'    => count( $items ),
					'selected' => count( $selected ),
					'done'     => $job['done'],
					'applied'  => isset( $state['applied'] ) ? (int) $state['applied'] : 0,
					'skipped'  => isset( $state['skipped'] ) ? (int) $state['skipped'] : 0,
					'errors'   => $job['errors'],
				),
				'batch'     => isset( $state['batch'] ) ? (string) $state['batch'] : '',
				'message'   => isset( $state['error'] ) ? (string) $state['error'] : ( isset( $state['last_error'] ) ? (string) $state['last_error'] : '' ),
				'items'     => $list,
			),
			$status
		);
	}

	/**
	 * An item as it is shown. What the operation keeps for itself does not leave.
	 *
	 * @param int                  $index     Position.
	 * @param array<string, mixed> $item      Item.
	 * @param bool                 $selected  Whether it is selected.
	 * @param Operation|null       $operation Operation.
	 * @return array<string, mixed>
	 */
	private static function item( $index, array $item, $selected, $operation ) {
		$allowed = $operation && $operation->allows( get_current_user_id(), $item );
		return array(
			'index'     => $index,
			'type'      => $item['type'],
			'id'        => $item['id'],
			'key'       => $allowed ? $item['key'] : '',
			'label'     => $allowed ? $item['label'] : '',
			'reason'    => $allowed ? $item['reason'] : '',
			'certainty' => $item['certainty'],
			'before'    => $allowed ? $item['before'] : '',
			'after'     => $allowed ? $item['after'] : '',
			'selected'  => $selected,
		);
	}
}
