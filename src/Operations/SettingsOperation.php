<?php
/**
 * Changes of settings.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

use FacilitatedRoutines\Modules\Files\FilesScreen;
use FacilitatedRoutines\Plugin;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each item is one setting. Used by the REST API, the command line and the import.
 */
class SettingsOperation extends Operation {

	/**
	 * Identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'settings';
	}

	/**
	 * Capability of the plugin.
	 *
	 * @return string
	 */
	public function capability() {
		return Capabilities::MANAGE;
	}

	/**
	 * Settings are of the site: without manage_options nobody changes them.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return array<int, string|int>
	 */
	public function needs( array $item ) {
		return array( is_multisite() && in_array( $item['key'], Schema::FILES, true ) ? 'manage_network_options' : 'manage_options' );
	}

	/**
	 * Settings that write files follow the rule of the files.
	 *
	 * @param int                  $user_id User.
	 * @param array<string, mixed> $item    Item.
	 * @return bool
	 */
	public function allows( $user_id, array $item ) {
		if ( ! parent::allows( $user_id, $item ) ) {
			return false;
		}
		if ( ! in_array( $item['key'], Schema::FILES, true ) ) {
			return true;
		}
		return get_current_user_id() === $user_id && FilesScreen::allowed();
	}

	/**
	 * The argument is "values": settings and their new values.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function clean_args( array $args ) {
		if ( array( 'values' ) !== array_keys( $args ) || ! is_array( $args['values'] ) ) {
			return new \WP_Error( 'faciro_invalid_args', __( 'Send the settings in "values".', 'facilitated-routines' ), array( 'status' => 400 ) );
		}
		$clean = array();
		foreach ( $args['values'] as $key => $value ) {
			$value = Schema::clean( $key, $value );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$clean[ $key ] = $value;
		}
		return array( 'values' => $clean );
	}

	/**
	 * Settings that would change.
	 *
	 * @param array<string, mixed> $args   Arguments of the plan.
	 * @param mixed                $cursor Not used.
	 * @param int                  $limit  Not used: there are few settings.
	 * @return array{items: array<int, array<string, mixed>>, cursor: mixed, done: bool}
	 */
	public function scan( array $args, $cursor, $limit ) {
		unset( $cursor, $limit );
		$items = array();
		foreach ( $args['values'] as $key => $value ) {
			$now = Repository::get( $key );
			if ( $now === $value ) {
				continue;
			}
			$items[] = array(
				'type'      => 'setting',
				'id'        => 0,
				'key'       => (string) $key,
				'label'     => (string) $key,
				'reason'    => __( 'The value is different.', 'facilitated-routines' ),
				'certainty' => self::CERTAIN,
				'before'    => (string) wp_json_encode( $now ),
				'after'     => (string) wp_json_encode( $value ),
				'data'      => array( 'value' => $value ),
			);
		}
		return array(
			'items'  => $items,
			'cursor' => null,
			'done'   => true,
		);
	}

	/**
	 * Current value.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|\WP_Error
	 */
	public function snapshot( array $item ) {
		if ( '' === Schema::type( $item['key'] ) ) {
			return new \WP_Error( 'faciro_unknown_setting', __( 'This setting does not exist here.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		return (string) wp_json_encode( Repository::get( $item['key'] ) );
	}

	/**
	 * Saves.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return true|\WP_Error
	 */
	public function apply( array $item ) {
		return $this->write( $item['key'], $item['data']['value'] );
	}

	/**
	 * Puts a value back. Null is a setting that had never been saved.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param string               $before Value.
	 * @return true|\WP_Error
	 */
	public function restore( array $item, $before ) {
		$value = json_decode( $before, true );
		if ( null === $value ) {
			if ( ! Schema::is_legacy( $item['key'] ) ) {
				return new \WP_Error( 'faciro_invalid_value', __( 'The previous value cannot be read.', 'facilitated-routines' ), array( 'status' => 409 ) );
			}
			delete_option( Schema::option( $item['key'] ) );
			Repository::copy();
			return true;
		}
		return $this->write( $item['key'], $value );
	}

	/**
	 * The value that will be there.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string|null
	 */
	public function expected( array $item ) {
		return isset( $item['after'] ) ? (string) $item['after'] : null;
	}

	/**
	 * Saves with every module loaded, because some react to the change.
	 *
	 * @param string $key   Setting.
	 * @param mixed  $value Value.
	 * @return true|\WP_Error
	 */
	private function write( $key, $value ) {
		Plugin::load_all();
		return Repository::set( $key, $value );
	}
}
