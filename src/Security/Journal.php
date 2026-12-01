<?php
/**
 * History of what the plugin did.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who, when, what and the value before. The entry is written before the change: a change without
 * an entry does not happen.
 *
 * Status: pending (being done), done, failed, undoing, undone, review (interrupted and not possible
 * to tell what was left) and note (for the record, with no undo here).
 */
class Journal {

	const MAX_BYTES = 8388608;
	const MAX_TABLE = 536870912;
	const ROW       = 512; // Bytes of an entry, besides the previous value.

	/**
	 * Whether the table reached its limit, checked once per request.
	 *
	 * @var bool|null
	 */
	private static $full = null;

	/**
	 * Bytes left, as of the last check.
	 *
	 * @var int|null
	 */
	private static $left = null;

	/**
	 * Identifier of a batch.
	 *
	 * @return string
	 */
	public static function new_batch() {
		return wp_generate_uuid4();
	}

	/**
	 * Fingerprint of a value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function hash( $value ) {
		return hash( 'sha256', $value );
	}

	/**
	 * Writes the entry before the change.
	 *
	 * @param array<string, mixed> $entry Entry: batch, operation, object_type, object_id, object_key, label, before and, optionally, plan_id, user_id, revision_id.
	 * @param string               $status Status.
	 * @return int|\WP_Error Id.
	 */
	public static function open( array $entry, $status = 'pending' ) {
		global $wpdb;
		$before = isset( $entry['before'] ) ? (string) $entry['before'] : '';
		if ( strlen( $before ) > self::MAX_BYTES ) {
			return new \WP_Error( 'faciro_journal_size', __( 'The previous value is too large for the history. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 413 ) );
		}
		if ( self::is_full() ) {
			return new \WP_Error( 'faciro_journal_full', __( 'The history reached its size limit. Nothing was changed. Wait for older entries to expire, or reduce the days they are kept.', 'facilitated-routines' ), array( 'status' => 507 ) );
		}
		$now  = time();
		$row  = array(
			'batch'        => isset( $entry['batch'] ) && '' !== $entry['batch'] ? (string) $entry['batch'] : self::new_batch(),
			'plan_id'      => isset( $entry['plan_id'] ) ? (int) $entry['plan_id'] : 0,
			'operation'    => (string) $entry['operation'],
			'object_type'  => isset( $entry['object_type'] ) ? (string) $entry['object_type'] : '',
			'object_id'    => isset( $entry['object_id'] ) ? (int) $entry['object_id'] : 0,
			'object_key'   => isset( $entry['object_key'] ) ? self::cut( (string) $entry['object_key'], 191 ) : '',
			'label'        => isset( $entry['label'] ) ? self::cut( wp_strip_all_tags( (string) $entry['label'] ), 255 ) : '',
			'user_id'      => isset( $entry['user_id'] ) ? (int) $entry['user_id'] : get_current_user_id(),
			'status'       => $status,
			'before_value' => $before,
			'after_hash'   => isset( $entry['after'] ) ? self::hash( (string) $entry['after'] ) : '',
			'revision_id'  => isset( $entry['revision_id'] ) ? (int) $entry['revision_id'] : 0,
			'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + DAY_IN_SECONDS * (int) Repository::get( 'journal_days' ) ),
		);
		$hide = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Table of the plugin.
		$done = $wpdb->insert( Tables::name( 'journal' ), $row );
		$wpdb->suppress_errors( $hide );
		if ( ! $done ) {
			return new \WP_Error( 'faciro_journal', __( 'The history could not be written. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		// The size of the table is asked once: what a long batch writes counts too.
		self::$left = (int) self::$left - strlen( $before ) - self::ROW;
		self::$full = self::$full || self::$left < 0;
		return $id;
	}

	/**
	 * Ends an entry.
	 *
	 * @param int                  $id     Entry.
	 * @param string               $status Status.
	 * @param string|null          $after  Value after, when it is known.
	 * @param array<string, mixed> $more   Other columns.
	 * @return bool
	 */
	public static function close( $id, $status, $after = null, array $more = array() ) {
		global $wpdb;
		$more['status'] = $status;
		if ( null !== $after ) {
			$more['after_hash'] = self::hash( $after );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return false !== $wpdb->update( Tables::name( 'journal' ), $more, array( 'id' => (int) $id ) );
	}

	/**
	 * Records a change already made by another part of WordPress or of the plugin. With "after" it can be
	 * undone; without it, it is only a note.
	 *
	 * @param array<string, mixed> $entry Entry.
	 * @return int|\WP_Error
	 */
	public static function record( array $entry ) {
		return self::open( $entry, isset( $entry['after'] ) ? 'done' : 'note' );
	}

	/**
	 * One entry.
	 *
	 * @param int $id Entry.
	 * @return array<string, mixed>|null
	 */
	public static function find( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::name( 'journal' ), $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Entries, newest first, without the previous value.
	 *
	 * @param array{batch?: string, operation?: string, status?: string, undoable?: bool, plan_id?: int, page?: int, per_page?: int} $args Filters.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function entries( array $args = array() ) {
		global $wpdb;
		$per_page = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		$where    = $wpdb->prepare( 'FROM %i WHERE 1 = 1', Tables::name( 'journal' ) );
		foreach ( array( 'batch', 'operation', 'status' ) as $column ) {
			if ( isset( $args[ $column ] ) && '' !== $args[ $column ] ) {
				$where .= $wpdb->prepare( ' AND %i = %s', $column, $args[ $column ] );
			}
		}
		if ( ! empty( $args['plan_id'] ) ) {
			$where .= $wpdb->prepare( ' AND plan_id = %d', $args['plan_id'] );
		}
		if ( ! empty( $args['undoable'] ) ) {
			$where .= self::can_be_undone();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $where" );
		$items = (array) $wpdb->get_results( "SELECT id, batch, plan_id, operation, object_type, object_id, object_key, label, user_id, status, revision_id, quarantine_id, created_at, expires_at, undone_at, undone_by $where ORDER BY id DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, $offset ), ARRAY_A );
		// phpcs:enable
		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Whether there is nothing in the history, without counting it.
	 *
	 * @return bool
	 */
	public static function is_empty() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return null === $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', Tables::name( 'journal' ) ) );
	}

	/**
	 * Date of the newest entry of each operation, in UTC.
	 *
	 * @return array<int|string, string>
	 */
	public static function last_dates() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return array_map( 'strval', array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT operation, MAX(created_at) AS newest FROM %i GROUP BY operation', Tables::name( 'journal' ) ), ARRAY_A ), 'newest', 'operation' ) );
	}

	/**
	 * Condition of what undo() accepts: done, inside the term, and of an operation that exists.
	 *
	 * @return string Prepared.
	 */
	private static function can_be_undone() {
		global $wpdb;
		$names = array_merge( array( '' ), array_map( 'strval', array_keys( Registry::all() ) ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders -- One mark for each name.
		return (string) $wpdb->prepare( " AND status = 'done' AND expires_at > %s AND operation IN ( " . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ' )', array_merge( array( gmdate( 'Y-m-d H:i:s' ) ), $names ) );
	}

	/**
	 * How many entries can be undone, and in how many days the time of the first one ends.
	 *
	 * @return array{total: int, days: int}
	 */
	public static function with_undo() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared in can_be_undone().
		$row = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, MIN(expires_at) AS soonest FROM %i WHERE 1 = 1', Tables::name( 'journal' ) ) . self::can_be_undone(), ARRAY_A );
		// phpcs:enable
		return array(
			'total' => isset( $row['total'] ) ? (int) $row['total'] : 0,
			'days'  => empty( $row['soonest'] ) ? 0 : self::days_left( (string) $row['soonest'] ),
		);
	}

	/**
	 * Days until a date in UTC, counting the one that began.
	 *
	 * @param string $date Date.
	 * @return int
	 */
	public static function days_left( $date ) {
		return max( 0, (int) ceil( ( (int) strtotime( $date . ' UTC' ) - time() ) / DAY_IN_SECONDS ) );
	}

	/**
	 * Undoes one entry.
	 *
	 * @param int $id      Entry.
	 * @param int $user_id User.
	 * @return true|\WP_Error
	 */
	public static function undo( $id, $user_id ) {
		global $wpdb;
		$entry = self::find( $id );
		if ( ! $entry ) {
			return new \WP_Error( 'faciro_not_found', __( 'This entry does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		$operation = Registry::get( (string) $entry['operation'] );
		$item      = self::item_of( $entry );
		if ( ! $operation ) {
			return new \WP_Error( 'faciro_not_undoable', __( 'This entry cannot be undone.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		if ( ! $operation->allows( $user_id, $item ) ) {
			return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		if ( 'done' !== $entry['status'] ) {
			return new \WP_Error( 'faciro_not_undoable', __( 'This entry cannot be undone.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		if ( strtotime( $entry['expires_at'] . ' UTC' ) <= time() ) {
			return new \WP_Error( 'faciro_expired', __( 'The time to undo this entry is over.', 'facilitated-routines' ), array( 'status' => 410 ) );
		}
		// One at a time: whoever changes the row does it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		if ( 1 !== (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'undoing', undone_at = %s WHERE id = %d AND status = 'done'", Tables::name( 'journal' ), gmdate( 'Y-m-d H:i:s' ), $id ) ) ) {
			return new \WP_Error( 'faciro_not_undoable', __( 'This entry cannot be undone.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$result = self::restore( $operation, $item, $entry );
		if ( is_wp_error( $result ) ) {
			$now = $operation->snapshot( $item );
			// What was restored only in part, or cannot be read, waits for a person.
			$same = 'faciro_changed_since' === $result->get_error_code() || ( is_string( $now ) && self::hash( $now ) === $entry['after_hash'] );
			self::close( $id, $same ? 'done' : 'review', null, array( 'undone_at' => null ) );
			return $result;
		}
		self::close(
			$id,
			'undone',
			null,
			array(
				'undone_at' => gmdate( 'Y-m-d H:i:s' ),
				'undone_by' => $user_id,
			)
		);

		/**
		 * After an entry of the history was undone.
		 *
		 * @since 2.7.0
		 *
		 * @param int    $id        Entry.
		 * @param string $operation Operation.
		 * @param int    $user_id   Who undid it.
		 */
		try {
			do_action( 'faciro_after_undo', (int) $id, (string) $entry['operation'], (int) $user_id );
		} catch ( \Throwable $error ) {
			unset( $error ); // It is already undone: an error of who listens does not change the answer.
		}
		return true;
	}

	/**
	 * Undoes a batch, from the last entry to the first. An entry that cannot be undone does not stop the others.
	 *
	 * @param string $batch   Batch.
	 * @param int    $user_id User.
	 * @param int    $limit   Entries of this call.
	 * @param int[]  $skip    Entries to leave out.
	 * @return array{undone: int[], errors: array<int, string>, left: int}
	 */
	public static function undo_batch( $batch, $user_id, $limit = 50, array $skip = array() ) {
		global $wpdb;
		$table = Tables::name( 'journal' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE batch = %s AND status = 'done' ORDER BY id DESC", $table, $batch ) ) );
		$ids = array_values( array_diff( $ids, $skip ) );
		$out = array(
			'undone' => array(),
			'errors' => array(),
			'left'   => max( 0, count( $ids ) - $limit ),
		);
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$result = self::undo( $id, $user_id );
			if ( is_wp_error( $result ) ) {
				$out['errors'][ $id ] = $result->get_error_message();
			} else {
				$out['undone'][] = $id;
			}
		}
		return $out;
	}

	/**
	 * Entry that put a file in the quarantine and can still be undone.
	 *
	 * @param int $id File.
	 * @return int
	 */
	public static function of_file( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE quarantine_id = %d AND status = 'done' ORDER BY id DESC LIMIT 1", Tables::name( 'journal' ), $id ) );
	}

	/**
	 * Deletes what has expired. Entries of files still held wait for the quarantine.
	 *
	 * @param int $limit Entries of this call.
	 * @return int Entries deleted.
	 */
	public static function purge( $limit = 500 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE expires_at < %s AND ( quarantine_id = 0 OR status <> 'done' OR quarantine_id NOT IN ( SELECT id FROM %i WHERE status = 'held' ) ) LIMIT %d", Tables::name( 'journal' ), gmdate( 'Y-m-d H:i:s' ), Tables::name( 'quarantine' ), $limit ) );
	}

	/**
	 * Entries that can be undone and expire soon.
	 *
	 * @param int $days Days.
	 * @return int
	 */
	public static function expiring( $days = 7 ) {
		global $wpdb;
		$hide = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'done' AND expires_at < %s", Tables::name( 'journal' ), gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) ) );
		$wpdb->suppress_errors( $hide );
		return $count;
	}

	/**
	 * The item an entry is about, as the operation knows it.
	 *
	 * @param array<string, mixed> $entry Entry.
	 * @return array<string, mixed>
	 */
	public static function item_of( array $entry ) {
		return array(
			'type'       => (string) $entry['object_type'],
			'id'         => (int) $entry['object_id'],
			'key'        => (string) $entry['object_key'],
			'quarantine' => (int) $entry['quarantine_id'],
		);
	}

	/**
	 * Puts the previous value back when nobody changed it since.
	 *
	 * @param \FacilitatedRoutines\Operations\Operation $operation Operation.
	 * @param array<string, mixed>                      $item      Item.
	 * @param array<string, mixed>                      $entry     Entry.
	 * @return true|\WP_Error
	 */
	private static function restore( $operation, array $item, array $entry ) {
		$now = $operation->snapshot( $item );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		if ( self::hash( $now ) !== $entry['after_hash'] ) {
			return new \WP_Error( 'faciro_changed_since', __( 'It was changed again after this entry. Nothing was undone.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		try {
			$result = Repository::quietly(
				static function () use ( $operation, $item, $entry ) {
					return $operation->restore( $item, (string) $entry['before_value'] );
				}
			);
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		return $result;
	}

	/**
	 * Whether the table reached its limit of bytes.
	 *
	 * @return bool
	 */
	private static function is_full() {
		global $wpdb;
		if ( null === self::$full || null === self::$left ) {
			/**
			 * Limit of the history, in bytes.
			 *
			 * @since 2.7.0
			 *
			 * @param int $bytes Limit.
			 */
			$limit = apply_filters( 'faciro_journal_max_bytes', self::MAX_TABLE );
			$limit = is_numeric( $limit ) ? (int) $limit : self::MAX_TABLE;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Size of the table of the plugin.
			$status     = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( Tables::name( 'journal' ) ) ), ARRAY_A );
			self::$full = is_array( $status ) && isset( $status['Data_length'] ) && (int) $status['Data_length'] > $limit;
			self::$left = max( 0, $limit - ( is_array( $status ) && isset( $status['Data_length'] ) ? (int) $status['Data_length'] : 0 ) );
		}
		return self::$full;
	}

	/**
	 * Bytes left before the limit.
	 *
	 * @return int
	 */
	public static function left() {
		self::$left = null;
		self::is_full();
		return (int) self::$left;
	}

	/**
	 * A text that fits its column.
	 *
	 * @param string $text Text.
	 * @param int    $size Characters.
	 * @return string
	 */
	private static function cut( $text, $size ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $size, 'UTF-8' ) : substr( $text, 0, $size );
	}
}
