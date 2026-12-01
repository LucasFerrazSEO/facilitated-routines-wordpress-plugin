<?php
/**
 * Records of the previous versions, to daily totals.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Traffic;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the tables up to 2.6.48 and never writes in them. The position is stored by the same statement that
 * stores the totals: a step that dies leaves neither, and calling again continues from there. The records
 * of today in the 404 table wait for tomorrow, because 2.6.48 still adds to them if it comes back.
 */
class Converter {

	const NOT_FOUND = '404';
	const AI        = 'ai';
	const BATCH     = 500;
	const LOCK      = 'faciro_traffic_lock';
	const SECONDS   = 120;

	/**
	 * Converts one batch.
	 *
	 * @param string $source NOT_FOUND or AI.
	 * @param bool   $today  Also the records of today: only when the table is about to leave.
	 * @return array{status: string, done: int, left: int}|\WP_Error Status: none (no table), running, waiting (only records of today are left) or done.
	 */
	public static function step( $source, $today = false ) {
		if ( ! in_array( $source, array( self::NOT_FOUND, self::AI ), true ) ) {
			return new \WP_Error( 'faciro_source', __( 'Unknown source.', 'facilitated-routines' ) );
		}
		if ( ! self::exists( $source ) ) {
			return array(
				'status' => 'none',
				'done'   => 0,
				'left'   => 0,
			);
		}
		$lock = self::lock();
		if ( '' === $lock ) {
			return new \WP_Error( 'faciro_busy', __( 'The conversion is already running.', 'facilitated-routines' ) );
		}
		try {
			return self::batch( $source, $lock, $today );
		} finally {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be cached.
			$wpdb->delete(
				$wpdb->options,
				array(
					'option_name'  => self::LOCK,
					'option_value' => $lock,
				)
			);
		}
	}

