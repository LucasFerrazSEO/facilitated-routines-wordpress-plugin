<?php
/**
 * Old logs, after the migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

use FacilitatedRoutines\Modules\Traffic\Converter;
use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The logs of the previous versions stay for 30 days, counted from the notice shown to who can manage
 * the site. Then their tables leave. Until then the retention of the logs goes on.
 */
class OldData {

	const DAYS    = 30;
	const SECONDS = 20;

	/**
	 * Tables that are still there: name => rows.
	 *
	 * @return array<string, int>
	 */
	public static function tables() {
		global $wpdb;
		$found = array();
		foreach ( Tables::LEGACY as $name ) {
			if ( Tables::columns( $name ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
				$found[ $name ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Tables::name( $name ) ) );
			}
		}
		return $found;
	}

	/**
	 * Applies the retention of the logs, as the previous versions did.
	 *
	 * @return void
	 */
	public static function prune() {
		foreach ( array_keys( self::tables() ) as $name ) {
			faciro_prune_log( Tables::name( $name ), '404_logs' === $name ? 'timestamp' : 'visit_date', Hits::marker( '404_logs' === $name ? Converter::NOT_FOUND : Converter::AI )[0] );
		}
	}

	/**
	 * Whether a version up to 2.6.47 ran after the migration. It leaves no mark of its version, but only
	 * it writes the address of the visitor. By id, and not by date, which a change of clock moves.
	 *
	 * @return bool
	 */
	public static function returned() {
		return self::last_id() > State::get()['last_id'];
	}

	/**
	 * Last row of the log of 404 with an address.
	 *
	 * @return int
	 */
	public static function last_id() {
		global $wpdb;
		if ( ! in_array( 'ip_address', Tables::columns( '404_logs' ), true ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE ip_address <> '' ORDER BY id DESC LIMIT 1", Tables::name( '404_logs' ) ) );
	}

	/**
	 * What to show.
	 *
	 * @return array{rows: int, notified: int, expires: int}
	 */
	public static function summary() {
		$state = State::get();
		$rows  = 'done' === $state['status'] ? self::tables() : array();
		return array(
			'rows'     => array_sum( $rows ),
			'notified' => $state['notified'],
			'expires'  => array_sum( $rows ) && $state['notified'] ? $state['notified'] + self::DAYS * DAY_IN_SECONDS : 0,
		);
	}

	/**
	 * The notice was shown to who can manage the site.
	 *
	 * @return void
	 */
	public static function notice_shown() {
		if ( ! State::get()['notified'] ) {
			State::put( array( 'notified' => time() ) );
		}
	}

	/**
	 * Deletes when the time of the notice is over. Tables without rows need no notice.
	 *
	 * @return void
	 */
	public static function expire() {
		$notified = State::get()['notified'];
		$tables   = self::tables();
		if ( $tables && ( ! array_sum( $tables ) || ( $notified && $notified + self::DAYS * DAY_IN_SECONDS < time() ) ) ) {
			self::delete();
		}
	}

	/**
	 * Deletes now. Nothing leaves before being added up, what is of today too.
	 *
	 * @return int|\WP_Error Tables deleted.
	 */
	public static function delete() {
		global $wpdb;
		if ( 'done' !== State::get()['status'] ) {
			return new \WP_Error( 'faciro_migration', __( 'The migration did not end.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		$changed  = 0;
		$deadline = microtime( true ) + self::SECONDS;
		foreach ( array_keys( self::tables() ) as $name ) {
			do {
				$result = '404_logs' === $name ? Steps::log_404( true ) : Steps::log_ai();
			} while ( ! is_wp_error( $result ) && $result['more'] && microtime( true ) < $deadline );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $result['more'] ) {
				return new \WP_Error( 'faciro_migration', __( 'The old logs are still being added up. Try again in a moment.', 'facilitated-routines' ), array( 'status' => 409 ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Table of the plugin.
			if ( false === $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Tables::name( $name ) ) ) ) {
				return new \WP_Error( 'faciro_migration', __( 'An old log could not be deleted.', 'facilitated-routines' ) );
			}
			Hits::forget_marker( '404_logs' === $name ? Converter::NOT_FOUND : Converter::AI ); // A previous version would number its rows from the start.
			++$changed;
		}
		if ( $changed ) {
			State::put( array( 'last_id' => 0 ) ); // The numbers may start again.
			/* translators: %d: number of tables. */
			faciro_note( 'migration', 'log', sprintf( __( 'Old logs deleted: %d', 'facilitated-routines' ), $changed ) );
		}
		return $changed;
	}
}
