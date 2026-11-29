<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( (int) get_option( 'faciro_remove_header_info', 0 ) ) {
    add_action('init', function(){
        remove_action('wp_head','feed_links_extra',3);
        remove_action('wp_head','rsd_link');
        remove_action('wp_head','wlwmanifest_link');
        remove_action('wp_head','wp_generator');
        remove_action('wp_head','start_post_rel_link');
        remove_action('wp_head','index_rel_link');
        remove_action('wp_head','parent_post_rel_link',10,0);
        remove_action('wp_head','adjacent_posts_rel_link_wp_head',10,0);
    });
    add_filter('the_generator','__return_false',99);
}
if ( (int) get_option( 'faciro_strip_version_assets', 0 ) ) {
    $fn = function($src){ return (is_string($src) && strpos($src,'ver=')!==false) ? remove_query_arg('ver',$src) : $src; };
    add_filter('style_loader_src',$fn,9999); add_filter('script_loader_src',$fn,9999);
}
if ( (int) get_option( 'faciro_hide_login_errors', 0 ) ) { add_filter('login_errors', function(){ return 'Invalid Input'; }); }
if ( (int) get_option( 'faciro_disable_feeds', 0 ) ) {
    $block = function(){
        /* translators: %s is the homepage URL. */
        wp_die( wp_kses_post( sprintf( __( 'No feed available, please visit our <a href="%s">homepage</a>!', 'facilitated-routines' ), esc_url( home_url('/') ) ) ) );
    };
    add_action('do_feed', $block,1); add_action('do_feed_rdf',$block,1); add_action('do_feed_rss',$block,1); add_action('do_feed_atom',$block,1); add_action('do_feed_rss2_comments',$block,1); add_action('do_feed_atom_comments',$block,1);
}
if ( (int) get_option( 'faciro_hide_admin_bar', 0 ) ) { add_filter('show_admin_bar','__return_false',100); }
if ( (int) get_option( 'faciro_prevent_multisite_signup', 0 ) ) { add_action('signup_header', function(){ wp_redirect( site_url() ); exit; }); }
if ( (int) get_option( 'faciro_remove_x_pingback', 0 ) ) { add_filter('wp_headers', function($h){ if(isset($h['X-Pingback'])) unset($h['X-Pingback']); return $h; } ); }
if ( (int) get_option( 'faciro_disable_rankmath_sitemap_cache', 0 ) ) { add_filter( 'rank_math/sitemap/enable_caching', '__return_false', 99 ); }
