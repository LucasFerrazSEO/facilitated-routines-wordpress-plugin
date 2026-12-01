<?php
/**
 * Changes of the content of a post.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Links\ContentEditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Undo of the removals of links and images, made one by one in previous versions of the screens.
 */
class ContentOperation extends Operation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'content';
	}

	/**
	 * Permission on the post.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( 'edit_post', (int) $item['id'] );
	}

	/**
	 * There is no plan here: each screen looks for its own items.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Cursor.
	 * @param int                  $limit  Limit.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}|\WP_Error
	 */
	public function scan( array $args, $cursor, $limit ) {
		unset( $args, $cursor, $limit );
		return new \WP_Error( 'faciro_no_scan', __( 'This operation has no plan.', 'facilitated-routines' ), array( 'status' => 400 ) );
	}

	/**
	 * Content stored.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value is needed, not the cached one.
		$content = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $item['id'] ) );
		return null === $content ? new \WP_Error( 'faciro_gone', __( 'The post no longer exists.', 'facilitated-routines' ), array( 'status' => 409 ) ) : $content;
	}

	/**
	 * Not used: see scan().
	 *
	 * @param array<string, mixed> $item Item.
	 * @return \WP_Error
	 */
	public function apply( array $item ) {
		return $this->scan( $item, null, 0 );
	}

	/**
	 * Saves the previous content.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Content.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		clean_post_cache( (int) $item['id'] );
		$post = get_post( (int) $item['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'faciro_gone', __( 'The post no longer exists.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return ContentEditor::write( $post, $before );
	}
}
