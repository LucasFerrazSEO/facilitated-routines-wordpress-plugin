<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Adiciona headers para prevenir cache nas páginas do plugin
 * Garante que as atualizações do plugin sejam sempre refletidas imediatamente
 * 
 * Esta função é chamada em:
 * 1. Todas as funções de renderização de páginas do plugin
 * 2. Hook admin_init para páginas do plugin
 * 3. Hook wp_ajax_faciro_ para requisições AJAX do plugin
 * 
 * Headers aplicados:
 * - Cache-Control: no-cache, no-store, must-revalidate, max-age=0
 * - Pragma: no-cache
 * - Expires: 0
 * - Vary: *
 * - Last-Modified: timestamp atual
 * - ETag: hash único baseado no tempo e versão do plugin
 * - X-Accel-Expires: 0 (para Nginx)
 * - X-Cache-Control: no-cache (para proxies)
 */
function faciro_add_no_cache_headers() {
    if ( headers_sent() ) { return; }
    
    // Prevenir cache do navegador
    header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
    header( 'Pragma: no-cache' );
    header( 'Expires: 0' );
    
    // Prevenir cache de proxy/CDN
    header( 'Vary: *' );
    header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s' ) . ' GMT' );
    header( 'ETag: "' . md5( time() . FACIRO_VERSION ) . '"' );
    
    // Headers adicionais para garantir que não há cache
    header( 'X-Accel-Expires: 0' );
    header( 'X-Cache-Control: no-cache' );
}

// Hook para garantir que todas as páginas do plugin tenham headers anti-cache
add_action( 'admin_init', function() {
    // Verificar se estamos em uma página do plugin
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No nonce needed for page detection
    if ( isset( $_GET['page'] ) ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No nonce needed for page detection
        $page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
        if ( strpos( $page, 'facilitated-routines' ) === 0 ) {
            // Adicionar headers anti-cache para todas as páginas do plugin
            faciro_add_no_cache_headers();
        }
    }
}, 1 ); // Prioridade alta para garantir que seja executado antes de outros hooks

// Hook para garantir que requisições AJAX do plugin também tenham headers anti-cache
add_action( 'wp_ajax_faciro_', function() {
    faciro_add_no_cache_headers();
}, 1 );

add_action( 'admin_menu', function(){
    
    // 1. Menu principal (Top-Level Menu)
    // O menu principal é criado com o 'menu_title' vazio ('') para não ser listado novamente como submenu.
    add_menu_page(
        __( 'Facilitated Routines', 'facilitated-routines' ), // page_title (Título que aparece na aba do navegador)
        __( 'Facilitated Routines', 'facilitated-routines' ), // menu_title (Título que aparece no menu lateral)
        'manage_options',
        'facilitated-routines',
        'faciro_render_main_page',
        'dashicons-cloud-saved',
        30
    );
    
    // 2. Primeiro Submenu - PÁGINA PRINCIPAL DUPLICADA (Para que o clique no menu principal leve à página)
    // Este submenu tem o mesmo slug e função de callback do menu principal.
    // É ESSENCIAL para evitar que o título 'Facilitated Routines' apareça na lista de submenus.
    add_submenu_page(
        'facilitated-routines', // parent_slug
        __( 'Facilitated Routines', 'facilitated-routines' ), // page_title (Pode ser o nome completo para o title da página)
        '', // menu_title (Título vazio para que ele não apareça como um item extra na lista de submenus)
        'manage_options',
        'facilitated-routines', // menu_slug (O mesmo do menu principal)
        'faciro_render_main_page' // function (A mesma do menu principal)
    );
    
    // 3. Submenus restantes - Apenas com o nome do submenu.
    
    // Submenu - IA Track
    add_submenu_page(
        'facilitated-routines',
        __( 'IA Track', 'facilitated-routines' ),
        __( 'IA Track', 'facilitated-routines' ), // Apenas o nome do submenu
        'manage_options',
        'facilitated-routines-ia-track',
        'faciro_render_ia_track_page'
    );
    
    // Submenu - Links
    add_submenu_page(
        'facilitated-routines',
        __( 'Links', 'facilitated-routines' ),
        __( 'Links', 'facilitated-routines' ), // Apenas o nome do submenu
        'manage_options',
        'facilitated-routines-links',
        'faciro_render_broken_links_page'
    );
    
    // Submenu - 404 Monitor
    add_submenu_page(
        'facilitated-routines',
        __( '404 Monitor', 'facilitated-routines' ),
        __( '404 Monitor', 'facilitated-routines' ), // Apenas o nome do submenu
        'manage_options',
        'facilitated-routines-404-monitor',
        'faciro_render_404_monitor_page'
    );
    
    // Submenu - Media Tools
    add_submenu_page(
        'facilitated-routines',
        __( 'Media Tools', 'facilitated-routines' ),
        __( 'Media Tools', 'facilitated-routines' ), // Apenas o nome do submenu
        'manage_options',
        'facilitated-routines-media-tools',
        'faciro_render_media_tools_page'
    );
    
    // Submenu - Settings
    add_submenu_page(
        'facilitated-routines',
        __( 'Settings', 'facilitated-routines' ),
        __( 'Settings', 'facilitated-routines' ), // Apenas o nome do submenu
        'manage_options',
        'facilitated-routines-settings',
        'faciro_render_settings_page'
    );
} );

