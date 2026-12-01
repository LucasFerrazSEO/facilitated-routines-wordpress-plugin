<?php
/**
 * Files taken out of use, with a way back.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The file goes to a folder with an unpredictable name, as an unpredictable name without an
 * extension of its own, where the server is told not to serve nor run anything. It leaves by
 * restoration, or after the term and a notice an administrator had the chance to see.
 *
 * Status: moving, held, restored, purged and lost. A copy made before a change of the file has the
 * status copy: it is of the plugin, and leaves at the end of the term without a notice.
 */
class Quarantine {

	const DIR  = 'faciro_quarantine_dir';
	const DAYS = 7;

	/**
	 * Takes a file out of use.
	 *
	 * @param string $relative      Path relative to uploads.
	 * @param int    $user_id       User.
	 * @param int    $attachment_id Attachment, when there is one.
	 * @param bool   $keep          Whether the file never expires: it only leaves by restoration.
	 * @return int|\WP_Error Id.
	 */
	public static function store( $relative, $user_id, $attachment_id = 0, $keep = false ) {
		global $wpdb;
		$path = UploadsPath::existing( $relative );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$folder = self::folder( true );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		if ( 0 === strpos( $path, $folder . '/' ) || wp_normalize_path( (string) realpath( $path ) ) !== $path ) {
			return new \WP_Error( 'faciro_path', __( 'This path is not accepted.', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		$hash = hash_file( 'sha256', $path );
		if ( false === $hash ) {
			return new \WP_Error( 'faciro_unreadable', __( 'The file cannot be read. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$token = bin2hex( random_bytes( 24 ) );
		$now   = time();
		$row   = array(
			'token'         => $token,
			'path'          => $relative,
			'size'          => (int) filesize( $path ),
			'hash'          => $hash,
			'attachment_id' => $attachment_id,
			'user_id'       => $user_id,
			'status'        => 'moving',
			'created_at'    => gmdate( 'Y-m-d H:i:s', $now ),
			'changed_at'    => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'    => $keep ? '9999-12-31 00:00:00' : gmdate( 'Y-m-d H:i:s', $now + DAY_IN_SECONDS * (int) Repository::get( 'quarantine_days' ) ),
		);
		$hide  = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Table of the plugin.
		$added = $wpdb->insert( Tables::name( 'quarantine' ), $row );
		$id    = (int) $wpdb->insert_id;
		$wpdb->suppress_errors( $hide );
		if ( ! $added ) {
			return new \WP_Error( 'faciro_quarantine', __( 'The quarantine could not be written. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		if ( ! self::move( $path, $folder . '/' . $token, $hash ) ) {
			self::set( $id, 'lost' );
			self::repair( $id );
			return new \WP_Error( 'faciro_move', __( 'The file could not be moved. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		self::set( $id, 'held' );
		return $id;
	}

	/**
	 * Keeps a copy of a file that stays in use.
	 *
	 * @param string $relative      Path relative to uploads.
	 * @param int    $user_id       User.
	 * @param int    $attachment_id Attachment.
	 * @return int|\WP_Error Id.
	 */
	public static function keep_copy( $relative, $user_id, $attachment_id = 0 ) {
		global $wpdb;
		$path = UploadsPath::existing( $relative );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$folder = self::folder( true );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$files = self::filesystem();
		$hash  = hash_file( 'sha256', $path );
		$token = bin2hex( random_bytes( 24 ) );
		$error = new \WP_Error( 'faciro_copy', __( 'A copy of the file could not be kept. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		if ( ! $files || false === $hash ) {
			return $error;
		}
		$hide = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Table of the plugin.
		$added = $wpdb->insert(
			Tables::name( 'quarantine' ),
			array(
				'token'         => $token,
				'path'          => $relative,
				'size'          => (int) filesize( $path ),
				'hash'          => $hash,
				'attachment_id' => $attachment_id,
				'user_id'       => $user_id,
				'status'        => 'moving',
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				'changed_at'    => gmdate( 'Y-m-d H:i:s' ),
				'expires_at'    => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * (int) Repository::get( 'journal_days' ) ),
			)
		);
		$id    = (int) $wpdb->insert_id;
		$wpdb->suppress_errors( $hide );
		if ( ! $added ) {
			return $error;
		}
		$held = $folder . '/' . $token;
		$time = filemtime( $path );
		if ( ! $files->copy( $path, $held, false ) || hash_file( 'sha256', $held ) !== $hash ) {
			self::set( $id, 'copy' );
			self::drop_copy( $id );
			return $error;
		}
		if ( $time ) {
			$files->touch( $held, $time );
		}
		self::set( $id, 'copy' );
		return $id;
	}

	/**
	 * Puts a copy over the file it was made from.
	 *
	 * @param int $id Copy.
	 * @return true|\WP_Error
	 */
	public static function restore_copy( $id ) {
		$row = self::find( $id );
		if ( ! $row || 'copy' !== $row['status'] ) {
			return new \WP_Error( 'faciro_not_found', __( 'This file is not in the quarantine.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		$folder = self::folder( false );
		$path   = UploadsPath::existing( $row['path'] );
		$files  = self::filesystem();
		if ( is_wp_error( $folder ) || is_wp_error( $path ) ) {
			return is_wp_error( $folder ) ? $folder : $path;
		}
		$held = $folder . '/' . $row['token'];
		if ( ! $files || ! is_file( $held ) || is_link( $held ) || hash_file( 'sha256', $held ) !== $row['hash'] ) {
			return new \WP_Error( 'faciro_altered', __( 'The file in the quarantine is missing or was altered.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$mode  = $files->getchmod( $path );
		$draft = dirname( $path ) . '/.' . $row['token'] . '.tmp';
		$done  = $files->copy( $held, $draft, false ) && hash_file( 'sha256', $draft ) === $row['hash'];
		if ( $done ) {
			$files->chmod( $draft, octdec( $mode ) );
			$files->touch( $draft, (int) filemtime( $held ) );
			$done = rename( $draft, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic change of the content; the method was checked above.
		}
		clearstatcache();
		if ( is_file( $draft ) ) {
			wp_delete_file( $draft );
		}
		if ( ! $done ) {
			return new \WP_Error( 'faciro_move', __( 'The file could not be moved. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		self::drop_copy( $id );
		return true;
	}

	/**
	 * Deletes a copy made here.
	 *
	 * @param int $id Copy.
	 * @return void
	 */
	public static function drop_copy( $id ) {
		$row    = self::find( $id );
		$folder = self::folder( false );
		if ( ! $row || 'copy' !== $row['status'] || is_wp_error( $folder ) ) {
			return;
		}
		$held = $folder . '/' . $row['token'];
		if ( is_file( $held ) ) {
			wp_delete_file( $held );
		}
		clearstatcache( true, $held );
		if ( ! file_exists( $held ) ) {
			self::set( $id, 'purged' );
		}
	}

	/**
	 * Copies, all of them or the ones whose term ended.
	 *
	 * @param bool $all   Whether all.
	 * @param int  $limit Copies of this call.
	 * @return int
	 */
	private static function drop_copies( $all, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'copy' AND expires_at < %s ORDER BY id LIMIT %d", Tables::name( 'quarantine' ), $all ? '9999-12-31' : gmdate( 'Y-m-d H:i:s' ), $limit ) );
		foreach ( $ids as $id ) {
			self::drop_copy( (int) $id );
		}
		return count( $ids );
	}

	/**
	 * Puts a file back where it was, identical.
	 *
	 * @param int $id File.
	 * @return true|\WP_Error
	 */
	public static function restore( $id ) {
		$row = self::find( $id );
		if ( ! $row || 'held' !== $row['status'] ) {
			return new \WP_Error( 'faciro_not_found', __( 'This file is not in the quarantine.', 'facilitated-routines' ), array( 'status' => 404 ) );
		}
		$folder = self::folder( false );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$held = $folder . '/' . $row['token'];
		if ( ! is_file( $held ) || is_link( $held ) || hash_file( 'sha256', $held ) !== $row['hash'] ) {
			return new \WP_Error( 'faciro_altered', __( 'The file in the quarantine is missing or was altered.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$path = UploadsPath::free( $row['path'] );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( ! wp_mkdir_p( dirname( $path ) ) ) {
			return new \WP_Error( 'faciro_move', __( 'The folder of the file could not be created.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		if ( ! self::claim( $id, 'held', 'moving' ) ) {
			return new \WP_Error( 'faciro_locked', __( 'This file is already being restored.', 'facilitated-routines' ), array( 'status' => 423 ) );
		}
		if ( ! self::move( $held, $path, $row['hash'] ) ) {
			self::repair( $id );
			return new \WP_Error( 'faciro_move', __( 'The file could not be moved. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		self::set( $id, 'restored' );
		return true;
	}

	/**
	 * Bytes of a file held, checked against the fingerprint of when it entered.
	 *
	 * @param array<string, mixed> $row Row.
	 * @param int                  $max Bytes at most.
	 * @return string|\WP_Error
	 */
	public static function read( array $row, $max ) {
		$folder = self::folder( false );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$altered = new \WP_Error( 'faciro_altered', __( 'The file in the quarantine is missing or was altered.', 'facilitated-routines' ), array( 'status' => 409 ) );
		$held    = $folder . '/' . $row['token'];
		if ( ! preg_match( '/^[a-f0-9]{48}$/', (string) $row['token'] ) || ! is_file( $held ) || is_link( $held ) || (int) filesize( $held ) > $max ) {
			return $altered;
		}
		$bytes = file_get_contents( $held, false, null, 0, $max + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		return is_string( $bytes ) && hash( 'sha256', $bytes ) === $row['hash'] ? $bytes : $altered;
	}

	/**
	 * One file.
	 *
	 * @param int $id File.
	 * @return array<string, mixed>|null
	 */
	public static function find( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::name( 'quarantine' ), $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Files held, newest first. The name in the quarantine is never shown.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Files.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function held( $page = 1, $per_page = 20 ) {
		global $wpdb;
		$per_page = max( 1, min( 100, $per_page ) );
		$table    = Tables::name( 'quarantine' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'held'", $table ) );
		$items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, path, size, attachment_id, user_id, created_at, expires_at FROM %i WHERE status = 'held' ORDER BY id DESC LIMIT %d OFFSET %d", $table, $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Files held that expire in the next days.
	 *
	 * @param int $days Days.
	 * @return int
	 */
	public static function expiring( $days = self::DAYS ) {
		global $wpdb;
		$hide = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'held' AND expires_at < %s", Tables::name( 'quarantine' ), gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) ) );
		$wpdb->suppress_errors( $hide );
		return $count;
	}

	/**
	 * Records, in each file about to expire, the first time the notice was shown.
	 *
	 * @return void
	 */
	public static function notice_shown() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET notified_at = %s WHERE status = 'held' AND notified_at IS NULL AND expires_at < %s", Tables::name( 'quarantine' ), gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s', time() + self::DAYS * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Deletes files whose term ended and that were in the notice for a week. Without the notice nothing is deleted.
	 *
	 * @param int $limit Files of this call.
	 * @return int
	 */
	public static function purge( $limit = 50 ) {
		global $wpdb;
		$folder = self::folder( false );
		if ( is_wp_error( $folder ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, token FROM %i WHERE status = 'held' AND expires_at < %s AND notified_at < %s ORDER BY id LIMIT %d", Tables::name( 'quarantine' ), gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ), $limit ), ARRAY_A );
		$count = 0;
		self::drop_copies( false, $limit );
		foreach ( $rows as $row ) {
			if ( ! self::claim( (int) $row['id'], 'held', 'purging' ) ) {
				continue;
			}
			$file = $folder . '/' . $row['token'];
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
			clearstatcache( true, $file );
			if ( file_exists( $file ) ) {
				self::set( (int) $row['id'], 'held' );
				continue;
			}
			self::set( (int) $row['id'], 'purged' );
			++$count;
		}
		return $count;
	}

	/**
	 * Solves moves that were interrupted: the row says where the file is.
	 *
	 * @param int $only One file, or every one that was interrupted.
	 * @param int $age  Seconds since the move began: before that it may still be going on.
	 * @return void
	 */
	public static function repair( $only = 0, $age = HOUR_IN_SECONDS ) {
		global $wpdb;
		$folder = self::folder( false );
		if ( is_wp_error( $folder ) ) {
			return;
		}
		$table = Tables::name( 'quarantine' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = $only
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $only ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status IN ( 'moving', 'purging' ) AND ( changed_at IS NULL OR changed_at <= %s ) LIMIT 100", $table, gmdate( 'Y-m-d H:i:s', time() - $age ) ), ARRAY_A );
		// phpcs:enable
		foreach ( (array) $rows as $row ) {
			$held = $folder . '/' . $row['token'];
			$path = UploadsPath::existing( $row['path'] );
			if ( is_file( $held ) && hash_file( 'sha256', $held ) === $row['hash'] ) {
				// The move ended, or a copy stayed behind: the one in use is kept.
				if ( ! is_wp_error( $path ) && hash_file( 'sha256', $path ) === $row['hash'] ) {
					wp_delete_file( $held );
					self::set( (int) $row['id'], 'restored' );
				} else {
					self::set( (int) $row['id'], 'held' );
				}
			} elseif ( ! is_wp_error( $path ) && hash_file( 'sha256', $path ) === $row['hash'] ) {
				if ( is_file( $held ) ) {
					wp_delete_file( $held ); // Incomplete copy made here.
				}
				self::set( (int) $row['id'], 'restored' );
			} else {
				self::set( (int) $row['id'], 'purging' === $row['status'] ? 'purged' : 'lost' );
			}
		}
	}

	/**
	 * Restores everything that can be restored. Used when the plugin is deleted.
	 *
	 * @return int Files that stayed.
	 */
	public static function restore_all() {
		global $wpdb;
		if ( '' === (string) get_option( self::DIR, '' ) ) {
			return 0;
		}
		self::repair( 0, 0 );
		self::drop_copies( true, PHP_INT_MAX );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$ids  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'held'", Tables::name( 'quarantine' ) ) );
		$left = 0;
		foreach ( $ids as $id ) {
			$left += is_wp_error( self::restore( (int) $id ) ) ? 1 : 0;
		}
		$folder = self::folder( false );
		if ( ! $left && ! is_wp_error( $folder ) ) {
			foreach ( self::guards() as $name => $content ) {
				if ( is_file( $folder . '/' . $name ) && file_get_contents( $folder . '/' . $name ) === $content ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
					wp_delete_file( $folder . '/' . $name );
				}
			}
			@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only when empty.
		}
		return $left;
	}

	/**
	 * Uninstall: the files go back. A file that could not keeps its place and its record.
	 *
	 * @return array{tables: string[], options: string[]}
	 */
	public static function leave() {
		$left = ! in_array( 'quarantine', Tables::missing(), true ) && self::restore_all();
		return array(
			'tables'  => $left ? array( 'quarantine' ) : array(),
			'options' => $left ? array( self::DIR ) : array(),
		);
	}

	/**
	 * Whether the folder, when it exists, has its protections.
	 *
	 * @return bool
	 */
	public static function is_protected() {
		$name = (string) get_option( self::DIR, '' );
		if ( '' === $name ) {
			return true;
		}
		$folder = self::folder( false );
		if ( is_wp_error( $folder ) ) {
			return false;
		}
		foreach ( self::guards() as $file => $content ) {
			if ( ! is_file( $folder . '/' . $file ) || file_get_contents( $folder . '/' . $file ) !== $content ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				return false;
			}
		}
		return true;
	}

	/**
	 * The folder of the quarantine.
	 *
	 * @param bool $create Whether it may be created.
	 * @return string|\WP_Error
	 */
	private static function folder( $create ) {
		$base = UploadsPath::base();
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$name = (string) get_option( self::DIR, '' );
		if ( ! preg_match( '/^faciro-[a-f0-9]{32}$/', $name ) ) {
			if ( ! $create ) {
				return new \WP_Error( 'faciro_no_quarantine', __( 'There is no quarantine.', 'facilitated-routines' ), array( 'status' => 404 ) );
			}
			$name = self::choose( 'faciro-' . bin2hex( random_bytes( 16 ) ) );
			if ( '' === $name ) {
				return new \WP_Error( 'faciro_filesystem', __( 'The quarantine folder could not be created. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
			}
		}
		$folder = $base . '/' . $name;
		if ( is_link( $folder ) || ( ! is_dir( $folder ) && ! $create ) ) {
			return new \WP_Error( 'faciro_no_quarantine', __( 'The quarantine folder is missing.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		if ( $create ) {
			$files = self::filesystem();
			if ( ! $files || ! wp_mkdir_p( $folder ) ) {
				return new \WP_Error( 'faciro_filesystem', __( 'This server does not let the plugin move files. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
			}
			foreach ( self::guards() as $file => $content ) {
				if ( ! is_file( $folder . '/' . $file ) && ! $files->put_contents( $folder . '/' . $file, $content, FS_CHMOD_FILE ) ) {
					return new \WP_Error( 'faciro_filesystem', __( 'The quarantine folder could not be protected. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
				}
			}
		}
		return $folder;
	}

	/**
	 * Stores the name of the folder. With two requests at once, both use the first.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function choose( $name ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- add_option() lets two requests pass. Only an invalid name leaves: the one of another request stays.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value NOT REGEXP %s", self::DIR, '^faciro-[a-f0-9]{32}$' ) );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::DIR, $name ) );
		$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::DIR ) );
		// phpcs:enable
		wp_cache_delete( self::DIR, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return preg_match( '/^faciro-[a-f0-9]{32}$/', $name ) ? $name : '';
	}

	/**
	 * Files that protect the folder.
	 *
	 * @return array<string, string>
	 */
	private static function guards() {
		return array(
			'.htaccess'  => "# Facilitated Routines: quarantine. Nothing here is served.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><requestFiltering><fileExtensions allowUnlisted=\"false\" /></requestFiltering></security><handlers accessPolicy=\"None\" /></system.webServer></configuration>\n",
			'index.html' => '',
		);
	}

	/**
	 * WP_Filesystem, only when it writes directly.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() || ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return null;
		}
		return $wp_filesystem;
	}

	/**
	 * Copies, checks, and only then deletes the origin. The destination never exists before.
	 *
	 * @param string $from Origin.
	 * @param string $to   Destination.
	 * @param string $hash Fingerprint of the file.
	 * @return bool
	 */
	private static function move( $from, $to, $hash ) {
		$files = self::filesystem();
		if ( ! $files || file_exists( $to ) || is_link( $from ) ) {
			return false;
		}
		$time = filemtime( $from );
		$mode = $files->getchmod( $from );
		$done = $files->copy( $from, $to, false );
		clearstatcache();
		if ( $done && is_file( $to ) && hash_file( 'sha256', $to ) === $hash ) {
			$files->chmod( $to, octdec( $mode ) );
			if ( $time ) {
				$files->touch( $to, $time );
			}
			$files->delete( $from, false, 'f' );
			clearstatcache();
			if ( ! file_exists( $from ) ) {
				return true;
			}
		}
		if ( is_file( $to ) && is_file( $from ) ) {
			$files->delete( $to, false, 'f' ); // The copy made here.
		}
		return false;
	}

	/**
	 * Changes the status when the current one is the expected.
	 *
	 * @param int    $id   File.
	 * @param string $from Status expected.
	 * @param string $to   New status.
	 * @return bool
	 */
	private static function claim( $id, $from, $to ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return 1 === (int) $wpdb->update(
			Tables::name( 'quarantine' ),
			array(
				'status'     => $to,
				'changed_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'     => $id,
				'status' => $from,
			)
		);
	}

	/**
	 * Saves the status.
	 *
	 * @param int    $id     File.
	 * @param string $status Status.
	 * @return void
	 */
	private static function set( $id, $status ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->update( Tables::name( 'quarantine' ), array( 'status' => $status ), array( 'id' => $id ) );
	}
}
