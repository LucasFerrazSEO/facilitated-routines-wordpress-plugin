<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function faciro_is_image_attachment( $attachment_id ) {
    $mime = get_post_mime_type( $attachment_id );
    return is_string( $mime ) && strpos( $mime, 'image/' ) === 0;
}
function faciro_is_logo_or_icon( $attachment_id ) {
    $logo = (int) get_theme_mod( 'custom_logo' );
    $icon = (int) get_option( 'site_icon' );
    return ( $attachment_id && ( $attachment_id === $logo || $attachment_id === $icon ) );
}
function faciro_slug_from_post( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || 'auto-draft' === $post->post_status ) { return ''; }
    $title = trim( $post->post_title );
    if ( '' === $title ) { return ''; }
    return sanitize_title( $title );
}

/**
 * Conservative check: is the image referenced anywhere besides the given post?
 * When in doubt it answers true, because callers use it to leave the file alone.
 *
 * @param int   $attachment_id Attachment id.
 * @param array $args {
 *     @type int  $thumb_post      Post whose featured image reference is ignored.
 *     @type int  $skip_content_of Post whose content is ignored.
 *     @type bool $parent          Treat another parent post as a reference.
 * }
 */
function faciro_attachment_in_use( $attachment_id, $args = array() ) {
    global $wpdb;
    $attachment_id = (int) $attachment_id;
    $args = wp_parse_args( $args, array( 'thumb_post' => 0, 'skip_content_of' => 0, 'parent' => false ) );

    if ( faciro_is_logo_or_icon( $attachment_id ) ) { return true; }
    $attachment = get_post( $attachment_id );
    $file       = get_attached_file( $attachment_id );
    if ( ! $attachment || ! $file ) { return true; }
    if ( $args['parent'] && $attachment->post_parent && (int) $attachment->post_parent !== (int) $args['thumb_post'] ) { return true; }

    $stem  = preg_replace( '/(-scaled|-rotated)$/', '', pathinfo( wp_basename( $file ), PATHINFO_FILENAME ) );
    $likes = array();
    foreach ( array_unique( array( $stem, rawurlencode( $stem ) ) ) as $name ) {
        $likes[] = '%' . $wpdb->esc_like( '/' . $name . '.' ) . '%';
        $likes[] = '%' . $wpdb->esc_like( '/' . $name . '-' ) . '%';
    }
    $by_file = function( $column ) use ( $wpdb, $likes ) {
        $parts = array();
        foreach ( $likes as $like ) { $parts[] = $wpdb->prepare( "$column LIKE %s", $like ); } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed column names.
        return '(' . implode( ' OR ', $parts ) . ')';
    };
    $by_id = '(wp-image-|attachment_|"[A-Za-z_]*[iI]d":"?|"ids":\[([0-9 ,"]*,)?"?|(ids|images?)="([0-9 ,]*,)? *)' . $attachment_id . '([^0-9]|$)';
    $like_id = '%' . $attachment_id . '%';

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fragments are prepared above; the answer must be current.
    $found = $wpdb->get_var( $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND ID <> %d AND ID <> %d AND ( {$by_file( 'post_content' )} OR {$by_file( 'post_excerpt' )} OR ( post_content LIKE %s AND post_content REGEXP %s ) ) LIMIT 1",
        $attachment_id, (int) $args['skip_content_of'], $like_id, $by_id
    ) );
    if ( $found ) { return true; }

    $found = $wpdb->get_var( $wpdb->prepare(
        "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
        WHERE p.post_type <> 'revision' AND m.post_id <> %d AND NOT ( m.post_id = %d AND m.meta_key = '_thumbnail_id' )
        AND m.meta_key NOT IN ( '_edit_last', '_edit_lock', '_wp_attached_file', '_wp_attachment_metadata', '_wp_old_slug', '_menu_item_object_id', '_menu_item_menu_item_parent' )
        AND ( m.meta_value = %s OR {$by_file( 'm.meta_value' )} OR ( m.meta_value LIKE %s AND ( FIND_IN_SET( %s, REPLACE( m.meta_value, ' ', '' ) ) OR m.meta_value REGEXP %s ) ) ) LIMIT 1",
        $attachment_id, (int) $args['thumb_post'], $attachment_id, $like_id, $attachment_id, '(;i:|"|:|=)' . $attachment_id . '([;",}]|$)|' . $by_id
    ) );
    if ( $found ) { return true; }

    $found = $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_value = %s OR {$by_file( 'meta_value' )} LIMIT 1", $attachment_id ) );
    if ( $found ) { return true; }

    $found = $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE ( meta_key LIKE %s AND meta_value = %s ) OR {$by_file( 'meta_value' )} LIMIT 1", '%avatar%', $attachment_id ) );
    if ( $found ) { return true; }

    $found = $wpdb->get_var( $wpdb->prepare(
        "SELECT option_id FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND ( {$by_file( 'option_value' )}
        OR ( ( option_name LIKE %s OR option_name LIKE %s ) AND option_value = %s )
        OR ( ( option_name LIKE %s OR option_name LIKE %s ) AND option_value LIKE %s AND option_value REGEXP %s ) ) LIMIT 1",
        $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%',
        '%image%', '%logo%', $attachment_id,
        $wpdb->esc_like( 'widget_' ) . '%', $wpdb->esc_like( 'theme_mods_' ) . '%', $like_id, '(;i:|")' . $attachment_id . '[;"]|' . $by_id
    ) );
    // phpcs:enable
    return (bool) $found;
}
