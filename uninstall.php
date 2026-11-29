<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

function faciro_uninstall_site() {
    global $wpdb;

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removal of the plugin's own data.
    $names = $wpdb->get_col( $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( 'faciro_' ) . '%',
        $wpdb->esc_like( '_transient_faciro_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_faciro_' ) . '%'
    ) );
    foreach ( $names as $name ) { delete_option( $name ); }
    delete_transient( 'faciro_module_errors' );

    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'faciro_404_logs' ) );
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'faciro_ia_track' ) );
    // phpcs:enable

    wp_clear_scheduled_hook( 'faciro_daily_cleanup' );
}

if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $faciro_site_id ) {
        switch_to_blog( $faciro_site_id );
        faciro_uninstall_site();
        restore_current_blog();
    }
} else {
    faciro_uninstall_site();
}
