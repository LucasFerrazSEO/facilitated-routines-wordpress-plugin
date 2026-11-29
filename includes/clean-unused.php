<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'wp_ajax_faciro_settings_prepare_clean', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_prepare_clean' );

    $q = new WP_Query( array(
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_mime_type' => 'image',
        'fields'         => 'ids',
        'posts_per_page' => 1,
    ) );

    $total = (int) $q->found_posts;
    $batch = 5;

    wp_send_json_success( array( 'total' => $total, 'batch' => $batch ) );
} );

add_action( 'wp_ajax_faciro_settings_process_clean', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_process_clean' );

    $page  = max( 1, absint( $_POST['page'] ?? 1 ) );
    $batch = max( 1, min( 100, absint( $_POST['batch'] ?? 25 ) ) );

    $q = new WP_Query( array(
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_mime_type' => 'image',
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'posts_per_page' => $batch,
        'paged'          => $page,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ) );

    $processed = 0;
    $found     = 0;
    $items     = array();

    foreach ( $q->posts as $att_id ) {
        $processed++;
        if ( faciro_attachment_in_use( $att_id ) ) { continue; }

        $found++;
        $items[] = '<li>' . esc_html( wp_basename( (string) get_attached_file( $att_id ) ) ) . ' - <a href="' . esc_url( get_edit_post_link( $att_id, 'raw' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in media library', 'facilitated-routines' ) . '</a></li>';
    }

    $done = ( count( $q->posts ) < $batch || 0 === $processed );

    wp_send_json_success( array(
        'processed' => $processed,
        'found'     => $found,
        'items'     => $items,
        'done'      => $done,
    ) );
} );
