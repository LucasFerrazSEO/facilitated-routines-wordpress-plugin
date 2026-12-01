<?php
/**
 * Tests of the Site Health screen.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Health;

use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Migration\Guard;
use FacilitatedRoutines\Migration\State;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Settings\Repository;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Four direct tests and one section of information. None of them makes requests.
 */
class SiteHealth {

	/**
	 * Filter of the tests.
	 *
	 * @param mixed $tests Tests.
	 * @return array<string, mixed>
	 */
	public static function tests( $tests ) {
		$tests = is_array( $tests ) ? $tests : array();
		$own   = array(
			'storage'    => __( 'Facilitated Routines: data', 'facilitated-routines' ),
			'conflicts'  => __( 'Facilitated Routines: other plugins', 'facilitated-routines' ),
			'queue'      => __( 'Facilitated Routines: queue', 'facilitated-routines' ),
			'quarantine' => __( 'Facilitated Routines: quarantine', 'facilitated-routines' ),
		);
		foreach ( $own as $name => $label ) {
			$tests['direct'][ 'faciro_' . $name ] = array(
				'label' => $label,
				'test'  => array( __CLASS__, $name ),
			);
		}
		return $tests;
	}

	/**
	 * Tables and their version.
	 *
	 * @return array<string, mixed>
	 */
	public static function storage() {
		$missing = Tables::missing();
		if ( $missing ) {
			/* translators: %s: names of tables. */
			return self::result( 'storage', 'critical', __( 'Tables of Facilitated Routines are missing', 'facilitated-routines' ), sprintf( __( 'Missing: %s. Until they exist, the history does not work and the removals of links and images refuse to run. Deactivate and activate the plugin to create them.', 'facilitated-routines' ), implode( ', ', $missing ) ) );
		}
		if ( Guard::is_on() ) {
			return self::result( 'storage', 'critical', __( 'The migration of Facilitated Routines did not end', 'facilitated-routines' ), __( 'The plugin is in read-only mode. The report is on its screens and in "wp faciro migration status".', 'facilitated-routines' ) );
		}
		return self::result( 'storage', 'good', __( 'The data of Facilitated Routines is in order', 'facilitated-routines' ), __( 'The tables of the history, the quarantine and the queue exist.', 'facilitated-routines' ) );
	}

	/**
	 * Conflicts.
	 *
	 * @return array<string, mixed>
	 */
	public static function conflicts() {
		$advice = wp_list_pluck( Conflicts::advice(), 'message' );
		if ( $advice ) {
			return self::result( 'conflicts', 'recommended', __( 'Facilitated Routines shares features with other plugins', 'facilitated-routines' ), implode( "\n", $advice ) );
		}
		return self::result( 'conflicts', 'good', __( 'No conflict with Facilitated Routines was found', 'facilitated-routines' ), __( 'No active plugin repeats a feature that is on.', 'facilitated-routines' ) );
	}

	/**
	 * Queue.
	 *
	 * @return array<string, mixed>
	 */
	public static function queue() {
		if ( Tables::missing() ) {
			return self::storage();
		}
		$late = 0;
		foreach ( Store::search(
			array(
				'status'   => Store::OPEN,
				'per_page' => 100,
			)
		)['items'] as $job ) {
			$late += strtotime( $job['updated_at'] . ' UTC' ) < time() - HOUR_IN_SECONDS ? 1 : 0;
		}
		if ( $late ) {
			/* translators: %d: number of tasks. */
			return self::result( 'queue', 'recommended', __( 'Tasks of Facilitated Routines are stopped', 'facilitated-routines' ), sprintf( _n( '%d task has been waiting for more than one hour. Check whether WP-Cron runs on this site, or run "wp faciro jobs run".', '%d tasks have been waiting for more than one hour. Check whether WP-Cron runs on this site, or run "wp faciro jobs run".', $late, 'facilitated-routines' ), $late ) );
		}
		return self::result( 'queue', 'good', __( 'The queue of Facilitated Routines is up to date', 'facilitated-routines' ), __( 'No task is stopped.', 'facilitated-routines' ) );
	}

