<?php
/**
 * Overview.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Health\Conflicts;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Modules\Traffic\Hits;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Security\Quarantine;
use FacilitatedRoutines\Storage\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How the site is, with numbers the plugin already has. Opening it makes no check and no request.
 */
class Overview {

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		echo '<p>' . esc_html__( 'Every routine shows what it would do, waits for your confirmation and keeps the previous value to be undone.', 'facilitated-routines' ) . '</p>';
		foreach ( Conflicts::advice() as $advice ) {
			Ui::notice( 'warning', $advice['message'] );
		}
		if ( Tables::is_ready() ) {
			$this->numbers();
		}
		$this->routines();
	}

	/**
	 * Numbers.
	 *
	 * @return void
	 */
	private function numbers() {
		$links  = Report::summary();
		$review = Journal::entries(
			array(
				'status'   => 'review',
				'per_page' => 1,
			)
		)['total'];
		$rows   = array(
			array( __( 'Broken links and images, confirmed on two days', 'facilitated-routines' ), $links['built'] ? number_format_i18n( $links['counts']['broken'] ) : __( 'Index not built yet', 'facilitated-routines' ), 'links' ),
			array( __( 'Open tasks in the queue', 'facilitated-routines' ), number_format_i18n( Store::search( array( 'status' => Store::OPEN ) )['total'] ), 'queue' ),
			array( __( 'Files in quarantine', 'facilitated-routines' ), number_format_i18n( Quarantine::held( 1, 1 )['total'] ), 'quarantine' ),
			array( __( 'Changes that need review', 'facilitated-routines' ), number_format_i18n( $review ), 'history&state=review' ),
		);
		if ( Capabilities::allows( get_current_user_id(), Capabilities::MANAGE ) ) {
			$sum = array(
				'404' => 0,
				'ai'  => 0,
			);
			foreach ( (array) Hits::totals() as $row ) {
				if ( Hits::NOT_FOUND === $row['kind'] ) {
					$sum['404'] += $row['month'];
				} elseif ( 0 === strpos( $row['kind'], Hits::BOT ) ) {
					$sum['ai'] += $row['month'];
				}
			}
			$rows[] = array( __( 'Requests not found (404) in 30 days', 'facilitated-routines' ), (int) get_option( 'faciro_404_monitor_enabled', 0 ) || $sum['404'] ? number_format_i18n( $sum['404'] ) : __( 'Off', 'facilitated-routines' ), '404-monitor' );
			$rows[] = array( __( 'Pages opened by AI agents in 30 days', 'facilitated-routines' ), (int) get_option( 'faciro_ia_track_enabled', 0 ) || $sum['ai'] ? number_format_i18n( $sum['ai'] ) : __( 'Off', 'facilitated-routines' ), 'ia-track' );
		}
		$cells = array();
		foreach ( $rows as $row ) {
			$cells[] = array(
				array( 'html' => '<a href="' . esc_url( admin_url( 'admin.php?page=' . Menu::ROOT . '-' . $row[2] ) ) . '">' . esc_html( $row[0] ) . '</a>' ),
				$row[1],
			);
		}
		echo '<h2>' . esc_html__( 'Now', 'facilitated-routines' ) . '</h2>';
		Ui::table( __( 'Now', 'facilitated-routines' ), array( __( 'What', 'facilitated-routines' ), __( 'Number', 'facilitated-routines' ) ), $cells, 'faciro-now' );
	}

	/**
	 * What each screen does.
	 *
	 * @return void
	 */
	private function routines() {
		$about = array(
			'content'     => __( 'Posts without featured image, links or alternative text, with CSV.', 'facilitated-routines' ),
			'links'       => __( 'Broken links and images of the content, checked in a queue.', 'facilitated-routines' ),
			'media-tools' => __( 'Unused images to the quarantine, file names, unknown files and location of pictures.', 'facilitated-routines' ),
			'404-monitor' => __( 'Addresses that visitors asked for and do not exist.', 'facilitated-routines' ),
			'ia-track'    => __( 'AI agents that open pages, and people sent by AI sites.', 'facilitated-routines' ),
			'files'       => __( 'robots.txt, ads.txt and llms.txt, with versions.', 'facilitated-routines' ),
			'maintenance' => __( 'Pages compared before and after an update, database cleanup and weekly summary.', 'facilitated-routines' ),
			'history'     => __( 'What was changed, by whom, and the undo.', 'facilitated-routines' ),
			'settings'    => __( 'What starts turned off: adjustments of WordPress, images, links and logs.', 'facilitated-routines' ),
		);
		$pages = Menu::pages();
		echo '<h2>' . esc_html__( 'Screens', 'facilitated-routines' ) . '</h2><dl class="fr-data">';
		foreach ( $about as $slug => $text ) {
			$slug = Menu::ROOT . '-' . $slug;
			if ( Menu::may_open( $slug ) ) {
				echo '<dt><a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $pages[ $slug ][1] ) . '</a></dt><dd>' . esc_html( $text ) . '</dd>';
			}
		}
		echo '</dl>';
	}
}
