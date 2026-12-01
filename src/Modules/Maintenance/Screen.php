<?php
/**
 * Maintenance screen.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Maintenance;

use FacilitatedRoutines\Admin\Labels;
use FacilitatedRoutines\Admin\PlanForm;
use FacilitatedRoutines\Admin\Ui;
use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Digest\Digest;
use FacilitatedRoutines\Modules\Updates\Check;
use FacilitatedRoutines\Operations\DatabaseOperation;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Before and after an update, cleanup of the database and summary by e-mail. Works without JavaScript.
 */
class Screen {

	const SLUG   = 'facilitated-routines-maintenance';
	const ACTION = 'faciro_maintenance';
	const SHOWN  = 100;

	/**
	 * Starts.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Says that an update ended and the pages were not compared.
	 *
	 * @return void
	 */
	public function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// In the middle of an update of the plugin a file may be missing: the panel must open.
		if ( ! class_exists( Check::class ) || ! class_exists( Capabilities::class ) ) {
			return;
		}
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'update-core', 'themes' ), true ) || ! current_user_can( 'manage_options' ) || ! current_user_can( Capabilities::RUN ) || ! Check::waiting() ) {
			return;
		}
		echo '<div class="notice notice-info" id="faciro-update-waiting"><p><strong>' . esc_html__( 'Facilitated Routines', 'facilitated-routines' ) . '</strong>: ' . esc_html__( 'An update ended after you saved the state of the pages.', 'facilitated-routines' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Compare now', 'facilitated-routines' ) . '</a></p></div>';
	}

	/**
	 * Does what a form asked.
	 *
	 * @return void
	 */
	public function handle() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		$do     = self::sent( 'do' );
		$user   = get_current_user_id();
		$needed = in_array( $do, array( 'digest_on', 'digest_off' ), true ) ? Capabilities::MANAGE : Capabilities::RUN;
		$result = new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ) );
		$job    = 0;
		if ( Capabilities::allows( $user, $needed ) ) {
			switch ( $do ) {
				case 'before':
				case 'after':
					$result = Check::start( $do, preg_split( '/\s+/', self::sent( 'urls', true ), -1, PREG_SPLIT_NO_EMPTY ), $user );
					break;
				case 'run':
					$result = $this->reading( (int) self::sent( 'job' ) );
					break;
				case 'cancel':
					$result = $this->reading( (int) self::sent( 'job' ) );
					if ( ! is_wp_error( $result ) ) {
						Runner::cancel( $result );
						$result = 0;
					}
					break;
				case 'digest_on':
					$result = Digest::subscribe( $user );
					break;
				case 'digest_off':
					Digest::unsubscribe( $user );
					$result = 0;
					break;
			}
		}
		Ui::outcome( $result, '' );
		if ( is_int( $result ) && $result ) {
			$job = $result;
			Ui::outcome( Runner::run( $job ), '' );
		}
		wp_safe_redirect( self::url( $job ) );
		exit;
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( Capabilities::VIEW ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which task is shown.
		$id  = isset( $_GET['job'] ) && is_scalar( $_GET['job'] ) ? absint( $_GET['job'] ) : 0;
		$id  = $id ? $this->reading( $id ) : 0;
		$job = is_int( $id ) && $id ? Store::find( $id ) : null;
		$job = $job && Check::JOB === $job['type'] ? $job : null;
		$this->updates( $job );
		echo '<div class="fr-routines">';
		/* translators: %d: number of days. */
		PlanForm::render( 'database', '', sprintf( _n( 'Looks for old revisions, what is in the trash and expired transients. Revisions and posts stay in the history for %d day to be undone, so their space is only free after that. Comments and transients have no undo. Make a backup before.', 'Looks for old revisions, what is in the trash and expired transients. Revisions and posts stay in the history for %d days to be undone, so their space is only free after that. Comments and transients have no undo. Make a backup before.', (int) Repository::get( 'journal_days' ), 'facilitated-routines' ), (int) Repository::get( 'journal_days' ) ), array( __CLASS__, 'fields' ) );
		$this->digest();
		echo '</div>';
	}

	/**
	 * Before and after an update.
	 *
	 * @param array<string, mixed>|null $job Reading being shown.
	 * @return void
	 */
	private function updates( $job ) {
		$result = Check::result( true );
		echo '<section class="fr-section" id="faciro-updates" tabindex="-1" aria-labelledby="faciro-updates-title"><div class="fr-routine-head">' . Ui::tile( 'shield', 'ok' ) . '<div><h2 id="faciro-updates-title">' . esc_html__( 'Before and after an update', 'facilitated-routines' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		echo '<p>' . esc_html__( 'Opens up to 60 pages of this site as a visitor would, and keeps status, redirect, title, noindex and canonical. After the update, opens the same pages and shows what changed. Nothing is opened without this button, and no other site is contacted.', 'facilitated-routines' ) . '</p></div></div>';
		if ( $job ) {
			$this->progress( $job );
		}
		$this->form_start( 'before' );
		echo '<p><label class="fr-label" for="faciro-urls">' . esc_html__( 'Addresses that cannot be missing, one per line (optional)', 'facilitated-routines' ) . '</label><textarea id="faciro-urls" name="urls" rows="3" class="large-text code"></textarea></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save the state before the update', 'facilitated-routines' ) . '</button></p></form>';
		$this->compared( $result );
		echo '</section>';
	}

	/**
	 * What was saved and what is different.
	 *
	 * @param array<string, mixed> $result Reading.
	 * @return void
	 */
	private function compared( array $result ) {
		if ( '' === $result['before'] ) {
			return;
		}
		/* translators: 1: number of pages, 2: date. */
		echo '<p>' . esc_html( sprintf( _n( '%1$d page saved on %2$s.', '%1$d pages saved on %2$s.', $result['pages'], 'facilitated-routines' ), $result['pages'], self::date( $result['before'] ) ) ) . '</p>';
		$this->form_start( 'after' );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Compare with now', 'facilitated-routines' ) . '</button></p></form>';
		if ( $result['cached'] ) {
			/* translators: %d: number of pages. */
			Ui::notice( 'warning', sprintf( _n( '%d page came from a cache and may be older than the update. Clear the cache and compare again.', '%d pages came from a cache and may be older than the update. Clear the cache and compare again.', count( $result['cached'] ), 'facilitated-routines' ), count( $result['cached'] ) ), 'faciro-update-cached' );
		}
		if ( $result['unread'] ) {
			echo '<p>' . esc_html__( 'Refused, with an error or without an answer. Of these, only the status is compared:', 'facilitated-routines' ) . ' ' . esc_html( implode( ', ', $result['unread'] ) ) . '</p>';
		}
		if ( '' === $result['after'] ) {
			return;
		}
		/* translators: 1: date, 2: number of differences. */
		echo '<h3>' . esc_html( sprintf( _n( 'Comparison of %1$s: %2$d difference', 'Comparison of %1$s: %2$d differences', count( $result['differences'] ), 'facilitated-routines' ), self::date( $result['after'] ), count( $result['differences'] ) ) ) . '</h3>';
		if ( $result['differences'] ) {
			$rows = array();
			foreach ( $result['differences'] as $row ) {
				$rows[] = array( $row['url'], self::field( $row['field'] ), $row['before'], $row['after'] );
			}
			Ui::table( __( 'Differences', 'facilitated-routines' ), array( __( 'Address', 'facilitated-routines' ), __( 'What', 'facilitated-routines' ), __( 'Before', 'facilitated-routines' ), __( 'After', 'facilitated-routines' ) ), $rows, 'faciro-differences' );
		}
		if ( $result['versions'] ) {
			Ui::table( __( 'Versions', 'facilitated-routines' ), array( __( 'What was updated', 'facilitated-routines' ), __( 'Before', 'facilitated-routines' ), __( 'After', 'facilitated-routines' ) ), array_map( 'array_values', $result['versions'] ), 'faciro-versions' );
		}
	}

	/**
	 * Fields of the simulation of the database cleanup.
	 *
	 * @return void
	 */
	public static function fields() {
		echo '<fieldset class="fr-groups"><legend>' . esc_html__( 'What to look for', 'facilitated-routines' ) . '</legend>';
		$operation = new DatabaseOperation();
		foreach ( DatabaseOperation::PARTS as $part ) {
			$back = $operation->undoable( array( 'type' => $part ) );
			echo '<label class="fr-part"><input type="checkbox" name="parts[]" value="' . esc_attr( $part ) . '" checked> <span>' . esc_html( Labels::type( $part ) ) . '</span> ' . ( $back ? Ui::tag( __( 'Can be undone', 'facilitated-routines' ), 'undo', 'undo' ) : Ui::tag( __( 'No undo', 'facilitated-routines' ), 'bad', 'alert' ) ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in tag().
		}
		echo '</fieldset>';
		foreach ( array(
			'keep'          => array( __( 'Revisions kept by content', 'facilitated-routines' ), 5, 1, 100 ),
			'revision_days' => array( __( 'Only revisions older than (days)', 'facilitated-routines' ), 30, 0, 3650 ),
			'trash_days'    => array( __( 'Only what has been in the trash for (days)', 'facilitated-routines' ), 7, 0, 3650 ),
		) as $name => $field ) {
			echo '<p class="fr-pair"><label for="faciro-' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . '</label> <input type="number" id="faciro-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $field[1] ) . '" min="' . esc_attr( (string) $field[2] ) . '" max="' . esc_attr( (string) $field[3] ) . '" required class="small-text"></p>';
		}
	}

	/**
	 * Summary by e-mail.
	 *
	 * @return void
	 */
	private function digest() {
		$user = wp_get_current_user();
		$on   = Digest::is_on( $user->ID );
		/* translators: %s: e-mail. */
		Ui::card( 'faciro-digest', __( 'Summary by e-mail', 'facilitated-routines' ), sprintf( __( 'Once a week, only with counts, to the address of your account (%s). A week with nothing to tell has no message. One click in the message turns it off; some e-mail protections open the links of the messages and may turn it off too.', 'facilitated-routines' ), $user->user_email ), 'mail' );
		echo '<p>' . Ui::tag( $on ? __( 'It is on for you.', 'facilitated-routines' ) : __( 'It is off for you.', 'facilitated-routines' ), $on ? 'ok' : 'plain' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in tag().
		if ( ! Digest::may( $user->ID ) ) {
			Ui::card_end();
			return;
		}
		$this->form_start( $on ? 'digest_off' : 'digest_on' );
		echo '<p><button type="submit" class="button">' . esc_html( $on ? __( 'Turn off the summary', 'facilitated-routines' ) : __( 'Turn on the summary', 'facilitated-routines' ) ) . '</button></p></form>';
		Ui::card_end();
	}

	/**
	 * How a task is going.
	 *
	 * @param array<string, mixed> $job Task.
	 * @return void
	 */
	private function progress( array $job ) {
		if ( 'failed' === $job['status'] || 'stopped' === $job['status'] ) {
			$why = isset( $job['state']['error'] ) ? (string) $job['state']['error'] : ( isset( $job['state']['last_error'] ) ? (string) $job['state']['last_error'] : '' );
			Ui::notice( 'error', trim( __( 'The task stopped.', 'facilitated-routines' ) . ' ' . $why ) );
			return;
		}
		if ( ! in_array( $job['status'], Store::OPEN, true ) ) {
			return;
		}
		echo '<p>' . esc_html__( 'It continues by itself here, in WP-Cron, or with the button.', 'facilitated-routines' ) . '</p>';
		Ui::progress( '/jobs/' . $job['id'] . '/run', $job['done'], $job['total'] );
		echo '<div class="fr-actions">';
		Ui::button(
			self::ACTION,
			array(
				'do'  => 'run',
				'job' => $job['id'],
			),
			__( 'Continue', 'facilitated-routines' )
		);
		Ui::button(
			self::ACTION,
			array(
				'do'  => 'cancel',
				'job' => $job['id'],
			),
			__( 'Cancel', 'facilitated-routines' )
		);
		echo '</div>';
	}

	/**
	 * A reading of the pages. It is of the site: any administrator may continue or cancel it.
	 *
	 * @param int $id Task.
	 * @return int|\WP_Error
	 */
	private function reading( $id ) {
		$job = Store::find( $id );
		if ( $job && Check::JOB === $job['type'] ) {
			return $id;
		}
		return new \WP_Error( 'faciro_not_found', __( 'This task does not exist.', 'facilitated-routines' ) );
	}

	/**
	 * Name of a field of the comparison.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	private static function field( $field ) {
		$names = array(
			'status'    => __( 'Status', 'facilitated-routines' ),
			'type'      => __( 'Type of content', 'facilitated-routines' ),
			'location'  => __( 'Redirect', 'facilitated-routines' ),
			'title'     => __( 'Title', 'facilitated-routines' ),
			'noindex'   => __( 'Index', 'facilitated-routines' ),
			'canonical' => __( 'Canonical', 'facilitated-routines' ),
		);
		return isset( $names[ $field ] ) ? $names[ $field ] : $field;
	}

	/**
	 * Opens a form.
	 *
	 * @param string $action What to do.
	 * @return void
	 */
	private function form_start( $action ) {
		Ui::form( self::ACTION, array( 'do' => $action ) );
	}

	/**
	 * A text sent by a form, already checked by handle().
	 *
	 * @param string $name  Field.
	 * @param bool   $lines Whether it has lines.
	 * @return string
	 */
	private static function sent( $name, $lines = false ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Checked in handle() and cleaned here; a URL is examined by Pages.
		$value = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
		// phpcs:enable
		return $lines ? wp_check_invalid_utf8( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Address of the screen.
	 *
	 * @param int $job Task.
	 * @return string
	 */
	private static function url( $job = 0 ) {
		return admin_url( 'admin.php?page=' . self::SLUG . ( $job ? '&job=' . $job . '#faciro-updates' : '' ) );
	}

	/**
	 * A date in the format of the site.
	 *
	 * @param string $date Date.
	 * @return string
	 */
	private static function date( $date ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $date ) );
	}
}
