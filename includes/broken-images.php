<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Extrai todas as URLs de imagem de um conteúdo HTML/Blocos.
 *
 * @param string $html O conteúdo do post.
 * @return array URLs de imagem únicas.
 */
function faciro_extract_img_srcs( $html ){
    $out = array();
    
    // Extrair imagens de tags <img> no HTML
    if ( preg_match_all( '#<img[^>]+src=["\']([^"\']+)#i', $html, $m ) ) {
        $out = array_map( 'esc_url_raw', array_unique( $m[1] ) );
    }
    
    // Extrair imagens de blocos Gutenberg (formato JSON dentro dos blocos)
    if ( preg_match_all( '#"(?:mediaUrl|sourceUrl|url)":\s*["\']([^"\']+\.(jpg|jpeg|png|gif|webp|svg)[^"\']*)["\']#i', $html, $m ) ) {
        $gutenberg_urls = array_map( 'esc_url_raw', array_unique( $m[1] ) );
        $out = array_merge( $out, $gutenberg_urls );
    }

    // CORREÇÃO DE REGEX: Procurar especificamente em blocos wp:image usando o padrão correto
    if ( preg_match_all( '#(.*?)#is', $html, $block_matches ) ) {
        foreach ( $block_matches[1] as $block_content ) {
            // Dentro do bloco, procurar por URLs de imagem
            if ( preg_match_all( '#"url":\s*["\']([^"\']+\.(jpg|jpeg|png|gif|webp|svg)[^"\']*)["\']#i', $block_content, $m ) ) {
                $block_urls = array_map( 'esc_url_raw', array_unique( $m[1] ) );
                $out = array_merge( $out, $block_urls );
            }
        }
    }
    
    // Extrair imagens em atributos data-* e outros atributos customizados
    if ( preg_match_all( '#(?:data-src|data-lazy-src|data-original|data-full-url)=["\']([^"\']+\.(jpg|jpeg|png|gif|webp|svg))["\']#i', $html, $m ) ) {
        $data_urls = array_map( 'esc_url_raw', array_unique( $m[1] ) );
        $out = array_merge( $out, $data_urls );
    }
    
    // Renderizar blocos Gutenberg se necessário para obter HTML completo
    if ( has_blocks( $html ) && function_exists( 'do_blocks' ) ) {
        $rendered = do_blocks( $html );
        if ( preg_match_all( '#<img[^>]+src=["\']([^"\']+)#i', $rendered, $m ) ) {
            $rendered_urls = array_map( 'esc_url_raw', array_unique( $m[1] ) );
            $out = array_merge( $out, $rendered_urls );
        }
    }
    
    return array_unique( $out );
}

/**
 * Verifica se um arquivo físico existe no servidor baseado em uma URL.
 * Tenta múltiplos caminhos possíveis para encontrar o arquivo.
 *
 * @param string $url URL da imagem
 * @param array $uploads Array do wp_get_upload_dir()
 * @return bool|string False se não encontrou, ou caminho do arquivo se encontrou
 */