add_action( 'admin_init', function(){
    $sanitize = function( $v ){ return isset( $v ) ? (int) (bool) $v : 0; };
    register_setting( 'faciro_settings', 'faciro_rename_on_upload',   array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_create_thumbs',      array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_enable_optimize',    array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_enable_webp',        array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_fill_image_title', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_fill_image_description', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_fill_image_caption', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings', 'faciro_remove_metadata',    array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );

    register_setting( 'faciro_settings_wp', 'faciro_hide_wp_version', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_disable_heartbeat', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_disable_dashicons_front', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_remove_shortlink', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_disable_embed', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_disable_xmlrpc', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_remove_rsd', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_remove_fse_global_styles', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_remove_emojis', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );

    register_setting( 'faciro_settings_wp', 'faciro_remove_header_info', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_strip_version_assets', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_hide_login_errors', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_disable_feeds', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_hide_admin_bar', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_prevent_multisite_signup', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_remove_x_pingback', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_wp', 'faciro_disable_rankmath_sitemap_cache', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );

    register_setting( 'faciro_settings_sec', 'faciro_sec_uploads_htaccess', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_sec', 'faciro_sec_wpcontent_htaccess', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_sec', 'faciro_sec_wpincludes_htaccess', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_sec', 'faciro_sec_remove_readme', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );

    register_setting( 'faciro_settings_seo', 'faciro_seo_alt_title_images', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_seo', 'faciro_seo_title_links', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_seo', 'faciro_seo_noreferrer_external', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_seo', 'faciro_seo_nofollow_external', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    register_setting( 'faciro_settings_seo', 'faciro_seo_external_new_tabs', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    
    // Configurações do 404 Monitor
    register_setting( 'faciro_settings_404', 'faciro_404_monitor_enabled', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
    
    // Configurações do IA Track
    register_setting( 'faciro_settings_ia_track', 'faciro_ia_track_enabled', array( 'type'=>'boolean','default'=>0,'sanitize_callback'=>$sanitize ) );
} );

add_action( 'admin_enqueue_scripts', function( $hook ){
    if ( ! in_array( $hook, array(
        'toplevel_page_facilitated-routines',
        'facilitated-routines_page_facilitated-routines-ia-track',
        'facilitated-routines_page_facilitated-routines-links',
        'facilitated-routines_page_facilitated-routines-404-monitor',
        'facilitated-routines_page_facilitated-routines-media-tools',
        'facilitated-routines_page_facilitated-routines-settings'
    ) ) ) { return; }
    wp_register_style( 'faciro-admin', 'data:text/css,', array(), FACIRO_VERSION );
    wp_add_inline_style( 'faciro-admin', '
        /* Modern Admin Layout */
        .wrap { 
            max-width: 1200px; 
            margin: 0 auto; 
            overflow-x: hidden;
            box-sizing: border-box;
        }
        
        /* Header Styling */
        .wrap h1 { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 30px;
            margin: 20px 0 0 0;
            border-radius: 12px;
            font-size: 28px;
            font-weight: 600;
            text-align: center;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }
        
        /* Tabs Wrapper */
        .fr-tabs-wrapper {
            width: 100%;
            max-width: 100%;
        }
        
        /* Navigation Tabs */
        .nav-tab-wrapper {
            margin: 30px 0 0 0;
            border-bottom: 2px solid #e1e5e9;
            background: #f8f9fa;
            border-radius: 12px 12px 0 0;
            padding: 0;
            display: flex !important;
            overflow: visible;
            width: 100%;
        }
        
        .nav-tab {
            background: transparent;
            border: none;
            padding: 16px 24px;
            margin: 0;
            border-radius: 0;
            font-weight: 500;
            color: #6c757d;
            transition: all 0.3s ease;
            position: relative;
            min-width: 120px;
            text-align: center;
            display: inline-block;
            text-decoration: none;
            outline: none;
            cursor: pointer;
        }
        
        .nav-tab:hover {
            background: rgba(102, 126, 234, 0.1);
            color: #667eea !important;
        }
        
        .nav-tab-active,
        .nav-tab.nav-tab-active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
            color: white !important;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
            border-color: #667eea !important;
        }
        
        .nav-tab-active::after {
            content: "";
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 2px;
            background: #667eea;
        }
        
        /* Tab Content */
        .fr-tabs-wrapper .fr-tab-content {
            width: 100%;
            clear: both;
            display: none;
        }
        
        .fr-tabs-wrapper .fr-tab-content.fr-tab-active {
            display: block;
        }
        
        .fr-tabs-wrapper .fr-tab-content .fr-panel {
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }
        
        /* Panel Styling */
        .fr-panel {
            margin-top: 0;
            background: white;
            border-radius: 0 0 12px 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 30px;
            border: 1px solid #e1e5e9;
            border-top: none;
        }
        
        /* Card Styling */
        .fr-card {
            background: white;
            border: 1px solid #e1e5e9;
            padding: 24px;
            border-radius: 12px;
            margin: 20px 0;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }
        
        .fr-card:hover {
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }
        
        .fr-card h2 {
            margin: 0 0 20px 0;
            color: #2c3e50;
            font-size: 20px;
            font-weight: 600;
            border-bottom: 2px solid #f8f9fa;
            padding-bottom: 12px;
        }
        
        /* Form Styling */
        .form-table {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .form-table th {
            font-weight: 600;
            color: #495057;
            padding: 12px 16px;
            background: white;
            border-radius: 6px;
            margin-right: 16px;
            min-width: 200px;
        }
        
        .form-table td {
            padding: 12px 16px;
        }
        
        .form-table label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            color: #495057;
            cursor: pointer;
        }
        
        .form-table input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #667eea;
        }
        
        /* Button Styling */
        .button {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
        }
        
        .button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        
        .button:disabled {
            opacity: 0.6;
            transform: none;
            cursor: not-allowed;
        }
        
        .button-secondary {
            background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
            box-shadow: 0 2px 8px rgba(108, 117, 125, 0.3);
        }
        
        .button-secondary:hover {
            box-shadow: 0 4px 15px rgba(108, 117, 125, 0.4);
        }
        
        
        .fr-grid label {
            background: white;
            padding: 16px;
            border-radius: 8px;
            border: 1px solid #e1e5e9;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .fr-grid label:hover {
            border-color: #667eea;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.1);
        }
        
        /* Progress Bars */
        #fr-progress, #fr-clean-progress, #fr-find-progress, #fr-broken-progress, #fr-bfix-progress {
            display: none;
            width: 100%;
            background: #f8f9fa;
            height: 24px;
            border-radius: 12px;
            overflow: hidden;
            margin: 16px 0;
            border: 1px solid #e1e5e9;
            position: relative;
        }
        
        #fr-bar, #fr-clean-bar, #fr-find-bar, #fr-broken-bar, #fr-bfix-bar {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            transition: width 0.3s ease;
            border-radius: 12px;
        }
        
        /* Stats */
        #fr-stats, #fr-clean-stats, #fr-find-stats, #fr-broken-stats, #fr-bfix-stats {
            margin-top: 8px;
            font-size: 14px;
            color: #6c757d;
            font-weight: 500;
        }
        
        /* Actions */
        #fr-actions, #fr-clean-actions, #fr-find-actions, #fr-broken-actions, #fr-bfix-actions {
            margin: 20px 0;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #e1e5e9;
        }
        
        /* Lists */
        #fr-find-list, #fr-broken-list {
            max-height: 400px;
            overflow-y: auto;
            margin-top: 16px;
            border: 1px solid #e1e5e9;
            background: white;
            padding: 16px;
            border-radius: 8px;
            display: none;
        }
        
        #fr-broken-list li {
            margin-bottom: 12px;
            display: flex;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            border: 1px solid #e1e5e9;
        }
        
        .fr-inline-actions {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        
        /* Section Headers */
        .fr-panel h2 {
            color: #2c3e50;
            font-size: 22px;
            font-weight: 600;
            margin: 30px 0 20px 0;
            padding-bottom: 12px;
            border-bottom: 2px solid #f8f9fa;
        }
        
        .fr-panel h3 {
            color: #495057;
            font-size: 18px;
            font-weight: 600;
            margin: 20px 0 12px 0;
        }
        
        .fr-panel p {
            color: #6c757d;
            line-height: 1.6;
            margin-bottom: 16px;
        }
        
        /* Dividers */
        hr {
            border: none;
            height: 1px;
            background: linear-gradient(90deg, transparent 0%, #e1e5e9 50%, transparent 100%);
            margin: 30px 0;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .wrap h1 {
                font-size: 24px;
                padding: 16px 20px;
            }
            
            .fr-panel {
                padding: 20px;
            }
            
            .nav-tab {
                padding: 12px 16px;
                font-size: 14px;
            }
            
            .fr-grid {
                grid-template-columns: 1fr;
            }
        }
        
        /* Loading Animation */
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .button:disabled {
            animation: pulse 1.5s infinite;
        }
        
        /* Notifications */
        .fr-notification {
            position: fixed;
            top: 32px;
            right: 20px;
            background: white;
            border: 1px solid #e1e5e9;
            border-radius: 8px;
            padding: 16px 20px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            z-index: 999999;
            transform: translateX(400px);
            transition: transform 0.3s ease;
            max-width: 400px;
            font-weight: 500;
        }
        
        .fr-notification.show {
            transform: translateX(0);
        }
        
        .fr-notification-success {
            border-left: 4px solid #28a745;
            background: #f8fff9;
        }
        
        .fr-notification-error {
            border-left: 4px solid #dc3545;
            background: #fff8f8;
        }
        
        .fr-notification-info {
            border-left: 4px solid #17a2b8;
            background: #f8fcff;
        }
        
        /* Enhanced Stats */
        .fr-stats-item {
            display: inline-block;
            margin-right: 8px;
            padding: 2px 6px;
            background: rgba(102, 126, 234, 0.1);
            border-radius: 4px;
            font-size: 12px;
        }
        
        .fr-completed {
            color: #28a745;
            font-weight: 600;
        }
        
        .fr-no-items {
            color: #17a2b8;
            font-weight: 600;
        }
        
        .fr-preparing {
            color: #6c757d;
            font-style: italic;
        }
        
        /* List Items */
        .fr-list-item {
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Loading Button Animation */
        .button.loading {
            position: relative;
            overflow: hidden;
        }
        
        .button.loading::after {
            content: "";
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            animation: shimmer 1.5s infinite;
        }
        
        @keyframes shimmer {
            0% { left: -100%; }
            100% { left: 100%; }
        }
        
        /* Card Hover Effects */
        .fr-card {
            position: relative;
            overflow: hidden;
        }
        
        .fr-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(102, 126, 234, 0.05), transparent);
            transition: left 0.5s ease;
        }
        
        .fr-card:hover::before {
            left: 100%;
        }
        
        /* Progress Bar Enhancements */
        #fr-progress, #fr-clean-progress, #fr-find-progress, #fr-broken-progress, #fr-bfix-progress {
            position: relative;
            overflow: visible;
        }
        
        #fr-bar, #fr-clean-bar, #fr-find-bar, #fr-broken-bar, #fr-bfix-bar {
            position: relative;
        }
        
        #fr-bar::after, #fr-clean-bar::after, #fr-find-bar::after, #fr-broken-bar::after, #fr-bfix-bar::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            animation: progressShimmer 2s infinite;
        }
        
        @keyframes progressShimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        
        /* Button States */
        .fr-fixed {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%) !important;
            color: white !important;
        }
        
        .fr-error {
            background: linear-gradient(135deg, #dc3545 0%, #e74c3c 100%) !important;
            color: white !important;
        }
        
        /* Enhanced Form Styling */
        .form-table label div {
            flex: 1;
        }
        
        .form-table label strong {
            display: block;
            margin-bottom: 4px;
            color: #2c3e50;
        }
        
        .form-table label small {
            color: #6c757d;
            line-height: 1.4;
        }
        
        /* Minimize/Expand Section Styles */
        .fr-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            user-select: none;
            transition: all 0.3s ease;
        }
        
        .fr-section-header:hover {
            background: rgba(102, 126, 234, 0.05);
            border-radius: 8px;
            padding: 8px 12px;
            margin: -8px -12px;
        }
        
        .fr-minimize-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            width: 29px;
            height: 29px;
            border-radius: 50%;
            font-size: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
            flex-shrink: 0;
        }
        
        .fr-minimize-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        
        .fr-minimize-btn.minimized {
            transform: rotate(180deg);
        }
        
        .fr-section-content {
            transition: max-height 0.3s ease, opacity 0.3s ease, margin 0.3s ease;
            overflow: hidden;
            max-height: none;
            opacity: 1;
        }
        
        .fr-section-content.minimized {
            max-height: 0 !important;
            opacity: 0 !important;
            margin-top: 0 !important;
            margin-bottom: 0 !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            border: none !important;
            overflow: hidden !important;
            display: block !important;
        }
        
        .fr-section-header h2 {
            margin: 0;
            flex: 1;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        
        /* Prevent horizontal overflow */
        * {
            box-sizing: border-box;
        }
        
        body {
            overflow-x: hidden;
        }
        
        #wpbody-content {
            overflow-x: hidden;
        }
        
        .fr-panel, .fr-card, .fr-section-content {
            max-width: 100%;
            overflow-x: hidden;
        }
        
        .form-table, .fr-grid {
            max-width: 100%;
            overflow-x: hidden;
        }
        
        textarea, input[type="text"], input[type="email"], input[type="url"] {
            max-width: 100%;
            box-sizing: border-box;
            width: 100%;
        }
        
        /* Specific fixes for robots.txt and llms.txt textareas */
        #robots-content, #llms-content {
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            resize: vertical;
        }
        
        /* Fix for form containers */
        .fr-section-content form {
            max-width: 100%;
            overflow-x: hidden;
        }
        
        /* Fix for button containers */
        .fr-section-content > div[style*="display: flex"] {
            flex-wrap: wrap;
            max-width: 100%;
        }
        
        /* Specific fixes for potential overflow elements */
        .fr-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
            margin: 20px 0;
            width: 100%;
            max-width: 100%;
        }
        
        @media (min-width: 768px) {
            .fr-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        @media (min-width: 1200px) {
            .fr-grid {
                grid-template-columns: 1fr 1fr 1fr;
            }
        }
        
        /* Fix for form elements */
        .form-table {
            width: 100%;
            max-width: 100%;
            table-layout: fixed;
        }
        
        .form-table th,
        .form-table td {
            word-wrap: break-word;
            overflow-wrap: break-word;
            max-width: 0;
        }
        
        /* Responsive adjustments */
        @media (max-width: 1200px) {
            .wrap {
                margin: 0 10px;
                max-width: calc(100% - 20px);
            }
        }
        
        @media (max-width: 768px) {
            .wrap {
                margin: 0 5px;
                max-width: calc(100% - 10px);
            }
            
            .fr-panel {
                padding: 15px;
            }
            
            .fr-card {
                padding: 15px;
                margin: 10px 0;
            }
            
            .fr-grid {
                grid-template-columns: 1fr;
            }
        }
        
        /* Improved Grid Layout */
        .fr-grid label {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 20px;
            border: 2px solid #e1e5e9;
            border-radius: 12px;
            transition: all 0.3s ease;
            cursor: pointer;
            background: white;
        }
        
        .fr-grid label:hover {
            border-color: #667eea;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }
        
        .fr-grid label input[type="checkbox"] {
            margin-top: 2px;
            flex-shrink: 0;
        }
        
        /* Success Message Styling */
        .fr-completed, .fr-no-items {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 8px;
        }
        
        .fr-completed {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }
        
        .fr-no-items {
            background: rgba(23, 162, 184, 0.1);
            color: #17a2b8;
        }
        #wpfooter{
            display: none;
        }
        
        /* 404 Monitor Styles */
        .fr-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin: 20px 0;
        }
        
        .fr-stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .fr-stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }
        
        .fr-stat-number {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
            line-height: 1;
        }
        
        .fr-stat-label {
            font-size: 14px;
            opacity: 0.9;
            font-weight: 500;
        }
        
        .fr-404-log-item {
            background: #f8f9fa;
            border: 1px solid #e1e5e9;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
        }
        
        .fr-404-log-item:hover {
            background: #ffffff;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .fr-404-log-url {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 8px;
            word-break: break-all;
        }
        
        .fr-404-log-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            font-size: 13px;
            color: #6c757d;
        }
        
        .fr-404-log-detail {
            display: flex;
            flex-direction: column;
        }
        
        .fr-404-log-detail strong {
            color: #495057;
            margin-bottom: 2px;
        }
        
        .fr-404-log-actions {
            display: flex;
            gap: 8px;
            margin-top: 12px;
            justify-content: flex-end;
        }
        
        .fr-404-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 20px 0;
            padding: 16px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .fr-404-pagination-buttons {
            display: flex;
            gap: 8px;
        }
        
        .fr-404-pagination-info {
            color: #6c757d;
            font-size: 14px;
        }
        
    ' );
    wp_enqueue_style( 'faciro-admin' );
    wp_enqueue_script( 'jquery' );
    wp_register_script( 'facilitated-routines-ui', FACIRO_URL . 'includes/ui.js', array('jquery'), FACIRO_VERSION, true );
    wp_enqueue_script( 'facilitated-routines-ui' );
    wp_localize_script( 'facilitated-routines-ui', 'FACIROI18N', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'noncePrepare' => wp_create_nonce( 'faciro_settings_prepare' ),
        'nonceProcess' => wp_create_nonce( 'faciro_settings_process' ),
        'noncePrepareClean' => wp_create_nonce( 'faciro_settings_prepare_clean' ),
        'nonceProcessClean' => wp_create_nonce( 'faciro_settings_process_clean' ),
        'noncePrepareFind' => wp_create_nonce( 'faciro_settings_prepare_find' ),
        'nonceProcessFind' => wp_create_nonce( 'faciro_settings_process_find' ),
        'noncePrepareBroken' => wp_create_nonce( 'faciro_settings_prepare_broken' ),
        'nonceProcessBroken' => wp_create_nonce( 'faciro_settings_process_broken' ),
        'nonceFixBroken'     => wp_create_nonce( 'faciro_settings_fix_broken_post' ),
        'nonceGenerateSitemaps' => wp_create_nonce( 'faciro_generate_sitemaps' ),
        'nonceDebugSitemaps' => wp_create_nonce( 'faciro_debug_sitemaps' ),
        'noncePrepareBrokenLinks' => wp_create_nonce( 'faciro_settings_prepare_broken_links' ),
        'nonceProcessBrokenLinks' => wp_create_nonce( 'faciro_settings_process_broken_links' ),
        'nonceRemoveBrokenLink' => wp_create_nonce( 'faciro_settings_remove_broken_link' ),
        'noncePreparePagesWithoutInternalLinks' => wp_create_nonce( 'faciro_settings_prepare_pages_without_internal_links' ),
        'nonceProcessPagesWithoutInternalLinks' => wp_create_nonce( 'faciro_settings_process_pages_without_internal_links' ),
        'noncePreparePagesWithoutExternalLinks' => wp_create_nonce( 'faciro_settings_prepare_pages_without_external_links' ),
        'nonceProcessPagesWithoutExternalLinks' => wp_create_nonce( 'faciro_settings_process_pages_without_external_links' ),
        'nonce' => wp_create_nonce( 'faciro_404_monitor' ),
        'nonce404Settings' => wp_create_nonce( 'faciro_404_settings' ),
        'nonceIATrackSettings' => wp_create_nonce( 'faciro_ia_track_settings' ),
    ) );
} );

