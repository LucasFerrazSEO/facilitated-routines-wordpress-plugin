<?php
/**
 * Everything the plugin keeps in the site.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the removal of the plugin reaches. A module declares here what is not a table of Tables, an
 * option or a scheduled event that starts with "faciro_".
 */
class Inventory {

	const PREFIX = 'faciro_';

	/**
	 * Metadata keys, by type of object: post, term, user or comment.
	 */
	const META = array(
		'post' => array( '_faciro_new' ),
		'user' => array( 'faciro_welcome_skipped' ),
	);

	/**
	 * Run on each site before its tables leave, in this order: class and static method. Each one may return
	 * the tables and the options that have to stay, as array( 'tables' => array(), 'options' => array() ).
	 */
	const CLEANERS = array(
		array( 'FacilitatedRoutines\Security\Quarantine', 'leave' ),
		array( 'FacilitatedRoutines\Operations\MediaCleanOperation', 'release_all' ), // After the files went back.
	);

	/**
	 * Tables of the plugin, without the prefix of the site.
	 *
	 * @return string[]
	 */
	public static function tables() {
		return array_merge( Tables::NAMES, Tables::LEGACY );
	}

	/**
	 * Filter wpmu_drop_tables: a site of the network that is deleted takes its tables with it.
	 *
	 * @param mixed $tables  Tables.
	 * @param mixed $site_id Site.
	 * @return mixed
	 */
	public static function site_tables( $tables, $site_id = 0 ) {
		global $wpdb;
		if ( is_array( $tables ) && (int) $site_id > 0 ) {
			foreach ( self::tables() as $name ) {
				$tables[ 'faciro_' . $name ] = $wpdb->get_blog_prefix( (int) $site_id ) . 'faciro_' . $name;
			}
		}
		return $tables;
	}

	/**
	 * Options of the current site, with the transients.
	 *
	 * @return string[]
	 */
	public static function options() {
		global $wpdb;
		$names = array();
		foreach ( array( '', '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $before ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
			$names = array_merge( $names, (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $before . self::PREFIX ) . '%' ) ) );
		}
		return $names;
	}

	/**
	 * Scheduled events of the current site.
	 *
	 * @return string[]
	 */
	public static function hooks() {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, self::PREFIX ) ) {
					$hooks[ $hook ] = true;
				}
			}
		}
		return array_keys( $hooks );
	}

	/**
	 * Removes what the plugin keeps in the current site.
	 *
	 * @return void
	 */
	public static function remove() {
		global $wpdb;
		$keep = array(
			'tables'  => array(),
			'options' => array(),
		);
		foreach ( self::CLEANERS as $cleaner ) {
			$stay            = class_exists( $cleaner[0] ) ? (array) call_user_func( $cleaner ) : array();
			$keep['tables']  = array_merge( $keep['tables'], isset( $stay['tables'] ) ? (array) $stay['tables'] : array() );
			$keep['options'] = array_merge( $keep['options'], isset( $stay['options'] ) ? (array) $stay['options'] : array() );
		}
		foreach ( self::hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}
		// With an object cache there is no row of these to find.
		foreach ( array( 'module_errors', 'sitemap_layout', 'sitemap_changed', 'schema_retry', 'content_counts' ) as $name ) {
			delete_transient( self::PREFIX . $name );
		}
		foreach ( array_diff( self::options(), $keep['options'] ) as $name ) {
			delete_option( $name );
		}
		foreach ( self::META as $type => $keys ) {
			foreach ( $keys as $key ) {
				delete_metadata( $type, 0, $key, '', true );
			}
		}
		foreach ( array_diff( self::tables(), $keep['tables'] ) as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removal of the plugin's own data.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Tables::name( $name ) ) );
		}
	}

	/**
	 * Removes what the plugin keeps in the networks.
	 *
	 * @return void
	 */
	public static function remove_network() {
		global $wpdb;
		if ( ! is_multisite() ) {
			return;
		}
		foreach ( array( '', '_site_transient_', '_site_transient_timeout_' ) as $before ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT site_id, meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $before . self::PREFIX ) . '%' ) );
			foreach ( $rows as $row ) {
				delete_network_option( (int) $row->site_id, $row->meta_key );
			}
		}
	}
}
