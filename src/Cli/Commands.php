<?php
/**
 * Command line.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Cli;

use FacilitatedRoutines\Admin\Labels;
use FacilitatedRoutines\Health\Conflicts;
use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Scheduler;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Files\FilesScreen;
use FacilitatedRoutines\Modules\Files\RootFile;
use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Rest\HistoryRoutes;
use FacilitatedRoutines\Rest\TrafficRoutes;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Plan;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Settings\Importer;
use FacilitatedRoutines\Migration\Choices;
use FacilitatedRoutines\Migration\Guard;
use FacilitatedRoutines\Migration\Migrator;
use FacilitatedRoutines\Migration\OldData;
use FacilitatedRoutines\Migration\State;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, plans, history, quarantine and queue of Facilitated Routines.
 *
 * The permissions are the ones of the panel: use --user. What changes the site only shows what it
 * would do; --apply does it.
 */
class Commands {

	/**
	 * Registers the command.
	 *
	 * @return void
	 */
	public static function register() {
		foreach ( array( 'status', 'settings', 'plan', 'history', 'quarantine', 'jobs', 'traffic', 'files', 'migration' ) as $name ) {
			\WP_CLI::add_command( 'faciro ' . $name, array( __CLASS__, $name ) );
		}
		\WP_CLI::add_command( 'faciro updates', array( UpdatesCommand::class, 'run' ) );
		\WP_CLI::add_command( 'faciro checks', array( ChecksCommand::class, 'run' ) );
		\WP_CLI::add_command( 'faciro audit', array( ContentCommands::class, 'audit' ) );
		\WP_CLI::add_command( 'faciro links', array( ContentCommands::class, 'links' ) );
	}

	/**
	 * Shows the state of the plugin.
	 *
	 * ## EXAMPLES
	 *
	 *     wp faciro status --user=admin
	 *
	 * @return void
	 */
	public static function status() {
		self::need( Capabilities::VIEW );
		\WP_CLI::line( __( 'Version', 'facilitated-routines' ) . ': ' . FACIRO_VERSION );
		\WP_CLI::line( __( 'History', 'facilitated-routines' ) . ': ' . Journal::entries( array( 'per_page' => 1 ) )['total'] );
		\WP_CLI::line( __( 'Quarantine', 'facilitated-routines' ) . ': ' . Quarantine::held( 1, 1 )['total'] );
		\WP_CLI::line( __( 'Open tasks', 'facilitated-routines' ) . ': ' . Store::search( array( 'status' => Store::OPEN ) )['total'] );
		foreach ( Conflicts::advice() as $advice ) {
			\WP_CLI::warning( $advice['message'] );
		}
	}