function faciro_render_main_page(){
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // Adicionar headers para prevenir cache
    faciro_add_no_cache_headers();
    ?>
    <div class="wrap">
        <h1>
            <?php echo esc_html__( 'Facilitated Routines', 'facilitated-routines' ); ?>
            <span style="display: block; font-size: 16px; font-weight: 400; margin-top: 8px; opacity: 0.9;">
                <?php echo esc_html__( 'Automate repetitive tasks and optimize your WordPress', 'facilitated-routines' ); ?>
            </span>
        </h1>
        
        <div class="fr-panel">
            <div class="fr-card">
                <h2><?php echo esc_html__( 'Welcome to Facilitated Routines', 'facilitated-routines' ); ?></h2>
                <p><?php echo esc_html__( 'Choose a tool from the menu to get started:', 'facilitated-routines' ); ?></p>
                
                <div class="fr-grid">
                    <div class="fr-card">
                        <h3><?php echo esc_html__( 'IA Track', 'facilitated-routines' ); ?></h3>
                        <p><?php echo esc_html__( 'Track visits from AI platforms like ChatGPT, Gemini, and other AI tools.', 'facilitated-routines' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines-ia-track' ) ); ?>" class="button button-primary">
                            <?php echo esc_html__( 'Open IA Track', 'facilitated-routines' ); ?>
                        </a>
                    </div>
                    
                    <div class="fr-card">
                        <h3><?php echo esc_html__( 'Links', 'facilitated-routines' ); ?></h3>
                        <p><?php echo esc_html__( 'Find and remove broken links from your website content, and find pages without internal/external links.', 'facilitated-routines' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines-links' ) ); ?>" class="button button-primary">
                            <?php echo esc_html__( 'Open Links', 'facilitated-routines' ); ?>
                        </a>
                    </div>
                    
                    <div class="fr-card">
                        <h3><?php echo esc_html__( '404 Monitor', 'facilitated-routines' ); ?></h3>
                        <p><?php echo esc_html__( 'Monitor all 404 errors on your website.', 'facilitated-routines' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines-404-monitor' ) ); ?>" class="button button-primary">
                            <?php echo esc_html__( 'Open 404 Monitor', 'facilitated-routines' ); ?>
                        </a>
                    </div>
                    
                    <div class="fr-card">
                        <h3><?php echo esc_html__( 'Media Tools', 'facilitated-routines' ); ?></h3>
                        <p><?php echo esc_html__( 'Manage and optimize your website media and images.', 'facilitated-routines' ); ?></p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines-media-tools' ) ); ?>" class="button button-primary">
                            <?php echo esc_html__( 'Open Media Tools', 'facilitated-routines' ); ?>
                        </a>
                    </div>
                </div>
                
                <div style="margin-top: 30px; text-align: center;">
                    <p style="color: #6c757d; font-size: 14px;">
                        <?php echo esc_html__( 'Need to configure plugin options?', 'facilitated-routines' ); ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines-settings' ) ); ?>" style="color: #667eea; text-decoration: none;">
                            <?php echo esc_html__( 'Go to Settings', 'facilitated-routines' ); ?>
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>
<?php }

function faciro_render_broken_links_page(){
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // Adicionar headers para prevenir cache
    faciro_add_no_cache_headers();
    ?>
    <div class="wrap">
        <h1>
            <?php echo esc_html__( 'Links', 'facilitated-routines' ); ?>
            <span style="display: block; font-size: 16px; font-weight: 400; margin-top: 8px; opacity: 0.9;">
                <?php echo esc_html__( 'Find and remove broken links, and find pages without internal links', 'facilitated-routines' ); ?>
            </span>
        </h1>
        
        <div style="margin-bottom: 20px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines' ) ); ?>" class="button button-secondary">
                ← <?php echo esc_html__( 'Back to Main Page', 'facilitated-routines' ); ?>
            </a>
        </div>
        
        <div class="fr-panel">
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Find broken links', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Find and remove broken links from your website content. This will scan all posts and pages for links that return 404 or other error codes.', 'facilitated-routines' ); ?></p>
                    <div id="fr-broken-links-actions">
                        <button id="fr-broken-links-run" class="button button-secondary"><?php echo esc_html__( 'Find broken links', 'facilitated-routines' ); ?></button>
                        <div id="fr-broken-links-progress"><div id="fr-broken-links-bar"></div></div>
                        <div id="fr-broken-links-stats"></div>
                        <h3 style="margin-top:12px; display:none;"><?php echo esc_html__( 'Broken links found', 'facilitated-routines' ); ?></h3>
                        <ol id="fr-broken-links-list"></ol>
                        <p class="notice notice-warning inline" style="padding:8px 12px;"><?php echo esc_html__( 'Bulk link removal was disabled in this version. Remove links one by one after checking each result.', 'facilitated-routines' ); ?></p>
                    </div>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Find pages without internal links', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Find published posts and pages that do not contain any internal links. This helps identify content that may need better internal linking for SEO.', 'facilitated-routines' ); ?></p>
                    <div id="fr-pages-without-internal-links-actions">
                        <button id="fr-pages-without-internal-links-run" class="button button-secondary"><?php echo esc_html__( 'Find pages without internal links', 'facilitated-routines' ); ?></button>
                        <div id="fr-pages-without-internal-links-progress"><div id="fr-pages-without-internal-links-bar"></div></div>
                        <div id="fr-pages-without-internal-links-stats"></div>
                        <h3 style="margin-top:12px; display:none;"><?php echo esc_html__( 'Pages without internal links found', 'facilitated-routines' ); ?></h3>
                        <ol id="fr-pages-without-internal-links-list"></ol>
                    </div>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Find pages without external links', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Find published posts and pages that do not contain any external links. This helps identify content that may need external references for better authority and credibility.', 'facilitated-routines' ); ?></p>
                    <div id="fr-pages-without-external-links-actions">
                        <button id="fr-pages-without-external-links-run" class="button button-secondary"><?php echo esc_html__( 'Find pages without external links', 'facilitated-routines' ); ?></button>
                        <div id="fr-pages-without-external-links-progress"><div id="fr-pages-without-external-links-bar"></div></div>
                        <div id="fr-pages-without-external-links-stats"></div>
                        <h3 style="margin-top:12px; display:none;"><?php echo esc_html__( 'Pages without external links found', 'facilitated-routines' ); ?></h3>
                        <ol id="fr-pages-without-external-links-list"></ol>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php }

