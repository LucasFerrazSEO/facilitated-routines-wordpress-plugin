<?php
/**
 * Steps of the migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

use FacilitatedRoutines\Modules\Traffic\Converter;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each step can run again at any time and adds nothing twice. It returns how many items it did in
 * this call and whether there is more, or an error.
 */
class Steps {


	/**
	 * Steps in order: id => whether its failure stops the plugin in read-only mode.
	 */
	const ALL = array(
		'tables'       => true,
		'options'      => true,
		'translations' => false,
		'log_404'      => true,
		'log_ai'       => true,
	);

	/**
	 * Creates the tables.
	 *
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	public static function tables() {
		if ( ! Tables::install() ) {
			/* translators: %s: names of tables. */
			return self::error( sprintf( __( 'Tables missing: %s.', 'facilitated-routines' ), implode( ', ', Tables::missing() ) ) );
		}
		return self::result( 0 );
	}

	/**
	 * Copies the options to faciro_settings and checks the copy.
	 *
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	public static function options() {
		Repository::copy();
		wp_cache_delete( Repository::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$wrong = Repository::differences();
		if ( $wrong ) {
			/* translators: %s: names of settings. */
			return self::error( sprintf( __( 'The copy of these settings is different: %s.', 'facilitated-routines' ), implode( ', ', array_slice( $wrong, 0, 10 ) ) ) );
		}
		return self::result( count( Repository::stored()['base'] ) );
	}

	/**
	 * Deletes the translations that versions up to 2.6.47 copied to the languages folder, only the
	 * files identical to the distributed ones. The folder is of the whole installation.
	 *
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	public static function translations() {
		if ( ! is_main_site() ) {
			return self::result( 0 );
		}
		$known = require __DIR__ . '/translations.php';
		$stuck = array();
		$done  = 0;
		foreach ( (array) glob( WP_CONTENT_DIR . '/languages/plugins/facilitated-routines-*' ) as $file ) {
			$file = (string) $file;
			if ( ! preg_match( '~/facilitated-routines-[a-z]{2,3}[_-][A-Z]{2}\.(mo|po)$~', $file ) || is_link( $file ) || ! is_file( $file ) || filesize( $file ) > MB_IN_BYTES || ! in_array( hash_file( 'sha256', $file ), $known, true ) ) {
				continue;
			}
			wp_delete_file( $file );
			clearstatcache( true, $file );
			if ( file_exists( $file ) ) {
				$stuck[] = basename( $file );
			} else {
				++$done;
			}
		}
		if ( $stuck ) {
			/* translators: %s: file names. */
			return self::error( sprintf( __( 'Old translation files that could not be deleted: %s.', 'facilitated-routines' ), implode( ', ', $stuck ) ) );
		}
		return self::result( $done );
	}

	/**
	 * Adds the old 404 log to the counts by path and day, without address or identification of visitors.
	 * What is of today waits for the daily event of tomorrow.
	 *
	 * @param bool $today Also what is of today.
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	public static function log_404( $today = false ) {
		return self::convert( Converter::NOT_FOUND, $today );
	}

	/**
	 * Adds the AI log of the previous versions to the counts by platform and day.
	 *
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	public static function log_ai() {
		return self::convert( Converter::AI, false );
	}

	/**
	 * Some batches of the two logs, outside the migration.
	 *
	 * @return void
	 */
	public static function both_logs() {
		foreach ( array( 'log_404', 'log_ai' ) as $step ) {
			$left = 20;
			do {
				$result = call_user_func( array( __CLASS__, $step ) );
			} while ( ! is_wp_error( $result ) && $result['more'] && --$left );
		}
	}

	/**
	 * One batch of an old log. The position is stored by the statement that stores the sums, so that
	 * neither a failure nor a return to a previous version counts twice.
	 *
	 * @param string $source Source of the converter.
	 * @param bool   $today  Also what is of today.
	 * @return array{done: int, more: bool}|\WP_Error
	 */
	private static function convert( $source, $today ) {
		global $wpdb;
		$quiet  = $wpdb->suppress_errors();
		$result = Converter::step( $source, $today );
		$wpdb->suppress_errors( $quiet );
		if ( ! is_wp_error( $result ) ) {
			return array(
				'done' => $result['done'],
				'more' => 'running' === $result['status'],
			);
		}
		if ( 'faciro_busy' === $result->get_error_code() ) {
			usleep( 200000 ); // Another request is in a batch: it is not a failure.
			return array(
				'done' => 0,
				'more' => true,
			);
		}
		return self::error( $result->get_error_message() );
	}

	/**
	 * A step that ended.
	 *
	 * @param int $done Items.
	 * @return array{done: int, more: bool}
	 */
	private static function result( $done ) {
		return array(
			'done' => $done,
			'more' => false,
		);
	}

	/**
	 * A failure.
	 *
	 * @param string $text Text.
	 * @return \WP_Error
	 */
	private static function error( $text ) {
		return new \WP_Error( 'faciro_migration', $text );
	}
}
