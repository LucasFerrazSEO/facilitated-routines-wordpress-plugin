<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'faciro_remove_image_metadata' ) ) {
function faciro_remove_image_metadata( $file_path ) {
    if ( class_exists( 'FacilitatedRoutines\Migration\Guard' ) && FacilitatedRoutines\Migration\Guard::is_on() ) { return false; }
    return class_exists( 'FacilitatedRoutines\Modules\Media\LocationData' ) && FacilitatedRoutines\Modules\Media\LocationData::strip( $file_path );
}
}

/**
 * Gives the featured image the name of its post, fills its empty fields and erases its location.
 *
 * @return true|string True when the file was renamed, "skip" or "error".
 */
function faciro_rename_attachment_to_post_title( $attachment_id, $parent_post_id ) {
    $upload = 'FacilitatedRoutines\Modules\Media\Upload';
    $post   = get_post( $parent_post_id );
    if ( class_exists( 'FacilitatedRoutines\Migration\Guard' ) && FacilitatedRoutines\Migration\Guard::is_on() ) { return 'skip'; }
    if ( ! class_exists( $upload ) || ! $post || ! current_user_can( 'edit_post', $attachment_id ) || ! current_user_can( 'edit_post', $post->ID ) ) { return 'skip'; }
    $done = $upload::rename( (int) $attachment_id, (int) $post->ID, get_current_user_id() );
    $upload::fill( (int) $attachment_id, $post );
    if ( (int) get_option( 'faciro_remove_metadata', 0 ) ) { $upload::erase_location( (int) $attachment_id ); }
    if ( true === $done ) { return true; }
    return in_array( $done->get_error_code(), array( 'faciro_not_renamed', 'faciro_list_only' ), true ) ? 'skip' : 'error';
}
