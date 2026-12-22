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
		foreach ( Conflicts::advice() as $advice ) {
			Ui::notice( 'warning', $advice['message'] );
		}
		if ( Welcome::wanted( get_current_user_id() ) ) {
			Welcome::render();
			return;
		}
		$links = Tables::is_ready() ? Report::summary() : null;
		if ( $links ) {
			$this->numbers( $links );
		}
		Waiting::render( $links );
		$this->routines();
	}

	/**
	 * Numbers.
	 *
	 * @param array<string, mixed> $links Summary of the index of links.
	 * @return void
	 */
	private function numbers( array $links ) {
		$broken = $links['built'] ? (int) $links['counts']['broken'] : 0;
		$held   = Quarantine::held( 1, 1 )['total'];
		$rows   = array(
			array( 'link', $broken ? 'bad' : ( $links['built'] ? 'ok' : 'plain' ), __( 'Broken links and images', 'facilitated-routines' ), $links['built'] ? number_format_i18n( $broken ) : '-', $links['built'] ? __( 'Failed on two different days', 'facilitated-routines' ) : __( 'Index not built yet', 'facilitated-routines' ), 'links' ),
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
			$days   = __( 'In 30 days', 'facilitated-routines' );
			$off    = __( 'The log is off', 'facilitated-routines' );
			$rows[] = array( 'pulse', 'info', __( 'Requests not found (404)', 'facilitated-routines' ), number_format_i18n( $sum['404'] ), (int) get_option( 'faciro_404_monitor_enabled', 0 ) ? $days : $off, '404-monitor' );
			$rows[] = array( 'bot', 'info', __( 'Pages opened by AI agents', 'facilitated-routines' ), number_format_i18n( $sum['ai'] ), (int) get_option( 'faciro_ia_track_enabled', 0 ) ? $days : $off, 'ia-track' );
		}
		$rows[] = array( 'box', 'undo', __( 'Files in quarantine', 'facilitated-routines' ), number_format_i18n( $held ), __( 'They come back identical', 'facilitated-routines' ), 'quarantine' );
		$open   = Store::search( array( 'status' => Store::OPEN ) )['total'];
		$rows[] = array( 'queue', 'plain', __( 'Open tasks in the queue', 'facilitated-routines' ), number_format_i18n( $open ), $open ? __( 'They go on by themselves', 'facilitated-routines' ) : __( 'Nothing is running', 'facilitated-routines' ), 'queue' );
		echo '<section aria-labelledby="faciro-now-title"><h2 id="faciro-now-title" class="screen-reader-text">' . esc_html__( 'Now', 'facilitated-routines' ) . '</h2><ul class="fr-cards" id="faciro-now">';
		foreach ( $rows as $row ) {
			echo '<li><a class="fr-card fr-stat" href="' . esc_url( admin_url( 'admin.php?page=' . Menu::ROOT . '-' . $row[5] ) ) . '">' . Ui::tile( $row[0], $row[1] ) . '<span class="fr-stat-name">' . esc_html( $row[2] ) . '</span> <strong>' . esc_html( $row[3] ) . '</strong> <span class="fr-stat-note">' . esc_html( $row[4] ) . '</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		echo '</ul></section>';
	}

	/**
	 * Links to the screens.
	 *
	 * @return void
	 */
	private function routines() {
		$pages = Menu::pages();
		$about = array(
			'content'     => array( 'doc', __( 'Posts without featured image, links or alternative text, with CSV.', 'facilitated-routines' ) ),
			'links'       => array( 'link', __( 'Broken links and images of the content, checked in a queue.', 'facilitated-routines' ) ),
			'checks'      => array( 'check', __( 'What keeps pages out of search engines and AI answers, with the proof.', 'facilitated-routines' ) ),
			'media-tools' => array( 'image', __( 'Unused images to the quarantine, file names, unknown files and location of pictures.', 'facilitated-routines' ) ),
			'404-monitor' => array( 'pulse', __( 'Addresses that visitors asked for and do not exist.', 'facilitated-routines' ) ),
			'ia-track'    => array( 'bot', __( 'AI agents that open pages, and people sent by AI sites.', 'facilitated-routines' ) ),
			'files'       => array( 'file', __( 'robots.txt, ads.txt and llms.txt, with versions.', 'facilitated-routines' ) ),
			'maintenance' => array( 'wrench', __( 'Pages compared before and after an update, database cleanup and weekly summary.', 'facilitated-routines' ) ),
			'history'     => array( 'clock', __( 'What was changed, by whom, and the undo.', 'facilitated-routines' ) ),
			'settings'    => array( 'cog', __( 'What starts turned off: adjustments of WordPress, images, links and logs.', 'facilitated-routines' ) ),
		);
		$cards = array();
		foreach ( $about as $slug => $card ) {
			$cards[ $slug ] = array( $card[0], $pages[ Menu::ROOT . '-' . $slug ][1], $card[1] );
		}
		echo '<section id="faciro-shortcuts" aria-labelledby="faciro-shortcuts-title"><h2 id="faciro-shortcuts-title">' . esc_html__( 'All the areas', 'facilitated-routines' ) . '</h2>';
		self::shortcuts( $cards );
		echo '</section>';
	}

	/**
	 * Cards that are links, only to what this user may open.
	 *
	 * @param array<string, array{0: string, 1: string, 2: string}> $cards Icon, title and text of each page.
	 * @return void
	 */
	public static function shortcuts( array $cards ) {
		echo '<ul class="fr-cards fr-shortcuts">';
		foreach ( $cards as $slug => $card ) {
			$slug = Menu::ROOT . '-' . $slug;
			if ( Menu::may_open( $slug ) ) {
				echo '<li><a class="fr-card" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . Ui::tile( $card[0] ) . '<span class="fr-card-text"><strong>' . esc_html( $card[1] ) . '</strong> <span>' . esc_html( $card[2] ) . '</span></span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
			}
		}
		echo '</ul>';
	}
}
