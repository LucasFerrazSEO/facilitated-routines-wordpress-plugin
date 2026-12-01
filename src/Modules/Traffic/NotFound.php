<?php
/**
 * Addresses that do not exist.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Traffic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts the pages answered with 404, by path and day. The address of the visitor, the browser, the
 * referring page and the query string are not stored.
 */
class NotFound {

	const OPTION = 'faciro_404_monitor_enabled';

	/**
	 * Files that are not pages. Their absence is the subject of the image and link checks.
	 */
	const FILES = array( 'css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'pdf', 'zip' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( (int) get_option( self::OPTION, 0 ) ) {
			add_action( 'template_redirect', array( $this, 'record' ), PHP_INT_MAX );
		}
	}

	/**
	 * Records the request, after whoever redirects or answers in its place.
	 *
	 * @return void
	 */
	public function record() {
		if ( ! is_404() || 404 !== http_response_code() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! in_array( $method, array( 'get', 'head' ), true ) ) {
			return;
		}
		try {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Path::clean() is what makes it safe to store; nothing is printed here.
			$path = Path::clean( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' );
			if ( ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::FILES, true ) ) {
				Hits::add( Hits::NOT_FOUND, '', $path );
			}
		} catch ( \Error $error ) {
			return; // A class it depends on is missing.
		}
	}
}
