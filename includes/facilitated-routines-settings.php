<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Renderiza a página de configurações do plugin
 * Arquivo separado para melhor organização
 */
function faciro_render_settings_page(){
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // Adicionar headers para prevenir cache
    faciro_add_no_cache_headers();
    ?>
    <div class="wrap">
        <h1>
            <?php echo esc_html__( 'Settings', 'facilitated-routines' ); ?>
            <span style="display: block; font-size: 16px; font-weight: 400; margin-top: 8px; opacity: 0.9;">
                <?php echo esc_html__( 'Configure plugin options and settings', 'facilitated-routines' ); ?>
            </span>
        </h1>
        
        <div style="margin-bottom: 20px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines' ) ); ?>" class="button button-secondary">
                ← <?php echo esc_html__( 'Back to Main Page', 'facilitated-routines' ); ?>
            </a>
        </div>
        
        <div class="fr-tabs-wrapper">
            <!-- Tabs Navigation -->
            <h2 class="nav-tab-wrapper">
                <a href="#" class="nav-tab nav-tab-active" data-tab="general-settings">
                    <?php echo esc_html__( 'General Settings', 'facilitated-routines' ); ?>
                </a>
                <a href="#" class="nav-tab" data-tab="sitemap">
                    <?php echo esc_html__( 'Sitemap', 'facilitated-routines' ); ?>
                </a>
                <a href="#" class="nav-tab" data-tab="technical-seo">
                    <?php echo esc_html__( 'Technical SEO', 'facilitated-routines' ); ?>
                </a>
                <a href="#" class="nav-tab" data-tab="image-settings">
                    <?php echo esc_html__( 'Image settings', 'facilitated-routines' ); ?>
                </a>
                <a href="#" class="nav-tab" data-tab="performance-security">
                    <?php echo esc_html__( 'Performance and security', 'facilitated-routines' ); ?>
                </a>
            </h2>
            
            <!-- General Settings Tab -->
            <div class="fr-tab-content" id="general-settings-tab">
                <div class="fr-panel">
                    
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'ads.txt', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="ads-txt">+</button>
                </div>
                <div class="fr-section-content minimized" id="ads-txt-content">
                    <p><?php echo esc_html__( 'Create or edit the ads.txt file for your website. This file helps advertisers verify authorized digital sellers for your website.', 'facilitated-routines' ); ?></p>
                <form id="ads-form" method="post" action="">
                    <?php wp_nonce_field( 'faciro_ads_save', 'faciro_ads_nonce' ); ?>
                    <div style="margin-bottom: 20px;">
                        <textarea 
                            id="file-content" 
                            name="file_content" 
                            rows="10" 
                            style="width: 100%; font-family: monospace; font-size: 14px; padding: 15px; border: 1px solid #ddd; border-radius: 8px; resize: vertical;"
                            placeholder="<?php esc_attr_e( 'Enter ads.txt content here...', 'facilitated-routines' ); ?>"
                        ><?php 
                        $ads_content = function_exists( 'faciro_get_ads_content' ) ? faciro_get_ads_content() : '';
                        echo esc_textarea( $ads_content ); 
                        ?></textarea>
                    </div>
                    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                        <button type="submit" name="save_ads" class="button button-primary">
                            <?php echo esc_html__( 'Save', 'facilitated-routines' ); ?>
                        </button>
                        <button type="submit" name="clear_ads" class="button button-secondary">
                            <?php echo esc_html__( 'Clear', 'facilitated-routines' ); ?>
                        </button>
                    </div>
                </form>
                
                <?php
                // Processar formulário ads.txt
                if ( isset( $_POST['save_ads'] ) || isset( $_POST['clear_ads'] ) ) {
                    if ( isset( $_POST['faciro_ads_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['faciro_ads_nonce'] ) ), 'faciro_ads_save' ) ) {
                        if ( current_user_can( 'manage_options' ) ) {
                            if ( isset( $_POST['clear_ads'] ) ) {
                                // Limpar conteúdo
                                $content = '';
                                
                                // Criar/atualizar arquivo ads.txt na raiz
                                if ( function_exists( 'faciro_create_ads_txt' ) && faciro_create_ads_txt( $content ) ) {
                                    echo '<div class="notice notice-success"><p>' . esc_html__( 'ads.txt cleared successfully.', 'facilitated-routines' ) . '</p></div>';
                                    // Atualizar textarea sem reload
                                    echo '<script>document.getElementById("file-content").value = "";</script>';
                                } else {
                                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Error clearing ads.txt file.', 'facilitated-routines' ) . '</p></div>';
                                }
                            } else {
                                // Salvar conteúdo personalizado
                                $content = isset( $_POST['file_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['file_content'] ) ) : '';
                                
                                // Criar/atualizar arquivo ads.txt na raiz
                                if ( function_exists( 'faciro_create_ads_txt' ) && faciro_create_ads_txt( $content ) ) {
                                    echo '<div class="notice notice-success"><p>' . esc_html__( 'ads.txt saved successfully.', 'facilitated-routines' ) . '</p></div>';
                                    // Atualizar textarea sem reload
                                    echo '<script>document.getElementById("file-content").value = ' . json_encode( $content ) . ';</script>';
                                } else {
                                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Error saving ads.txt file.', 'facilitated-routines' ) . '</p></div>';
                                }
                            }
                        }
                    }
                }
                ?>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'robots.txt', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="robots-txt">+</button>
                </div>
                <div class="fr-section-content minimized" id="robots-txt-content">
                    <p><?php echo esc_html__( 'Create or edit the robots.txt file for your website. This file tells search engines how to crawl your site.', 'facilitated-routines' ); ?></p>
                <form id="robots-form" method="post" action="">
                    <?php wp_nonce_field( 'faciro_robots_save', 'faciro_robots_nonce' ); ?>
                    <div style="margin-bottom: 20px;">
                        <textarea 
                            id="robots-content" 
                            name="robots_content" 
                            rows="10" 
                            style="width: 100%; font-family: monospace; font-size: 14px; padding: 15px; border: 1px solid #ddd; border-radius: 8px; resize: vertical;"
                            placeholder="<?php esc_attr_e( 'Enter robots.txt content here...', 'facilitated-routines' ); ?>"
                        ><?php echo esc_textarea( faciro_get_robots_content() ); ?></textarea>
                    </div>
                    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                        <button type="submit" name="save_robots" class="button button-primary">
                            <?php echo esc_html__( 'Save', 'facilitated-routines' ); ?>
                        </button>
                        <button type="submit" name="default_robots" class="button button-secondary">
                            <?php echo esc_html__( 'Default', 'facilitated-routines' ); ?>
                        </button>
                    </div>
                </form>
                
                <?php
                // Processar formulário
                if ( isset( $_POST['save_robots'] ) || isset( $_POST['default_robots'] ) ) {
                    if ( isset( $_POST['faciro_robots_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['faciro_robots_nonce'] ) ), 'faciro_robots_save' ) ) {
                        if ( current_user_can( 'manage_options' ) ) {
                            if ( isset( $_POST['default_robots'] ) ) {
                                // Conteúdo padrão
                                $default_content = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: " . home_url( '/sitemap-index.xml' );
                                
                                // Criar/atualizar arquivo robots.txt na raiz
                                if ( faciro_create_robots_txt( $default_content ) ) {
                                    echo '<div class="notice notice-success"><p>' . esc_html__( 'robots.txt created with default content.', 'facilitated-routines' ) . '</p></div>';
                                    // Atualizar textarea sem reload
                                    echo '<script>document.getElementById("robots-content").value = ' . json_encode( $default_content ) . ';</script>';
                                } else {
                                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Error creating robots.txt file.', 'facilitated-routines' ) . '</p></div>';
                                }
                            } else {
                                // Salvar conteúdo personalizado
                                $content = isset( $_POST['robots_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['robots_content'] ) ) : '';
                                
                                // Criar/atualizar arquivo robots.txt na raiz
                                if ( faciro_create_robots_txt( $content ) ) {
                                    echo '<div class="notice notice-success"><p>' . esc_html__( 'robots.txt saved successfully.', 'facilitated-routines' ) . '</p></div>';
                                    // Atualizar textarea sem reload
                                    echo '<script>document.getElementById("robots-content").value = ' . json_encode( $content ) . ';</script>';
                                } else {
                                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Error saving robots.txt file.', 'facilitated-routines' ) . '</p></div>';
                                }
                            }
                        }
                    }
                }
                ?>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'llms.txt', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="llms-txt">+</button>
                </div>
                <div class="fr-section-content minimized" id="llms-txt-content">
                    <p><?php echo esc_html__( 'Create or edit the llms.txt file for your website. This file provides information about your site for AI models and language learning systems.', 'facilitated-routines' ); ?></p>
                <form id="llms-form" method="post" action="">
                    <?php wp_nonce_field( 'faciro_llms_save', 'faciro_llms_nonce' ); ?>
                    <div style="margin-bottom: 20px;">
                        <textarea 
                            id="llms-content" 
                            name="llms_content" 
                            rows="15" 
                            style="width: 100%; font-family: monospace; font-size: 14px; padding: 15px; border: 1px solid #ddd; border-radius: 8px; resize: vertical;"
                            placeholder="<?php esc_attr_e( 'Enter llms.txt content here...', 'facilitated-routines' ); ?>"
                        ><?php echo esc_textarea( faciro_get_llms_content() ); ?></textarea>
                    </div>
                    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                        <button type="submit" name="save_llms" class="button button-primary">
                            <?php echo esc_html__( 'Save', 'facilitated-routines' ); ?>
                        </button>
                        <button type="submit" name="default_llms" class="button button-secondary">
                            <?php echo esc_html__( 'Default', 'facilitated-routines' ); ?>
                        </button>
                    </div>
                </form>
                
                <?php
                // Processar formulário llms.txt
                if ( isset( $_POST['save_llms'] ) || isset( $_POST['default_llms'] ) ) {
                    if ( isset( $_POST['faciro_llms_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['faciro_llms_nonce'] ) ), 'faciro_llms_save' ) ) {
                        if ( current_user_can( 'manage_options' ) ) {
                            if ( isset( $_POST['default_llms'] ) ) {
                                // Conteúdo padrão do llms.txt
                                $site_name = get_bloginfo( 'name' );
                                $site_description = get_bloginfo( 'description' );

                                // Normalizar codificação UTF-8
                                $site_name = mb_convert_encoding( $site_name, 'UTF-8', 'auto' );
                                $site_description = mb_convert_encoding( $site_description, 'UTF-8', 'auto' );

                                // Se não houver descrição, usar uma padrão
                                if ( empty( $site_description ) ) {
                                    $site_description = 'Portal de informações úteis para o dia a dia das pessoas';
                                }

                                $default_content = "# {$site_name}: {$site_description}\n\n";
                                
                                // Adicionar posts recentes
                                $recent_posts = get_posts( array(
                                    'numberposts' => 50,
                                    'post_status' => 'publish',
                                    'orderby' => 'date',
                                    'order' => 'DESC'
                                ) );
                                
                                if ( ! empty( $recent_posts ) ) {
                                    $default_content .= "## Posts\n";
                                    foreach ( $recent_posts as $post ) {
                                        $excerpt = $post->post_excerpt ?: wp_trim_words( wp_strip_all_tags( $post->post_content ), 20 );
                                        $excerpt = html_entity_decode( $excerpt, ENT_QUOTES, 'UTF-8' );
                                        $excerpt = mb_convert_encoding( $excerpt, 'UTF-8', 'auto' );
                                        $post_url = get_permalink( $post->ID );
                                        $post_title = html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' );
                                        $post_title = mb_convert_encoding( $post_title, 'UTF-8', 'auto' );
                                        $default_content .= "- [{$post_title}]({$post_url}): {$excerpt}\n";
                                    }
                                    $default_content .= "\n";
                                }
                                
                                // Adicionar páginas
                                $pages = get_posts( array(
                                    'post_type' => 'page',
                                    'numberposts' => -1,
                                    'post_status' => 'publish',
                                    'orderby' => 'title',
                                    'order' => 'ASC'
                                ) );
                                
                                if ( ! empty( $pages ) ) {
                                    $default_content .= "## Páginas\n";
                                    foreach ( $pages as $page ) {
                                        $excerpt = $page->post_excerpt ?: wp_trim_words( wp_strip_all_tags( $page->post_content ), 15 );
                                        $excerpt = html_entity_decode( $excerpt, ENT_QUOTES, 'UTF-8' );
                                        $excerpt = mb_convert_encoding( $excerpt, 'UTF-8', 'auto' );
                                        $page_url = get_permalink( $page->ID );
                                        $page_title = html_entity_decode( $page->post_title, ENT_QUOTES, 'UTF-8' );
                                        $page_title = mb_convert_encoding( $page_title, 'UTF-8', 'auto' );
                                        if ( $excerpt ) {
                                            $default_content .= "- [{$page_title}]({$page_url}): {$excerpt}\n";
                                        } else {
                                            $default_content .= "- [{$page_title}]({$page_url})\n";
                                        }
                                    }
                                }
                                
                                // Criar/atualizar arquivo llms.txt na raiz
                                if ( faciro_create_llms_txt( $default_content ) ) {
                                    echo '<div class="notice notice-success"><p>' . esc_html__( 'llms.txt created with default content.', 'facilitated-routines' ) . '</p></div>';
                                    // Atualizar textarea sem reload
                                    echo '<script>document.getElementById("llms-content").value = ' . json_encode( $default_content ) . ';</script>';
                                } else {
                                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Error creating llms.txt file.', 'facilitated-routines' ) . '</p></div>';
                                }
                            } else {
                                // Salvar conteúdo personalizado
                                $content = isset( $_POST['llms_content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['llms_content'] ) ) : '';
                                
                                // Criar/atualizar arquivo llms.txt na raiz
                                if ( faciro_create_llms_txt( $content ) ) {
                                    echo '<div class="notice notice-success"><p>' . esc_html__( 'llms.txt saved successfully.', 'facilitated-routines' ) . '</p></div>';
                                    // Atualizar textarea sem reload
                                    echo '<script>document.getElementById("llms-content").value = ' . json_encode( $content ) . ';</script>';
                                } else {
                                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Error saving llms.txt file.', 'facilitated-routines' ) . '</p></div>';
                                }
                            }
                        }
                    }
                }
                ?>
                </div>
                    </div>
                </div>
            </div><!-- End General Settings Tab -->
            
            <!-- Sitemap Tab -->
            <div class="fr-tab-content" id="sitemap-tab">
                <div class="fr-panel">
                    <div class="fr-card">
                        <div class="fr-section-header">
                            <h2><?php echo esc_html__( 'Sitemaps', 'facilitated-routines' ); ?></h2>
                        </div>
                        <div class="fr-section-content" id="sitemaps-content">
                            <p><?php echo esc_html__( 'Generate XML sitemaps for better SEO. Configure which content types to include and enable automatic updates.', 'facilitated-routines' ); ?></p>
                            <form method="post" action="options.php">
                                <?php settings_fields( 'faciro_settings_sitemap' ); ?>
                                <div class="fr-grid">
                                    <label>
                                        <input type="hidden" name="faciro_sitemap_enabled" value="0">
                                        <input type="checkbox" name="faciro_sitemap_enabled" id="faciro_sitemap_enabled" value="1" <?php checked(1,(int)get_option('faciro_sitemap_enabled',0)); ?> />
                                        <div>
                                            <strong><?php esc_html_e('Enable sitemaps','facilitated-routines'); ?></strong>
                                            <br><small><?php esc_html_e('Enables the generation of XML sitemaps.','facilitated-routines'); ?></small>
                                        </div>
                                    </label>
                                    <label>
                                        <input type="hidden" name="faciro_sitemap_posts" value="0">
                                        <input type="checkbox" name="faciro_sitemap_posts" value="1" <?php checked(1,(int)get_option('faciro_sitemap_posts',1)); ?> />
                                        <div>
                                            <strong><?php esc_html_e('Include posts','facilitated-routines'); ?></strong>
                                            <br><small><?php esc_html_e('Generate sitemap for blog posts.','facilitated-routines'); ?></small>
                                        </div>
                                    </label>
                                    <label>
                                        <input type="hidden" name="faciro_sitemap_pages" value="0">
                                        <input type="checkbox" name="faciro_sitemap_pages" value="1" <?php checked(1,(int)get_option('faciro_sitemap_pages',1)); ?> />
                                        <div>
                                            <strong><?php esc_html_e('Include pages','facilitated-routines'); ?></strong>
                                            <br><small><?php esc_html_e('Generate sitemap for static pages.','facilitated-routines'); ?></small>
                                        </div>
                                    </label>
                                    <label>
                                        <input type="hidden" name="faciro_sitemap_authors" value="0">
                                        <input type="checkbox" name="faciro_sitemap_authors" value="1" <?php checked(1,(int)get_option('faciro_sitemap_authors',1)); ?> />
                                        <div>
                                            <strong><?php esc_html_e('Include authors','facilitated-routines'); ?></strong>
                                            <br><small><?php esc_html_e('Generate sitemap for author pages.','facilitated-routines'); ?></small>
                                        </div>
                                    </label>
                                    <label>
                                        <input type="hidden" name="faciro_sitemap_news" value="0">
                                        <input type="checkbox" name="faciro_sitemap_news" value="1" <?php checked(1,(int)get_option('faciro_sitemap_news',1)); ?> />
                                        <div>
                                            <strong><?php esc_html_e('Include news sitemap','facilitated-routines'); ?></strong>
                                            <br><small><?php esc_html_e('Generate news sitemap for recent posts (last 2 days).','facilitated-routines'); ?></small>
                                        </div>
                                    </label>
                                    <?php
                                    // Obter todos os custom post types ativos
                                    $custom_post_types = get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' );
                                    foreach ( $custom_post_types as $post_type ) {
                                        $option_name = 'faciro_sitemap_' . $post_type->name;
                                        $label = $post_type->labels->name;
                                        /* translators: %s: Custom post type name */
                                        $description = sprintf( __( 'Generate sitemap for %s.', 'facilitated-routines' ), strtolower( $label ) );
                                        ?>
                                        <label>
                                            <input type="hidden" name="<?php echo esc_attr( $option_name ); ?>" value="0">
                                            <input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>" value="1" <?php checked(1,(int)get_option($option_name,1)); ?> />
                                            <div>
                                                <?php /* translators: %s: Custom post type name */ ?>
                                                <strong><?php echo esc_html( sprintf( __( 'Include %s', 'facilitated-routines' ), strtolower( $label ) ) ); ?></strong>
                                                <br><small><?php echo esc_html( $description ); ?></small>
                                            </div>
                                        </label>
                                        <?php
                                    }
                                    
                                    // Obter todas as taxonomias ativas
                                    $taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
                                    foreach ( $taxonomies as $taxonomy ) {
                                        $option_name = 'faciro_sitemap_' . $taxonomy->name;
                                        $label = $taxonomy->labels->name;
                                        /* translators: %s: Taxonomy name */
                                        $description = sprintf( __( 'Generate sitemap for %s.', 'facilitated-routines' ), strtolower( $label ) );
                                        ?>
                                        <label>
                                            <input type="hidden" name="<?php echo esc_attr( $option_name ); ?>" value="0">
                                            <input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>" value="1" <?php checked(1,(int)get_option($option_name,1)); ?> />
                                            <div>
                                                <?php /* translators: %s: Taxonomy name */ ?>
                                                <strong><?php echo esc_html( sprintf( __( 'Include %s', 'facilitated-routines' ), strtolower( $label ) ) ); ?></strong>
                                                <br><small><?php echo esc_html( $description ); ?></small>
                                            </div>
                                        </label>
                                        <?php
                                    }
                                    ?>
                                </div>
                                <?php submit_button( esc_html__( 'Save sitemap settings', 'facilitated-routines' ) ); ?>
                            </form>
                        </div>
                    </div>
                </div>
            </div><!-- End Sitemap Tab -->
            
            <!-- Technical SEO Tab -->
            <div class="fr-tab-content" id="technical-seo-tab">
                <div class="fr-panel">
                    <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Technical SEO', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Automatically improve your website SEO by adding missing attributes to images and links.', 'facilitated-routines' ); ?></p>
                    <form method="post" action="options.php">
                        <?php settings_fields( 'faciro_settings_seo' ); ?>
                        <div class="fr-grid">
                            <label>
                                <input type="hidden" name="faciro_seo_alt_title_images" value="0">
                                <input type="checkbox" name="faciro_seo_alt_title_images" value="1" <?php checked(1,(int)get_option('faciro_seo_alt_title_images',0)); ?> />
                                <div>
                                    <strong><?php esc_html_e('Alt & title to images','facilitated-routines'); ?></strong>
                                    <br><small><?php esc_html_e('Automatically adds alt and title attributes to all images in front-end, unless they already have them.','facilitated-routines'); ?></small>
                                </div>
                            </label>
                            <label>
                                <input type="hidden" name="faciro_seo_title_links" value="0">
                                <input type="checkbox" name="faciro_seo_title_links" value="1" <?php checked(1,(int)get_option('faciro_seo_title_links',0)); ?> />
                                <div>
                                    <strong><?php esc_html_e('Title to links','facilitated-routines'); ?></strong>
                                    <br><small><?php esc_html_e('Automatically adds title attributes to all links in front-end, unless they already have them.','facilitated-routines'); ?></small>
                                </div>
                            </label>
                            <label>
                                <input type="hidden" name="faciro_seo_noreferrer_external" value="0">
                                <input type="checkbox" name="faciro_seo_noreferrer_external" value="1" <?php checked(1,(int)get_option('faciro_seo_noreferrer_external',0)); ?> />
                                <div>
                                    <strong><?php esc_html_e('"noreferrer noopener external" to external links','facilitated-routines'); ?></strong>
                                    <br><small><?php esc_html_e('Automatically adds rel="noreferrer noopener external" to all external links in front-end, unless they already have it.','facilitated-routines'); ?></small>
                                </div>
                            </label>
                            <label>
                                <input type="hidden" name="faciro_seo_nofollow_external" value="0">
                                <input type="checkbox" name="faciro_seo_nofollow_external" value="1" <?php checked(1,(int)get_option('faciro_seo_nofollow_external',0)); ?> />
                                <div>
                                    <strong><?php esc_html_e('"nofollow" to external links','facilitated-routines'); ?></strong>
                                    <br><small><?php esc_html_e('Automatically adds rel="nofollow" to all external links in front-end, unless they already have it.','facilitated-routines'); ?></small>
                                </div>
                            </label>
                            <label>
                                <input type="hidden" name="faciro_seo_external_new_tabs" value="0">
                                <input type="checkbox" name="faciro_seo_external_new_tabs" value="1" <?php checked(1,(int)get_option('faciro_seo_external_new_tabs',0)); ?> />
                                <div>
                                    <strong><?php esc_html_e('External links in new tabs','facilitated-routines'); ?></strong>
                                    <br><small><?php esc_html_e('Automatically opens external links in new tabs by adding target="_blank", unless they already have it.','facilitated-routines'); ?></small>
                                </div>
                            </label>
                        </div>
                        <?php submit_button( esc_html__( 'Save Technical SEO settings', 'facilitated-routines' ) ); ?>
                    </form>
                </div>
                    </div>
                </div>
            </div><!-- End Technical SEO Tab -->
            
            <!-- Image settings Tab -->
            <div class="fr-tab-content" id="image-settings-tab">
                <div class="fr-panel">
                    <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Image settings', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Configure how the plugin manages your images for better performance and SEO.', 'facilitated-routines' ); ?></p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'faciro_settings' ); ?>
                    <div class="fr-grid">
                        <label>
                            <input type="hidden" name="faciro_rename_on_upload" value="0">
                            <input type="checkbox" name="faciro_rename_on_upload" value="1" <?php checked(1,(int)get_option('faciro_rename_on_upload',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('SEO friendly images','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Renames the image file to the post title slug.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_create_thumbs" value="0">
                            <input type="checkbox" name="faciro_create_thumbs" value="1" <?php checked(1,(int)get_option('faciro_create_thumbs',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Generate all thumbnails on demand','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Generates all sizes when requested.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_enable_optimize" value="0">
                            <input type="checkbox" name="faciro_enable_optimize" value="1" <?php checked(1,(int)get_option('faciro_enable_optimize',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Optimize all images on demand','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Optimize all images when image is requested.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_enable_webp" value="0">
                            <input type="checkbox" name="faciro_enable_webp" value="1" <?php checked(1,(int)get_option('faciro_enable_webp',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Create .webp version for original and sizes when possible.','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Generates WebP files from JPG and PNG whenever possible.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_fill_image_title" value="0">
                            <input type="checkbox" name="faciro_fill_image_title" value="1" <?php checked(1,(int)get_option('faciro_fill_image_title',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Fill image title','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Automatically fills the image title with the post title when renaming images.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_fill_image_description" value="0">
                            <input type="checkbox" name="faciro_fill_image_description" value="1" <?php checked(1,(int)get_option('faciro_fill_image_description',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Fill image description','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Automatically fills the image description with the post title when renaming images.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_fill_image_caption" value="0">
                            <input type="checkbox" name="faciro_fill_image_caption" value="1" <?php checked(1,(int)get_option('faciro_fill_image_caption',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Fill image caption','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Automatically fills the image caption with the post excerpt or the first words of the content.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_remove_metadata" value="0">
                            <input type="checkbox" name="faciro_remove_metadata" value="1" <?php checked(1,(int)get_option('faciro_remove_metadata',0)); ?> />
                            <div>
                                <strong><?php esc_html_e('Remove metadata','facilitated-routines'); ?></strong>
                                <br><small><?php esc_html_e('Removes EXIF and other metadata from images during upload and bulk rename operations.','facilitated-routines'); ?></small>
                            </div>
                        </label>
                    </div>
                    <?php submit_button( esc_html__( 'Save settings', 'facilitated-routines' ) ); ?>
                </form>
                </div>
                    </div>
                </div>
            </div><!-- End Image settings Tab -->
            
            <!-- Performance and security Tab -->
            <div class="fr-tab-content" id="performance-security-tab">
                <div class="fr-panel">
                    
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Performance and security', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Optimize your WordPress performance and security with these advanced settings.', 'facilitated-routines' ); ?></p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'faciro_settings_wp' ); ?>
                    <div class="fr-grid">
                        <?php
                        $opts = array(
                            'faciro_hide_wp_version' => array( 'Hide WordPress version', 'Hides the WordPress version from the source code' ),
                            'faciro_disable_heartbeat' => array( 'Disable Heartbeat', 'Disables Heartbeat to reduce AJAX requests' ),
                            'faciro_disable_dashicons_front' => array( 'Disable Dashicons on the front end', 'Removes Dashicons from frontend for better performance' ),
                            'faciro_remove_shortlink' => array( 'Remove Shortlink', 'Removes WordPress shortlink functionality' ),
                            'faciro_disable_embed' => array( 'Disable Embed', 'Disables WordPress embed functionality' ),
                            'faciro_disable_xmlrpc' => array( 'Disable XML-RPC', 'Disables XML-RPC for enhanced security' ),
                            'faciro_remove_rsd' => array( 'Remove RSD links', 'Removes RSD (Really Simple Discovery) links' ),
                            'faciro_remove_fse_global_styles' => array( 'Remove FSE Global Styles', 'Removes Full Site Editing global styles' ),
                            'faciro_remove_emojis' => array( 'Remove emoticon scripts', 'Removes WordPress emoji scripts' ),
                            'faciro_remove_header_info' => array( 'Header cleanup', 'Cleans unnecessary header information' ),
                            'faciro_strip_version_assets' => array( 'Strip version from assets', 'Removes version from CSS and JS files' ),
                            'faciro_hide_login_errors' => array( 'Hide login errors', 'Hides login errors for enhanced security' ),
                            'faciro_disable_feeds' => array( 'Disable all RSS and Atom feeds', 'Disables all RSS and Atom feeds' ),
                            'faciro_hide_admin_bar' => array( 'Hide admin bar on the front end', 'Hides admin bar on the frontend' ),
                            'faciro_prevent_multisite_signup' => array( 'Prevent multisite signup page', 'Prevents multisite signup page' ),
                            'faciro_remove_x_pingback' => array( 'Remove X-Pingback header', 'Removes X-Pingback header' ),
                            'faciro_disable_rankmath_sitemap_cache' => array( 'Disable Rank Math sitemap cache', 'Disables Rank Math sitemap cache' ),
                        );
                        foreach ( $opts as $k => $data ) {
                            $label = is_array($data) ? $data[0] : $data;
                            $description = is_array($data) ? $data[1] : '';
                            echo '<label>';
                            echo '<input type="hidden" name="'.esc_attr($k).'" value="0">';
                            echo '<input type="checkbox" name="'.esc_attr($k).'" value="1" '.checked(1,(int)get_option($k,1),false).' />';
                            echo '<div>';
                            echo '<strong>'.esc_html($label).'</strong>';
                            if($description) echo '<br><small>'.esc_html($description).'</small>';
                            echo '</div>';
                            echo '</label>';
                        }
                        ?>
                    </div>
                    <?php submit_button( esc_html__( 'Save settings', 'facilitated-routines' ) ); ?>
                </form>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Security settings', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Protect your WordPress with these advanced security settings.', 'facilitated-routines' ); ?> <strong><?php echo esc_html__( 'Warning:', 'facilitated-routines' ); ?></strong> <?php echo esc_html__( 'Some options may affect site functionality.', 'facilitated-routines' ); ?></p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'faciro_settings_sec' ); ?>
                    <div class="fr-grid">
                        <label>
                            <input type="hidden" name="faciro_sec_uploads_htaccess" value="0">
                            <input type="checkbox" name="faciro_sec_uploads_htaccess" value="1" <?php checked(1,(int)get_option('faciro_sec_uploads_htaccess',0)); ?> />
                            <div>
                                <strong><?php echo esc_html__( 'Create .htaccess in uploads directory', 'facilitated-routines' ); ?></strong>
                                <br><small><?php echo esc_html__( 'Creates .htaccess file in uploads folder to block script execution', 'facilitated-routines' ); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_sec_wpcontent_htaccess" value="0">
                            <input type="checkbox" name="faciro_sec_wpcontent_htaccess" value="1" <?php checked(1,(int)get_option('faciro_sec_wpcontent_htaccess',0)); ?> />
                            <div>
                                <strong><?php echo esc_html__( 'Create .htaccess in wp-content directory', 'facilitated-routines' ); ?></strong>
                                <br><small><?php echo esc_html__( 'Creates .htaccess file in wp-content folder for enhanced security', 'facilitated-routines' ); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_sec_wpincludes_htaccess" value="0">
                            <input type="checkbox" name="faciro_sec_wpincludes_htaccess" value="1" <?php checked(1,(int)get_option('faciro_sec_wpincludes_htaccess',0)); ?> />
                            <div>
                                <strong><?php echo esc_html__( 'Create .htaccess in wp-includes directory', 'facilitated-routines' ); ?></strong>
                                <br><small><?php echo esc_html__( 'Creates .htaccess file in wp-includes folder for additional protection', 'facilitated-routines' ); ?></small>
                            </div>
                        </label>
                        <label>
                            <input type="hidden" name="faciro_sec_remove_readme" value="0">
                            <input type="checkbox" name="faciro_sec_remove_readme" value="1" <?php checked(1,(int)get_option('faciro_sec_remove_readme',0)); ?> />
                            <div>
                                <strong><?php echo esc_html__( 'Remove WordPress README file', 'facilitated-routines' ); ?></strong>
                                <br><small><?php echo esc_html__( 'Removes README.html file that may expose WordPress version', 'facilitated-routines'); ?></small>
                            </div>
                        </label>
                    </div>
                    <?php submit_button( esc_html__( 'Save security settings', 'facilitated-routines' ) ); ?>
                </form>
                </div>
            </div>
            
                </div>
            </div><!-- End Performance and security Tab -->
        
            
        </div><!-- End fr-tabs-wrapper -->
        
    </div><!-- End wrap -->
    
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        'use strict';
        
        // Tab switching function
        function switchTab(tabId) {
            // Remove active class from all tabs
            $('.fr-tabs-wrapper .fr-tab-content').removeClass('fr-tab-active');
            
            // Add active class to target tab
            $('#' + tabId + '-tab').addClass('fr-tab-active');
        }
        
        // Initialize - show first tab
        switchTab('general-settings');
        
        // Tab click handler
        $('.fr-tabs-wrapper .nav-tab').on('click', function(e) {
            e.preventDefault();
            
            var tabId = $(this).attr('data-tab');
            
            // Update active state on nav tabs
            $('.fr-tabs-wrapper .nav-tab').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');
            
            // Switch to selected tab
            switchTab(tabId);
            
            return false;
        });
    });
    </script>
<?php }
