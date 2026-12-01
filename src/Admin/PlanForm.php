<?php
/**
 * The same four steps for everything that changes the site.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Migration\Guard;
use FacilitatedRoutines\Operations\Operation;
use FacilitatedRoutines\Operations\Registry;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Plan;
use FacilitatedRoutines\Settings\Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Simulate, check, confirm with the number of items, undo. Each step is a form, with or without script.
 */
class PlanForm {

	const ACTION   = 'faciro_plan';
	const PER_PAGE = 100;

	/**
	 * Page of each operation. The others are shown with the queue.
	 */
	const PAGES = array(
		'media_clean'    => 'facilitated-routines-media-tools',
		'media_rename'   => 'facilitated-routines-media-tools',
		'orphan_files'   => 'facilitated-routines-media-tools',
		'image_location' => 'facilitated-routines-media-tools',
		'broken_links'   => 'facilitated-routines-links',
		'broken_images'  => 'facilitated-routines-links',
		'featured'       => 'facilitated-routines-links',
		'database'       => 'facilitated-routines-maintenance',
		'settings'       => 'facilitated-routines-transfer',
		'root_file'      => 'facilitated-routines-files',
	);

	/**
	 * Operations that start from a form of their own, with arguments.
	 */
	const WITH_ARGS = array( 'settings', 'root_file' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Address of a plan.
	 *
	 * @param string $operation Operation.
	 * @param int    $plan      Plan.
	 * @param int    $page      Page of its list.
	 * @return string
	 */
	public static function url( $operation, $plan = 0, $page = 1 ) {
		$args = array( 'page' => isset( self::PAGES[ $operation ] ) ? self::PAGES[ $operation ] : 'facilitated-routines-queue' );
		if ( $plan ) {
			$args['faciro_op']   = $operation;
			$args['faciro_plan'] = $plan;
		}
		if ( $page > 1 ) {
			$args['list_page'] = $page;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) ) . '#faciro-' . $operation;
	}

	/**
	 * Makes a plan, advances it for some seconds and goes to it.
	 *
	 * @param string               $operation Operation.
	 * @param array<string, mixed> $args      Arguments.
	 * @return never
	 */
	public static function start( $operation, array $args ) {
		$plan = Plan::create( $operation, $args, get_current_user_id() );
		$job  = is_wp_error( $plan ) ? $plan : Runner::run( $plan );
		if ( ! is_wp_error( $job ) && 'failed' === $job['status'] ) {
			$job = new \WP_Error( 'faciro_plan_failed', isset( $job['state']['error'] ) ? (string) $job['state']['error'] : __( 'The plan could not be made.', 'facilitated-routines' ) );
		}
		Ui::outcome( $job, '' );
		if ( is_wp_error( $plan ) ) {
			self::go( self::url( $operation ) );
		}
		self::go( self::url( $operation, $plan ) );
	}

