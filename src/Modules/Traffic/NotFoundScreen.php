<?php
/**
 * 404 monitor screen.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Traffic;

use FacilitatedRoutines\Admin\Charts;
use FacilitatedRoutines\Admin\Labels;
use FacilitatedRoutines\Admin\Ui;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, totals, addresses, and the buttons that delete records.
 */
class NotFoundScreen {

	const ACTION   = 'faciro_not_found';
	const PAGE     = 'facilitated-routines-404-monitor';
	const PERIODS  = array( 7, 30, 90 );
	const PER_PAGE = 20;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Deletes and goes back to the screen.
	 *
	 * @return void
	 */
	public function handle() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) || ! Capabilities::allows( get_current_user_id(), Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		$id   = isset( $_POST['faciro_path'] ) ? sanitize_key( wp_unslash( $_POST['faciro_path'] ) ) : '';
		$all  = isset( $_POST['faciro_all'] );
		$gone = false;
		if ( $all && empty( $_POST['faciro_sure'] ) ) {
			$message = __( 'Mark the confirmation to delete every record.', 'facilitated-routines' );
		} elseif ( $all || preg_match( '/^[a-f0-9]{40}$/', $id ) ) {
			$gone    = self::delete( $all ? null : $id );
			$message = false === $gone ? __( 'The records could not be deleted.', 'facilitated-routines' ) : __( 'Records deleted.', 'facilitated-routines' );
		} else {
			$message = __( 'Choose an address.', 'facilitated-routines' );
		}
		add_settings_error( self::ACTION, self::ACTION, $message, false === $gone ? 'error' : 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&settings-updated=true' ) );
		exit;
	}

	/**
	 * Deletes every record, also of the previous versions, or the ones of one address. Writes it in the history.
	 *
	 * @param string|null $id Fingerprint of the address.
	 * @return int|false Rows deleted.
	 */
	public static function delete( $id = null ) {
		$gone = Hits::delete( Hits::NOT_FOUND, $id );
		if ( false !== $gone ) {
			$gone += null === $id ? Converter::clear() : Converter::delete_path( $id );
		}
		if ( $gone ) {
			/* translators: %d: number of rows. */
			faciro_note( 'log_404', 'log', sprintf( _n( '%d row deleted', '%d rows deleted', $gone, 'facilitated-routines' ), $gone ) );
		}
		return $gone;
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div class="fr-grid fr-grid-wide">';
		Ui::card( 'faciro-404-chart', __( 'Requests per day', 'facilitated-routines' ), __( 'The last 14 days, today at the end.', 'facilitated-routines' ) );
		Charts::days( __( 'Requests not found', 'facilitated-routines' ), Hits::by_day( Hits::NOT_FOUND, 14 ), 'faciro-404-days' );
		Ui::card_end();
		self::totals();
		echo '</div>';
		self::addresses();
		echo '<div class="fr-grid">';
		self::settings();
		self::clear();
		echo '</div>';
	}

	/**
	 * The switch, and what is kept.
	 *
	 * @return void
	 */
	private static function settings() {
		Ui::card( 'faciro-404-log', __( 'Log', 'facilitated-routines' ), __( 'Counts the addresses that do not exist, by day. Stores only the path and the number of times: no IP address, browser, referring page or query string, and parts that look like an e-mail, a phone or document number or a key are hidden. Records are deleted after 90 days. Above the limits of addresses, the count goes to "Other addresses".', 'facilitated-routines' ) );
		echo '<form method="post" class="fr-form" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( 'faciro_settings_404' );
		Ui::toggle( NotFound::OPTION, 1 === (int) get_option( NotFound::OPTION, 0 ), Labels::setting( '404_monitor_enabled' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'facilitated-routines' ) . '</button></p></form>';
		Ui::card_end();
	}

	/**
	 * Totals.
	 *
	 * @return void
	 */
	private static function totals() {
		$rows = Hits::totals();
		if ( null === $rows ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The table of this log could not be read or updated. Deactivate and activate the plugin; if it continues, ask the hosting whether the database user can alter tables.', 'facilitated-routines' ) . '</p></div>';
			return;
		}
		$sum = array(
			'today' => 0,
			'week'  => 0,
			'month' => 0,
			'total' => 0,
		);
		foreach ( $rows as $row ) {
			if ( Hits::NOT_FOUND === $row['kind'] ) {
				$sum = array_intersect_key( $row, $sum );
			}
		}
		$names = array(
			'today' => __( 'Today', 'facilitated-routines' ),
			'week'  => __( '7 days', 'facilitated-routines' ),
			'month' => __( '30 days', 'facilitated-routines' ),
			'total' => __( 'Total', 'facilitated-routines' ),
		);
		Ui::card( 'faciro-404-totals', __( 'Requests', 'facilitated-routines' ) );
		echo '<dl class="fr-numbers">';
		foreach ( $names as $key => $name ) {
			echo '<div data-total="' . esc_attr( $key ) . '"><dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( number_format_i18n( $sum[ $key ] ) ) . '</dd></div>';
		}
		echo '</dl>';
		$old = Converter::pending( Converter::NOT_FOUND );
		if ( $old ) {
			/* translators: %s: number of records. */
			echo '<p id="faciro-404-old">' . esc_html( sprintf( __( 'Records of previous versions not added to these totals yet: %s.', 'facilitated-routines' ), number_format_i18n( $old ) ) ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * Addresses.
	 *
	 * @return void
	 */
	private static function addresses() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what is shown.
		$days = isset( $_GET['faciro_days'] ) ? absint( $_GET['faciro_days'] ) : 30;
		$page = isset( $_GET['faciro_p'] ) ? max( 1, min( 100000, absint( $_GET['faciro_p'] ) ) ) : 1;
		// phpcs:enable
		$days  = in_array( $days, self::PERIODS, true ) ? $days : 30;
		$found = Hits::paths( Hits::NOT_FOUND, '', $days, $page, self::PER_PAGE );
		$base  = admin_url( 'admin.php?page=' . self::PAGE );
		Ui::card( 'faciro-404-paths', __( 'Addresses', 'facilitated-routines' ), __( 'Deleting a record has no way back.', 'facilitated-routines' ) );
		$links = array();
		foreach ( self::PERIODS as $period ) {
			$links[] = array(
				'url'  => add_query_arg( 'faciro_days', $period, $base ),
				/* translators: %d: number of days. */
				'text' => sprintf( _n( '%d day', '%d days', $period, 'facilitated-routines' ), $period ),
				'on'   => $period === $days,
			);
		}
		Ui::filters( __( 'Period', 'facilitated-routines' ), $links );
		$rows = array();
		foreach ( $found['items'] as $item ) {
			$name = '' === $item['path'] ? __( 'Other addresses', 'facilitated-routines' ) : $item['path'];
			ob_start();
			/* translators: %s: address. */
			self::form( sprintf( __( 'Delete the records of %s? It cannot be undone.', 'facilitated-routines' ), $name ) );
			echo '<button type="submit" name="faciro_path" value="' . esc_attr( $item['id'] ) . '" class="button fr-no-back">' . esc_html__( 'Delete', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( $name ) . '</span></button></form>';
			$rows[] = array( $name, number_format_i18n( $item['hits'] ), number_format_i18n( $item['days'] ), Ui::day( (string) $item['first'] ), Ui::day( (string) $item['last'] ), array( 'html' => (string) ob_get_clean() ) );
		}
		Ui::table( __( 'Addresses not found', 'facilitated-routines' ), array( __( 'Address', 'facilitated-routines' ), __( 'Times', 'facilitated-routines' ), __( 'Days', 'facilitated-routines' ), __( 'First', 'facilitated-routines' ), __( 'Last', 'facilitated-routines' ), __( 'Actions', 'facilitated-routines' ) ), $rows, 'faciro-404' );
		Ui::pages( $found['total'], $page, self::PER_PAGE, add_query_arg( 'faciro_days', $days, $base ), 'faciro_p' );
		echo '</section>';
	}

	/**
	 * Form that deletes everything.
	 *
	 * @return void
	 */
	private static function clear() {
		Ui::card( 'faciro-404-clear', __( 'Clear all logs', 'facilitated-routines' ), '', 'trash', 'bad' );
		self::form();
		echo '<p><label><input type="checkbox" name="faciro_sure" value="1" required> ' . esc_html__( 'Delete every 404 record, also the ones of previous versions. It cannot be undone.', 'facilitated-routines' ) . '</label></p>';
		echo '<p><button type="submit" name="faciro_all" value="1" class="button fr-danger">' . esc_html__( 'Clear all logs', 'facilitated-routines' ) . '</button></p></form></section>';
	}

	/**
	 * Opens a form.
	 *
	 * @param string $ask Question asked before sending, by the script.
	 * @return void
	 */
	private static function form( $ask = '' ) {
		Ui::form( self::ACTION, array(), '', $ask );
	}
}
