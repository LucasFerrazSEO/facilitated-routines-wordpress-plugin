<?php
/**
 * Screen of the media routines.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Admin\PlanForm;
use FacilitatedRoutines\Admin\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Four routines with the same steps.
 */
class Screen {

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		foreach ( Support::reasons() as $reason ) {
			Ui::notice( 'warning', __( 'Only listed.', 'facilitated-routines' ) . ' ' . $reason );
		}
		PlanForm::render( 'media_clean', '', __( 'Lists images with no reference found in content, fields, options, tables of other plugins and theme files. The ones you choose go to the quarantine and come back identical. The plugin never deletes an attachment.', 'facilitated-routines' ) );
		PlanForm::render( 'media_rename', '', __( 'Shows the old and the new name of each file before changing anything. The content of the posts follows, the old addresses redirect, and everything can be undone.', 'facilitated-routines' ) );
		PlanForm::render( 'orphan_files', '', __( 'Lists WebP files and sizes that the library does not know. None starts selected.', 'facilitated-routines' ) );
		PlanForm::render( 'image_location', '', __( 'Erases the place recorded in the pictures, and only it, keeping a copy that can be restored.', 'facilitated-routines' ) );
	}
}