	/**
	 * Quarantine.
	 *
	 * @return array<string, mixed>
	 */
	public static function quarantine() {
		if ( Tables::missing() ) {
			return self::storage();
		}
		if ( ! Quarantine::is_protected() ) {
			return self::result( 'quarantine', 'recommended', __( 'The quarantine of Facilitated Routines lost its protection', 'facilitated-routines' ), __( 'The folder, or one of the files that stop the server from showing it, is missing or was altered. The names there are still unpredictable.', 'facilitated-routines' ) );
		}
		$soon = Quarantine::expiring();
		if ( $soon ) {
			/* translators: %d: number of files. */
			return self::result( 'quarantine', 'recommended', __( 'Files leave the quarantine soon', 'facilitated-routines' ), sprintf( _n( '%d file will be deleted in the next 7 days if nobody restores it.', '%d files will be deleted in the next 7 days if nobody restores them.', $soon, 'facilitated-routines' ), $soon ) );
		}
		return self::result( 'quarantine', 'good', __( 'The quarantine of Facilitated Routines is in order', 'facilitated-routines' ), __( 'No file is about to be deleted.', 'facilitated-routines' ) );
	}

	/**
	 * Section of the information screen. No personal data.
	 *
	 * @param mixed $info Sections.
	 * @return array<string, mixed>
	 */
	public static function info( $info ) {
		$info    = is_array( $info ) ? $info : array();
		$missing = Tables::missing();
		$on      = array();
		foreach ( Repository::all() as $key => $value ) {
			if ( 1 === $value ) {
				$on[] = $key;
			}
		}
		$found                        = Conflicts::found();
		$names                        = array_merge( $found['seo'], $found['cache'], $found['cdn'], $found['hosts'], wp_list_pluck( $found['overlap'], 'name' ) );
		$info['facilitated-routines'] = array(
			'label'  => 'Facilitated Routines',
			'fields' => array(
				'version'    => array(
					'label' => __( 'Version', 'facilitated-routines' ),
					'value' => FACIRO_VERSION,
				),
				'tables'     => array(
					'label' => __( 'Missing tables', 'facilitated-routines' ),
					'value' => $missing ? implode( ', ', $missing ) : __( 'None', 'facilitated-routines' ),
				),
				'migration'  => array(
					'label' => __( 'Migration', 'facilitated-routines' ),
					'value' => State::get()['status'],
				),
				'on'         => array(
					'label' => __( 'Options that are on', 'facilitated-routines' ),
					'value' => $on ? implode( ', ', $on ) : __( 'None', 'facilitated-routines' ),
				),
				'found'      => array(
					'label' => __( 'Other plugins and services found', 'facilitated-routines' ),
					'value' => $names ? implode( ', ', array_unique( $names ) ) : __( 'None', 'facilitated-routines' ),
				),
				'history'    => array(
					'label' => __( 'Entries in the history', 'facilitated-routines' ),
					'value' => $missing ? 0 : Journal::entries( array( 'per_page' => 1 ) )['total'],
				),
				'in_waiting' => array(
					'label' => __( 'Files in quarantine', 'facilitated-routines' ),
					'value' => $missing ? 0 : Quarantine::held( 1, 1 )['total'],
				),
			),
		);
		return $info;
	}

	/**
	 * Answer of a test.
	 *
	 * @param string $name   Test.
	 * @param string $status good, recommended or critical.
	 * @param string $label  Title.
	 * @param string $text   Text.
	 * @return array<string, mixed>
	 */
	private static function result( $name, $status, $label, $text ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => 'Facilitated Routines',
				'color' => 'blue',
			),
			'description' => wpautop( esc_html( $text ) ),
			'actions'     => '',
			'test'        => 'faciro_' . $name,
		);
	}
}
