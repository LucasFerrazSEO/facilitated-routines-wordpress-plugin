<?php
/**
 * Removal of a featured image.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Links\Checker;
use FacilitatedRoutines\Modules\Links\ImageChecker;
use FacilitatedRoutines\Modules\Links\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Featured images whose file answered 404 or 410 on two different days. Asked again before leaving.
 */
class FeaturedOperation extends BrokenImagesOperation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'featured';
	}

	/**
	 * Takes the featured image out of the post, if it is still missing.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		$id    = (int) $item['id'];
		$url   = (string) wp_get_attachment_url( (int) get_post_thumbnail_id( $id ) );
		$found = array_column( $this->rows( $id ), 'url' );
		if ( '' === $url || ! in_array( Url::absolute( $url ), $found, true ) || ! Checker::is_confirmed_missing( ( new ImageChecker( new Checker() ) )->state( $url ) ) ) {
			return new \WP_Error( 'faciro_not_broken', __( 'The featured image could not be confirmed as missing. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		delete_post_thumbnail( $id );
		return true;
	}

	/**
	 * The value that stays.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string
	 */
	public function expected( array $item ) {
		unset( $item );
		return '0';
	}

	/**
	 * Kinds of address.
	 *
	 * @return string[]
	 */
	protected function kinds() {
		return array( 'featured' );
	}

	/**
	 * Featured image of the post.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		if ( ! get_post( (int) $item['id'] ) ) {
			return new \WP_Error( 'faciro_gone', __( 'The post no longer exists.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return (string) (int) get_post_thumbnail_id( (int) $item['id'] );
	}

	/**
	 * Puts the image back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Attachment.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		// set_post_thumbnail() refuses an image without a file, and that is the case here.
		update_post_meta( (int) $item['id'], '_thumbnail_id', (int) $before );
		return $this->snapshot( $item ) === (string) (int) $before ? true : new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 500 ) );
	}
}
