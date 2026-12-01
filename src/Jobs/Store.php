<?php
/**
 * Rows of the queue.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Jobs;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, reads, locks and saves jobs. The lock is one UPDATE: only one request gets it, and it
 * expires alone when that request dies.
 *
 * Status: pending, running, done, failed, stopped, cancelled and, for plans, ready and expired.
 */
class Store {

	const LOCK_SECONDS = 120;
	const OPEN         = array( 'pending', 'running' );

	/**
	 * Creates a job.
	 *
	 * @param string               $type    Type.
	 * @param array<string, mixed> $args    Arguments.
	 * @param int                  $user_id User.
	 * @return int|\WP_Error Id.
	 */
	public static function add( $type, array $args, $user_id ) {
		global $wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$hide = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Table of the plugin.
		$done = $wpdb->insert(
			Tables::name( 'jobs' ),
			array(
				'type'       => $type,
				'status'     => 'pending',
				'user_id'    => $user_id,
				'args'       => (string) wp_json_encode( $args ),
				'state'      => '{}',
				'payload'    => '',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$wpdb->suppress_errors( $hide );
		return $done ? (int) $wpdb->insert_id : new \WP_Error( 'faciro_queue', __( 'The queue could not be written.', 'facilitated-routines' ), array( 'status' => 500 ) );
	}

	/**
	 * One job, with arguments and state decoded.
	 *
	 * @param int $id Job.
	 * @return array<string, mixed>|null
	 */
	public static function find( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, type, status, user_id, args, state, total, done, errors, lock_token, lock_until, created_at, updated_at FROM %i WHERE id = %d', Tables::name( 'jobs' ), $id ), ARRAY_A );
		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * Jobs, newest first.
	 *
	 * @param array{status?: string[], type?: string, per_page?: int, page?: int, user_id?: int} $args Filters.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function search( array $args = array() ) {
		global $wpdb;
		$per_page = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		$where    = $wpdb->prepare( 'FROM %i WHERE 1 = 1', Tables::name( 'jobs' ) );
		if ( ! empty( $args['status'] ) ) {
			$parts = array();
			foreach ( $args['status'] as $status ) {
				$parts[] = $wpdb->prepare( '%s', $status );
			}
			$where .= ' AND status IN (' . implode( ',', $parts ) . ')';
		}
		if ( ! empty( $args['type'] ) ) {
			$where .= $wpdb->prepare( ' AND type = %s', $args['type'] );
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where .= $wpdb->prepare( ' AND user_id = %d', $args['user_id'] );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $where" );
		$rows  = (array) $wpdb->get_results( "SELECT id, type, status, user_id, args, state, total, done, errors, lock_token, lock_until, created_at, updated_at $where ORDER BY id DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, $offset ), ARRAY_A );
		// phpcs:enable
		return array(
			'total' => $total,
			'items' => array_map( array( __CLASS__, 'decode' ), $rows ),
		);
	}

	/**
	 * The open job of the same type and arguments, if there is one.
	 *
	 * @param string               $type Type.
	 * @param array<string, mixed> $args Arguments.
	 * @return int
	 */
	public static function open_id( $type, array $args ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE type = %s AND status IN ( 'pending', 'running' ) AND args = %s LIMIT 1", Tables::name( 'jobs' ), $type, (string) wp_json_encode( $args ) ) );
	}

	/**
	 * The oldest open jobs nobody is running.
	 *
	 * @param int $limit Jobs.
	 * @return int[]
	 */
	public static function waiting( $limit = 5 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ( 'pending', 'running' ) AND lock_until < %d ORDER BY updated_at, id LIMIT %d", Tables::name( 'jobs' ), time(), $limit ) ) );
	}

	/**
	 * Takes the lock of an open job.
	 *
	 * @param int $id Job.
	 * @return string Token, or an empty string when another request has it.
	 */
	public static function lock( $id ) {
		global $wpdb;
		$token = wp_generate_uuid4();
		$now   = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = $wpdb->query( $wpdb->prepare( "UPDATE %i SET lock_token = %s, lock_until = %d, status = 'running' WHERE id = %d AND status IN ( 'pending', 'running' ) AND lock_until < %d", Tables::name( 'jobs' ), $token, $now + self::LOCK_SECONDS, $id, $now ) );
		return 1 === (int) $rows ? $token : '';
	}

	/**
	 * Saves what was done and extends the lock. False: the lock was lost and this request must stop.
	 *
	 * @param int                  $id     Job.
	 * @param string               $token  Lock.
	 * @param array<string, mixed> $values Columns: state, total, done, errors, status, payload.
	 * @return bool
	 */
	public static function save( $id, $token, array $values ) {
		global $wpdb;
		$set = array( $wpdb->prepare( 'lock_until = %d, updated_at = %s', time() + self::LOCK_SECONDS, gmdate( 'Y-m-d H:i:s' ) ) );
		if ( isset( $values['status'] ) ) {
			// What was cancelled in the meantime stays cancelled.
			$set[] = $wpdb->prepare( "status = IF( status IN ( 'pending', 'running' ), %s, status )", $values['status'] );
		}
		foreach ( array( 'state', 'payload' ) as $column ) {
			if ( isset( $values[ $column ] ) ) {
				$set[] = $wpdb->prepare( '%i = %s', $column, is_array( $values[ $column ] ) ? (string) wp_json_encode( $values[ $column ] ) : $values[ $column ] );
			}
		}
		foreach ( array( 'total', 'done', 'errors' ) as $column ) {
			if ( isset( $values[ $column ] ) ) {
				$set[] = $wpdb->prepare( '%i = %d', $column, $values[ $column ] );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared above.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ', Tables::name( 'jobs' ) ) . implode( ', ', $set ) . $wpdb->prepare( ' WHERE id = %d AND lock_token = %s', $id, $token ) );
		// Zero rows may also be the same values in the same second, so the lock is what is asked.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return $token === $wpdb->get_var( $wpdb->prepare( 'SELECT lock_token FROM %i WHERE id = %d', Tables::name( 'jobs' ), $id ) );
	}

	/**
	 * Gives the lock back.
	 *
	 * @param int    $id    Job.
	 * @param string $token Lock.
	 * @return void
	 */
	public static function unlock( $id, $token ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET lock_until = 0, lock_token = '' WHERE id = %d AND lock_token = %s", Tables::name( 'jobs' ), $id, $token ) );
	}

	/**
	 * Changes the status when the current one is the expected.
	 *
	 * @param int                       $id   Job.
	 * @param string[]                  $from Status expected.
	 * @param string                    $to   New status.
	 * @param array<string, mixed>|null $state New state.
	 * @param int                       $total New total, with the state.
	 * @return bool Whether this request did it.
	 */
	public static function move( $id, array $from, $to, $state = null, $total = 0 ) {
		global $wpdb;
		$parts = array();
		foreach ( $from as $status ) {
			$parts[] = $wpdb->prepare( '%s', $status );
		}
		$set = $wpdb->prepare( 'status = %s, updated_at = %s', $to, gmdate( 'Y-m-d H:i:s' ) );
		if ( null !== $state ) {
			$set .= $wpdb->prepare( ', state = %s, total = %d, done = 0, errors = 0', (string) wp_json_encode( $state ), $total );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared above.
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ', Tables::name( 'jobs' ) ) . $set . $wpdb->prepare( ' WHERE id = %d', $id ) . ' AND status IN (' . implode( ',', $parts ) . ')' );
	}

	/**
	 * The large part of a job.
	 *
	 * @param int $id Job.
	 * @return string
	 */
	public static function payload( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT payload FROM %i WHERE id = %d', Tables::name( 'jobs' ), $id ) );
	}

	/**
	 * Deletes finished jobs and plans of the last days.
	 *
	 * @param int $days Days.
	 * @return int
	 */
	public static function purge( $days = 30 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status NOT IN ( 'pending', 'running' ) AND updated_at < %s LIMIT 500", Tables::name( 'jobs' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Decodes a row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function decode( array $row ) {
		foreach ( array( 'args', 'state' ) as $column ) {
			$value          = json_decode( (string) $row[ $column ], true );
			$row[ $column ] = is_array( $value ) ? $value : array();
		}
		foreach ( array( 'id', 'user_id', 'total', 'done', 'errors', 'lock_until' ) as $column ) {
			$row[ $column ] = (int) $row[ $column ];
		}
		return $row;
	}
}
