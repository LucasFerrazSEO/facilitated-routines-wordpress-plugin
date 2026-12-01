<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

// The files in quarantine go back to their places before the tables leave
if ( is_readable( __DIR__ . '/src/autoload.php' ) ) { require_once __DIR__ . '/src/autoload.php'; }
if ( ! defined( 'FACIRO_VERSION' ) ) { define( 'FACIRO_VERSION', '2.8.0' ); }

if ( is_readable( __DIR__ . '/src/Modules/Files/UploadsHtaccess.php' ) ) { require_once __DIR__ . '/src/Modules/Files/UploadsHtaccess.php'; }

function faciro_uninstall_site() {
    global $wpdb;

    if ( class_exists( 'FacilitatedRoutines\Modules\Files\UploadsHtaccess' ) ) { FacilitatedRoutines\Modules\Files\UploadsHtaccess::remove(); }

    // Tables, options, events and metadata come from the inventory. A file in quarantine that could not go back keeps its place and its record
    if ( class_exists( 'FacilitatedRoutines\Storage\Inventory' ) ) { FacilitatedRoutines\Storage\Inventory::remove(); return; }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removal of the plugin's own data.
    $names = $wpdb->get_col( $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( 'faciro_' ) . '%',
        $wpdb->esc_like( '_transient_faciro_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_faciro_' ) . '%'
    ) );
    // Without the inventory nothing takes the files out of the quarantine: its folder must not be lost
    $uploads = wp_upload_dir( null, false );
    $folder  = (string) get_option( 'faciro_quarantine_dir', '' );
    $held    = '' !== $folder && is_dir( $uploads['basedir'] . '/' . basename( $folder ) );
    foreach ( $names as $name ) {
        if ( ! $held || 'faciro_quarantine_dir' !== $name ) { delete_option( $name ); }
    }
    delete_metadata( 'user', 0, 'faciro_welcome_skipped', '', true );
    delete_metadata( 'post', 0, '_faciro_new', '', true );
    delete_transient( 'faciro_module_errors' );
    delete_transient( 'faciro_sitemap_layout' );
    delete_transient( 'faciro_sitemap_changed' );

    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'faciro_404_logs' ) );
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'faciro_ia_track' ) );
    // phpcs:enable

    wp_clear_scheduled_hook( 'faciro_daily_cleanup' );
    wp_clear_scheduled_hook( 'faciro_run_jobs' );
}

if ( class_exists( 'FacilitatedRoutines\Modules\Files\UploadsHtaccess' ) ) { FacilitatedRoutines\Modules\Files\UploadsHtaccess::remove_shared(); }

if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $faciro_site_id ) {
        switch_to_blog( $faciro_site_id );
        faciro_uninstall_site();
        restore_current_blog();
    }
    if ( class_exists( 'FacilitatedRoutines\Storage\Inventory' ) ) { FacilitatedRoutines\Storage\Inventory::remove_network(); }
} else {
    faciro_uninstall_site();
}
