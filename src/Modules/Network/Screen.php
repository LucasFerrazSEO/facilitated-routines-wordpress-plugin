<?php
/**
 * Panel of the network.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Network;

use FacilitatedRoutines\Admin\Menu;
use FacilitatedRoutines\Admin\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only for who manages the network, and only reading.
 */
class Screen {

	const SLUG = 'facilitated-routines-network';
	const CAP  = 'manage_network_options';

	/**
	 * Starts.
	 *
	 * @return void
	 */
	public function register() {
		if ( is_multisite() ) {
			add_action( 'network_admin_menu', array( $this, 'menu' ) );
		}
	}

	/**
	 * Menu of the network.
	 *
	 * @return void
	 */
	public function menu() {
		add_menu_page( __( 'Facilitated Routines', 'facilitated-routines' ), __( 'Facilitated Routines', 'facilitated-routines' ), self::CAP, self::SLUG, array( $this, 'render' ), Ui::menu_icon(), 30 );
		Menu::mark_menu( self::SLUG );
	}

	/**
	 * Prints the panel.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) || ! is_super_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the page of the list.
		$report = Report::page( isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		echo '<div class="wrap fr-wrap">';
		/* translators: 1: beginning of the highlight, 2: end of the highlight. */
		$title = Ui::highlight( __( 'All the sites %1$sin one screen%2$s', 'facilitated-routines' ) );
		/* translators: %d: number of sites. */
		$about = ( $report['network'] ? __( 'Active in the whole network.', 'facilitated-routines' ) : __( 'Active site by site.', 'facilitated-routines' ) ) . ' ' . sprintf( _n( '%d site.', '%d sites.', $report['total'], 'facilitated-routines' ), $report['total'] ) . ' ' . __( 'Nothing is changed here: each site has its own panel.', 'facilitated-routines' );
		Ui::header( $title, $about );
		echo '<hr class="wp-header-end">';
		self::sums( $report );
		Ui::card( 'faciro-network-sites', __( 'Sites of the network', 'facilitated-routines' ) );
		$heads = array( __( 'Site', 'facilitated-routines' ), __( 'Active', 'facilitated-routines' ), __( 'Version of the data', 'facilitated-routines' ), __( 'Open tasks', 'facilitated-routines' ), __( 'Failed tasks', 'facilitated-routines' ), __( 'History', 'facilitated-routines' ), __( 'For review', 'facilitated-routines' ), __( 'In quarantine', 'facilitated-routines' ) );
		$rows  = array();
		foreach ( $report['sites'] as $site ) {
			$off   = $site['off'] ? ' (' . esc_html__( 'archived, spam or deleted', 'facilitated-routines' ) . ')' : '';
			$cells = array(
				array( 'html' => ( '' !== $site['panel'] && $site['active'] ? '<a href="' . esc_url( $site['panel'] ) . '">' . esc_html( $site['address'] ) . '</a>' : esc_html( $site['address'] ) ) . $off ),
				array( 'html' => $site['active'] ? Ui::tag( __( 'Yes', 'facilitated-routines' ), 'ok', 'check' ) : Ui::tag( __( 'No', 'facilitated-routines' ) ) ),
				'' === $site['version'] ? __( 'No data', 'facilitated-routines' ) : $site['version'] . ( $site['tables'] ? '' : ', ' . __( 'without the tables of the history', 'facilitated-routines' ) ),
			);
			foreach ( array( 'open', 'failed', 'history', 'review', 'quarantine' ) as $name ) {
				$cells[] = null === $site[ $name ] ? '-' : number_format_i18n( $site[ $name ] ) . ( $site[ $name ] >= Report::LIMIT ? '+' : '' );
			}
			$rows[] = $cells;
		}
		Ui::table( __( 'Sites of the network', 'facilitated-routines' ), $heads, $rows, 'faciro-network' );
		Ui::pages( $report['total'], $report['page'], Report::PER_PAGE, network_admin_url( 'admin.php?page=' . self::SLUG ) );
		Ui::card_end();
		echo '</div>';
	}

	/**
	 * Sums of the sites listed. A site that could not be read is not a zero: the sum becomes "at least", or unknown.
	 *
	 * @param array<string, mixed> $report Report.
	 * @return void
	 */
	private static function sums( array $report ) {
		$cards = array(
			'open'       => array( 'queue', 'info', __( 'Open tasks', 'facilitated-routines' ) ),
			'failed'     => array( 'alert', 'bad', __( 'Failed tasks', 'facilitated-routines' ) ),
			'review'     => array( 'alert', 'bad', __( 'For review', 'facilitated-routines' ) ),
			'quarantine' => array( 'box', 'undo', __( 'In quarantine', 'facilitated-routines' ) ),
		);
		echo '<h2 class="screen-reader-text">' . esc_html__( 'Sums', 'facilitated-routines' ) . '</h2><ul class="fr-cards fr-cards-4">';
		foreach ( $cards as $name => $card ) {
			$sum    = 0;
			$more   = false;
			$unread = false;
			foreach ( $report['sites'] as $site ) {
				if ( null === $site[ $name ] ) {
					$unread = $unread || ! $site['read'] || $site['active'] || '' !== $site['version'];
					continue;
				}
				$sum += $site[ $name ];
				$more = $more || $site[ $name ] >= Report::LIMIT;
			}
			$text = $unread && ! $sum ? '-' : number_format_i18n( $sum ) . ( $more || $unread ? '+' : '' );
			echo '<li class="fr-card fr-stat">' . Ui::tile( $card[0], $sum ? $card[1] : 'plain' ) . '<span class="fr-stat-name">' . esc_html( $card[2] ) . '</span> <strong>' . esc_html( $text ) . '</strong> <span class="fr-stat-note">' . esc_html__( 'In the sites of this page', 'facilitated-routines' ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		echo '</ul>';
	}
}
