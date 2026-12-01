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
		echo '<div class="fr-routines">';
		Ui::card( 'faciro-export', __( 'Export', 'facilitated-routines' ), __( 'A JSON file with the options of the plugin and the schedule of the routines. It has no history, no logs and no data of people.', 'facilitated-routines' ), 'down' );
		Ui::button( Actions::EXPORT, array(), __( 'Download the settings', 'facilitated-routines' ), '', '', 'button-primary' );
		Ui::card_end();
		echo '<div class="fr-import' . ( PlanForm::wanted( 'settings' ) ? ' fr-open' : '' ) . '">';
		PlanForm::render( 'settings', __( 'Import', 'facilitated-routines' ), __( 'Choose a file exported by this plugin. A file with something unknown is refused whole. Before anything changes, you see what would change.', 'facilitated-routines' ) );
		echo '<form method="post" class="fr-form" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( PlanForm::ACTION ) . '"><input type="hidden" name="operation" value="settings"><input type="hidden" name="do" value="make">';
		Ui::nonce( PlanForm::ACTION );
		echo '<p class="fr-drop"><label class="fr-label" for="faciro-import">' . esc_html__( 'Settings file (.json)', 'facilitated-routines' ) . '</label> <input type="file" id="faciro-import" name="file" accept=".json,application/json" required></p><div class="fr-routine-foot"><p class="description">' . esc_html__( 'Only lists. Nothing changes before you confirm.', 'facilitated-routines' ) . '</p><button type="submit" class="button button-primary">' . Ui::icon( 'eye' ) . '<span>' . esc_html__( 'Simulate', 'facilitated-routines' ) . '</span></button></div></form></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
	}
}
