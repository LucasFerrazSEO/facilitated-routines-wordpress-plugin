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
        'faciro_rename_on_upload',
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
 * Takes the lock of the installation, or the one left by a request that died.
 *
 * @return string Mark of this request; empty when another one is installing.
 */
function faciro_install_lock() {
    global $wpdb;
    $mark  = time() . ' ' . wp_generate_password( 12, false );
    $quiet = $wpdb->suppress_errors();
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock needs the database to decide.
    $done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('faciro_install_lock', %s, 'off')", $mark ) );
    if ( 1 !== $done ) {
        $held = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'faciro_install_lock'" );
        $done = '' !== $held && (int) $held < time() - 5 * MINUTE_IN_SECONDS ? $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = 'faciro_install_lock' AND option_value = %s", $mark, $held ) ) : 0;
    }
    // phpcs:enable
    $wpdb->suppress_errors( $quiet );
    return 1 === $done ? $mark : '';
}

/**
 * Creates missing options, tables and the daily cleanup for the current site, one request at a time.
 *
 * @param bool $upgrade Whether it is only for a site in another version.
 */
function faciro_install( $upgrade = false ) {
    global $wpdb;
    $mark = faciro_install_lock();
    if ( '' === $mark ) { return; }
    try {
        // What another request stored may differ from what this one had read
        foreach ( array_merge( array( 'alloptions', 'notoptions', 'faciro_db_version', 'faciro_installing' ), array_keys( faciro_legacy_option_defaults() ) ) as $name ) { wp_cache_delete( $name, 'options' ); }
        if ( ! $upgrade || FACIRO_VERSION !== get_option( 'faciro_db_version', '' ) ) { faciro_install_now(); }
    } finally {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- See faciro_install_lock().
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = 'faciro_install_lock' AND option_value = %s", $mark ) );
    }
}

/**
 * Runs with the lock.
 */
function faciro_install_now() {
    $installed = (string) get_option( 'faciro_db_version', '' );

    if ( class_exists( 'FacilitatedRoutines\Storage\Tables' ) ) { FacilitatedRoutines\Storage\Tables::install(); }
    // O espelho sai no fim do pedido, quando os tipos e taxonomias de outros plugins já existem
    if ( class_exists( 'FacilitatedRoutines\Settings\Repository' ) ) { add_action( 'shutdown', array( 'FacilitatedRoutines\Settings\Repository', 'copy' ), 1 ); }

    // Up to 2.6.47 every request created this row, so its presence means an existing site. The answer is kept first:
    // if this request dies in the middle, the rows it created do not make a new site look like an existing one.
    $is_legacy = ( '' === $installed && null !== get_option( 'faciro_rename_on_upload', null ) );
    if ( '' === $installed ) {
        $kept = get_option( 'faciro_installing', '' );
        if ( in_array( $kept, array( 'new', 'legacy' ), true ) ) {
            $is_legacy = 'legacy' === $kept;
        } else {
            update_option( 'faciro_installing', $is_legacy ? 'legacy' : 'new', false );
        }
    }

    $defaults = faciro_legacy_option_defaults();
    foreach ( $defaults as $key => $legacy_value ) {
        if ( null === get_option( $key, null ) ) {
            update_option( $key, $is_legacy ? $legacy_value : 0, true );
        }
    }
    wp_set_options_autoload( array_keys( $defaults ), true );
    foreach ( array( 'FacilitatedRoutines\Modules\Legacy\FeedBlock', 'FacilitatedRoutines\Modules\Legacy\Adjustments', 'FacilitatedRoutines\Modules\Legacy\Sitemap' ) as $class_name ) {
        if ( class_exists( $class_name ) ) { call_user_func( array( $class_name, 'install' ) ); }
    }

    faciro_schedule_cleanup();
    if ( class_exists( 'FacilitatedRoutines\Migration\Migrator' ) ) { FacilitatedRoutines\Migration\Migrator::begin( $installed, $is_legacy ); }

    update_option( 'faciro_db_version', FACIRO_VERSION, true );
    if ( '' === $installed ) { delete_option( 'faciro_installing' ); }
}