	/**
	 * One step.
	 *
	 * @return void
	 */
	public static function handle() {
		check_admin_referer( self::ACTION );
		$operation = sanitize_key( Ui::sent( 'operation' ) );
		$registry  = Registry::get( $operation );
		$user      = get_current_user_id();
		if ( ! Capabilities::allows( $user, $registry ? $registry->capability() : Capabilities::RUN ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		if ( ! $registry ) {
			wp_die( esc_html__( 'Unknown operation.', 'facilitated-routines' ), '', array( 'response' => 400 ) );
		}
		$do     = sanitize_key( Ui::sent( 'do' ) );
		$plan   = absint( Ui::sent( 'plan' ) );
		$result = true;
		if ( 'make' === $do ) {
			$args = self::args( $operation );
			if ( ! is_wp_error( $args ) ) {
				self::start( $operation, $args );
			}
			$result = $args;
		} elseif ( in_array( $do, array( 'continue', 'cancel', 'confirm', 'undo' ), true ) ) {
			$job = Plan::find( $plan, $user );
			if ( is_wp_error( $job ) || $operation !== $job['args']['operation'] ) {
				$result = is_wp_error( $job ) ? $job : new \WP_Error( 'faciro_invalid', __( 'Unknown operation.', 'facilitated-routines' ) );
			} elseif ( 'cancel' === $do ) {
				Runner::cancel( $plan );
				$plan = 0;
			} elseif ( 'undo' === $do ) {
				$result = self::undo( isset( $job['state']['batch'] ) ? (string) $job['state']['batch'] : '', $user );
			} else {
				$result = 'confirm' === $do ? self::confirm( $job, $user ) : true;
				$result = is_wp_error( $result ) ? $result : Runner::run( $plan );
			}
		} else {
			$result = new \WP_Error( 'faciro_invalid', __( 'Unknown operation.', 'facilitated-routines' ) );
		}
		Ui::outcome( $result, 'cancel' === $do ? __( 'The list was discarded. Nothing was changed.', 'facilitated-routines' ) : '' );
		self::go( self::url( $operation, $plan, absint( Ui::sent( 'list_page' ) ) ) );
	}

	/**
	 * Undoes a batch, for up to 20 seconds.
	 *
	 * @param string $batch Batch.
	 * @param int    $user  User.
	 * @return true|\WP_Error
	 */
	public static function undo( $batch, $user ) {
		$errors   = array();
		$undone   = 0;
		$deadline = microtime( true ) + 20;
		do {
			$out     = Journal::undo_batch( $batch, $user, 20, array_keys( $errors ) );
			$undone += count( $out['undone'] );
			$errors += $out['errors'];
		} while ( ( $out['undone'] || $out['errors'] ) && $out['left'] && microtime( true ) < $deadline );
		if ( $errors ) {
			/* translators: 1: changes undone, 2: changes that could not be undone, 3: reason of the first one. */
			return new \WP_Error( 'faciro_undo_failed', sprintf( __( 'Undone: %1$d. Not possible: %2$d. %3$s', 'facilitated-routines' ), $undone, count( $errors ), reset( $errors ) ) );
		}
		if ( $out['left'] ) {
			/* translators: %d: number of changes. */
			return new \WP_Error( 'faciro_undo_left', sprintf( _n( '%d change was not undone yet. Use the button again.', '%d changes were not undone yet. Use the button again.', $out['left'], 'facilitated-routines' ), $out['left'] ) );
		}
		/* translators: %d: number of changes. */
		Ui::say( sprintf( _n( '%d change undone.', '%d changes undone.', $undone, 'facilitated-routines' ), $undone ) );
		return true;
	}

	/**
	 * A routine: what it does, its plan, and the button that simulates.
	 *
	 * @param string        $operation Operation.
	 * @param string        $title     Title; empty when the screen has one.
	 * @param string        $about     What it does.
	 * @param callable|null $fields    Prints the fields of the simulation.
	 * @return void
	 */
	public static function render( $operation, $title, $about, $fields = null ) {
		$registry = Registry::get( $operation );
		echo '<section id="faciro-' . esc_attr( $operation ) . '" class="fr-section faciro-media" tabindex="-1" aria-labelledby="faciro-' . esc_attr( $operation ) . '-title">';
		echo '<h2 id="faciro-' . esc_attr( $operation ) . '-title">' . esc_html( '' === $title ? Labels::operation( $operation ) : $title ) . '</h2>';
		if ( '' !== $about ) {
			echo '<p>' . esc_html( $about ) . '</p>';
		}
		if ( ! $registry || ! Capabilities::allows( get_current_user_id(), $registry->capability() ) ) {
			echo '<p>' . esc_html( Guard::is_on() ? __( 'Read-only mode until the migration ends.', 'facilitated-routines' ) : __( 'Your account can see this screen, and cannot run this routine.', 'facilitated-routines' ) ) . '</p></section>';
			return;
		}
		$wanted = sanitize_key( Ui::query( 'faciro_op' ) ) === $operation ? absint( Ui::query( 'faciro_plan' ) ) : 0;
		$job    = $wanted ? Plan::find( $wanted, get_current_user_id() ) : null;
		$open   = is_array( $job ) && $operation === $job['args']['operation'];
		if ( is_wp_error( $job ) ) {
			Ui::notice( 'error', $job->get_error_message() );
		}
		if ( $open ) {
			self::plan( $operation, $job, Ui::page( 'list_page' ) );
		}
		if ( ! in_array( $operation, self::WITH_ARGS, true ) && ! ( $open && in_array( $job['status'], array_merge( Store::OPEN, array( 'ready' ) ), true ) ) ) {
			self::form( $operation, 'make' );
			if ( $fields ) {
				call_user_func( $fields );
			}
			echo '<p><button type="submit" class="button">' . esc_html__( 'Simulate', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( '' === $title ? Labels::operation( $operation ) : $title ) . '</span></button> <span class="description">' . esc_html__( 'Only lists. Nothing changes before you confirm.', 'facilitated-routines' ) . '</span></p></form>';
		}
		echo '</section>';
	}

	/**
	 * Arguments of a plan, as its form sent them.
	 *
	 * @param string $operation Operation.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function args( $operation ) {
		if ( 'database' === $operation ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Checked in handle(); the operation refuses what is not one of its parts.
			$args = array( 'parts' => isset( $_POST['parts'] ) && is_array( $_POST['parts'] ) ? array_values( array_filter( wp_unslash( $_POST['parts'] ), 'is_string' ) ) : array() );
			foreach ( array( 'keep', 'revision_days', 'trash_days' ) as $name ) {
				$args[ $name ] = preg_match( '/^\d{1,4}$/', Ui::sent( $name ) ) ? (int) Ui::sent( $name ) : -1;
			}
			return $args;
		}
		if ( 'settings' === $operation ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Checked in handle(); only the path made by PHP is used.
			$file = isset( $_FILES['file']['tmp_name'], $_FILES['file']['error'] ) && is_string( $_FILES['file']['tmp_name'] ) && UPLOAD_ERR_OK === $_FILES['file']['error'] ? $_FILES['file']['tmp_name'] : '';
			$text = '' !== $file && is_uploaded_file( $file ) && (int) filesize( $file ) <= Importer::MAX_BYTES ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			$read = Importer::read( $text );
			return is_wp_error( $read ) ? $read : array( 'values' => $read );
		}
		return array();
	}

	/**
	 * Confirms with what was chosen: items of the page, and whole groups.
	 *
	 * @param array<string, mixed> $job  Plan.
	 * @param int                  $user User.
	 * @return true|\WP_Error
	 */
	private static function confirm( array $job, $user ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Checked in handle(); the groups are only compared with the ones that exist.
		$chosen = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? array_map( 'absint', array_filter( wp_unslash( $_POST['items'] ), 'is_scalar' ) ) : array();
		$groups = isset( $_POST['groups'] ) && is_array( $_POST['groups'] ) ? array_filter( wp_unslash( $_POST['groups'] ), 'is_string' ) : array();
		// phpcs:enable
		if ( $groups ) {
			$items = Plan::items( $job );
			if ( is_wp_error( $items ) ) {
				return $items;
			}
			foreach ( self::groups( $items ) as $group => $indexes ) {
				if ( in_array( (string) $group, $groups, true ) ) {
					$chosen = array_merge( $chosen, $indexes );
				}
			}
		}
		$count = preg_match( '/^\d{1,6}$/', Ui::sent( 'count' ) ) ? (int) Ui::sent( 'count' ) : 0;
		return Plan::confirm( $job['id'], $user, $count, Ui::sent( 'hash' ), array_values( array_unique( $chosen ) ) );
	}

	/**
	 * Where a plan is.
	 *
	 * @param string               $operation Operation.
	 * @param array<string, mixed> $job       Plan.
	 * @param int                  $page      Page.
	 * @return void
	 */
	private static function plan( $operation, array $job, $page ) {
		$state = $job['state'];
		if ( in_array( $job['status'], Store::OPEN, true ) ) {
			$applying = isset( $state['phase'] ) && 'apply' === $state['phase'];
			echo '<h3>' . esc_html( $applying ? __( 'Doing what was confirmed', 'facilitated-routines' ) : __( 'Simulating', 'facilitated-routines' ) ) . '</h3>';
			Ui::progress( '/plans/' . $job['id'] . '/run', $applying ? $job['done'] : 0, $applying ? $job['total'] : 0 );
			echo '<div class="fr-actions">';
			self::one( $operation, 'continue', __( 'Continue', 'facilitated-routines' ), $job['id'] );
			self::one( $operation, 'cancel', $applying ? __( 'Stop here', 'facilitated-routines' ) : __( 'Discard this list', 'facilitated-routines' ), $job['id'] );
			echo '</div>';
			return;
		}
		if ( isset( $state['applied'] ) ) {
			self::result( $operation, $job );
			return;
		}
		if ( 'ready' !== $job['status'] ) {
			Ui::notice( 'warning', isset( $state['error'] ) && '' !== $state['error'] ? (string) $state['error'] : __( 'This list is no longer valid. Simulate again.', 'facilitated-routines' ) );
			return;
		}
		$items = Plan::items( $job );
		if ( is_wp_error( $items ) ) {
			Ui::notice( 'error', $items->get_error_message() );
			return;
		}
		self::check( $operation, $job, $items, $page );
	}

	/**
	 * What was done.
	 *
	 * @param string               $operation Operation.
	 * @param array<string, mixed> $job       Plan.
	 * @return void
	 */
	private static function result( $operation, array $job ) {
		$state = $job['state'];
		/* translators: 1: items done, 2: items skipped, 3: items with error. */
		$text = sprintf( __( 'Done: %1$d. Skipped because they changed: %2$d. Errors: %3$d.', 'facilitated-routines' ), $state['applied'], $state['skipped'], $job['errors'] );
		echo '<h3>' . esc_html( Labels::status( $job['status'] ) ) . '</h3>';
		Ui::notice( $job['errors'] || 'stopped' === $job['status'] ? 'warning' : 'success', trim( $text . ' ' . ( isset( $state['last_error'] ) ? (string) $state['last_error'] : '' ) ) );
		$batch = isset( $state['batch'] ) ? (string) $state['batch'] : '';
		$left  = '' === $batch ? 0 : Journal::entries(
			array(
				'batch'    => $batch,
				'status'   => 'done',
				'per_page' => 1,
			)
		)['total'];
		echo '<div class="fr-actions">';
		if ( $left ) {
			self::one( $operation, 'undo', __( 'Undo this batch', 'facilitated-routines' ), $job['id'] );
		}
		if ( '' !== $batch ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=facilitated-routines-history&batch=' . rawurlencode( $batch ) ) ) . '">' . esc_html__( 'See it in the history', 'facilitated-routines' ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * The list to check, and the confirmation.
	 *
	 * @param string                           $operation Operation.
	 * @param array<string, mixed>             $job       Plan.
	 * @param array<int, array<string, mixed>> $items     Items.
	 * @param int                              $page      Page.
	 * @return void
	 */
	private static function check( $operation, array $job, array $items, $page ) {
		$total = count( $items );
		/* translators: %d: number of items. */
		echo '<h3>' . esc_html( sprintf( _n( 'Simulation: %d item', 'Simulation: %d items', $total, 'facilitated-routines' ), $total ) ) . '</h3>';
		if ( ! empty( $job['state']['left_out'] ) ) {
			/* translators: %d: number of items. */
			Ui::notice( 'warning', sprintf( __( 'Left out, because the history has no room to keep them: %d.', 'facilitated-routines' ), (int) $job['state']['left_out'] ) );
		}
		if ( ! $items ) {
			echo '<p>' . esc_html__( 'Nothing to change.', 'facilitated-routines' ) . '</p>';
			self::one( $operation, 'cancel', __( 'Close', 'facilitated-routines' ), $job['id'] );
			return;
		}
		$pages = (int) ceil( $total / self::PER_PAGE );
		$page  = min( $page, $pages );
		/* translators: %s: hour. */
		$about = sprintf( __( 'Nothing was changed yet. Check the list, choose, and confirm until %s.', 'facilitated-routines' ), wp_date( get_option( 'time_format' ), (int) $job['state']['expires'] ) );
		echo '<p>' . esc_html( $about . ' ' . __( 'What is uncertain is never selected for you.', 'facilitated-routines' ) ) . '</p>';
		if ( ! empty( $job['state']['truncated'] ) ) {
			/* translators: %d: number of items. */
			Ui::notice( 'warning', sprintf( __( 'There are more: one simulation has at most %d items.', 'facilitated-routines' ), Plan::MAX_ITEMS ) );
		}
		$selected = Plan::default_selection( $items );
		$groups   = self::groups( $items );
		self::form(
			$operation,
			'confirm',
			$job['id'],
			array(
				'hash'      => (string) $job['state']['hash'],
				'list_page' => $page,
			)
		);
		if ( $pages > 1 ) {
			echo '<fieldset class="fr-groups"><legend>' . esc_html__( 'Whole groups, with the items of every page', 'facilitated-routines' ) . '</legend>';
			foreach ( $groups as $group => $indexes ) {
				list( $type, $sure ) = explode( '-', (string) $group );
				/* translators: 1: kind of item, 2: number of items. */
				$name = sprintf( __( '%1$s: %2$s', 'facilitated-routines' ), Labels::type( $type ) . ( 'sure' === $sure ? '' : ', ' . __( 'uncertain', 'facilitated-routines' ) ), number_format_i18n( count( $indexes ) ) );
				echo '<label><input type="checkbox" name="groups[]" value="' . esc_attr( (string) $group ) . '" data-fr-group="' . esc_attr( (string) $group ) . '" data-fr-size="' . count( $indexes ) . '"> ' . esc_html( $name ) . '</label>';
			}
			/* translators: 1: page, 2: number of pages. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Page %1$d of %2$d. In the list below, only the items of this page are chosen one by one, and the choice is lost when the page changes: confirm first.', 'facilitated-routines' ), $page, $pages ) ) . '</p></fieldset>';
		}
		self::items( $operation, $items, $pages > 1 ? array() : $selected, $page );
		self::pager( $operation, $job['id'], $page, $pages );
		$field = 'faciro-count-' . $operation;
		echo '<div class="fr-confirm"><p class="fr-chosen" role="status" hidden></p><p><label for="' . esc_attr( $field ) . '">' . esc_html__( 'Type the number of selected items to confirm', 'facilitated-routines' ) . '</label> <input type="number" id="' . esc_attr( $field ) . '" name="count" min="1" max="' . (int) $total . '" required autocomplete="off" class="small-text"></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Confirm', 'facilitated-routines' ) . '</button></p></div></form>';
		self::one( $operation, 'cancel', __( 'Discard this list', 'facilitated-routines' ), $job['id'] );
	}

	/**
	 * Items of a page.
	 *
	 * @param string                           $operation Operation.
	 * @param array<int, array<string, mixed>> $items     Items.
	 * @param int[]                            $selected  Selected from the start.
	 * @param int                              $page      Page.
	 * @return void
	 */
	private static function items( $operation, array $items, array $selected, $page ) {
		Ui::table_open( __( 'Items of the simulation', 'facilitated-routines' ), array( __( 'Select', 'facilitated-routines' ), __( 'Item', 'facilitated-routines' ), __( 'Before', 'facilitated-routines' ), __( 'After', 'facilitated-routines' ), __( 'Reason', 'facilitated-routines' ) ), 'faciro-simulation' );
		foreach ( array_slice( $items, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, true ) as $index => $item ) {
			$label = 'setting' === $item['type'] ? Labels::setting( $item['key'] ) : ( '' === $item['label'] ? '#' . $item['id'] : $item['label'] );
			$group = self::group( $item );
			echo '<tr><td data-colname="' . esc_attr__( 'Select', 'facilitated-routines' ) . '"><input type="checkbox" name="items[]" value="' . (int) $index . '" aria-label="' . esc_attr( $label ) . '" data-fr-of="' . esc_attr( $group ) . '" ' . checked( in_array( $index, $selected, true ), true, false ) . '></td>';
			echo '<th scope="row" data-colname="' . esc_attr__( 'Item', 'facilitated-routines' ) . '">' . esc_html( $label ) . '</th>';
			if ( 'root_file' === $operation ) {
				$diff = wp_text_diff( wp_check_invalid_utf8( $item['before'], true ), wp_check_invalid_utf8( $item['after'], true ) );
				echo '<td colspan="2" data-colname="' . esc_attr__( 'Difference', 'facilitated-routines' ) . '"><div class="fr-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Difference', 'facilitated-routines' ) . '">' . ( '' === (string) $diff ? esc_html__( 'Only line breaks or bytes that are not text are different.', 'facilitated-routines' ) : wp_kses_post( $diff ) ) . '</div></td>';
			} else {
				foreach ( array(
					'before' => __( 'Before', 'facilitated-routines' ),
					'after'  => __( 'After', 'facilitated-routines' ),
				) as $name => $title ) {
					$value = 'setting' === $item['type'] ? Labels::value( $item['key'], $item[ $name ] ) : $item[ $name ];
					echo '<td' . ( Ui::is_long( $value ) ? ' class="fr-long"' : '' ) . ' data-colname="' . esc_attr( $title ) . '">' . esc_html( $value ) . '</td>';
				}
			}
			echo '<td class="fr-long" data-colname="' . esc_attr__( 'Reason', 'facilitated-routines' ) . '"><strong>' . esc_html( Labels::certainty( $item['certainty'] ) ) . '.</strong> ' . esc_html( $item['reason'] ) . '</td></tr>';
		}
		Ui::table_close();
	}

	/**
	 * Pages of the list.
	 *
	 * @param string $operation Operation.
	 * @param int    $plan      Plan.
	 * @param int    $page      Page.
	 * @param int    $pages     Pages.
	 * @return void
	 */
	private static function pager( $operation, $plan, $page, $pages ) {
		if ( $pages < 2 ) {
			return;
		}
		echo '<nav class="fr-filters" aria-label="' . esc_attr__( 'Pages of the list', 'facilitated-routines' ) . '"><ul>';
		for ( $i = 1; $i <= $pages; $i++ ) {
			/* translators: %d: number of the page. */
			echo '<li><a href="' . esc_url( self::url( $operation, $plan, $i ) ) . '"' . ( $i === $page ? ' aria-current="page"' : '' ) . ' aria-label="' . esc_attr( sprintf( __( 'Page %d', 'facilitated-routines' ), $i ) ) . '">' . (int) $i . '</a></li>';
		}
		echo '</ul></nav>';
	}

	/**
	 * Positions of the items, by type and certainty.
	 *
	 * @param array<int, array<string, mixed>> $items Items.
	 * @return array<string, int[]>
	 */
	private static function groups( array $items ) {
		$groups = array();
		foreach ( $items as $index => $item ) {
			$groups[ self::group( $item ) ][] = $index;
		}
		return $groups;
	}

	/**
	 * Group of an item.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string
	 */
	private static function group( array $item ) {
		return $item['type'] . '-' . ( Operation::UNCERTAIN === $item['certainty'] ? 'unsure' : 'sure' );
	}

	/**
	 * A form with one button.
	 *
	 * @param string $operation Operation.
	 * @param string $action    Step.
	 * @param string $button    Text.
	 * @param int    $plan      Plan.
	 * @return void
	 */
	private static function one( $operation, $action, $button, $plan ) {
		self::form( $operation, $action, $plan );
		echo '<p><button type="submit" class="button">' . esc_html( $button ) . '</button></p></form>';
	}

	/**
	 * Beginning of a form.
	 *
	 * @param string                    $operation Operation.
	 * @param string                    $action    Step.
	 * @param int                       $plan      Plan.
	 * @param array<string, string|int> $more      More fields.
	 * @return void
	 */
	private static function form( $operation, $action, $plan = 0, array $more = array() ) {
		Ui::form(
			self::ACTION,
			array(
				'operation' => $operation,
				'do'        => $action,
				'plan'      => $plan,
			) + $more
		);
	}

	/**
	 * Goes to an address of the panel.
	 *
	 * @param string $url Address.
	 * @return never
	 */
	private static function go( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
