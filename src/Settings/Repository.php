<?php
/**
 * Reads and writes the settings.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Settings;

use FacilitatedRoutines\Migration\State;
use FacilitatedRoutines\Modules\Legacy\Sitemap\Sources;
use FacilitatedRoutines\Security\Journal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The source is faciro_settings. The options of the previous versions stay, always with the same
 * values, until 3.2: going back loses nothing. With each value goes the one the option had then
 * ("base"): an option different from its base was changed by a previous version and is worth more.
 * With the migration turned back (State "source"), the options are the source again.
 */
class Repository {

	const OPTION = 'faciro_settings';

	/**
	 * Above zero, changes do not enter the history.
	 *
	 * @var int
	 */
	private static $quiet = 0;

	/**
	 * Changes of this request waiting for the copy.
	 *
	 * @var bool
	 */
	private static $changed = false;

	/**
	 * Entries of the history created by this request share the batch.
	 *
	 * @var string
	 */
	private static $batch = '';

	/**
	 * Value of a setting, in its type.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		if ( ! Schema::is_legacy( $key ) ) {
			$stored = self::stored();
			$value  = isset( $stored['values'][ $key ] ) ? Schema::clean( $key, $stored['values'][ $key ] ) : null;
			return null === $value || is_wp_error( $value ) ? Schema::OWN[ $key ] : $value;
		}
		$value  = self::legacy( $key );
		$stored = self::stored();
		if ( ! array_key_exists( $key, $stored['base'] ) || ! isset( $stored['values'][ $key ] ) || $stored['base'][ $key ] !== $value || $stored['values'][ $key ] === $value || ( class_exists( State::class ) && 'settings' !== State::get()['source'] ) ) {
			return $value;
		}
		$own = Schema::clean( $key, $stored['values'][ $key ] );
		return is_wp_error( $own ) ? $value : $own;
	}

	/**
	 * Value of the option of the previous versions, in its type.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function legacy( $key ) {
		$value = get_option( Schema::option( $key ), null );
		if ( null === $value ) {
			return self::missing( $key );
		}
		if ( 'roles' === Schema::type( $key ) ) {
			return array_values( array_filter( (array) $value, 'is_string' ) );
		}
		if ( 'choice' === Schema::type( $key ) && 'ask' === $value ) {
			return 'ask';
		}
		return (int) (bool) (int) ( is_scalar( $value ) ? $value : 0 );
	}

	/**
	 * Every setting.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$all = array();
		foreach ( array_keys( Schema::types() ) as $key ) {
			$all[ $key ] = self::get( $key );
		}
		return $all;
	}

	/**
	 * Writes a setting already accepted by the schema.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return true|\WP_Error
	 */
	public static function set( $key, $value ) {
		$value = Schema::clean( $key, $value );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		if ( Schema::is_legacy( $key ) ) {
			update_option( Schema::option( $key ), $value, true );
		} else {
			$stored                   = self::stored();
			$stored['values'][ $key ] = $value;
			update_option( self::OPTION, $stored, true );
		}
		if ( self::get( $key ) !== $value ) {
			/* translators: %s: name of a setting. */
			return new \WP_Error( 'faciro_not_saved', sprintf( __( '"%s" was not saved: the site refused the value.', 'facilitated-routines' ), $key ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Runs without writing to the history: who calls writes its own entry.
	 *
	 * @param callable $callback What to run.
	 * @return mixed
	 */
	public static function quietly( $callback ) {
		++self::$quiet;
		try {
			return call_user_func( $callback );
		} finally {
			--self::$quiet;
		}
	}

	/**
	 * Hook of updated_option and added_option, only for options of the plugin.
	 *
	 * @param string $option Option.
	 * @param mixed  $before Value before; null when the option did not exist.
	 * @param mixed  $after  Value after.
	 * @return void
	 */
	public static function changed( $option, $before, $after ) {
		$key = Schema::key_of( $option );
		if ( '' === $key ) {
			return;
		}
		if ( ! self::$changed ) {
			self::$changed = true;
			add_action( 'shutdown', array( __CLASS__, 'copy' ), 1 );
		}
		if ( self::$quiet || ! get_current_user_id() || self::plain( $before ) === self::plain( $after ) ) {
			return;
		}
		if ( '' === self::$batch ) {
			self::$batch = Journal::new_batch();
		}
		Journal::record(
			array(
				'batch'       => self::$batch,
				'operation'   => 'settings',
				'object_type' => 'setting',
				'object_key'  => $key,
				'label'       => $key,
				'before'      => (string) wp_json_encode( null === $before ? null : self::typed( $key, $before ) ),
				'after'       => (string) wp_json_encode( self::typed( $key, $after ) ),
			)
		);
	}

	/**
	 * Keys whose copy is not equal to the option.
	 *
	 * @return string[]
	 */
	public static function differences() {
		$stored = self::stored();
		$wrong  = array();
		foreach ( array_keys( Schema::types() ) as $key ) {
			if ( ! Schema::is_legacy( $key ) ) {
				continue;
			}
			$value = self::legacy( $key );
			if ( ! isset( $stored['values'][ $key ] ) || $value !== $stored['values'][ $key ] ) {
				$wrong[] = $key;
			}
		}
		return $wrong;
	}

	/**
	 * Takes to the options what changed only in faciro_settings, as in a row restored from a backup.
	 * What writes files of the site is never taken: it is only written by who saves it.
	 *
	 * @return void
	 */
	public static function adopt() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$stored = self::stored();
		foreach ( array_keys( $stored['base'] ) as $key ) {
			$key = (string) $key;
			if ( '' === Schema::type( $key ) || ! Schema::is_legacy( $key ) || in_array( $key, Schema::FILES, true ) ) {
				continue;
			}
			$value = self::get( $key );
			$old   = self::legacy( $key );
			if ( $value !== $old ) {
				update_option( Schema::option( $key ), $value, true );
			}
		}
	}

	/**
	 * Updates the copy. Runs at the end of a request that changed something, and on install.
	 *
	 * @return void
	 */
	public static function copy() {
		self::$changed = false;

		$stored = self::stored();
		$values = array();
		$base   = array();
		foreach ( array_keys( Schema::types() ) as $key ) {
			if ( Schema::is_legacy( $key ) ) {
				$values[ $key ] = self::legacy( $key );
				$base[ $key ]   = $values[ $key ];
			} elseif ( isset( $stored['values'][ $key ] ) ) {
				$values[ $key ] = $stored['values'][ $key ];
			}
		}
		// What this site does not offer now (a post type of an inactive plugin) is not thrown away.
		$values += $stored['values'];
		update_option(
			self::OPTION,
			array(
				'schema' => Schema::VERSION,
				'values' => $values,
				'base'   => $base + $stored['base'],
			),
			true
		);
	}

	/**
	 * The stored row, always with its parts.
	 *
	 * @return array{schema: int, values: array<string, mixed>, base: array<string, mixed>}
	 */
	public static function stored() {
		$stored = get_option( self::OPTION, array() );
		return array(
			'schema' => is_array( $stored ) && isset( $stored['schema'] ) ? (int) $stored['schema'] : Schema::VERSION,
			'values' => is_array( $stored ) && isset( $stored['values'] ) && is_array( $stored['values'] ) ? $stored['values'] : array(),
			'base'   => is_array( $stored ) && isset( $stored['base'] ) && is_array( $stored['base'] ) ? $stored['base'] : array(),
		);
	}

	/**
	 * Value of an option that does not exist: the sources of the sitemap are on until turned off.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function missing( $key ) {
		if ( 'roles' === Schema::type( $key ) ) {
			return array();
		}
		foreach ( 0 === strpos( $key, 'sitemap_' ) ? Sources::all() : array() as $source ) {
			if ( Schema::option( $key ) === $source['option'] ) {
				return (int) Sources::is_on( $source );
			}
		}
		return 0;
	}

	/**
	 * A raw value of an option in the type of the setting.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private static function typed( $key, $value ) {
		if ( 'roles' === Schema::type( $key ) ) {
			return array_values( array_filter( (array) $value, 'is_string' ) );
		}
		if ( 'ask' === $value ) {
			return 'ask';
		}
		return (int) (bool) (int) ( is_scalar( $value ) ? $value : 0 );
	}

	/**
	 * A value for comparison: "0", 0 and an empty string are the same switch.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function plain( $value ) {
		if ( null === $value || is_array( $value ) ) {
			return (string) wp_json_encode( $value );
		}
		return is_scalar( $value ) ? (string) ( is_numeric( $value ) || is_bool( $value ) || '' === $value ? (int) $value : $value ) : '';
	}
}
