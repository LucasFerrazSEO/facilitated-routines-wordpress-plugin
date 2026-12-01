<?php
/**
 * Routes of the history and of the quarantine.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Rest;

use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List, see one, undo one, undo a batch; list and restore files.
 */
class HistoryRoutes {

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public static function register() {
		$list  = array(
			'total' => Api::field( 'integer', __( 'Total.', 'facilitated-routines' ) ),
			'items' => Api::field( 'array', __( 'Items of the page asked for.', 'facilitated-routines' ) ),
		);
		$entry = array(
			'id'      => Api::field( 'integer', __( 'Entry.', 'facilitated-routines' ) ),
			'status'  => Api::field( 'string', __( 'Status.', 'facilitated-routines' ) ),
			'before'  => Api::field( 'string', __( 'Value before, for who may edit the item.', 'facilitated-routines' ) ),
			'user'    => Api::field( 'string', __( 'Who did it.', 'facilitated-routines' ) ),
			'created' => Api::field( 'string', __( 'When, in UTC.', 'facilitated-routines' ) ),
		);
		$id    = array( 'id' => Api::integer( 1, PHP_INT_MAX ) );
		Api::route(
			'/history',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'entries' ),
					'args'       => Api::paging() + array(
						'batch'     => Api::text( '^[a-f0-9-]{36}$', false ),
						'operation' => Api::text( '^[a-z][a-z0-9_]{0,39}$', false ),
						'undoable'  => array(
							'type'              => 'boolean',
							'description'       => __( 'Only the entries that can be undone.', 'facilitated-routines' ),
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
						'status'    => array(
							'type'              => 'string',
							'enum'              => array( 'pending', 'done', 'failed', 'undoing', 'undone', 'review', 'note' ),
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'rest_sanitize_request_arg',
						),
					),
				),
			),
			$list
		);
		Api::route(
			'/history/(?P<id>\d+)',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'entry' ),
					'args'       => $id,
				),
			),
			$entry
		);
		Api::route(
			'/history/(?P<id>\d+)/undo',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'undo' ),
					'args'       => $id,
				),
			),
			$entry
		);
		Api::route(
			'/history/batch/(?P<batch>[a-f0-9-]{36})/undo',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'undo_batch' ),
					'args'       => array( 'batch' => Api::text( '^[a-f0-9-]{36}$' ) ),
				),
			),
			array(
				'undone' => Api::field( 'array', __( 'Entries undone.', 'facilitated-routines' ) ),
				'errors' => Api::field( 'object', __( 'Entries that could not be undone, and why.', 'facilitated-routines' ) ),
				'left'   => Api::field( 'integer', __( 'Entries for the next call.', 'facilitated-routines' ) ),
			)
		);
		Api::route(
			'/quarantine',
			array(
				array(
					'method'     => 'GET',
					'capability' => Capabilities::VIEW,
					'callback'   => array( __CLASS__, 'files' ),
					'args'       => Api::paging(),
				),
			),
			$list
		);
		Api::route(
			'/quarantine/(?P<id>\d+)/restore',
			array(
				array(
					'method'     => 'POST',
					'capability' => Capabilities::RUN,
					'callback'   => array( __CLASS__, 'restore' ),
					'args'       => $id,
				),
			),
			array( 'restored' => Api::field( 'boolean', __( 'Whether the file is back.', 'facilitated-routines' ) ) )
		);
	}

	/**
	 * Entries.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function entries( $request ) {
		$found          = Journal::entries(
			array(
				'page'      => (int) $request['page'],
				'per_page'  => (int) $request['per_page'],
				'batch'     => (string) $request['batch'],
				'operation' => (string) $request['operation'],
				'status'    => (string) $request['status'],
				'undoable'  => (bool) $request['undoable'],
			)
		);
		$found['items'] = array_map( array( __CLASS__, 'shape' ), $found['items'] );
		return Api::answer( $found );
	}

	/**
	 * One entry.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function entry( $request ) {
		$row = Journal::find( (int) $request['id'] );
		if ( ! $row ) {
			return Api::answer( new \WP_Error( 'faciro_not_found', __( 'This entry does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) ) );
		}
		$out           = self::shape( $row );
		$out['before'] = self::may_see( $row ) ? $row['before_value'] : '';
		return Api::answer( $out );
	}

	/**
	 * Undoes one.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function undo( $request ) {
		$done = Journal::undo( (int) $request['id'], get_current_user_id() );
		return is_wp_error( $done ) ? Api::answer( $done ) : self::entry( $request );
	}

	/**
	 * Undoes a batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function undo_batch( $request ) {
		$out           = Journal::undo_batch( (string) $request['batch'], get_current_user_id() );
		$out['errors'] = (object) $out['errors'];
		return Api::answer( $out );
	}

	/**
	 * Files held.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function files( $request ) {
		$found = Quarantine::held( (int) $request['page'], (int) $request['per_page'] );
		foreach ( $found['items'] as $index => $row ) {
			if ( ! Capabilities::allows( get_current_user_id(), Capabilities::VIEW, self::needed( $row ) ) ) {
				$found['items'][ $index ]['path']    = '';
				$found['items'][ $index ]['user_id'] = 0;
			}
		}
		return Api::answer( $found );
	}

	/**
	 * Restores a file. When it came from an entry of the history, the entry is undone.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function restore( $request ) {
		$done = self::restore_file( (int) $request['id'], get_current_user_id() );
		return Api::answer( is_wp_error( $done ) ? $done : array( 'restored' => true ) );
	}

	/**
	 * Restores a file for a user.
	 *
	 * @param int $id      File.
	 * @param int $user_id User.
	 * @return true|\WP_Error
	 */
	public static function restore_file( $id, $user_id ) {
		$row = Quarantine::find( $id );
		if ( ! $row ) {
			return new \WP_Error( 'faciro_not_found', __( 'This file is not in the quarantine.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		if ( ! Capabilities::allows( $user_id, Capabilities::RUN, self::needed( $row ) ) ) {
			return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		// The files of an attachment come back together, with it.
		$post = (int) $row['attachment_id'] ? get_post( (int) $row['attachment_id'] ) : null;
		if ( $post && \FacilitatedRoutines\Modules\Media\Usage::HELD === $post->post_status ) {
			return \FacilitatedRoutines\Operations\MediaCleanOperation::undo( (int) $row['attachment_id'], (string) $row['path'], $user_id, $id );
		}
		$entry = Journal::of_file( $id );
		$done  = $entry ? Journal::undo( $entry, $user_id ) : null;
		if ( null === $done || ( is_wp_error( $done ) && 'faciro_expired' === $done->get_error_code() ) ) {
			$done = Quarantine::restore( $id );
		}
		return $done;
	}

	/**
	 * Permission asked on a file of the quarantine.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<int, string|int>
	 */
	public static function needed( array $row ) {
		return (int) $row['attachment_id'] && get_post( (int) $row['attachment_id'] ) ? array( 'delete_post', (int) $row['attachment_id'] ) : array( 'manage_options' );
	}

	/**
	 * Whether the user may know which item an entry is about: its title may be of a draft or of a private post.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return bool
	 */
	private static function may_see( array $row ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$operation = Registry::get( (string) $row['operation'] );
		$needed    = $operation ? $operation->needs( Journal::item_of( $row ) ) : array( 'manage_options' );
		return Capabilities::allows( get_current_user_id(), Capabilities::VIEW, $needed );
	}

	/**
	 * An entry as it is shown.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function shape( array $row ) {
		$seen = self::may_see( $row );
		$user = $seen && (int) $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : false;
		return array(
			'id'          => (int) $row['id'],
			'batch'       => $row['batch'],
			'plan'        => (int) $row['plan_id'],
			'operation'   => $row['operation'],
			'object_type' => $row['object_type'],
			'object_id'   => (int) $row['object_id'],
			'object_key'  => $seen ? $row['object_key'] : '',
			'label'       => $seen ? $row['label'] : '',
			'status'      => $row['status'],
			'user_id'     => $seen ? (int) $row['user_id'] : 0,
			'user'        => $user ? $user->display_name : '',
			'revision'    => (int) $row['revision_id'],
			'quarantine'  => (int) $row['quarantine_id'],
			'created'     => mysql_to_rfc3339( $row['created_at'] ) . 'Z',
			'expires'     => mysql_to_rfc3339( $row['expires_at'] ) . 'Z',
			'undone'      => null === $row['undone_at'] || 'undone' !== $row['status'] ? '' : mysql_to_rfc3339( $row['undone_at'] ) . 'Z',
		);
	}
}
