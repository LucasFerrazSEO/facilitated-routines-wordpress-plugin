<?php
/**
 * Panel of the network.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Network;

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
		add_menu_page( __( 'Facilitated Routines', 'facilitated-routines' ), __( 'Facilitated Routines', 'facilitated-routines' ), self::CAP, self::SLUG, array( $this, 'render' ), 'dashicons-cloud-saved', 30 );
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
		echo '<div class="wrap fr-wrap"><h1>' . esc_html__( 'Facilitated Routines', 'facilitated-routines' ) . '</h1>';
		echo '<p>' . esc_html( $report['network'] ? __( 'Active in the whole network.', 'facilitated-routines' ) : __( 'Active site by site.', 'facilitated-routines' ) ) . ' ';
		/* translators: %d: number of sites. */
		echo esc_html( sprintf( _n( '%d site.', '%d sites.', $report['total'], 'facilitated-routines' ), $report['total'] ) ) . ' ' . esc_html__( 'Nothing is changed here: each site has its own panel.', 'facilitated-routines' ) . '</p>';
		$heads = array( __( 'Site', 'facilitated-routines' ), __( 'Active', 'facilitated-routines' ), __( 'Version of the data', 'facilitated-routines' ), __( 'Open tasks', 'facilitated-routines' ), __( 'Failed tasks', 'facilitated-routines' ), __( 'History', 'facilitated-routines' ), __( 'For review', 'facilitated-routines' ), __( 'In quarantine', 'facilitated-routines' ) );
		$rows  = array();
		foreach ( $report['sites'] as $site ) {
			$off   = $site['off'] ? ' (' . esc_html__( 'archived, spam or deleted', 'facilitated-routines' ) . ')' : '';
			$cells = array(
				array( 'html' => ( '' !== $site['panel'] && $site['active'] ? '<a href="' . esc_url( $site['panel'] ) . '">' . esc_html( $site['address'] ) . '</a>' : esc_html( $site['address'] ) ) . $off ),
				$site['active'] ? __( 'Yes', 'facilitated-routines' ) : __( 'No', 'facilitated-routines' ),
				'' === $site['version'] ? __( 'No data', 'facilitated-routines' ) : $site['version'] . ( $site['tables'] ? '' : ', ' . __( 'without the tables of the history', 'facilitated-routines' ) ),
			);
			foreach ( array( 'open', 'failed', 'history', 'review', 'quarantine' ) as $name ) {
				$cells[] = null === $site[ $name ] ? '-' : number_format_i18n( $site[ $name ] ) . ( $site[ $name ] >= Report::LIMIT ? '+' : '' );
			}
			$rows[] = $cells;
		}
		Ui::table( __( 'Sites of the network', 'facilitated-routines' ), $heads, $rows, 'faciro-network' );
		Ui::pages( $report['total'], $report['page'], Report::PER_PAGE, network_admin_url( 'admin.php?page=' . self::SLUG ) );
		echo '</div>';
	}
}
