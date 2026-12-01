<?php
/**
 * Notice of what is about to expire.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shown on the screens of the plugin and on the Dashboard and Plugins screens.
 */
class Notice {

	/**
	 * Hook of admin_notices.
	 *
	 * @return void
	 */
	public static function show() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! current_user_can( Capabilities::VIEW ) ) {
			return;
		}
		$own = false !== strpos( $screen->id, 'facilitated-routines' );
		if ( ! $own && ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( ! Tables::is_ready() ) {
			self::line( __( 'The tables of the history could not be created. Until they exist, the removals of links and images refuse to run. Check whether the database user may create tables.', 'facilitated-routines' ) );
			return;
		}
		$files = '' !== (string) get_option( Quarantine::DIR, '' ) ? Quarantine::expiring() : 0;
		if ( $files ) {
			if ( current_user_can( Capabilities::RUN ) ) {
				Quarantine::notice_shown(); // Only who can restore counts.
			}
			/* translators: %d: number of files. */
			self::line( sprintf( _n( '%d file in quarantine will be deleted in the next 7 days. Restore it if it is still needed.', '%d files in quarantine will be deleted in the next 7 days. Restore the ones still needed.', $files, 'facilitated-routines' ), $files ) );
		}
		$entries = $own ? Journal::expiring() : 0;
		if ( $entries ) {
			/* translators: %d: number of changes. */
			self::line( sprintf( _n( '%d change will no longer be possible to undo in the next 7 days.', '%d changes will no longer be possible to undo in the next 7 days.', $entries, 'facilitated-routines' ), $entries ) );
		}
	}

	/**
	 * Prints one notice.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private static function line( $text ) {
		echo '<div class="notice notice-warning faciro-expiring"><p><strong>' . esc_html__( 'Facilitated Routines', 'facilitated-routines' ) . '</strong>: ' . esc_html( $text ) . '</p></div>';
	}
}