function faciro_file_exists_on_server( $url, $uploads ) {
    $parsed_url = wp_parse_url( $url );
    if ( ! $parsed_url || empty( $parsed_url['path'] ) ) {
        return false;
    }
    
    $url_path = $parsed_url['path'];
    $possible_paths = array();
    
    // Estratégia 1: Caminho direto baseado no path da URL
    $url_path_clean = ltrim( $url_path, '/' );
    $possible_paths[] = ABSPATH . $url_path_clean;
    $possible_paths[] = $uploads['basedir'] . '/' . $url_path_clean;
    
    // Estratégia 2: Se contém wp-content/uploads, tentar sem esse prefixo
    if ( strpos( $url_path_clean, 'wp-content/uploads/' ) === 0 ) {
        $relative_from_uploads = substr( $url_path_clean, strlen( 'wp-content/uploads/' ) );
        $possible_paths[] = $uploads['basedir'] . '/' . $relative_from_uploads;
    }
    
    // Estratégia 3: Baseado no baseurl
    $parsed_baseurl = wp_parse_url( $uploads['baseurl'] );
    $baseurl_path = $parsed_baseurl['path'] ?? '';
    
    if ( ! empty( $baseurl_path ) && strpos( $url_path, $baseurl_path ) === 0 ) {
        $relative_path = substr( $url_path, strlen( $baseurl_path ) );
        $relative_path = ltrim( $relative_path, '/' );
        if ( ! empty( $relative_path ) ) {
            $possible_paths[] = $uploads['basedir'] . '/' . $relative_path;
        }
    }
    
    // Estratégia 4: Remover baseurl da URL completa e usar basedir
    if ( strpos( $url, $uploads['baseurl'] ) === 0 ) {
        $relative_to_baseurl = substr( $url, strlen( $uploads['baseurl'] ) );
        $relative_to_baseurl = preg_replace( '/\?.*/', '', $relative_to_baseurl ); // Remove query params
        $relative_to_baseurl = ltrim( $relative_to_baseurl, '/' );
        if ( ! empty( $relative_to_baseurl ) ) {
            $possible_paths[] = $uploads['basedir'] . '/' . $relative_to_baseurl;
            $possible_paths[] = ABSPATH . 'wp-content/uploads/' . $relative_to_baseurl;
        }
    }
    
    // Estratégia 5: Tentar com e sem barra inicial, com e sem subdiretórios
    $path_variations = array( $url_path_clean );
    if ( ! empty( $baseurl_path ) ) {
        // Tentar adicionar baseurl_path se não estiver presente
        if ( strpos( $url_path_clean, $baseurl_path ) !== 0 ) {
            $path_variations[] = ltrim( $baseurl_path, '/' ) . '/' . $url_path_clean;
        }
    }
    
    foreach ( $path_variations as $path_var ) {
        $possible_paths[] = ABSPATH . $path_var;
        $possible_paths[] = $uploads['basedir'] . '/' . ltrim( $path_var, '/' );
        
        // Se não tem wp-content/uploads, tentar adicionar
        if ( strpos( $path_var, 'wp-content/uploads/' ) === false ) {
            $possible_paths[] = ABSPATH . 'wp-content/uploads/' . ltrim( $path_var, '/' );
            $possible_paths[] = $uploads['basedir'] . '/' . ltrim( $path_var, '/' );
        }
    }
    
    // Verificar todos os caminhos possíveis (removendo duplicatas)
    foreach ( array_unique( $possible_paths ) as $file_path ) {
        $file_path = wp_normalize_path( $file_path );
        // Verificar se o caminho não está vazio e é válido
        if ( ! empty( $file_path ) && file_exists( $file_path ) && is_file( $file_path ) ) {
            return $file_path; // Arquivo encontrado!
        }
    }
    
    return false; // Não encontrado em nenhum caminho
}

/**
 * Verifica se uma URL de imagem está "quebrada" (não existe fisicamente ou via HTTP 404).
 * 
 * REGRA PRINCIPAL: Se o arquivo existe fisicamente no servidor OU responde HTTP com sucesso,
 * a imagem é IGNORADA (retorna false) - não será listada como quebrada nem removida.
 * Isso independe de estar ou não na biblioteca de mídia do WordPress.
 *
 * @param string $url URL da imagem a ser verificada.
 * @return bool True se a URL estiver quebrada (404 confirmado), false se existe/funciona.
 */
