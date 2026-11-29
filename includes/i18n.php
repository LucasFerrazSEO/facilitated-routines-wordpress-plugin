<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Carrega as traduções do plugin
 */
function faciro_load_textdomain() {
    $domain = 'facilitated-routines';
    $locale = apply_filters( 'plugin_locale', get_locale(), $domain );
    
    // Primeiro, tenta carregar do diretório wp-content/languages/plugins/
    $mofile = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo';
    if ( file_exists( $mofile ) ) {
        load_textdomain( $domain, $mofile );
        return;
    }
    
    // Fallback: carrega do diretório do plugin
    $mofile = FACIRO_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
    if ( file_exists( $mofile ) ) {
        load_textdomain( $domain, $mofile );
        return;
    }
    
    // Fallback final: carrega inglês se disponível
    $mofile = FACIRO_DIR . 'languages/' . $domain . '-en_US.mo';
    if ( file_exists( $mofile ) ) {
        load_textdomain( $domain, $mofile );
    }
}

add_action( 'plugins_loaded', 'faciro_load_textdomain' );
add_action( 'init', 'faciro_load_textdomain', 1 ); // Fallback para garantir carregamento
