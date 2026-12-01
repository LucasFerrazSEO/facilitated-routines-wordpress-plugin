<?php
/**
 * Daily totals of visits.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Traffic;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row per day, kind, name and path, with a total. The day is the one of the site. Nothing about who
 * visited is in the table.
 *
 * Kinds: "404" (no name); "bot_" and the result of the check, with the name of the agent; "human" and
 * "ai_old", with the platform. "minute" and "marker" are of the plugin and are never in a report. An empty
 * path is the sum of the addresses that are not kept one by one.
 */
class Hits {

	const NOT_FOUND = '404';
	const BOT       = 'bot_';
	const HUMAN     = 'human';
	const OLD       = 'ai_old';
	const MINUTE    = 'minute';
	const MARKER    = 'marker';

	/**
	 * Kinds of the reports.
	 */
	const KINDS = array( '404', 'bot_verified', 'bot_unlisted', 'bot_hidden', 'bot_nolist', 'human', 'ai_old' );

	/**
	 * New addresses accepted per minute, of each kind and name. The others are summed in the empty path.
	 */
	const PER_MINUTE = 60;

	/**
	 * Adds one visit of today. A row that exists costs one query.
	 *
	 * @param string $kind Kind.
	 * @param string $name Name.
	 * @param string $path Path, already clean.
	 * @return void
	 */
	public static function add( $kind, $name, $path ) {
		global $wpdb;
		$day   = self::today();
		$name  = mb_substr( $name, 0, 60 );
		$quiet = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1 WHERE day = %s AND kind = %s AND name = %s AND path_hash = %s', self::table(), $day, $kind, $name, self::hash( $path ) ) );
		if ( 0 === $done ) {
			$new = '' !== $path && self::in_minute( $day, $kind, $name ) && self::has_room( $day, $kind, $name );
			if ( ! $new || ! self::insert( array( array( $day, $kind, $name, $path, 1 ) ) ) ) {
				self::insert( array( array( $day, $kind, $name, '', 1 ) ) ); // Also what the charset of the table does not accept.
			}
		}
		$wpdb->suppress_errors( $quiet );
	}