function faciro_url_is_broken( $url ){
    // Pular URLs vazias - considerar como válidas
    if ( empty( $url ) ) {
        return false;
    }
    
    $url = trim( $url );
    
    // Imagens embutidas não são arquivos
    if ( preg_match( '#^(data|blob|about|javascript):#i', $url ) ) {
        return false;
    }
    
    // Remover parâmetros de query e fragmentos da URL para verificação
    $url_clean = preg_replace( '/\?.*/', '', $url );
    $url_clean = preg_replace( '/#.*/', '', $url_clean );
    
    $uploads = wp_get_upload_dir();
    
    // Normalizar URLs relativas
    if ( strpos( $url_clean, 'http' ) !== 0 && strpos( $url_clean, '//' ) !== 0 ) {
        if ( strpos( $url_clean, '/' ) === 0 ) {
            $url_clean = home_url( $url_clean );
        } else {
            $url_clean = $uploads['baseurl'] . '/' . ltrim( $url_clean, '/' );
        }
    }
    
    // PASSO 1: Verificar se arquivo existe fisicamente no servidor (para TODAS as URLs, não só locais)
    // Tentar primeiro com URL limpa, depois com URL original (pode ter variações)
    $file_exists = faciro_file_exists_on_server( $url_clean, $uploads );
    if ( $file_exists !== false ) {
        return false; // Arquivo existe no servidor - IGNORAR completamente
    }
    
    // Tentar também com a URL original (antes de limpar query params)
    if ( $url !== $url_clean ) {
        $file_exists = faciro_file_exists_on_server( $url, $uploads );
        if ( $file_exists !== false ) {
            return false; // Arquivo existe no servidor - IGNORAR completamente
        }
    }
    
    // PASSO 2: Verificar se é URL local e fazer verificação HTTP
    $parsed_url = wp_parse_url( $url_clean );
    $parsed_baseurl = wp_parse_url( $uploads['baseurl'] );
    $home_url_parsed = wp_parse_url( home_url() );
    $is_local = false;
    
    if ( $parsed_url ) {
        $url_host = preg_replace( '#^www\.#', '', $parsed_url['host'] ?? '' );
        $url_host = preg_replace( '#:\d+$#', '', $url_host );
        
        $baseurl_host = '';
        if ( $parsed_baseurl ) {
            $baseurl_host = preg_replace( '#^www\.#', '', $parsed_baseurl['host'] ?? '' );
            $baseurl_host = preg_replace( '#:\d+$#', '', $baseurl_host );
        }
        
        $home_host = '';
        if ( $home_url_parsed ) {
            $home_host = preg_replace( '#^www\.#', '', $home_url_parsed['host'] ?? '' );
            $home_host = preg_replace( '#:\d+$#', '', $home_host );
        }
        
        // Verificar se é domínio local
        if ( ( ! empty( $baseurl_host ) && strtolower( $url_host ) === strtolower( $baseurl_host ) ) ||
             ( ! empty( $home_host ) && strtolower( $url_host ) === strtolower( $home_host ) ) ) {
            $is_local = true;
            
            // Para URLs locais que não foram encontradas no FS, fazer verificação HTTP
            // IMPORTANTE: Se responder HTTP com sucesso, arquivo existe e funciona - IGNORAR
            // Tentar com wp_remote_get (mais confiável que HEAD) mas limitando o tamanho
            $res = wp_safe_remote_get( $url_clean, array( 
                'timeout' => 8,
                'redirection' => 3,
                'user-agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
                'httpversion' => '1.1',
                'headers' => array(
                    'Range' => 'bytes=0-1023' // Apenas primeiros bytes para verificar
                )
            ) );
            
            // Sem resposta do próprio site não há como confirmar: não marcar como quebrada
            if ( is_wp_error( $res ) ) {
                return false;
            }
            
            if ( ! is_wp_error( $res ) ) {
                $code = (int) wp_remote_retrieve_response_code( $res );
                // Se retornou sucesso (200, 206 Partial Content, 301, 302, etc), arquivo existe - IGNORAR
                if ( $code >= 200 && $code < 400 ) {
                    return false; // Arquivo existe e funciona - IGNORAR completamente
                }
                // Se retornou 404, verificar mais antes de marcar como quebrado
                if ( $code === 404 ) {
                    // Tentar verificar FS novamente com URL não normalizada
                    if ( $url !== $url_clean ) {
                        $file_exists_retry = faciro_file_exists_on_server( $url, $uploads );
                        if ( $file_exists_retry !== false ) {
                            return false; // Encontrado na segunda tentativa - IGNORAR
                        }
                    }
                    
                    // Tentar com HEAD como confirmação
                    $res_head = wp_safe_remote_head( $url_clean, array( 
                        'timeout' => 5,
                        'redirection' => 5
                    ) );
                    
                    if ( ! is_wp_error( $res_head ) ) {
                        $code_head = (int) wp_remote_retrieve_response_code( $res_head );
                        if ( $code_head >= 200 && $code_head < 400 ) {
                            return false; // Encontrado via HEAD - arquivo existe e funciona
                        }
                        // Se HEAD também retorna 404, continuar verificando abaixo (biblioteca de mídia)
                    }
                } else {
                    // Outros códigos de erro (403, 500, etc) para URLs locais - não marcar como quebrado
                    // pois podem ser problemas de permissões, não de arquivo inexistente
                    return false;
                }
            } else {
                // Erro de conexão em URL local - continuar verificando (pode ser problema temporário)
                // Vamos verificar a biblioteca de mídia antes de decidir
            }
        }
    }
    
    // PASSO 3: Verificar na biblioteca de mídia do WordPress (para URLs locais e externas)
    // Isso ajuda a encontrar arquivos que estão na biblioteca mesmo que a URL no conteúdo seja diferente
    $attachment_id = attachment_url_to_postid( $url_clean );
    
    // Tentar com variações da URL
    if ( ! $attachment_id ) {
        $attachment_id = attachment_url_to_postid( $url );
    }
    
    if ( ! $attachment_id ) {
        $test_url = rtrim( $url_clean, '/' );
        if ( $test_url !== $url_clean ) {
            $attachment_id = attachment_url_to_postid( $test_url );
        }
    }
    
    // Para URLs locais que não foram encontradas no FS, tentar mais variações
    if ( ! $attachment_id && $is_local ) {
        $base_url = $uploads['baseurl'];
        if ( strpos( $url_clean, $base_url ) === 0 ) {
            $relative_path = substr( $url_clean, strlen( $base_url ) );
            $relative_path = ltrim( $relative_path, '/' );
            $attachment_id = attachment_url_to_postid( $base_url . '/' . $relative_path );
            if ( ! $attachment_id && strpos( $relative_path, 'wp-content/uploads/' ) === false ) {
                $test_urls = array(
                    $base_url . '/wp-content/uploads/' . $relative_path,
                    $base_url . $relative_path,
                );
                foreach ( $test_urls as $test_url ) {
                    $attachment_id = attachment_url_to_postid( $test_url );
                    if ( $attachment_id ) {
                        break;
                    }
                }
            }
        }
    }
    
    if ( $attachment_id ) {
        $attached_file = get_attached_file( $attachment_id );
        if ( $attached_file && file_exists( $attached_file ) ) {
            return false; // Arquivo existe no servidor - IGNORAR (mesmo que esteja na biblioteca)
        }
        // Se o attachment existe mas arquivo físico não está lá, quebrado
        return true;
    }
    
    // PASSO 4: Verificação HTTP final (apenas para URLs externas)
    // IMPORTANTE: Se o arquivo responde HTTP com sucesso, existe e funciona - IGNORAR
    // IMPORTANTE: Para URLs locais que não estão na biblioteca mas o arquivo existe fisicamente,
    // já foram ignoradas no PASSO 1. Se chegou aqui, é porque:
    // - Arquivo não existe fisicamente E
    // - Não está na biblioteca E
    // - Para locais: HTTP retornou 404 (ou erro de conexão)
    if ( ! $is_local ) {
        $res = wp_safe_remote_head( $url_clean, array( 
            'timeout' => 10,
            'redirection' => 5,
            'user-agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
            'httpversion' => '1.1'
        ) );
        
        if ( is_wp_error( $res ) ) {
            // Erros de conexão/timeout não devem marcar como quebrado
            return false;
        }
        
        $code = (int) wp_remote_retrieve_response_code( $res );
        
        // Se retornou código de sucesso (200-399), arquivo existe e funciona - IGNORAR
        if ( $code >= 200 && $code < 400 ) {
            return false;
        }
        
        // Só marca como quebrado se for claramente 404 (Not Found)
        if ( $code === 404 ) {
            return true;
        }
        
        // Para outros códigos (403, 500, etc), ser conservador e não marcar como quebrado
        return false;
    }
    
    // Se chegou aqui:
    // - Arquivo não existe fisicamente no servidor (PASSO 1)
    // - Não está na biblioteca de mídia (PASSO 3)
    // - Para URLs locais: verificação HTTP retornou 404 ou não foi possível verificar
    // - Para URLs externas: verificação HTTP não encontrou (já foi processado acima)
    
    // IMPORTANTE: Se o arquivo existe fisicamente, já foi ignorado no PASSO 1
    // Então se chegou aqui, a imagem realmente está quebrada
    
    if ( $is_local ) {
        // Para URLs locais que retornaram 404 e não foram encontradas de nenhuma forma,
        // considerar como quebrada
        // Mas só se tivermos certeza que não existe fisicamente (já verificado no PASSO 1)
        return true;
    }
    
    // Para URLs externas que não foram encontradas, considerar quebrado
    return true;
}

