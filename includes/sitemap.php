<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Facilitated Routines - Sitemap Generator
 *
 * Implementação simples de sitemaps dinâmicos baseada no RankMath
 * Sem criação de arquivos físicos - apenas URLs funcionais
 * Versão Estabilizada, com paginação otimizada, imagens e bypass de cache de query.
 */

// --- Registro de Opções ---

// Registrar opções para sitemap
add_action( 'admin_init', function() {
    $sanitize = function( $value ) {
        return isset( $value ) ? (int) (bool) $value : 0;
    };

    // Opção principal para habilitar/desabilitar
    register_setting( 'faciro_settings_sitemap', 'faciro_sitemap_enabled', array(
        'type' => 'boolean',
        'default' => 0,
        'sanitize_callback' => $sanitize
    ) );

    // Opções específicas (mantendo padrões como 1)
    $sitemap_types = array( 'posts', 'pages', 'authors', 'news' );
    foreach ( $sitemap_types as $type ) {
        register_setting( 'faciro_settings_sitemap', 'faciro_sitemap_' . $type, array(
            'type' => 'boolean',
            'default' => 1,
            'sanitize_callback' => $sanitize
        ) );
    }

    // Registrar opções para custom post types dinamicamente
    $custom_post_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' );
    foreach ( $custom_post_types as $post_type ) {
        register_setting( 'faciro_settings_sitemap', 'faciro_sitemap_' . $post_type->name, array(
            'type' => 'boolean',
            'default' => 1,
            'sanitize_callback' => $sanitize
        ) );
    }

    // Registrar opções para taxonomias dinamicamente
    $taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
    foreach ( $taxonomies as $taxonomy ) {
        register_setting( 'faciro_settings_sitemap', 'faciro_sitemap_' . $taxonomy->name, array(
            'type' => 'boolean',
            'default' => 1,
            'sanitize_callback' => $sanitize
        ) );
    }
} );


// --- Rewrite Rules ---

// Adicionar query vars
add_filter( 'query_vars', function( $vars ) {
    $vars[] = 'faciro_sitemap';
    $vars[] = 'faciro_sitemap_page';
    return $vars;
} );

// Adicionar rewrite rules para sitemaps
add_action( 'init', function() {
    if ( get_option( 'faciro_sitemap_enabled', 0 ) ) {
        // Redirecionamento da URL antiga sitemap_index.xml para sitemap-index.xml (301)
        add_rewrite_rule( '^sitemap_index\.xml/?$', 'index.php?faciro_sitemap=index_redirect', 'top' );
        // Sitemap Index principal
        add_rewrite_rule( '^sitemap-index\.xml/?$', 'index.php?faciro_sitemap=index', 'top' );
        // Sitemaps específicos paginados: sitemap-post1.xml, sitemap-page2.xml
        add_rewrite_rule( '^sitemap-([^/]+)([0-9]+)\.xml/?$', 'index.php?faciro_sitemap=$matches[1]&faciro_sitemap_page=$matches[2]', 'top' );
        // Sitemaps específicos não paginados (tratado como página 1)
        add_rewrite_rule( '^sitemap-([^/]+)\.xml/?$', 'index.php?faciro_sitemap=$matches[1]&faciro_sitemap_page=1', 'top' );
    }
} );


// --- Tratamento de Cache ---

/**
 * Desativa o redirecionamento canônico do WordPress para requisições de sitemap.
 */
add_filter( 'redirect_canonical', 'faciro_disable_sitemap_canonical', 10, 2 );
function faciro_disable_sitemap_canonical( $redirect_url, $requested_url ) {
    if ( get_query_var( 'faciro_sitemap' ) ) {
        return false;
    }
    return $redirect_url;
}


// --- Manipulação da Requisição ---