function faciro_render_media_tools_page(){
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // Adicionar headers para prevenir cache
    faciro_add_no_cache_headers();
    ?>
    <div class="wrap">
        <h1>
            <?php echo esc_html__( 'Media Tools', 'facilitated-routines' ); ?>
            <span style="display: block; font-size: 16px; font-weight: 400; margin-top: 8px; opacity: 0.9;">
                <?php echo esc_html__( 'Manage and optimize your website media', 'facilitated-routines' ); ?>
            </span>
        </h1>
        
        <div style="margin-bottom: 20px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines' ) ); ?>" class="button button-secondary">
                ← <?php echo esc_html__( 'Back to Main Page', 'facilitated-routines' ); ?>
            </a>
        </div>
        
        <div class="fr-panel">
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Bulk rename', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="bulk-rename">+</button>
                </div>
                <div class="fr-section-content minimized" id="bulk-rename-content">
                    <p><?php echo esc_html__( 'Renames the featured image files of all posts to the slug of each post title, with progress.', 'facilitated-routines' ); ?></p>
            <div id="fr-actions">
                    <button id="fr-run" class="button button-secondary"><?php echo esc_html__( 'Start rename', 'facilitated-routines' ); ?></button>
                <div id="fr-progress"><div id="fr-bar"></div></div>
                <div id="fr-stats"></div>
                </div>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Find unused media', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="clean-unused">+</button>
                </div>
                <div class="fr-section-content minimized" id="clean-unused-content">
                    <p><?php echo esc_html__( 'Lists images with no reference found in content, custom fields, widgets or settings. Nothing is deleted. Check each image before removing it in the media library.', 'facilitated-routines' ); ?></p>
            <div id="fr-clean-actions">
                    <button id="fr-clean-run" class="button button-secondary"><?php echo esc_html__( 'List unused media', 'facilitated-routines' ); ?></button>
                <div id="fr-clean-progress"><div id="fr-clean-bar"></div></div>
                <div id="fr-clean-stats"></div>
                <h3 style="margin-top:12px; display:none;"><?php echo esc_html__( 'Results', 'facilitated-routines' ); ?></h3>
                <ol id="fr-clean-list"></ol>
                </div>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Find posts without featured image', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="find-missing">+</button>
                </div>
                <div class="fr-section-content minimized" id="find-missing-content">
                    <p><?php echo esc_html__( 'List posts without featured images with progress.', 'facilitated-routines' ); ?></p>
            <div id="fr-find-actions">
                    <button id="fr-find-run" class="button button-secondary"><?php echo esc_html__( 'Find posts', 'facilitated-routines' ); ?></button>
                <div id="fr-find-progress"><div id="fr-find-bar"></div></div>
                <div id="fr-find-stats"></div>
                <h3 style="margin-top:12px; display:none;"><?php echo esc_html__( 'Results', 'facilitated-routines' ); ?></h3>
                <ol id="fr-find-list"></ol>
            </div>
                </div>
            </div>
            
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'Find broken images', 'facilitated-routines' ); ?></h2>
                    <button type="button" class="fr-minimize-btn" data-section="find-broken">+</button>
                </div>
                <div class="fr-section-content minimized" id="find-broken-content">
                    <p><?php echo esc_html__( 'Search for missing images in post content and featured images, with progress.', 'facilitated-routines' ); ?></p>
            <div id="fr-broken-actions">
                    <button id="fr-broken-run" class="button button-secondary"><?php echo esc_html__( 'Find broken images', 'facilitated-routines' ); ?></button>
                <div id="fr-broken-progress"><div id="fr-broken-bar"></div></div>
                <div id="fr-broken-stats"></div>
                <h3 style="margin-top:12px; display:none;"><?php echo esc_html__( 'Results', 'facilitated-routines' ); ?></h3>
                <ol id="fr-broken-list"></ol>
                <p class="notice notice-warning inline" style="padding:8px 12px;"><?php echo esc_html__( 'Bulk image removal was disabled in this version. Fix posts one by one after checking each result.', 'facilitated-routines' ); ?></p>
            </div>
                </div>
            </div>
        </div>
    </div>
