<?php
/**
 * Index of what is in use.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps, for each piece of each source, what Text found there. Updating reads again only the pieces
 * whose fingerprint changed, so the answer is current each time it is asked.
 *
 * Kinds of row: i (id), k (key of a file), n (name of a file), s (last part of a link),
 * g (gallery of a whole post), u (something that cannot be read) and h (fingerprint of the piece).
 */
class Index {

	const OPTION = 'faciro_media_index';
	const MANY   = 5000;

	/**
	 * Until when the index is current in this request.
	 *
	 * @var float
	 */
	private static $fresh_until = 0.0;

	/**
	 * Ceiling of the update in course.
	 *
	 * @var int
	 */
	private static $limit = PHP_INT_MAX;

	/**
	 * Advances. Call again with the cursor returned until it is null.
	 *
	 * @param array<string, int>|null $cursor   Position.
	 * @param float                   $deadline End of the time.
	 * @return array<string, int>|null|\WP_Error
	 */
	public static function advance( $cursor, $deadline ) {
		if ( in_array( 'uses', Tables::missing(), true ) ) {
			return new \WP_Error( 'faciro_index', __( 'The table of the media index does not exist. Deactivate and activate the plugin.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		$tables = Sources::tables();
		$names  = array_keys( $tables );
		$custom = self::custom();
		$total  = count( $names ) + 1 + count( $custom['sources'] );
		$list   = crc32( implode( '|', array_merge( $names, array_keys( $custom['sources'] ) ) ) );
		if ( null === $cursor ) {
			self::start( array_merge( $names, array( 'files' ), array_keys( $custom['sources'] ) ) );
		} elseif ( isset( $cursor['list'] ) && $cursor['list'] !== $list ) {
			$cursor = array(); // A table came or left: the position would jump over one. What was read is not read again.
		}
		self::$limit = self::state()['ceiling'];
		$step        = isset( $cursor['step'] ) ? (int) $cursor['step'] : 0;
		$part        = isset( $cursor['part'] ) ? (int) $cursor['part'] : 0;
		while ( $step < $total ) {
			if ( $step < count( $names ) ) {
				$done = self::table( $names[ $step ], $tables[ $names[ $step ] ], $deadline );
			} elseif ( count( $names ) === $step ) {
				$done = self::files( $deadline );
			} else {
				$id   = array_keys( $custom['sources'] )[ $step - count( $names ) - 1 ];
				$done = self::source( $id, $custom['sources'][ $id ], $deadline );
			}
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( ! $done ) {
				return array(
					'step' => $step,
					'part' => $part + 1,
					'list' => $list,
				);
			}
			++$step;
			$part = 0;
			if ( $step < $total && microtime( true ) >= $deadline ) {
				return array(
					'step' => $step,
					'part' => 0,
					'list' => $list,
				);
			}
		}
		Sources::files(); // Its problems are part of the answer, and may be of another request.
		$state             = self::state();
		$state['problems'] = Sources::$problems + $custom['problems'];
		$state['ready']    = time();
		update_option( self::OPTION, $state, false );
		return null;
	}

	/**
	 * Makes the index current, in this request.
	 *
	 * @param int $seconds Time.
	 * @return true|\WP_Error
	 */
	public static function refresh( $seconds = 60 ) {
		if ( microtime( true ) < self::$fresh_until ) {
			return true;
		}
		$start  = microtime( true );
		$cursor = null;
		do {
			$cursor = self::advance( $cursor, $start + $seconds );
			if ( is_wp_error( $cursor ) ) {
				return $cursor;
			}
		} while ( null !== $cursor && microtime( true ) < $start + $seconds );
		if ( null !== $cursor ) {
			return new \WP_Error( 'faciro_index_busy', __( 'The site changed a lot since the list was made. Make it again.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		self::$fresh_until = microtime( true ) + min( 5, 3 * ( microtime( true ) - $start ) );
		return true;
	}

	/**
	 * Forgets that the index is current in this request.
	 *
	 * @return void
	 */
	public static function stale() {
		self::$fresh_until = 0.0;
	}

	/**
	 * Why the index cannot tell that something is free.
	 *
	 * @return string[]
	 */
	public static function problems() {
		global $wpdb;
		$state = self::state();
		$out   = array_values( $state['problems'] );
		if ( ! $state['ready'] ) {
			$out[] = __( 'The media index is not ready.', 'facilitated-routines' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$opaque = $wpdb->get_row( $wpdb->prepare( "SELECT source, place FROM %i WHERE kind = 'u' LIMIT 1", Tables::name( 'uses' ) ), ARRAY_A );
		if ( is_array( $opaque ) ) {
			/* translators: 1: name of a source of data, 2: number of the item. */
			$out[] = sprintf( __( 'There is content in a format that cannot be read (%1$s, item %2$d).', 'facilitated-routines' ), $opaque['source'], (int) $opaque['place'] );
		}
		return $out;
	}

	/**
	 * Rows of a kind with any of these values, at most MANY of each.
	 *
	 * @param string   $kind Kind.
	 * @param string[] $refs Values.
	 * @return array<int, array{source: string, place: int, ref: string}>
	 */
	public static function find( $kind, array $refs ) {
		global $wpdb;
		$refs  = array_values( array_unique( array_map( 'strval', $refs ) ) );
		$out   = array();
		$queue = array_chunk( $refs, 400 );
		while ( $queue ) {
			$some = array_shift( $queue );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder for each value.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT source, place, ref FROM %i WHERE kind = %s AND ref IN (' . implode( ',', array_fill( 0, count( $some ), '%s' ) ) . ') LIMIT %d', array_merge( array( Tables::name( 'uses' ), $kind ), $some, array( self::MANY ) ) ), ARRAY_A );
			if ( count( $rows ) >= self::MANY && count( $some ) > 1 ) {
				// One value with many rows must not hide the others: asked again in smaller groups.
				$queue = array_merge( array_chunk( $some, (int) ceil( count( $some ) / 2 ) ), $queue );
				continue;
			}
			foreach ( $rows as $row ) {
				$row['place'] = (int) $row['place'];
				$out[]        = $row;
			}
		}
		return $out;
	}

	/**
	 * Keys of files that begin with any of these keys. Null when there are too many to check.
	 *
	 * @param string[] $keys Keys.
	 * @return array<int, array{source: string, place: int, ref: string}>|null
	 */
	public static function beginning( array $keys ) {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( array_values( array_unique( $keys ) ), 20 ) as $some ) {
			$where = array();
			foreach ( $some as $key ) {
				$where[] = $wpdb->prepare( 'ref LIKE %s', $wpdb->esc_like( $key ) . '%' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Each part is prepared above.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT source, place, ref FROM %i WHERE kind = %s AND ( ', Tables::name( 'uses' ), 'k' ) . implode( ' OR ', $where ) . ' ) LIMIT 5001', ARRAY_A );
			if ( count( $rows ) > 5000 ) {
				return null;
			}
			foreach ( $rows as $row ) {
				$row['place'] = (int) $row['place'];
				$out[]        = $row;
			}
		}
		return $out;
	}

	/**
	 * Highest id the index keeps. An attachment above it was not looked for.
	 *
	 * @return int
	 */
	public static function ceiling() {
		return self::state()['ceiling'];
	}

	/**
	 * State.
	 *
	 * @return array{ceiling: int, version: string, ready: int, problems: array<string, string>}
	 */
	private static function state() {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'ceiling'  => isset( $state['ceiling'] ) ? (int) $state['ceiling'] : 0,
			'version'  => isset( $state['version'] ) ? (string) $state['version'] : '',
			'ready'    => isset( $state['ready'] ) ? (int) $state['ready'] : 0,
			'problems' => isset( $state['problems'] ) && is_array( $state['problems'] ) ? $state['problems'] : array(),
		);
	}

	/**
	 * Beginning of an update.
	 *
	 * @param string[] $sources Every source.
	 * @return void
	 */
	private static function start( array $sources ) {
		global $wpdb;
		$state = self::state();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin and highest id.
		$highest = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		if ( $highest > $state['ceiling'] || FACIRO_VERSION !== $state['version'] ) {
			// Numbers above the ceiling were not kept, or another version read differently: everything is
			// read again, with room to grow.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Tables::name( 'uses' ) ) );
			$state['ceiling'] = 2 * $highest + 10000;
			$state['version'] = FACIRO_VERSION;
			$state['ready']   = 0;
			update_option( self::OPTION, $state, false );
		}
		$known = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source FROM %i', Tables::name( 'uses' ) ) );
		foreach ( array_diff( $known, array_map( array( __CLASS__, 'short' ), $sources ) ) as $gone ) {
			$wpdb->delete( Tables::name( 'uses' ), array( 'source' => $gone ) );
		}
		// phpcs:enable
	}

	/**
	 * Updates a table.
	 *
	 * @param string               $name     Source.
	 * @param array<string, mixed> $source   Definition.
	 * @param float                $deadline End of the time.
	 * @return bool|\WP_Error Whether it ended.
	 */
	private static function table( $name, array $source, $deadline ) {
		$now = Sources::fingerprints( $source );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$todo     = self::changed( $name, $now );
		$deadline = max( $deadline, microtime( true ) + 2 ); // The fingerprints were calculated: part of the time is for reading.
		foreach ( $todo as $piece ) {
			$rows = array();
			$read = Sources::read(
				$source,
				$piece,
				static function ( $place, $key, array $values ) use ( &$rows, $source, $name ) {
					$text = new Text();
					$ids  = ! in_array( '*', $source['skip'], true ) && ! in_array( $key, $source['skip'], true );
					foreach ( $values as $value ) {
						$text->read( $value, $ids );
					}
					if ( $text->opaque && in_array( $name, array( 'usermeta', 'users', 'comments', 'links' ), true ) ) {
						$text->opaque = false; // Keys and signatures of users are not content.
					}
					self::collect( $rows, $text, $place );
				}
			);
			if ( ! $read ) {
				return new \WP_Error( 'faciro_index', __( 'A table could not be read.', 'facilitated-routines' ) );
			}
			$saved = self::save( $name, $piece, $rows, $now[ $piece ] );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( microtime( true ) >= $deadline ) {
				return end( $todo ) === $piece;
			}
		}
		return true;
	}

	/**
	 * Updates the files.
	 *
	 * @param float $deadline End of the time.
	 * @return bool|\WP_Error Whether it ended.
	 */
	private static function files( $deadline ) {
		$now   = array();
		$paths = array();
		foreach ( Sources::files() as $path => $mark ) {
			$piece           = crc32( $path );
			$now[ $piece ]   = isset( $now[ $piece ] ) ? $now[ $piece ] . ',' . $mark : $mark;
			$paths[ $piece ] = isset( $paths[ $piece ] ) ? array_merge( $paths[ $piece ], array( $path ) ) : array( $path );
		}
		$now  = array_map( 'md5', $now );
		$todo = self::changed( 'files', $now );
		foreach ( $todo as $piece ) {
			$rows = array();
			foreach ( $paths[ $piece ] as $path ) {
				$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				if ( false === $bytes ) {
					Sources::$problems['files'] = __( 'A file of the themes or of uploads cannot be read.', 'facilitated-routines' );
					continue;
				}
				$text = new Text();
				$text->read( $bytes );
				$text->opaque = false;
				self::collect( $rows, $text, 0 );
			}
			$saved = self::save( 'files', $piece, $rows, $now[ $piece ] );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( microtime( true ) >= $deadline ) {
				return end( $todo ) === $piece;
			}
		}
		return true;
	}

	/**
	 * Updates a source of another plugin, always read whole.
	 *
	 * @param string               $id       Source.
	 * @param array<string, mixed> $source   Definition.
	 * @param float                $deadline End of the time.
	 * @return bool|\WP_Error
	 */
	private static function source( $id, array $source, $deadline ) {
		unset( $deadline );
		$rows   = array();
		$cursor = null;
		$error  = new \WP_Error( 'faciro_source', __( 'A source of media of another plugin failed.', 'facilitated-routines' ) );
		for ( $turn = 0; $turn < 2000; $turn++ ) {
			try {
				$out = call_user_func( $source['callback'], $cursor, 500 );
			} catch ( \Throwable $problem ) {
				return $error;
			}
			if ( ! is_array( $out ) || ! isset( $out['items'] ) || ! is_array( $out['items'] ) ) {
				return $error;
			}
			foreach ( $out['items'] as $item ) {
				if ( ! is_scalar( $item ) ) {
					return $error;
				}
				$text = new Text();
				$text->read( (string) $item );
				self::collect( $rows, $text, 0 );
			}
			if ( ! empty( $out['done'] ) ) {
				$saved = self::save( $id, 0, $rows, 'x' );
				return is_wp_error( $saved ) ? $saved : true;
			}
			$cursor = isset( $out['cursor'] ) ? $out['cursor'] : null;
		}
		return $error;
	}

	/**
	 * Sources of other plugins.
	 *
	 * @return array{sources: array<string, array<string, mixed>>, problems: array<string, string>}
	 */
	public static function custom() {
		/**
		 * More places where an image may be in use: id => array( label, callback, builders ).
		 *
		 * The callback receives a cursor (null in the first call) and a limit, and returns items
		 * (texts, addresses or ids), cursor and done. "builders" is the list of folders of the page
		 * builders it covers. A source that fails leaves the media only listed.
		 *
		 * @since 2.7.0
		 *
		 * @param array<string, array<string, mixed>> $sources Sources.
		 */
		$given = apply_filters( 'faciro_media_usage_sources', array() );
		$out   = array(
			'sources'  => array(),
			'problems' => array(),
		);
		foreach ( is_array( $given ) ? $given : array( 'x' => null ) as $id => $source ) {
			if ( is_string( $id ) && preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $id ) && is_array( $source ) && isset( $source['callback'] ) && is_callable( $source['callback'] ) ) {
				$out['sources'][ 'x:' . $id ] = $source;
			} else {
				/* translators: %s: name of a source of data. */
				$out['problems'][ 'source ' . $id ] = sprintf( __( 'The media source "%s" of another plugin is not valid.', 'facilitated-routines' ), (string) $id );
			}
		}
		return $out;
	}

	/**
	 * Pieces that changed. The ones that no longer exist leave the index.
	 *
	 * @param string             $name Source.
	 * @param array<int, string> $now  Fingerprints.
	 * @return int[]
	 */
	private static function changed( $name, array $now ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT piece, ref FROM %i WHERE source = %s AND kind = 'h'", Tables::name( 'uses' ), self::short( $name ) ), ARRAY_A );
		$known = array();
		foreach ( $rows as $row ) {
			$known[ (int) $row['piece'] ] = (string) $row['ref'];
		}
		foreach ( array_chunk( array_keys( array_diff_key( $known, $now ) ), 500 ) as $gone ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source = %s AND piece IN (' . implode( ',', array_map( 'intval', $gone ) ) . ')', Tables::name( 'uses' ), self::short( $name ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Integers.
		}
		// phpcs:enable
		$todo = array();
		foreach ( $now as $piece => $mark ) {
			if ( ! isset( $known[ $piece ] ) || $known[ $piece ] !== $mark ) {
				$todo[] = $piece;
			}
		}
		return $todo;
	}

	/**
	 * Adds what was found to the rows of a piece.
	 *
	 * @param array<string, array{0: string, 1: string, 2: int}> $rows  Rows.
	 * @param Text                                               $text  What was found.
	 * @param int                                                $place What it belongs to.
	 * @return void
	 */
	private static function collect( array &$rows, Text $text, $place ) {
		$ceiling = self::$limit;
		foreach ( $text->ids as $id => $yes ) {
			if ( $id <= $ceiling ) {
				$rows[ "i|$id|$place" ] = array( 'i', (string) $id, $place );
			}
		}
		foreach ( array(
			'k' => $text->keys,
			'n' => $text->names,
			's' => $text->slugs,
		) as $kind => $list ) {
			foreach ( $list as $ref => $yes ) {
				$ref = (string) $ref;
				if ( strlen( $ref ) <= 255 ) {
					$rows[ "$kind|$ref|$place" ] = array( $kind, $ref, $place );
				}
			}
		}
		foreach ( $text->galleries as $id => $yes ) {
			$of                  = $id ? $id : $place;
			$rows[ "g|$of|$of" ] = array( 'g', (string) $of, $place );
		}
		if ( $text->opaque ) {
			$rows[ "u||$place" ] = array( 'u', '', $place );
		}
	}

	/**
	 * Replaces a piece. The fingerprint, the one from before the reading, is the last row written.
	 *
	 * @param string                                             $name  Source.
	 * @param int                                                $piece Piece.
	 * @param array<string, array{0: string, 1: string, 2: int}> $rows  Rows.
	 * @param string                                             $mark  Fingerprint.
	 * @return true|\WP_Error
	 */
	private static function save( $name, $piece, array $rows, $mark ) {
		global $wpdb;
		$table = Tables::name( 'uses' );
		$name  = self::short( $name );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( 'START TRANSACTION' ); // Nobody sees the piece empty.
		$done = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source = %s AND piece = %d', $table, $name, $piece ) );
		$rows = array_values( $rows );
		foreach ( array_chunk( $rows, 200 ) as $some ) {
			if ( false === $done ) {
				break;
			}
			$values = array();
			foreach ( $some as $row ) {
				$values[] = $wpdb->prepare( '(%s,%d,%s,%s,%d)', $name, $piece, $row[0], $row[1], $row[2] );
			}
			$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (source,piece,kind,ref,place) VALUES ', $table ) . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Each part is prepared above.
		}
		if ( false !== $done ) {
			$done = $wpdb->insert(
				$table,
				array(
					'source' => $name,
					'piece'  => $piece,
					'kind'   => 'h',
					'ref'    => $mark,
					'place'  => 0,
				)
			);
		}
		if ( false === $done ) {
			$wpdb->query( 'ROLLBACK' );
		} else {
			$wpdb->query( 'COMMIT' );
		}
		// phpcs:enable
		return false === $done ? new \WP_Error( 'faciro_index', __( 'The media index could not be written.', 'facilitated-routines' ), array( 'status' => 500 ) ) : true;
	}

	/**
	 * Name of a source as it is stored.
	 *
	 * @param string $name Source.
	 * @return string
	 */
	private static function short( $name ) {
		return strlen( $name ) <= 40 ? $name : substr( $name, 0, 20 ) . substr( md5( $name ), 0, 20 );
	}
}
