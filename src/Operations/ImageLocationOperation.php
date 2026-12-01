<?php
/**
 * Location recorded in the images.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Media\Files;
use FacilitatedRoutines\Modules\Media\LocationData;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Security\UploadsPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erases the GPS data, and only it, keeping a copy of the file in the quarantine.
 */
class ImageLocationOperation extends Operation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'image_location';
	}

	/**
	 * Permission to edit the attachment.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( 'edit_post', (int) $item['id'] );
	}

	/**
	 * Files with location.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Cursor.
	 * @param int                  $limit  Limit.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}|\WP_Error
	 */
	public function scan( array $args, $cursor, $limit ) {
		global $wpdb;
		unset( $args );
		$last  = isset( $cursor['last'] ) ? (int) $cursor['last'] : 0;
		$end   = microtime( true ) + 4;
		$items = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Walks through the library by cursor.
		$ids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ( 'inherit', 'private' ) AND post_mime_type IN ( 'image/jpeg', 'image/png', 'image/webp' ) AND ID > %d ORDER BY ID LIMIT %d", $last, $limit ) ) );
		$done = count( $ids ) < $limit;
		_prime_post_caches( $ids, false, true );
		foreach ( $ids as $id ) {
			foreach ( Files::of( $id ) as $file ) {
				$path = UploadsPath::existing( $file );
				if ( ! is_wp_error( $path ) && strlen( $file ) <= 191 && LocationData::has( $path ) ) {
					$items[] = array(
						'type'      => 'file',
						'id'        => $id,
						'key'       => $file,
						'label'     => wp_basename( $file ),
						'reason'    => __( 'The file has the place where the picture was taken.', 'facilitated-routines' ),
						'certainty' => self::CERTAIN,
						'before'    => __( 'with location', 'facilitated-routines' ),
						'after'     => __( 'without location', 'facilitated-routines' ),
					);
				}
			}
			$last = $id;
			if ( microtime( true ) >= $end ) {
				$done = $done && end( $ids ) === $id;
				break;
			}
		}
		return array(
			'items'  => $items,
			'cursor' => array( 'last' => $last ),
			'done'   => $done,
		);
	}

	/**
	 * Fingerprint of the file.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		clearstatcache();
		$path = UploadsPath::existing( (string) $item['key'] );
		return is_wp_error( $path ) ? $path : (string) hash_file( 'sha256', $path );
	}

	/**
	 * Keeps the copy and erases.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<string, int>|\WP_Error
	 */
	public function apply( array $item ) {
		$path = UploadsPath::existing( (string) $item['key'] );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$copy = Quarantine::keep_copy( (string) $item['key'], get_current_user_id(), (int) $item['id'] );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$clean = LocationData::strip( $path );
		clearstatcache();
		$row = Quarantine::find( $copy );
		if ( ! $row || hash_file( 'sha256', $path ) === $row['hash'] ) {
			Quarantine::drop_copy( $copy );
			return new \WP_Error( 'faciro_location', __( 'The location could not be erased. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		unset( $clean ); // What could be erased was; the rest of a partly unreadable file stays.
		return array( 'quarantine_id' => $copy );
	}

	/**
	 * Puts the copy back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Fingerprint.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		unset( $before );
		return Quarantine::restore_copy( (int) $item['quarantine'] );
	}
}
