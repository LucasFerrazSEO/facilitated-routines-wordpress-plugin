<?php
/**
 * Quarantine.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Files out of use, and the button that brings each one back.
 */
class QuarantineScreen {

	const PAGE     = 'facilitated-routines-quarantine';
	const PER_PAGE = 20;

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$page  = Ui::page();
		$found = Ui::call(
			'GET',
			'/quarantine',
			array(
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);
		/* translators: %d: number of days. */
		echo '<p>' . esc_html( sprintf( _n( 'Files taken out of the site stay here for %d day and come back identical, with their image in the library.', 'Files taken out of the site stay here for %d days and come back identical, with their image in the library.', (int) Repository::get( 'quarantine_days' ), 'facilitated-routines' ), (int) Repository::get( 'quarantine_days' ) ) ) . ' ' . esc_html__( 'A file is only deleted after that time and 7 days after a notice in the panel.', 'facilitated-routines' ) . '</p>';
		if ( is_wp_error( $found ) ) {
			Ui::notice( 'error', $found->get_error_message() );
			return;
		}
		$run  = Capabilities::allows( get_current_user_id(), Capabilities::RUN );
		$rows = array();
		foreach ( $found['items'] as $item ) {
			$html = '';
			if ( $run && '' !== $item['path'] ) {
				ob_start();
				Ui::button(
					Actions::ACTION,
					array(
						'do'   => 'restore',
						'id'   => $item['id'],
						'back' => self::PAGE,
					),
					__( 'Restore', 'facilitated-routines' ),
					$item['path']
				);
				$html = (string) ob_get_clean();
			}
			$rows[] = array(
				/* translators: %d: number of the file. */
				'' === $item['path'] ? sprintf( __( 'File %d', 'facilitated-routines' ), $item['id'] ) : $item['path'],
				(string) size_format( (int) $item['size'] ),
				Ui::date( $item['created_at'] ),
				Ui::date( $item['expires_at'] ),
				array( 'html' => $html ),
			);
		}
		Ui::table( __( 'Files in quarantine', 'facilitated-routines' ), array( __( 'File', 'facilitated-routines' ), __( 'Size', 'facilitated-routines' ), __( 'Since', 'facilitated-routines' ), __( 'Until', 'facilitated-routines' ), __( 'Actions', 'facilitated-routines' ) ), $rows, 'faciro-quarantine' );
		Ui::pages( (int) $found['total'], $page, self::PER_PAGE, admin_url( 'admin.php?page=' . self::PAGE ) );
	}
}