	/**
	 * What was converted, to be compared with the source.
	 *
	 * @param string $source NOT_FOUND or AI.
	 * @return array{exists: bool, position: int, source: int, converted: int, left: int} "source" is the sum of the records up to the position that are still there.
	 */
	public static function report( $source ) {
		global $wpdb;
		list( $position, $sum ) = Hits::marker( $source );

		$report = array(
			'exists'    => self::exists( $source ),
			'position'  => $position,
			'source'    => 0,
			'converted' => $sum,
			'left'      => 0,
		);
		if ( $report['exists'] ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			if ( self::NOT_FOUND === $source ) {
				$report['source'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(GREATEST(count, 0)) FROM %i WHERE id <= %d', self::table( $source ), $position ) );
			} else {
				$report['source'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id <= %d', self::table( $source ), $position ) );
			}
			// phpcs:enable
			$report['left'] = self::left( $source, $position );
		}
		return $report;
	}

	/**
	 * Records of the previous versions still not converted.
	 *
	 * @param string $source NOT_FOUND or AI.
	 * @return int
	 */
	public static function pending( $source ) {
		return self::exists( $source ) ? self::left( $source, Hits::marker( $source )[0] ) : 0;
	}

	/**
	 * Empties the 404 table of the previous versions, when the administrator clears the log.
	 *
	 * @return int Rows deleted.
	 */
	public static function clear() {
		global $wpdb;
		if ( ! self::exists( self::NOT_FOUND ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$gone = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table( self::NOT_FOUND ) ) );
		if ( false !== $gone ) {
			Hits::forget_marker( self::NOT_FOUND ); // An empty table may number its rows from the start again.
		}
		return (int) $gone;
	}

	/**
	 * Deletes from the 404 table of the previous versions the records of one address not converted yet.
	 *
	 * @param string $id Fingerprint of the address.
	 * @return int Rows deleted.
	 */
	public static function delete_path( $id ) {
		global $wpdb;
		$gone     = 0;
		$position = self::exists( self::NOT_FOUND ) ? Hits::marker( self::NOT_FOUND )[0] : null;
		while ( null !== $position ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$rows     = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url FROM %i WHERE id > %d ORDER BY id LIMIT %d', self::table( self::NOT_FOUND ), $position, self::BATCH ), ARRAY_A );
			$position = null;
			foreach ( $rows as $row ) {
				$position = (int) $row['id'];
				if ( Hits::hash( Path::clean( (string) $row['url'] ) ) === $id ) {
					$gone += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', self::table( self::NOT_FOUND ), $position ) );
				}
			}
			// phpcs:enable
		}
		return $gone;
	}

	/**
	 * Converts one batch. Runs with the lock.
	 *
	 * @param string $source Source.
	 * @param string $lock   Mark of this request.
	 * @param bool   $all    Also the records of today.
	 * @return array{status: string, done: int, left: int}|\WP_Error
	 */
	private static function batch( $source, $lock, $all ) {
		global $wpdb;
		$position = Hits::marker( $source )[0];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id LIMIT %d', self::table( $source ), $position, self::BATCH ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'faciro_source', __( 'The records of the previous versions could not be read.', 'facilitated-routines' ) );
		}
		$today   = Hits::today();
		$sums    = array();
		$done    = 0;
		$total   = 0;
		$waiting = false;
		foreach ( $rows as $row ) {
			$day = self::day( $row, $source );
			if ( ! $all && self::NOT_FOUND === $source && $day >= $today ) {
				$waiting = true;
				break;
			}
			$key = self::key( $row, $source, $day );
			$id  = implode( "\n", $key );
			if ( ! isset( $sums[ $id ] ) ) {
				$sums[ $id ] = array( $key[0], $key[1], $key[2], $key[3], 0 );
			}
			$count           = self::NOT_FOUND === $source ? max( 0, (int) $row['count'] ) : 1;
			$sums[ $id ][4] += $count;
			$total          += $count;
			$position        = (int) $row['id'];
			++$done;
		}
		$fit = $done ? self::fit( array_values( $sums ) ) : array();
		if ( $done && ! self::has_lock( $lock ) ) {
			return new \WP_Error( 'faciro_busy', __( 'The conversion is already running.', 'facilitated-routines' ) ); // It took so long that another request started.
		}
		if ( $done && ! Hits::insert( $fit, array( $source, (string) $position, $total ) ) && ! Hits::insert( self::plain( $fit ), array( $source, (string) $position, $total ) ) ) {
			return new \WP_Error( 'faciro_hits', __( 'The daily totals could not be written. Nothing was converted in this step.', 'facilitated-routines' ) );
		}
		$left = self::left( $source, $position );
		return array(
			'status' => $waiting ? 'waiting' : ( $left ? 'running' : 'done' ),
			'done'   => $done,
			'left'   => $left,
		);
	}

	/**
	 * The limits of the live record, with no total lost.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string, 3: string, 4: int}> $rows Rows.
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: int}>
	 */
	private static function fit( array $rows ) {
		global $wpdb;
		$new = array();
		$out = array();
		foreach ( $rows as $row ) {
			if ( '' !== $row[3] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
				$known = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE day = %s AND kind = %s AND name = %s AND path_hash = %s', Hits::table(), $row[0], $row[1], $row[2], Hits::hash( $row[3] ) ) );
				$group = $row[1] . "\n" . $row[2];
				$more  = isset( $new[ $group ] ) ? $new[ $group ] : 0;
				if ( ! $known && ! Hits::has_room( $row[0], $row[1], $row[2], $more ) ) {
					$row[3] = '';
				} elseif ( ! $known ) {
					$new[ $group ] = $more + 1;
				}
			}
			$id = implode( "\n", array_slice( $row, 0, 4 ) );
			if ( isset( $out[ $id ] ) ) {
				$out[ $id ][4] += $row[4];
			} else {
				$out[ $id ] = $row;
			}
		}
		return array_values( $out );
	}

	/**
	 * The same rows, with no path that a table of 3 bytes by character refuses: they go to the sum of the others.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string, 3: string, 4: int}> $rows Rows.
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: int}>
	 */
	private static function plain( array $rows ) {
		foreach ( $rows as $index => $row ) {
			if ( ! preg_match( '/^[\x{0}-\x{FFFF}]*$/u', $row[3] ) ) {
				$rows[ $index ][3] = '';
			}
		}
		return $rows;
	}

	/**
	 * Day, kind, name and path of a record.
	 *
	 * @param array<string, mixed> $row    Record.
	 * @param string               $source Source.
	 * @param string               $day    Day.
	 * @return array{0: string, 1: string, 2: string, 3: string}
	 */
	private static function key( array $row, $source, $day ) {
		if ( self::NOT_FOUND === $source ) {
			return array( $day, Hits::NOT_FOUND, '', Path::clean( (string) $row['url'] ) );
		}
		$type  = isset( $row['visit_type'] ) ? (string) $row['visit_type'] : '';
		$agent = isset( $row['agent'] ) ? (string) $row['agent'] : '';
		$check = isset( $row['verified'] ) ? (string) $row['verified'] : '';
		if ( 'bot' === $type && '' !== $agent && in_array( Hits::BOT . $check, Hits::KINDS, true ) ) {
			return array( $day, Hits::BOT . $check, mb_substr( $agent, 0, 60 ), '' );
		}
		return array( $day, 'human' === $type ? Hits::HUMAN : Hits::OLD, mb_substr( (string) $row['ai_platform'], 0, 60 ), '' );
	}

	/**
	 * Day of a record. It was stored in the time of the site.
	 *
	 * @param array<string, mixed> $row    Record.
	 * @param string               $source Source.
	 * @return string
	 */
	private static function day( array $row, $source ) {
		$day = substr( (string) $row[ self::NOT_FOUND === $source ? 'timestamp' : 'visit_date' ], 0, 10 );
		return preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/', $day, $part ) && checkdate( (int) $part[2], (int) $part[3], (int) $part[1] ) && $day > '1970-01-01' ? $day : '1970-01-01';
	}

	/**
	 * Records after a position.
	 *
	 * @param string $source   Source.
	 * @param int    $position Position.
	 * @return int
	 */
	private static function left( $source, $position ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d', self::table( $source ), $position ) );
	}

	/**
	 * Table of a source.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	private static function table( $source ) {
		global $wpdb;
		return $wpdb->prefix . ( self::NOT_FOUND === $source ? 'faciro_404_logs' : 'faciro_ia_track' );
	}

	/**
	 * Whether the table of a source is there.
	 *
	 * @param string $source Source.
	 * @return bool
	 */
	private static function exists( $source ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		return null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( $source ) ) ) );
	}

	/**
	 * Whether the lock is still of this request.
	 *
	 * @param string $lock Mark of this request.
	 * @return bool
	 */
	private static function has_lock( $lock ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be cached.
		return $lock === $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
	}

	/**
	 * Takes the lock. One left behind by a request that died expires.
	 *
	 * @return string Mark of this request, empty when another one has the lock.
	 */
	private static function lock() {
		global $wpdb;
		$mark = time() . ' ' . wp_generate_password( 12, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock must not be cached.
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK, $mark ) ) ) {
			return $mark;
		}
		$other = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		if ( '' === $other || abs( time() - (int) $other ) < self::SECONDS ) {
			return '';
		}
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mark, self::LOCK, $other ) );
		// phpcs:enable
		return 1 === (int) $taken ? $mark : '';
	}
}
