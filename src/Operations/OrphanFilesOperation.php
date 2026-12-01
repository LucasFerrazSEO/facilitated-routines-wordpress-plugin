<?php
/**
 * Files of uploads that no attachment knows.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Media\Files;
use FacilitatedRoutines\Modules\Media\Index;
use FacilitatedRoutines\Modules\Media\Support;
use FacilitatedRoutines\Modules\Media\Text;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Security\UploadsPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only two kinds: the .webp next to a JPEG or PNG of the library (older versions of this plugin made
 * them) and sizes that the attachment no longer has. Nothing starts selected.
 */
class OrphanFilesOperation extends Operation {

	const FOLDERS = 400;

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'orphan_files';
	}

	/**
	 * Permission to delete the attachment the file came from.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( 'delete_post', (int) $item['id'] );
	}

	/**
	 * Updates the index, and then one folder of attachments at a time.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param mixed                $cursor Cursor.
	 * @param int                  $limit  Limit.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}|\WP_Error
	 */
	public function scan( array $args, $cursor, $limit ) {
		unset( $args, $limit );
		$out = array(
			'items'  => array(),
			'cursor' => $cursor,
			'done'   => false,
		);
		if ( ! is_array( $cursor ) || ! isset( $cursor['folder'] ) ) {
			$next = Index::advance( $cursor, microtime( true ) + 5 );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$out['cursor'] = null === $next ? array( 'folder' => 0 ) : $next;
			return $out;
		}
		$folders = self::folders();
		$number  = (int) $cursor['folder'];
		$end     = microtime( true ) + 5;
		while ( isset( $folders[ $number ] ) ) {
			$out['items'] = array_merge( $out['items'], self::of_folder( $folders[ $number ] ) );
			++$number;
			if ( microtime( true ) >= $end ) {
				break;
			}
		}
		$out['cursor'] = array( 'folder' => $number );
		$out['done']   = ! isset( $folders[ $number ] );
		return $out;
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
		if ( is_wp_error( $path ) ) {
			return 'faciro_no_file' === $path->get_error_code() ? '' : $path;
		}
		return (string) hash_file( 'sha256', $path );
	}

	/**
	 * Checks again and sends it to the quarantine.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<string, int>|\WP_Error
	 */
	public function apply( array $item ) {
		$key     = (string) $item['key'];
		$reasons = Support::reasons();
		$fresh   = $reasons ? true : Index::refresh();
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$reasons = $reasons ? $reasons : Index::problems();
		if ( ! $reasons && 'webp' === strtolower( pathinfo( $key, PATHINFO_EXTENSION ) ) && Support::webp_is_served() ) {
			$reasons = array( __( 'Another plugin or a rule of the server may be serving the WebP files.', 'facilitated-routines' ) );
		}
		if ( $reasons ) {
			return new \WP_Error( 'faciro_list_only', $reasons[0], array( 'status' => 409 ) );
		}
		foreach ( self::of_folder( Files::folder( $key ) ) as $found ) {
			if ( $found['key'] === $key ) {
				$done = Quarantine::store( $key, get_current_user_id(), (int) $item['id'], true );
				return is_wp_error( $done ) ? $done : array( 'quarantine_id' => $done );
			}
		}
		return new \WP_Error( 'faciro_in_use', __( 'The file is in use, or it belongs to an attachment.', 'facilitated-routines' ), array( 'status' => 409 ) );
	}

	/**
	 * Puts it back.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Fingerprint.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		unset( $before );
		return Quarantine::restore( (int) $item['quarantine'] );
	}

	/**
	 * Folders with attachments.
	 *
	 * @return string[]
	 */
	private static function folders() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		$found = (array) $wpdb->get_col( "SELECT DISTINCT IF( LOCATE( '/', meta_value ) = 0, '', SUBSTRING( meta_value, 1, CHAR_LENGTH( meta_value ) - CHAR_LENGTH( SUBSTRING_INDEX( meta_value, '/', -1 ) ) ) ) AS folder FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' ORDER BY folder" );
		$out   = array();
		foreach ( $found as $folder ) {
			if ( '' === $folder || ( '/' !== $folder[0] && false === strpos( $folder, ':' ) ) ) {
				$out[] = (string) $folder;
			}
		}
		return $out;
	}

	/**
	 * Orphans of a folder.
	 *
	 * @param string $folder Folder, with the bar.
	 * @return array<int, array<string, mixed>>
	 */
	private static function of_folder( $folder ) {
		global $wpdb;
		$any  = UploadsPath::existing( $folder . 'x' );
		$base = UploadsPath::base();
		if ( is_wp_error( $base ) || ( is_wp_error( $any ) && 'faciro_no_file' !== $any->get_error_code() ) ) {
			return array();
		}
		$list = @scandir( $base . '/' . $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A folder that cannot be read has nothing to list.
		if ( false === $list ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		$ids    = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s AND meta_value NOT LIKE %s", $wpdb->esc_like( $folder ) . '%', $wpdb->esc_like( $folder ) . '%/%' ) ) );
		$known  = array();
		$owners = array();
		foreach ( $ids as $number => $id ) {
			if ( 0 === $number % 500 ) {
				// By parts: a folder may have the whole library.
				foreach ( $number ? array_slice( $ids, $number - 500, 500 ) : array() as $seen ) {
					wp_cache_delete( $seen, 'post_meta' );
				}
				update_meta_cache( 'post', array_slice( $ids, $number, 500 ) );
			}
			foreach ( Files::of( $id ) as $file ) {
				$known[ strtolower( wp_basename( $file ) ) ]                                   = $id;
				$owners[ strtolower( pathinfo( wp_basename( $file ), PATHINFO_FILENAME ) ) ][] = array( $id, strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) );
			}
		}
		$found = array();
		foreach ( $list as $name ) {
			$low = strtolower( $name );
			if ( isset( $known[ $low ] ) || strlen( $folder . $name ) > 191 || ! Text::is_plain( $name ) ) {
				continue;
			}
			$stem  = pathinfo( $low, PATHINFO_FILENAME );
			$ext   = pathinfo( $low, PATHINFO_EXTENSION );
			$owner = 0;
			$kind  = '';
			if ( 'webp' === $ext && isset( $owners[ $stem ] ) ) {
				foreach ( $owners[ $stem ] as $one ) {
					if ( in_array( $one[1], array( 'jpg', 'jpeg', 'png' ), true ) ) {
						$owner = $one[0];
						$kind  = __( 'WebP next to a file of the library, unknown to it. A rule of the server or a CDN may serve it: check before.', 'facilitated-routines' );
					}
				}
			} elseif ( in_array( $ext, Text::EXTENSIONS, true ) && preg_match( '/^(.+)-\d+x\d+$/', $stem, $match ) ) {
				foreach ( array( $match[1], $match[1] . '-scaled' ) as $main ) {
					foreach ( isset( $owners[ $main ] ) ? $owners[ $main ] : array() as $one ) {
						if ( ! $owner && $one[1] === $ext ) {
							$owner = $one[0];
							$kind  = __( 'Size that the image no longer has. A theme that makes sizes when the page opens may use it: check before.', 'facilitated-routines' );
						}
					}
				}
			}
			$path = $base . '/' . $folder . $name;
			if ( $owner && is_file( $path ) && ! is_link( $path ) ) {
				$found[ $low ] = array( $name, $owner, $kind );
			}
		}
		$used = array();
		foreach ( $found ? Index::find( 'n', array_map( 'strval', array_keys( $found ) ) ) : array() as $row ) {
			$used[ strtolower( $row['ref'] ) ] = true;
		}
		$out = array();
		foreach ( array_diff_key( $found, $used ) as $one ) {
			$out[] = array(
				'type'      => 'file',
				'id'        => $one[1],
				'key'       => $folder . $one[0],
				'label'     => $one[0],
				'reason'    => $one[2],
				'certainty' => self::UNCERTAIN,
				'before'    => $folder . $one[0],
				'after'     => __( 'quarantine', 'facilitated-routines' ),
			);
		}
		return $out;
	}
}