<?php }

function faciro_render_404_monitor_page(){
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // Adicionar headers para prevenir cache
    faciro_add_no_cache_headers();
    ?>
    <div class="wrap">
        <h1>
            <?php echo esc_html__( '404 Monitor', 'facilitated-routines' ); ?>
            <span style="display: block; font-size: 16px; font-weight: 400; margin-top: 8px; opacity: 0.9;">
                <?php echo esc_html__( 'Monitor all 404 errors on your website', 'facilitated-routines' ); ?>
            </span>
        </h1>
        
        <div style="margin-bottom: 20px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines' ) ); ?>" class="button button-secondary">
                ← <?php echo esc_html__( 'Back to Main Page', 'facilitated-routines' ); ?>
            </a>
        </div>
        
        <div class="fr-panel">
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( '404 Monitor', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Monitor all 404 errors on your website. View URLs that visitors tried to access but don\'t exist, along with details like referrer, IP address, and access count.', 'facilitated-routines' ); ?></p>
                    
                    <div style="background: #f8f9fa; border: 1px solid #e1e5e9; border-radius: 8px; padding: 20px; margin-bottom: 20px;">
                        <h3 style="margin: 0 0 15px 0; color: #2c3e50;"><?php echo esc_html__( 'Monitor Settings', 'facilitated-routines' ); ?></h3>
                        <label style="display: flex; align-items: center; gap: 10px; font-weight: 500;">
                            <input type="checkbox" id="faciro-404-monitor-enabled" <?php checked( 1, get_option( 'faciro_404_monitor_enabled', 0 ) ); ?> />
                            <?php echo esc_html__( 'Enable 404 monitoring', 'facilitated-routines' ); ?>
                        </label>
                        <p style="margin: 10px 0 15px 0; color: #6c757d; font-size: 14px;">
                            <?php echo esc_html__( 'When enabled, the plugin will automatically log all 404 errors on your website.', 'facilitated-routines' ); ?>
                        </p>
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <button type="button" id="faciro-404-save-settings" class="button button-primary">
                                <?php echo esc_html__( 'Save', 'facilitated-routines' ); ?>
                            </button>
                            <span id="faciro-404-settings-status" style="font-size: 13px; color: #6c757d;"></span>
                        </div>
                    </div>
                    
                    <div id="fr-404-monitor-actions">
                        <div style="display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap;">
                            <button id="fr-404-monitor-refresh" class="button button-secondary"><?php echo esc_html__( 'Refresh list', 'facilitated-routines' ); ?></button>
                            <button id="fr-404-monitor-clear" class="button button-secondary"><?php echo esc_html__( 'Clear all logs', 'facilitated-routines' ); ?></button>
                        </div>
                        
                        <div id="fr-404-monitor-stats" class="fr-stats-grid" style="display: none;">
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="fr-404-total">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'Total 404s', 'facilitated-routines' ); ?></div>
                            </div>
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="fr-404-today">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'Today', 'facilitated-routines' ); ?></div>
                            </div>
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="fr-404-week">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'This week', 'facilitated-routines' ); ?></div>
                            </div>
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="fr-404-month">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'This month', 'facilitated-routines' ); ?></div>
                            </div>
                        </div>
                        
                        
                        <div id="fr-404-monitor-pagination" style="margin: 20px 0; display: none;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div id="fr-404-monitor-pagination-info"></div>
                                <div id="fr-404-monitor-pagination-buttons"></div>
                            </div>
                        </div>
                        
                        <div id="fr-404-monitor-list" style="margin-top: 20px;"></div>
                        
                        <div id="fr-404-monitor-loading" style="display: none; text-align: center; padding: 20px;">
                            <div class="spinner is-active"></div>
                            <p><?php echo esc_html__( 'Loading 404 logs...', 'facilitated-routines' ); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php }

