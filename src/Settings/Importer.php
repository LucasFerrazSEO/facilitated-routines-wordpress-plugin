<?php
/**
 * Settings in a file.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export and reading of the JSON. Nothing is imported in part: a key, a type or a version that is not
 * known refuses the whole file. PHP serialization is never read.
 */
class Importer {

	const PLUGIN    = 'facilitated-routines';
	const MAX_BYTES = 102400;

	/**
	 * Settings ready for JSON.
	 *
	 * @return array{plugin: string, version: string, schema: int, settings: array<string, mixed>}
	 */
	public static function export() {
		$settings             = Repository::all();
		$settings['schedule'] = (object) $settings['schedule'];
		return array(
			'plugin'   => self::PLUGIN,
			'version'  => FACIRO_VERSION,
			'schema'   => Schema::VERSION,
			'settings' => $settings,
		);
	}

	/**
	 * Reads a JSON text.
	 *
	 * @param mixed $json Text.
	 * @return array<string, mixed>|\WP_Error Settings, in their types.
	 */
	public static function read( $json ) {
		if ( ! is_string( $json ) || '' === trim( $json ) || strlen( $json ) > self::MAX_BYTES ) {
			return self::refused( __( 'The file is empty or too large.', 'facilitated-routines' ) );
		}
		if ( 0 === strpos( $json, "\xEF\xBB\xBF" ) ) {
			$json = substr( $json, 3 );
		}
		$data = json_decode( $json, true, 8 );
		if ( ! is_array( $data ) ) {
			return self::refused( __( 'The file is not valid JSON.', 'facilitated-routines' ) );
		}
		return self::accept( $data );
	}

	/**
	 * Checks data already decoded.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function accept( array $data ) {
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, array( 'plugin', 'version', 'schema', 'settings' ), true ) ) {
				/* translators: %s: name found in the file. */
				return self::refused( sprintf( __( 'The file has something this version does not know: "%s".', 'facilitated-routines' ), $key ) );
			}
		}
		if ( ! isset( $data['plugin'] ) || self::PLUGIN !== $data['plugin'] ) {
			return self::refused( __( 'The file is not of this plugin.', 'facilitated-routines' ) );
		}
		if ( ! isset( $data['schema'] ) || ! is_int( $data['schema'] ) || $data['schema'] < 1 || $data['schema'] > Schema::VERSION ) {
			return self::refused( __( 'The file is of a version this one does not read.', 'facilitated-routines' ) );
		}
		if ( ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return self::refused( __( 'The file has no settings.', 'facilitated-routines' ) );
		}
		$clean = array();
		foreach ( $data['settings'] as $key => $value ) {
			$value = Schema::clean( is_int( $key ) ? (string) $key : $key, $value );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$clean[ $key ] = $value;
		}
		return $clean;
	}

	/**
	 * Refusal.
	 *
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	private static function refused( $message ) {
		return new \WP_Error( 'faciro_import', $message, array( 'status' => 400 ) );
	}
}
