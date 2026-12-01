<?php
/**
 * A text file in the root of the site: robots.txt, ads.txt or llms.txt.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Files;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, writes, keeps versions and restores. Nothing is written unless the
 * administrator asks, and the content on disk is kept before any change.
 */
class RootFile {

	const NAMES        = array( 'ads', 'robots', 'llms' );
	const MAX_BYTES    = 512000;
	const MAX_VERSIONS = 10;
	const LOCK_SECONDS = 30;

	/**
	 * Name without extension.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Full path.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * Constructor.
	 *
	 * @param string $name One of NAMES.
	 */
	public function __construct( $name ) {
		$this->name = $name;
		$this->path = self::root() . $name . '.txt';
	}

	/**
	 * Folder that answers for the address of the home page.
	 *
	 * @return string With trailing slash.
	 */
	public static function root() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$wordpress = trailingslashit( wp_normalize_path( ABSPATH ) );
		$home      = trailingslashit( wp_normalize_path( get_home_path() ) );
		if ( '/' !== $home && 0 === strpos( $wordpress, $home ) && is_file( $home . 'index.php' ) ) {
			return $home;
		}
		return $wordpress;
	}

	/**
	 * File name shown to the user.
	 *
	 * @return string
	 */
	public function label() {
		return $this->name . '.txt';
	}

	/**
	 * Whether the file exists.
	 *
	 * @return bool
	 */
	public function exists() {
		clearstatcache( true, $this->path );
		return file_exists( $this->path );
	}

	/**
	 * Bytes on disk.
	 *
	 * @return string|false|null Null when there is no file, false when it cannot be read.
	 */
	public function bytes() {
		if ( ! $this->exists() ) {
			return null;
		}
		if ( ! is_file( $this->path ) || ! is_readable( $this->path ) ) {
			return false;
		}
		return file_get_contents( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
	}

	/**
	 * Mark of the content on disk, used to notice a change made elsewhere.
	 *
	 * @return string
	 */
	public function hash() {
		$bytes = $this->bytes();
		return is_string( $bytes ) ? hash( 'sha256', $bytes ) : '';
	}

	/**
	 * Why the content cannot be edited here.
	 *
	 * @return string Empty when it can.
	 */
	public function blocked() {
		$bytes = $this->bytes();
		if ( null === $bytes ) {
			return '';
		}
		if ( false === $bytes ) {
			return __( 'The file exists but cannot be read.', 'facilitated-routines' );
		}
		return $this->refusal( $bytes );
	}

	/**
	 * Text for the editor.
	 *
	 * @return string
	 */
	public function text() {
		$bytes = $this->bytes();
		return is_string( $bytes ) ? $this->without_bom( $bytes ) : '';
	}

	/**
	 * Whether the content on disk is the last one saved here.
	 *
	 * @return bool
	 */
	public function is_ours() {
		$data = $this->data();
		return '' !== $data['written'] && hash_equals( $data['written'], $this->hash() );
	}

	/**
	 * Versions kept, newest first.
	 *
	 * @return array<int, array<string, mixed>> Each with id, time, user, size and data (base64).
	 */
	public function versions() {
		return $this->data()['versions'];
	}

	/**
	 * Saves a text.
	 *
	 * @param string $text     Text typed.
	 * @param string $expected Hash seen by who edited.
	 * @param bool   $replace  Whether replacing a file not saved here was confirmed.
	 * @return true|\WP_Error
	 */
	public function save( $text, $expected, $replace = false ) {
		$bytes = $this->prepare( $text );
		return is_wp_error( $bytes ) ? $bytes : $this->replace_with( $bytes, $expected, $replace );
	}

	/**
	 * The bytes a text would have in the file.
	 *
	 * @param string $text Text typed.
	 * @return string|\WP_Error
	 */
	public function prepare( $text ) {
		$text = $this->without_bom( (string) $text );
		if ( '' === trim( $text ) ) {
			return new \WP_Error( 'empty', __( 'Empty content was not saved and the file was not changed.', 'facilitated-routines' ) );
		}
		$blocked = $this->blocked();
		if ( '' !== $blocked ) {
			return new \WP_Error( 'blocked', $blocked );
		}
		$current = $this->bytes();
		$text    = preg_replace( "/\r\n|\r/", "\n", $text );
		if ( is_string( $current ) && false !== strpos( $current, "\r\n" ) && ! preg_match( "/(?<!\r)\n/", $current ) ) {
			$text = str_replace( "\n", "\r\n", $text );
		}
		$refusal = $this->refusal( $text );
		if ( '' !== $refusal ) {
			return new \WP_Error( 'invalid', $refusal );
		}
		return $text;
	}

	/**
	 * Writes back a kept version, byte by byte.
	 *
	 * @param string $id       Version.
	 * @param string $expected Hash seen by who asked.
	 * @param bool   $replace  Whether replacing a file not saved here was confirmed.
	 * @return true|\WP_Error
	 */
	public function restore( $id, $expected, $replace = false ) {
		$bytes = $this->version( $id );
		return is_wp_error( $bytes ) ? $bytes : $this->replace_with( $bytes, $expected, $replace );
	}

	/**
	 * Bytes of a kept version.
	 *
	 * @param string $id Version.
	 * @return string|\WP_Error
	 */
	public function version( $id ) {
		foreach ( $this->versions() as $version ) {
			if ( $version['id'] === $id ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Keeps any byte in the database.
				$bytes = base64_decode( $version['data'], true );
				return is_string( $bytes ) ? $bytes : new \WP_Error( 'version', __( 'This version cannot be read.', 'facilitated-routines' ) );
			}
		}
		return new \WP_Error( 'version', __( 'This version no longer exists.', 'facilitated-routines' ) );
	}

	/**
	 * Writes bytes already checked, with the confirmation given.
	 *
	 * @param string $bytes    Content.
	 * @param string $expected Hash seen by who asked.
	 * @param bool   $own      Whether the content is of the administrator: one that was on the server before
	 *                         does not become ours by coming back, so it is never removed from here.
	 * @return true|\WP_Error
	 */
	public function write_back( $bytes, $expected, $own ) {
		return $this->alone(
			function () use ( $bytes, $expected, $own ) {
				$done = $this->put( $bytes, $expected, true );
				if ( true === $done && ! $own ) {
					$data            = $this->data();
					$data['written'] = '';
					update_option( $this->option(), $data, false );
				}
				return $done;
			}
		);
	}

	/**
	 * Versions a person kept.
	 *
	 * @param int $user_id User.
	 * @return array<int, array<string, mixed>>
	 */
	public function versions_of( $user_id ) {
		return array_values(
			array_filter(
				$this->versions(),
				static function ( $version ) use ( $user_id ) {
					return $user_id > 0 && isset( $version['user'] ) && (int) $version['user'] === $user_id;
				}
			)
		);
	}

	/**
	 * Takes a person out of the versions. The versions stay.
	 *
	 * @param int $user_id User.
	 * @return int Versions changed.
	 */
	public function forget( $user_id ) {
		$count = 0;
		$this->alone(
			function () use ( $user_id, &$count ) {
				$data  = $this->data();
				$count = count( $this->versions_of( $user_id ) );
				foreach ( $data['versions'] as $index => $version ) {
					if ( isset( $version['user'] ) && (int) $version['user'] === $user_id ) {
						$data['versions'][ $index ]['user'] = 0;
					}
				}
				if ( $count ) {
					update_option( $this->option(), $data, false );
				}
				return true;
			}
		);
		return $count;
	}

	/**
	 * Deletes the file, only when its content was saved here.
	 *
	 * @param string $expected Hash seen by who asked.
	 * @return true|\WP_Error
	 */
	public function remove( $expected ) {
		return $this->alone(
			function () use ( $expected ) {
				return $this->delete( $expected );
			}
		);
	}

	/**
	 * Deletes the file. Runs with the lock.
	 *
	 * @param string $expected Hash seen by who asked.
	 * @return true|\WP_Error
	 */
	private function delete( $expected ) {
		$current = $this->bytes();
		if ( ! is_string( $current ) || ! $this->is_ours() ) {
			return new \WP_Error( 'foreign', __( 'Only a file saved here can be removed here.', 'facilitated-routines' ) );
		}
		if ( ! hash_equals( $this->hash(), (string) $expected ) ) {
			return $this->changed();
		}
		if ( ! $this->keep( $current ) ) {
			return $this->not_kept();
		}
		wp_delete_file( $this->path );
		if ( $this->exists() ) {
			return new \WP_Error( 'write', __( 'The server did not allow changing the file.', 'facilitated-routines' ) );
		}
		return true;
	}

	/**
	 * Replaces the bytes on disk, one request at a time.
	 *
	 * @param string $bytes    New content.
	 * @param string $expected Hash seen by who asked.
	 * @param bool   $replace  Whether replacing a file not saved here was confirmed.
	 * @return true|\WP_Error
	 */
	private function replace_with( $bytes, $expected, $replace ) {
		return $this->alone(
			function () use ( $bytes, $expected, $replace ) {
				return $this->put( $bytes, $expected, $replace );
			}
		);
	}

	/**
	 * Replaces the bytes on disk, keeping what was there. Runs with the lock.
	 *
	 * @param string $bytes    New content.
	 * @param string $expected Hash seen by who asked.
	 * @param bool   $replace  Whether replacing a file not saved here was confirmed.
	 * @return true|\WP_Error
	 */
	private function put( $bytes, $expected, $replace ) {
		$current = $this->bytes();
		if ( false === $current ) {
			return new \WP_Error( 'blocked', $this->blocked() );
		}
		if ( ! hash_equals( $this->hash(), (string) $expected ) ) {
			return $this->changed();
		}
		if ( $current === $bytes ) {
			return true;
		}
		if ( null !== $current && ! $this->is_ours() && ! $replace ) {
			return new \WP_Error( 'foreign', __( 'The file on the server was not saved here. Mark the confirmation to replace it.', 'facilitated-routines' ) );
		}
		if ( null !== $current && ! $this->keep( $current ) ) {
			return $this->not_kept();
		}
		if ( $this->bytes() !== $current ) {
			return $this->changed();
		}
		if ( ! $this->write( $bytes, $current ) ) {
			return new \WP_Error( 'write', __( 'The server did not allow changing the file.', 'facilitated-routines' ) );
		}
		$data            = $this->data();
		$data['written'] = hash( 'sha256', $bytes );
		update_option( $this->option(), $data, false );
		return true;
	}

	/**
	 * Writes and checks what reached the disk. The file is replaced at once, so
	 * that nobody reads half of it; where that is not possible it is written over.
	 *
	 * @param string      $bytes   Content.
	 * @param string|null $current Content on disk, null when there is no file.
	 * @return bool
	 */
	private function write( $bytes, $current ) {
		$real   = is_link( $this->path ) ? realpath( $this->path ) : false;
		$path   = false === $real ? $this->path : $real;
		$exists = null !== $current;
		if ( ! wp_is_writable( $exists ? $path : dirname( $path ) ) ) {
			return false;
		}
		$done = $exists || ! is_link( $path ) ? $this->swap( $path, $bytes, $exists ) : null;
		if ( null !== $done ) {
			return $done && $this->bytes() === $bytes;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Single local file; the result is read back.
		@file_put_contents( $path, $bytes, LOCK_EX );
		$now = $this->bytes();
		if ( $now === $bytes ) {
			return true;
		}
		if ( is_string( $now ) && 0 === strpos( $bytes, $now ) ) {
			if ( $exists ) {
				@file_put_contents( $path, $current, LOCK_EX );
			} else {
				wp_delete_file( $path );
			}
		}
		// phpcs:enable
		return false;
	}

	/**
	 * Replaces the file by a complete temporary one, with the same owner and mode.
	 *
	 * @param string $path   File, not a link.
	 * @param string $bytes  Content.
	 * @param bool   $exists Whether there is a file.
	 * @return bool|null Null when the folder, the owner or the system does not allow it.
	 */
	private function swap( $path, $bytes, $exists ) {
		if ( ! wp_is_writable( dirname( $path ) ) ) {
			return null;
		}
		clearstatcache( true, $path );
		$temp = $path . '-faciro-' . wp_generate_password( 8, false );
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file, replaced at once; every result is checked.
		$file = @fopen( $temp, 'xb' );
		if ( ! $file ) {
			return null;
		}
		$whole = @fwrite( $file, $bytes ) === strlen( $bytes );
		$whole = @fclose( $file ) && $whole;
		$done  = null;
		if ( ! $whole ) {
			$done = false; // Disk full: writing over the file would cut it.
		} elseif ( ! $exists || ( fileowner( $temp ) === fileowner( $path ) && filegroup( $temp ) === filegroup( $path ) && @chmod( $temp, fileperms( $path ) & 0777 ) ) ) {
			$done = @rename( $temp, $path ) ? true : null;
		}
		// phpcs:enable
		if ( true !== $done ) {
			wp_delete_file( $temp );
		}
		clearstatcache( true, $path );
		return $done;
	}

	/**
	 * Runs a change with no other save of the same file at the same time.
	 *
	 * @param callable $change Change.
	 * @return true|\WP_Error
	 */
	private function alone( $change ) {
		$lock = $this->lock();
		if ( '' === $lock ) {
			return new \WP_Error( 'busy', __( 'Another change of this file is in progress. Try again.', 'facilitated-routines' ) );
		}
		try {
			// What another request stored may differ from what this one had read.
			wp_cache_delete( $this->option(), 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return call_user_func( $change );
		} finally {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be cached.
			$wpdb->delete(
				$wpdb->options,
				array(
					'option_name'  => $this->lock_name(),
					'option_value' => $lock,
				)
			);
		}
	}

	/**
	 * Takes the lock. One left behind by a request that died expires.
	 *
	 * @return string Mark of this request, empty when another one has the lock.
	 */
	private function lock() {
		global $wpdb;
		$mark = time() . ' ' . wp_generate_password( 12, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock must not be cached.
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $this->lock_name(), $mark ) ) ) {
			return $mark;
		}
		$other = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->lock_name() ) );
		if ( '' === $other || abs( time() - (int) $other ) < self::LOCK_SECONDS ) {
			return '';
		}
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mark, $this->lock_name(), $other ) );
		// phpcs:enable
		return 1 === (int) $taken ? $mark : '';
	}

	/**
	 * Option name of the lock.
	 *
	 * @return string
	 */
	private function lock_name() {
		return 'faciro_file_lock_' . $this->name;
	}

	/**
	 * Keeps a copy of the content, unless it is already the newest one.
	 *
	 * @param string $bytes Content on disk.
	 * @return bool Whether the copy is stored.
	 */
	private function keep( $bytes ) {
		$data = $this->data();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Keeps any byte in the database.
		$encoded = base64_encode( $bytes );
		if ( $data['versions'] && $data['versions'][0]['data'] === $encoded ) {
			return true;
		}
		$version = array(
			'id'   => wp_generate_password( 12, false ),
			'time' => time(),
			'user' => get_current_user_id(),
			'size' => strlen( $bytes ),
			'data' => $encoded,
		);
		if ( ! $this->is_ours() ) {
			$version['foreign'] = 1;
		}
		array_unshift( $data['versions'], $version );
		if ( count( $data['versions'] ) > self::MAX_VERSIONS ) {
			// The oldest leaves, but never the first one that was on the server before the plugin.
			$last  = count( $data['versions'] ) - 1;
			$first = array_keys( array_column( $data['versions'], 'foreign', 'id' ) );
			array_splice( $data['versions'], end( $first ) === $data['versions'][ $last ]['id'] ? $last - 1 : $last, 1 );
		}
		update_option( $this->option(), $data, false );
		wp_cache_delete( $this->option(), 'options' );
		$stored = $this->versions();
		return $stored && $stored[0]['data'] === $encoded;
	}

	/**
	 * Stored versions and mark of the last content saved.
	 *
	 * @return array{written: string, versions: array<int, array<string, mixed>>}
	 */
	private function data() {
		$data = get_option( $this->option(), array() );
		$data = is_array( $data ) ? $data : array();
		return array(
			'written'  => isset( $data['written'] ) ? (string) $data['written'] : '',
			'versions' => isset( $data['versions'] ) && is_array( $data['versions'] ) ? array_values( $data['versions'] ) : array(),
		);
	}

	/**
	 * Option name.
	 *
	 * @return string
	 */
	private function option() {
		return 'faciro_file_' . $this->name;
	}

	/**
	 * Why a content cannot be handled as text.
	 *
	 * @param string $bytes Content.
	 * @return string Empty when it can.
	 */
	private function refusal( $bytes ) {
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			/* translators: %s: size */
			return sprintf( __( 'The content is larger than %s and cannot be edited here.', 'facilitated-routines' ), size_format( self::MAX_BYTES ) );
		}
		if ( false !== strpos( $bytes, "\0" ) || 1 !== preg_match( '//u', $bytes ) ) {
			return __( 'The content is not valid UTF-8 text and cannot be edited here.', 'facilitated-routines' );
		}
		return '';
	}

	/**
	 * Text without the byte order mark.
	 *
	 * @param string $bytes Content.
	 * @return string
	 */
	private function without_bom( $bytes ) {
		return "\xEF\xBB\xBF" === substr( $bytes, 0, 3 ) ? (string) substr( $bytes, 3 ) : $bytes;
	}

	/**
	 * Error for a file changed by someone else.
	 *
	 * @return \WP_Error
	 */
	public function changed() {
		return new \WP_Error( 'changed', __( 'The file changed on the server after this page was opened. Check the current content and try again.', 'facilitated-routines' ) );
	}

	/**
	 * Error for a copy that could not be stored.
	 *
	 * @return \WP_Error
	 */
	private function not_kept() {
		return new \WP_Error( 'copy', __( 'The copy of the current content could not be stored, so the file was not changed.', 'facilitated-routines' ) );
	}
}
