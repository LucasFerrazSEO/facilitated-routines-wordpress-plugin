<?php
/**
 * Personal data of the history.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

use FacilitatedRoutines\Modules\Files\RootFile;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exporter, eraser and text for the privacy policy. The only personal data here is which user did what.
 */
class Privacy {

	const PER_PAGE = 100;
	const SITES    = 50; // Of a network, in each call.

	/**
	 * Filter of the exporters.
	 *
	 * @param mixed $known Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $known ) {
		$known                         = is_array( $known ) ? $known : array();
		$known['facilitated-routines'] = array(
			'exporter_friendly_name' => __( 'Facilitated Routines: history', 'facilitated-routines' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $known;
	}

	/**
	 * Filter of the erasers.
	 *
	 * @param mixed $known Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $known ) {
		$known                         = is_array( $known ) ? $known : array();
		$known['facilitated-routines'] = array(
			'eraser_friendly_name' => __( 'Facilitated Routines: history', 'facilitated-routines' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $known;
	}

	/**
	 * Entries of a person.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$user = get_user_by( 'email', $email );
		$rows = array();
		if ( $user ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, operation, label, object_type, object_id, status, user_id, created_at, undone_at, undone_by FROM %i WHERE user_id = %d OR undone_by = %d ORDER BY id LIMIT %d OFFSET %d', Tables::name( 'journal' ), $user->ID, $user->ID, self::PER_PAGE, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE ), ARRAY_A );
		}
		$data = array();
		foreach ( $rows as $row ) {
			$lines = array(
				__( 'Action', 'facilitated-routines' ) => $row['operation'],
				__( 'Item', 'facilitated-routines' )   => trim( $row['label'] . ' ' . ( (int) $row['object_id'] ? '(' . $row['object_type'] . ' ' . $row['object_id'] . ')' : '' ) ),
				__( 'Status', 'facilitated-routines' ) => $row['status'],
			);
			if ( (int) $row['user_id'] === $user->ID ) {
				$lines[ __( 'Done at (UTC)', 'facilitated-routines' ) ] = $row['created_at'];
			}
			if ( (int) $row['undone_by'] === $user->ID ) {
				$lines[ __( 'Undone at (UTC)', 'facilitated-routines' ) ] = (string) $row['undone_at'];
			}
			$item = array();
			foreach ( $lines as $name => $value ) {
				$item[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
			$data[] = array(
				'group_id'    => 'facilitated-routines',
				'group_label' => __( 'History of Facilitated Routines', 'facilitated-routines' ),
				'item_id'     => 'faciro-journal-' . $row['id'],
				'data'        => $item,
			);
		}
		$done = count( $rows ) < self::PER_PAGE;
		if ( $user && $done ) {
			$data = array_merge( $data, self::others( $user->ID ) );
		}
		return array(
			'data' => $data,
			'done' => $done,
		);
	}

	/**
	 * Tasks and files in quarantine of a person.
	 *
	 * @param int $user_id User.
	 * @return array<int, array<string, mixed>>
	 */
	private static function others( $user_id ) {
		global $wpdb;
		$data = array();
		foreach ( array(
			'jobs'       => 'type',
			'quarantine' => 'path',
		) as $table => $column ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, %i AS name, created_at FROM %i WHERE user_id = %d ORDER BY id LIMIT 1000', $column, Tables::name( $table ), $user_id ), ARRAY_A );
			foreach ( $rows as $row ) {
				$data[] = array(
					'group_id'    => 'facilitated-routines-' . $table,
					'group_label' => 'jobs' === $table ? __( 'Tasks of Facilitated Routines', 'facilitated-routines' ) : __( 'Quarantine of Facilitated Routines', 'facilitated-routines' ),
					'item_id'     => 'faciro-' . $table . '-' . $row['id'],
					'data'        => array(
						array(
							'name'  => __( 'Item', 'facilitated-routines' ),
							'value' => $row['name'],
						),
						array(
							'name'  => __( 'Done at (UTC)', 'facilitated-routines' ),
							'value' => $row['created_at'],
						),
					),
				);
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, code, ignored_at FROM %i WHERE ignored_by = %d ORDER BY id LIMIT 1000', Tables::name( 'findings' ), $user_id ), ARRAY_A ) as $row ) {
			$data[] = array(
				'group_id'    => 'facilitated-routines-findings',
				'group_label' => __( 'Findings ignored in Facilitated Routines', 'facilitated-routines' ),
				'item_id'     => 'faciro-finding-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Item', 'facilitated-routines' ),
						'value' => $row['code'],
					),
					array(
						'name'  => __( 'Done at (UTC)', 'facilitated-routines' ),
						'value' => (string) $row['ignored_at'],
					),
				),
			);
		}
		foreach ( RootFile::NAMES as $name ) {
			$file = new RootFile( $name );
			foreach ( $file->versions_of( $user_id ) as $version ) {
				$data[] = array(
					'group_id'    => 'facilitated-routines-files',
					'group_label' => __( 'File versions of Facilitated Routines', 'facilitated-routines' ),
					'item_id'     => 'faciro-file-' . $name . '-' . $version['id'],
					'data'        => array(
						array(
							'name'  => __( 'Item', 'facilitated-routines' ),
							'value' => $file->label(),
						),
						array(
							'name'  => __( 'Done at (UTC)', 'facilitated-routines' ),
							'value' => gmdate( 'Y-m-d H:i:s', (int) $version['time'] ),
						),
					),
				);
			}
		}
		return $data;
	}

	/**
	 * Does something in every site of the network, some of them in each call.
	 *
	 * @param int      $page   Page.
	 * @param callable $action What to do in each site.
	 * @return bool Whether it ended.
	 */
	public static function in_each_site( $page, $action ) {
		if ( ! is_multisite() ) {
			call_user_func( $action );
			return true;
		}
		$ids = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => self::SITES,
				'offset'  => ( max( 1, (int) $page ) - 1 ) * self::SITES,
				'orderby' => 'id',
			)
		);
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			try {
				call_user_func( $action );
			} finally {
				restore_current_blog();
			}
		}
		return count( $ids ) < self::SITES;
	}

	/**
	 * Takes a person out of the history, in every site. The entries stay, so the changes can still be undone.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ) {
		$user  = get_user_by( 'email', $email );
		$count = 0;
		$done  = ! $user || self::in_each_site(
			$page,
			static function () use ( $user, &$count ) {
				$count += self::forget( $user->ID );
			}
		);
		return array(
			'items_removed'  => $count > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $done,
		);
	}

	/**
	 * Takes a person out of the history of the current site.
	 *
	 * @param int $user_id User.
	 * @return int Rows changed.
	 */
	private static function forget( $user_id ) {
		global $wpdb;
		$count = 0;
		if ( Tables::is_ready() ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of the plugin.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'cancelled' WHERE user_id = %d AND status IN ( 'pending', 'running', 'ready' )", Tables::name( 'jobs' ), $user_id ) );
			foreach ( array(
				array( 'journal', 'user_id' ),
				array( 'journal', 'undone_by' ),
				array( 'jobs', 'user_id' ),
				array( 'quarantine', 'user_id' ),
				array( 'findings', 'ignored_by' ),
			) as $place ) {
				$count += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = 0 WHERE %i = %d', Tables::name( $place[0] ), $place[1], $place[1], $user_id ) );
			}
			// phpcs:enable
		}
		foreach ( RootFile::NAMES as $name ) {
			$count += ( new RootFile( $name ) )->forget( $user_id );
		}
		return $count;
	}

	/**
	 * Text suggested for the privacy policy.
	 *
	 * @return void
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Facilitated Routines',
			wp_kses_post(
				'<p>' . __( 'This site uses the Facilitated Routines plugin. It keeps, for a limited time, a history of the changes made by users of the panel: which user, when, which item and the value before the change, so the change can be undone.', 'facilitated-routines' ) . '</p>' .
				'<p>' . __( 'If the 404 log is on, it keeps the path of the addresses that do not exist and how many times each one was requested per day. If the AI report is on, it keeps the page, the name of the robot or of the site of origin and the daily total. Neither keeps the IP address, the browser, the referring page or the query string. The logs of versions up to 2.6.48, which had these data, stay for up to 90 days after each visit and leave 30 days after the notice in the panel.', 'facilitated-routines' ) . '</p>'
			)
		);
	}
}
