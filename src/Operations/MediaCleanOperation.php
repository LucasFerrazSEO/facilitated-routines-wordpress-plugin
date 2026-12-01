<?php
/**
 * Images without use to the quarantine.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Media\Files;
use FacilitatedRoutines\Modules\Media\Index;
use FacilitatedRoutines\Modules\Media\Support;
use FacilitatedRoutines\Modules\Media\Usage;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Security\UploadsPath;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The files go to the quarantine and the attachment leaves the library, keeping its row, its fields and
 * its number. Undo puts everything back, identical. Nothing here is deleted, now or later.
 */
class MediaCleanOperation extends Operation {

	const META = '_faciro_held';

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'media_clean';
	}

	/**
	 * Permission to delete the attachment.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( 'delete_post', (int) $item['id'] );
	}

	/**
	 * Updates the index and then asks it about each image.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Cursor.
	 * @param int                  $limit  Limit.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}|\WP_Error
	 */
	public function scan( array $args, $cursor, $limit ) {
		global $wpdb;
		unset( $args );
		$out = array(
			'items'  => array(),
			'cursor' => $cursor,
			'done'   => false,
		);
		if ( ! is_array( $cursor ) || ! isset( $cursor['last'] ) ) {
			$next = Index::advance( $cursor, microtime( true ) + 5 );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$out['cursor'] = null === $next ? array( 'last' => 0 ) : $next;
			return $out;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Walks through the library by cursor.
		$ids     = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ( 'inherit', 'private' ) AND post_mime_type LIKE %s AND ID > %d ORDER BY ID LIMIT %d", 'image/%', $cursor['last'], $limit ) ) );
		$reasons = array_merge( Support::reasons(), Index::problems() );
		foreach ( Usage::of( $ids ) as $id => $answer ) {
			if ( 'used' === $answer['state'] || ! Files::has_main( $id ) ) {
				continue;
			}
			$file           = Files::of( $id )[0];
			$out['items'][] = array(
				'type'      => 'attachment',
				'id'        => $id,
				'key'       => '',
				'label'     => wp_basename( $file ),
				'reason'    => $reasons ? __( 'Only listed.', 'facilitated-routines' ) . ' ' . $reasons[0] : $answer['reason'],
				'certainty' => ! $reasons && 'free' === $answer['state'] ? self::LIKELY : self::UNCERTAIN,
				'before'    => $file,
				'after'     => __( 'quarantine', 'facilitated-routines' ),
			);
		}
		$out['cursor'] = array( 'last' => $ids ? end( $ids ) : (int) $cursor['last'] );
		$out['done']   = count( $ids ) < $limit;
		return $out;
	}

	/**
	 * Status and files.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value is needed, not the cached one.
		$status = $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'attachment'", $item['id'] ) );
		if ( null === $status ) {
			return new \WP_Error( 'faciro_gone', __( 'The attachment no longer exists.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		clearstatcache();
		return (string) wp_json_encode(
			array(
				'status' => $status,
				'files'  => Files::prints( Files::of( (int) $item['id'] ) ),
			)
		);
	}

	/**
	 * Checks again and takes the image out of use.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<string, int>|\WP_Error
	 */
	public function apply( array $item ) {
		$id      = (int) $item['id'];
		$reasons = Support::reasons();
		$fresh   = $reasons ? true : Index::refresh();
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$reasons = $reasons ? $reasons : Index::problems();
		if ( $reasons ) {
			return new \WP_Error( 'faciro_list_only', $reasons[0], array( 'status' => 409 ) );
		}
		$answer = Usage::one( $id );
		if ( 'used' === $answer['state'] ) {
			return new \WP_Error( 'faciro_in_use', $answer['reason'], array( 'status' => 409 ) );
		}
		$held = array();
		foreach ( Files::of( $id ) as $file ) {
			$there = UploadsPath::existing( $file );
			if ( is_wp_error( $there ) && 'faciro_no_file' === $there->get_error_code() ) {
				continue;
			}
			$done = is_wp_error( $there ) ? $there : Quarantine::store( $file, get_current_user_id(), $id, true );
			if ( is_wp_error( $done ) ) {
				self::give_back( $held );
				return $done;
			}
			$held[] = $done;
		}
		if ( ! $held ) {
			return new \WP_Error( 'faciro_no_file', __( 'The file does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		update_post_meta( $id, self::META, (string) get_post( $id )->post_status );
		if ( ! self::status( $id, Usage::HELD ) ) {
			self::give_back( $held );
			delete_post_meta( $id, self::META );
			return new \WP_Error( 'faciro_held', __( 'The attachment could not leave the library. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		return array( 'quarantine_id' => $held[0] );
	}

	/**
	 * Puts the files and the attachment back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before State before.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		$state = json_decode( $before, true );
		return self::bring_back( (int) $item['id'], isset( $state['files'] ) && is_array( $state['files'] ) ? array_filter( $state['files'] ) : array() );
	}

	/**
	 * Brings an attachment back from the quarantine.
	 *
	 * @param int                   $id       Attachment.
	 * @param array<string, string> $expected Files it had, when they are known.
	 * @return true|\WP_Error
	 */
	public static function bring_back( $id, array $expected = array() ) {
		global $wpdb;
		$files = Files::of( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, path FROM %i WHERE attachment_id = %d AND status = 'held' ORDER BY id DESC", Tables::name( 'quarantine' ), $id ), ARRAY_A );
		$todo = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( $row['path'], $files, true ) || isset( $todo[ $row['path'] ] ) ) {
				continue;
			}
			$free = UploadsPath::free( $row['path'] );
			if ( is_wp_error( $free ) ) {
				return $free;
			}
			$todo[ $row['path'] ] = (int) $row['id'];
		}
		$expected = $expected ? array_keys( $expected ) : array_slice( $files, 0, 1 );
		foreach ( $expected as $file ) {
			if ( ! isset( $todo[ $file ] ) && is_wp_error( UploadsPath::existing( (string) $file ) ) ) {
				return new \WP_Error( 'faciro_lost', __( 'A file of this image is not in the quarantine. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
			}
		}
		foreach ( $todo as $row ) {
			$done = Quarantine::restore( $row );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		$status = (string) get_post_meta( $id, self::META, true );
		if ( ! self::status( $id, in_array( $status, array( 'inherit', 'private' ), true ) ? $status : 'inherit' ) ) {
			return new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		delete_post_meta( $id, self::META );
		return true;
	}

	/**
	 * Undoes from the file: by the entry of the history while it can be undone, and directly after that.
	 *
	 * @param int    $id      Attachment.
	 * @param string $path    Path of the file.
	 * @param int    $user_id User, already allowed on the attachment.
	 * @param int    $file    Row of the quarantine.
	 * @return true|\WP_Error
	 */
	public static function undo( $id, $path, $user_id, $file ) {
		global $wpdb;
		if ( ! in_array( $path, Files::of( $id ), true ) ) {
			return Quarantine::restore( $file );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$entry = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE operation = 'media_clean' AND object_id = %d AND status = 'done' ORDER BY id DESC LIMIT 1", Tables::name( 'journal' ), $id ) );
		$done  = $entry ? Journal::undo( $entry, $user_id ) : null;
		return null === $done || ( is_wp_error( $done ) && 'faciro_expired' === $done->get_error_code() ) ? self::bring_back( $id ) : $done;
	}

	/**
	 * Every attachment held goes back to the library. Used when the plugin is deleted, after the files.
	 *
	 * @return void
	 */
	public static function release_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Attachments held by the plugin.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = %s", Usage::HELD ) ) as $id ) {
			if ( self::is_held( (int) $id ) ) {
				continue; // Its files could not go back: it stays out of the library, with its record.
			}
			$status = (string) get_post_meta( (int) $id, self::META, true );
			self::status( (int) $id, 'private' === $status ? 'private' : 'inherit' );
			delete_post_meta( (int) $id, self::META );
		}
	}

	/**
	 * Whether there are files of an attachment in the quarantine.
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	private static function is_held( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE attachment_id = %d AND status = 'held'", Tables::name( 'quarantine' ), $id ) ) > 0;
	}

	/**
	 * Files that go back because the rest failed.
	 *
	 * @param int[] $held Rows of the quarantine.
	 * @return void
	 */
	private static function give_back( array $held ) {
		foreach ( array_reverse( $held ) as $row ) {
			Quarantine::restore( $row );
		}
	}

	/**
	 * Changes only the status, without touching the dates.
	 *
	 * @param int    $id     Attachment.
	 * @param string $status Status.
	 * @return bool
	 */
	private static function status( $id, $status ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post() would change the dates; the cache is cleaned below.
		$done = $wpdb->update( $wpdb->posts, array( 'post_status' => $status ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		$post = get_post( $id );
		return false !== $done && $post && $post->post_status === $status;
	}
}
