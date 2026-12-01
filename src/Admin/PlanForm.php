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
use FacilitatedRoutines\Storage\Tables;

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
	 * Icon of each operation.
	 */
	const ICONS = array(
		'media_clean'    => 'image',
		'media_rename'   => 'tag',
		'orphan_files'   => 'file',
		'image_location' => 'pin',
		'broken_links'   => 'link',
		'broken_images'  => 'image',
		'featured'       => 'image',
		'database'       => 'db',
		'settings'       => 'cog',
		'root_file'      => 'doc',
	);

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
		echo '<section id="faciro-' . esc_attr( $operation ) . '" class="fr-routine' . ( self::wanted( $operation ) ? ' fr-open' : '' ) . ' fr-section faciro-media" tabindex="-1" aria-labelledby="faciro-' . esc_attr( $operation ) . '-title">';
		echo '<div class="fr-routine-head">' . Ui::tile( isset( self::ICONS[ $operation ] ) ? self::ICONS[ $operation ] : 'queue', 'orphan_files' === $operation ? 'undo' : 'info' ) . '<div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		echo '<h2 id="faciro-' . esc_attr( $operation ) . '-title">' . esc_html( '' === $title ? Labels::operation( $operation ) : $title ) . '</h2>';
		if ( '' !== $about ) {
			echo '<p>' . esc_html( $about ) . '</p>';
		}
		echo '</div></div>';
		if ( ! $registry || ! Capabilities::allows( get_current_user_id(), $registry->capability() ) ) {
			echo '<p>' . esc_html( Guard::is_on() ? __( 'Read-only mode until the migration ends.', 'facilitated-routines' ) : __( 'Your account can see this screen, and cannot run this routine.', 'facilitated-routines' ) ) . '</p></section>';
			return;
		}
		$wanted = self::wanted( $operation );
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
			echo '<div class="fr-routine-foot"><p class="description">' . esc_html__( 'Only lists. Nothing changes before you confirm.', 'facilitated-routines' ) . ' <span>' . esc_html( self::last( $operation ) ) . '</span></p>';
			echo '<button type="submit" class="button button-primary fr-go">' . Ui::icon( 'eye' ) . '<span>' . esc_html__( 'Simulate', 'facilitated-routines' ) . '</span><span class="screen-reader-text">: ' . esc_html( '' === $title ? Labels::operation( $operation ) : $title ) . '</span></button></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		echo '</section>';
	}

	/**
	 * Plan of this operation that the address asks for.
	 *
	 * @param string $operation Operation.
	 * @return int
	 */
	public static function wanted( $operation ) {
		return sanitize_key( Ui::query( 'faciro_op' ) ) === $operation ? absint( Ui::query( 'faciro_plan' ) ) : 0;
	}

	/**
	 * When the operation last changed something, as the history tells. One query for all the routines of the screen.
	 *
	 * @param string $operation Operation.
	 * @return string
	 */
	private static function last( $operation ) {
		static $dates = array();
		$site         = get_current_blog_id();
		if ( ! isset( $dates[ $site ] ) ) {
			$dates[ $site ] = Tables::is_ready() ? Journal::last_dates() : array();
		}
		/* translators: %s: time, like "6 days". */
		return isset( $dates[ $site ][ $operation ] ) ? sprintf( __( 'Last change: %s ago.', 'facilitated-routines' ), human_time_diff( (int) strtotime( $dates[ $site ][ $operation ] . ' UTC' ) ) ) : __( 'No change in the history.', 'facilitated-routines' );
	}

	/**
	 * Whether something of a list can be undone.
	 *
	 * @param string                           $operation Operation.
	 * @param array<int, array<string, mixed>> $items     Items.
	 * @return bool
	 */
	private static function has_back( $operation, array $items ) {
		$registry = Registry::get( $operation );
		foreach ( $items as $item ) {
			if ( $registry && $registry->undoable( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether everything of a list can be undone.
	 *
	 * @param string                           $operation Operation.
	 * @param array<int, array<string, mixed>> $items     Items.
	 * @return bool
	 */
	private static function all_back( $operation, array $items ) {
		foreach ( $items as $item ) {
			if ( ! self::has_back( $operation, array( $item ) ) ) {
				return false;
			}
		}
		return true;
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
			// What the database cleanup takes away has no way back in every case: the step only shows when the list is known.
			Ui::steps( $applying ? 3 : 1, 'database' !== $operation );
			echo '<h3>' . esc_html( $applying ? __( 'Doing what was confirmed', 'facilitated-routines' ) : __( 'Simulating', 'facilitated-routines' ) ) . '</h3>';
			Ui::progress( '/plans/' . $job['id'] . '/run', $applying ? $job['done'] : 0, $applying ? $job['total'] : 0 );
			echo '<div class="fr-actions">';
			self::one( $operation, 'continue', __( 'Continue', 'facilitated-routines' ), $job['id'], 'button-primary' );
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
		$text   = sprintf( __( 'Done: %1$d. Skipped because they changed: %2$d. Errors: %3$d.', 'facilitated-routines' ), $state['applied'], $state['skipped'], $job['errors'] );
		$text   = trim( $text . ' ' . ( isset( $state['last_error'] ) ? (string) $state['last_error'] : '' ) );
		$batch  = isset( $state['batch'] ) ? (string) $state['batch'] : '';
		$left   = self::of_batch( $batch, 'done' );
		$undone = self::of_batch( $batch, 'undone' )['total'];
		$back   = $left['total'] && $left['until'] > time();
		$days   = $back ? (int) ceil( ( $left['until'] - time() ) / DAY_IN_SECONDS ) : 0;
		$whole  = ! $left['total'] && $undone && (int) $state['applied'] === $undone;
		$bad    = $job['errors'] || 'done' !== $job['status'];
		Ui::steps( $back ? 4 : 5, $back || $undone );
		$title = Labels::status( $job['status'] );
		if ( $whole ) {
			$title = __( 'Everything is back in place', 'facilitated-routines' );
		} elseif ( ! $bad ) {
			/* translators: %d: number of items. */
			$title = sprintf( _n( '%d item done', '%d items done', (int) $state['applied'], 'facilitated-routines' ), (int) $state['applied'] );
		}
		$picture = Ui::tile( $bad ? 'alert' : 'check', $bad ? 'bad' : 'ok' );
		if ( $whole ) {
			$picture = Ui::tile( 'undo', 'undo' );
		} elseif ( $back && ! $bad ) {
			$picture = Ui::ring( $days, max( $days, $left['days'] ) );
		}
		echo '<div class="fr-result' . ( $bad ? ' fr-is-bad' : '' ) . '"><div class="fr-result-text">' . $picture . '<div><h3>' . esc_html( $title ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is made.
		echo '<p>' . esc_html( $text ) . '</p>';
		if ( $back ) {
			/* translators: 1: number of changes, 2: date and hour. */
			echo '<p>' . esc_html( sprintf( _n( '%1$d change is in the history, with the previous value. It can be undone until %2$s.', '%1$d changes are in the history, with the previous value. They can be undone until %2$s.', $left['total'], 'facilitated-routines' ), $left['total'], Ui::date( $left['until'] ) ) ) . '</p>';
		}
		if ( $undone && ! $whole ) {
			/* translators: %d: number of changes. */
			echo '<p>' . esc_html( sprintf( _n( '%d change of this batch was undone.', '%d changes of this batch were undone.', $undone, 'facilitated-routines' ), $undone ) ) . '</p>';
		}
		echo '</div></div><div class="fr-actions">';
		if ( $back ) {
			self::one( $operation, 'undo', __( 'Undo this batch', 'facilitated-routines' ), $job['id'], 'fr-undo', 'undo' );
		}
		if ( '' !== $batch ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=facilitated-routines-history&batch=' . rawurlencode( $batch ) ) ) . '">' . esc_html__( 'See it in the history', 'facilitated-routines' ) . '</a>';
		}
		if ( in_array( $operation, array( 'media_clean', 'orphan_files' ), true ) && $left['total'] ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=facilitated-routines-quarantine' ) ) . '">' . Ui::icon( 'box' ) . '<span>' . esc_html__( 'See the quarantine', 'facilitated-routines' ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		echo '<a class="button" href="' . esc_url( self::url( $operation ) ) . '">' . esc_html__( 'Back to the routines', 'facilitated-routines' ) . '</a></div></div>';
	}

	/**
	 * Entries of a batch with a status: how many, until when the first one can be undone, and the days it had.
	 *
	 * @param string $batch  Batch.
	 * @param string $status Status.
	 * @return array{total: int, until: int, days: int}
	 */
	private static function of_batch( $batch, $status ) {
		$out = array(
			'total' => 0,
			'until' => 0,
			'days'  => 0,
		);
		if ( '' === $batch ) {
			return $out;
		}
		$args  = array(
			'batch'    => $batch,
			'status'   => $status,
			'per_page' => 1,
		);
		$found = Journal::entries( $args );
		// The list goes from the newest to the oldest: the last page is the one that ends first.
		$first = $found['total'] > 1 ? Journal::entries( $args + array( 'page' => $found['total'] ) ) : $found;
		if ( $first['items'] ) {
			$out['until'] = (int) strtotime( $first['items'][0]['expires_at'] . ' UTC' );
			$out['days']  = (int) round( ( $out['until'] - (int) strtotime( $first['items'][0]['created_at'] . ' UTC' ) ) / DAY_IN_SECONDS );
		}
		$out['total'] = $found['total'];
		return $out;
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
		$back  = self::has_back( $operation, $items );
		Ui::steps( 2, $back );
		/* translators: %d: number of items. */
		echo '<div class="fr-check-head"><div><h3>' . esc_html( sprintf( _n( 'Simulation: %d item', 'Simulation: %d items', $total, 'facilitated-routines' ), $total ) ) . '</h3>';
		if ( ! $items ) {
			echo '<p>' . esc_html__( 'Nothing to change.', 'facilitated-routines' ) . '</p></div>';
			self::one( $operation, 'cancel', __( 'Close', 'facilitated-routines' ), $job['id'] );
			echo '</div>';
			self::left_out( $job );
			return;
		}
		$pages = (int) ceil( $total / self::PER_PAGE );
		$page  = min( $page, $pages );
		/* translators: %s: hour. */
		$about = sprintf( __( 'Nothing was changed yet. Check the list, choose, and confirm until %s.', 'facilitated-routines' ), wp_date( get_option( 'time_format' ), (int) $job['state']['expires'] ) );
		echo '<p>' . esc_html( $about . ' ' . __( 'What is uncertain is never selected for you.', 'facilitated-routines' ) ) . '</p></div>';
		self::one( $operation, 'cancel', __( 'Discard this list', 'facilitated-routines' ), $job['id'] );
		echo '</div>';
		self::left_out( $job );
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
		$safe  = self::all_back( $operation, $items );
		$field = 'faciro-count-' . $operation;
		echo '<div class="fr-confirm"><div class="fr-confirm-text"><p class="fr-chosen" role="status" hidden></p><label for="' . esc_attr( $field ) . '">' . esc_html__( 'Type the number of selected items to confirm', 'facilitated-routines' ) . '</label></div>';
		echo '<div class="fr-confirm-do"><input type="number" id="' . esc_attr( $field ) . '" name="count" min="1" max="' . (int) $total . '" required autocomplete="off" inputmode="numeric" class="small-text">';
		echo '<button type="submit" class="button button-primary' . ( $safe ? '' : ' fr-danger' ) . '">' . Ui::icon( $safe ? 'check' : 'alert' ) . '<span>' . esc_html__( 'Confirm', 'facilitated-routines' ) . '</span></button></div></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
	}

	/**
	 * Says what the history had no room to keep.
	 *
	 * @param array<string, mixed> $job Plan.
	 * @return void
	 */
	private static function left_out( array $job ) {
		if ( ! empty( $job['state']['left_out'] ) ) {
			/* translators: %d: number of items. */
			Ui::notice( 'warning', sprintf( __( 'Left out, because the history has no room to keep them: %d.', 'facilitated-routines' ), (int) $job['state']['left_out'] ) );
		}
	}

	/**
	 * Label of how sure the reason of an item is, and of what has no way back.
	 *
	 * @param string               $operation Operation.
	 * @param array<string, mixed> $item      Item.
	 * @return string HTML.
	 */
	private static function tags( $operation, array $item ) {
		$sure = Operation::UNCERTAIN !== $item['certainty'];
		$html = Ui::tag( Labels::certainty( $item['certainty'] ), $sure ? 'ok' : 'undo', $sure ? 'check' : 'alert' );
		return self::has_back( $operation, array( $item ) ) ? $html : $html . ' ' . Ui::tag( __( 'No undo', 'facilitated-routines' ), 'bad', 'alert' );
	}

	/**
	 * Small picture of an image of the library.
	 *
	 * @param array<string, mixed> $item Item.
	 * @return string HTML.
	 */
	private static function picture( array $item ) {
		if ( 'attachment' !== $item['type'] || ! wp_attachment_is_image( (int) $item['id'] ) ) {
			return '';
		}
		return wp_get_attachment_image(
			(int) $item['id'],
			array( 56, 56 ),
			false,
			array(
				'alt'     => '',
				'class'   => 'fr-thumb',
				'loading' => 'lazy',
			)
		);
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
			echo '<tr><td class="fr-tick" data-colname="' . esc_attr__( 'Select', 'facilitated-routines' ) . '"><label><input type="checkbox" name="items[]" value="' . (int) $index . '" aria-label="' . esc_attr( $label ) . '" data-fr-of="' . esc_attr( $group ) . '" ' . checked( in_array( $index, $selected, true ), true, false ) . '></label></td>';
			echo '<th scope="row" data-colname="' . esc_attr__( 'Item', 'facilitated-routines' ) . '"><div class="fr-item">' . self::picture( $item ) . '<span>' . esc_html( $label ) . '</span></div></th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
			if ( 'root_file' === $operation ) {
				$diff = Diff::html( (string) $item['before'], (string) $item['after'] );
				echo '<td colspan="2" data-colname="' . esc_attr__( 'Difference', 'facilitated-routines' ) . '"><div class="fr-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Difference', 'facilitated-routines' ) . '">' . ( '' === (string) $diff ? esc_html__( 'Only line breaks or bytes that are not text are different.', 'facilitated-routines' ) : $diff ) . '</div></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
			} else {
				foreach ( array(
					'before' => __( 'Before', 'facilitated-routines' ),
					'after'  => __( 'After', 'facilitated-routines' ),
				) as $name => $title ) {
					$value = 'setting' === $item['type'] ? Labels::value( $item['key'], $item[ $name ] ) : $item[ $name ];
					echo '<td' . ( Ui::is_long( $value ) ? ' class="fr-long"' : '' ) . ' data-colname="' . esc_attr( $title ) . '">' . esc_html( $value ) . '</td>';
				}
			}
			echo '<td class="fr-long" data-colname="' . esc_attr__( 'Reason', 'facilitated-routines' ) . '">' . self::tags( $operation, $item ) . '<span class="fr-reason">' . esc_html( $item['reason'] ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in tags().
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
	 * @param string $look      Class of the button.
	 * @param string $icon      Icon.
	 * @return void
	 */
	private static function one( $operation, $action, $button, $plan, $look = '', $icon = '' ) {
		self::form( $operation, $action, $plan );
		echo '<p><button type="submit" class="' . esc_attr( trim( 'button ' . $look ) ) . '">' . Ui::icon( $icon ) . esc_html( $button ) . '</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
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
