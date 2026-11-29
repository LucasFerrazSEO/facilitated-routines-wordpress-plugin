<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function faciro_sec_marker() { return "# Facilitated Routines Security\n"; }
function faciro_sec_htaccess_content() {
    return faciro_sec_marker() . "<FilesMatch \"\.(?i:php)$\">\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n</FilesMatch>\n";
}
function faciro_sec_server_allows_htaccess() {
    $s = isset($_SERVER['SERVER_SOFTWARE']) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
    return (strpos($s,'apache')!==false || strpos($s,'litespeed')!==false);
}
function faciro_sec_write_htaccess( $dir ) {
    $dir = wp_normalize_path( $dir );
    if ( ! is_dir( $dir ) ) { return false; }
    $file = trailingslashit( $dir ) . '.htaccess';
    $content = faciro_sec_htaccess_content();
    if ( file_exists( $file ) ) {
        $current = @file_get_contents( $file );
        if ( $current === false ) { return false; }
        if ( strpos( $current, faciro_sec_marker() ) !== 0 ) { return false; }
    }
    $ok = @file_put_contents( $file, $content );
    if ( $ok === false ) { faciro_register_error( sprintf( 'Sem permissão para gravar .htaccess em %s', $dir ) ); return false; }
    return true;
}
function faciro_sec_remove_managed_htaccess( $dir ) {
    $dir = wp_normalize_path( $dir );
    $file = trailingslashit( $dir ) . '.htaccess';
    if ( ! file_exists( $file ) ) { return true; }
    $current = @file_get_contents( $file );
    if ( $current !== false && strpos( $current, faciro_sec_marker() ) === 0 ) { wp_delete_file( $file ); return true; }
    return false;
}
function faciro_sec_apply_settings() {
    $uploads = wp_get_upload_dir();
    if ( (int) get_option( 'faciro_sec_uploads_htaccess', 0 ) && faciro_sec_server_allows_htaccess() ) { faciro_sec_write_htaccess( $uploads['basedir'] ); } else { faciro_sec_remove_managed_htaccess( $uploads['basedir'] ); }
    if ( defined('WP_CONTENT_DIR') ) { if ( (int) get_option( 'faciro_sec_wpcontent_htaccess', 0 ) && faciro_sec_server_allows_htaccess() ) { faciro_sec_write_htaccess( WP_CONTENT_DIR ); } else { faciro_sec_remove_managed_htaccess( WP_CONTENT_DIR ); } }
    $inc = trailingslashit( ABSPATH ) . WPINC;
    if ( (int) get_option( 'faciro_sec_wpincludes_htaccess', 0 ) && faciro_sec_server_allows_htaccess() ) { faciro_sec_write_htaccess( $inc ); } else { faciro_sec_remove_managed_htaccess( $inc ); }
    if ( (int) get_option( 'faciro_sec_remove_readme', 0 ) ) { $f = trailingslashit( ABSPATH ) . 'readme.html'; if ( file_exists( $f ) ) { if ( ! wp_delete_file( $f ) ) { faciro_register_error( 'Não foi possível remover o readme.html, verifique permissões.' ); } } }
}
add_action( 'admin_init', 'faciro_sec_apply_settings' );
