<?php
/**
 * Paths inside the uploads folder.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A path relative to uploads only becomes a full path when it stays there and no part of it, from
 * uploads on, is a symbolic link.
 */
class UploadsPath {

	/**
	 * The uploads folder, resolved.
	 *
	 * @return string|\WP_Error
	 */
	public static function base() {
		$uploads = wp_get_upload_dir();
		$base    = empty( $uploads['error'] ) && ! wp_is_stream( $uploads['basedir'] ) ? realpath( $uploads['basedir'] ) : false;
		if ( false === $base || ! is_dir( $base ) || '/' === wp_normalize_path( $base ) ) {
			return new \WP_Error( 'faciro_uploads', __( 'The uploads folder is not on this server or cannot be read. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return untrailingslashit( wp_normalize_path( $base ) );
	}

	/**
	 * Full path of a file that exists.
	 *
	 * @param string $relative Path relative to uploads.
	 * @return string|\WP_Error
	 */
	public static function existing( $relative ) {
		$path = self::resolve( $relative );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( ! is_file( $path ) ) {
			return new \WP_Error( 'faciro_no_file', __( 'The file does not exist.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		return $path;
	}

	/**
	 * Full path of a place where there is nothing.
	 *
	 * @param string $relative Path relative to uploads.
	 * @return string|\WP_Error
	 */
	public static function free( $relative ) {
		$path = self::resolve( $relative );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( file_exists( $path ) ) {
			return new \WP_Error( 'faciro_occupied', __( 'There is another file in that place.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return $path;
	}

	/**
	 * Path relative to uploads, or an error when it is out.
	 *
	 * @param string $path Full path.
	 * @return string|\WP_Error
	 */
	public static function relative( $path ) {
		$base    = self::base();
		$uploads = wp_get_upload_dir();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$path = wp_normalize_path( $path );
		foreach ( array( $base, untrailingslashit( wp_normalize_path( $uploads['basedir'] ) ) ) as $start ) {
			if ( 0 === strpos( $path, $start . '/' ) ) {
				return substr( $path, strlen( $start ) + 1 );
			}
		}
		return self::refused();
	}

	/**
	 * Joins and checks, part by part.
	 *
	 * @param mixed $relative Path relative to uploads.
	 * @return string|\WP_Error
	 */
	private static function resolve( $relative ) {
		$base = self::base();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		if ( ! is_string( $relative ) || '' === $relative || strlen( $relative ) > 700 || preg_match( '/[\x00-\x1f\\\\:]/', $relative ) || '/' === $relative[0] ) {
			return self::refused();
		}
		$path = $base;
		foreach ( explode( '/', $relative ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part || rtrim( $part, '. ' ) !== $part ) {
				return self::refused();
			}
			$path .= '/' . $part;
			if ( is_link( $path ) ) {
				return self::refused();
			}
		}
		// Junctions and other kinds of link that is_link() does not see.
		$parent = realpath( dirname( $path ) );
		if ( false !== $parent && 0 !== strpos( wp_normalize_path( $parent ) . '/', $base . '/' ) ) {
			return self::refused();
		}
		return $path;
	}

	/**
	 * Refusal.
	 *
	 * @return \WP_Error
	 */
	private static function refused() {
		return new \WP_Error( 'faciro_path', __( 'This path is not accepted.', 'facilitated-routines' ), array( 'status' => 400 ) );
	}
}
