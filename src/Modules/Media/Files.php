<?php
/**
 * Files of an attachment.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Security\UploadsPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The main file, the original, the sizes, the versions in other formats and the copies of the editor.
 */
class Files {

	/**
	 * Paths relative to uploads, the main one first. Empty when the attachment has no file here.
	 *
	 * @param int        $id   Attachment.
	 * @param mixed|null $meta Metadata, when it is not stored yet.
	 * @return string[]
	 */
	public static function of( $id, $meta = null ) {
		$main = get_post_meta( $id, '_wp_attached_file', true );
		if ( ! is_string( $main ) || '' === $main ) {
			return array();
		}
		if ( wp_is_stream( $main ) ) {
			return array();
		}
		if ( path_is_absolute( $main ) ) {
			$main = UploadsPath::relative( $main );
			if ( is_wp_error( $main ) ) {
				return array();
			}
		}
		$meta   = null === $meta ? get_post_meta( $id, '_wp_attachment_metadata', true ) : $meta;
		$backup = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		$names  = array();
		$parts  = array();
		if ( is_array( $meta ) ) {
			if ( isset( $meta['original_image'] ) ) {
				$names[] = $meta['original_image'];
			}
			$parts[] = array( 'sources' => isset( $meta['sources'] ) ? $meta['sources'] : array() );
			if ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
				$parts = array_merge( $parts, array_values( $meta['sizes'] ) );
			}
		}
		if ( is_array( $backup ) ) {
			$parts = array_merge( $parts, array_values( $backup ) );
		}
		foreach ( $parts as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			$names[] = isset( $part['file'] ) ? $part['file'] : '';
			foreach ( isset( $part['sources'] ) && is_array( $part['sources'] ) ? $part['sources'] : array() as $source ) {
				$names[] = is_array( $source ) && isset( $source['file'] ) ? $source['file'] : '';
			}
		}
		$folder = self::folder( $main );
		$out    = array( $main => true );
		foreach ( $names as $name ) {
			if ( is_string( $name ) && '' !== $name && wp_basename( $name ) === $name && 0 === validate_file( $name ) ) {
				$out[ $folder . $name ] = true;
			}
		}
		return array_map( 'strval', array_keys( $out ) );
	}

	/**
	 * Folder of a path, with the bar at the end, or empty.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function folder( $path ) {
		$folder = dirname( $path );
		return '.' === $folder || '' === $folder ? '' : $folder . '/';
	}

	/**
	 * Moves a file inside uploads without ever replacing another one.
	 *
	 * @param string $from Path relative to uploads.
	 * @param string $to   Path relative to uploads.
	 * @return true|\WP_Error
	 */
	public static function move( $from, $to ) {
		$origin = UploadsPath::existing( $from );
		$target = UploadsPath::free( $to );
		if ( is_wp_error( $origin ) ) {
			return $origin;
		}
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$error = new \WP_Error( 'faciro_move', __( 'The file could not be moved. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), dirname( $target ) ) ) {
			return $error;
		}
		// Reserving the name first: mode x fails when the file exists, even if it appeared just now.
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions -- Atomic operations that WP_Filesystem does not have; the method was checked above.
		$reserved = @fopen( $target, 'x' );
		if ( ! $reserved ) {
			return $error;
		}
		fclose( $reserved );
		if ( ! @rename( $origin, $target ) ) {
			clearstatcache();
			if ( is_file( $origin ) && 0 === (int) filesize( $target ) ) {
				@unlink( $target ); // The empty file made here.
			}
			return $error;
		}
		// phpcs:enable
		clearstatcache();
		return is_file( $target ) ? true : $error;
	}

	/**
	 * Whether an attachment may be handled: an image, with its main file here and readable.
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	public static function has_main( $id ) {
		$files = self::of( $id );
		return $files && ! is_wp_error( UploadsPath::existing( $files[0] ) );
	}

	/**
	 * Fingerprint of each file; empty for the ones that are not there.
	 *
	 * @param string[] $files Paths.
	 * @return array<string, string>
	 */
	public static function prints( array $files ) {
		$out = array();
		foreach ( $files as $file ) {
			$path         = UploadsPath::existing( $file );
			$out[ $file ] = is_wp_error( $path ) ? '' : (string) hash_file( 'sha256', $path );
		}
		return $out;
	}
}
