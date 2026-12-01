<?php
/**
 * Records AI agents and visits sent by AI sites.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Bots;

use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Modules\Traffic\Path;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts by day the page, the platform or the name of the agent and the result of the check. No address
 * of the visitor, query string, raw user agent or referrer is stored.
 */
class Recorder {

	const OPTION = 'faciro_ia_track_enabled';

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
	 * Records the request of a page.
	 *
	 * @return void
	 */
	public function record() {
		if ( ! $this->is_page() ) {
			return;
		}
		try {
			$found = Detector::detect(
				array(
					'ua'      => $this->server( 'HTTP_USER_AGENT' ),
					'referer' => $this->server( 'HTTP_REFERER' ),
					'utm'     => $this->utm(),
					'ip'      => $this->server( 'REMOTE_ADDR' ),
					'proxied' => $this->is_proxied(),
				)
			);
			if ( $found ) {
				$bot = 'bot' === $found['type'];
				Hits::add( $bot ? Hits::BOT . $found['verified'] : Hits::HUMAN, $bot ? $found['agent'] : $found['platform'], $this->page() );
			}
		} catch ( \Error $error ) {
			return; // A class it depends on is missing.
		}
	}

	/**
	 * Whether the request is a page opened with GET.
	 *
	 * @return bool
	 */
	private function is_page() {
		if ( 'GET' !== $this->server( 'REQUEST_METHOD' ) || is_404() || is_feed() || is_trackback() || is_robots() || is_favicon() || is_embed() || is_preview() || is_customize_preview() || get_query_var( 'sitemap' ) || get_query_var( 'faciro_sitemap' ) ) {
			return false;
		}
		$code = http_response_code();
		if ( is_int( $code ) && 200 !== $code ) {
			return false;
		}
		$dest = $this->server( 'HTTP_SEC_FETCH_DEST' );
		return ( '' === $dest || 'document' === $dest ) && false === stripos( $this->server( 'HTTP_SEC_PURPOSE' ) . $this->server( 'HTTP_PURPOSE' ) . $this->server( 'HTTP_X_MOZ' ), 'prefetch' );
	}

	/**
	 * Path of the page, built by the site and without the query string of the visitor.
	 *
	 * @return string
	 */
	private function page() {
		if ( is_search() ) {
			$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			return is_string( $home ) ? $home : '/'; // The words searched are of the visitor.
		}
		$url = is_singular() ? get_permalink( get_queried_object_id() ) : '';
		if ( is_string( $url ) && '' !== $url ) {
			$part = wp_parse_url( $url );
			$path = rawurldecode( isset( $part['path'] ) ? $part['path'] : '/' ) . ( isset( $part['query'] ) ? '?' . $part['query'] : '' );
			return mb_substr( wp_check_invalid_utf8( $path, true ), 0, Path::CHARS );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Path::clean() is what makes it safe to store.
		return Path::clean( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' );
	}

	/**
	 * Value of utm_source, only compared.
	 *
	 * @return string
	 */
	private function utm() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public visit, read only.
		return isset( $_GET['utm_source'] ) && is_string( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : '';
	}

	/**
	 * Whether a proxy or CDN announces itself. Only the names of the headers are
	 * read: their values can be forged and are never used as an address.
	 *
	 * @return bool
	 */
	private function is_proxied() {
		return (bool) preg_grep( '/^HTTP_(X_FORWARDED_|FORWARDED$|VIA$|X_REAL_|CF_|TRUE_CLIENT|FASTLY_|X_VARNISH|X_SUCURI|X_CLUSTER_)/', array_keys( $_SERVER ) );
	}

	/**
	 * Value sent by the server.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private function server( $key ) {
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
	}
}