/**
 * Writes in the history something already done, with no undo of its own.
 */
function faciro_note( $operation, $type, $label, $object_id = 0, $before = '' ) {
    if ( ! class_exists( 'FacilitatedRoutines\Security\Journal' ) ) { return; }
    FacilitatedRoutines\Security\Journal::record( array( 'operation' => $operation, 'object_type' => $type, 'object_id' => $object_id, 'label' => $label, 'before' => $before ) );
}

function faciro_maybe_upgrade() {
    if ( FACIRO_VERSION !== get_option( 'faciro_db_version', '' ) ) {
        faciro_install( true );
    } elseif ( is_admin() && class_exists( 'FacilitatedRoutines\Storage\Tables' ) ) {
        FacilitatedRoutines\Storage\Tables::retry(); // A failed creation is tried again, once an hour
    }
}
add_action( 'plugins_loaded', 'faciro_maybe_upgrade', 5 );

function faciro_schedule_cleanup() {
    if ( ! wp_next_scheduled( 'faciro_daily_cleanup' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'faciro_daily_cleanup' );
    }
}

/**
 * Deletes rows of a log of the previous versions older than the retention period and above the limit.
 *
 * @param string $table       Table name with prefix.
 * @param string $date_column Datetime column, stored in the site time zone.
 * @param int    $added       Last id already added up: the row limit does not go beyond it.
 */
function faciro_prune_log( $table, $date_column, $added = PHP_INT_MAX ) {
    global $wpdb;
    if ( class_exists( 'FacilitatedRoutines\Migration\State' ) && FacilitatedRoutines\Migration\State::holds_logs() ) { return; } // Old rows are added up first
    $days  = max( 1, (int) apply_filters( 'faciro_log_retention_days', 90 ) );
    $limit = max( 1, (int) apply_filters( 'faciro_log_max_rows', 5000 ) );
    $limit_date = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' UTC' ) - $days * DAY_IN_SECONDS );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Retention of plugin logs.
    $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i < %s', $table, $date_column, $limit_date ) );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Retention of plugin logs.
    $last_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $table ) );
    if ( $last_id > $limit ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Row limit of plugin logs.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $table, min( $last_id - $limit, $added ) ) );
    }
}

function faciro_daily_cleanup() {
    $failed = false;
    if ( class_exists( 'FacilitatedRoutines\Migration\Migrator' ) ) {
        FacilitatedRoutines\Migration\Migrator::daily();
        $failed = FacilitatedRoutines\Migration\Guard::is_on();
    }
    if ( class_exists( 'FacilitatedRoutines\Migration\OldData' ) ) { FacilitatedRoutines\Migration\OldData::prune(); }
    if ( class_exists( 'FacilitatedRoutines\Modules\Traffic\Hits' ) ) { FacilitatedRoutines\Modules\Traffic\Hits::prune(); }
    if ( ! $failed && class_exists( 'FacilitatedRoutines\Jobs\Scheduler' ) ) { FacilitatedRoutines\Jobs\Scheduler::due(); }
}
add_action( 'faciro_daily_cleanup', 'faciro_daily_cleanup' );

function faciro_deactivate( $network_wide = false ) {
    // Each site of a network has its own events and rules
    foreach ( is_multisite() && $network_wide ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( get_current_blog_id() ) as $site_id ) {
        $switched = (int) get_current_blog_id() !== (int) $site_id && switch_to_blog( $site_id );
        wp_clear_scheduled_hook( 'faciro_daily_cleanup' );
        wp_clear_scheduled_hook( 'faciro_run_jobs' );
        delete_option( 'rewrite_rules' );
        if ( $switched ) { restore_current_blog(); }
    }
    if ( class_exists( 'FacilitatedRoutines\Modules\Files\UploadsHtaccess' ) ) {
        FacilitatedRoutines\Modules\Files\UploadsHtaccess::deactivated( (bool) $network_wide );
    }
}