// Servir sitemaps via template_redirect
add_action( 'template_redirect', function() {
    // Apenas se o sitemap estiver habilitado
    if ( ! get_option( 'faciro_sitemap_enabled', 0 ) ) {
        return;
    }

    $sitemap_type = get_query_var( 'faciro_sitemap' );
    $sitemap_page = get_query_var( 'faciro_sitemap_page' );

    // Se não é uma requisição de sitemap, retorna
    if ( empty( $sitemap_type ) ) {
        return;
    }

    // A requisição de sitemap foi identificada.
    status_header( 200 );
    
    // Header para garantir que o PHP execute e que o output não seja armazenado
    // por caches intermediários como Varnish ou CDNs sem revalidação.
    header( 'Content-Type: application/xml; charset=utf-8' );
    header( 'Cache-Control: no-cache, must-revalidate' ); 

    // 1. Redirecionamento URL antiga
    if ( $sitemap_type === 'index_redirect' ) {
        wp_redirect( home_url( '/sitemap-index.xml' ), 301 );
        exit;
    }

    // 2. Sitemap Index
    if ( $sitemap_type === 'index' ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML output, all dynamic content is escaped internally (esc_url/esc_html). Standard escaping functions would break the XML structure.
        echo faciro_generate_sitemap_index();
        exit;
    }

    // 3. Sitemap Específico (post, page, custom post type, etc.)
    if ( $sitemap_type ) {
        $page = (int) $sitemap_page > 0 ? (int) $sitemap_page : 1;
        $content = faciro_generate_sitemap( $sitemap_type, $page );

        if ( empty( $content ) || strpos( $content, '<error>' ) !== false ) {
            status_header( 404 );
            echo '<?xml version="1.0" encoding="UTF-8"?><error>' . esc_html__( 'Sitemap not found', 'facilitated-routines' ) . '</error>';
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML output, all dynamic content is escaped internally (esc_url/esc_html). Standard escaping functions would break the XML structure.
            echo $content;
        }
        exit;
    }
} );


// --- Funções Auxiliares de Imagem ---

/**
 * Obtém os dados da imagem destacada para um post.
 * image:title usa o título do POST.
 */
function faciro_get_featured_image_data( $post_id ) {
    if ( ! has_post_thumbnail( $post_id ) ) {
        return null;
    }

    $thumbnail_id = get_post_thumbnail_id( $post_id );
    $image_url = wp_get_attachment_image_src( $thumbnail_id, 'full' );
    $image_post = get_post( $thumbnail_id );

    if ( ! $image_url ) {
        return null;
    }

    // Obter o título completo do post sem truncamento
    $post_title = get_the_title( $post_id );
    // Remover &hellip; (tanto a entidade HTML quanto os caracteres reais)
    $post_title = str_replace( array( '&hellip;', '…', '[…]', '[&hellip;]' ), '', $post_title );
    $post_title = trim( $post_title );
    
    // Obter o caption/excerpt da imagem
    $caption = $image_post->post_excerpt ? wp_filter_nohtml_kses( $image_post->post_excerpt ) : '';
    // Remover &hellip; do caption também
    $caption = str_replace( array( '&hellip;', '…', '[…]', '[&hellip;]' ), '', $caption );
    $caption = trim( $caption );

    // Retorna um array com o local, título e legenda da imagem
    return array(
        'loc' => $image_url[0],
        // Usa o título do post sem &hellip;
        'title' => esc_html( $post_title ), 
        // Usa post_excerpt para a legenda da imagem sem &hellip;
        'caption' => $caption
    );
}

// --- Funções de Geração de Sitemap ---

/**
 * Gera o sitemap index principal
 */