	/**
	 * Adds to several rows in one statement: all of them or none.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string, 3: string, 4: int}> $rows   Day, kind, name, path and total.
	 * @param array{0: string, 1: string, 2: int}|null                              $marker Name, position and total of a marker kept with them.
	 * @return bool
	 */
	public static function insert( array $rows, $marker = null ) {
		global $wpdb;
		$sql = array();
		foreach ( $rows as $row ) {
			$sql[] = $wpdb->prepare( '(%s, %s, %s, %s, %s, %d)', $row[0], $row[1], $row[2], $row[3], self::hash( $row[3] ), $row[4] );
		}
		if ( $marker ) {
			$sql[] = $wpdb->prepare( '(%s, %s, %s, %s, %s, %d)', '1970-01-01', self::MARKER, $marker[0], $marker[1], self::MARKER, $marker[2] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Table of the plugin; each row is prepared above.
		return ! $sql || false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, kind, name, path, path_hash, hits) VALUES ', self::table() ) . implode( ',', $sql ) . ' ON DUPLICATE KEY UPDATE path = VALUES(path), hits = hits + VALUES(hits)' );
	}

	/**
	 * Position and total of a marker.
	 *
	 * @param string $name Name.
	 * @return array{0: int, 1: int}
	 */
	public static function marker( $name ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT path, hits FROM %i WHERE day = %s AND kind = %s AND name = %s', self::table(), '1970-01-01', self::MARKER, $name ) );
		$wpdb->suppress_errors( $quiet );
		return $row ? array( (int) $row->path, (int) $row->hits ) : array( 0, 0 );
	}

	/**
	 * Whether a day still accepts another address.
	 *
	 * @param string $day  Day.
	 * @param string $kind Kind.
	 * @param string $name Name.
	 * @param int    $more Addresses about to enter that are not in the table yet.
	 * @return bool
	 */
	public static function has_room( $day, $kind, $name, $more = 0 ) {
		global $wpdb;
		$limit = self::limit();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$count = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, SUM(day = %s) AS today FROM %i WHERE kind = %s AND name = %s AND path_hash <> %s', $day, self::table(), $kind, $name, self::hash( '' ) ) );
		return $count && (int) $count->total + $more < $limit && (int) $count->today + $more < self::per_day( $limit );
	}

	/**
	 * Deletes what is older than the retention, and sums the oldest days of what is near the limit.
	 * The totals stay the same until they expire.
	 *
	 * @return void
	 */
	public static function prune() {
		global $wpdb;
		$days  = max( 1, (int) apply_filters( 'faciro_log_retention_days', 90 ) );
		$quiet = $wpdb->suppress_errors();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kind <> %s AND day < %s', self::table(), self::MARKER, self::ago( $days ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kind = %s AND path_hash <> %s', self::table(), self::MINUTE, gmdate( 'YmdHi' ) ) );
		$limit  = self::limit();
		$target = $limit - self::per_day( $limit );
		$groups = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, name, COUNT(*) AS total FROM %i WHERE path_hash <> %s AND kind NOT IN ( %s, %s ) GROUP BY kind, name HAVING COUNT(*) > %d', self::table(), self::hash( '' ), self::MINUTE, self::MARKER, $target ) );
		// phpcs:enable
		foreach ( $groups as $group ) {
			$total = (int) $group->total;
			while ( $total > $target ) {
				$gone = self::fold( (string) $group->kind, (string) $group->name );
				if ( ! $gone ) {
					break;
				}
				$total -= $gone;
			}
		}
		$wpdb->suppress_errors( $quiet );
	}

	/**
	 * Sums the oldest day, today apart, in the empty path.
	 *
	 * @param string $kind Kind.
	 * @param string $name Name.
	 * @return int Rows that left.
	 */
	private static function fold( $kind, $name ) {
		global $wpdb;
		$rest = self::hash( '' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$day = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i WHERE kind = %s AND name = %s AND path_hash <> %s AND day < %s', self::table(), $kind, $name, $rest, self::today() ) );
		if ( ! $day ) {
			return 0;
		}
		$wpdb->query( 'START TRANSACTION' );
		$sum  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(hits) FROM %i WHERE day = %s AND kind = %s AND name = %s AND path_hash <> %s', self::table(), $day, $kind, $name, $rest ) );
		$gone = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s AND kind = %s AND name = %s AND path_hash <> %s', self::table(), $day, $kind, $name, $rest ) );
		$done = $gone && self::insert( array( array( $day, $kind, $name, '', $sum ) ) );
		if ( $done ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		// phpcs:enable
		return $done ? $gone : 0;
	}

	/**
	 * Totals by kind and name.
	 *
	 * @return array<int, array<string, mixed>>|null kind, name, total, today, week, month and last. Null when the table cannot be read.
	 */
	public static function totals() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, name, SUM(hits) AS total, SUM(IF(day >= %s, hits, 0)) AS today, SUM(IF(day >= %s, hits, 0)) AS week, SUM(IF(day >= %s, hits, 0)) AS month, MAX(day) AS last FROM %i WHERE kind NOT IN ( %s, %s ) GROUP BY kind, name ORDER BY total DESC, name', self::today(), self::ago( 6 ), self::ago( 29 ), self::table(), self::MINUTE, self::MARKER ), ARRAY_A );
		$failed = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $quiet );
		if ( $failed || ! is_array( $rows ) ) {
			return null;
		}
		foreach ( $rows as $index => $row ) {
			foreach ( array( 'total', 'today', 'week', 'month' ) as $column ) {
				$rows[ $index ][ $column ] = (int) $row[ $column ];
			}
		}
		return $rows;
	}

	/**
	 * Sum of the last days, by kind.
	 *
	 * @param int $days Days, counting today.
	 * @return array<string, int>
	 */
	public static function by_kind( $days ) {
		global $wpdb;
		$sums  = array();
		$quiet = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, SUM(hits) AS total FROM %i WHERE kind NOT IN ( %s, %s ) AND day >= %s GROUP BY kind', self::table(), self::MINUTE, self::MARKER, self::ago( max( 1, (int) $days ) - 1 ) ) );
		$wpdb->suppress_errors( $quiet );
		foreach ( $rows as $row ) {
			$sums[ 'k' . $row->kind ] = (int) $row->total; // A letter first: "404" as a key would be a number.
		}
		return $sums;
	}

	/**
	 * Sum of each day of a kind, the oldest first, with zero in the days without records.
	 *
	 * @param string $kind Kind.
	 * @param int    $days Days, counting today.
	 * @return array<string, int>
	 */
	public static function by_day( $kind, $days ) {
		global $wpdb;
		$sums = array();
		for ( $left = max( 1, (int) $days ) - 1; $left >= 0; $left-- ) {
			$sums[ self::ago( $left ) ] = 0;
		}
		$quiet = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(hits) AS total FROM %i WHERE kind = %s AND day >= %s GROUP BY day', self::table(), $kind, (string) array_key_first( $sums ) ) );
		$wpdb->suppress_errors( $quiet );
		foreach ( $rows as $row ) {
			if ( isset( $sums[ $row->day ] ) ) {
				$sums[ $row->day ] = (int) $row->total;
			}
		}
		return $sums;
	}

	/**
	 * Addresses of a kind, the most requested first.
	 *
	 * @param string $kind     Kind.
	 * @param string $name     Name.
	 * @param int    $days     Days, counting today.
	 * @param int    $page     Page.
	 * @param int    $per_page Rows, up to 100.
	 * @return array{total: int, items: array<int, array<string, mixed>>} Items have id, path, hits, days, first and last.
	 */
	public static function paths( $kind, $name, $days, $page = 1, $per_page = 20 ) {
		global $wpdb;
		$per_page = max( 1, min( 100, (int) $per_page ) );
		$from     = self::ago( max( 1, min( 3650, (int) $days ) ) - 1 );
		$quiet    = $wpdb->suppress_errors();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT path_hash) FROM %i WHERE kind = %s AND name = %s AND day >= %s', self::table(), $kind, $name, $from ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT path_hash AS id, MAX(path) AS path, SUM(hits) AS hits, COUNT(*) AS days, MIN(day) AS first, MAX(day) AS last FROM %i WHERE kind = %s AND name = %s AND day >= %s GROUP BY path_hash ORDER BY hits DESC, last DESC, path_hash LIMIT %d OFFSET %d', self::table(), $kind, $name, $from, $per_page, ( max( 1, (int) $page ) - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		$wpdb->suppress_errors( $quiet );
		$items = array();
		foreach ( (array) $rows as $row ) {
			$row['hits'] = (int) $row['hits'];
			$row['days'] = (int) $row['days'];
			$items[]     = $row;
		}
		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Deletes the records of a kind, or of one address of it.
	 *
	 * @param string      $kind Kind.
	 * @param string|null $id   Fingerprint of the address; null for everything.
	 * @return int|false Rows deleted.
	 */
	public static function delete( $kind, $id = null ) {
		global $wpdb;
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return false; // A marker that leaves would convert everything again.
		}
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE kind = %s', self::table(), $kind );
		if ( null !== $id ) {
			$sql .= $wpdb->prepare( ' AND path_hash = %s', $id );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table of the plugin; prepared above.
		$gone = $wpdb->query( $sql );
		return is_int( $gone ) ? $gone : false;
	}

	/**
	 * Deletes a marker.
	 *
	 * @param string $name Name.
	 * @return void
	 */
	public static function forget_marker( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kind = %s AND name = %s', self::table(), self::MARKER, $name ) );
	}

	/**
	 * Name of the table.
	 *
	 * @return string
	 */
	public static function table() {
		return Tables::name( 'hits' );
	}

	/**
	 * Fingerprint of a path.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function hash( $path ) {
		return sha1( $path );
	}

	/**
	 * Day of the site.
	 *
	 * @return string
	 */
	public static function today() {
		return self::ago( 0 );
	}

	/**
	 * Addresses kept one by one, of each kind and name.
	 *
	 * @return int
	 */
	private static function limit() {
		return max( 1, (int) apply_filters( 'faciro_log_max_rows', 5000 ) );
	}

	/**
	 * A day before today.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function ago( $days ) {
		return gmdate( 'Y-m-d', (int) strtotime( wp_date( 'Y-m-d' ) . ' 00:00:00 UTC' ) - $days * DAY_IN_SECONDS );
	}

	/**
	 * Part of the limit that one day can take.
	 *
	 * @param int $limit Limit.
	 * @return int
	 */
	private static function per_day( $limit ) {
		return max( 1, (int) ceil( $limit / 10 ) );
	}

	/**
	 * Whether a new address fits in this minute.
	 *
	 * @param string $day  Day.
	 * @param string $kind Kind.
	 * @param string $name Name.
	 * @return bool
	 */
	private static function in_minute( $day, $kind, $name ) {
		global $wpdb;
		$minute = gmdate( 'YmdHi' );
		$group  = self::hash( $kind . ' ' . $name );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT hits FROM %i WHERE day = %s AND kind = %s AND name = %s AND path_hash = %s', self::table(), $day, self::MINUTE, $group, $minute ) ) >= self::PER_MINUTE ) {
			return false; // Full: a flood of new addresses writes no more than its sum.
		}
		$count = $wpdb->prepare( 'UPDATE %i SET hits = hits + 1 WHERE day = %s AND kind = %s AND name = %s AND path_hash = %s AND hits < %d', self::table(), $day, self::MINUTE, $group, $minute, self::PER_MINUTE );
		if ( 1 === $wpdb->query( $count ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared in the line above.
			return true;
		}
		if ( 1 !== $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (day, kind, name, path, path_hash, hits) VALUES (%s, %s, %s, %s, %s, 1)', self::table(), $day, self::MINUTE, $group, '', $minute ) ) ) {
			return (bool) $wpdb->query( $count ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Full, or another visit of the same second created the row.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kind = %s AND name = %s AND path_hash <> %s', self::table(), self::MINUTE, $group, $minute ) );
		// phpcs:enable
		return true;
	}
}
