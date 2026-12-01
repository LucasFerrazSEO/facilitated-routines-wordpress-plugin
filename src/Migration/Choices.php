<?php
/**
 * Adjustments that previous versions turned on by themselves.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Settings\Schema;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Up to 2.6.47 most options started on. Nothing is turned off alone: the owner of the site answers,
 * one by one.
 */
class Choices {

	/**
	 * Adjustments to ask about. What was already answered is not asked again.
	 *
	 * @param bool                  $is_legacy Whether the site comes from a version up to 2.6.47.
	 * @param array<string, string> $known     Answers.
	 * @return array<string, string>
	 */
	public static function find( $is_legacy, array $known ) {
		// A site that passed by 2.6.48: its table of 404 still has the column that only versions up to 2.6.47 created.
		$is_legacy = $is_legacy || in_array( 'ip_address', Tables::columns( '404_logs' ), true );
		// Options removed, that only a version up to 2.6.47 created turned on.
		foreach ( array( 'create_thumbs', 'enable_optimize', 'enable_webp' ) as $gone ) {
			$is_legacy = $is_legacy || 1 === (int) get_option( Schema::option( $gone ), 0 );
		}
		foreach ( $is_legacy ? faciro_legacy_option_defaults() : array() as $option => $value ) {
			$key = Schema::key_of( $option );
			if ( 1 === $value && '' !== $key && ! isset( $known[ $key ] ) && 1 === (int) get_option( $option, 0 ) ) {
				$known[ $key ] = 'ask';
			}
		}
		return $known;
	}

	/**
	 * Keys waiting for an answer and still on.
	 *
	 * @return string[]
	 */
	public static function pending() {
		$keys = array();
		foreach ( State::get()['choices'] as $key => $answer ) {
			if ( 'ask' === $answer && 'switch' === Schema::type( (string) $key ) && 1 === Repository::get( (string) $key ) ) {
				$keys[] = (string) $key;
			}
		}
		return $keys;
	}

	/**
	 * Answers one. Turning off goes to the history, where it can be undone.
	 *
	 * @param string $key    Key.
	 * @param string $answer Answer: keep or off.
	 * @return true|\WP_Error
	 */
	public static function answer( $key, $answer ) {
		if ( ! in_array( $answer, array( 'keep', 'off' ), true ) || ! in_array( $key, self::pending(), true ) ) {
			return new \WP_Error( 'faciro_not_pending', __( 'There is nothing to answer about this adjustment.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		if ( 'off' === $answer ) {
			$done = Repository::set( $key, 0 );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		State::put( array( 'choices' => array_merge( State::get()['choices'], array( $key => $answer ) ) ) );
		return true;
	}
}