function faciro_generate_sitemap_index() {
    $sitemaps = array();
    $per_page = 200;

    // --- Posts ---
    if ( get_option( 'faciro_sitemap_posts', 1 ) ) {
        $type = 'post';
        // Desativa o cache de objeto aqui para garantir a contagem atualizada
        $post_count = wp_count_posts( $type )->publish; 
        
        if ( $post_count > 0 ) {
            $pages = ceil( $post_count / $per_page );

            if ( $pages == 1 ) {
                $sitemaps[] = array(
                    'loc' => home_url( '/sitemap-' . $type . '.xml' ),
                    'lastmod' => faciro_get_last_modified( $type )
                );
            } else {
                for ( $i = 1; $i <= $pages; $i++ ) {
                    $sitemaps[] = array(
                        'loc' => home_url( '/sitemap-' . $type . $i . '.xml' ),
                        'lastmod' => faciro_get_last_modified( $type )
                    );
                }
            }
        }
    }

    // --- Pages ---
    if ( get_option( 'faciro_sitemap_pages', 1 ) ) {
        $type = 'page';
        $page_count = wp_count_posts( $type )->publish;
        if ( $page_count > 0 ) {
            $pages = ceil( $page_count / $per_page );

            if ( $pages == 1 ) {
                $sitemaps[] = array(
                    'loc' => home_url( '/sitemap-' . $type . '.xml' ),
                    'lastmod' => faciro_get_last_modified( $type )
                );
            } else {
                for ( $i = 1; $i <= $pages; $i++ ) {
                    $sitemaps[] = array(
                        'loc' => home_url( '/sitemap-' . $type . $i . '.xml' ),
                        'lastmod' => faciro_get_last_modified( $type )
                    );
                }
            }
        }
    }

    // --- Authors ---
    if ( get_option( 'faciro_sitemap_authors', 1 ) ) {
        $type = 'author';
        $author_count = count( get_users( array( 'who' => 'authors', 'count_total' => true, 'fields' => 'ids' ) ) ); 
        if ( $author_count > 0 ) {
            $pages = ceil( $author_count / $per_page );

            if ( $pages == 1 ) {
                $sitemaps[] = array(
                    'loc' => home_url( '/sitemap-' . $type . '.xml' ),
                    'lastmod' => faciro_get_last_modified( 'post' )
                );
            } else {
                for ( $i = 1; $i <= $pages; $i++ ) {
                    $sitemaps[] = array(
                        'loc' => home_url( '/sitemap-' . $type . $i . '.xml' ),
                        'lastmod' => faciro_get_last_modified( 'post' )
                    );
                }
            }
        }
    }

    // --- News ---
    if ( get_option( 'faciro_sitemap_news', 1 ) ) {
        $type = 'news';
        $recent_posts_query = new WP_Query( array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'date_query' => array( array( 'after' => '2 days ago' ) ),
            'fields' => 'ids',
            'no_found_rows' => true,
            'cache_results' => false,
            'update_post_term_cache' => false
        ) );
        $news_count = $recent_posts_query->post_count;
        wp_reset_postdata();
        
        if ( $news_count > 0 ) {
            $pages = ceil( $news_count / $per_page );

            if ( $pages == 1 ) {
                $sitemaps[] = array(
                    'loc' => home_url( '/sitemap-' . $type . '.xml' ),
                    'lastmod' => faciro_get_last_modified( 'post' )
                );
            } else {
                for ( $i = 1; $i <= $pages; $i++ ) {
                    $sitemaps[] = array(
                        'loc' => home_url( '/sitemap-' . $type . $i . '.xml' ),
                        'lastmod' => faciro_get_last_modified( 'post' )
                    );
                }
            }
        }
    }

    // --- Taxonomias ---
    $taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
    foreach ( $taxonomies as $taxonomy ) {
        $type = $taxonomy->name;
        $option_name = 'faciro_sitemap_' . $type;
        if ( get_option( $option_name, 1 ) ) {
            $term_count = count( get_terms( array( 
                'taxonomy' => $type, 
                'hide_empty' => false, 
                'cache_domain' => 'not-cached',
                'fields' => 'ids' // Otimização para contagem
            ) ) ); 
            
            if ( $term_count > 0 ) {
                $pages = ceil( $term_count / $per_page );

                if ( $pages == 1 ) {
                    $sitemaps[] = array(
                        'loc' => home_url( '/sitemap-' . $type . '.xml' ),
                        'lastmod' => faciro_get_last_modified( 'post' )
                    );
                } else {
                    for ( $i = 1; $i <= $pages; $i++ ) {
                        $sitemaps[] = array(
                            'loc' => home_url( '/sitemap-' . $type . $i . '.xml' ),
                            'lastmod' => faciro_get_last_modified( 'post' )
                        );
                    }
                }
            }
        }
    }

    // --- Custom Post Types ---
    $custom_post_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' );
    foreach ( $custom_post_types as $post_type ) {
        $type = $post_type->name;
        $option_name = 'faciro_sitemap_' . $type;
        if ( get_option( $option_name, 1 ) ) {
            $post_count = wp_count_posts( $type )->publish;
            if ( $post_count > 0 ) {
                $pages = ceil( $post_count / $per_page );

                if ( $pages == 1 ) {
                    $sitemaps[] = array(
                        'loc' => home_url( '/sitemap-' . $type . '.xml' ),
                        'lastmod' => faciro_get_last_modified( $type )
                    );
                } else {
                    for ( $i = 1; $i <= $pages; $i++ ) {
                        $sitemaps[] = array(
                            'loc' => home_url( '/sitemap-' . $type . $i . '.xml' ),
                            'lastmod' => faciro_get_last_modified( $type )
                        );
                    }
                }
            }
        }
    }

    // Gerar XML
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    foreach ( $sitemaps as $sitemap ) {
        $xml .= '  <sitemap>' . "\n";
        $xml .= '    <loc>' . esc_url( $sitemap['loc'] ) . '</loc>' . "\n";
        $xml .= '    <lastmod>' . esc_html( $sitemap['lastmod'] ) . '</lastmod>' . "\n";
        $xml .= '  </sitemap>' . "\n";
    }

    $xml .= '</sitemapindex>';

    return $xml;
}

