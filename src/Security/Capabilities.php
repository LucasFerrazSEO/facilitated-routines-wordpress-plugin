<?php
/**
 * Permissions.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three capabilities. Who has manage_options has the three; another role or user can receive one
 * of them like any capability, and a role that has one set to false does not have it. None of them
 * replaces the permission on the object (edit_post, delete_post), always asked too.
 */
class Capabilities {

	const VIEW   = 'faciro_view';
	const RUN    = 'faciro_run';
	const MANAGE = 'faciro_manage';
	const ALL    = array( self::VIEW, self::RUN, self::MANAGE );

	/**
	 * Filter user_has_cap.
	 *
	 * @param mixed $allcaps Capabilities of the user.
	 * @return mixed
	 */
	public static function grant( $allcaps ) {
		if ( is_array( $allcaps ) && ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::ALL as $cap ) {
				if ( ! isset( $allcaps[ $cap ] ) ) {
					$allcaps[ $cap ] = true;
				}
			}
		}
		return $allcaps;
	}

	/**
	 * Whether a user has a capability of the plugin and, when there is an object, the permission on it.
	 *
	 * @param int                    $user_id User.
	 * @param string                 $cap     Capability of the plugin.
	 * @param array<int, string|int> $needed  Capability and object: array( 'edit_post', 10 ). Empty when there is no object.
	 * @return bool
	 */
	public static function allows( $user_id, $cap, array $needed = array() ) {
		if ( $user_id < 1 || ! user_can( $user_id, $cap ) ) {
			return false;
		}
		if ( ! $needed ) {
			return true;
		}
		$name = (string) $needed[0];
		return isset( $needed[1] ) ? user_can( $user_id, $name, $needed[1] ) : user_can( $user_id, $name );
	}
}
