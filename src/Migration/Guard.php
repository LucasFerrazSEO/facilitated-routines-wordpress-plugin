<?php
/**
 * Read-only mode.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * While a step of the migration fails, the plugin shows what it has and changes nothing.
 */
class Guard {

	/**
	 * Requests of the panel that only read.
	 */
	const READS = array(
		'faciro_content_csv',
		Screen::ACTION,
	);

	/**
	 * Hooks. Called in read-only mode, and in the request in which the migration fails.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'map_meta_cap', array( __CLASS__, 'capability' ), 10, 2 );
		add_filter( 'pre_update_option', array( __CLASS__, 'option' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'request' ), 1 );
	}

	/**
	 * Whether the plugin is in read-only mode now: the state may change during the request.
	 *
	 * @return bool
	 */
	public static function is_on() {
		return 'failed' === State::get()['status'];
	}

	/**
	 * Nobody runs or manages, not even the administrator of the network.
	 *
	 * @param mixed $caps Primitive capabilities.
	 * @param mixed $cap  Capability asked.
	 * @return mixed
	 */
	public static function capability( $caps, $cap ) {
		return in_array( $cap, array( Capabilities::RUN, Capabilities::MANAGE ), true ) && self::is_on() ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Settings keep their value.
	 *
	 * @param mixed $value  New value.
	 * @param mixed $option Option.
	 * @param mixed $old    Value.
	 * @return mixed
	 */
	public static function option( $value, $option, $old ) {
		return '' !== Schema::key_of( $option ) && self::is_on() ? $old : $value;
	}

	/**
	 * Refuses the requests of the panel that change something.
	 *
	 * @return void
	 */
	public static function request() {
		if ( ! self::is_on() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- Only refuses; nothing is done with the values.
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
		$page   = isset( $_POST['option_page'] ) && is_string( $_POST['option_page'] ) ? sanitize_text_field( wp_unslash( $_POST['option_page'] ) ) : '';
		// phpcs:enable
		$changes = 0 === strpos( $action, 'faciro_' ) && ! in_array( $action, self::READS, true );
		if ( ! $changes && 0 !== strpos( $page, 'faciro_' ) ) {
			return;
		}
		$text = __( 'Facilitated Routines is in read-only mode until the migration ends. Nothing was changed.', 'facilitated-routines' );
		if ( wp_doing_ajax() ) {
			wp_send_json_error( array( 'message' => $text ), 503 );
		}
		wp_die(
			esc_html( $text ),
			'',
			array(
				'response'  => 503,
				'back_link' => true,
			)
		);
	}
}