// === Funções AJAX de Processamento ===

add_action( 'wp_ajax_faciro_settings_prepare_broken', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_prepare_broken' );
    // Incluir sempre post, page e product, além de todos os CPTs públicos
    $post_types = array( 'post', 'page' );
    if ( post_type_exists( 'product' ) ) {
        $post_types[] = 'product';
    }
    $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
    $post_types = array_merge( $post_types, array_values( $custom_types ) );
    $post_types = array_unique( $post_types );
    $q = new WP_Query( array( 'post_type' => array_values( $post_types ), 'post_status' => array('publish','future','draft','pending','private'), 'fields' => 'ids', 'posts_per_page' => 1 ) );
    wp_send_json_success( array( 'total'=>(int)$q->found_posts, 'batch'=>25 ) );
} );

add_action( 'wp_ajax_faciro_settings_process_broken', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_process_broken' );
    $page 	= max(1, absint($_POST['page'] ?? 1));
    $batch = max(1, min(100, absint($_POST['batch'] ?? 25)));
    // Incluir sempre post, page e product, além de todos os CPTs públicos
    $post_types = array( 'post', 'page' );
    if ( post_type_exists( 'product' ) ) {
        $post_types[] = 'product';
    }
    $custom_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'names' );
    $post_types = array_merge( $post_types, array_values( $custom_types ) );
    $post_types = array_unique( $post_types );
    $q = new WP_Query( array(
        'post_type' => array_values( $post_types ),'post_status' => array('publish','future','draft','pending','private'),
        'orderby' => 'ID','order'=>'ASC','posts_per_page' => $batch,'paged'=>$page,'fields' => 'ids','no_found_rows'=>true
    ) );
    $processed=0; $found_total=0; $items = array();
    foreach( $q->posts as $pid ){
        $processed++;
        $post = get_post( $pid );
        $broken = 0;
        
        // Verificar imagens no conteúdo do post
        $srcs = faciro_extract_img_srcs( $post->post_content );
        foreach( $srcs as $u ){ 
            if ( faciro_url_is_broken( $u ) ) { $broken++; } 
        }
        
        // Verificar a thumbnail/imagem em destaque
        $thumb_id = get_post_thumbnail_id( $pid );
        if ( $thumb_id ) {
            $src = wp_get_attachment_url( $thumb_id );
            if ( $src && faciro_url_is_broken( $src ) ) { $broken++; }
        }
        
        if ( $broken > 0 ) {
            $found_total += $broken;
            $edit = esc_url( get_edit_post_link( $pid, 'raw' ) );
            $title = esc_html( get_the_title( $pid ) );
            $items[] = '<li>' . $title . ' - ' . $broken . ' ' . esc_html__( 'Broken images','facilitated-routines' ) . ' - <a href="'.$edit.'" target="_blank" rel="noopener">'.esc_html__( 'Edit post','facilitated-routines' ).'</a> <span class="fr-inline-actions"><button class="button fr-fix-post" data-post="'.esc_attr($pid).'">'.esc_html__('Remove broken images','facilitated-routines').'</button></span></li>';
        }
    }
    $done = ( count($q->posts) < $batch || 0 === $processed );
    wp_send_json_success( array( 'processed'=>$processed, 'found'=>$found_total, 'items'=>$items, 'done'=>$done ) );
} );

