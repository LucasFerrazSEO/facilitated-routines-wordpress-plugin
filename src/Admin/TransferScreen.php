<?php
/**
 * Import and export of the settings.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A file with the settings, and the plan that applies one.
 */
class TransferScreen {

	const PAGE = 'facilitated-routines-transfer';

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		echo '<section class="fr-section" aria-labelledby="faciro-export-title"><h2 id="faciro-export-title">' . esc_html__( 'Export', 'facilitated-routines' ) . '</h2>';
		echo '<p>' . esc_html__( 'A JSON file with the options of this screen and the schedule of the routines. It has no history, no logs and no data of people.', 'facilitated-routines' ) . '</p>';
		Ui::button( Actions::EXPORT, array(), __( 'Download the settings', 'facilitated-routines' ) );
		echo '</section>';
		PlanForm::render( 'settings', __( 'Import', 'facilitated-routines' ), __( 'Choose a file exported by this plugin. A file with something unknown is refused whole. Before anything changes, you see what would change.', 'facilitated-routines' ) );
		echo '<form method="post" class="fr-form" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( PlanForm::ACTION ) . '"><input type="hidden" name="operation" value="settings"><input type="hidden" name="do" value="make">';
		Ui::nonce( PlanForm::ACTION );
		echo '<p><label for="faciro-import">' . esc_html__( 'Settings file (.json)', 'facilitated-routines' ) . '</label> <input type="file" id="faciro-import" name="file" accept=".json,application/json" required></p><p><button type="submit" class="button">' . esc_html__( 'Simulate', 'facilitated-routines' ) . '</button> <span class="description">' . esc_html__( 'Only lists. Nothing changes before you confirm.', 'facilitated-routines' ) . '</span></p></form>';
	}
}
