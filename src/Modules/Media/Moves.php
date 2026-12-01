<?php
/**
 * Map of the files renamed.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Security\UploadsPath;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers 301 from the old address of a renamed file to the current one, and only for addresses of the
 * map. Also keeps new uploads from taking the names of files renamed or in quarantine.
 */
class Moves {

	const HOPS = 10;

	/**
	 * Attachment being renamed: its own old names are free for it.
	 *
	 * @var int
	 */
	public static $except = 0;

	/**
	 * Adds changes of name. The name that became free again leaves the map.
	 *
	 * @param int                   $attachment Attachment.
	 * @param array<string, string> $pairs      Old and new paths, relative to uploads.
	 * @return bool
	 */
	public static function add( $attachment, array $pairs ) {
		global $wpdb;
		$done = true;
		foreach ( $pairs as $old => $new ) {
			$old = (string) $old;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->delete( Tables::name( 'moves' ), array( 'old_hash' => sha1( $new ) ) );
			$done = false !== $wpdb->replace(
				Tables::name( 'moves' ),
				array(
					'attachment_id' => $attachment,
					'old_path'      => $old,
					'old_hash'      => sha1( $old ),
					'new_path'      => $new,
					'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				)
			) && $done;
			// phpcs:enable
		}
		return $done;
	}

	/**
	 * Rows of some old paths, as put_back() takes them.
	 *
	 * @param string[] $olds Old paths.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $olds ) {
		global $wpdb;
		$rows = array();
		foreach ( $olds as $old ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT attachment_id, old_path, new_path FROM %i WHERE old_hash = %s', Tables::name( 'moves' ), sha1( $old ) ), ARRAY_A );
			if ( is_array( $row ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Writes again the rows that a change that failed took out.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return void
	 */
	public static function put_back( array $rows ) {
		foreach ( $rows as $row ) {
			self::add( (int) $row['attachment_id'], array( (string) $row['old_path'] => (string) $row['new_path'] ) );
		}
	}

	/**
	 * Takes changes of name out of the map.
	 *
	 * @param string[] $olds Old paths.
	 * @return void
	 */
	public static function remove( array $olds ) {
		global $wpdb;
		foreach ( $olds as $old ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->delete( Tables::name( 'moves' ), array( 'old_hash' => sha1( (string) $old ) ) );
		}
	}

	/**
	 * Where a file is now, or empty.
	 *
	 * @param string $path Path relative to uploads.
	 * @return string
	 */
	public static function target( $path ) {
		global $wpdb;
		$seen = array( $path => true );
		for ( $i = 0; $i < self::HOPS; $i++ ) {
			$hide = $wpdb->suppress_errors();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin, only on a 404 of the uploads folder.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT old_path, new_path FROM %i WHERE old_hash = %s', Tables::name( 'moves' ), sha1( $path ) ), ARRAY_A );
			$wpdb->suppress_errors( $hide );
			if ( ! is_array( $row ) || $row['old_path'] !== $path || isset( $seen[ $row['new_path'] ] ) ) {
				return '';
			}
			$path = (string) $row['new_path'];
			if ( ! is_wp_error( UploadsPath::existing( $path ) ) ) {
				return $path;
			}
			$seen[ $path ] = true;
		}
		return '';
	}

	/**
	 * Hook of template_redirect: an address of uploads that does not exist.
	 *
	 * @return void
	 */
	public static function redirect() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! is_404() || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri     = explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ), 2 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared with the map, never printed.
		$uploads = wp_get_upload_dir();
		$start   = wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
		$path    = rawurldecode( (string) $uri[0] );
		if ( ! is_string( $start ) || '' === $start || 0 !== strpos( $path, trailingslashit( $start ) ) ) {
			return;
		}
		$path = substr( $path, strlen( trailingslashit( $start ) ) );
		if ( '' === $path || strlen( $path ) > 700 ) {
			return;
		}
		$target = self::target( $path );
		if ( '' === $target || $target === $path ) {
			return;
		}
		$host = (string) wp_parse_url( $uploads['baseurl'], PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts   = (array) $hosts;
				$hosts[] = $host;
				return $hosts;
			}
		);
		nocache_headers(); // An undo changes the direction: a redirect kept by a browser or a CDN would become a loop.
		wp_safe_redirect( $uploads['baseurl'] . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $target ) ) ), 301, 'Facilitated Routines' );
		exit;
	}

	/**
	 * Hook of wp_unique_filename: the name of a new upload.
	 *
	 * @param mixed $name      Name chosen.
	 * @param mixed $extension Extension, with the dot.
	 * @param mixed $folder    Folder.
	 * @return mixed
	 */
	public static function reserve( $name, $extension = '', $folder = '' ) {
		if ( ! is_string( $name ) || ! is_string( $folder ) || ! is_string( $extension ) ) {
			return $name;
		}
		$relative = UploadsPath::relative( trailingslashit( $folder ) . 'x' );
		if ( is_wp_error( $relative ) ) {
			return $name;
		}
		$start = Files::folder( $relative );
		$stem  = '' === $extension ? $name : substr( $name, 0, -strlen( $extension ) );
		$taken = self::taken( $start, $stem, self::$except );
		for ( $i = 1; $taken && $i < 1000; $i++ ) {
			$other = $stem . '-r' . $i;
			if ( ! file_exists( trailingslashit( $folder ) . $other . $extension ) && ! self::taken( $start, $other ) ) {
				return $other . $extension;
			}
		}
		return $name;
	}

	/**
	 * Whether a name belongs to a file renamed or in quarantine.
	 *
	 * @param string $folder Folder relative to uploads, with the bar.
	 * @param string $stem   Name without extension.
	 * @param int    $except Attachment whose old names do not count.
	 * @return bool
	 */
	public static function taken( $folder, $stem, $except = 0 ) {
		global $wpdb;
		$key  = Text::key( $stem );
		$like = $wpdb->esc_like( $folder . $stem ) . '%';
		$hide = $wpdb->suppress_errors();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Tables of the plugin.
		$paths = array_merge(
			(array) $wpdb->get_col( $wpdb->prepare( 'SELECT old_path FROM %i WHERE old_path LIKE %s AND attachment_id <> %d LIMIT 5000', Tables::name( 'moves' ), $like, $except ) ),
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT path FROM %i WHERE path LIKE %s AND status IN ( 'held', 'moving' ) LIMIT 5000", Tables::name( 'quarantine' ), $like ) )
		);
		// phpcs:enable
		$wpdb->suppress_errors( $hide );
		foreach ( $paths as $path ) {
			if ( Files::folder( (string) $path ) === $folder && Text::key( wp_basename( (string) $path ) ) === $key ) {
				return true;
			}
		}
		return false;
	}
}