/**
 * Gera sitemap específico baseado no tipo
 */
function faciro_generate_sitemap( $type, $page = 1 ) {
    $urls = array();

    switch ( $type ) {
        case 'post':
            if ( ! get_option( 'faciro_sitemap_posts', 1 ) ) return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
            $urls = faciro_get_post_urls( 'post', $page );
            break;
        case 'page':
            if ( ! get_option( 'faciro_sitemap_pages', 1 ) ) return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
            $urls = faciro_get_post_urls( 'page', $page );
            break;
        case 'author':
            if ( ! get_option( 'faciro_sitemap_authors', 1 ) ) return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
            $urls = faciro_get_author_urls( $page );
            break;
        case 'news':
            if ( ! get_option( 'faciro_sitemap_news', 1 ) ) return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
            $urls = faciro_get_news_urls( $page );
            break;
        default:
            // Verificar se é uma taxonomia
            if ( taxonomy_exists( $type ) && is_taxonomy_viewable( $type ) ) {
                $option_name = 'faciro_sitemap_' . $type;
                if ( ! get_option( $option_name, 1 ) ) return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
                $urls = faciro_get_taxonomy_urls( $type, $page );
            }
            // Verificar se é um custom post type
            elseif ( post_type_exists( $type ) && is_post_type_viewable( $type ) ) {
                $option_name = 'faciro_sitemap_' . $type;
                if ( ! get_option( $option_name, 1 ) ) return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
                $urls = faciro_get_post_urls( $type, $page );
            } else {
                return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
            }
            break;
    }

    if ( empty( $urls ) ) {
        return '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
    }

    // --- Lógica para Imagens ---
    $has_images = false;
    foreach ( $urls as $url ) {
        if ( ! empty( $url['images'] ) ) {
            $has_images = true;
            break;
        }
    }

    // Gerar XML com namespace de imagem se necessário
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
    if ( $has_images ) {
        $xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
    }
    $xml .= '>' . "\n";

    foreach ( $urls as $url ) {
        $xml .= '  <url>' . "\n";
        $xml .= '    <loc>' . esc_url( $url['loc'] ) . '</loc>' . "\n";
        $xml .= '    <lastmod>' . esc_html( $url['lastmod'] ) . '</lastmod>' . "\n";
        $xml .= '    <priority>' . esc_html( $url['priority'] ) . '</priority>' . "\n";

        // Adicionar dados da imagem
        if ( $has_images && ! empty( $url['images'] ) ) {
            foreach ( $url['images'] as $image ) {
                $xml .= '    <image:image>' . "\n";
                $xml .= '      <image:loc>' . esc_url( $image['loc'] ) . '</image:loc>' . "\n";

                if ( ! empty( $image['caption'] ) ) {
                    // Adiciona CDATA para evitar problemas com caracteres especiais na legenda/caption
                    $xml .= '      <image:caption><![CDATA[' . $image['caption'] . ']]></image:caption>' . "\n";
                }
                if ( ! empty( $image['title'] ) ) {
                    // Adiciona CDATA para garantir que o título do post seja aceito sem falhas
                    $xml .= '      <image:title><![CDATA[' . $image['title'] . ']]></image:title>' . "\n";
                }
                $xml .= '    </image:image>' . "\n";
            }
        }

        $xml .= '  </url>' . "\n";
    }

    $xml .= '</urlset>';

    return $xml;
}