// Include Settings Page
require_once __DIR__ . '/facilitated-routines-settings.php';

// Settings page is now in facilitated-routines-settings.php
// The function faciro_render_settings_page() is defined there

function faciro_render_ia_track_page(){
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    // Adicionar headers para prevenir cache
    faciro_add_no_cache_headers();
    ?>
    <div class="wrap">
        <h1>
            <?php echo esc_html__( 'IA Track', 'facilitated-routines' ); ?>
            <span style="display: block; font-size: 16px; font-weight: 400; margin-top: 8px; opacity: 0.9;">
                <?php echo esc_html__( 'Track visits from AI platforms and chatbots', 'facilitated-routines' ); ?>
            </span>
        </h1>
        
        <div style="margin-bottom: 20px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=facilitated-routines' ) ); ?>" class="button button-secondary">
                ← <?php echo esc_html__( 'Back to Main Page', 'facilitated-routines' ); ?>
            </a>
        </div>
        
        <div class="fr-panel">
            <div class="fr-card">
                <div class="fr-section-header">
                    <h2><?php echo esc_html__( 'IA Track Settings', 'facilitated-routines' ); ?></h2>
                </div>
                <div class="fr-section-content">
                    <p><?php echo esc_html__( 'Track visits from AI platforms like ChatGPT, Gemini, Claude, and other AI tools.', 'facilitated-routines' ); ?></p>
                    
                    <div style="background: #f8f9fa; border: 1px solid #e1e5e9; border-radius: 8px; padding: 20px; margin-bottom: 20px;">
                        <label style="display: flex; align-items: center; gap: 10px; font-weight: 500;">
                            <input type="checkbox" id="faciro-ia-track-enabled" <?php checked( 1, get_option( 'faciro_ia_track_enabled', 0 ) ); ?> />
                            <?php echo esc_html__( 'Enable IA Track monitoring', 'facilitated-routines' ); ?>
                        </label>
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <button type="button" id="faciro-ia-track-save-settings" class="button button-primary">
                                <?php echo esc_html__( 'Save', 'facilitated-routines' ); ?>
                            </button>
                            <span id="faciro-ia-track-settings-status" style="font-size: 13px; color: #6c757d;"></span>
                        </div>
                    </div>
                    
                    <div id="faciro-ia-track-stats" style="display: none;">
                        <div class="fr-stats-grid">
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="faciro-ia-total-visits">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'Total AI Visits', 'facilitated-routines' ); ?></div>
                            </div>
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="faciro-ia-today-visits">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'Today', 'facilitated-routines' ); ?></div>
                            </div>
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="faciro-ia-week-visits">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'This week', 'facilitated-routines' ); ?></div>
                            </div>
                            <div class="fr-stat-card">
                                <div class="fr-stat-number" id="faciro-ia-month-visits">0</div>
                                <div class="fr-stat-label"><?php echo esc_html__( 'This month', 'facilitated-routines' ); ?></div>
                            </div>
                        </div>
                        
                        <div style="margin: 30px 0;">
                            <h3><?php echo esc_html__( 'AI Platform Statistics', 'facilitated-routines' ); ?></h3>
                            <div id="faciro-ia-platform-stats" class="fr-stats-grid">
                                <!-- Statistics will be loaded here -->
                            </div>
                        </div>
                        
                        <div style="margin: 30px 0;">
                            <h3><?php echo esc_html__( 'Recent AI Visits', 'facilitated-routines' ); ?></h3>
                            <div id="faciro-ia-recent-visits">
                                <!-- Recent visits will be loaded here -->
                            </div>
                        </div>
                    </div>
                    
                    <div id="faciro-ia-track-disabled" style="text-align: center; padding: 40px; color: #6c757d;">
                        <div style="font-size: 48px; margin-bottom: 20px;">🤖</div>
                        <h3><?php echo esc_html__( 'IA Track is disabled', 'facilitated-routines' ); ?></h3>
                        <p><?php echo esc_html__( 'Enable the module above to start tracking AI visits to your website.', 'facilitated-routines' ); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php }