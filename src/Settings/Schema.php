<?php
/**
 * What can be set.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Settings;

use FacilitatedRoutines\Modules\Legacy\Sitemap\Sources;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keys, types and limits of the settings. A key is the name of the old option without "faciro_".
 */
class Schema {

	const VERSION = 1;

	/**
	 * Switches stored in their own option, as in the previous versions.
	 */
	const SWITCHES = array(
		'rename_on_upload',
		'fill_image_title',
		'fill_image_description',
		'fill_image_caption',
		'remove_metadata',
		'hide_wp_version',
		'disable_heartbeat',
		'disable_dashicons_front',
		'remove_shortlink',
		'disable_embed',
		'disable_xmlrpc',
		'remove_rsd',
		'remove_fse_global_styles',
		'remove_emojis',
		'remove_header_info',
		'strip_version_assets',
		'hide_login_errors',
		'hide_admin_bar',
		'prevent_multisite_signup',
		'remove_x_pingback',
		'disable_rankmath_sitemap_cache',
		'sec_uploads_htaccess',
		'sec_remove_readme',
		'seo_alt_title_images',
		'seo_noreferrer_external',
		'seo_nofollow_external',
		'seo_external_new_tabs',
		'404_monitor_enabled',
		'ia_track_enabled',
		'sitemap_enabled',
	);

	/**
	 * Switches that write files of the site: only who may edit those files changes them.
	 */
	const FILES = array( 'sec_uploads_htaccess', 'sec_remove_readme' );

	/**
	 * Settings that only exist from this version on.
	 */
	const OWN = array(
		'journal_days'    => 30,
		'quarantine_days' => 30,
		'schedule'        => array(),
	);

	/**
	 * Every key with its type: switch, choice, roles, number or schedule.
	 *
	 * @return array<string, string>
	 */
	public static function types() {
		$types = array_fill_keys( self::SWITCHES, 'switch' );

		$types['feed_block']      = 'choice';
		$types['admin_bar_roles'] = 'roles';
		foreach ( self::sitemap_keys() as $key ) {
			$types[ $key ] = 'switch';
		}
		$types['journal_days']    = 'number';
		$types['quarantine_days'] = 'number';
		$types['schedule']        = 'schedule';
		return $types;
	}

	/**
	 * Type of a key, or an empty string when it does not exist.
	 *
	 * @param mixed $key Key.
	 * @return string
	 */
	public static function type( $key ) {
		if ( ! is_string( $key ) ) {
			return '';
		}
		if ( in_array( $key, self::SWITCHES, true ) ) {
			return 'switch';
		}
		$types = self::types();
		return isset( $types[ $key ] ) ? $types[ $key ] : '';
	}

	/**
	 * Whether the key lives in an option of the previous versions.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_legacy( $key ) {
		return ! array_key_exists( $key, self::OWN );
	}

	/**
	 * Option of a key of the previous versions.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function option( $key ) {
		return 'faciro_' . $key;
	}

	/**
	 * Key of an option, or an empty string.
	 *
	 * @param mixed $option Option.
	 * @return string
	 */
	public static function key_of( $option ) {
		if ( ! is_string( $option ) || 0 !== strpos( $option, 'faciro_' ) ) {
			return '';
		}
		$key = substr( $option, 7 );
		return '' !== self::type( $key ) && self::is_legacy( $key ) ? $key : '';
	}

	/**
	 * Converts a value sent from outside. Nothing is guessed: what is not of the type is refused.
	 *
	 * @param mixed $key   Key.
	 * @param mixed $value Value.
	 * @return mixed|\WP_Error
	 */
	public static function clean( $key, $value ) {
		$type = self::type( $key );
		if ( '' === $type ) {
			/* translators: %s: name of a setting. */
			return new \WP_Error( 'faciro_unknown_setting', sprintf( __( 'Unknown setting: "%s".', 'facilitated-routines' ), is_string( $key ) ? $key : '' ), array( 'status' => 400 ) );
		}
		$method = 'clean_' . $type;
		$clean  = self::$method( $value );
		if ( null === $clean ) {
			/* translators: %s: name of a setting. */
			return new \WP_Error( 'faciro_invalid_value', sprintf( __( 'The value of "%s" is not valid.', 'facilitated-routines' ), $key ), array( 'status' => 400 ) );
		}
		return $clean;
	}

	/**
	 * On or off.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	private static function clean_switch( $value ) {
		if ( is_bool( $value ) ) {
			return (int) $value;
		}
		return in_array( $value, array( 0, 1, '0', '1' ), true ) ? (int) $value : null;
	}

	/**
	 * Feeds: 0, 1, or "ask" while the question has no answer.
	 *
	 * @param mixed $value Value.
	 * @return int|string|null
	 */
	private static function clean_choice( $value ) {
		if ( 'keep' === $value ) {
			return 0;
		}
		return 'ask' === $value ? 'ask' : self::clean_switch( $value );
	}

	/**
	 * Roles that exist.
	 *
	 * @param mixed $value Value.
	 * @return string[]|null
	 */
	private static function clean_roles( $value ) {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return null;
		}
		foreach ( $value as $role ) {
			if ( ! is_string( $role ) || ! wp_roles()->is_role( $role ) ) {
				return null;
			}
		}
		$value = array_values( array_unique( $value ) );
		return array_values( array_intersect( array_keys( wp_roles()->roles ), $value ) );
	}

	/**
	 * Days.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	private static function clean_number( $value ) {
		return is_int( $value ) && $value >= 7 && $value <= 365 ? $value : null;
	}

	/**
	 * Tasks and how often they run.
	 *
	 * @param mixed $value Value.
	 * @return array<string, string>|null
	 */
	private static function clean_schedule( $value ) {
		if ( ! is_array( $value ) || count( $value ) > 50 ) {
			return null;
		}
		foreach ( $value as $task => $every ) {
			if ( ! is_string( $task ) || ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $task ) || ! in_array( $every, array( 'off', 'daily', 'weekly' ), true ) ) {
				return null;
			}
		}
		ksort( $value );
		return $value;
	}

	/**
	 * Keys of the sources of the sitemap, on sites that use it.
	 *
	 * @return string[]
	 */
	private static function sitemap_keys() {
		if ( ! (int) get_option( 'faciro_sitemap_enabled', 0 ) && 1 !== (int) get_option( 'faciro_sitemap_offer', 0 ) ) {
			return array();
		}
		$keys = array();
		foreach ( Sources::all() as $source ) {
			$keys[] = substr( $source['option'], 7 );
		}
		return array_values( array_diff( $keys, self::SWITCHES ) );
	}
}