add_action( 'wp_ajax_faciro_settings_fix_broken_post', function(){
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }
    check_ajax_referer( 'faciro_settings_fix_broken_post' );
    $pid = absint( $_POST['post_id'] ?? 0 );
    if ( ! $pid ) { wp_send_json_error(); }
    $p = get_post( $pid );
    if ( ! $p || ! current_user_can( 'edit_post', $pid ) ) { wp_send_json_error(); }
    
    // Remover imagens quebradas do conteúdo
    $content = $p->post_content;
    
    // Remover tags <img> quebradas
    $content = preg_replace_callback( '#<img[^>]+src=["\']([^"\']+)["\'][^>]*>#i', function( $m ){
        $u = $m[1]; 
        $broken = faciro_url_is_broken( $u );
        return $broken ? '' : $m[0];
    }, $content );
    
    if ( null === $content ) { wp_send_json_error(); }
    if ( $content !== $p->post_content ) {
        $updated = wp_update_post( wp_slash( array( 'ID' => $pid, 'post_content' => $content ) ), true );
        if ( is_wp_error( $updated ) ) { wp_send_json_error( array( 'message' => $updated->get_error_message() ) ); }
    }

    // Remover thumbnail quebrada se houver
    $thumb_id = get_post_thumbnail_id( $pid );
    if ( $thumb_id ) {
        $src = wp_get_attachment_url( $thumb_id );
        if ( $src && faciro_url_is_broken( $src ) ) { 
            delete_post_thumbnail( $pid ); 
        }
    }
    wp_send_json_success( array( 'done'=>true ) );
} );
