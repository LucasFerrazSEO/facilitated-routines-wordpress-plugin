<?php
/**
 * Notices of the migration.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Migration;

use FacilitatedRoutines\Admin\Labels;
use FacilitatedRoutines\Admin\MigrationScreen;
use FacilitatedRoutines\Admin\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What failed, what will be deleted and what still has to be answered, in the panel.
 */
class Screen {

	const ACTION = 'faciro_migration';

	/**
	 * Hook of admin_notices.
	 *
	 * @return void
	 */
	public static function show() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$own   = false !== strpos( $screen->id, 'facilitated-routines' );
		$state = State::get();
		if ( ! $own && ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( 'failed' === $state['status'] ) {
			self::failure( $state['steps'] );
			return;
		}
		if ( 'done' !== $state['status'] ) {
			return;
		}
		Migrator::check_return();
		if ( 'done' !== State::get()['status'] ) {
			return; // The next page of the panel runs it.
		}
		foreach ( $own ? $state['steps'] : array() as $step ) {
			if ( '' !== $step['error'] ) {
				self::open( 'warning', $step['error'] );
				self::close( array( 'again' => __( 'Try again', 'facilitated-routines' ) ) );
			}
		}
		$old = OldData::tables();
		if ( array_sum( $old ) ) {
			OldData::notice_shown();
			$date = wp_date( (string) get_option( 'date_format' ), State::get()['notified'] + OldData::DAYS * DAY_IN_SECONDS );
			/* translators: 1: number of rows, 2: date. */
			self::open( 'warning', sprintf( __( 'The old 404 and AI logs (%1$s rows) were added up by day. They will be deleted on %2$s, with what previous versions kept about visitors (IP address, country and browser).', 'facilitated-routines' ), number_format_i18n( array_sum( $old ) ), (string) $date ) );
			self::close( array( 'delete' => __( 'Delete now', 'facilitated-routines' ) ) );
		}
		if ( $own ) {
			self::questions( $screen->id );
		}
	}

	/**
	 * The report of a failure.
	 *
	 * @param array<string, array{status: string, done: int, error: string}> $steps Steps.
	 * @return void
	 */
	private static function failure( array $steps ) {
		self::open( 'error', __( 'The migration to this version did not end. Until it does, the plugin is in read-only mode: it shows what it has and changes nothing. Your settings are intact, and the old logs are kept for at least 7 days.', 'facilitated-routines' ) );
		echo '<ul>';
		foreach ( array_keys( Steps::ALL ) as $id ) {
			$step = isset( $steps[ $id ] ) ? $steps[ $id ] : array(
				'status' => 'pending',
				'error'  => '',
			);
			echo '<li>' . esc_html( Labels::step( $id ) ) . ' (<code>' . esc_html( $id ) . '</code>): ' . esc_html( Labels::status( $step['status'] ) . ( '' !== $step['error'] ? ' - ' . $step['error'] : '' ) ) . '</li>';
		}
		echo '</ul>';
		self::close( array( 'again' => __( 'Try again', 'facilitated-routines' ) ) );
	}

	/**
	 * Adjustments that a previous version turned on. The page of the migration lists them.
	 *
	 * @param string $screen Screen.
	 * @return void
	 */
	private static function questions( $screen ) {
		if ( false !== strpos( $screen, MigrationScreen::PAGE ) || ! Choices::pending() ) {
			return;
		}
		self::open( 'info', __( 'A previous version turned on adjustments without asking. Nothing changes until you answer.', 'facilitated-routines' ) );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . MigrationScreen::PAGE ) ) . '">' . esc_html__( 'Keep or turn off each one', 'facilitated-routines' ) . '</a></p></div>';
	}

	/**
	 * Opens a notice.
	 *
	 * @param string $kind Kind.
	 * @param string $text Text.
	 * @return void
	 */
	private static function open( $kind, $text ) {
		echo '<div class="notice notice-' . esc_attr( $kind ) . ' faciro-migration"><p><strong>' . esc_html__( 'Facilitated Routines', 'facilitated-routines' ) . '</strong>: ' . esc_html( $text ) . '</p>';
	}

	/**
	 * Closes a notice with buttons.
	 *
	 * @param array<string, string> $buttons Buttons.
	 * @return void
	 */
	private static function close( array $buttons ) {
		Ui::form( self::ACTION );
		echo '<p>';
		foreach ( $buttons as $do => $label ) {
			echo '<button type="submit" class="button" name="faciro_do" value="' . esc_attr( $do ) . '">' . esc_html( $label ) . '</button> ';
		}
		echo '</p></form></div>';
	}

	/**
	 * Hook of admin_post.
	 *
	 * @return void
	 */
	public static function handle() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		$do  = isset( $_POST['faciro_do'] ) && is_string( $_POST['faciro_do'] ) ? sanitize_key( wp_unslash( $_POST['faciro_do'] ) ) : '';
		$key = isset( $_POST['faciro_key'] ) && is_string( $_POST['faciro_key'] ) ? sanitize_key( wp_unslash( $_POST['faciro_key'] ) ) : '';
		$out = null;
		if ( 'again' === $do ) {
			Migrator::again( 10 );
		} elseif ( Guard::is_on() ) {
			$out = new \WP_Error( 'faciro_read_only', __( 'Facilitated Routines is in read-only mode until the migration ends. Nothing was changed.', 'facilitated-routines' ) );
		} elseif ( 'delete' === $do ) {
			$out = OldData::delete();
		} elseif ( 'keep' === $do || 'off' === $do ) {
			$out = Choices::answer( $key, $do );
		}
		if ( is_wp_error( $out ) ) {
			faciro_register_error( $out->get_error_message() );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . MigrationScreen::PAGE ) );
		exit;
	}
}
