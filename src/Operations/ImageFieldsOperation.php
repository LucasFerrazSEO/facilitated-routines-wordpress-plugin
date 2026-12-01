<?php
/**
 * Title, description and caption of an image.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Undo of the fields filled when a post is saved.
 */
class ImageFieldsOperation extends ContentOperation {

	const FIELDS = array( 'post_title', 'post_content', 'post_excerpt' );

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'image_fields';
	}

	/**
	 * The three fields.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value is needed, not the cached one.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'attachment'", $item['id'] ), ARRAY_A );
		return is_array( $row ) ? (string) wp_json_encode( $row ) : new \WP_Error( 'faciro_gone', __( 'The attachment no longer exists.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}

	/**
	 * Saves the previous fields.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Fields.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		$fields = json_decode( $before, true );
		if ( ! is_array( $fields ) || array_keys( $fields ) !== self::FIELDS ) {
			return new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		$fields['ID'] = (int) $item['id'];
		clean_post_cache( $fields['ID'] ); // The other fields are saved too: they must be the ones stored now.
		$done = wp_update_post( wp_slash( $fields ), true );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return $this->snapshot( $item ) === $before ? true : new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
	}
}
