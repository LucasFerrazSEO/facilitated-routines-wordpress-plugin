<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Prepara a contagem total de posts para varredura.
 * Conta todos os posts e deixa o filtro para a etapa de processamento,
 * evitando meta_query custosa e garantindo cobertura completa.
 */
add_action( 'wp_ajax_faciro_settings_prepare_find', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_prepare_find' );

    // Incluir sempre post, page e product, além de todos os CPTs públicos
    $post_types = array( 'post', 'page' );
    if ( post_type_exists( 'product' ) ) {
        $post_types[] = 'product';
    }
    $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
    $post_types = array_merge( $post_types, array_values( $custom_types ) );
    $post_types = array_unique( $post_types );
    
    $q = new WP_Query( array(
        'post_type'      => array_values( $post_types ),
        'post_status'    => array( 'publish','future','draft','pending','private' ),
        'fields'         => 'ids',
        'posts_per_page' => 1,
        'no_found_rows'  => false, // precisa calcular found_posts
        'ignore_sticky_posts' => true,
    ) );

    $total = (int) $q->found_posts;
    $batch = 100;

    wp_send_json_success( array( 'total' => $total, 'batch' => $batch ) );
} );

/**
 * Processa um lote de posts e retorna apenas os que estão sem imagem destacada
 * ou com destaque inválido.
 */
add_action( 'wp_ajax_faciro_settings_process_find', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_process_find' );

    $page  = max( 1, absint( $_POST['page'] ?? 1 ) );
    $batch = max( 1, min( 300, absint( $_POST['batch'] ?? 100 ) ) );

    // Incluir sempre post, page e product, além de todos os CPTs públicos
    $post_types = array( 'post', 'page' );
    if ( post_type_exists( 'product' ) ) {
        $post_types[] = 'product';
    }
    $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
    $post_types = array_merge( $post_types, array_values( $custom_types ) );
    $post_types = array_unique( $post_types );
    
    $q = new WP_Query( array(
        'post_type'              => array_values( $post_types ),
        'post_status'            => array( 'publish','future','draft','pending','private' ),
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'posts_per_page'         => $batch,
        'paged'                  => $page,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'ignore_sticky_posts'    => true,
    ) );

    $processed = 0;
    $found     = 0;
    $items     = array();

    foreach ( $q->posts as $pid ) {
        $processed++;

        $thumb_id = get_post_thumbnail_id( $pid );

        $missing = false;
        if ( empty( $thumb_id ) ) {
            $missing = true;
        } else {
            $att = get_post( $thumb_id );
            if ( ! $att || 'attachment' !== $att->post_type ) {
                $missing = true;
            } else {
                $file = get_attached_file( $thumb_id );
                if ( empty( $file ) || ! file_exists( $file ) ) {
                    $missing = true;
                }
            }
        }

        if ( $missing ) {
            $found++;
            $edit  = esc_url( get_edit_post_link( $pid, 'raw' ) );
            $title = esc_html( get_the_title( $pid ) );
            $items[] = '<li>' . $title . ' - ' . esc_html__( 'no featured image','facilitated-routines' ) . ' - <a href="' . $edit . '" target="_blank" rel="noopener">' . esc_html__( 'Edit post','facilitated-routines' ) . '</a></li>';
        }
    }

    $done = ( count( $q->posts ) < $batch || 0 === $processed );

    wp_send_json_success( array(
        'processed' => $processed,
        'found'     => $found,
        'items'     => $items,
        'done'      => $done,
    ) );
} );
