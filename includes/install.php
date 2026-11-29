<?php
/**
 * Installation, upgrade and data retention.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Options read on every request, with the value that versions up to 2.6.47 used
 * when the row did not exist. New installs start with everything off.
 */
function faciro_legacy_option_defaults() {
    $on = array(
        'faciro_rename_on_upload', 'faciro_create_thumbs', 'faciro_enable_optimize', 'faciro_enable_webp',
        'faciro_fill_image_title', 'faciro_fill_image_description', 'faciro_fill_image_caption',
        'faciro_hide_wp_version', 'faciro_disable_heartbeat', 'faciro_disable_dashicons_front', 'faciro_remove_shortlink',
        'faciro_disable_embed', 'faciro_disable_xmlrpc', 'faciro_remove_rsd', 'faciro_remove_fse_global_styles',
        'faciro_remove_emojis', 'faciro_remove_header_info', 'faciro_strip_version_assets', 'faciro_hide_login_errors',
        'faciro_disable_feeds', 'faciro_hide_admin_bar', 'faciro_prevent_multisite_signup', 'faciro_remove_x_pingback',
        'faciro_disable_rankmath_sitemap_cache', 'faciro_404_monitor_enabled',
    );
    $off = array(
        'faciro_remove_metadata', 'faciro_sec_uploads_htaccess', 'faciro_sec_wpcontent_htaccess', 'faciro_sec_wpincludes_htaccess',
        'faciro_sec_remove_readme', 'faciro_ia_track_enabled', 'faciro_sitemap_enabled', 'faciro_seo_alt_title_images',
        'faciro_seo_title_links', 'faciro_seo_noreferrer_external', 'faciro_seo_nofollow_external', 'faciro_seo_external_new_tabs',
    );
    return array_fill_keys( $on, 1 ) + array_fill_keys( $off, 0 );
}

/**
 * Creates or updates the log tables. Runs only on activation or version change.
 */
function faciro_create_tables() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset_collate = $wpdb->get_charset_collate();

    dbDelta( "CREATE TABLE {$wpdb->prefix}faciro_404_logs (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        url text NOT NULL,
        referer text DEFAULT NULL,
        user_agent text DEFAULT NULL,
        timestamp datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        count int(11) NOT NULL DEFAULT 1,
        PRIMARY KEY  (id),
        KEY url_index (url(191)),
        KEY timestamp_index (timestamp)
    ) $charset_collate;" );

    dbDelta( "CREATE TABLE {$wpdb->prefix}faciro_ia_track (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        url varchar(500) NOT NULL,
        ai_platform varchar(50) NOT NULL,
        referrer varchar(500) DEFAULT NULL,
        user_agent text DEFAULT NULL,
        visit_date datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY ai_platform (ai_platform),
        KEY visit_date (visit_date),
        KEY url (url(191))
    ) $charset_collate;" );
}

/**
 * Creates missing options, tables and the daily cleanup for the current site.
 */
function faciro_install() {
    $installed = (string) get_option( 'faciro_db_version', '' );

    // Up to 2.6.47 every request created this row, so its presence means an existing site.
    $is_legacy = ( '' === $installed && null !== get_option( 'faciro_rename_on_upload', null ) );

    $defaults = faciro_legacy_option_defaults();
    foreach ( $defaults as $key => $legacy_value ) {
        if ( null === get_option( $key, null ) ) {
            add_option( $key, $is_legacy ? $legacy_value : 0, '', true );
        }
    }
    wp_set_options_autoload( array_keys( $defaults ), true );

    faciro_create_tables();
    faciro_schedule_cleanup();

    update_option( 'faciro_db_version', FACIRO_VERSION, true );
}

function faciro_maybe_upgrade() {
    if ( FACIRO_VERSION !== get_option( 'faciro_db_version', '' ) ) {
        faciro_install();
    }
}
add_action( 'plugins_loaded', 'faciro_maybe_upgrade', 5 );

function faciro_schedule_cleanup() {
    if ( ! wp_next_scheduled( 'faciro_daily_cleanup' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'faciro_daily_cleanup' );
    }
}

/**
 * Deletes log rows older than the retention period and rows above the limit.
 *
 * @param string $table       Table name with prefix.
 * @param string $date_column Datetime column, stored in the site time zone.
 * @param int    $last_id     Id of the last inserted row, if any.
 */
function faciro_prune_log( $table, $date_column, $last_id = 0 ) {
    global $wpdb;
    $days  = max( 1, (int) apply_filters( 'faciro_log_retention_days', 90 ) );
    $limit = max( 1, (int) apply_filters( 'faciro_log_max_rows', 5000 ) );
    $limit_date = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' UTC' ) - $days * DAY_IN_SECONDS );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Retention of plugin logs.
    $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i < %s', $table, $date_column, $limit_date ) );
    if ( ! $last_id ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Retention of plugin logs.
        $last_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $table ) );
    }
    if ( $last_id > $limit ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Row limit of plugin logs.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $table, $last_id - $limit ) );
    }
}

function faciro_daily_cleanup() {
    global $wpdb;
    faciro_prune_log( $wpdb->prefix . 'faciro_404_logs', 'timestamp' );
    faciro_prune_log( $wpdb->prefix . 'faciro_ia_track', 'visit_date' );
}
add_action( 'faciro_daily_cleanup', 'faciro_daily_cleanup' );

function faciro_deactivate() {
    wp_clear_scheduled_hook( 'faciro_daily_cleanup' );
}