/**
 * Obtém URLs de posts (Posts e Pages)
 */
function faciro_get_post_urls( $post_type, $page = 1 ) {
    $per_page = 200;
    $offset = ( $page - 1 ) * $per_page;

    $posts = get_posts( array(
        'post_type' => $post_type,
        'post_status' => 'publish',
        'numberposts' => $per_page,
        'offset' => $offset,
        'orderby' => 'date',
        'order' => 'DESC',
        'cache_results' => false, // Desativa o cache de resultados da query
        'update_post_term_cache' => false, // Desativa cache de termos
        'update_post_meta_cache' => false, // Desativa cache de meta
    ) );

    $urls = array();
    foreach ( $posts as $post ) {
        $url_data = array(
            'loc' => get_permalink( $post->ID ),
            // CORREÇÃO: Usando gmdate para garantir UTC e conformidade.
            'lastmod' => gmdate( 'c', strtotime( $post->post_modified ) ),
            'priority' => $post_type === 'post' ? '0.8' : '0.6'
        );

        $image_data = faciro_get_featured_image_data( $post->ID );
        if ( $image_data ) {
            $url_data['images'][] = $image_data;
        }

        $urls[] = $url_data;
    }

    return $urls;
}

/**
 * Obtém URLs de autores
 */
function faciro_get_author_urls( $page = 1 ) {
    $per_page = 200;
    $offset = ( $page - 1 ) * $per_page;

    $authors = get_users( array(
        'who' => 'authors',
        'number' => $per_page,
        'offset' => $offset,
        'cache_results' => false, 
        'fields' => 'all_with_meta'
    ) );

    $urls = array();
    foreach ( $authors as $author ) {
        $urls[] = array(
            'loc' => get_author_posts_url( $author->ID ),
            // CORREÇÃO: Usando gmdate para garantir UTC e conformidade.
            'lastmod' => gmdate( 'c' ),
            'priority' => '0.5'
        );
    }

    return $urls;
}

/**
 * Obtém URLs de notícias (posts recentes)
 */
