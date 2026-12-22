<?php
/**
 * Small questions about other addresses of this site, asked once in each run.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Modules\Links\Url;
use FacilitatedRoutines\Modules\Updates\Pages;
use FacilitatedRoutines\Modules\Updates\Reader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The canonical of many pages may be the same address, and the image of sharing usually is.
 */
class Probe {

	const KEPT    = 300;
	const SECONDS = 4;

	/**
	 * Answers already known: status and place of the redirect, by address.
	 *
	 * @var array<string, array{0: int, 1: string}>
	 */
	private $seen;

	/**
	 * Takes the answers of the previous steps.
	 *
	 * @param array<string, array{0: int, 1: string}> $seen Answers.
	 */
	public function __construct( array $seen = array() ) {
		$this->seen = $seen;
	}

	/**
	 * Answers, to keep between steps.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	public function seen() {
		return array_slice( $this->seen, -self::KEPT, null, true );
	}

	/**
	 * Whether an address may be asked: this host, on the port of the site, and a page or an image, never something that acts.
	 *
	 * @param string $url    Address.
	 * @param string $method GET or HEAD.
	 * @return bool
	 */
	private static function is_askable( $url, $method ) {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || ! isset( $parts['host'] ) || ! Url::is_internal( $url ) || isset( $parts['user'] ) || ( isset( $parts['port'] ) && ( ! isset( $home['port'] ) || $home['port'] !== $parts['port'] ) ) ) {
			return false;
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		if ( 'HEAD' === $method ) {
			return 1 === preg_match( '/\.(jpe?g|png|gif|webp|avif|svg)$/i', $path );
		}
		// The same page with http or www is asked too: a canonical with them usually redirects, and that is what is wrong in it.
		return '' !== Pages::own( $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
	}

	/**
	 * Whether an answer says nothing about the address.
	 *
	 * @param int $status Status.
	 * @return bool
	 */
	public static function is_unknown( $status ) {
		return $status < 200 || $status >= 500 || in_array( $status, array( 401, 403, 429 ), true );
	}

	/**
	 * Status of an address of this site. Zero when it is not known, and for other sites, which are never asked.
	 *
	 * @param string $url    Address.
	 * @param string $method GET or HEAD.
	 * @return array{0: int, 1: string} Status and place of the redirect.
	 */
	public function status( $url, $method = 'GET' ) {
		$url = Url::absolute( $url );
		$key = md5( $method . $url );
		if ( ! isset( $this->seen[ $key ] ) ) {
			$row                = self::is_askable( $url, $method ) ? Reader::fetch( $url, $method, self::SECONDS )['row'] : null;
			$this->seen[ $key ] = $row ? array( $row['status'], $row['location'] ) : array( 0, '' );
		}
		return $this->seen[ $key ];
	}

	/**
	 * Width of an image: 0 when it does not exist, null when the width is not known, false when the site did not answer about it.
	 *
	 * @param string $url      Image.
	 * @param int    $declared Width the page declares.
	 * @return int|false|null
	 */
	public function width( $url, $declared ) {
		$uploads = wp_get_upload_dir();
		$bare    = (string) preg_replace( '#^https?:#i', '', explode( '?', $url, 2 )[0] );
		$base    = (string) preg_replace( '#^https?:#i', '', trailingslashit( $uploads['baseurl'] ) );
		$path    = 0 === strpos( $bare, $base ) ? rawurldecode( substr( $bare, strlen( $base ) ) ) : '';
		if ( '' !== $path && false === strpos( $path, "\0" ) ) {
			$root = realpath( $uploads['basedir'] );
			$file = realpath( trailingslashit( $uploads['basedir'] ) . $path );
			if ( $root && $file && 0 === strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( $root ) ) ) && is_file( $file ) ) {
				$size = wp_getimagesize( $file );
				return is_array( $size ) && $size[0] > 1 ? (int) $size[0] : ( $declared > 0 ? $declared : null );
			}
		}
		if ( self::is_askable( Url::absolute( $url ), 'HEAD' ) ) {
			$status = $this->status( $url, 'HEAD' )[0];
			if ( in_array( $status, array( 404, 410 ), true ) ) {
				return 0;
			}
			if ( self::is_unknown( $status ) ) {
				return false;
			}
		}
		return $declared > 0 ? $declared : null;
	}
}
