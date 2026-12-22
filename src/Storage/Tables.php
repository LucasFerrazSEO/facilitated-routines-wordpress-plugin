<?php
/**
 * Tables of the plugin.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the tables. The schema has its own version: dbDelta only runs when it changes or a table is missing.
 */
class Tables {

	const VERSION = 3;
	const OPTION  = 'faciro_schema';
	const NAMES   = array( 'jobs', 'journal', 'quarantine', 'links', 'hits', 'uses', 'moves', 'content', 'pages', 'findings' );

	/**
	 * Logs of the previous versions. This version neither creates nor writes them: they leave after the notice.
	 */
	const LEGACY = array( '404_logs', 'ia_track' );

	/**
	 * Name of a table of this site.
	 *
	 * @param string $name One of NAMES.
	 * @return string
	 */
	public static function name( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'faciro_' . $name;
	}

	/**
	 * Tables that do not exist.
	 *
	 * @return string[]
	 */
	public static function missing() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		$found = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'faciro_' ) . '%' ) );
		$found = array_map( 'strtolower', $found );
		$out   = array();
		foreach ( self::NAMES as $name ) {
			if ( ! in_array( strtolower( self::name( $name ) ), $found, true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Columns of a table; empty when it does not exist.
	 *
	 * @param string $name Table, without prefix.
	 * @return string[]
	 */
	public static function columns( $name ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		$found = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', self::name( $name ) ) );
		$wpdb->suppress_errors( $quiet );
		return $found;
	}

	/**
	 * Creates or updates the tables when needed. Called on activation and when the version of the plugin changes.
	 *
	 * @return bool Whether every table is there.
	 */
	public static function install() {
		if ( self::VERSION === (int) get_option( self::OPTION, 0 ) && ! self::missing() ) {
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::statements() as $sql ) {
			dbDelta( $sql );
		}
		if ( self::missing() ) {
			return false;
		}
		update_option( self::OPTION, self::VERSION, true );
		return true;
	}

	/**
	 * Tries again when a creation failed, at most once an hour.
	 *
	 * @return void
	 */
	public static function retry() {
		if ( self::is_ready() || get_transient( 'faciro_schema_retry' ) ) {
			return;
		}
		set_transient( 'faciro_schema_retry', 1, HOUR_IN_SECONDS );
		if ( self::install() ) {
			delete_transient( 'faciro_schema_retry' );
		}
	}

	/**
	 * Whether the tables were created in the current version.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return self::VERSION === (int) get_option( self::OPTION, 0 );
	}

	/**
	 * Definitions for dbDelta. Every date is in UTC, except the day of the hits, which is the one of the site.
	 *
	 * @return string[]
	 */
	private static function statements() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$jobs    = self::name( 'jobs' );
		$journal = self::name( 'journal' );
		$held    = self::name( 'quarantine' );
		$links   = self::name( 'links' );
		$hits    = self::name( 'hits' );
		$uses    = self::name( 'uses' );
		$moves   = self::name( 'moves' );
		$content = self::name( 'content' );
		$pages   = self::name( 'pages' );
		$finds   = self::name( 'findings' );
		return array(
			"CREATE TABLE $jobs (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(40) NOT NULL,
				status varchar(12) NOT NULL DEFAULT 'pending',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				args longtext NOT NULL,
				state longtext NOT NULL,
				payload longtext NOT NULL,
				total int(10) unsigned NOT NULL DEFAULT 0,
				done int(10) unsigned NOT NULL DEFAULT 0,
				errors int(10) unsigned NOT NULL DEFAULT 0,
				lock_token varchar(40) NOT NULL DEFAULT '',
				lock_until bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY type_status (type,status),
				KEY status_date (status,updated_at),
				KEY user_id (user_id)
			) $charset;",
			"CREATE TABLE $journal (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				batch varchar(40) NOT NULL,
				plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
				operation varchar(40) NOT NULL,
				object_type varchar(20) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				object_key varchar(191) NOT NULL DEFAULT '',
				label varchar(255) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(12) NOT NULL DEFAULT 'pending',
				before_value longtext NOT NULL,
				after_hash varchar(64) NOT NULL DEFAULT '',
				revision_id bigint(20) unsigned NOT NULL DEFAULT 0,
				quarantine_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				undone_at datetime DEFAULT NULL,
				undone_by bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY batch (batch),
				KEY plan_id (plan_id),
				KEY object_ref (object_type,object_id),
				KEY user_id (user_id),
				KEY expires_at (expires_at)
			) $charset;",
			"CREATE TABLE $held (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token varchar(64) NOT NULL,
				path varchar(700) NOT NULL,
				size bigint(20) unsigned NOT NULL DEFAULT 0,
				hash varchar(64) NOT NULL DEFAULT '',
				attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(12) NOT NULL DEFAULT 'moving',
				created_at datetime NOT NULL,
				changed_at datetime DEFAULT NULL,
				expires_at datetime NOT NULL,
				notified_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY status_date (status,expires_at),
				KEY attachment_id (attachment_id)
			) $charset;",
			"CREATE TABLE $links (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				url text NOT NULL,
				url_hash varchar(40) NOT NULL,
				kind varchar(12) NOT NULL DEFAULT '',
				host varchar(191) NOT NULL DEFAULT '',
				page_hash varchar(40) NOT NULL DEFAULT '',
				target_id bigint(20) unsigned NOT NULL DEFAULT 0,
				resolved tinyint(1) unsigned NOT NULL DEFAULT 0,
				state varchar(20) NOT NULL DEFAULT '',
				checks int(10) unsigned NOT NULL DEFAULT 0,
				first_failed_at datetime DEFAULT NULL,
				failed_at datetime DEFAULT NULL,
				checked_at datetime DEFAULT NULL,
				due_at bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY post_url (post_id,url_hash),
				KEY url_hash (url_hash),
				KEY state (state),
				KEY target (target_id,post_id),
				KEY page_hash (page_hash),
				KEY resolved (resolved),
				KEY due (due_at,id),
				KEY host_checked (host,checked_at)
			) $charset;",
			"CREATE TABLE $content (
				post_id bigint(20) unsigned NOT NULL,
				print varchar(40) NOT NULL DEFAULT '',
				dirty int(10) unsigned NOT NULL DEFAULT 0,
				internal int(10) unsigned NOT NULL DEFAULT 0,
				external int(10) unsigned NOT NULL DEFAULT 0,
				no_title int(10) unsigned NOT NULL DEFAULT 0,
				same_title int(10) unsigned NOT NULL DEFAULT 0,
				no_alt int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (post_id),
				KEY dirty (dirty)
			) $charset;",
			"CREATE TABLE $hits (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				kind varchar(12) NOT NULL DEFAULT '',
				name varchar(60) NOT NULL DEFAULT '',
				path varchar(500) NOT NULL DEFAULT '',
				path_hash varchar(40) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_path (day,kind,name,path_hash),
				KEY kind_day (kind,day)
			) $charset;",
			"CREATE TABLE $uses (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(40) NOT NULL,
				piece bigint(20) unsigned NOT NULL DEFAULT 0,
				kind char(1) NOT NULL DEFAULT '',
				ref varchar(255) NOT NULL DEFAULT '',
				place bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY kind_ref (kind,ref(100)),
				KEY source_piece (source,piece)
			) $charset;",
			"CREATE TABLE $moves (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
				old_path varchar(700) NOT NULL,
				old_hash varchar(40) NOT NULL,
				new_path varchar(700) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY old_hash (old_hash),
				KEY attachment_id (attachment_id)
			) $charset;",
			"CREATE TABLE $pages (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(40) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				url text NOT NULL,
				status smallint(5) unsigned NOT NULL DEFAULT 0,
				error varchar(20) NOT NULL DEFAULT '',
				title_hash varchar(40) NOT NULL DEFAULT '',
				about_hash varchar(40) NOT NULL DEFAULT '',
				changed_at datetime DEFAULT NULL,
				read_at datetime NOT NULL,
				run bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY object_ref (kind,object_id),
				KEY title_hash (title_hash),
				KEY about_hash (about_hash),
				KEY error (error),
				KEY run (run)
			) $charset;",
			"CREATE TABLE $finds (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				page_id bigint(20) unsigned NOT NULL DEFAULT 0,
				code varchar(40) NOT NULL,
				level varchar(12) NOT NULL DEFAULT '',
				state varchar(12) NOT NULL DEFAULT 'open',
				proof text NOT NULL,
				print varchar(40) NOT NULL DEFAULT '',
				first_at datetime NOT NULL,
				last_at datetime NOT NULL,
				run bigint(20) unsigned NOT NULL DEFAULT 0,
				ignored_at datetime DEFAULT NULL,
				ignored_by bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY page_code (page_id,code),
				KEY state_level (state,level),
				KEY code_state (code,state),
				KEY ignored_by (ignored_by)
			) $charset;",
		);
	}
}