	/**
	 * Reads and changes settings.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, get, set, export or import.
	 *
	 * [<name>]
	 * : Name of the setting (get, set) or file (import; - reads the standard input).
	 *
	 * [<value>]
	 * : Value, in JSON (set).
	 *
	 * [--apply]
	 * : Does it. Without this, only shows what would change.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function settings( $args, $options ) {
		$action = isset( $args[0] ) ? $args[0] : '';
		self::need( in_array( $action, array( 'list', 'get' ), true ) ? Capabilities::VIEW : Capabilities::MANAGE );
		$name = isset( $args[1] ) ? (string) $args[1] : '';
		switch ( $action ) {
			case 'list':
				foreach ( Repository::all() as $key => $value ) {
					\WP_CLI::line( $key . ': ' . wp_json_encode( $value ) );
				}
				return;
			case 'get':
				if ( '' === Schema::type( $name ) ) {
					\WP_CLI::error( __( 'Unknown setting.', 'facilitated-routines' ) );
				}
				\WP_CLI::line( (string) wp_json_encode( Repository::get( $name ) ) );
				return;
			case 'export':
				\WP_CLI::line( (string) wp_json_encode( Importer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				return;
			case 'set':
				$value = isset( $args[2] ) ? json_decode( (string) $args[2], true ) : null;
				self::settings_plan( self::sure( Schema::clean( $name, $value ), $name ), $options );
				return;
			case 'import':
				$text = '-' === $name ? file_get_contents( 'php://stdin', false, null, 0, Importer::MAX_BYTES + 1 ) : ( is_file( $name ) && is_readable( $name ) ? file_get_contents( $name, false, null, 0, Importer::MAX_BYTES + 1 ) : '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of who runs the command.
				$read = Importer::read( $text );
				if ( is_wp_error( $read ) ) {
					\WP_CLI::error( $read->get_error_message() );
				}
				self::settings_plan( $read, $options );
				return;
		}
		\WP_CLI::error( __( 'Use list, get, set, export or import.', 'facilitated-routines' ) );
	}

	/**
	 * Makes a plan of an operation and, with --apply, does it.
	 *
	 * ## OPTIONS
	 *
	 * <operation>
	 * : Operation.
	 *
	 * [<args>]
	 * : Arguments, in JSON.
	 *
	 * [--apply]
	 * : Does it, with the items that are not uncertain.
	 *
	 * [--count=<number>]
	 * : Number of items expected. Required with --apply.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function plan( $args, $options ) {
		self::need( Capabilities::RUN );
		$values = isset( $args[1] ) ? json_decode( (string) $args[1], true ) : array();
		if ( ! is_array( $values ) ) {
			\WP_CLI::error( __( 'The arguments are not valid JSON.', 'facilitated-routines' ) );
		}
		if ( ! empty( $options['apply'] ) && ! isset( $options['count'] ) ) {
			\WP_CLI::error( __( 'Use --count with the number of items shown without --apply.', 'facilitated-routines' ) );
		}
		self::run_plan( Plan::create( isset( $args[0] ) ? (string) $args[0] : '', (array) $values, get_current_user_id() ), $options, isset( $options['count'] ) ? (int) $options['count'] : null );
	}

	/**
	 * Lists the history and undoes.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, undo or undo-batch.
	 *
	 * [<id>]
	 * : Entry or batch.
	 *
	 * [--apply]
	 * : Does it. Without this, only shows what would be undone.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function history( $args, $options ) {
		$action = isset( $args[0] ) ? $args[0] : '';
		$id     = isset( $args[1] ) ? (string) $args[1] : '';
		self::need( 'list' === $action ? Capabilities::VIEW : Capabilities::RUN );
		if ( 'list' === $action ) {
			self::lines( Journal::entries( array( 'per_page' => 50 ) )['items'] );
			return;
		}
		$one = 'undo' === $action ? Journal::find( (int) $id ) : null;
		if ( ! in_array( $action, array( 'undo', 'undo-batch' ), true ) || ( 'undo' === $action && ! $one ) ) {
			\WP_CLI::error( __( 'Use list, undo <entry> or undo-batch <batch>.', 'facilitated-routines' ) );
		}
		self::lines(
			$one ? array( $one ) : Journal::entries(
				array(
					'batch'    => '' === $id ? '-' : $id,
					'status'   => 'done',
					'per_page' => 100,
				)
			)['items']
		);
		if ( empty( $options['apply'] ) ) {
			\WP_CLI::line( __( 'Nothing was changed. Use --apply to undo.', 'facilitated-routines' ) );
			return;
		}
		if ( $one ) {
			$done = Journal::undo( (int) $id, get_current_user_id() );
			if ( is_wp_error( $done ) ) {
				\WP_CLI::error( $done->get_error_message() );
			}
			\WP_CLI::success( __( 'Undone.', 'facilitated-routines' ) );
			return;
		}
		$undone = 0;
		do {
			$out     = Journal::undo_batch( $id, get_current_user_id() );
			$undone += count( $out['undone'] );
			foreach ( $out['errors'] as $entry => $message ) {
				\WP_CLI::warning( $entry . ': ' . $message );
			}
		} while ( $out['undone'] && $out['left'] );
		/* translators: %d: number of changes. */
		\WP_CLI::success( sprintf( _n( '%d change undone.', '%d changes undone.', $undone, 'facilitated-routines' ), $undone ) );
	}

	/**
	 * Lists and restores files of the quarantine.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list or restore.
	 *
	 * [<id>]
	 * : File.
	 *
	 * [--apply]
	 * : Does it.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function quarantine( $args, $options ) {
		$action = isset( $args[0] ) ? $args[0] : '';
		self::need( 'list' === $action ? Capabilities::VIEW : Capabilities::RUN );
		if ( 'list' === $action ) {
			foreach ( Quarantine::held( 1, 100 )['items'] as $row ) {
				\WP_CLI::line( $row['id'] . ' ' . $row['path'] . ' ' . $row['expires_at'] );
			}
			return;
		}
		$row = 'restore' === $action && isset( $args[1] ) ? Quarantine::find( (int) $args[1] ) : null;
		if ( ! $row ) {
			\WP_CLI::error( __( 'Use list or restore <file>.', 'facilitated-routines' ) );
		}
		\WP_CLI::line( __( 'Restore', 'facilitated-routines' ) . ': ' . $row['path'] );
		if ( empty( $options['apply'] ) ) {
			\WP_CLI::line( __( 'Nothing was changed. Use --apply to restore.', 'facilitated-routines' ) );
			return;
		}
		$done = HistoryRoutes::restore_file( (int) $row['id'], get_current_user_id() );
		if ( is_wp_error( $done ) ) {
			\WP_CLI::error( $done->get_error_message() );
		}
		\WP_CLI::success( __( 'Restored.', 'facilitated-routines' ) );
	}

	/**
	 * Lists the queue, runs it, and starts routines.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, run, start or schedule.
	 *
	 * [<name>]
	 * : Task (run) or routine (start).
	 *
	 * [--apply]
	 * : Runs (run, start). Without this, only shows what would run.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function jobs( $args, $options ) {
		$action = isset( $args[0] ) ? $args[0] : '';
		$name   = isset( $args[1] ) ? (string) $args[1] : '';
		self::need( in_array( $action, array( 'list', 'schedule' ), true ) ? Capabilities::VIEW : Capabilities::RUN );
		if ( 'schedule' === $action ) {
			foreach ( Scheduler::tasks() as $id => $task ) {
				\WP_CLI::line( $id . ' ' . $task['every'] );
			}
			return;
		}
		if ( 'list' === $action ) {
			foreach ( Store::search( array( 'per_page' => 50 ) )['items'] as $job ) {
				\WP_CLI::line( $job['id'] . ' ' . $job['type'] . ' ' . $job['status'] . ' ' . $job['done'] . '/' . $job['total'] );
			}
			return;
		}
		$tasks = Scheduler::tasks();
		$ids   = array();
		if ( 'run' === $action ) {
			$ids = '' === $name ? Store::waiting( 100 ) : array( (int) $name );
		} elseif ( 'start' !== $action || ! isset( $tasks[ $name ] ) ) {
			\WP_CLI::error( __( 'Use list, schedule, run [<task>] or start <routine>.', 'facilitated-routines' ) );
		}
		if ( empty( $options['apply'] ) ) {
			\WP_CLI::line( ( $ids ? __( 'Tasks', 'facilitated-routines' ) . ': ' . implode( ', ', $ids ) : __( 'Routine', 'facilitated-routines' ) . ': ' . $name ) . '. ' . __( 'Nothing was run. Use --apply.', 'facilitated-routines' ) );
			return;
		}
		if ( 'start' === $action ) {
			$id = Runner::enqueue( $tasks[ $name ]['type'], $tasks[ $name ]['args'], get_current_user_id() );
			if ( is_wp_error( $id ) ) {
				\WP_CLI::error( $id->get_error_message() );
			}
			$ids = array( $id );
		}
		foreach ( $ids as $id ) {
			$job = Store::find( $id );
			if ( $job && 'plan' === $job['type'] && get_current_user_id() !== $job['user_id'] ) {
				\WP_CLI::warning( $id . ': ' . __( 'This plan belongs to another user.', 'facilitated-routines' ) );
				continue;
			}
			$job = self::finish( $id );
			\WP_CLI::line( $id . ' ' . $job['status'] . ' ' . $job['done'] );
		}
	}

	/**
	 * Shows the daily totals of 404, of AI agents and of people sent by AI sites.
	 *
	 * ## OPTIONS
	 *
	 * [<kind>]
	 * : Kind, to list its addresses: 404, bot_verified, bot_unlisted, bot_hidden, bot_nolist, human or ai_old.
	 *
	 * [<name>]
	 * : Agent or platform.
	 *
	 * [--days=<number>]
	 * : Days, counting today. 30 when it is not given.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function traffic( $args, $options ) {
		self::need( Capabilities::VIEW );
		if ( ! isset( $args[0] ) ) {
			foreach ( (array) Hits::totals() as $row ) {
				\WP_CLI::line( $row['kind'] . ' ' . $row['name'] . ' total ' . $row['total'] . ', 30 days ' . $row['month'] . ', last ' . $row['last'] );
			}
			return;
		}
		self::need( Capabilities::MANAGE ); // As the screens: the addresses say more than the totals.
		foreach ( Hits::paths( (string) $args[0], isset( $args[1] ) ? (string) $args[1] : '', isset( $options['days'] ) ? (int) $options['days'] : 30, 1, 100 )['items'] as $row ) {
			\WP_CLI::line( $row['hits'] . ' ' . $row['last'] . ' ' . ( '' === $row['path'] ? '(other)' : $row['path'] ) );
		}
	}

	/**
	 * Reads robots.txt, ads.txt and llms.txt and their versions, and restores a version.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, versions, show or restore.
	 *
	 * [<file>]
	 * : robots, ads or llms.
	 *
	 * [<version>]
	 * : Version (show, restore).
	 *
	 * [--apply]
	 * : Restores. Without this, only shows what would change.
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function files( $args, $options ) {
		self::need( Capabilities::MANAGE );
		if ( ! FilesScreen::allowed() ) {
			\WP_CLI::error( __( 'Unauthorized.', 'facilitated-routines' ) );
		}
		$action = isset( $args[0] ) ? $args[0] : '';
		$name   = isset( $args[1] ) ? (string) $args[1] : '';
		$id     = isset( $args[2] ) ? (string) $args[2] : '';
		if ( 'list' === $action ) {
			foreach ( RootFile::NAMES as $one ) {
				$about = TrafficRoutes::about( $one );
				\WP_CLI::line( $one . ' ' . ( $about['exists'] ? ( $about['saved_here'] ? __( 'saved here', 'facilitated-routines' ) : __( 'other origin', 'facilitated-routines' ) ) : __( 'none', 'facilitated-routines' ) ) . ' ' . implode( ' ', $about['checks'] ) );
			}
			return;
		}
		if ( ! in_array( $name, RootFile::NAMES, true ) || ! in_array( $action, array( 'versions', 'show', 'restore' ), true ) ) {
			\WP_CLI::error( __( 'Use list, versions <file>, show <file> [<version>] or restore <file> <version>.', 'facilitated-routines' ) );
		}
		$file = new RootFile( $name );
		if ( 'versions' === $action ) {
			foreach ( $file->versions() as $version ) {
				\WP_CLI::line( $version['id'] . ' ' . gmdate( 'Y-m-d H:i:s', (int) $version['time'] ) . ' ' . $version['size'] );
			}
			return;
		}
		if ( 'restore' === $action ) {
			$plan = Plan::create(
				'root_file',
				array(
					'file'    => $name,
					'do'      => 'restore',
					'version' => $id,
				),
				get_current_user_id()
			);
			self::run_plan( $plan, $options, null );
			return;
		}
		$bytes = '' === $id ? $file->bytes() : $file->version( $id );
		if ( ! is_string( $bytes ) ) {
			\WP_CLI::error( is_wp_error( $bytes ) ? $bytes->get_error_message() : __( 'The file cannot be read.', 'facilitated-routines' ) );
		}
		\WP_CLI::line( (string) $bytes );
	}

	/**
	 * Stops who does not have a capability.
	 *
	 * @param string $cap Capability.
	 * @return void
	 */
	private static function need( $cap ) {
		if ( ! Capabilities::allows( get_current_user_id(), $cap ) ) {
			/* translators: %s: capability. */
			\WP_CLI::error( sprintf( __( 'Unauthorized. Use --user with a user that has the capability %s.', 'facilitated-routines' ), $cap ) );
		}
	}

	/**
	 * Stops on an error.
	 *
	 * @param mixed  $value Value or error.
	 * @param string $key   Setting.
	 * @return array<string, mixed>
	 */
	private static function sure( $value, $key ) {
		if ( is_wp_error( $value ) ) {
			\WP_CLI::error( $value->get_error_message() );
		}
		return array( $key => $value );
	}

	/**
	 * A plan of settings: the person already said which ones.
	 *
	 * @param array<string, mixed> $values  Settings.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	private static function settings_plan( array $values, array $options ) {
		self::run_plan( Plan::create( 'settings', array( 'values' => $values ), get_current_user_id() ), $options, null );
	}

	/**
	 * Looks for the items, shows them and, with --apply, does them.
	 *
	 * @param int|\WP_Error        $id      Plan.
	 * @param array<string, mixed> $options Options.
	 * @param int|null             $count   Number of items expected.
	 * @return void
	 */
	private static function run_plan( $id, array $options, $count ) {
		if ( is_wp_error( $id ) ) {
			\WP_CLI::error( $id->get_error_message() );
			return;
		}
		$job   = self::finish( $id );
		$items = 'ready' === $job['status'] ? Plan::items( $job ) : array();
		if ( 'ready' !== $job['status'] || is_wp_error( $items ) ) {
			\WP_CLI::error( isset( $job['state']['error'] ) ? (string) $job['state']['error'] : __( 'The plan could not be made.', 'facilitated-routines' ) );
			return;
		}
		$selected = Plan::default_selection( $items );
		if ( ! empty( $job['state']['left_out'] ) ) {
			/* translators: %d: number of items. */
			\WP_CLI::warning( sprintf( __( 'Left out, because the history has no room to keep them: %d.', 'facilitated-routines' ), (int) $job['state']['left_out'] ) );
		}
		foreach ( $items as $index => $item ) {
			\WP_CLI::line( ( in_array( $index, $selected, true ) ? '[x] ' : '[ ] ' ) . $item['type'] . ' ' . ( $item['id'] ? $item['id'] . ' ' : '' ) . $item['key'] . ': ' . $item['before'] . ' -> ' . $item['after'] . ' (' . $item['certainty'] . ') ' . $item['reason'] );
		}
		if ( empty( $options['apply'] ) || ! $selected ) {
			Runner::cancel( $id );
			/* translators: %d: number of items. */
			\WP_CLI::line( sprintf( __( '%d selected. Nothing was changed.', 'facilitated-routines' ), count( $selected ) ) . ( $selected ? ' ' . __( 'Use --apply.', 'facilitated-routines' ) : '' ) );
			return;
		}
		$done = Plan::confirm( $id, get_current_user_id(), null === $count ? count( $selected ) : $count, (string) $job['state']['hash'] );
		if ( is_wp_error( $done ) ) {
			Runner::cancel( $id );
			\WP_CLI::error( $done->get_error_message() );
			return;
		}
		$job     = self::finish( $id );
		$summary = sprintf( /* translators: 1: status, 2: applied, 3: skipped, 4: errors, 5: batch. */ __( '%1$s: %2$d applied, %3$d skipped, %4$d errors. Batch %5$s.', 'facilitated-routines' ), $job['status'], (int) $job['state']['applied'], (int) $job['state']['skipped'], $job['errors'], $job['state']['batch'] );
		if ( 'done' !== $job['status'] || $job['errors'] ) {
			\WP_CLI::error( $summary );
		}
		\WP_CLI::success( $summary );
	}

	/**
	 * Shows or runs the migration of the data of the previous versions.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : status, run, back (the old options are the source again), forward, delete-old, keep or off.
	 *
	 * [<key>]
	 * : Adjustment, with keep and off.
	 *
	 * [--apply]
	 * : Does it. Without it, only shows.
	 *
	 * ## EXAMPLES
	 *
	 *     wp faciro migration run --apply --user=admin
	 *
	 * @param string[]             $args    Arguments.
	 * @param array<string, mixed> $options Options.
	 * @return void
	 */
	public static function migration( $args, $options ) {
		self::need( Capabilities::VIEW );
		$action = isset( $args[0] ) ? (string) $args[0] : 'status';
		if ( 'status' === $action ) {
			\WP_CLI::line( (string) wp_json_encode( Migrator::report(), JSON_PRETTY_PRINT ) );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			\WP_CLI::error( __( 'Unauthorized', 'facilitated-routines' ) );
		}
		if ( ! in_array( $action, array( 'run', 'back', 'forward', 'delete-old', 'keep', 'off' ), true ) ) {
			\WP_CLI::error( __( 'Unknown action.', 'facilitated-routines' ) );
		}
		if ( empty( $options['apply'] ) ) {
			\WP_CLI::line( __( 'Nothing was changed. Use --apply.', 'facilitated-routines' ) );
			return;
		}
		$done = true;
		if ( 'run' === $action ) {
			$status = Migrator::again( 20 );
			while ( 'pending' === $status ) {
				$status = Migrator::run( 20 );
			}
			$done = 'done' === $status ? true : new \WP_Error( 'faciro_migration', __( 'Migration', 'facilitated-routines' ) . ': ' . Labels::status( $status ) );
		} elseif ( Guard::is_on() ) {
			$done = new \WP_Error( 'faciro_read_only', __( 'Read-only mode until the migration ends.', 'facilitated-routines' ) );
		} elseif ( 'delete-old' === $action ) {
			$done = OldData::delete();
		} elseif ( 'keep' === $action || 'off' === $action ) {
			$done = Choices::answer( isset( $args[1] ) ? (string) $args[1] : '', $action );
		} else {
			State::put( array( 'source' => 'back' === $action ? 'options' : 'settings' ) );
			Repository::copy();
		}
		if ( is_wp_error( $done ) ) {
			\WP_CLI::error( $done->get_error_message() );
		}
		\WP_CLI::success( __( 'Done.', 'facilitated-routines' ) );
	}

	/**
	 * Runs a task to the end.
	 *
	 * @param int $id Task.
	 * @return array<string, mixed>
	 */
	private static function finish( $id ) {
		do {
			$job = Runner::run( $id );
			if ( is_wp_error( $job ) ) {
				\WP_CLI::error( $job->get_error_message() );
			}
		} while ( in_array( $job['status'], Store::OPEN, true ) );
		return $job;
	}

	/**
	 * Shows entries.
	 *
	 * @param array<int, array<string, mixed>> $rows Entries.
	 * @return void
	 */
	private static function lines( array $rows ) {
		foreach ( $rows as $row ) {
			\WP_CLI::line( $row['id'] . ' ' . $row['batch'] . ' ' . $row['operation'] . ' ' . $row['status'] . ' ' . $row['label'] . ' ' . $row['created_at'] );
		}
	}
}
