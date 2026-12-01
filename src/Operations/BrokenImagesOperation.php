<?php
/**
 * Removal of broken images, with a plan.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Links\Checker;
use FacilitatedRoutines\Modules\Links\ContentEditor;
use FacilitatedRoutines\Modules\Links\ImageChecker;
use FacilitatedRoutines\Modules\Links\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only images answered with 404 or 410 on two different days. Before leaving, every address of the
 * image is asked again: a time limit or any other doubt keeps it.
 */
class BrokenImagesOperation extends BrokenLinksOperation {

	const SECONDS = 20;

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'broken_images';
	}

	/**
	 * Kinds of address.
	 *
	 * @return string[]
	 */
	protected function kinds() {
		return array( 'image' );
	}

	/**
	 * States that allow the removal.
	 *
	 * @return string[]
	 */
	protected function states() {
		return array( Checker::NOT_FOUND, Checker::GONE );
	}

	/**
	 * The content without the images.
	 *
	 * @param \WP_Post $post Post.
	 * @param string[] $urls Absolute addresses.
	 * @return string
	 */
	protected function without( $post, array $urls ) {
		$images = new ImageChecker( new Checker() );
		$limit  = microtime( true ) + self::SECONDS;
		return ContentEditor::remove_images(
			$post->post_content,
			static function ( $image ) use ( $images, $urls, $limit ) {
				return in_array( Url::absolute( $image['src'] ), $urls, true ) && microtime( true ) < $limit && $images->is_missing( $image );
			}
		)['content'];
	}
}
