<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Prepara a renomeação em massa
 * Conta o total de posts e define o tamanho do lote
 */
add_action( 'wp_ajax_faciro_settings_prepare_bulk', function(){
    if ( ! current_user_can( 'manage_options' ) ) { 
        wp_send_json_error( array( 'message' => __( 'Unauthorized', 'facilitated-routines' ) ) ); 
    }
    check_ajax_referer( 'faciro_settings_prepare' );
    
    // Estender timeout para evitar interrupções
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessário para evitar warnings em alguns servidores
    @set_time_limit( 300 );
    
    // Incluir sempre post, page e product, além de todos os CPTs públicos
    $post_types = array( 'post', 'page' );
    if ( post_type_exists( 'product' ) ) {
        $post_types[] = 'product';
    }
    $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
    $post_types = array_merge( $post_types, array_values( $custom_types ) );
    $post_types = array_unique( $post_types );
    
    // CORREÇÃO: Removido o meta_query para incluir TODOS os posts dos tipos selecionados.
    $q = new WP_Query( array(
        'post_type'      => array_values( $post_types ),
        'post_status'    => array('publish','future','draft','pending','private'),
        // 'meta_query'   => array( array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ) ), // Linha removida
        'fields'         => 'ids',
        'posts_per_page' => 1,
    ) );
    $total = (int) $q->found_posts;
    $batch = max( 5, min( 50, apply_filters( 'faciro_settings_bulk_batch', 25 ) ) );
    
    wp_send_json_success( array( 'total' => $total, 'batch' => $batch ) );
} );

/**
 * Processa um lote de renomeação em massa
 * Inclui proteções contra timeout e perda de conexão
 */
add_action( 'wp_ajax_faciro_settings_process_bulk', function(){
    if ( ! current_user_can( 'manage_options' ) ) { 
        wp_send_json_error( array( 'message' => __( 'Unauthorized', 'facilitated-routines' ) ) ); 
    }
    check_ajax_referer( 'faciro_settings_process' );
    
    // ========================================
    // PROTEÇÕES CONTRA TIMEOUT E PERDA DE CONEXÃO
    // ========================================
    
    // 1. Estender timeout do PHP (300 segundos = 5 minutos)
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessário para evitar warnings em alguns servidores
    @set_time_limit( 300 );
    
    // 2. Aumentar limite de memória se necessário
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Pode falhar em alguns servidores
    @ini_set( 'memory_limit', '256M' );
    
    // 3. Desabilitar compressão de saída para evitar buffering
    if ( function_exists( 'apache_setenv' ) ) {
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Pode não estar disponível
        @apache_setenv( 'no-gzip', '1' );
    }
    // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessário para evitar buffer timeout
    @ini_set( 'zlib.output_compression', 'Off' );
    // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessário para evitar buffer timeout
    @ini_set( 'output_buffering', 'Off' );
    // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessário para evitar buffer timeout
    @ini_set( 'implicit_flush', '1' );
    
    // 4. Desabilitar FastCGI buffering (Nginx)
    if ( ! headers_sent() ) {
        header( 'X-Accel-Buffering: no' );
    }
    
    // 5. Enviar headers keep-alive
    if ( ! headers_sent() ) {
        header( 'Connection: keep-alive' );
        header( 'Keep-Alive: timeout=300, max=1000' );
    }
    
    // ========================================
    // PROCESSAMENTO
    // ========================================
    
    $page  = max( 1, absint( $_POST['page'] ?? 1 ) );
    $batch = max( 1, min( 100, absint( $_POST['batch'] ?? 25 ) ) );
    
    // Incluir sempre post, page e product, além de todos os CPTs públicos
    $post_types = array( 'post', 'page' );
    if ( post_type_exists( 'product' ) ) {
        $post_types[] = 'product';
    }
    $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
    $post_types = array_merge( $post_types, array_values( $custom_types ) );
    $post_types = array_unique( $post_types );
    
    // CORREÇÃO: Removido o meta_query para incluir TODOS os posts dos tipos selecionados.
    $q = new WP_Query( array(
        'post_type' => array_values( $post_types ),
        'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
        // 'meta_query' => array( array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ) ), // Linha removida
        'orderby' => 'ID',
        'order' => 'ASC',
        'posts_per_page' => $batch,
        'paged' => $page,
        'fields' => 'ids',
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ) );
    
    $renamed = 0;
    $skipped = 0;
    $errors = 0;
    $processed = 0;
    
    foreach ( $q->posts as $post_id ) {
        $processed++;
        $thumb_id = get_post_thumbnail_id( $post_id );
        
        // Esta checagem continua garantindo que apenas posts COM imagem destacada 
        // sejam processados pela função de renomeação. Os demais são ignorados.
        if ( ! $thumb_id ) { 
            $skipped++; 
            continue; 
        }
        
        $res = faciro_rename_attachment_to_post_title( $thumb_id, $post_id );
        if ( true === $res ) { 
            $renamed++; 
        } elseif ( 'skip' === $res ) { 
            $skipped++; 
        } else { 
            $errors++; 
        }
        
        // Liberar memória a cada 10 itens
        if ( $processed % 10 === 0 ) {
            wp_cache_flush();
        }
    }
    
    $done = ( count( $q->posts ) < $batch || 0 === $processed );
    
    wp_send_json_success( compact( 'processed', 'renamed', 'skipped', 'errors', 'done' ) );
} );