function faciro_get_news_urls( $page = 1 ) {
    $per_page = 200;
    $offset = ( $page - 1 ) * $per_page;

    $posts = get_posts( array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'numberposts' => $per_page,
        'offset' => $offset,
        'date_query' => array(
            array(
                'after' => '2 days ago'
            )
        ),
        'orderby' => 'date',
        'order' => 'DESC',
        'cache_results' => false, 
        'update_post_term_cache' => false,
        'update_post_meta_cache' => false,
    ) );

    $urls = array();
    foreach ( $posts as $post ) {
        $url_data = array(
            'loc' => get_permalink( $post->ID ),
            // CORREÇÃO: Usando gmdate para garantir UTC e conformidade.
            'lastmod' => gmdate( 'c', strtotime( $post->post_modified ) ),
            'priority' => '0.9'
        );

        $image_data = faciro_get_featured_image_data( $post->ID );
        if ( $image_data ) {
            $url_data['images'][] = $image_data;
        }

        $urls[] = $url_data;
    }

    return $urls;
}

/**
 * Obtém URLs de taxonomias
 */
function faciro_get_taxonomy_urls( $taxonomy, $page = 1 ) {
    $per_page = 200;
    $offset = ( $page - 1 ) * $per_page;

    $terms = get_terms( array(
        'taxonomy' => $taxonomy,
        'hide_empty' => true,
        'number' => $per_page,
        'offset' => $offset,
        'cache_domain' => 'not-cached', 
        'update_term_meta_cache' => false,
    ) );

    if ( is_wp_error( $terms ) ) {
        return array();
    }

    $urls = array();
    foreach ( $terms as $term ) {
        $urls[] = array(
            'loc' => get_term_link( $term ),
            // CORREÇÃO: Usando gmdate para garantir UTC e conformidade.
            'lastmod' => gmdate( 'c' ),
            'priority' => '0.5'
        );
    }

    return $urls;
}

/**
 * Obtém data de modificação mais recente
 */
function faciro_get_last_modified( $post_type ) {
    $posts = get_posts( array(
        'post_type' => $post_type,
        'post_status' => 'publish',
        'numberposts' => 1,
        'orderby' => 'modified',
        'order' => 'DESC',
        'cache_results' => false, 
        'update_post_term_cache' => false,
        'update_post_meta_cache' => false,
    ) );

    if ( ! empty( $posts ) ) {
        // CORREÇÃO: Usando gmdate para garantir UTC e conformidade.
        return gmdate( 'c', strtotime( $posts[0]->post_modified ) );
    }

    // CORREÇÃO: Usando gmdate para garantir UTC e conformidade.
    return gmdate( 'c' );
}


// --- Funções de Flush de Rewrite Rules (Otimizadas) ---

// Flush rewrite rules quando sitemap for ativado/desativado
add_action( 'update_option_faciro_sitemap_enabled', function( $old_value, $new_value ) {
    if ( $old_value !== $new_value ) {
        flush_rewrite_rules();
    }
}, 10, 2 );

// Função auxiliar para flush em eventos de plugin
$flush_plugins_cb = function( $plugin ) {
    if ( strpos( $plugin, 'facilitated-routines' ) !== false ) {
        flush_rewrite_rules();
    }
};
add_action( 'activated_plugin', $flush_plugins_cb );
add_action( 'deactivated_plugin', $flush_plugins_cb );

// Flush automático na atualização do plugin
add_action( 'upgrader_process_complete', function( $upgrader_object, $options ) {
    if ( $options['action'] === 'update' && $options['type'] === 'plugin' ) {
        if ( isset( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
            foreach ( $options['plugins'] as $plugin ) {
                if ( strpos( $plugin, 'facilitated-routines' ) !== false ) {
                    flush_rewrite_rules();
                    break;
                }
            }
        }
    }
}, 10, 2 );

// Flush automático quando qualquer opção de sitemap é alterada
add_action( 'update_option', function( $option_name, $old_value, $new_value ) {
    if ( strpos( $option_name, 'faciro_sitemap_' ) === 0 ) {
        if ( $old_value !== $new_value ) {
        flush_rewrite_rules();
        }
    }
}, 10, 3 );


// O flush de rewrite rules é feito automaticamente quando as opções de sitemap são alteradas
// Ver linhas 637-671 onde os hooks de update_option fazem flush automático
// Não é mais necessário exibir avisos ou botões manuais