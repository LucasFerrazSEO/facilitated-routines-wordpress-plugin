<?php
/**
 * Plugin Name: Facilitated Routines - Safe Site Maintenance
 * Description: Maintenance routines that show what they would do, wait for your confirmation and can be undone: links, images, unused media, files of the site, 404 and AI logs, database cleanup and WordPress adjustments.
 * Version:     2.7.0
 * Author:      Lucas Ferraz SEO
 * Author URI:  https://lucasferrazseo.com
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * Text Domain: facilitated-routines
 * Domain Path: /languages
 * License:     GPL-2.0-or-later
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'FACIRO_MIN_WP',  '6.9' );
define( 'FACIRO_MIN_PHP', '7.4' );
define( 'FACIRO_VERSION', '2.7.0' );
define( 'FACIRO_FILE', __FILE__ );
define( 'FACIRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'FACIRO_URL', plugin_dir_url( __FILE__ ) );


function faciro_requirements_met() {
    global $wp_version;
    if ( version_compare( PHP_VERSION, FACIRO_MIN_PHP, '<' ) ) { return false; }
    if ( isset( $wp_version ) && version_compare( $wp_version, FACIRO_MIN_WP, '<' ) ) { return false; }
    return true;
}
function faciro_activation_check( $network_wide = false ) {
    if ( ! faciro_requirements_met() ) {
        if ( function_exists( 'deactivate_plugins' ) ) { deactivate_plugins( plugin_basename( __FILE__ ) ); }
        wp_die(
            '<h1>' . esc_html__( 'Requirements not met', 'facilitated-routines' ) . '</h1><p>' . sprintf(
                /* translators: %1$s: WordPress version, %2$s: PHP version */
                esc_html__( 'WordPress %1$s and PHP %2$s required.', 'facilitated-routines' ),
                esc_html( FACIRO_MIN_WP ),
                esc_html( FACIRO_MIN_PHP )
            ) . '</p>',
            esc_html__( 'Requirements not met', 'facilitated-routines' ),
            array( 'back_link' => true )
        );
    }
    $list = FACIRO_DIR . 'includes/files.php';
    $must = is_readable( $list ) ? (array) require $list : array( 'includes/files.php' );
    $missing = array();
    foreach ( $must as $rel ) {
        if ( ! file_exists( FACIRO_DIR . $rel ) ) { $missing[] = $rel; }
    }
    if ( $missing ) {
        if ( function_exists( 'deactivate_plugins' ) ) { deactivate_plugins( plugin_basename( __FILE__ ) ); }
        wp_die(
            '<h1>' . esc_html__( 'Missing files', 'facilitated-routines' ) . '</h1><p>' . esc_html__( 'The modules below were not found and activation was interrupted:', 'facilitated-routines' ) . '</p><pre>' . esc_html( implode( "\n", $missing ) ) . '</pre><p>' . esc_html__( 'Please resend the complete plugin.', 'facilitated-routines' ) . '</p>',
            esc_html__( 'Missing files', 'facilitated-routines' ),
            array( 'back_link' => true )
        );
    }
    
    // Cria opções e tabelas
    require_once FACIRO_DIR . 'includes/install.php';
    faciro_install();
    
    if ( class_exists( 'FacilitatedRoutines\Modules\Files\UploadsHtaccess' ) ) {
        FacilitatedRoutines\Modules\Files\UploadsHtaccess::activated( (bool) $network_wide );
    }

    // As regras do sitemap ainda não estão registradas aqui: a próxima página refaz a lista
    foreach ( is_multisite() && $network_wide ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( get_current_blog_id() ) as $site_id ) {
        $switched = (int) get_current_blog_id() !== (int) $site_id && switch_to_blog( $site_id );
        delete_option( 'rewrite_rules' );
        if ( $switched ) { restore_current_blog(); }
    }
}
register_activation_hook( __FILE__, 'faciro_activation_check' );

if ( ! faciro_requirements_met() ) { return; }

if ( is_readable( FACIRO_DIR . 'src/autoload.php' ) ) { require_once FACIRO_DIR . 'src/autoload.php'; }
require_once FACIRO_DIR . 'includes/install.php';
register_deactivation_hook( __FILE__, 'faciro_deactivate' );

function faciro_register_error( $msg ) {
    $list = get_transient( 'faciro_module_errors' );
    if ( ! is_array( $list ) ) { $list = array(); }
    if ( in_array( (string) $msg, $list, true ) || count( $list ) >= 20 ) { return; } // Each page asks again until someone sees it
    $list[] = (string) $msg;
    set_transient( 'faciro_module_errors', $list, HOUR_IN_SECONDS );
}
add_action( 'admin_notices', function(){
    $list = get_transient( 'faciro_module_errors' );
    if ( empty( $list ) || ! is_array( $list ) || ! current_user_can( 'manage_options' ) ) { return; }
    delete_transient( 'faciro_module_errors' );
    echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Facilitated Routines', 'facilitated-routines' ) . '</strong>: ' . esc_html__( 'some items need attention. If a file is listed, it is missing from the plugin folder:', 'facilitated-routines' ) . '</p><ul class="ul-disc">';
    foreach ( $list as $m ) { echo '<li>' . esc_html( $m ) . '</li>'; }
    echo '</ul></div>';
} );

function faciro_safe_include( $relative, $label = '' ) {
    $path = FACIRO_DIR . ltrim( $relative, '/' );
    if ( file_exists( $path ) ) { include_once $path; return true; }
    faciro_register_error( ( $label ? $label . ': ' : '' ) . $relative );
    return false;
}

function faciro_start_module( $class_name ) {
    try {
        if ( class_exists( $class_name ) ) { ( new $class_name() )->register(); return true; }
    } catch ( \Error $error ) {
        unset( $error ); // A class it depends on is missing.
    }
    faciro_register_error( $class_name );
    return false;
}

add_action( 'plugins_loaded', function(){
    if ( class_exists( 'FacilitatedRoutines\Plugin' ) ) {
        FacilitatedRoutines\Plugin::boot();
        FacilitatedRoutines\Plugin::load();
    } else {
        faciro_register_error( 'src/Plugin.php' );
    }
}, 12 );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function( $links ){
    $url = admin_url( 'admin.php?page=facilitated-routines' );
    array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'facilitated-routines' ) . '</a>' );
    return $links;
} );
