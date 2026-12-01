<?php
/**
 * Buttons of the history, of the quarantine, of the queue and of the settings.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Rest\HistoryRoutes;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Settings\Importer;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each button is a form of admin-post.php, with the same permissions as the REST API.
 */
class Actions {

	const ACTION = 'faciro_do';
	const EXPORT = 'faciro_export';
	const DAYS   = array( 'journal_days', 'quarantine_days' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export' ) );
	}

	/**
	 * Does what a button asked and goes back to its page.
	 *
	 * @return void
	 */
	public static function handle() {
		check_admin_referer( self::ACTION );
		$do = sanitize_key( Ui::sent( 'do' ) );
		self::authorize( in_array( $do, array( 'schedule', 'days' ), true ) ? Capabilities::MANAGE : Capabilities::RUN );
		$user = get_current_user_id();
		$id   = absint( Ui::sent( 'id' ) );
		$text = '';
		switch ( $do ) {
			case 'undo':
				$result = Journal::undo( $id, $user );
				$text   = __( 'The change was undone.', 'facilitated-routines' );
				break;
			case 'undo_batch':
				$result = PlanForm::undo( Ui::sent( 'batch' ), $user );
				break;
			case 'restore':
				$result = HistoryRoutes::restore_file( $id, $user );
				$text   = __( 'The file is back in its place.', 'facilitated-routines' );
				break;
			case 'run':
				$result = Ui::call( 'POST', '/jobs/' . $id . '/run' );
				break;
			case 'cancel':
				$result = Ui::call( 'DELETE', '/jobs/' . $id );
				$text   = __( 'The task was cancelled.', 'facilitated-routines' );
				break;
			case 'start':
				$result = Ui::call( 'POST', '/jobs', array( 'task' => sanitize_key( Ui::sent( 'task' ) ) ) );
				if ( ! is_wp_error( $result ) ) {
					$result = Ui::call( 'POST', '/jobs/' . (int) $result['id'] . '/run' );
				}
				break;
			case 'schedule':
				$result = self::schedule();
				$text   = __( 'The schedule was saved.', 'facilitated-routines' );
				break;
			case 'welcome':
				$result = null;
				Welcome::skip( $user );
				break;
			case 'days':
				$result = self::days();
				$text   = __( 'Saved.', 'facilitated-routines' );
				break;
			default:
				$result = new \WP_Error( 'faciro_invalid', __( 'Unknown operation.', 'facilitated-routines' ) );
		}
		Ui::outcome( $result, $text );
		$page = sanitize_key( Ui::sent( 'back' ) );
		$page = isset( Menu::pages()[ $page ] ) ? $page : Menu::ROOT;
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page . ( 'days' === $do ? '&tab=retention' : '' ) ) );
		exit;
	}

	/**
	 * Downloads the settings.
	 *
	 * @return void
	 */
	public static function export() {
		check_admin_referer( self::EXPORT );
		self::authorize( Capabilities::MANAGE );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="facilitated-routines-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Importer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG );
		exit;
	}

	/**
	 * Saves how often each routine runs.
	 *
	 * @return true|\WP_Error
	 */
	private static function schedule() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Checked in handle(); the route refuses what does not exist.
		$sent = isset( $_POST['every'] ) && is_array( $_POST['every'] ) ? array_filter( wp_unslash( $_POST['every'] ), 'is_string' ) : array();
		foreach ( $sent as $task => $every ) {
			$done = Ui::call(
				'POST',
				'/schedule',
				array(
					'task'  => sanitize_key( $task ),
					'every' => sanitize_key( $every ),
				)
			);
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return true;
	}

	/**
	 * Saves for how long the history and the quarantine keep what they have, with an entry in the history.
	 *
	 * @return true|\WP_Error
	 */
	private static function days() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ) );
		}
		foreach ( self::DAYS as $key ) {
			$before = Repository::get( $key );
			$after  = preg_match( '/^\d{1,3}$/', Ui::sent( $key ) ) ? (int) Ui::sent( $key ) : -1;
			$done   = $before === $after ? true : Repository::set( $key, $after );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( $before !== $after ) {
				Journal::record(
					array(
						'operation'   => 'settings',
						'object_type' => 'setting',
						'object_key'  => $key,
						'label'       => $key,
						'before'      => (string) wp_json_encode( $before ),
						'after'       => (string) wp_json_encode( $after ),
					)
				);
			}
		}
		return true;
	}

	/**
	 * Stops who cannot.
	 *
	 * @param string $cap Capability.
	 * @return void
	 */
	private static function authorize( $cap ) {
		if ( ! Capabilities::allows( get_current_user_id(), $cap ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
	}
}
